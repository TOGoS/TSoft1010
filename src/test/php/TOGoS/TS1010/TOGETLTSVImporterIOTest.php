<?php

/**
 * Importer tests that touch the database (and, for the file path, a temp file).
 * These are the I/O cases; the pure grammar lives in TOGETLTSVParserTest.
 * The DB is in-memory (sqlite::memory:), so no files persist between runs.
 */
class TOGoS_TS1010_TOGETLTSVImporterIOTest extends TOGoS_SimplerTest_TestCase
{
	private function importer() {
		return new TOGoS_TS1010_TOGETLTSVImporter(new TOGoS_TS1010_Registry('/tmp'));
	}

	private function memoryDb() {
		$pdo = new PDO('sqlite::memory:');
		$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
		TOGoS_TS1010_TOGETLTSVImporter::ensureSchema($pdo);
		return $pdo;
	}

	private function sampleStream() {
		$fmt = TOGoS_TS1010_TOGETLTSVParser::FORMAT_URI;
		return implode("\n", [
			"#format {$fmt}",
			'#alias togetl: tag:nuke24.net,2026-11:togetl:',
			'#alias general: tag:nuke24.net,2026-11:general:',
			'',
			'togetl:document-import:X - general:part1 general:name data:,Widget',
			'togetl:document-import:X L2C1 general:part1 general:tag data:,a',
		])."\n";
	}

	public function testImportBlob_insertsExpandedRows() {
		$pdo = $this->memoryDb();
		$result = $this->importer()->importBlob($pdo, new Nife_StringBlob($this->sampleStream()), 'mem');
		$this->assertEquals(2, $result['rows'], 'two data rows inserted');
		$this->assertEquals(0, $result['skipped'], 'no duplicates first time');

		$names = $pdo->query("SELECT object FROM statement WHERE predicate='tag:nuke24.net,2026-11:general:name'")->fetchAll(PDO::FETCH_COLUMN);
		$this->assertEquals(['data:,Widget'], $names, 'object stored expanded, literal verbatim');

		$preds = $pdo->query('SELECT COUNT(*) FROM statement')->fetchColumn();
		$this->assertEquals(2, $preds, 'row count in table');
	}

	public function testImportBlob_isIdempotent() {
		$pdo = $this->memoryDb();
		$imp = $this->importer();
		$blob = new Nife_StringBlob($this->sampleStream());
		$first = $imp->importBlob($pdo, $blob, 'mem');
		$second = $imp->importBlob($pdo, $blob, 'mem');
		$this->assertEquals(2, $first['rows'], 'first import inserts all');
		$this->assertEquals(0, $second['rows'], 'second import inserts none');
		$this->assertEquals(2, $second['skipped'], 'second import skips all as duplicates');
		$total = $pdo->query('SELECT COUNT(*) FROM statement')->fetchColumn();
		$this->assertEquals(2, $total, 'table still has two rows');
	}

	public function testImportBlob_streamsAcrossChunkBoundaries() {
		// Same stream, but delivered in awkward chunks that split lines mid-token
		// and even mid-newline, to prove the LineSplitter reassembles correctly.
		$fmt = TOGoS_TS1010_TOGETLTSVParser::FORMAT_URI;
		$full = "#format {$fmt}\n"
			."#alias togetl: tag:nuke24.net,2026-11:togetl:\n"
			."#alias gen: tag:nuke24.net,2026-11:general:\n"
			."gen:part1 L1C1 gen:name gen:p data:,Violate%20Value\n";
		// Split arbitrarily, including right before a "\n" and inside "data:,".
		$chunks = str_split($full, 7);

		$pdo = $this->memoryDb();
		$result = $this->importer()->importBlob($pdo, new Nife_CatBlob($chunks), 'chunked');
		$this->assertEquals(1, $result['rows'], 'one row reassembled across chunks');
		$row = $pdo->query('SELECT source,subject,predicate,object FROM statement')->fetch(PDO::FETCH_ASSOC);
		$this->assertEquals('tag:nuke24.net,2026-11:general:part1', $row['source'], 'source expanded');
		$this->assertEquals('data:,Violate%20Value', $row['object'], 'object intact across split');
	}

	public function testImportBlob_noTrailingNewline() {
		$fmt = TOGoS_TS1010_TOGETLTSVParser::FORMAT_URI;
		// deliberately no trailing \n on the last data line
		$stream = "#format {$fmt}\n"
			."#alias gen: tag:nuke24.net,2026-11:general:\n"
			."gen:s L1C1 gen:p1 gen:p2 data:,x";
		$pdo = $this->memoryDb();
		$result = $this->importer()->importBlob($pdo, new Nife_StringBlob($stream), 'notrail');
		$this->assertEquals(1, $result['rows'], 'unterminated final line still flushed');
	}

