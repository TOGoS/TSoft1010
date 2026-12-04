<?php

/**
 * One-big-page listing of the 3D printing log entries (print events, log
 * entries, anchors), newest first -- part slices, produced items, printer
 * settings, results, and photos side by side so the source TEF/Org files
 * need less manual cross-referencing.
 *
 * Optional `kind` query parameter: print | log | anchor (default: all).
 *
 * @see TOGoS_TS1010_Prints
 * @see TOGoS_TS1010_Parts counterpart ShowPartsPage
 */
class TOGoS_TS1010_PageAction_ShowPrintsPage extends TOGoS_TS1010_PageAction
{
	protected function getTemplateName() { return 'prints'; }

	protected function getTemplateParameters() {
		$kind = strtolower(trim($this->queryParams['kind'] ?? ''));
		$byKind = [
			'print' => TOGoS_TS1010_Prints::TYPE_PRINT_EVENT,
			'log' => TOGoS_TS1010_Prints::TYPE_LOG_ENTRY,
			'anchor' => TOGoS_TS1010_Prints::TYPE_ANCHOR,
		];
		if( $kind !== '' && !isset($byKind[$kind]) ) {
			throw new TOGoS_TS1010_BadRequestException("Unknown kind: $kind");
		}

		$types = $kind === '' ? array_values($byKind) : [$byKind[$kind]];
		$placeholders = implode(',', array_fill(0, count($types), '?'));
		$entries = TOGoS_TS1010_Prints::fetchEntries(
			$this->pageUtil, $this->database,
			"SELECT DISTINCT subject AS subject FROM statement"
			." WHERE predicate = ? AND object IN ($placeholders)",
			array_merge([TOGoS_TS1010_Parts::RDF_TYPE], $types)
		);
		// Counts for the kind links, computed from the full unfiltered set
		// when we are already holding it (avoids extra queries otherwise).
		$counts = [];
		if( $kind === '' ) {
			foreach( $entries as $entry ) {
				if( $entry['badge'] !== null ) $counts[$entry['badge']] = ($counts[$entry['badge']] ?? 0) + 1;
			}
		}
		return [
			'kind' => $kind,
			'counts' => $counts,
			'entries' => TOGoS_TS1010_Prints::sortEntries($entries),
		];
	}
}
