<?php

/**
 * A "nice" view of one subject, oriented at 3D parts: heading from
 * name/title/short description, body text from comments, renderings inline,
 * STL/model files as direct links, a compact "referenced by" block, then a
 * compact all-predicates table.
 *
 * Works for any subject; non-parts just get little of the curated treatment.
 * Expects a `uri` query parameter.
 *
 * @see TOGoS_TS1010_Entity for the shared description model.
 * @see TOGoS_TS1010_Parts for the predicate vocabulary and helpers.
 */
class TOGoS_TS1010_PageAction_ShowPartPage extends TOGoS_TS1010_PageAction
{
	protected function getTemplateName() { return 'part'; }

	protected function getTemplateParameters() {
		$uri = $this->requireParam('uri');
		$entity = new TOGoS_TS1010_Entity($this->database, $uri);
		$params = $entity->describe($this->pageUtil);
		$params['printEntries'] = TOGoS_TS1010_Prints::fetchMentionsForPart(
			$this->pageUtil, $this->database, $uri);
		return $params;
	}
}
