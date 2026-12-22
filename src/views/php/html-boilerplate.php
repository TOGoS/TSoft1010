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
</header>
<main>
<h1><?= $PU->e($title) ?></h1>
