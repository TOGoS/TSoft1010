/** Shape of the lean statement table. */
export const STATEMENT_COLUMNS = [
	"source",
	"location",
	"subject",
	"predicate",
	"object",
] as const;

export type StatementColumn = (typeof STATEMENT_COLUMNS)[number];

export interface StatementRow {
	subject: string;
	location: string;
	predicate: string;
	object: string;
	source: string;
}

export function isStatementColumn(value: string): value is StatementColumn {
	return (STATEMENT_COLUMNS as readonly string[]).includes(value);
}
