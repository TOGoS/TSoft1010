<?php /*
	"Nice view" header block for a subject: type badge + muted URI line (plus a
	link to the full statement list, given $count), summary, formatted
	description texts, status chips, membership/see-also links, inline
	renderings, file downloads, and reference links.
	Vars: $uri, $count, $typeLabel, $summary, $texts, $statuses, $memberOf,
	$seeAlso, $images, $imagesHeading, $downloads, $links, $fallbackType,
	$PU. Inbound edges are the about page's business, not this header's.
	($summary is a raw IDB-ref literal; $texts are Parts::proseBlocks()
	triples -- each block's embedded media type wins over $fallbackType;
	$statuses are Parts::statusClaims() rows: undated direct claim first,
	then dated observations newest-first, undated observation refs last.
	$memberOf/$seeAlso are ['label','url'|null,'pending'] pairs;
	$images/$downloads/$links are ['url','name','pending'] pairs. A non-null
	'pending' pipeline tail is surfaced with pendingNote() since the href
	only carries the head.)
	Self-contained styles; removable as one unit.
*/ ?>
<style>
/* Meta line: parallel facts as list items; the separator dots are
   decorative CSS (::before), invisible to assistive tech, so screen
   readers announce discrete items instead of punctuation. */
ul.meta { list-style: none; margin: .25rem 0 .55rem;
	display: flex; flex-wrap: wrap; align-items: baseline; gap: .5rem;
	color: var(--muted, #98a3ad); }
ul.meta li { display: flex; align-items: baseline; gap: .5rem; }
ul.meta li + li::before { content: '\00b7'; color: var(--border, #3b444d); }
ul.meta a { color: inherit; }
.nice-head .subtitle { color: var(--muted, #98a3ad); margin: .1rem 0 .6rem; }
.nice-head .stype { font-weight: 600; color: var(--heading, #cfd8de); }
.nice-head .thumbs { display: flex; flex-wrap: wrap; gap: .5rem; margin: .6rem 0; }
.nice-head .thumbs a { line-height: 0; }
.nice-head .thumbs img { max-height: 160px; max-width: 160px; object-fit: contain; border: 1px solid var(--border, #3b444d); background: var(--panel-alt, #2b333b); }
.nice-head .filelist { list-style: none; margin: .4rem 0; }
.nice-head .filelist li { padding: .1rem 0; }
/* Description band: full-bleed --text-bg well; leaves bring padding */
main > .nice-head { padding-inline: 0; }
.nice-head > * { padding-inline: 1.25rem; }
/* No border: the color shift alone delineates the band -- the page is
   busy enough, and the header/nav manages without rules (architect). */
.nice-head > .text-band {
	padding-inline: 0;
	margin: 0;
	background: var(--text-bg, #10151a);
}
.text-band .subtitle { margin: 0; padding: .5rem 1.25rem 0; }
.text-band .desc { padding: .45rem 1.25rem .5rem; }
.nice-head .obs-label { color: #d1a58f; }
.nice-head .obs-arrow { color: var(--muted, #98a3ad); padding: 0 .3em; }
/* Status chips: the claim's value (ellipsised — prose results happen)
   plus its as-of time; reified ones link to the observation node. */
.nice-head .statuses { display: flex; flex-wrap: wrap; align-items: baseline; gap: .4rem;
	margin: 0 0 .6rem; color: var(--muted, #98a3ad); }
.nice-head .status { display: inline-flex; align-items: baseline; gap: .45rem;
	max-width: 26rem; border: 1px solid var(--border, #3b444d); border-radius: .35rem;
	padding: .05rem .5rem; font-size: .82rem; color: inherit; text-decoration: none; }
/* no color here: base.css .status-* tints paint .val, a local color would
   outrank them (equal specificity, later source) and flatten the chips */
.nice-head .statuses .val { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.nice-head .statuses .when { font-family: ui-monospace, monospace; font-size: .92em; }
.nice-head a.status:hover { border-color: var(--link, #6cb6ff); }
.nice-head a.status:hover .val { color: var(--link, #6cb6ff); }
/* Sub-tasks table: compact, sits under the description band. Ref cell is
   monospace (a nice display ref); the title cell carries the prose. */
.nice-head table.subtasks { margin: 0; }
.nice-head table.subtasks th, .nice-head table.subtasks td { padding: .2rem .5rem; }
.nice-head .subtasks .subref { font-family: ui-monospace, monospace; white-space: nowrap; }
.nice-head .subtasks .subttl { color: var(--heading, #cfd8de); }
.nice-head table.subtasks th[colspan="2"] { text-align: center; }
.nice-head .subtasks .substatus { text-align: right; }
.nice-head .subtasks .substatus .val { font-weight: 600; }
.nice-head .subtasks .subwhen { text-align: left; font-family: ui-monospace, monospace; font-size: .82em; color: var(--muted, #98a3ad); }
</style>
<div class="nice-head">
	<?php
	/* One shared builder for refLink-shaped entries (['label','url'|null,
	   'ref'?, 'chain'?]): chains implode with arrows, url-nulls become
	   literals or popovers. Used by both the meta line and the remaining
	   link rows below -- plain braces, no alternative-syntax mazes. */
	$renderLink = function( $link ) use( $PU ) {
		if( $link['url'] !== null ) {
			$chain = !empty($link['chain']) ? $link['chain'] : [$link];
			$segs = [];
			foreach( $chain as $c )
				$segs[] = '<a href="'.$PU->e($c['url']).'">'.$PU->e($c['label']).'</a>';
			$out = implode('<span class="obs-arrow">&#8594;</span>', $segs);
		}
		elseif( isset($link['ref']) )
			$out = $PU->literalPopover($link['ref'], $link['label']);
		else
			$out = '<span class="literal">'.$PU->e($link['label']).'</span>';
		return $out.(!empty($link['pending']) ? ' '.$PU->pendingNote($link['pending']) : '');
	};
	$joinLinks = function( $links ) use( $renderLink ) {
		$segs = [];
		foreach( $links as $l ) $segs[] = $renderLink($l);
		return implode(', ', $segs);
	};
	?><ul class="meta">
	<?php if( !empty($typeLabel) ): ?><li><span class="stype"><?= $PU->e($typeLabel) ?></span></li><?php endif; ?>
	<li><code><?= $PU->e($uri) ?></code></li>
	<?php if( !empty($obsoletedBy) ): ?><li><strong class="obs-label">Obsoleted by:</strong> <?= $joinLinks($obsoletedBy) ?></li><?php endif; ?>
	<?php if( !empty($obsoletes) ): ?><li>Obsoletes: <?= $joinLinks($obsoletes) ?></li><?php endif; ?>
	<?php if( !empty($seeAlso) ): ?><li>See also: <?= $joinLinks($seeAlso) ?></li><?php endif; ?>
	<li><a href="<?= $PU->e($PU->aboutUrl($uri, 'statements')) ?>">full statements (<?= $PU->e($count) ?>)</a></li>
	</ul>

	<?php if( !empty($statuses) ): ?>
	<p class="statuses"><strong>Status:</strong><?php
		foreach( $statuses as $s ) {
			$tint = TOGoS_TS1010_Parts::statusChipClass($s['value']);
			$inner = '<span class="val">'.$PU->e($s['value']).'</span>';
			if( $s['time'] !== null ) $inner .= '<span class="when">'.$PU->e($s['time']).'</span>';
			if( $s['observation'] !== null )
				echo '<a class="status'.($tint !== '' ? ' '.$tint : '').'" href="'
					.$PU->e($PU->aboutUrl($s['observation'])).'" title="'
					.$PU->e($PU->shortRef($s['observation'])).'">'.$inner.'</a>';
			else echo '<span class="status'.($tint !== '' ? ' '.$tint : '').'">'.$inner.'</span>';
		}
	?></p>
	<?php endif; ?>

	<?php $DF = 'TOGoS_TS1010_DescriptionFormatter'; ?>
	<?php $band = !empty($summary) || !empty($texts); if( $band ): ?><div class="text-band"><?php endif; ?>
	<?php if( $summary ): ?><p class="subtitle"><?= $DF::toHtmlRef($summary, $fallbackType, $uri) ?></p><?php endif; ?>
	<?php foreach( $texts as $t ): ?><div class="desc prose-<?= $PU->e($t['kind']) ?>"
		title="<?= $PU->e($PU->shortRef($t['pred'])) ?>"><span class="pk"><?= $PU->e($t['kind']) ?></span><?= $DF::toHtmlRef($t['ref'], $fallbackType, $uri) ?></div><?php endforeach; ?>
	<?php if( $band ): ?></div><?php endif; ?>

	<?php /* Sub-tasks/sub-projects: compact table, relationship-driven so
		any child that declares workshop:subtaskOf of this subject appears,
		whatever its rdf:type. Name cell uses the same type-aware display
		ref as the header title (WSPROJECT-/WSTASK- once enough is known). */ ?>
	<?php if( !empty($subtasks) ): ?>
	<table class="subtasks">
		<tr><th>Sub-task</th><th>Title</th><th colspan="2">Status</th></tr>
		<?php foreach( $subtasks as $st ): ?>
		<tr>
			<td><a class="subref" href="<?= $PU->e($PU->aboutUrl($st['uri'])) ?>"><?= $PU->e($st['display']) ?></a></td>
			<td class="subttl"><?= $PU->e($st['title'] ?? '') ?></td>
			<?php /* status and date in separate columns: the words meet
				at the center seam, so neither column's widths jitter the
				other (owner call). Tint rides the status cell; base.css
				.status-* paints the .val inside. */ ?>
			<td class="substatus <?php
				echo $st['status'] === null ? '' : TOGoS_TS1010_Parts::statusChipClass($st['status']['value']); ?>">
			<?php
				if( $st['status'] === null ) echo '<span class="muted">—</span>';
				else echo '<span class="val">'.$PU->e($st['status']['value']).'</span>';
			?></td>
			<td class="subwhen"><?= $st['status'] === null ? '' : $PU->e($st['status']['time'] ?? '') ?></td>
		</tr>
		<?php endforeach; ?>
	</table>
	<?php endif; ?>

	<?php if( !empty($memberOf) ): ?><p>Member of: <?= $joinLinks($memberOf) ?></p><?php endif; ?>

	<?php if( $images ): $PU->emitSectionStart($imagesHeading ?? 'Pictures', true, count($images)); ?>
		<div class="thumbs">
			<?php foreach( $images as $img ): ?>
				<a href="<?= $PU->e($img['url']) ?>" title="<?= $PU->e($img['name']) ?>">
					<img src="<?= $PU->e($img['url']) ?>" alt="<?= $PU->e($img['name']) ?>" loading="lazy"></a>
			<?php endforeach; ?>
		</div>
	<?php $PU->emitSectionEnd(); endif; ?>

	<?php if( $downloads ): $PU->emitSectionStart('Files', true, count($downloads)); ?>
		<ul class="filelist">
			<?php foreach( $downloads as $f ): ?>
				<li><a href="<?= $PU->e($f['url']) ?>"><?= $PU->e($f['name']) ?></a><?php
					if( !empty($f['pending']) ) echo ' '.$PU->pendingNote($f['pending']); ?></li>
			<?php endforeach; ?>
		</ul>
	<?php $PU->emitSectionEnd(); endif; ?>

	<?php if( $links ): $PU->emitSectionStart('References', true, count($links)); ?>
		<ul class="filelist">
			<?php foreach( $links as $f ): ?>
				<li><a href="<?= $PU->e($f['url']) ?>"><?= $PU->e($f['name']) ?></a><?php
					if( !empty($f['pending']) ) echo ' '.$PU->pendingNote($f['pending']); ?></li>
			<?php endforeach; ?>
		</ul>
	<?php $PU->emitSectionEnd(); endif; ?>
</div>
