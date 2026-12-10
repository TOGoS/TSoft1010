<?php /*
	Shared renderer for TOGoS_TS1010_Prints::fetchEntries() output: one block
	per log entry (banner = linkable ID + kind/result badges + date/time,
	then part-slice/related-item/produced-item/parameter chips, prose, and a
	depiction cluster bottom-right like parts-list rows). Day headers when
	the date changes.
	Vars: $entries, $PU. Self-contained styles; removable as one unit.
	@see TOGoS_TS1010_PageAction_ShowPrintsPage, part-prints fragment
*/ ?>
<style>
.print-entries { display: flex; flex-direction: column; gap: .7rem; }
.print-entries h3.pday { margin: .8rem 0 0; color: var(--muted, #98a3ad); font-weight: 600;
	font-family: ui-monospace, monospace; }
.pent { border: 1px solid var(--border, #3b444d); background: var(--panel, #232930); }
.pent .pent-head { padding: .45rem .8rem .4rem; background: var(--head-bg, #2b333b);
	border-bottom: 1px solid var(--border, #3b444d); display: flex; flex-wrap: wrap;
	align-items: baseline; gap: .6rem; }
.pent .pid a { font-family: ui-monospace, monospace; font-weight: 600; color: var(--heading, #cfd8de); }
.pent .ptime { color: var(--muted, #98a3ad); font-family: ui-monospace, monospace; font-size: .85rem; }
.pent .pk { font-size: .75rem; font-weight: 600; text-transform: uppercase; letter-spacing: .03em;
	padding: .1rem .45rem; border-radius: .3rem; border: 1px solid var(--border, #3b444d); color: var(--muted, #98a3ad); }
.pent .pres-ok { color: #8fd18f; border-color: #8fd18f55; }
.pent .pres-bad { color: #d18f8f; border-color: #d18f8f55; }
.pent .pent-flow { display: flex; flex-wrap: wrap; align-items: flex-end; gap: .8rem; padding: .6rem .6rem .6rem .8rem; }
.pent .pmain { flex: 1 1 min(max-content, 100%); min-width: 0; }
.pent .chips { display: flex; flex-wrap: wrap; gap: .35rem; margin: 0 0 .5rem; }
.pent .pmain .chips:first-child { margin-bottom: .1rem; }
.pent .chip { font-family: ui-monospace, monospace; font-size: .8rem; padding: .1rem .45rem;
	border-radius: .3rem; background: var(--panel-alt, #2b333b); border: 1px solid var(--border, #3b444d); }
.pent .chip b { color: var(--muted, #98a3ad); font-weight: 600; }
.pent .chip.unresolved { border-style: dashed; color: var(--muted, #98a3ad); }
.pent .chip.part { border-color: #4a6b8a88; } /* pairs with .prender's blue */
.pent .chip.made b { color: #8fb8d1; }
.pent .pdesc p { margin: .25rem 0; }
.pent .pent-images { flex: 0 0 auto; display: flex; flex-direction: row-reverse; flex-wrap: wrap;
	gap: .4rem; max-width: 15em; margin-left: auto; }
.pent .pent-images a { line-height: 0; }
.pent .pent-images img { max-height: 110px; max-width: 110px; object-fit: contain;
	border: 1px solid var(--border, #3b444d); background: var(--panel-alt, #2b333b); }
/* renderings read as synthetic: cooler border than the photo thumbnails */
.pent .pent-images img.prender { border-color: #4a6b8a; }
</style>
<?php $DF = 'TOGoS_TS1010_DescriptionFormatter'; ?>
<div class="print-entries">
<?php $lastDay = null; ?>
<?php foreach( $entries as $entry ): ?>
	<?php if( $entry['date'] !== $lastDay ): $lastDay = $entry['date']; ?>
		<h3 class="pday"><?= $PU->e($entry['date'] ?? 'undated') ?></h3>
	<?php endif; ?>
	<div class="pent">
		<div class="pent-head">
			<span class="pid"><a href="<?= $PU->e($PU->aboutUrl($entry['uri'])) ?>">
				<?= $PU->e($entry['short']) ?></a></span>
			<?php if( $entry['time'] ): ?><span class="ptime"><?= $PU->e($entry['time']) ?></span><?php endif; ?>
			<?php if( $entry['badge'] ): ?><span class="pk"><?= $PU->e($entry['badge']) ?></span><?php endif; ?>
			<?php if( $entry['result'] !== null ): ?>
				<span class="pk <?= stripos($entry['result'], 'fail') === false && stripos($entry['result'], 'error') === false ? 'pres-ok' : 'pres-bad' ?>"
					title="result: <?= $PU->e($entry['result']) ?>">result: <?= $PU->e($entry['result']) ?></span>
			<?php endif; ?>
		</div>
		<div class="pent-flow">
			<div class="pmain">
				<?php if( $entry['gcodes'] || $entry['items'] ): ?>
					<div class="chips">
						<?php foreach( $entry['gcodes'] as $gcode ): $gl = TOGoS_TS1010_Prints::gcodeLabel($PU, $gcode); ?>
							<?php if( !empty($gcode['gcodeUri']) && $gcode['nodeKnown'] ): ?>
								<?php /* The slicing itself: the /part view is the catch-all nice view of any URI. */ ?>
								<a class="chip" href="<?= $PU->e($PU->aboutUrl($gcode['gcodeUri'])) ?>"
									title="slicing <?= $PU->e($gl) ?>"><?= $PU->e($gl) ?></a>
								<?php if( $gcode['known'] ): ?>
									<a class="chip part" href="<?= $PU->e($PU->aboutUrl($gcode['uri'])) ?>"
										title="part sliced"><?= $PU->e($PU->shortUri($gcode['uri'])) ?></a>
								<?php endif; ?>
							<?php elseif( $gcode['known'] ): ?>
								<a class="chip" href="<?= $PU->e($PU->aboutUrl($gcode['uri'])) ?>"
									title="part"><?= $PU->e($gl) ?></a>
							<?php else: ?>
								<span class="chip unresolved" title="<?= $PU->e($gcode['gcodeUri'] ? 'slicing not in DB: '.$gcode['gcodeUri'] : ($gcode['uri'] ? 'part not in DB: '.$gcode['uri'] : 'no part matches this label')) ?>"><?= $PU->e($gl) ?></span>
							<?php endif; ?>
						<?php endforeach; ?>
						<?php foreach( $entry['items'] as $item ): ?>
							<?php if( $item['uri'] ): ?>
								<a class="chip" href="<?= $PU->e($PU->aboutUrl($item['uri'])) ?>"
									title="item"><?= $PU->e($item['label']) ?></a>
							<?php else: ?>
								<span class="chip" title="item"><?= $PU->e($item['label']) ?></span>
							<?php endif; ?>
						<?php endforeach; ?>
						<?php foreach( $entry['produced'] as $item ): ?>
							<a class="chip made" href="<?= $PU->e($PU->aboutUrl($item['uri'])) ?>"
								title="item produced by this print"><b>made</b> <?= $PU->e($item['label']) ?></a>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>
				<?php if( $entry['params'] ): ?>
					<div class="chips">
						<?php foreach( $entry['params'] as $p ): ?>
							<span class="chip"><b><?= $PU->e($p['label']) ?></b> <?= $PU->e($p['value']) ?></span>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>
				<?php foreach( $entry['texts'] as $t ): ?>
					<div class="pdesc desc prose-<?= $PU->e($t['kind']) ?>" title="<?= $PU->e($PU->shortUri($t['pred'])) ?>"><span class="pk"><?= $PU->e($t['kind']) ?></span><?= $DF::toHtmlRef($t['ref'], null, $entry['uri']) ?></div>
				<?php endforeach; ?>
			</div>
			<?php if( $entry['images'] || $entry['renders'] ): ?>
				<div class="pent-images">
					<?php /* DOM order = visual right-to-left (row-reverse):
						renderings hug the right edge, photos sit left of them. */ ?>
					<?php foreach( $entry['renders'] as $ren ): ?>
						<a href="<?= $PU->e($PU->aboutUrl($ren['uri'])) ?>"
							title="openscad render: <?= $PU->e($ren['part']) ?>">
							<img class="prender" src="<?= $PU->e($ren['url']) ?>"
								alt="render of <?= $PU->e($ren['part']) ?>" loading="lazy"></a>
					<?php endforeach; ?>
					<?php foreach( $entry['images'] as $img ): ?>
						<a href="<?= $PU->e($img['url']) ?>" title="<?= $PU->e($img['name']) ?>">
							<img src="<?= $PU->e($img['url']) ?>" alt="<?= $PU->e($img['name']) ?>" loading="lazy"></a>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
		</div>
	</div>
<?php endforeach; ?>
</div>
