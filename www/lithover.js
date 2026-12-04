/*
 * Progressive enhancement for PageUtil::literalPopover() triggers
 * (.lithover): hover/focus opens the anchored popover, leaving closes it,
 * click pins (touch-friendly, survives pointer-out), Esc and outside
 * clicks dismiss. Only runs when the Popover API exists; otherwise the
 * server-rendered raw-value title= stays as the fallback.
 *
 * The copy button copies the exact stored value (the popover's
 * .pop-raw code text) — the one string that is painful to select by
 * hand from a top-layer panel.
 */
(function() {
	if( !HTMLElement.prototype.showPopover ) return;	// keep title= fallbacks

	document.querySelectorAll('.lithover').forEach(function(el) {
		el.removeAttribute('title');
	});

	function popOf(el) { return el ? el.querySelector('.lit-pop') : null; }

	function open(el) {
		var p = popOf(el);
		if( p && !p.matches(':open') ) p.showPopover();
	}

	function close(el) {
		var p = popOf(el);
		if( p && !el.dataset.pinned && p.matches(':open') ) p.hidePopover();
	}

	function unpinAll() {
		document.querySelectorAll('.lithover[data-pinned]').forEach(function(el) {
			delete el.dataset.pinned;
			var p = popOf(el);
			if( p && p.matches(':open') ) p.hidePopover();
		});
	}

	document.addEventListener('pointerover', function(e) {
		if( e.pointerType === 'touch' ) return;
		var t = e.target.closest ? e.target.closest('.lithover') : null;
		if( t ) open(t);
	});

	document.addEventListener('pointerout', function(e) {
		if( e.pointerType === 'touch' ) return;
		var t = e.target.closest ? e.target.closest('.lithover') : null;
		if( t && !t.contains(e.relatedTarget) ) close(t);
	});

	document.addEventListener('focusin', function(e) {
		var t = e.target.closest ? e.target.closest('.lithover') : null;
		if( t ) open(t);
	});

	document.addEventListener('focusout', function(e) {
		var t = e.target.closest ? e.target.closest('.lithover') : null;
		if( t ) close(t);
	});

	document.addEventListener('click', function(e) {
		var copy = e.target.closest ? e.target.closest('.pop-copy') : null;
		if( copy ) {
			var raw = copy.closest('.lit-pop').querySelector('.pop-raw code').textContent;
			var done = function(ok) {
				copy.textContent = ok ? 'copied' : 'failed';
				setTimeout(function() { copy.textContent = 'copy raw'; }, 1200);
			};
			if( navigator.clipboard ) navigator.clipboard.writeText(raw).then(
				function() { done(true); }, function() { done(false); });
			else done(false);
			e.preventDefault();
			return;
		}
		var t = e.target.closest ? e.target.closest('.lithover') : null;
		if( !t ) { unpinAll(); return; }	// outside click: native dismiss + unpin
		if( t.dataset.pinned ) {
			delete t.dataset.pinned;
			close(t);
		} else {
			unpinAll();
			t.dataset.pinned = '1';
			open(t);
		}
	});

	document.addEventListener('keydown', function(e) {
		if( e.key !== 'Escape' ) return;
		var t = e.target.closest ? e.target.closest('.lithover') : null;
		if( t ) delete t.dataset.pinned;	// native dismiss handles the rest
	});
})();
