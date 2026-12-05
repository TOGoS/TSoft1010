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

const SHORTHAND_OPERATORS = [
	"eq", "neq",
	"lt", "le", "gt", "ge",
	"like", "notlike",
	"in", "notin",
	"is", "not",
] as const;

type ShorthandOperator = (typeof SHORTHAND_OPERATORS)[number];

function isShorthandOperator(value: string): value is ShorthandOperator {
	return (SHORTHAND_OPERATORS as readonly string[]).includes(value);
}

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

function parseFilterPattern(columnName: StatementColumn, pattern: string): FilterExpression {
	const colon = pattern.indexOf(":");
	if( colon < 0 ) {
		// A colon-less token is a literal value, not an operator.
		return comparison(columnName, "eq", { className: "LiteralValueExpression", value: pattern });
	}

	const op = pattern.slice(0, colon);
	const rest = pattern.slice(colon + 1);
	if( !isShorthandOperator(op) ) {
		throw new Error(
			`Unknown filter operator ${JSON.stringify(op)} in ${JSON.stringify(pattern)}; ` +
			`if the value is literal, prefix it with 'eq:'`
		);
	}

	switch( op ) {
		case "not":
			return { className: "NotExpression", wrapped: parseFilterPattern(columnName, rest) };
		case "is":
			if( rest === "null" ) return comparison(columnName, "isNull");
			if( rest === "notnull" ) return comparison(columnName, "isNotNull");
			throw new Error(`Operator 'is' expects 'null' or 'notnull', got ${JSON.stringify(rest)}`);
		case "in":
		case "notin":
			return comparison(columnName, COMPARISON_OPERATOR_BY_SHORTHAND[op], {
				className: "ListValueExpression",
				values: rest === "" ? [] : rest.split(","),
			});
		default: {
			const comparisonOp = COMPARISON_OPERATOR_BY_SHORTHAND[op];
			if( comparisonOp === undefined ) {
				throw new Error(`Unknown filter operator ${JSON.stringify(op)}`);
			}
			return comparison(columnName, comparisonOp, {
				className: "LiteralValueExpression",
				value: rest,
			});
		}
	}
}

function parseFilterPair(pair: string, index: number): FilterExpression {
	if( pair === "" ) {
		throw new Error(`Filter pair ${index + 1} is empty`);
	}
	const equals = pair.indexOf("=");
	if( equals < 0 ) {
		throw new Error(`Filter pair ${JSON.stringify(pair)} is not of the form field=value`);
	}
	const field = decodeComponent(pair.slice(0, equals));
	const pattern = decodeComponent(pair.slice(equals + 1));
	if( !isStatementColumn(field) ) {
		throw new Error(
			`Unknown filter field ${JSON.stringify(field)} ` +
			`(expected one of ${STATEMENT_COLUMNS.join(", ")})`
		);
	}
	return parseFilterPattern(field, pattern);
}

/**
 * Parse the field=scheme:value shorthand into a filter expression.
 *
 * Pairs are '&'-separated; values are percent-decoded. A colon-less token is
 * a literal value (implicit 'eq'); a token with a colon must start with a
 * known operator, so 'subject=urn:oid:...' is an error and
 * 'subject=eq:urn:oid:...' is required. Null tests are 'is:null' and
 * 'is:notnull'.
 */
export function parseFilterShorthand(text: string): FilterExpression | undefined {
	if( text === "" ) return undefined;
	const components = text.split("&").map(parseFilterPair);
	return components.length === 1
		? components[0]
		: { className: "AndExpression", components };
}
