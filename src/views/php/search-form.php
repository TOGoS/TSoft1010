<?php
/* The shared search box (site header on every page, plus the search and
   imports bodies; the parts page builds its own wider filter form around
   the same base.css .searchbar rules).
   Vars: $PU, $action; optional: $placeholder (default below), $value,
   $autofocus, $clearUrl. Styles live in base.css (.searchbar). */
$placeholder = $placeholder ?? 'search everything: names, descriptions, log text...';
?>
<form class="searchbar" method="get" action="<?= $PU->e($action) ?>">
	<input type="text" name="q" value="<?= $PU->e($value ?? '') ?>"<?= !empty($autofocus) ? ' autofocus' : '' ?>
		placeholder="<?= $PU->e($placeholder) ?>">
	<button type="submit">Search</button>
	<?php if( !empty($clearUrl) ): ?>
		<a class="clear" href="<?= $PU->e($clearUrl) ?>">clear</a>
	<?php endif; ?>
</form>
