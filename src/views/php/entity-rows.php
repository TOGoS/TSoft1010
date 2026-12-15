<?php
/* Generic entity rows: TOGoS_TS1010_Search's type-agnostic result shape
   (identity + match snippets + thumbnail). Reused by the search page now
   (twice: exact section + mention list) and by member lists wherever a
   unified list view replaces the part-specific one later -- styles live
   in base.css, not a fragment <style>, precisely because a shared
   fragment may render twice per page. $snippets[].html is pre-escaped
   by Search (matches wrapped in <mark>); everything else escaped here.
   Vars: $rows (row[]), $PU. */
?>
<ul class="entityrows">
<?php foreach( $rows as $row ):
	$label = $row['name'] !== null && $row['name'] !== '' ? $row['name'] : ($row['displayRef'] ?? $PU->shortRef($row['uri'])); ?>
	<li>
		<?php if( !empty($row['thumb']) ): ?><span class="thumb"><img src="<?= $PU->e($row['thumb']) ?>" alt="" loading="lazy"></span><?php endif; ?>
		<span class="row-id">
			<a class="rowname" href="<?= $PU->e($PU->aboutUrl($row['uri'])) ?>"><?= $PU->e($label) ?></a>
			<?php if( $row['name'] !== null && $row['name'] !== '' ): ?><span class="rowid"><?= $PU->e($row['displayRef'] ?? $PU->shortRef($row['uri'])) ?></span><?php endif; ?>
			<?php if( !empty($row['typeLabel']) ): ?><span class="rowtype"><?= $PU->e($row['typeLabel']) ?></span><?php endif; ?>
		</span>
		<?php if( $row['snippets'] ): ?>
		<ul class="snips">
			<?php foreach( $row['snippets'] as $s ): ?>
			<li><span class="predchip" title="<?= $PU->e($s['pred']) ?>"><?= $PU->e($PU->shortRef($s['pred'])) ?></span><?= $s['html'] ?></li>
			<?php endforeach; ?>
		</ul>
		<?php endif; ?>
	</li>
<?php endforeach; ?>
</ul>
