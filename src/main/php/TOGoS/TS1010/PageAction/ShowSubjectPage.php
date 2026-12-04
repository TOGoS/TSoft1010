<?php

/**
 * One URI: every statement ABOUT it (subject position) from every import,
 * grouped by predicate, plus the INBOUND edges -- statements from other
 * subjects pointing AT it (object position) -- since a URI's meaning in
 * this graph is half what it says and half what is said about it.
 */
class TOGoS_TS1010_PageAction_ShowSubjectPage extends TOGoS_TS1010_PageAction
{
	protected function getTemplateName() { return 'subject'; }

	protected function getTemplateParameters() {
		$uri = $this->requireParam('uri');
		$rows = $this->database->fetchAll(
			'SELECT source, location, predicate, object FROM statement'
			.' WHERE subject = ? ORDER BY predicate, source, location',
			[$uri]
		);
		$byPredicate = [];
		foreach( $rows as $row ) $byPredicate[$row['predicate']][] = $row;

		// Indexed by statement_object (see TOGETLTSVImporter::ensureSchema).
		$inbound = $this->database->fetchAll(
			'SELECT source, location, subject, predicate FROM statement'
			.' WHERE object = ? ORDER BY predicate, source, location',
			[$uri]
		);
		$inboundByPredicate = [];
		foreach( $inbound as $row ) $inboundByPredicate[$row['predicate']][] = $row;

		$objectsByPredicate = TOGoS_TS1010_Parts::groupByPredicate($rows);
		return [
			'uri' => $uri,
			'byPredicate' => $byPredicate,
			'count' => count($rows),
			'inboundByPredicate' => $inboundByPredicate,
			'inboundCount' => count($inbound),
			'isPart' => TOGoS_TS1010_Parts::isPart($objectsByPredicate),
			'isCollection' => TOGoS_TS1010_Parts::isCollection($objectsByPredicate),
		];
	}
}
