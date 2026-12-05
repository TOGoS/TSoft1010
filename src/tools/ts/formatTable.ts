/**
 * Render row objects as an aligned text table.
 *
 * Values are shown the way SQLite presents them: NULL is distinguishable from
 * an empty string, and non-scalar values are JSON encoded. Numeric columns are
 * right-aligned so magnitudes line up, and padding never adds trailing
 * whitespace.
 */

function cellText(value: unknown): string {
	if( value === null ) return "NULL";
	if( value === undefined ) return "";
	if( typeof value === "object" ) return JSON.stringify(value);
	return String(value);
}

export function formatTable(rows: readonly Record<string, unknown>[]): string {
	if( rows.length === 0 ) return "(no rows)\n";

	const columns = Object.keys(rows[0]);
	const cells = rows.map((row) => columns.map((column) => cellText(row[column])));
	const widths = columns.map((column, index) => {
		let width = column.length;
		for( const row of cells ) width = Math.max(width, row[index].length);
		return width;
	});
	const numeric = columns.map((_, index) =>
		rows.every((row) => {
			const value = row[columns[index]];
			return typeof value === "number" || value === null;
		})
	);

	const renderRow = (values: string[]) =>
		values
			.map((value, index) => numeric[index]
				? value.padStart(widths[index])
				: value.padEnd(widths[index]))
			.join(" | ")
			.trimEnd();

	const lines = [
		renderRow(columns),
		widths.map((width) => "-".repeat(width)).join("-+-"),
		...cells.map(renderRow),
	];
	return lines.join("\n") + "\n\n" + rows.length + " row(s)\n";
}
