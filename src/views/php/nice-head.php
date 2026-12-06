<?php /*
	"Nice view" header block for a subject: type badge + muted URI line (plus a
	link to the full statement list, given $count), summary, formatted
	description texts, membership/see-also links, inline renderings, file
	downloads, and reference links.
	Vars: $uri, $count, $typeLabel, $summary, $texts, $memberOf, $seeAlso,
	$images, $downloads, $links, $fallbackType, $PU. Inbound edges are
	the about page's business, not this header's. ($summary/$texts are raw
	IDB-ref literals — each one's embedded media type wins over $fallbackType.
	$memberOf/$seeAlso are
	['label','url'|null,'pending'] pairs; $images/$downloads/$links are
	['url','name','pending'] pairs. A non-null 'pending' pipeline tail is
	surfaced with pendingNote() since the href only carries the head.)
	Self-contained styles; removable as one unit.
*/ ?>
<style>
.nice-head .subtitle { color: var(--muted, #98a3ad); margin: .1rem 0 .6rem; }
.nice-head .stype { font-weight: 600; color: var(--heading, #cfd8de); }
.nice-head .thumbs { display: flex; flex-wrap: wrap; gap: .5rem; margin: .6rem 0; }
.nice-head .thumbs a { line-height: 0; }
.nice-head .thumbs img { max-height: 160px; max-width: 160px; object-fit: contain; border: 1px solid var(--border, #3b444d); background: var(--panel-alt, #2b333b); }
.nice-head .filelist { list-style: none; padding: 0; margin: .4rem 0; }
.nice-head .filelist li { padding: .1rem 0; }
/* Description band: full-bleed --text-bg well; leaves bring padding */
main > .nice-head { padding-inline: 0; }
.nice-head > * { padding-inline: 1.25rem; }
/* No border: the color shift alone delineates the band -- the page is
   busy enough, and the header/nav manages without rules (architect). */
.nice-head > .text-band { padding-inline: 0; margin: .7rem 0;
	background: var(--text-bg, #171b20); }
.text-band .subtitle { margin: 0; padding: .5rem 1.25rem 0; }
.text-band .desc { padding: .45rem 1.25rem .5rem; }
.nice-head .obs-label { color: #d1a58f; }
.nice-head .obs-arrow { color: var(--muted, #98a3ad); padding: 0 .3em; }
</style>
<div class="nice-head">
	<p class="muted"><?php if( !empty($typeLabel) ): ?><span class="stype"><?= $PU->e($typeLabel) ?></span> · <?php endif; ?><code><?= $PU->e($uri) ?></code>
		· <a href="<?= $PU->e($PU->aboutUrl($uri, 'statements')) ?>">full statements (<?= $PU->e($count) ?>)</a></p>

	<?php $DF = 'TOGoS_TS1010_DescriptionFormatter'; ?>
	<?php $band = !empty($summary) || !empty($texts); if( $band ): ?><div class="text-band"><?php endif; ?>
	<?php if( $summary ): ?><p class="subtitle"><?= $DF::toHtmlRef($summary, $fallbackType, $uri) ?></p><?php endif; ?>
	<?php foreach( $texts as $t ): ?><div class="desc"><?= $DF::toHtmlRef($t, $fallbackType, $uri) ?></div><?php endforeach; ?>
	<?php if( $band ): ?></div><?php endif; ?>

	<?php foreach( [['Obsoleted by', $obsoletedBy ?? [], true], ['Obsoletes', $obsoletes ?? []], ['Member of', $memberOf ?? []], ['See also', $seeAlso ?? []]] as $linkRow ):
		if( empty($linkRow[1]) ) continue; ?>
		<p><?php if( !empty($linkRow[2]) ): ?><b class="obs-label"><?= $linkRow[0] ?></b><?php else: ?><?= $linkRow[0] ?><?php endif; ?>: <?php $first = true; foreach( $linkRow[1] as $link ):
			$sep = $first ? '' : ', '; $first = false;
			/* Flat if/elseif/else: these three cases are mutually exclusive,
			   and nesting alternative-syntax if/else/endif across ?>/<?php
			   boundaries silently mis-parses (the url!=null case rendered
			   nothing). @see 2026-12-05 fix. */
			if( $link['url'] !== null ): ?><?= $sep ?><?php
				$chain = !empty($link['chain']) ? $link['chain'] : [$link];
				$segs = [];
				foreach( $chain as $c )
					$segs[] = '<a href="'.$PU->e($c['url']).'">'.$PU->e($c['label']).'</a>';
				echo implode('<span class="obs-arrow">&#8594;</span>', $segs);
			?><?php
			elseif( isset($link['ref']) ): ?><?= $sep ?><?= $PU->literalPopover($link['ref'], $link['label']) ?><?php
			else: ?><?= $sep ?><span class="literal"><?= $PU->e($link['label']) ?></span><?php
			endif;
			if( !empty($link['pending']) ) echo ' '.$PU->pendingNote($link['pending']);
		endforeach; ?>.</p>
	<?php endforeach; ?>

	<?php if( $images ): $PU->emitSectionStart('Renderings', true, count($images)); ?>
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
