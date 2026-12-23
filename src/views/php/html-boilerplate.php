<?php /* Page <head> + opening chrome. Vars: $title, $PU */ ?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="dark">
<title><?= $PU->e($title) ?> — TSoft1010</title>
<link rel="stylesheet" href="<?= $PU->e($PU->url('/base.css')) ?>">
<script defer src="<?= $PU->e($PU->url('/lithover.js')) ?>"></script>
</head>
<body>
<header class="site">
	<a class="brand" href="<?= $PU->e($PU->url('/')) ?>"><strong>TSoft1010</strong></a>
	<nav>
		<a href="<?= $PU->e($PU->url('/imports')) ?>">Imports</a>
		<a href="<?= $PU->e($PU->url('/projects')) ?>">Projects</a>
		<a href="<?= $PU->e($PU->url('/parts')) ?>">3D Parts</a>
		<a href="<?= $PU->e($PU->url('/prints')) ?>">Prints</a>
	</nav>
	<?php /* Search is always within reach: every page, right end of this
		bar (owner ask). Same search-form fragment the body pages use, so
		it lands on /search identically; no autofocus (a page's own box
		keeps that role) and no clear link. Prefills only when the
		page's viewVars happen to carry its query text. */ ?>
	<?php $PU->emitView('search-form', [
		'action' => $PU->url('/search'),
		'placeholder' => 'search everything...',
		'value' => $queryText ?? '',
	]); ?>
</header>
<main>
<h1><?= $PU->e($title) ?></h1>
