<?php

/**
 * The canonical page for one URI: everything the browser knows about it,
 * with the presentation chosen by the `view` query parameter:
 *
 *  - `nice` (default): curated heading/badge/summary, description texts,
 *    membership & see-also lines, compact "Referenced by" chips, media,
 *    files; then, when relevant, a members gallery (sets/categories) and
 *    the print-log panel (parts). Ends with a link to the full statements.
 *  - `statements`: every outgoing statement grouped by predicate, and the
 *    inbound edges in full table form (import + location included).
 *
 * This one action replaced ShowPartPage, ShowGroupPage and ShowSubjectPage:
 * they were presentations of a single model (TOGoS_TS1010_Entity), so the
 * model moved to Entity and the choice became a parameter.
 *
 * Expects a `uri` query parameter.
 *
 * @see TOGoS_TS1010_Entity
 */
class TOGoS_TS1010_PageAction_ShowAboutPage extends TOGoS_TS1010_PageAction
{
	protected function getTemplateName() { return 'about'; }

	protected function getTemplateParameters() {
		$uri = $this->requireParam('uri');	// validate before touching the DB
		$view = strtolower(trim($this->queryParams['view'] ?? 'nice'));
		if( !in_array($view, ['nice', 'statements'], true) ) {
			throw new TOGoS_TS1010_BadRequestException("Unknown view: $view");
		}
		$entity = new TOGoS_TS1010_Entity($this->database, $uri);

		if( $view === 'statements' ) {
			return [
				'view' => $view,
				'uri' => $entity->uri,
				'displayRef' => $this->pageUtil->displayRef($entity->uri, $entity->byPred[TOGoS_TS1010_Parts::RDF_TYPE] ?? []),
				'byPredicate' => $entity->outboundByPredicate(),
				'count' => count($entity->rows),
				'inboundByPredicate' => $entity->inboundByPredicate(),
				'inboundCount' => count($entity->inbound),
			];
		}

		$params = $entity->describe($this->pageUtil);
		$params['view'] = $view;
		// Members are edge-driven, not type-driven: PartSets link forward
		// (general:member), categories link INBOUND (parts' isMemberOf --
		// any category vocabulary, e.g. general:Category, works the same),
		// so anything with a membership edge gets the gallery.
		$membersSql = 'SELECT object AS subject FROM statement WHERE predicate = ? AND subject = ?'
			.' UNION SELECT subject FROM statement WHERE predicate = ? AND object = ?';
		$memberUris = $this->database->fetchAll($membersSql, [
			TOGoS_TS1010_Parts::MEMBER, $uri, TOGoS_TS1010_Parts::IS_MEMBER_OF, $uri,
		]);
		$params['showMembers'] = $entity->isCollection() || !empty($memberUris);
		if( $params['showMembers'] ) {
			$params['members'] = TOGoS_TS1010_Parts::partCards($this->database, $membersSql, [
				TOGoS_TS1010_Parts::MEMBER, $uri, TOGoS_TS1010_Parts::IS_MEMBER_OF, $uri,
			]);
		}
		if( $entity->isPart() ) {
			$params['printEntries'] = TOGoS_TS1010_Prints::fetchMentionsForPart(
				$this->pageUtil, $this->database, $uri);
		}
		return $params;
	}
}
