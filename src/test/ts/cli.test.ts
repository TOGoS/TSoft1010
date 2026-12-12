import { afterAll, describe, expect, test } from "bun:test";
import * as fs from "node:fs";
import * as path from "node:path";
import { pathToFileURL } from "node:url";
import {
	errorMessage,
	parseArgs,
	parseNonNegativeInteger,
	resolveDbPathFromScript,
	UsageError,
} from "../../tools/ts/cli.ts";

/**
 * API tests for the shared CLI plumbing: the equals-only argument form,
 * numeric option validation, and the explicit > $TOGETL_DB > script-relative
 * database path resolution (which must never invent a file).
 */

const DB_PATH_ENV = "TOGETL_DB";
const dir = fs.mkdtempSync("/tmp/opencode/ts1010-cli-");
const savedEnv = process.env[DB_PATH_ENV];

afterAll(() => {
	if( savedEnv === undefined ) delete process.env[DB_PATH_ENV];
	else process.env[DB_PATH_ENV] = savedEnv;
	fs.rmSync(dir, { recursive: true, force: true });
});

describe("parseArgs", () => {
	const spec = { options: ["db", "limit"], flags: ["table"] };

	test("options require the =value form", () => {
		const args = parseArgs(["--db=x.sqlite", "--table"], spec);
		expect(args.options.get("db")).toBe("x.sqlite");
		expect(args.flags.has("table")).toBe(true);
		expect(() => parseArgs(["--db", "x.sqlite"], spec)).toThrow(UsageError);
	});

	test("an option value may itself contain = and spaces", () => {
		const args = parseArgs(["--filter=a=b&c d"], { options: ["filter"] });
		expect(args.options.get("filter")).toBe("a=b&c d");
	});

	test("unknown options are refused; -h and --help are flags", () => {
		expect(() => parseArgs(["--nope=1"], spec)).toThrow(/Unknown option/);
		expect(() => parseArgs(["-x"], spec)).toThrow(/Unknown option/);
		expect(parseArgs(["-h"], spec).flags.has("help")).toBe(true);
	});

	test("-- ends option parsing so SQL can lead with a dash", () => {
		const args = parseArgs(["--", "-1 + 2"], spec);
		expect(args.positionals).toEqual(["-1 + 2"]);
	});
});

describe("parseNonNegativeInteger", () => {
	test("plain digit strings pass through", () => {
		expect(parseNonNegativeInteger("limit", "42")).toBe(42);
		expect(parseNonNegativeInteger("limit", undefined)).toBeUndefined();
	});

	test("anything else is a usage error naming the option", () => {
		expect(() => parseNonNegativeInteger("limit", "-1")).toThrow(/--limit/);
		expect(() => parseNonNegativeInteger("offset", "1.5")).toThrow(/--offset/);
		expect(() => parseNonNegativeInteger("limit", "x")).toThrow(UsageError);
	});
});

describe("resolveDbPathFromScript", () => {
	// Pretend the script lives in <dir>/util so the default lands in <dir>/out.
	const scriptUrl = pathToFileURL(path.join(dir, "util", "db-front")).href;
	const scriptDefault = path.join(dir, "out", "thedb.sqlite3");

	test("an explicit path wins and must exist", () => {
		expect(() => resolveDbPathFromScript(scriptUrl, path.join(dir, "gone.sqlite3")))
			.toThrow(/Database not found/);
		const real = path.join(dir, "real.sqlite3");
		fs.writeFileSync(real, "");
		expect(resolveDbPathFromScript(scriptUrl, real)).toBe(real);
	});

	test("$TOGETL_DB wins over the script-relative default", () => {
		fs.mkdirSync(path.dirname(scriptDefault), { recursive: true });
		fs.writeFileSync(scriptDefault, "");
		const fromEnv = path.join(dir, "env.sqlite3");
		fs.writeFileSync(fromEnv, "");
		process.env[DB_PATH_ENV] = fromEnv;
		expect(resolveDbPathFromScript(scriptUrl)).toBe(fromEnv);
		delete process.env[DB_PATH_ENV];
		expect(resolveDbPathFromScript(scriptUrl)).toBe(scriptDefault);
	});

	test("a missing default database errors with creation guidance", () => {
		fs.rmSync(scriptDefault);
		expect(() => resolveDbPathFromScript(scriptUrl)).toThrow(/Run 'make'/);
	});

	test("errorMessage unwraps Errors and passes values through", () => {
		expect(errorMessage(new Error("boom"))).toBe("boom");
		expect(errorMessage("straw")).toBe("straw");
	});
});
