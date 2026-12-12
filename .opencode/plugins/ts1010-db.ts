import { Plugin } from "@opencode/plugin";
import { DBClient } from "../../src/tools/ts/DBClient.ts";
import { formatTable } from "../../src/tools/ts/formatTable.ts";
import {
	parseFilterShorthand,
	parseOrderBySpecs,
	type FilterExpression,
} from "../../src/tools/ts/query.ts";

/**
 * OpenCode plugin: database query tools for TSoft1010.
 *
 * Registers two read-only tools:
 *   - ts1010_db_query: run one SQL statement against a browsed SQLite database
 *   - ts1010_db_query_statements: filtered queries on the statement table
 *
 * Both tools take an explicit dbPath. The shared DBClient opens the database
 * read-only and never creates it, so a wrong path fails instead of leaving an
 * empty database behind.
 */

const dbPathProperty = {
	type: "string",
	description: "Path to the SQLite database file, for example out/thedb.sqlite3",
} as const;

const filterProperty = {
	type: "object",
	description:
		"Structured filter expression (AND/OR/NOT/comparison). " +
		"Examples: " +
		"{className:'AndExpression', components:[...]}, " +
		"{className:'OrExpression', components:[...]}, " +
		"{className:'NotExpression', wrapped:{...}}, " +
		"{className:'ComparisonExpression', column:{className:'ColumnValueExpression', columnName:'object'}, op:'like', value:{className:'LiteralValueExpression', value:'%grid%'}}. " +
		"Operators: eq, neq, lt, le, gt, ge, like, notLike, in, notIn, isNull, isNotNull. " +
		"Value expressions: LiteralValueExpression {value}, ListValueExpression {values}, " +
		"ColumnValueExpression {columnName}, SQLValueExpression {sql}. " +
		"Columns: source, location, subject, predicate, object.",
} as const;

const filterTextProperty = {
	type: "string",
	description:
		"Shorthand filter: string form of the structured filter — operators in the key, values literal. Example: " +
		"'predicate=http://www.w3.org/1999/02/22-rdf-syntax-ns#type&object:like=%grid%'. " +
		"Pairs are ANDed; a bare field is eq; operators: eq, neq, lt, le, gt, ge, like, notlike, " +
		"in, notin (comma lists), is (value null|notnull); not: composes in the key, negating the " +
		"rest (subject:not:eq=x). Colons in values are literal. Values are percent-decoded once " +
		"(%26 for &, %25 for a literal %; reaching a stored data: space needs %2520) — prefer " +
		"the structured filter when % is meaningful.",
} as const;

const whereSqlProperty = {
	type: "string",
	description:
		"Raw SQL boolean predicate, ANDed with filter/filterText. " +
		"Escape hatch for expressions the filter model cannot express.",
} as const;

function combineFilters(filters: readonly FilterExpression[]): FilterExpression | undefined {
	if( filters.length === 0 ) return undefined;
	if( filters.length === 1 ) return filters[0];
	return { className: "AndExpression", components: filters };
}

export default Plugin.define({
	id: "ts1010",
	async setup(ctx) {
		await ctx.tool.transform((editor) => {
			editor.add({
				name: "ts1010_db_query",
				description:
					"Run a read-only SQL query against a TSoft1010 browsed SQLite database " +
					"(the statement table has source, location, subject, predicate, object columns). " +
					"Returns rows as JSON, or a formatted table when table=true. " +
					"Only one SQL statement is accepted. If the query has no LIMIT and would " +
					"return more than 100 rows, add LIMIT or pass a narrower query.",
				input: {
					type: "object",
					properties: {
						dbPath: dbPathProperty,
						sql: {
							type: "string",
							description: "SQL SELECT statement to execute",
						},
						table: {
							type: "boolean",
							description:
								"Render output as a text table instead of JSON (default: false)",
						},
					},
					required: ["dbPath", "sql"],
					additionalProperties: false,
				},
				execute: async (input) => {
					const client = new DBClient({ dbPath: input.dbPath });
					try {
						const rows = client.query({ className: "SQLQueryExpression", sql: input.sql });
						if( input.table ) {
							return {
								content: formatTable(rows),
							};
						}
						return {
							content: JSON.stringify(rows, null, 2),
						};
					} finally {
						client.close();
					}
				},
			});

			editor.add({
				name: "ts1010_db_query_statements",
				description:
					"Query the statement table with a filter expression. " +
					"Returns rows as JSON or a formatted table. The database is opened read-only. " +
					"More than 100 rows requires an explicit limit.",
				input: {
					type: "object",
					properties: {
						dbPath: dbPathProperty,
						filter: filterProperty,
						filterText: filterTextProperty,
						whereSql: whereSqlProperty,
						limit: {
							type: "number",
							description: "Maximum rows to return (at most 10000; page with offset)",
						},
						offset: {
							type: "number",
							description: "Rows to skip",
						},
						orderBy: {
							type: "array",
							items: {
								type: "string",
								pattern: "^-?(source|location|subject|predicate|object)$",
							},
							description:
								"Order by columns, for example [\"subject\", \"-predicate\"]; " +
								"prefix a column with - to reverse it",
						},
						table: {
							type: "boolean",
							description:
								"Render output as a text table instead of JSON (default: false)",
						},
					},
					required: ["dbPath"],
					additionalProperties: false,
				},
				execute: async (input) => {
					const client = new DBClient({ dbPath: input.dbPath });
					try {
						const filters: FilterExpression[] = [];
						if( input.filter !== undefined ) {
							filters.push(input.filter as FilterExpression);
						}
						if( input.filterText !== undefined && input.filterText !== "" ) {
							const parsed = parseFilterShorthand(input.filterText);
							if( parsed !== undefined ) filters.push(parsed);
						}
						if( input.whereSql !== undefined && input.whereSql !== "" ) {
							filters.push({ className: "SQLPredicateExpression", sql: input.whereSql });
						}

						const rows = client.query({
							filter: combineFilters(filters),
							orderBy: input.orderBy
								? parseOrderBySpecs(input.orderBy)
								: undefined,
							limit: input.limit,
							offset: input.offset,
						});
						if( input.table ) {
							return {
								content: formatTable(rows),
							};
						}
						return {
							content: JSON.stringify(rows, null, 2),
						};
					} finally {
						client.close();
					}
				},
			});
		});
	},
});
