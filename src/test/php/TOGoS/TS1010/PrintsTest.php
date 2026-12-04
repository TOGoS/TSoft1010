<?php

/**
 * Pure tests for the print-log helpers: gcode label -> part URI mapping,
 * mention narrowing, entry sorting. No database.
 *
 * @see TOGoS_TS1010_Prints
 */
class TOGoS_TS1010_PrintsTest extends TOGoS_SimplerTest_TestCase
{
	public function testPartUriForLabel() {
		$R = TOGoS_TS1010_PageUtil::PARTS_OID_ROOT;
		$this->assertEquals($R.'1404', TOGoS_TS1010_Prints::partUriForLabel('p1404a'), 'slice letter dropped');
		$this->assertEquals($R.'1404', TOGoS_TS1010_Prints::partUriForLabel('P1404'), 'case-insensitive prefix');
		$this->assertEquals($R.'609', TOGoS_TS1010_Prints::partUriForLabel('bt009c'), 'bt009 -> 609 (inverse of partIdName)');
		$this->assertEquals($R.'523', TOGoS_TS1010_Prints::partUriForLabel('gfm023'), 'gfm023 -> 523');
		$this->assertNull(TOGoS_TS1010_Prints::partUriForLabel('1404'), 'bare number: ambiguous, no mapping');
		$this->assertNull(TOGoS_TS1010_Prints::partUriForLabel('p999a'), 'p below 1000 disallowed');
		$this->assertNull(TOGoS_TS1010_Prints::partUriForLabel('thing'), 'non part-shaped label');
	}

	public function testEntryMentionsPartNarrowsOvermatch() {
		$R = TOGoS_TS1010_PageUtil::PARTS_OID_ROOT;
		$mk = function( $gcodes, $localId ) {
			return ['gcodes' => $gcodes, 'localId' => $localId];
		};
		$linked = [['label' => 'p1148a', 'uri' => $R.'1148', 'known' => true]];
		$this->assertTrue(TOGoS_TS1010_Prints::entryMentionsPart($mk($linked, 'x'), $R.'1148', 'p1148'), 'gcode ref');
		$this->assertFalse(TOGoS_TS1010_Prints::entryMentionsPart($mk($linked, 'x'), $R.'1149', 'p1149'), 'other part not matched');
		$this->assertTrue(TOGoS_TS1010_Prints::entryMentionsPart($mk([], 'bt009c'), $R.'609', 'bt009'), 'anchor ID label');
		$this->assertTrue(TOGoS_TS1010_Prints::entryMentionsPart($mk([], '20230812-p1149a'), $R.'1149', 'p1149'), 'notes ID label');
		$this->assertFalse(TOGoS_TS1010_Prints::entryMentionsPart($mk([], '20230812-p11495a'), $R.'1149', 'p1149'),
			'p11495 does not count as mentioning p1149');
	}

	public function testSortEntriesNewestFirstUndatedLast() {
		$mk = function( $localId, $date, $time = null ) {
			return ['localId' => $localId, 'date' => $date, 'time' => $time];
		};
		$sorted = TOGoS_TS1010_Prints::sortEntries([
			$mk('anchorx', null),
			$mk('20230729-x', '2023-07-29'),
			$mk('20240101T0800-KM', '2024-01-01', '08:00'),
			$mk('20240101T0700-KM', '2024-01-01', '07:00'),
		]);
		$this->assertEquals(
			['20240101T0800-KM', '20240101T0700-KM', '20230729-x', 'anchorx'],
			array_column($sorted, 'localId'), 'desc by date/time, undated last');
	}
}
