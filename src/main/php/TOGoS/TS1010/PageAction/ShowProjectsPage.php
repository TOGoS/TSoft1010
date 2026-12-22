<?php

/**
 * The Projects overview: every workshop:Project (plus parentless Tasks)
 * as a compact card with its subtaskOf children nested, ordered
 * open-first then most-recent status change. All the heavy lifting is
 * Parts::projectsOverview's batched fetch; this action only adds the
 * summary counts the header line echoes.
 *
 * @see TOGoS_TS1010_Parts::projectsOverview
 * @see src/views/php/projects.php
 */
class TOGoS_TS1010_PageAction_ShowProjectsPage extends TOGoS_TS1010_PageAction
{
	protected function getTemplateName() { return 'projects'; }

	protected function getTemplateParameters() {
		$rows = TOGoS_TS1010_Parts::projectsOverview($this->pageUtil, $this->database);
		$open = $tasks = 0;
		foreach( $rows as $row ) {
			if( !$row['closed'] ) $open++;
			$tasks += count($row['children']);
		}
		return [
			'projects' => $rows,
			'openCount' => $open,
			'taskCount' => $tasks,
		];
	}
}
