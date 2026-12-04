<?php
// The one entity page: presentation chosen by $view ('nice' | 'statements').
// All sections share PageUtil::emitSectionStart/End (foldable by structure);
// each call site picks its own default openness. Fragments: nice-head,
// statements-table, incoming, parts-grid, print-entries.
// @see TOGoS_TS1010_PageAction_ShowAboutPage
?>
<?php
$pid = $PU->shortUri($uri);
$PU->emitHtmlBoilerplate(trim($pid.(($view === 'nice' && !empty($heading) && $heading !== $pid) ? ' · '.$heading : '')), $viewVars);
?>
<?php if( $view === 'statements' ): ?>
	<p class="muted"><code><?= $PU->e($uri) ?></code>
		· <?= $PU->e($count) ?> outgoing, <?= $PU->e($inboundCount) ?> incoming statement(s)
		· <a href="<?= $PU->e($PU->aboutUrl($uri)) ?>">&#8592; Nice view</a></p>

	<?php $PU->emitSectionStart('Outgoing statements', true, $count); ?>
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
	<?php $PU->emitSectionEnd(); ?>

	<?php $PU->emitSectionStart('Referenced by', true, $inboundCount ?: null); ?>
	<?php $PU->emitView('incoming', ['inboundByPredicate' => $inboundByPredicate, 'uri' => $uri]); ?>
	<?php $PU->emitSectionEnd(); ?>

<?php else: /* view=nice */ ?>
	<?php $vars = get_defined_vars(); // page params for the fragments (they do not inherit scope) ?>
	<?php $PU->emitView('nice-head', $vars); ?>

	<?php if( !empty($showMembers) ): $PU->emitSectionStart('Members', true, !empty($members) ? count($members) : null); ?>
		<?php if( !empty($members) ):
			$PU->emitView('parts-grid', ['parts' => $members]);
		else: ?>
			<p class="muted">No members recorded.</p>
		<?php endif; ?>
	<?php $PU->emitSectionEnd(); endif; ?>

	<?php /* Print log starts folded: useful on arrival, noisier than the
		facts it interrupts. Flip the bool to change our minds. */ ?>
	<?php if( !empty($printEntries) ): $PU->emitSectionStart('Print log', false, count($printEntries)); ?>
		<?php $PU->emitView('print-entries', ['entries' => $printEntries]); ?>
	<?php $PU->emitSectionEnd(); endif; ?>

	<?php if( !empty($inboundByPredicate) ): $PU->emitSectionStart('Referenced by', false, $inboundCount); ?>
		<?php $PU->emitView('incoming', ['inboundByPredicate' => $inboundByPredicate, 'compact' => true, 'uri' => $uri]); ?>
	<?php $PU->emitSectionEnd(); endif; ?>

	<?php /* The raw tail, both directions to match its title: the full
		outgoing table and the full incoming tables. The "Referenced by"
		chips fold above is the quick curation; this is the completeness.
		(Alternative shape on the architect's radar: split into two sibling
		folds and drop the chips — three lines' work if preferred.) */ ?>
	<?php $PU->emitSectionStart('All statements', false, $count + $inboundCount); ?>
		<h3 class="muted">All outgoing (<?= $PU->e($count) ?>)</h3>
		<?php $PU->emitView('statements-table', $vars + ['noHeading' => true]); ?>
		<h3 class="muted">All incoming (<?= $PU->e($inboundCount) ?>)</h3>
		<?php $PU->emitView('incoming', [
			'inboundByPredicate' => $inboundByPredicate, 'uri' => $uri, 'headingTag' => 'h4',
		]); ?>
	<?php $PU->emitSectionEnd(); ?>
<?php endif; ?>
<?php $PU->emitHtmlFooter(); ?>
