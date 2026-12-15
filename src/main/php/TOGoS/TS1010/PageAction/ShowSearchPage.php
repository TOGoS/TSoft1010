<?php

/**
 * The whole-database search page: `?q=words` (plus `?offset=N` paging),
 * rendering TOGoS_TS1010_Search's ranked generic rows. Without a query it
 * just shows the (autofocus) form, so the nav link doubles as a landing
 * page. Word parsing reuses TOGoS_TS1010_PartFilter's grammar -- the same
 * words the /parts box would apply, minus any type gate.
 *
 * @see TOGoS_TS1010_Search
 * @see src/views/php/search.php
 */
class TOGoS_TS1010_PageAction_ShowSearchPage extends TOGoS_TS1010_PageAction
{
	protected function getTemplateName() { return 'search'; }

	protected function getTemplateParameters() {
		$raw = $this->queryParams['q'] ?? '';
		if( is_array($raw) ) {
			throw new TOGoS_TS1010_BadRequestException("Parameter 'q' repeated; one query per search");
		}
		$raw = trim(is_string($raw) ? $raw : '');
		$filter = TOGoS_TS1010_PartFilter::of(null, $raw);
		$words = $filter->words();
		$offset = 0;
		if( isset($this->queryParams['offset']) && !is_array($this->queryParams['offset']) ) {
			$offset = max(0, (int)$this->queryParams['offset']);
		}
		// Exact matches first: their subjects are excluded from the mention
		// list below (one keyed set, split by role -- the dedup model,
		// enforced in SQL so the count and paging window stay honest).
		$exactUris = $words->isEmpty()
			? []
			: TOGoS_TS1010_Search::exactMatches($this->pageUtil, $this->database, $words, $raw);
		$exact = TOGoS_TS1010_Search::resultRows(
			$this->pageUtil, $this->database, $exactUris, $words->getLiteralTexts());
		$result = $words->isEmpty()
			? ['total'=>0, 'rows'=>[]]
			: TOGoS_TS1010_Search::run($this->pageUtil, $this->database, $words, $offset,
				TOGoS_TS1010_Search::PAGE_SIZE, $exactUris);
		// Offset past the final page: serve that last page instead of an
		// empty window with nonsense range numbers (rare; costs one rerun).
		if( !$words->isEmpty() && !$result['rows'] && $result['total'] > 0 && $offset > 0 ) {
			$offset = intdiv($result['total'] - 1, TOGoS_TS1010_Search::PAGE_SIZE)
				* TOGoS_TS1010_Search::PAGE_SIZE;
			$result = TOGoS_TS1010_Search::run($this->pageUtil, $this->database, $words, $offset,
				TOGoS_TS1010_Search::PAGE_SIZE, $exactUris);
		}
		return [
			'queryText' => $raw,
			'words' => $words,
			'total' => $result['total'],
			'rows' => $result['rows'],
			'exact' => $exact,
			'offset' => $words->isEmpty() ? 0 : $offset,
			'pageSize' => TOGoS_TS1010_Search::PAGE_SIZE,
		];
	}
}
