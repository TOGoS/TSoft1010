<?php /*
	Row-per-part list layout: rows are fixed-preference-width flex items that
	wrap into columns on wide screens (structurally the card grid, wider
	cards), shrink on narrow ones, and overflow to a horizontal scroll below
	the min-width floor.

	Row anatomy:
	  part-row-body   the title/description/images region
	    part-row-head   id+name, spans the body's full width, banner-styled
	    part-row-flow   text and images share a line only when the text's
	                    PREFERRED width (longest hard-broken line; prose =
	                    all of it) plus the cluster fits -- no squeezing;
	                    otherwise text spans the full width and the cluster
	                    sits below, bottom-right-aligned
	  part-row-images uses flex-direction: row-reverse so the first-listed
	    (primary openscad) rendering sits against the right edge and extras
	    grow leftward; DOM order stays primary-first.
	  part-row-files  ALWAYS-present files/links box on the right (headers
	    only appear with content), stretched to the row's full height with a
	    left border acting as the section separator, so image alignment and
	    the header banner's bleed both terminate at a consistent line.

	Vars: $rows, $PU. Consumes TOGoS_TS1010_Parts::partRows output.
	Self-contained styles; removable as one unit.
	@see TOGoS_TS1010_PageAction_ShowPartsPage
*/ ?>
<style>
.part-list { display: flex; flex-wrap: wrap; gap: .7rem; overflow-x: auto; }
/* Spacing philosophy: the row container carries NO padding, so stretched
   children (the files column) reach its full height and the banner reaches
   its edges; every leaf brings its own padding. No negative margins; block
   (non-auto) margins only appear as symmetric pairs on text elements.
   Image placement is box-based (flex, not float -- CSS has no bottom float)
   and want-size driven: .pdesc's flex-basis is min(max-content, 100%), i.e.
   the description's own preferred width (its longest hard-broken line; for
   wrapping prose, effectively "everything", so prose stacks). Text and
   images share a line ONLY when the text's wanted width plus the cluster
   fit without shrinking either; otherwise the text takes the full width
   and the cluster moves below it, right-aligned (auto margin).
   align-items:flex-end puts a same-line cluster at the text's bottom. */
.prow { flex: 0 1 52rem; min-width: 38rem; display: flex; align-items: flex-start;
	border: 1px solid var(--border, #3b444d); background: var(--panel, #232930); }
.prow .part-row-body { flex: 1 1 24em; min-width: 20em; align-self: stretch;
	background: var(--row-bg, #171b20); }
.prow .part-row-head { padding: .55rem .9rem .5rem .8rem; background: var(--head-bg, #2b333b);
	border-bottom: 1px solid var(--border, #3b444d); }
.prow .pid { font-family: ui-monospace, monospace; font-weight: 600; font-size: 1.05rem; color: var(--heading, #cfd8de); }
.prow .pname { color: var(--heading, #cfd8de); }
.prow .obsolete-mark { margin-left: .5em; font-size: .68rem; font-weight: 600; text-transform: uppercase;
	letter-spacing: .04em; color: #d1a58f; border: 1px solid #d1a58f66; border-radius: .3rem;
	padding: .05rem .4rem; vertical-align: baseline; }
/* right inset (.6) deliberately matches top/bottom so a stacked cluster's
   corner spacing is uniform; left stays .8 to align text with the banner */
.prow .part-row-flow { display: flex; flex-wrap: wrap; align-items: flex-end; gap: .8rem;
	padding: .6rem .6rem .6rem .8rem; }
.prow .pdesc { flex: 1 1 min(max-content, 100%); min-width: 0; }
.prow .pdesc p { margin: .25rem 0; }
.prow .part-row-images { flex: 0 0 auto; display: flex; flex-direction: row-reverse;
	flex-wrap: wrap; gap: .4rem; max-width: 15em; margin-left: auto; }
.prow .part-row-images a { line-height: 0; }
.prow .part-row-images img { max-height: 110px; max-width: 110px; object-fit: contain; border: 1px solid var(--border, #3b444d); background: var(--panel-alt, #2b333b); }
.prow .part-row-files { flex: 0 0 11.5rem; align-self: stretch; border-left: 1px solid var(--border, #3b444d);
	background: var(--files-bg, #232930);
	padding: .65rem .8rem; font-size: .85rem; overflow-wrap: break-word; }
.prow .part-row-files h3 { font-size: .8rem; text-transform: uppercase; letter-spacing: .03em; color: var(--muted, #98a3ad); margin: 0 0 .2rem; }
.prow .part-row-files ul { list-style: none; margin: 0 0 .5rem; padding: 0; }
.prow .part-row-files li { padding: .1rem 0; }
.prow .part-row-files a { word-break: break-all; }
</style>
<?php $DF = 'TOGoS_TS1010_DescriptionFormatter'; ?>
<div class="part-list">
<?php foreach( $rows as $row ): ?>
	<div class="prow">
		<div class="part-row-body">
			<div class="part-row-head">
				<span class="pid"><a href="<?= $PU->e($PU->aboutUrl($row['uri'])) ?>">
					<?= $PU->e($PU->shortUri($row['uri'])) ?></a></span>
				<span class="pname"><?= $PU->e($row['name'] ?: '') ?></span>
				<?php if( !empty($row['obsoleted']) ): ?><span class="obsolete-mark"
					title="Superseded by a newer revision â see this part's page for its successor chain">obsolete</span><?php endif; ?>
			</div>
			<div class="part-row-flow">
				<div class="pdesc">
					<?php foreach( $row['texts'] as $t ): ?>
						<div class="desc prose-<?= $PU->e($t['kind']) ?>" title="<?= $PU->e($PU->shortUri($t['pred'])) ?>"><span class="pk"><?= $PU->e($t['kind']) ?></span><?= $DF::toHtmlRef($t['ref'], $row['declaredType'], $row['uri']) ?></div>
					<?php endforeach; ?>
				</div>
				<?php if( $row['images'] ): ?>
					<div class="part-row-images">
						<?php foreach( $row['images'] as $img ): ?>
							<a href="<?= $PU->e($img['url']) ?>" title="<?= $PU->e($img['name']) ?>">
								<img src="<?= $PU->e($img['url']) ?>" alt="<?= $PU->e($img['name']) ?>" loading="lazy"></a>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>
			</div>
		</div>
		<div class="part-row-files">
			<?php if( $row['files'] ): ?>
				<h3>Files</h3>
				<ul>
					<?php foreach( $row['files'] as $f ): ?>
						<li><a href="<?= $PU->e($f['url']) ?>"><?= $PU->e($f['name']) ?></a></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
			<?php if( $row['links'] ): ?>
				<h3>References</h3>
				<ul>
					<?php foreach( $row['links'] as $f ): ?>
						<li><a href="<?= $PU->e($f['url']) ?>"><?= $PU->e($f['name']) ?></a></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</div>
	</div>
<?php endforeach; ?>
</div>
