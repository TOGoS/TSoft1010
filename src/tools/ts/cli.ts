import * as fs from "node:fs";
import * as path from "node:path";
import { fileURLToPath } from "node:url";

export const DB_PATH_ENV_VAR = "TOGETL_DB";

export class UsageError extends Error {
	constructor(message: string) {
		super(message);
		this.name = "UsageError";
	}
}

export function errorMessage(error: unknown): string {
	return error instanceof Error ? error.message : String(error);
}

export interface ParsedArgs {
	options: Map<string, string>;
	flags: Set<string>;
	positionals: string[];
}

export interface ArgSpec {
	options?: readonly string[];
	flags?: readonly string[];
}

/**
 * Parse --option=value and --flag arguments. Options may only be written with
 * an equals sign; that keeps SQL and other values from being mistaken for
 * flags or split by the shell.
 */
export function parseArgs(argv: readonly string[], spec: ArgSpec = {}): ParsedArgs {
	const optionNames = new Set(spec.options ?? []);
	const flagNames = new Set(spec.flags ?? []);
	const options = new Map<string, string>();
	const flags = new Set<string>();
	const positionals: string[] = [];
	let parseOptions = true;

	for( const arg of argv ) {
		if( parseOptions && arg === "--" ) {
			parseOptions = false;
			continue;
		}

		if( parseOptions && arg.startsWith("--") ) {
			const equals = arg.indexOf("=");
			if( equals < 0 ) {
				const name = arg.slice(2);
				if( name === "help" || flagNames.has(name) ) {
					flags.add(name);
					continue;
				}
				if( optionNames.has(name) ) {
					throw new UsageError(`--${name} requires a value: --${name}=<value>`);
				}
				throw new UsageError(`Unknown option: --${name}`);
			}
			const name = arg.slice(2, equals);
			if( !optionNames.has(name) ) {
				throw new UsageError(`Unknown option: --${name}`);
			}
			options.set(name, arg.slice(equals + 1));
			continue;
		}

		if( parseOptions && arg === "-h" ) {
			flags.add("help");
			continue;
		}

		if( parseOptions && arg.startsWith("-") && arg !== "-" ) {
			throw new UsageError(`Unknown option: ${arg}`);
		}

		positionals.push(arg);
	}

	return { options, flags, positionals };
}

export function parseNonNegativeInteger(name: string, value: string | undefined): number | undefined {
	if( value === undefined ) return undefined;
	if( !/^\d+$/.test(value) ) {
		throw new UsageError(`--${name} must be a non-negative integer`);
	}
	return parseInt(value, 10);
}

/**
 * Resolve the database path for a CLI entry point: explicit --db, then the
 * TOGETL_DB environment variable, then out/thedb.sqlite3 next to the script.
 * The file must already exist; the tools never create an empty database.
 */
export function resolveDbPathFromScript(scriptUrl: string, explicitPath?: string): string {
	const dbPath = explicitPath
		|| process.env[DB_PATH_ENV_VAR]
		|| path.resolve(path.dirname(fileURLToPath(scriptUrl)), "../out/thedb.sqlite3");

	if( !fs.existsSync(dbPath) ) {
		throw new Error(
			`Database not found: ${dbPath}\n` +
			`Run 'make' to create it, pass --db=<path>, or set ${DB_PATH_ENV_VAR}.`
		);
	}
	return dbPath;
}
