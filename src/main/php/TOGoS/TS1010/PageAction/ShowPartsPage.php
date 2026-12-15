<?php

/**
 * A gallery of 3D parts: name, thumbnail, link to the part page -- filterable
 * and layout-switchable via TOGoS_TS1010_PartQuery
 * (`?q=...`, `?type=...`, `$format.layout=grid|list`),
 * with the "all parts" card view being simply the unfiltered, default case.
 * Includes a chip row to PartSet/PartCategory pages when unfiltered.
 * Deliberately isolated (own action + templates) as a candidate for
 * rework/deletion.
 *
 * @see TOGoS_TS1010_Parts for the predicate vocabulary and row/card building.
 */
class TOGoS_TS1010_PageAction_ShowPartsPage extends TOGoS_TS1010_PageAction
{
	protected function getTemplateName() { return 'parts'; }

	protected function getTemplateParameters() {
		$query = TOGoS_TS1010_PartQuery::fromParams($this->queryParams);
		$filter = $query->filter();
		list($subjectsSql, $params) = $filter->subjectsSql();
		$viewVars = [
			'query' => $query,
			'filter' => $filter,
			'searchWords' => $filter->words()->toUserQueryText(),
		];
		if( $query->layout() === 'list' ) {
			$viewVars['rows'] = TOGoS_TS1010_Parts::partRows($this->database, $subjectsSql, $params);
			$viewVars['parts'] = [];
		} else {
			$viewVars['parts'] = TOGoS_TS1010_Parts::partCards($this->database, $subjectsSql, $params);
			$viewVars['rows'] = [];
		}
		// Groups = explicitly typed sets/categories, plus anything a part
		// claims membership in via isMemberOf (e.g. p2470, untyped).
		$partSubjects = 'SELECT subject FROM statement WHERE predicate = ? AND object = ?';
		$groupsSubjects = 'SELECT subject FROM statement WHERE predicate = ? AND object IN (?, ?)'
			.' UNION SELECT object AS subject FROM statement WHERE predicate = ?'
			.' AND subject IN ('.$partSubjects.')';
		$groupsParams = [
			TOGoS_TS1010_Parts::RDF_TYPE, TOGoS_TS1010_Parts::TYPE_PART_SET,
			TOGoS_TS1010_Parts::TYPE_PART_CATEGORY, TOGoS_TS1010_Parts::IS_MEMBER_OF,
			TOGoS_TS1010_Parts::RDF_TYPE, TOGoS_TS1010_Parts::TYPE_PART,
		];
		if( !$filter->isFiltered() ) {
			$viewVars['groups'] = TOGoS_TS1010_Parts::partCards(
				$this->database, $groupsSubjects, $groupsParams);
		} elseif( !$filter->words()->isEmpty() && $filter->typeTerm() === null ) {
			// Search also narrows the group chips (word constraints only --
			// groups aren't Parts). With an explicit type filter the main
			// list IS the user's chosen narrowing, so chips step aside.
			list($gSql, $gParams) = $filter->wordsOnlySql($groupsSubjects, $groupsParams);
			$viewVars['groups'] = TOGoS_TS1010_Parts::partCards($this->database, $gSql, $gParams);
			$viewVars['groupsFiltered'] = true;
		} else {
			$viewVars['groups'] = [];
		}
		return $viewVars;
	}
}
