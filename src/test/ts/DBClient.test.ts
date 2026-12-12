import { afterAll, beforeAll, describe, expect, test } from "bun:test";
import { Database } from "bun:sqlite";
import * as fs from "node:fs";
import * as path from "node:path";
import { parseFilterShorthand } from "../../tools/ts/query.ts";
import {
	DBClient,
	DEFAULT_MAX_ROWS,
	MAX_LIMIT,
	TooManyRowsError,
} from "../../tools/ts/DBClient.ts";

/**
 * API tests for the shared client, run against real temporary databases:
 * the read-only/no-create path policy, the one-statement rule, and the row
 * guards (default cap, explicit limits, the MAX_LIMIT ceiling, offset paging).
 */

let dir: string;

function makeDb(rowCount: number): string {
	const dbPath = path.join(dir, `test-${rowCount}.sqlite3`);
	fs.rmSync(dbPath, { force: true });
	const db = new Database(dbPath);
	db.run(
		"CREATE TABLE statement (" +
		"source TEXT NOT NULL, location TEXT NOT NULL, subject TEXT NOT NULL," +
		"predicate TEXT NOT NULL, object TEXT NOT NULL," +
		"PRIMARY KEY (source, location, subject, predicate, object))"
	);
	const ins = db.prepare("INSERT INTO statement VALUES (?, ?, ?, ?, ?)");
	for( let i = 0; i < rowCount; i++ ) {
		const n = String(i).padStart(4, "0");
		ins.run(`src:${n}`, `L${n}`, `subj:${n}`, `pred:${n}`, `data:,obj ${n}`);
	}
	db.close();
	return dbPath;
}

beforeAll(() => {
	dir = fs.mkdtempSync("/tmp/opencode/ts1010-dbclient-");
});

afterAll(() => {
	fs.rmSync(dir, { recursive: true, force: true });
});

describe("path policy", () => {
	test("an empty dbPath is refused", () => {
		expect(() => new DBClient({ dbPath: "" })).toThrow(/explicit dbPath/);
	});

	test("a missing database errors and is not created", () => {
		const missing = path.join(dir, "nope.sqlite3");
		expect(() => new DBClient({ dbPath: missing })).toThrow();
		expect(fs.existsSync(missing)).toBe(false);
	});
});

describe("read-only connection", () => {
	test("writes are refused by default", () => {
		const client = new DBClient({ dbPath: makeDb(3) });
		try {
			expect(() => client.query({
				className: "SQLQueryExpression",
				sql: "DELETE FROM statement WHERE subject = 'subj:0000'",
			})).toThrow();
		} finally {
			client.close();
		}
	});

	test("--allow-write is the opt-in exception", () => {
		const client = new DBClient({ dbPath: makeDb(3), allowWrite: true });
		try {
			client.query({
				className: "SQLQueryExpression",
				sql: "DELETE FROM statement WHERE subject = 'subj:0000'",
			});
			const rows = client.query({ filter: parseFilterShorthand("subject=eq:subj:0000") });
			expect(rows).toEqual([]);
		} finally {
			client.close();
		}
	});
});

describe("one statement, always", () => {
	const client = () => new DBClient({ dbPath: makeDb(3) });

	test("a second statement is rejected", () => {
		const c = client();
		try {
			expect(() => c.query({ className: "SQLQueryExpression", sql: "SELECT 1; SELECT 2" }))
				.toThrow(/Only one SQL statement/);
		} finally { c.close(); }
	});

	test("empty SQL says so instead of failing cryptically", () => {
		const c = client();
		try {
			expect(() => c.query({ className: "SQLQueryExpression", sql: "  -- just a comment" }))
				.toThrow(/No SQL statement found/);
		} finally { c.close(); }
	});

	test("semicolons inside strings and comments do not count as separators", () => {
		const c = client();
		try {
			const rows = c.query({
				className: "SQLQueryExpression",
				sql: "SELECT 'a;b' AS x; ",
			});
			expect(rows.length).toBe(1);
		} finally { c.close(); }
	});
});

describe("row guards", () => {
	test("unbounded results beyond the default cap throw", () => {
		const db150 = makeDb(DEFAULT_MAX_ROWS + 50);
		const c = new DBClient({ dbPath: db150 });
		try {
			expect(() => c.query({})).toThrow(TooManyRowsError);
		} finally { c.close(); }
	});

	test("an explicit structured limit up to MAX_LIMIT is honored", () => {
		const db150 = makeDb(DEFAULT_MAX_ROWS + 50);
		const c = new DBClient({ dbPath: db150 });
		try {
			const rows = c.query({ limit: DEFAULT_MAX_ROWS + 50 });
			expect(rows.length).toBe(DEFAULT_MAX_ROWS + 50);
		} finally { c.close(); }
	});

	test("limits above MAX_LIMIT throw with paging guidance", () => {
		const c = new DBClient({ dbPath: makeDb(3) });
		try {
			expect(() => c.query({ limit: MAX_LIMIT + 1 })).toThrow(/exceeds the maximum/);
		} finally { c.close(); }
	});

	test("offsets page through what one call refuses to return", () => {
		const db150 = makeDb(DEFAULT_MAX_ROWS + 50);
		const c = new DBClient({ dbPath: db150 });
		try {
			const page1 = c.query({ limit: DEFAULT_MAX_ROWS });
			const page2 = c.query({ limit: DEFAULT_MAX_ROWS, offset: DEFAULT_MAX_ROWS });
			expect(page1.length).toBe(DEFAULT_MAX_ROWS);
			expect(page2.length).toBe(50);
			expect(page2[0].subject).not.toBe(page1[0].subject);
		} finally { c.close(); }
	});

	test("a raw top-level SQL LIMIT lifts the guard; a subquery one does not", () => {
		const db150 = makeDb(DEFAULT_MAX_ROWS + 50);
		const c = new DBClient({ dbPath: db150 });
		try {
			const capped = c.query({
				className: "SQLQueryExpression",
				sql: "SELECT * FROM statement LIMIT " + (DEFAULT_MAX_ROWS + 40),
			});
			expect(capped.length).toBe(DEFAULT_MAX_ROWS + 40);
			expect(() => c.query({
				className: "SQLQueryExpression",
				sql: "SELECT * FROM (SELECT * FROM statement LIMIT " + (DEFAULT_MAX_ROWS + 40) + ")",
			})).toThrow(TooManyRowsError);
		} finally { c.close(); }
	});
});

describe("structured queries end to end", () => {
	test("filters select seeded rows and return all five columns", () => {
		const c = new DBClient({ dbPath: makeDb(5) });
		try {
			const rows = c.query({ filter: parseFilterShorthand("predicate=eq:pred:0002") });
			expect(rows.length).toBe(1);
			expect(rows[0]).toMatchObject({
				subject: "subj:0002",
				object: "data:,obj 0002",
				source: "src:0002",
			});
		} finally { c.close(); }
	});
});
