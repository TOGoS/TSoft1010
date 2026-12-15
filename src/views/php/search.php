<?php
// Whole-database search: form + exact-name promotion (Search::exactMatches)
// + ranked generic rows (entity-rows fragment) + paging. Landing without
// ?q is just the form.
// @see TOGoS_TS1010_PageAction_ShowSearchPage
$PU->emitHtmlBoilerplate("Search", $viewVars);
$searchUrl = $PU->url('/search');
$pageLink = function( $offset ) use ( $PU, $searchUrl, $words ) {
	return $PU->e($searchUrl.'?'.http_build_query(['q' => $words->toUserQueryText(), 'offset' => $offset]));
};
$first = $offset + 1;
$last = $offset + count($rows);
?>
<style>
.searchpage .searchbar { margin: .5rem 0; }
.searchpage .searchbar input[type=text] { padding: .3rem .5rem; width: 26em; border: 1px solid var(--border, #3b444d); }
.searchpage .searchbar button { padding: .3rem .8rem; }
.searchpage .clear { margin-left: .6rem; font-size: .85rem; }
.searchpage .paging { margin: .8rem 0; font-size: .9rem; }
.searchpage .paging a { padding: .15rem .6rem; border: 1px solid var(--border, #3b444d);
	border-radius: .35rem; text-decoration: none; }
.searchpage .paging .gap { display: inline-block; width: .75rem; }
/* The named thing, set apart above the mention list; accent edge only. */
.searchpage .exact-match { border-left: 3px solid var(--link, #6cb6ff);
	border-radius: .15rem; padding-left: .6rem; margin: .2rem 0 1rem; }
.searchpage .exact-match .entityrows > li { border-color: var(--link, #6cb6ff); }
</style>
<div class="searchpage">
<form class="searchbar" method="get" action="<?= $PU->e($searchUrl) ?>">
	<input type="text" name="q" value="<?= $PU->e($queryText) ?>" autofocus
		placeholder="search everything: names, descriptions, log text...">
	<button type="submit">Search</button>
	<?php if( $queryText !== '' ): ?>
		<a class="clear" href="<?= $PU->e($searchUrl) ?>">clear</a>
	<?php endif; ?>
</form>

<?php if( $queryText === '' ): ?>
	<p class="muted">Search matches every statement's text across all
		imported streams; results link to each subject's page.</p>
<?php elseif( $words->isEmpty() ): ?>
	<p class="muted">Nothing searchable in "<?= $PU->e($queryText) ?>".</p>
<?php else: ?>
	<?php if( $exact ): ?>
	<h2 class="section-h">Exact match</h2>
	<div class="exact-match">
		<?php $PU->emitView('entity-rows', ['rows' => $exact]); ?>
	</div>
	<?php endif; ?>
	<?php if( $total === 0 ): ?>
		<p class="muted">No <?= $exact ? 'other ' : '' ?>subjects mention
			<code><?= $PU->e($words->toUserQueryText()) ?></code>.</p>
	<?php else: ?>
	<p class="muted"><?php if( $exact ): ?>Mentions: <?php endif; ?>Subjects <?= $PU->e($first) ?>&ndash;<?= $PU->e($last) ?>
		of <?= $PU->e($total) ?> matching
		<code><?= $PU->e($words->toUserQueryText()) ?></code> (ranked by match count).</p>
		<?php $PU->emitView('entity-rows', ['rows' => $rows]); ?>
		<p class="paging">
			<?php if( $offset > 0 ): ?>
				<a href="<?= $pageLink(max(0, $offset - $pageSize)) ?>">&#8592; prev</a><span class="gap"></span>
			<?php endif; ?>
			<?php if( $last < $total ): ?>
				<a href="<?= $pageLink($offset + $pageSize) ?>">next <?= $PU->e(min($pageSize, $total - $last)) ?> &#8594;</a>
			<?php endif; ?>
		</p>
	<?php endif; ?>
<?php endif; ?>
</div>
<?php $PU->emitHtmlFooter(); ?>
