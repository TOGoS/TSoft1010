<?php

/**
 * A "nice" view of one subject, oriented at 3D parts: heading from
 * name/title/short description, body text from comments, renderings inline,
 * STL/model files as direct links, then a compact all-predicates table.
 *
 * Works for any subject; non-parts just get little of the curated treatment.
 * Expects a `uri` query parameter. Kept deliberately isolated (its own action
 * + template) as a candidate for rework/deletion.
 *
 * @see TOGoS_TS1010_Parts for the predicate vocabulary and helpers.
 */
class TOGoS_TS1010_PageAction_ShowPartPage extends TOGoS_TS1010_PageAction
{
	protected function getTemplateName() { return 'part'; }

	protected function getTemplateParameters() {
		$uri = $this->requireParam('uri');
		$rows = $this->database->fetchAll(
			'SELECT source, location, predicate, object FROM statement'
			.' WHERE subject = ? ORDER BY predicate, source, location',
			[$uri]
		);
		$byPred = TOGoS_TS1010_Parts::groupByPredicate($rows);

		$heading = TOGoS_TS1010_Parts::firstText($byPred, TOGoS_TS1010_Parts::NAMES)
			?: TOGoS_TS1010_Parts::firstText($byPred, TOGoS_TS1010_Parts::SUMMARY);
		$summaryText = TOGoS_TS1010_Parts::firstText($byPred, TOGoS_TS1010_Parts::SUMMARY);

		return [
			'uri' => $uri,
			'typeLabel' => TOGoS_TS1010_Parts::typeLabel($byPred),
			'heading' => $heading,
			'summary' => ($summaryText !== $heading)
				? TOGoS_TS1010_Parts::firstObject($byPred, TOGoS_TS1010_Parts::SUMMARY) : null,
			'fallbackType' => TOGoS_TS1010_Parts::firstText($byPred, [TOGoS_TS1010_Parts::CONTENT_TYPE]),
			'texts' => TOGoS_TS1010_Parts::texts($byPred, TOGoS_TS1010_Parts::TEXT),
			'images' => TOGoS_TS1010_Parts::files($byPred, TOGoS_TS1010_Parts::IMAGES),
			'downloads' => TOGoS_TS1010_Parts::files($byPred, TOGoS_TS1010_Parts::DOWNLOADS),
			'links' => TOGoS_TS1010_Parts::files($byPred, TOGoS_TS1010_Parts::LINKS),
			'seeAlso' => TOGoS_TS1010_Parts::seeAlsoLinks($this->pageUtil, $this->database, $byPred),
			'memberOf' => TOGoS_TS1010_Parts::memberOfLinks($this->pageUtil, $this->database, $uri),
			// Reverse cross-reference: print-log entries that slice/print this
			// part (gcodeRef labels, anchor IDs, notes IDs).
			'printEntries' => TOGoS_TS1010_Prints::fetchMentionsForPart($this->pageUtil, $this->database, $uri),
			'rows' => $rows,
			'count' => count($rows),
		];
	}
}
