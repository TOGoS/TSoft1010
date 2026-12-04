<?php
// The one entity page: presentation chosen by $view ('nice' | 'statements').
// Fragments are shared by both modes (nice-head, statements-table, incoming,
// parts-grid, print-entries); the mode decides which get used and in what
// verbosity. @see TOGoS_TS1010_PageAction_ShowAboutPage
?>
<?php
$pid = $PU->shortUri($uri);
$PU->emitHtmlBoilerplate(trim($pid.(($view === 'nice' && !empty($heading) && $heading !== $pid) ? ' · '.$heading : '')), $viewVars);
?>
<?php if( $view === 'statements' ): ?>
	<p class="muted"><code><?= $PU->e($uri) ?></code>
		· <?= $PU->e($count) ?> outgoing, <?= $PU->e($inboundCount) ?> incoming statement(s)
		· <a href="<?= $PU->e($PU->aboutUrl($uri)) ?>">&#8592; Nice view</a></p>

	<h2 class="section-h">Outgoing statements</h2>
	<?php if( empty($byPredicate) ): ?>
		<p class="muted">No statements have this subject.</p>
	<?php else: ?>
		<?php foreach( $byPredicate as $predicate => $rows ): ?>
			<h3><a href="<?= $PU->e($PU->aboutUrl($predicate)) ?>">
				<?= $PU->e($PU->shortUri($predicate)) ?></a> <span class="muted">to</span></h3>
			<table>
			<tr><th>Object</th><th>Import</th><th>Location</th></tr>
			<?php foreach( $rows as $row ): ?>
				<tr>
					<td><?= $PU->refLink($row['object']) ?></td>
					<td><a href="<?= $PU->e($PU->importUrl($row['source'])) ?>">
						<?= $PU->e($PU->shortUri($row['source'])) ?></a></td>
					<td><code><?= $PU->e($row['location']) ?></code></td>
				</tr>
			<?php endforeach; ?>
			</table>
		<?php endforeach; ?>
	<?php endif; ?>

	<h2 class="section-h">Referenced by<?php if( $inboundCount ): ?> <span class="muted">(<?= $PU->e($inboundCount) ?>)</span><?php endif; ?></h2>
	<?php $PU->emitView('incoming', ['inboundByPredicate' => $inboundByPredicate, 'uri' => $uri]); ?>

<?php else: /* view=nice */ ?>
	<?php $vars = get_defined_vars(); // page params for the fragments (they do not inherit scope) ?>
	<?php $PU->emitView('nice-head', $vars); ?>

	<?php if( !empty($showMembers) ): ?>
		<h2 class="section-h">Members</h2>
		<?php if( !empty($members) ):
			$PU->emitView('parts-grid', ['parts' => $members]);
		else: ?>
			<p class="muted">No members recorded.</p>
		<?php endif; ?>
	<?php endif; ?>

	<?php if( !empty($printEntries) ): ?>
		<h2 class="section-h">Print log</h2>
		<?php $PU->emitView('print-entries', ['entries' => $printEntries]); ?>
	<?php endif; ?>

	<?php /* The two raw-ish tails, folded alike: who points here, and every
		restatement of the above. Collapsed by default so curated content
		speaks first; GcodeFile-style strays stay one click down. */ ?>
	<style>
	.stmt-details { margin: 1.1rem 0 .4rem; }
	.stmt-details > summary { cursor: pointer; color: var(--muted, #98a3ad); font-weight: 600; }
	.stmt-details[open] > summary { margin-bottom: .3rem; }
	</style>
	<?php if( !empty($inboundByPredicate) ): ?>
	<details class="stmt-details">
		<summary>Referenced by (<?= $PU->e($inboundCount) ?>)</summary>
		<?php $PU->emitView('incoming', ['inboundByPredicate' => $inboundByPredicate, 'compact' => true, 'uri' => $uri]); ?>
	</details>
	<?php endif; ?>
	<details class="stmt-details">
		<summary>All statements (<?= $PU->e($count) ?>)</summary>
		<?php $PU->emitView('statements-table', $vars + ['noHeading' => true]); ?>
	</details>
<?php endif; ?>
<?php $PU->emitHtmlFooter(); ?>
