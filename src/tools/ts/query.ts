import { isStatementColumn, STATEMENT_COLUMNS, type StatementColumn } from "./schema.ts";

/**
 * Data-only query model shared by the CLI and the OpenCode plugin.
 *
 * Expressions are plain tagged unions; rendering and parsing are pure
 * functions. Values are bound as SQL parameters, and column names come from
 * the statement-table allowlist, so the safe parts of the model cannot inject
 * SQL. The SQL-literal types are explicit escape hatches for the fronts that
 * choose to expose them.
 */

export type ColumnValueExpression =
	{ className: "ColumnValueExpression"; columnName: StatementColumn };

export type ValueExpression =
	| ColumnValueExpression
	| { className: "LiteralValueExpression"; value: string }
	| { className: "ListValueExpression"; values: readonly string[] }
	| { className: "SQLValueExpression"; sql: string };

export type ComparisonOperator =
	| "eq" | "neq"
	| "lt" | "le" | "gt" | "ge"
	| "like" | "notLike"
	| "in" | "notIn"
	| "isNull" | "isNotNull";

export type FilterExpression =
	| { className: "AndExpression"; components: readonly FilterExpression[] }
	| { className: "OrExpression"; components: readonly FilterExpression[] }
	| { className: "NotExpression"; wrapped: FilterExpression }
	| {
		className: "ComparisonExpression";
		column: ColumnValueExpression;
		op: ComparisonOperator;
		value?: ValueExpression;
	}
	| { className: "SQLPredicateExpression"; sql: string };

export type OrderByTerm =
	| ColumnValueExpression
	| { className: "ReverseOrderExpression"; wrapped: OrderByTerm };

/**
 * An ORDER BY clause: either a single term, or a sequence of terms applied
 * left to right. Keeping the list in its own expression means a reversal can
 * only wrap a single term, never a whole list (which SQL cannot express).
 */
export type OrderByExpression =
	| OrderByTerm
	| { className: "SortOrderExpression"; components: readonly OrderByTerm[] };

export interface StatementQuery {
	filter?: FilterExpression;
	orderBy?: OrderByExpression;
	limit?: number;
	offset?: number;
}

/** A complete SQL statement, used by the raw query front-end. */
export interface SQLQueryExpression {
	className: "SQLQueryExpression";
	sql: string;
}

export interface RenderedStatementQuery {
	sql: string;
	params: string[];
}

// Comparison operators, in the order shown by the "unknown operator" error.
// 'not' is a composable key modifier (not:eq=, not:is=), and 'is' takes its
// operator from the value (is=null / is=notnull); neither is a comparison op.
const SHORTHAND_OPERATORS = [
	"eq", "neq",
	"lt", "le", "gt", "ge",
	"like", "notlike",
	"in", "notin",
] as const;

const COMPARISON_OPERATOR_BY_SHORTHAND: Record<string, ComparisonOperator> = {
	eq: "eq",
	neq: "neq",
	lt: "lt",
	le: "le",
	gt: "gt",
	ge: "ge",
	like: "like",
	notlike: "notLike",
	in: "in",
	notin: "notIn",
};

function validateNonNegativeInteger(value: number, name: string): void {
	if( !Number.isInteger(value) || value < 0 ) {
		throw new Error(`${name} must be a non-negative integer`);
	}
}

function renderColumn(column: ColumnValueExpression): string {
	if( !isStatementColumn(column.columnName) ) {
		throw new Error(
			`Invalid column: ${JSON.stringify(column.columnName)} ` +
			`(expected one of ${STATEMENT_COLUMNS.join(", ")})`
		);
	}
	return `"${column.columnName}"`;
}

function renderScalarValue(
	value: ValueExpression | undefined,
	op: ComparisonOperator,
	params: string[],
): string {
	if( value === undefined ) {
		throw new Error(`Operator '${op}' requires a value`);
	}
	switch( value.className ) {
		case "ColumnValueExpression":
			return renderColumn(value);
		case "LiteralValueExpression":
			params.push(value.value);
			return "?";
		case "SQLValueExpression":
			return `(${value.sql})`;
		case "ListValueExpression":
			throw new Error(`Operator '${op}' requires a scalar value, not a list`);
	}
}

function renderListValues(
	value: ValueExpression | undefined,
	op: ComparisonOperator,
	params: string[],
): readonly string[] {
	if( value === undefined ) {
		throw new Error(`Operator '${op}' requires a list value`);
	}
	if( value.className !== "ListValueExpression" ) {
		throw new Error(`Operator '${op}' requires a list value`);
	}
	params.push(...value.values);
	return value.values;
}

