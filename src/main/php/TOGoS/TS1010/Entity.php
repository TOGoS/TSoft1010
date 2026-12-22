<?php

/**
 * Everything the browser knows about one URI: its outgoing statements, its
 * inbound references, and the curated "nice view" fields (type badge,
 * heading, summary, description texts, media, relationship links) built from
 * the Parts:: vocabulary helpers.
 *
 * This is the shared model behind ShowPartPage, ShowGroupPage and
 * ShowSubjectPage: same facts, different presentation (nice chips vs
 * grouped statement tables). Gathering once is what lets every view offer
 * "Referenced by" without duplicating queries.
 *
 * @see TOGoS_TS1010_Parts the predicate vocabulary this reads.
 */
class TOGoS_TS1010_Entity
{
	public $uri;
	/** @var array outgoing rows (source, location, predicate, object). */
	public $rows;
	/** @var array predicate => object values, via Parts::groupByPredicate. */
	public $byPred;
	/** @var array inbound rows (source, location, subject, predicate). */
	public $inbound;

	private $db;

	public function __construct( TOGoS_TS1010_Database $db, $uri ) {
		$this->db = $db;
		$this->uri = $uri;
		$this->rows = $db->fetchAll(
			'SELECT source, location, predicate, object FROM statement'
			.' WHERE subject = ? ORDER BY predicate, source, location',
			[$uri]
		);
		$this->byPred = TOGoS_TS1010_Parts::groupByPredicate($this->rows);
		// Indexed by statement_object (see TOGETLTSVImporter::ensureSchema).
		$this->inbound = $db->fetchAll(
			'SELECT source, location, subject, predicate FROM statement'
			.' WHERE object = ? ORDER BY predicate, source, location',
			[$uri]
		);
	}

	/** Outgoing rows grouped by predicate, for the statements view. */
	public function outboundByPredicate() {
		return $this->groupRowsBy($this->rows, 'predicate');
	}

	/** Inbound rows grouped by predicate; each row names a referrer subject. */
	public function inboundByPredicate() {
		return $this->groupRowsBy($this->inbound, 'predicate');
	}

	private function groupRowsBy( array $rows, $key ) {
		$out = [];
		foreach( $rows as $row ) $out[$row[$key]][] = $row;
		return $out;
	}

	public function isPart() { return TOGoS_TS1010_Parts::isPart($this->byPred); }
	public function isCollection() { return TOGoS_TS1010_Parts::isCollection($this->byPred); }

	/**
	 * The bundle the nice-head fragment (and friends) render. Keys are the
	 * established view vars so templates are agnostic to entity kind.
	 */
	public function describe( TOGoS_TS1010_PageUtil $pu ) {
		$obs = TOGoS_TS1010_Parts::obsoletedByLinks($pu, $this->db, $this->uri);
		// Heading follows the full identity chain (names, dcterms title /
		// alternative, shortDescription) -- the same order search uses to
		// promote named subjects -- so a dcterms:title project gets its
		// title in the header, not just its ref.
		$heading = TOGoS_TS1010_Parts::firstText($this->byPred, TOGoS_TS1010_Parts::getIdentityPredicates());
		$summaryText = TOGoS_TS1010_Parts::firstText($this->byPred, TOGoS_TS1010_Parts::SUMMARY);
		return [
			'uri' => $this->uri,
			'displayRef' => $pu->displayRef($this->uri, $this->byPred[TOGoS_TS1010_Parts::RDF_TYPE] ?? []),
			'typeLabel' => TOGoS_TS1010_Parts::typeLabel($this->byPred),
			'heading' => $heading,
			'summary' => ($summaryText !== $heading)
				? TOGoS_TS1010_Parts::firstObject($this->byPred, TOGoS_TS1010_Parts::SUMMARY) : null,
			'fallbackType' => TOGoS_TS1010_Parts::firstText($this->byPred, [TOGoS_TS1010_Parts::CONTENT_TYPE]),
			'texts' => TOGoS_TS1010_Parts::proseBlocks($this->byPred),
			'subtasks' => TOGoS_TS1010_Parts::subtaskRows($pu, $this->db, $this->uri),
			'statuses' => TOGoS_TS1010_Parts::statusClaims($pu, $this->db, $this->byPred),
			'images' => TOGoS_TS1010_Parts::files($this->byPred, TOGoS_TS1010_Parts::IMAGES),
			'imagesHeading' => TOGoS_TS1010_Parts::imagesHeading($this->byPred),
			'downloads' => TOGoS_TS1010_Parts::files($this->byPred, TOGoS_TS1010_Parts::DOWNLOADS),
			'links' => TOGoS_TS1010_Parts::files($this->byPred, TOGoS_TS1010_Parts::LINKS),
			'obsoletedBy' => $obs['by'],
			'obsoletes' => $obs['of'],
			'seeAlso' => TOGoS_TS1010_Parts::seeAlsoLinks($pu, $this->byPred),
			'memberOf' => TOGoS_TS1010_Parts::memberOfLinks($pu, $this->db, $this->uri),
			'inboundByPredicate' => $this->inboundByPredicate(),
			'inboundRows' => $this->inbound,
			'inboundCount' => count($this->inbound),
			'rows' => $this->rows,
			'count' => count($this->rows),
		];
	}
}
