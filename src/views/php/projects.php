<?php
/* Projects overview: one card per project, subtasks nested, open work
   first then most-recent status change (dcterms:created counts too).
   Rows come pre-sorted from Parts::projectsOverview; this fragment only
   renders. The chip is PageUtil::statusChip over Parts::
   statusClaimsOrCreated's first claim, so a created-only subject shows
   a plain 'created' pill and the em-dash appears only with no status
   AND no created date.
   Vars: $projects (row[]), $openCount, $taskCount, $PU.
   @see TOGoS_TS1010_PageAction_ShowProjectsPage */
$PU->emitHtmlBoilerplate("Projects", $viewVars);
$chip = function( array $row ) use ( $PU ) {
	if( $row['status'] === null )
		return '<span class="status plain"><span class="val muted">—</span></span>';
	return $PU->statusChip($row['status']);
};
?>
<style>
.project-list { display: flex; flex-direction: column; gap: .55rem; margin: .6rem 0; }
.project-card { border: 1px solid var(--border, #3b444d); border-radius: .4rem;
	background: var(--row-bg, #171b20); padding: .5rem .75rem; }
.project-card.closed { opacity: .72; }
.project-row { display: flex; flex-wrap: wrap; align-items: baseline; gap: .6rem; }
.project-card .display-ref { font-family: ui-monospace, monospace; font-weight: 600;
	color: var(--heading, #cfd8de); text-decoration: none; white-space: nowrap; }
.project-card .display-ref:hover { text-decoration: underline; color: var(--link, #6cb6ff); }
.project-card .row-title { flex: 1 1 16rem; min-width: 0; }
/* No explicit width: auto-sized blocks absorb their own padding/border,
   where width:100% + padding overflows by that padding under content-box
   (no global box-sizing is set) -- the old 100% pushed sub-task chips
   past the card edge (owner eyeball catch). */
.project-card .subtasks { display: flex; flex-direction: column; gap: .18rem;
	margin: .4rem 0 .1rem; padding-left: .8rem;
	border-left: 2px solid var(--border, #3b444d); }
.project-card .subtask-row { display: flex; flex-wrap: wrap; align-items: baseline; gap: .6rem; font-size: .88rem; }
.project-card .subtask-row .display-ref { font-weight: 500; }
.project-card .subtask-row .row-title { color: var(--muted, #98a3ad); }
/* Chips: same visual language as the entity-page status row, but the
   color .val rules live in base.css (.status-*) -- no color set here. */
.project-card .status { display: inline-flex; align-items: baseline; gap: .45rem;
	border: 1px solid var(--border, #3b444d); border-radius: .35rem;
	padding: .02rem .5rem; font-size: .8rem; }
.project-card .status .when { font-family: ui-monospace, monospace; font-size: .92em; color: var(--muted, #98a3ad); }
.project-card .status.plain .val { color: var(--muted, #98a3ad); }
</style>

<p class="muted"><?= $PU->e(count($projects)) ?> project-ish root(s),
	<?= $PU->e($openCount) ?> open, <?= $PU->e($taskCount) ?> nested sub-task(s) —
	open work first, then by most recent status change.</p>

<?php if( !$projects ): ?>
	<p class="muted">No projects loaded.</p>
<?php else: ?>
<div class="project-list">
<?php foreach( $projects as $project ): ?>
	<div class="project-card<?= $project['closed'] ? ' closed' : '' ?>">
		<div class="project-row">
			<a class="display-ref" href="<?= $PU->e($PU->aboutUrl($project['uri'])) ?>"><?= $PU->e($project['display']) ?></a>
			<span class="row-title"><?= $PU->e($project['title'] ?? '') ?></span>
			<?= $chip($project) ?>
		</div>
		<?php if( !empty($project['children']) ): ?>
		<div class="subtasks">
			<?php foreach( $project['children'] as $subtask ): ?>
			<div class="subtask-row">
				<a class="display-ref" href="<?= $PU->e($PU->aboutUrl($subtask['uri'])) ?>"><?= $PU->e($subtask['display']) ?></a>
				<span class="row-title"><?= $PU->e($subtask['title'] ?? '') ?></span>
				<?= $chip($subtask) ?>
			</div>
			<?php endforeach; ?>
		</div>
		<?php endif; ?>
	</div>
<?php endforeach; ?>
</div>
<?php endif; ?>
<?php $PU->emitHtmlFooter(); ?>
