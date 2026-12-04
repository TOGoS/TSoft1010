<?php /*
	Compact all-statements table (predicate/object/import/location).
	Vars: $rows (source, location, predicate, object), $PU; optional
	$noHeading when embedded under a caller's own heading (details block).
*/ ?>
<?php if( empty($noHeading) ): ?><h2 class="section-h">All statements</h2><?php endif; ?>
<?php if( empty($rows) ): ?>
	<p class="muted">Nothing recorded for this subject.</p>
<?php else: ?>
	<table>
	<tr><th>Predicate</th><th>Object</th><th>Import</th><th>Location</th></tr>
	<?php foreach( $rows as $row ): ?>
		<tr>
			<td><a href="<?= $PU->e($PU->aboutUrl($row['predicate'])) ?>">
				<?= $PU->e($PU->shortUri($row['predicate'])) ?></a></td>
			<td><?= TOGoS_TS1010_Parts::objectHtml($PU, $row['object']) ?></td>
			<td><a href="<?= $PU->e($PU->importUrl($row['source'])) ?>">
				<?= $PU->e($PU->shortUri($row['source'])) ?></a></td>
			<td><code><?= $PU->e($row['location']) ?></code></td>
		</tr>
	<?php endforeach; ?>
	</table>
<?php endif; ?>
