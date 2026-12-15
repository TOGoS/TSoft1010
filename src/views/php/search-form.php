<?php
/* The shared search box (home page and /search; the parts page keeps its
   bespoke form for the layout/type extras). Vars: $PU, $action,
   $placeholder; optional: $value, $autofocus, $clearUrl.
   Styles live in base.css (.searchbar). */
?>
<form class="searchbar" method="get" action="<?= $PU->e($action) ?>">
	<input type="text" name="q" value="<?= $PU->e($value ?? '') ?>"<?= !empty($autofocus) ? ' autofocus' : '' ?>
		placeholder="<?= $PU->e($placeholder) ?>">
	<button type="submit">Search</button>
	<?php if( !empty($clearUrl) ): ?>
		<a class="clear" href="<?= $PU->e($clearUrl) ?>">clear</a>
	<?php endif; ?>
</form>