function renderComparison(
	expression: Extract<FilterExpression, { className: "ComparisonExpression" }>,
	params: string[],
): string {
	const column = renderColumn(expression.column);
	const op = expression.op;
	switch( op ) {
		case "eq":
			return `${column} = ${renderScalarValue(expression.value, op, params)}`;
		case "neq":
			return `${column} != ${renderScalarValue(expression.value, op, params)}`;
		case "lt":
			return `${column} < ${renderScalarValue(expression.value, op, params)}`;
		case "le":
			return `${column} <= ${renderScalarValue(expression.value, op, params)}`;
		case "gt":
			return `${column} > ${renderScalarValue(expression.value, op, params)}`;
		case "ge":
			return `${column} >= ${renderScalarValue(expression.value, op, params)}`;
		case "like":
			return `${column} LIKE ${renderScalarValue(expression.value, op, params)}`;
		case "notLike":
			return `${column} NOT LIKE ${renderScalarValue(expression.value, op, params)}`;
		case "in": {
			const values = renderListValues(expression.value, op, params);
			if( values.length === 0 ) return "(1=0)";
			return `${column} IN (${values.map(() => "?").join(", ")})`;
		}
		case "notIn": {
			const values = renderListValues(expression.value, op, params);
			if( values.length === 0 ) return "(1=1)";
			return `${column} NOT IN (${values.map(() => "?").join(", ")})`;
		}
		case "isNull":
			if( expression.value !== undefined ) {
				throw new Error("Operator 'isNull' takes no value");
			}
			return `${column} IS NULL`;
		case "isNotNull":
			if( expression.value !== undefined ) {
				throw new Error("Operator 'isNotNull' takes no value");
			}
			return `${column} IS NOT NULL`;
	}
}

/** Render a filter expression to a SQL boolean, appending bound values. */
export function renderFilterExpression(expression: FilterExpression, params: string[]): string {
	switch( expression.className ) {
		case "AndExpression":
			if( expression.components.length === 0 ) return "(1=1)";
			return "(" + expression.components
				.map((component) => renderFilterExpression(component, params))
				.join(" AND ") + ")";
		case "OrExpression":
			if( expression.components.length === 0 ) return "(1=0)";
			return "(" + expression.components
				.map((component) => renderFilterExpression(component, params))
				.join(" OR ") + ")";
		case "NotExpression":
			return "(NOT " + renderFilterExpression(expression.wrapped, params) + ")";
		case "ComparisonExpression":
			return renderComparison(expression, params);
		case "SQLPredicateExpression":
			return "(" + expression.sql + ")";
		default:
			throw new Error(`Unknown filter expression: ${JSON.stringify(expression)}`);
	}
}

function renderOrderByTerm(term: OrderByTerm, direction: "ASC" | "DESC" = "ASC"): string {
	switch( term.className ) {
		case "ColumnValueExpression":
			return `${renderColumn(term)} ${direction}`;
		case "ReverseOrderExpression":
			return renderOrderByTerm(
				term.wrapped,
				direction === "ASC" ? "DESC" : "ASC",
			);
		default:
			throw new Error(`Unknown order-by term: ${JSON.stringify(term)}`);
	}
}

export function renderOrderBy(expression: OrderByExpression): string {
	if( expression.className === "SortOrderExpression" ) {
		if( expression.components.length === 0 ) {
			throw new Error("order-by requires at least one column");
		}
		return expression.components.map((term) => renderOrderByTerm(term)).join(", ");
	}
	return renderOrderByTerm(expression);
}

/** Render a statement query to SQL plus bound parameters. */
export function renderStatementQuery(query: StatementQuery): RenderedStatementQuery {
	let sql = "SELECT subject, location, predicate, object, source FROM statement";
	const params: string[] = [];

	if( query.limit !== undefined ) validateNonNegativeInteger(query.limit, "limit");
	if( query.offset !== undefined ) validateNonNegativeInteger(query.offset, "offset");

	if( query.filter !== undefined ) {
		sql += " WHERE " + renderFilterExpression(query.filter, params);
	}
	if( query.orderBy !== undefined ) {
		sql += " ORDER BY " + renderOrderBy(query.orderBy);
	}
	if( query.limit !== undefined ) {
		sql += " LIMIT ?";
		params.push(String(query.limit));
	} else if( query.offset !== undefined ) {
		// SQLite requires LIMIT before OFFSET.
		sql += " LIMIT -1";
	}
	if( query.offset !== undefined ) {
		sql += " OFFSET ?";
		params.push(String(query.offset));
	}
	return { sql, params };
}

/** Parse "subject" or "-predicate" into a single order-by term. */
export function parseOrderByTerm(spec: string): OrderByTerm {
	if( spec.startsWith("-") ) {
		return {
			className: "ReverseOrderExpression",
			wrapped: parseOrderByTerm(spec.slice(1)),
		};
	}
	if( !isStatementColumn(spec) ) {
		throw new Error(
			`Invalid order-by column: ${JSON.stringify(spec)} ` +
			`(expected one of ${STATEMENT_COLUMNS.join(", ")})`
		);
	}
	return { className: "ColumnValueExpression", columnName: spec };
}

