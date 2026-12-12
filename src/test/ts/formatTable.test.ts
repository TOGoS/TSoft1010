import { describe, expect, test } from "bun:test";
import { formatTable } from "../../tools/ts/formatTable.ts";

/** API tests for the table renderer's contract: distinguishability. */

describe("formatTable", () => {
	test("the empty result says so", () => {
		expect(formatTable([])).toBe("(no rows)\n");
	});

	test("NULL is visible and distinct from an empty string", () => {
		const out = formatTable([{ a: null }, { a: "" }]);
		expect(out).toContain("NULL");
		expect(out).toContain("2 row(s)");
	});

	test("numeric columns right-align so magnitudes line up", () => {
		const lines = formatTable([{ num: 10 }, { num: 2 }]).split("\n");
		const header = lines[0]!, big = lines[2]!, small = lines[3]!;
		expect(small.length).toBe(header.length);
		// The 2 of " 2" sits under the 0 of "10".
		expect(small.indexOf("2")).toBe(big.indexOf("0"));
	});
});
