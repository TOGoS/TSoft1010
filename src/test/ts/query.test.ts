import { describe, expect, test } from "bun:test";
import {
	parseFilterShorthand,
	parseOrderBySpecs,
	renderStatementQuery,
	type FilterExpression,
} from "../../tools/ts/query.ts";

/**
 * API tests for the shared query model: everything goes through the public
 * parse/render functions and asserts on the rendered SQL and bound params,
 * never on expression-tree internals.
 */

function renderShorthand(filterText: string) {
	return renderStatementQuery({ filter: parseFilterShorthand(filterText) });
}

describe("filter shorthand", () => {
	test("a bare field is an implicit eq, bound as a parameter", () => {
		const { sql, params } = renderShorthand("subject=abc");
		expect(sql).toContain(`"subject" = ?`);
		expect(params).toEqual(["abc"]);
	});

	test("operators live in the key, so values never need escaping", () => {
		// The whole point of the key-side move: colons in values are
		// ordinary characters (URI values were the shorthand's nemesis).
		const { sql, params } = renderShorthand("subject=urn:oid:1.2.3");
		expect(sql).toContain(`"subject" = ?`);
		expect(params).toEqual(["urn:oid:1.2.3"]);
	});

	test("the retired value-side form matches literally now", () => {
		// Deliberate break (branch unreleased): 'eq:' is no longer parsed
		// out of the value.
		expect(renderShorthand("subject=eq:urn:oid:1.2.3").params)
			.toEqual(["eq:urn:oid:1.2.3"]);
	});

	test("pairs AND together", () => {
		const { sql, params } = renderShorthand("predicate=p&object:like=%x%");
		expect(sql).toContain(" AND ");
		expect(params).toEqual(["p", "%x%"]);
	});

	test("operators render to their SQL", () => {
		expect(renderShorthand("object:neq=x").sql).toContain(`"object" != ?`);
		expect(renderShorthand("object:gt=x").sql).toContain(`"object" > ?`);
		expect(renderShorthand("object:le=x").sql).toContain(`"object" <= ?`);
		expect(renderShorthand("object:like=%x%").sql).toContain(`"object" LIKE ?`);
		expect(renderShorthand("object:notlike=%x%").sql).toContain(`"object" NOT LIKE ?`);
		expect(renderShorthand("object:in=a,b").sql).toContain(`"object" IN (?, ?)`);
	});

	test("not: composes with any operator, mirroring NotExpression", () => {
		// SQLite parses NOT below =/IS, so the comparison needs no parens.
		expect(renderShorthand("object:not:eq=x").sql).toMatch(/\(NOT "object" = \?\)/);
		expect(renderShorthand("object:not:eq=x").params).toEqual(["x"]);
		// The user's shape demonstrator: not: wraps null tests too.
		expect(renderShorthand("object:not:is=null").sql).toMatch(/\(NOT "object" IS NULL\)/);
		// Composable to the point of silly, and still valid SQL.
		expect(renderShorthand("object:not:not:eq=x").sql).toMatch(/\(NOT \(?NOT "object" = \?\)?\)/);
	});

	test("null tests are is=null / is=notnull", () => {
		expect(renderShorthand("object:is=null").sql).toContain(`"object" IS NULL`);
		expect(renderShorthand("object:is=notnull").sql).toContain(`"object" IS NOT NULL`);
		expect(() => renderShorthand("object:is=bogus")).toThrow(/'null' or 'notnull'/);
	});

	test("empty in/notin lists are decided without SQL errors", () => {
		expect(renderShorthand("object:in=").sql).toContain("(1=0)");
		expect(renderShorthand("object:notin=").sql).toContain("(1=1)");
	});

	test("values are percent-decoded exactly once", () => {
		// Decoding survives on the value side purely for transport (a
		// literal & needs %26). %25 is a literal %; reaching a stored
		// data:'s %20 still requires typing %2520.
		expect(renderShorthand("object=a%20b").params).toEqual(["a b"]);
		expect(renderShorthand("object:like=%2520x%").params).toEqual(["%20x%"]);
		expect(renderShorthand("subject=ws%26ss").params).toEqual(["ws&ss"]);
		// Non-escape text (bare wildcards, malformed sequences) survives.
		expect(renderShorthand("object:like=%grid%").params).toEqual(["%grid%"]);
		expect(renderShorthand("object:like=%zz%").params).toEqual(["%zz%"]);
	});

	test("unknown operators and fields are rejected", () => {
		expect(() => renderShorthand("object:bogus=x")).toThrow(/Unknown filter operator "bogus"/);
		expect(() => renderShorthand("nope=x")).toThrow(/Unknown filter field/);
		// Only not: takes a further modifier after it.
		expect(() => renderShorthand("object:like:eq=x")).toThrow(/cannot take modifiers after it/);
		// ...but not: can nest more not:.
		expect(() => renderShorthand("object:not:not:like=x")).not.toThrow();
	});

	test("structured values are bound, never interpolated", () => {
		const { sql, params } = renderShorthand("object=x' OR 1=1--");
		expect(sql).not.toContain("OR 1=1");
		expect(params).toEqual(["x' OR 1=1--"]);
	});

	test("bad columns in a structured filter are rejected", () => {
		const bogus = {
			className: "ComparisonExpression",
			column: { className: "ColumnValueExpression", columnName: "secrets" },
			op: "eq",
			value: { className: "LiteralValueExpression", value: "x" },
		} as unknown as FilterExpression;
		expect(() => renderStatementQuery({ filter: bogus })).toThrow(/Invalid column/);
	});

	test("whereSql is inlined as the escape hatch", () => {
		const { sql } = renderStatementQuery({
			filter: { className: "SQLPredicateExpression", sql: "length(object) > 40" },
		});
		expect(sql).toContain("(length(object) > 40)");
	});
});

describe("order-by, limit, offset", () => {
	test("direction prefixes apply per column", () => {
		const { sql } = renderStatementQuery({ orderBy: parseOrderBySpecs(["subject", "-object"]) });
		expect(sql).toContain(`ORDER BY "subject" ASC, "object" DESC`);
	});

	test("unknown order-by columns are rejected", () => {
		expect(() => parseOrderBySpecs(["nope"])).toThrow(/Invalid order-by column/);
		expect(() => parseOrderBySpecs([])).toThrow(/at least one column/);
	});

	test("limit and offset arrive as bound values", () => {
		const { sql, params } = renderStatementQuery({ limit: 5, offset: 2 });
		expect(sql).toContain("LIMIT ?");
		expect(sql).toContain("OFFSET ?");
		expect(params).toEqual(["5", "2"]);
	});

	test("offset alone still emits SQLite's unlimited LIMIT form", () => {
		const { sql } = renderStatementQuery({ offset: 100 });
		expect(sql).toContain("LIMIT -1 OFFSET ?");
	});

	test("negative or fractional limits and offsets are rejected", () => {
		expect(() => renderStatementQuery({ limit: -1 })).toThrow(/non-negative integer/);
		expect(() => renderStatementQuery({ limit: 2.5 })).toThrow(/non-negative integer/);
		expect(() => renderStatementQuery({ offset: -3 })).toThrow(/non-negative integer/);
	});
});
