<?php
/* Generic entity rows: TOGoS_TS1010_Search's type-agnostic result shape
   (identity + match snippets + thumbnail). Reused by the search page now
   and by member lists wherever a unified list view replaces the
   part-specific one later. $snippets[].html is pre-escaped by Search
   (matches wrapped in <mark>); everything else is escaped here.
   Vars: $rows (row[]), $PU. Self-contained styles; removable as one unit. */
?>
<style>
ul.entityrows { list-style: none; margin: .4rem 0; padding: 0; }
ul.entityrows > li { border: 1px solid var(--border, #3b444d); background: var(--row-bg, #171b20);
	border-radius: .4rem; padding: .5rem .75rem; margin: 0 0 .45rem;
	display: flex; flex-wrap: wrap; gap: .35rem .75rem; align-items: baseline; }
.entityrows .thumb { order: -1; flex: 0 0 auto; align-self: center; }
.entityrows .thumb img { max-height: 64px; max-width: 64px; object-fit: contain;
	border: 1px solid var(--border, #3b444d); background: var(--panel-alt, #2b333b); }
.entityrows .row-id { display: flex; flex-wrap: wrap; align-items: baseline; gap: .45rem; min-width: 0; }
.entityrows .rowname { color: var(--heading, #cfd8de); text-decoration: none; font-weight: 500; }
.entityrows a.rowname:hover { text-decoration: underline; }
.entityrows .rowid, .entityrows .rowtype { font-family: ui-monospace, monospace; font-size: .75rem; color: var(--muted, #98a3ad); }
.entityrows .rowtype { border: 1px solid var(--border, #3b444d); border-radius: .3rem; padding: 0 .35em; }
.entityrows .snips { flex: 1 1 100%; margin: 0; padding: 0; list-style: none; }
.entityrows .snips li { font-size: .85rem; margin: .1rem 0; overflow: hidden;
	text-overflow: ellipsis; white-space: nowrap; }
.entityrows .predchip { font-family: ui-monospace, monospace; font-size: .7rem; color: var(--muted, #98a3ad); margin-right: .4em; }
.entityrows mark { background: #3d5a26; color: var(--text, #dfe5ea); border-radius: .2em; padding: 0 .15em; }
</style>
<ul class="entityrows">
<?php foreach( $rows as $row ):
	$label = $row['name'] !== null && $row['name'] !== '' ? $row['name'] : $PU->shortUri($row['uri']); ?>
	<li>
		<?php if( !empty($row['thumb']) ): ?><span class="thumb"><img src="<?= $PU->e($row['thumb']) ?>" alt="" loading="lazy"></span><?php endif; ?>
		<span class="row-id">
			<a class="rowname" href="<?= $PU->e($PU->aboutUrl($row['uri'])) ?>"><?= $PU->e($label) ?></a>
			<?php if( $row['name'] !== null && $row['name'] !== '' ): ?><span class="rowid"><?= $PU->e($PU->shortUri($row['uri'])) ?></span><?php endif; ?>
			<?php if( !empty($row['typeLabel']) ): ?><span class="rowtype"><?= $PU->e($row['typeLabel']) ?></span><?php endif; ?>
		</span>
		<?php if( $row['snippets'] ): ?>
		<ul class="snips">
			<?php foreach( $row['snippets'] as $s ): ?>
			<li><span class="predchip" title="<?= $PU->e($s['pred']) ?>"><?= $PU->e($PU->shortUri($s['pred'])) ?></span><?= $s['html'] ?></li>
			<?php endforeach; ?>
		</ul>
		<?php endif; ?>
	</li>
<?php endforeach; ?>
</ul>