/** Parse ["subject", "-predicate"] into an ORDER BY expression. */
export function parseOrderBySpecs(specs: readonly string[]): OrderByExpression {
	if( specs.length === 0 ) {
		throw new Error("order-by requires at least one column");
	}
	const components = specs.map(parseOrderByTerm);
	return components.length === 1
		? components[0]
		: { className: "SortOrderExpression", components };
}

function decodeComponent(value: string): string {
	// Decode valid %XX sequences, but leave bare '%' (LIKE wildcards) and
	// malformed sequences alone instead of throwing.
	return value.replace(/(%[0-9A-Fa-f]{2})+/g, (sequence) => {
		try {
			return decodeURIComponent(sequence);
		} catch {
			return sequence;
		}
	});
}

function comparison(
	columnName: StatementColumn,
	op: ComparisonOperator,
	value?: ValueExpression,
): FilterExpression {
	return { className: "ComparisonExpression", column: { className: "ColumnValueExpression", columnName }, op, value };
}

/**
 * Parse one "field[:modifier...][:op]=value" pair. The value is literal
 * (percent-decoded only for transport); operators live in the key, which is
 * exactly the shape of the structured ComparisonExpression/NotExpression
 * union -- colons in values are therefore ordinary characters, never syntax.
 */
function parseFilterPair(pair: string, index: number): FilterExpression {
	if( pair === "" ) {
		throw new Error(`Filter pair ${index + 1} is empty`);
	}
	const equals = pair.indexOf("=");
	if( equals < 0 ) {
		throw new Error(`Filter pair ${JSON.stringify(pair)} is not of the form field[:op]=value`);
	}
	const segments = pair.slice(0, equals).split(":");
	const field = segments[0];
	const value = decodeComponent(pair.slice(equals + 1));
	if( !isStatementColumn(field) ) {
		throw new Error(
			`Unknown filter field ${JSON.stringify(field)} ` +
			`(expected one of ${STATEMENT_COLUMNS.join(", ")})`
		);
	}
	return parseOperatorChain(segments.slice(1), field, value);
}

function parseOperatorChain(
	modifiers: readonly string[],
	field: StatementColumn,
	value: string,
): FilterExpression {
	if( modifiers.length === 0 ) {
		return comparison(field, "eq", { className: "LiteralValueExpression", value });
	}
	const head = modifiers[0];
	if( head === "not" ) {
		// Composable: not: wraps whatever the rest of the chain means, and
		// can itself be wrapped (not:not:eq=x) exactly like NotExpression.
		return {
			className: "NotExpression",
			wrapped: parseOperatorChain(modifiers.slice(1), field, value),
		};
	}
	if( modifiers.length > 1 ) {
		throw new Error(
			`Filter operator ${JSON.stringify(head)} cannot take modifiers after it ` +
			`(only 'not' can be: use not:${head}=...)`
		);
	}
	if( head === "" ) {
		throw new Error(`Empty filter operator segment before ${JSON.stringify(value)}`);
	}
	if( head === "is" ) {
		if( value === "null" ) return comparison(field, "isNull");
		if( value === "notnull" ) return comparison(field, "isNotNull");
		throw new Error(`Operator ':is' expects the value 'null' or 'notnull', got ${JSON.stringify(value)}`);
	}
	const op = COMPARISON_OPERATOR_BY_SHORTHAND[head];
	if( op === undefined ) {
		throw new Error(
			`Unknown filter operator ${JSON.stringify(head)}; operators: ` +
			`${SHORTHAND_OPERATORS.join(", ")}, is (value null|notnull); default eq; prefix not: to negate`
		);
	}
	if( op === "in" || op === "notIn" ) {
		return comparison(field, op, {
			className: "ListValueExpression",
			values: value === "" ? [] : value.split(","),
		});
	}
	return comparison(field, op, { className: "LiteralValueExpression", value });
}

/**
 * Parse the field[:op]=value shorthand into a filter expression.
 *
 * Pairs are '&'-separated; values are percent-decoded. The operator chain
 * lives entirely in the key: a bare field is 'eq'; 'not:' composes with any
 * other operator (field:not:is=null); null tests are field:is=null /
 * field:is=notnull. Colons in values carry no meaning, so
 * 'subject=urn:oid:...' works without any operator prefix.
 */
export function parseFilterShorthand(text: string): FilterExpression | undefined {
	if( text === "" ) return undefined;
	const components = text.split("&").map(parseFilterPair);
	return components.length === 1
		? components[0]
		: { className: "AndExpression", components };
}
