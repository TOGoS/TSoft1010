<?php

/**
 * Loads TOGETLTSV streams into the statement table.
 *
 * Pipeline (all streaming; nothing is held in memory in full):
 *   Nife_Blob -> LineSplitter -> TOGETLTSVParser -> DBStatementInserter -> PDO
 *
 * importBlob() is the core: it does no filesystem I/O (reads any Nife_Blob), so
 * it and the stages below it are testable against an in-memory database.
 * importFile/importFiles add the file layer for the CLI.
 *
 * @see TOGoS_TS1010_TOGETLTSVParser for the five-column grammar and alias rules.
 */
class TOGoS_TS1010_TOGETLTSVImporter extends TOGoS_TS1010_Component
{
	public static function ensureSchema( PDO $pdo ) {
		$pdo->exec(
			'CREATE TABLE IF NOT EXISTS statement ('
			.'source TEXT NOT NULL,'
			.'location TEXT NOT NULL,'
			.'subject TEXT NOT NULL,'
			.'predicate TEXT NOT NULL,'
			.'object TEXT NOT NULL,'
			.'PRIMARY KEY (source, location, subject, predicate, object)'
			.')'
		);
		// The PK is source-clustered (per-import scans); pages that look up
		// across sources by subject or predicate+object need these, or they
		// degrade to full scans per query. statement_object powers reverse
		// traversal (what points AT this thing), e.g. wasGeneratedBy.
		$pdo->exec('CREATE INDEX IF NOT EXISTS statement_subject ON statement(subject)');
		$pdo->exec('CREATE INDEX IF NOT EXISTS statement_predicate_object ON statement(predicate, object)');
		$pdo->exec('CREATE INDEX IF NOT EXISTS statement_object ON statement(object)');
	}

	/**
	 * Import one stream blob into an already-open, schema-initialized PDO.
	 * Runs inside an existing transaction when the caller opened one
	 * (unit-of-work), otherwise owns its own.
	 * @param Nife_Blob $blob stream contents.
	 * @param string $label name for error messages (e.g. the source path).
	 * @return array{rows:int,skipped:int,sources:string[]}
	 */
	public function importBlob( PDO $pdo, Nife_Blob $blob, $label = '<stream>' ) {
		$inserter = new TOGoS_TS1010_DBStatementInserter($pdo);
		$parser = new TOGoS_TS1010_TOGETLTSVParser($inserter);
		$splitter = new TOGoS_TS1010_LineSplitter($parser);

		$owned = !$pdo->inTransaction();
		if( $owned ) $pdo->beginTransaction();
		try {
			$blob->writeTo($splitter);
			$splitter(null); // single EOF, injected by the driver, not the blob
			if( $owned ) $pdo->commit();
		} catch( Throwable $e ) {
			if( $owned && $pdo->inTransaction() ) $pdo->rollBack();
			else throw $e; // shared transaction: the owner decides its fate
			throw new RuntimeException("{$label}: {$e->getMessage()}", 0, $e);
		}
		return $inserter->stats() + ['sources' => $inserter->sources()];
	}

	/**
	 * Import a stream file. Convenience over importBlob for the CLI.
	 * '-' (or an explicit php:// stream) reads the pipeline; the source
	 * column comes from each line's first field, so stdin-loaded streams
	 * participate in supersede/gc exactly like file-loaded ones. The
	 * caller's original path stays the diagnostic label.
	 * @return array{rows:int,skipped:int}
	 */
	public function importFile( PDO $pdo, $path ) {
		$label = $path;
		if( $path === '-' ) $path = 'php://stdin';
		if( !is_file($path) && strncmp($path, 'php://', 6) !== 0 ) {
			throw new RuntimeException("Stream not found: {$path}");
		}
		return $this->importBlob($pdo, new Nife_FileBlob($path), $label);
	}

	/**
	 * Import several stream files into the configured database, creating the
	 * schema first. The whole run is one transaction, so a mid-load failure
	 * leaves the previous database state fully intact.
	 * @param string[] $paths
	 * @param callable|null $beforeCommit fn(PDO $pdo, string[] $sources) run
	 *   inside the same transaction after all streams are loaded (e.g.
	 *   supersede/gc work) -- see TOGoS_TS1010_GarbageCollector.
	 * @return array{rows:int,skipped:int,streams:int,sources:string[]}
	 */
	public function importFiles( array $paths, callable $beforeCommit = null ) {
		$pdo = $this->openWriter();
		self::ensureSchema($pdo);
		$rows = 0;
		$skipped = 0;
		$sources = [];
		$pdo->beginTransaction();
		try {
			foreach( $paths as $path ) {
				$result = $this->importFile($pdo, $path);
				$rows += $result['rows'];
				$skipped += $result['skipped'];
				$sources = array_merge($sources, $result['sources']);
			}
			if( $beforeCommit !== null ) $beforeCommit($pdo, array_values(array_unique($sources)));
			$pdo->commit();
		} catch( Throwable $e ) {
			if( $pdo->inTransaction() ) $pdo->rollBack();
			throw $e;
		}
		return ['rows'=>$rows, 'skipped'=>$skipped, 'streams'=>count($paths),
			'sources'=>array_values(array_unique($sources))];
	}

	/**
	 * @return PDO a writable connection to the configured database.
	 * (Database::path is shared, but that component opens read-only.)
	 * Public so standalone tools (util/gc-imports) use the same seam.
	 */
	public function openWriter() {
		$path = $this->registry->database->path();
		$dir = dirname($path);
		if( !is_dir($dir) ) mkdir($dir, 0777, true);
		$pdo = new PDO('sqlite:'.$path);
		$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
		return $pdo;
	}
}
