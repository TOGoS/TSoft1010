<?php

/**
 * The "statements" view of one URI: every statement with it as subject,
 * grouped by predicate, plus the inbound edges ("referenced by") in full
 * table form. This is the raw counterpart to the curated nice views; all
 * three share TOGoS_TS1010_Entity's model and differ only in presentation.
 *
 * Expects a `uri` query parameter.
 *
 * @see TOGoS_TS1010_PageAction_ShowPartPage the nice counterpart.
 */
class TOGoS_TS1010_PageAction_ShowSubjectPage extends TOGoS_TS1010_PageAction
{
	protected function getTemplateName() { return 'subject'; }

	protected function getTemplateParameters() {
		$uri = $this->requireParam('uri');	// validate before touching the DB
		$entity = new TOGoS_TS1010_Entity($this->database, $uri);
		return [
			'uri' => $entity->uri,
			'byPredicate' => $entity->outboundByPredicate(),
			'count' => count($entity->rows),
			'inboundByPredicate' => $entity->inboundByPredicate(),
			'inboundCount' => count($entity->inbound),
			'isPart' => $entity->isPart(),
			'isCollection' => $entity->isCollection(),
		];
	}
}
