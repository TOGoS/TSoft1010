<?php /*
	"Nice view" header block for a subject: type badge + muted URI line (plus a
	link to the full statement list, given $count), summary, formatted
	description texts, membership/see-also links, inline renderings, file
	downloads, and reference links.
	Vars: $uri, $count, $typeLabel, $summary, $texts, $memberOf, $seeAlso,
	$images, $downloads, $links, $fallbackType, $PU. Optional
	$inboundByPredicate/$inboundCount render the compact "Referenced by"
	block. ($summary/$texts are raw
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
</style>
<div class="nice-head">
	<p class="muted"><?php if( !empty($typeLabel) ): ?><span class="stype"><?= $PU->e($typeLabel) ?></span> · <?php endif; ?><code><?= $PU->e($uri) ?></code>
		· <a href="<?= $PU->e($PU->aboutUrl($uri, 'statements')) ?>">full statements (<?= $PU->e($count) ?>)</a></p>

	<?php $DF = 'TOGoS_TS1010_DescriptionFormatter'; ?>
	<?php if( $summary ): ?><p class="subtitle"><?= $DF::toHtmlRef($summary, $fallbackType, $uri) ?></p><?php endif; ?>
	<?php foreach( $texts as $t ): ?><div class="desc"><?= $DF::toHtmlRef($t, $fallbackType, $uri) ?></div><?php endforeach; ?>

	<?php foreach( [['Member of', $memberOf ?? []], ['See also', $seeAlso ?? []]] as $linkRow ):
		if( empty($linkRow[1]) ) continue; ?>
		<p><?= $linkRow[0] ?>: <?php $first = true; foreach( $linkRow[1] as $link ):
			$sep = $first ? '' : ', '; $first = false;
			if( $link['url'] === null ):
				?><?= $sep ?><span class="literal"><?= $PU->e($link['label']) ?></span><?php
			else:
				?><?= $sep ?><a href="<?= $PU->e($link['url']) ?>"><?= $PU->e($link['label']) ?></a><?php
			endif;
			if( !empty($link['pending']) ) echo ' '.$PU->pendingNote($link['pending']);
		endforeach; ?>.</p>
	<?php endforeach; ?>

	<?php /* Compact inbound edges: which statements point AT this URI.
		Same fragment the statements view renders in full-table mode. */ ?>
	<?php if( !empty($inboundByPredicate) ): ?>
		<p><b>Referenced by</b> (<?= $PU->e($inboundCount ?? 0) ?>):</p>
		<?php $PU->emitView('incoming', [
			'inboundByPredicate' => $inboundByPredicate, 'compact' => true, 'uri' => $uri,
		]); ?>
	<?php endif; ?>

	<?php if( $images ): ?>
		<h2 class="section-h">Renderings</h2>
		<div class="thumbs">
			<?php foreach( $images as $img ): ?>
				<a href="<?= $PU->e($img['url']) ?>" title="<?= $PU->e($img['name']) ?>">
					<img src="<?= $PU->e($img['url']) ?>" alt="<?= $PU->e($img['name']) ?>" loading="lazy"></a>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>

	<?php if( $downloads ): ?>
		<h2 class="section-h">Files</h2>
		<ul class="filelist">
			<?php foreach( $downloads as $f ): ?>
				<li><a href="<?= $PU->e($f['url']) ?>"><?= $PU->e($f['name']) ?></a><?php
					if( !empty($f['pending']) ) echo ' '.$PU->pendingNote($f['pending']); ?></li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>

	<?php if( $links ): ?>
		<h2 class="section-h">References</h2>
		<ul class="filelist">
			<?php foreach( $links as $f ): ?>
				<li><a href="<?= $PU->e($f['url']) ?>"><?= $PU->e($f['name']) ?></a><?php
					if( !empty($f['pending']) ) echo ' '.$PU->pendingNote($f['pending']); ?></li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
</div>
