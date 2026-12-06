<?php

/**
 * Lists the distinct sources (document imports) in the database, with the
 * file each one came from: source-file entity, original filename, and the
 * content-addressed (bitprint) document URI the import was keyed off.
 */
class TOGoS_TS1010_PageAction_ShowImportsPage extends TOGoS_TS1010_PageAction
{
	protected function getTemplateName() { return 'imports'; }

	protected function getTemplateParameters() {
		$rows = $this->database->fetchAll(
			'SELECT source, COUNT(*) AS statement_count'
			.' FROM statement GROUP BY source ORDER BY source'
		);

		// The statement table has no secondary indexes, so the import ->
		// document -> file links are joined in PHP from one scan rather than
		// SQL self-joins (which go quadratic at demo scale).
		$T = TOGoS_TS1010_Parts::TOGETL;
		$meta = $this->database->fetchAll(
			'SELECT source, subject, predicate, object FROM statement'
			.' WHERE predicate IN (?, ?, ?)',
			[$T.'sourceDocument', $T.'sourceFile', $T.'sourceFilename']
		);
		$docs = [];		// import source -> document URI
		$files = [];	// "source\0document" -> source-file entity URI
		$names = [];	// "source\0document" -> filename literal
		foreach( $meta as $row ) {
			if( $row['predicate'] === $T.'sourceDocument' && $row['subject'] === $row['source'] ) {
				$docs[$row['source']] = $row['object'];
			}
			elseif( $row['predicate'] === $T.'sourceFile' ) $files[$row['source']."\0".$row['subject']] = $row['object'];
			elseif( $row['predicate'] === $T.'sourceFilename' ) $names[$row['source']."\0".$row['subject']] = $row['object'];
		}
		foreach( $rows as &$row ) {
			$src = $row['source'];
			$row['document_uri'] = $docs[$src] ?? null;
			if( $row['document_uri'] === null ) {
				$row['file_uri'] = $row['filename'] = null;
			}
			else {
				$key = $src."\0".$row['document_uri'];
				$row['file_uri'] = $files[$key] ?? null;
				$row['filename'] = $names[$key] ?? null;
			}
		}
		return ['imports' => $rows];
	}
}
