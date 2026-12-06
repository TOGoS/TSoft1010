<?php /*
	Reusable part-card grid fragment. Vars: $parts (['uri','name','thumb']...), $PU.
	Render with $PU->emitView('parts-grid', ['parts' => ...]) from any page
	(gallery, set/category views). Owns its styles so it is self-contained.
*/ ?>
<style>
.gallery { display: flex; flex-wrap: wrap; gap: .8rem; }
.card { width: 170px; border: 1px solid var(--border, #3b444d); background: var(--panel-alt, #2b333b); padding: .4rem; text-align: center; }
.card a.thumb { display: block; line-height: 0; height: 130px; }
.card img { max-height: 130px; max-width: 100%; object-fit: contain; }
.card .noimg { display: flex; align-items: center; justify-content: center; height: 130px; color: var(--muted, #98a3ad); background: var(--panel-alt, #2b333b); }
.card .name { font-size: .8rem; line-height: 1.2; margin-top: .3rem;
	display: -webkit-box; -webkit-line-clamp: 3; -webkit-box-orient: vertical; overflow: hidden; }
.card .name a { text-decoration: none; }
.card .id { font-family: ui-monospace, monospace; font-size: .95rem; font-weight: 600; color: var(--heading, #cfd8de); }
.card .id a { color: inherit; text-decoration: none; }
.card .obsolete-mark { font-size: .62rem; font-weight: 600; text-transform: uppercase; letter-spacing: .04em;
	color: #d1a58f; border: 1px solid #d1a58f66; border-radius: .3rem; padding: 0 .35rem; margin-left: .35rem; }
</style>
<div class="gallery">
	<?php foreach( $parts as $part ):
		$label = $part['name'] ?: $PU->shortUri($part['uri']); ?>
		<div class="card">
			<div class="id"><a href="<?= $PU->e($PU->aboutUrl($part['uri'])) ?>">
				<?= $PU->e($PU->shortUri($part['uri'])) ?></a></div>
			<a class="thumb" href="<?= $PU->e($PU->aboutUrl($part['uri'])) ?>">
				<?php if( $part['thumb'] ): ?>
					<img src="<?= $PU->e($part['thumb']) ?>" alt="" loading="lazy">
				<?php else: ?>
					<div class="noimg">no image</div>
				<?php endif; ?>
			</a>
			<?php if( !empty($part['obsoleted']) ): ?><span class="obsolete-mark"
				title="Superseded — see the part page for its successor chain">obsolete</span><?php endif; ?>
			<div class="name"><a href="<?= $PU->e($PU->aboutUrl($part['uri'])) ?>">
				<?= $PU->e($label) ?></a></div>
		</div>
	<?php endforeach; ?>
</div>
