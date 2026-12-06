<?php /*
	The one-big-table rendering of every statement involving one URI: both
	directions in the database's own shape -- subject, predicate, object,
	import, location -- one row per statement, sorted by predicate. The
	URI being viewed appears literally (as a .sthis chip, not a link) in
	whichever endpoint it occupies, so direction needs no separate sections.

	Width policy for not-super-wide screens: table-layout fixed, every cell
	ellipsis-clipped by CSS (so the full text still copies and the title
	attribute carries it), terms abbreviated via PageUtil::shortUri (incl.
	git-style `import:hex…`), and literals rendered muted-italic with a
	leading `#` link pinned outside the clip (jumps to the exact stored
	data: value — top-level data: navigation is browser-blocked, but
	copy-link works; see TODO.org for the raw-echo workaround). Literal
	hovers are rich popovers (PageUtil::literalPopover: full decoded text,
	raw value, copy button); raw strings stay in hrefs only.

	Vars: $thisUri, $outgoing (source, location, predicate, object),
	$incoming (source, location, subject, predicate), $PU.
	@see TOGoS_TS1010_PageAction_ShowAboutPage, TOGoS_TS1010_Entity
*/ ?>
<style>
.all-stmts { overflow-x: auto; }
.all-stmts table { table-layout: fixed; width: 100%; min-width: 46rem; border-collapse: collapse; }
.all-stmts th { text-align: left; font-size: .78rem; text-transform: uppercase; letter-spacing: .03em;
	color: var(--muted, #98a3ad); padding: .3rem .5rem; border-bottom: 1px solid var(--border, #3b444d); }
.all-stmts td { padding: .22rem .5rem; border-bottom: 1px solid var(--border, #3b444d); vertical-align: baseline; }
.all-stmts tbody tr:nth-child(even) { background: rgba(255, 255, 255, .02); }
/* clipping wrapper: block needed for text-overflow in table cells */
.all-stmts .cw { display: block; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.all-stmts .cw.lit { display: flex; gap: .45em; align-items: baseline; }
.all-stmts .cw.lit .lithover { flex: 0 1 auto; min-width: 1.5rem; display: inline-block;
	overflow: hidden; text-overflow: ellipsis; white-space: nowrap; max-width: 100%; }
.all-stmts .cw.lit .lithover .literal { white-space: nowrap; color: var(--muted, #98a3ad);
	font-style: italic; }
.all-stmts a.lit-ref { flex: 0 0 auto; font-size: .78rem; }
.all-stmts .sthis { font-family: ui-monospace, monospace; color: var(--heading, #cfd8de);
	background: var(--panel-alt, #2b333b); border: 1px solid var(--border, #3b444d);
	border-radius: .25em; padding: 0 .35em; }
.all-stmts code { font-size: .85em; }
</style>
<?php
$rows = [];
foreach( (array)($outgoing ?? []) as $row ) $rows[] = [
	$thisUri, $row['predicate'], $row['object'], $row['source'], $row['location'], 'subject',
];
foreach( (array)($incoming ?? []) as $row ) $rows[] = [
	$row['subject'], $row['predicate'], $thisUri, $row['source'], $row['location'], 'object',
];
/* predicate, then subject, source, location: rows of one predicate cluster
	keep their order stable and diffable. */
usort($rows, function( $a, $b ) {
	return [$a[1], $a[0], $a[3], $a[4]] <=> [$b[1], $b[0], $b[3], $b[4]];
});
?>
<div class="all-stmts">
<?php if( empty($rows) ): ?>
	<p class="muted">No statements involve this URI.</p>
<?php else: ?>
	<table>
	<colgroup><col style="width:23%"><col style="width:21%"><col style="width:27%"><col style="width:17%"><col style="width:12%"></colgroup>
	<tr><th>Subject</th><th>Predicate</th><th>Object</th><th>Import</th><th>Location</th></tr>
	<?php foreach( $rows as $r ):
		list($subject, $predicate, $object, $source, $location, $thisEnd) = $r;
		$head = TOGoS_TS1010_PageUtil::splitPipeline($object);
		// Incoming rows' object IS $thisUri (never data:), so a literal here
		// always means "outgoing row, literal value".
		$isLiteral = strpos($head[0], 'data:') === 0;
	?>
		<tr>
			<td><?php
				if( $thisEnd === 'subject' ):
					?><span class="cw"><span class="sthis" title="<?= $PU->e($subject) ?>"><?= $PU->e($PU->shortUri($subject)) ?></span></span><?php
				else:
					?><span class="cw"><?= $PU->refLink($subject) ?></span><?php
				endif; ?></td>
			<td><span class="cw"><a href="<?= $PU->e($PU->aboutUrl($predicate)) ?>"
				title="<?= $PU->e($predicate) ?>"><?= $PU->e($PU->shortUri($predicate)) ?></a></span></td>
			<td><?php
				if( $isLiteral ):
					?><span class="cw lit"><a class="lit-ref" href="<?= $PU->e($head[0]) ?>"
						title="exact stored value"><?= $PU->e($head[1] !== null ? '#|' : '#') ?></a><?=
						$PU->literalPopover($object) ?></span><?php
				elseif( $thisEnd === 'object' ):
					?><span class="cw"><span class="sthis" title="<?= $PU->e($object) ?>"><?= $PU->e($PU->shortUri($object)) ?></span></span><?php
				else:
					?><span class="cw"><?= $PU->refLink($object) ?></span><?php
				endif; ?></td>
			<td><span class="cw"><a href="<?= $PU->e($PU->importUrl($source)) ?>"
				title="<?= $PU->e($source) ?>"><?= $PU->e($PU->shortUri($source)) ?></a></span></td>
			<td><span class="cw"><code title="<?= $PU->e($location) ?>"><?= $PU->e($location) ?></code></span></td>
		</tr>
	<?php endforeach; ?>
	</table>
<?php endif; ?>
</div>
