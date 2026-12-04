<?php

/**
 * A "nice" view of a PartSet or PartCategory: the shared entity description
 * (see TOGoS_TS1010_Entity), its member gallery, and the compact
 * "referenced by" block. Members come from two sources:
 *  - forward: set `general:member` objects;
 *  - reverse: parts whose `general:isMemberOf` points here (categories).
 *
 * Expects a `uri` query parameter.
 *
 * @see TOGoS_TS1010_Entity for the shared description model.
 * @see TOGoS_TS1010_Parts for the predicate vocabulary and card building.
 */
class TOGoS_TS1010_PageAction_ShowGroupPage extends TOGoS_TS1010_PageAction
{
	protected function getTemplateName() { return 'group'; }

	protected function getTemplateParameters() {
		$uri = $this->requireParam('uri');
		$entity = new TOGoS_TS1010_Entity($this->database, $uri);
		$params = $entity->describe($this->pageUtil);

		$membersSql = 'SELECT object AS subject FROM statement WHERE predicate = ? AND subject = ?'
			.' UNION SELECT subject FROM statement WHERE predicate = ? AND object = ?';
		$params['members'] = TOGoS_TS1010_Parts::partCards($this->database, $membersSql, [
			TOGoS_TS1010_Parts::MEMBER, $uri, TOGoS_TS1010_Parts::IS_MEMBER_OF, $uri,
		]);
		return $params;
	}
}
