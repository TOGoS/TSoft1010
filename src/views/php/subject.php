<?php $PU->emitHtmlBoilerplate("Subject", $viewVars); ?>

<p>Subject: <code><?= $PU->e($uri) ?></code>
	· <span class="muted"><?= $PU->e($count) ?> outgoing, <?= $PU->e($inboundCount) ?> incoming statement(s) across all imports</span></p>

<?php if( !empty($isPart) ): ?>
	<p><a href="<?= $PU->e($PU->url('/part', ['uri' => $uri])) ?>">&#8594; Nice part view</a></p>
<?php elseif( !empty($isCollection) ): ?>
	<p><a href="<?= $PU->e($PU->url('/group', ['uri' => $uri])) ?>">&#8594; Nice set/category view</a></p>
<?php endif; ?>

<?php if( empty($byPredicate) ): ?>
	<p class="muted">No statements have this subject.</p>
<?php else: ?>
	<?php foreach( $byPredicate as $predicate => $rows ): ?>
		<h2><a href="<?= $PU->e($PU->subjectUrl($predicate)) ?>">
			<?= $PU->e($PU->shortUri($predicate)) ?></a></h2>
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

<h2 class="inbound-h">Referenced by<?php if( $inboundCount ): ?> <span class="muted">(<?= $PU->e($inboundCount) ?>)</span><?php endif; ?></h2>
<?php if( empty($inboundByPredicate) ): ?>
	<p class="muted">Nothing points at this URI.</p>
<?php else: ?>
	<?php foreach( $inboundByPredicate as $predicate => $rows ): ?>
		<h3><a href="<?= $PU->e($PU->subjectUrl($predicate)) ?>">
			<?= $PU->e($PU->shortUri($predicate)) ?></a> <span class="muted">from</span></h3>
		<table>
		<tr><th>Subject</th><th>Import</th><th>Location</th></tr>
		<?php foreach( $rows as $row ): ?>
			<tr>
				<td><?= $PU->refLink($row['subject']) ?></td>
				<td><a href="<?= $PU->e($PU->importUrl($row['source'])) ?>">
					<?= $PU->e($PU->shortUri($row['source'])) ?></a></td>
				<td><code><?= $PU->e($row['location']) ?></code></td>
			</tr>
		<?php endforeach; ?>
		</table>
	<?php endforeach; ?>
<?php endif; ?>

<?php $PU->emitHtmlFooter(); ?>
