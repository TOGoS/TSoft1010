import { Database } from "bun:sqlite";
import { analyzeSql } from "./sql.ts";
import {
	renderStatementQuery,
	type SQLQueryExpression,
	type StatementQuery,
} from "./query.ts";
import type { StatementRow } from "./schema.ts";

/**
 * Shared database access for the TSoft1010 query tools.
 *
 * The client never guesses a database path and never creates a database: the
 * caller passes an explicit path, and the connection is read-only unless
 * allowWrite is set. That keeps a missing or mistyped database from turning
 * into a silently created empty file.
 */

/** Maximum rows returned when the caller does not specify a limit. */
export const DEFAULT_MAX_ROWS = 100;

/**
 * Ceiling on any explicitly requested limit. Callers (often agents) should
 * page through big result sets with offset rather than materializing them
 * in one call. Raw SQL LIMIT through the query-db front is the deliberate
 * escape hatch around this.
 */
export const MAX_LIMIT = 10_000;

export interface QueryOptions {
	/**
	 * Maximum rows to return. When omitted, the default is DEFAULT_MAX_ROWS
	 * unless the SQL has its own top-level LIMIT. Pass null to disable the
	 * guard entirely.
	 */
	maxRows?: number | null;
}

export class TooManyRowsError extends Error {
	constructor(public readonly maxRows: number) {
		super(
			`Query would return more than ${maxRows} rows; ` +
			`add an explicit LIMIT or limit`
		);
		this.name = "TooManyRowsError";
	}
}

export interface DBClientOptions {
	dbPath: string;
	allowWrite?: boolean;
}

/** Client for querying the statement table. */
export class DBClient {
	private db: Database;
	readonly dbPath: string;
	readonly allowWrite: boolean;

	constructor(opts: DBClientOptions) {
		if( !opts.dbPath ) {
			throw new Error("DBClient requires an explicit dbPath");
		}
		this.dbPath = opts.dbPath;
		this.allowWrite = opts.allowWrite === true;
		this.db = new Database(this.dbPath, {
			readonly: !this.allowWrite,
			create: false,
		});
	}

	/** Run a structured statement query. */
	query(query: StatementQuery): StatementRow[];
	/** Run a complete SQL statement. */
	query(query: SQLQueryExpression): Record<string, unknown>[];
	query(query: StatementQuery | SQLQueryExpression): StatementRow[] | Record<string, unknown>[] {
		if( query.className === "SQLQueryExpression" ) {
			return this.querySql(query.sql) as Record<string, unknown>[];
		}

		if( query.limit !== undefined && query.limit > MAX_LIMIT ) {
			throw new Error(
				`limit ${query.limit} exceeds the maximum of ${MAX_LIMIT}; ` +
				`narrow the query or page through it with offset`
			);
		}

		const rendered = renderStatementQuery(query);
		const maxRows = query.limit === undefined ? DEFAULT_MAX_ROWS : query.limit;
		return this.querySql(rendered.sql, rendered.params, { maxRows }) as StatementRow[];
	}

	/**
	 * Run exactly one SQL statement. Returns rows for statements that produce
	 * columns, or [] for INSERT/UPDATE/DELETE/DDL.
	 *
	 * Multiple statements are rejected because bun:sqlite silently ignores
	 * everything after the first, which would make a write look successful
	 * when it was not.
	 */
	private querySql<T = Record<string, unknown>>(
		sql: string,
		params: readonly string[] = [],
		opts: QueryOptions = {},
	): T[] {
		const analysis = analyzeSql(sql);
		if( analysis.statementCount === 0 ) {
			throw new Error("No SQL statement found");
		}
		if( analysis.statementCount > 1 ) {
			throw new Error("Only one SQL statement is supported per query");
		}

		const statement = this.db.prepare(sql);
		if( statement.columnNames.length === 0 ) {
			statement.run(...(params as any[]));
			return [];
		}

		const maxRows = opts.maxRows === undefined
			? (analysis.hasTopLevelLimit ? null : DEFAULT_MAX_ROWS)
			: opts.maxRows;
		if( maxRows == null ) {
			return statement.all(...(params as any[])) as T[];
		}

		// Stop after one row too many instead of materializing a huge result
		// just to reject it.
		const rows: T[] = [];
		for( const row of statement.iterate(...(params as any[])) ) {
			rows.push(row as T);
			if( rows.length > maxRows ) {
				throw new TooManyRowsError(maxRows);
			}
		}
		return rows;
	}

	/** Close the database connection. */
	close(): void {
		this.db.close();
	}
}