	public function testImportBlob_rollsBackOnBadLine() {
		$pdo = $this->memoryDb();
		$bad = "#format ".TOGoS_TS1010_TOGETLTSVParser::FORMAT_URI."\n"
			."good line\n"            // 3 columns -> invalid
			."imp L1 sub pred obj\n"; // valid
		$threw = false;
		try {
			$this->importer()->importBlob($pdo, new Nife_StringBlob($bad), 'mem');
		} catch( RuntimeException $e ) {
			$threw = true;
			$this->assertTrue(strpos($e->getMessage(), 'mem:') === 0,
				'error message is prefixed with the stream label');
		}
		$this->assertTrue($threw, 'bad column count throws');
		$total = $pdo->query('SELECT COUNT(*) FROM statement')->fetchColumn();
		$this->assertEquals(0, $total, 'transaction rolled back; nothing committed');
	}

	public function testImportFile_readsFromDisk() {
		$tmp = tempnam(sys_get_temp_dir(), 'togetltsv') ;
		$streamPath = $tmp;
		file_put_contents($streamPath, $this->sampleStream());
		$dbPath = $tmp.'.sqlite';
		try {
			$pdo = new PDO('sqlite:'.$dbPath);
			$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
			TOGoS_TS1010_TOGETLTSVImporter::ensureSchema($pdo);
			$result = $this->importer()->importFile($pdo, $streamPath);
			$this->assertEquals(2, $result['rows'], 'file rows inserted');
		} finally {
			unset($pdo);
			@unlink($streamPath);
			@unlink($dbPath);
		}
	}

	public function testImportFile_missingFileThrows() {
		$this->expectException('RuntimeException');
		$this->importer()->importFile($this->memoryDb(), '/definitely/not/a/real/file.togetltsv');
	}

	public function testImportBlob_participatesInOuterTransaction() {
		$pdo = $this->memoryDb();
		$pdo->beginTransaction();
		$result = $this->importer()->importBlob($pdo, new Nife_StringBlob($this->sampleStream()), 'mem');
		$this->assertTrue($pdo->inTransaction(), 'did not commit a transaction it did not own');
		$pdo->rollBack();
		$this->assertEquals(0, $pdo->query('SELECT COUNT(*) FROM statement')->fetchColumn(),
			'outer rollback undoes the nested import');
		$this->assertEquals(['tag:nuke24.net,2026-11:togetl:document-import:X'], $result['sources'],
			'seen sources reported, alias-expanded');
	}

	public function testImportFileAcceptsStreamsRejectsMissingFiles() {
		$pdo = $this->memoryDb();
		$result = $this->importer()->importFile($pdo, 'php://temp');
		$this->assertEquals(0, $result['rows'], 'php:// paths pass the guard (empty stream, no rows)');
		$threw = false;
		try { $this->importer()->importFile($pdo, '/nonexistent/stream.togetltsv'); }
		catch( RuntimeException $e ) { $threw = strpos($e->getMessage(), 'Stream not found') !== false; }
		$this->assertTrue($threw, 'missing regular files still rejected');
	}

	public function testCliDashReadsStreamedStdin() {
		$root = dirname(__DIR__, 5);
		$dir = sys_get_temp_dir().'/ts1010-stdin-'.getmypid();
		@mkdir($dir);
		$stream = $dir.'/s.togetltsv';
		$db = $dir.'/out.sqlite3';
		file_put_contents($stream, $this->sampleStream());
		@unlink($db);
		$cmd = 'php '.escapeshellarg($root.'/util/load-togetltsv')
			.' -o '.escapeshellarg($db).' - < '.escapeshellarg($stream).' 2>&1';
		$out = shell_exec($cmd);
		$pdo = new PDO('sqlite:'.$db);
		$n = (int)$pdo->query('SELECT COUNT(*) FROM statement')->fetchColumn();
		$this->assertEquals(2, $n, "CLI ' -' loaded piped stdin (output: ".trim($out).')');
		@unlink($db); @unlink($stream); @rmdir($dir);
	}

	public function testImportFiles_hookFailureRollsBackWholeRun() {
		$tmp = tempnam(sys_get_temp_dir(), 'ts1010gc');
		$stream = $tmp.'.togetltsv';
		$db = $tmp.'.sqlite';
		@unlink($db);
		try {
			$registry = new TOGoS_TS1010_Registry(sys_get_temp_dir(), ['TOGETL_DB' => $db]);
			$imp = new TOGoS_TS1010_TOGETLTSVImporter($registry);
			// First load: entity + row, committed normally.
			file_put_contents($stream, $this->sampleStream()
				."togetl:document-import:X - togetl:document-import:X togetl:sourceFile togetl:source:E\n");
			$res = $imp->importFiles([$stream]);
			$this->assertEquals(3, $res['rows'], 'first load committed (2 + entity row)');
			// Second run adds a row, but the hook throws -> nothing persists.
			file_put_contents($stream, $this->sampleStream()."\n"
				."togetl:document-import:Y - togetl:document-import:Y general:name data:,Extra\n");
			$threw = false;
			try {
				$imp->importFiles([$stream], function() { throw new RuntimeException('hook boom'); });
			} catch( RuntimeException $e ) { $threw = true; }
			$this->assertTrue($threw, 'hook exception surfaces');
			$check = new PDO('sqlite:'.$db);
			$this->assertEquals(3, (int)$check->query('SELECT COUNT(*) FROM statement')->fetchColumn(),
				'pre-import state intact after rolled-back run (no partial Y rows)');
		} finally {
			@unlink($stream); @unlink($db);
		}
	}
}
