<?php $PU->emitHtmlBoilerplate("Document Imports", $viewVars); ?>
<style>
form.home-search { margin: .5rem 0 1rem; }
form.home-search input[type=text] { padding: .3rem .5rem; width: 26em; border: 1px solid var(--border, #3b444d); }
form.home-search button { padding: .3rem .8rem; }
</style>

<form class="home-search" method="get" action="<?= $PU->e($PU->url('/search')) ?>">
	<input type="text" name="q" placeholder="search everything: names, descriptions, log text...">
	<button type="submit">Search</button>
</form>

<?php if( empty($imports) ): ?>
	<p class="muted">No statements are loaded. Run
		<code>util/load-togetltsv fixtures/demo/*.togetltsv</code> to populate the database.</p>
<?php else: ?>
	<table>
	<tr><th>Import (source)</th><th>File</th><th>Filename</th><th>Document (bitprint)</th><th>Statements</th></tr>
	<?php foreach( $imports as $row ): ?>
		<?php
		// File/filename/document columns come from ShowImportsPage's join;
		// old imports without the entity rows simply show blanks.
		$fileLabel = null;
		if( !empty($row['file_uri']) ) {
			$pos = strpos($row['file_uri'], ':sources:');
			$fileLabel = $pos !== false ? substr($row['file_uri'], $pos + 9) : $PU->shortUri($row['file_uri']);
		}
		$docLabel = null;
		if( !empty($row['document_uri']) ) {
			$doc = $row['document_uri'];
			$pos = strpos($doc, ':');
			$tail = $pos !== false ? substr($doc, $pos + 1) : $doc;
			$dot = strpos($tail, '.');
			if( $dot !== false ) $tail = substr($tail, 0, $dot).'…';
			$docLabel = strlen($tail) > 14 ? substr($tail, 0, 14).'…' : $tail;
		}
		$filename = !empty($row['filename']) ? TOGoS_TS1010_Parts::literalText($row['filename']) : null;
		?>
		<tr>
			<td><a href="<?= $PU->e($PU->importUrl($row['source'])) ?>">
				<?= $PU->e($PU->shortUri($row['source'])) ?></a></td>
			<td><?php if( $fileLabel !== null ): ?>
				<a href="<?= $PU->e($PU->aboutUrl($row['file_uri'])) ?>"><?= $PU->e($fileLabel) ?></a>
			<?php else: ?><span class="muted">—</span><?php endif; ?></td>
			<td><?= $PU->e($filename ?? '—') ?></td>
			<td><?php if( !empty($row['document_uri']) ): ?>
				<a href="<?= $PU->e($PU->aboutUrl($row['document_uri'])) ?>"
					title="<?= $PU->e($row['document_uri']) ?>"><?= $PU->e($docLabel) ?></a>
			<?php else: ?><span class="muted">—</span><?php endif; ?></td>
			<td><?= $PU->e($row['statement_count']) ?></td>
		</tr>
	<?php endforeach; ?>
	</table>
<?php endif; ?>

<?php $PU->emitHtmlFooter(); ?>
