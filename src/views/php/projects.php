<?php
/* Projects overview: one card per project, subtasks nested, open work
   first then most-recent status change (dcterms:created counts too).
   Rows come pre-sorted from Parts::projectsOverview; this fragment only
   renders. The chip is Parts::statusClaimsOrCreated's first claim, so
   a created-only subject shows a plain 'created' pill and the em-dash
   appears only with no status AND no created date. Status chips get
   their tint class from Parts::statusChipClass (base.css .status-*);
   the plain ones are 'tabled'/unknown per owner palette.
   Vars: $projects (row[]), $openCount, $taskCount, $PU.
   @see TOGoS_TS1010_PageAction_ShowProjectsPage */
$PU->emitHtmlBoilerplate("Projects", $viewVars);
$chip = function( array $row ) use ( $PU ) {
	$s = $row['status'];
	if( $s === null ) return '<span class="status plain"><span class="val muted">—</span></span>';
	$cls = TOGoS_TS1010_Parts::statusChipClass($s['value']);
	$html = '<span class="status'.($cls !== '' ? ' '.$cls : '').'">'
		.'<span class="val">'.$PU->e($s['value']).'</span>';
	if( $s['time'] !== null ) $html .= '<span class="when">'.$PU->e($s['time']).'</span>';
	return $html.'</span>';
};
?>
<style>
.projlist { display: flex; flex-direction: column; gap: .55rem; margin: .6rem 0; }
.proj { border: 1px solid var(--border, #3b444d); border-radius: .4rem;
	background: var(--row-bg, #171b20); padding: .5rem .75rem; }
.proj.closed { opacity: .72; }
.prow { display: flex; flex-wrap: wrap; align-items: baseline; gap: .6rem; }
.proj .pref { font-family: ui-monospace, monospace; font-weight: 600;
	color: var(--heading, #cfd8de); text-decoration: none; white-space: nowrap; }
.proj .pref:hover { text-decoration: underline; color: var(--link, #6cb6ff); }
.proj .ptitle { flex: 1 1 16rem; min-width: 0; }
/* No explicit width: auto-sized blocks absorb their own padding/border,
   where width:100% + padding overflows by that padding under content-box
   (no global box-sizing is set) -- the old 100% pushed sub-task chips
   past the card edge (owner eyeball catch). */
.proj .ptasks { display: flex; flex-direction: column; gap: .18rem;
	margin: .4rem 0 .1rem; padding-left: .8rem;
	border-left: 2px solid var(--border, #3b444d); }
.proj .trow { display: flex; flex-wrap: wrap; align-items: baseline; gap: .6rem; font-size: .88rem; }
.proj .trow .pref { font-weight: 500; }
.proj .trow .ptitle { color: var(--muted, #98a3ad); }
/* Chips: same visual language as the entity-page status row, but the
   color .val rules live in base.css (.status-*) -- no color set here. */
.proj .status { display: inline-flex; align-items: baseline; gap: .45rem;
	border: 1px solid var(--border, #3b444d); border-radius: .35rem;
	padding: .02rem .5rem; font-size: .8rem; }
.proj .status .when { font-family: ui-monospace, monospace; font-size: .92em; color: var(--muted, #98a3ad); }
.proj .status.plain .val { color: var(--muted, #98a3ad); }
</style>

<p class="muted"><?= $PU->e(count($projects)) ?> project-ish root(s),
	<?= $PU->e($openCount) ?> open, <?= $PU->e($taskCount) ?> nested sub-task(s) —
	open work first, then by most recent status change.</p>

<?php if( !$projects ): ?>
	<p class="muted">No projects loaded.</p>
<?php else: ?>
<div class="projlist">
<?php foreach( $projects as $p ): ?>
	<div class="proj<?= $p['closed'] ? ' closed' : '' ?>">
		<div class="prow">
			<a class="pref" href="<?= $PU->e($PU->aboutUrl($p['uri'])) ?>"><?= $PU->e($p['display']) ?></a>
			<span class="ptitle"><?= $PU->e($p['title'] ?? '') ?></span>
			<?= $chip($p) ?>
		</div>
		<?php if( !empty($p['children']) ): ?>
		<div class="ptasks">
			<?php foreach( $p['children'] as $k ): ?>
			<div class="trow">
				<a class="pref" href="<?= $PU->e($PU->aboutUrl($k['uri'])) ?>"><?= $PU->e($k['display']) ?></a>
				<span class="ptitle"><?= $PU->e($k['title'] ?? '') ?></span>
				<?= $chip($k) ?>
			</div>
			<?php endforeach; ?>
		</div>
		<?php endif; ?>
	</div>
<?php endforeach; ?>
</div>
<?php endif; ?>
<?php $PU->emitHtmlFooter(); ?>
