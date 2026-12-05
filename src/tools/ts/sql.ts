/**
 * Small SQL scanner for the query tools.
 *
 * bun:sqlite's prepare() silently ignores everything after the first statement,
 * so callers must reject multi-statement input themselves. We also want to know
 * whether the outer query has an explicit LIMIT, without being fooled by a
 * "LIMIT" inside a string, comment, quoted identifier, or subquery.
 */

export interface SQLAnalysis {
	/** Number of non-empty statements, ignoring trailing semicolons and comments. */
	statementCount: number;
	/** True when the outer statement has a LIMIT keyword. */
	hasTopLevelLimit: boolean;
}

export function analyzeSql(sql: string): SQLAnalysis {
	let index = 0;
	let depth = 0;
	let statementHasContent = false;
	let statementCount = 0;
	let hasTopLevelLimit = false;

	const finishStatement = () => {
		if( statementHasContent ) {
			statementCount++;
			statementHasContent = false;
		}
	};

	while( index < sql.length ) {
		const char = sql[index];

		if( /\s/.test(char) ) {
			index++;
			continue;
		}

		// -- line comment
		if( char === "-" && sql[index + 1] === "-" ) {
			index += 2;
			while( index < sql.length && sql[index] !== "\n" ) index++;
			continue;
		}

		// /* block comment */
		if( char === "/" && sql[index + 1] === "*" ) {
			index += 2;
			while( index < sql.length && !(sql[index] === "*" && sql[index + 1] === "/") ) index++;
			index = Math.min(index + 2, sql.length);
			continue;
		}

		// 'string', "quoted identifier", `quoted identifier`
		if( char === "'" || char === '"' || char === "`" ) {
			const quote = char;
			statementHasContent = true;
			index++;
			while( index < sql.length ) {
				if( sql[index] === quote ) {
					if( sql[index + 1] === quote ) {
						index += 2;
						continue;
					}
					index++;
					break;
				}
				index++;
			}
			continue;
		}

		// [quoted identifier]
		if( char === "[" ) {
			statementHasContent = true;
			index++;
			while( index < sql.length && sql[index] !== "]" ) index++;
			index++;
			continue;
		}

		if( char === "(" ) {
			depth++;
			statementHasContent = true;
			index++;
			continue;
		}

		if( char === ")" ) {
			if( depth > 0 ) depth--;
			statementHasContent = true;
			index++;
			continue;
		}

		if( char === ";" ) {
			if( depth === 0 ) {
				finishStatement();
			} else {
				statementHasContent = true;
			}
			index++;
			continue;
		}

		if( /[A-Za-z_]/.test(char) ) {
			let end = index + 1;
			while( end < sql.length && /[A-Za-z0-9_$]/.test(sql[end]) ) end++;
			const word = sql.slice(index, end).toUpperCase();
			if( depth === 0 && word === "LIMIT" ) hasTopLevelLimit = true;
			statementHasContent = true;
			index = end;
			continue;
		}

		statementHasContent = true;
		index++;
	}

	finishStatement();
	return { statementCount, hasTopLevelLimit };
}
