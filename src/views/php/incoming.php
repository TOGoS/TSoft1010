<?php /*
	Render an entity's INBOUND edges (statements whose object is this URI),
	grouped by the referencing predicate. One source of truth for both
	statements views:

	  $compact (nice views) -- one line per predicate with the distinct
	  referrer URIs as chips; no import/location detail.
	  else -- per-predicate table of Subject | Import | Location, matching
	  the outgoing tables beside it; $headingTag (default h3) sizes the
	  predicate groups when this fragment nests under a section heading.

	Vars: $inboundByPredicate (predicate => rows each with subject, source,
	location), $PU, $compact (optional bool), $headingTag (optional).
	@see TOGoS_TS1010_Entity
*/ ?>
<style>
.inbound .inb-compact { margin: .3rem 0; }
.inbound .inb-pred { color: var(--muted, #98a3ad); }
.inbound .inb-chips { display: inline; }
.inbound .inb-chips a { font-family: ui-monospace, monospace; font-size: .85rem;
	margin: 0 .2rem 0 0; text-decoration: none; }
</style>
<?php if( empty($inboundByPredicate) ): ?>
	<div class="inbound"><p class="muted">Nothing points at this URI.</p></div>
<?php else: ?>
	<div class="inbound">
	<?php if( !empty($compact) ): ?>
		<?php foreach( $inboundByPredicate as $predicate => $rows ):
			$subjects = [];
			foreach( $rows as $row ) $subjects[$row['subject']] = true;
			$subjects = array_keys($subjects);
			$shown = array_slice($subjects, 0, 12);
		?>
			<p class="inb-compact">
				<span class="inb-pred"><?= $PU->e($PU->shortUri($predicate)) ?> &#8592;</span>
				<span class="inb-chips">
					<?php foreach( $shown as $subject ): ?>
						<?= $PU->refLink($subject) ?>
					<?php endforeach; ?>
					<?php if( count($subjects) > count($shown) ): ?>
						<a href="<?= $PU->e($PU->aboutUrl($uri ?? $shown[0], 'statements')) ?>"
							title="+<?= count($subjects) - count($shown) ?> more in the statements view">
							+<?= count($subjects) - count($shown) ?></a>
					<?php endif; ?>
				</span>
			</p>
		<?php endforeach; ?>
	<?php else: $tag = $headingTag ?? 'h3'; ?>
		<?php foreach( $inboundByPredicate as $predicate => $rows ): ?>
			<<?= $tag ?>><a href="<?= $PU->e($PU->aboutUrl($predicate)) ?>">
				<?= $PU->e($PU->shortUri($predicate)) ?></a> <span class="muted">from</span></<?= $tag ?>>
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
	</div>
<?php endif; ?>
