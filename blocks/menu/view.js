/* Mega Menu behaviour. The HTML already works without this: it adds a hover delay, tap and keyboard handling,
   Escape to close, and the toggle button on narrow screens. */
(function () {
	'use strict';
	var narrow = window.matchMedia('(max-width: 959px)');
	function setup(menu) {
		var items = Array.prototype.slice.call(menu.querySelectorAll(':scope > .swp-menu__list > .swp-menu__item.has-panel'));
		var toggle = menu.querySelector(':scope > .swp-menu__toggle');
		var timer = null;
		function trigger(item) { return item.querySelector(':scope > .swp-menu__link'); }
		function set(item, open) {
			item.classList.toggle('is-open', open);
			var t = trigger(item);
			if (t && t.tagName === 'BUTTON') { t.setAttribute('aria-expanded', open ? 'true' : 'false'); }
		}
		function closeAll(except) { items.forEach(function (i) { if (i !== except) { set(i, false); } }); }
		menu.classList.add('is-js');
		items.forEach(function (item) {
			var t = trigger(item);
			var wasOpen = false;
			var pointer = '';
			item.addEventListener('pointerenter', function (e) {
				if (e.pointerType !== 'mouse' || narrow.matches) { return; }
				clearTimeout(timer);
				timer = setTimeout(function () { closeAll(item); set(item, true); }, 80);
			});
			item.addEventListener('pointerleave', function (e) {
				if (e.pointerType !== 'mouse' || narrow.matches) { return; }
				clearTimeout(timer);
				timer = setTimeout(function () { set(item, false); }, 200);
			});
			t.addEventListener('pointerdown', function (e) { pointer = e.pointerType; wasOpen = item.classList.contains('is-open'); });
			t.addEventListener('click', function (e) {
				var by = pointer; // '' when the keyboard was used
				pointer = '';
				var open = by === '' ? item.classList.contains('is-open') : wasOpen;
				if (by === 'mouse' && !narrow.matches) {
					// Hover opens the panel; a click follows a link, and on a label without a link makes sure the panel is open.
					if (t.tagName === 'BUTTON') { clearTimeout(timer); closeAll(item); set(item, true); }
					return;
				}
				if (t.tagName === 'A' && open) { return; } // a second tap or Enter on an open item follows its link
				e.preventDefault();
				closeAll(item);
				set(item, !open);
			});
			item.addEventListener('focusout', function (e) {
				if (!narrow.matches && !item.contains(e.relatedTarget)) { set(item, false); }
			});
		});
		menu.addEventListener('keydown', function (e) {
			if (e.key !== 'Escape') { return; }
			items.forEach(function (item) {
				if (item.classList.contains('is-open')) { set(item, false); var t = trigger(item); if (item.contains(document.activeElement) && t) { t.focus(); } }
			});
		});
		document.addEventListener('click', function (e) { if (!menu.contains(e.target) && !narrow.matches) { closeAll(null); } });
		if (toggle) {
			toggle.hidden = false;
			toggle.addEventListener('click', function () {
				var open = !menu.classList.contains('is-expanded');
				menu.classList.toggle('is-expanded', open);
				toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
			});
		}
	}
	function init() { Array.prototype.forEach.call(document.querySelectorAll('.swp-menu:not(.is-js)'), setup); }
	if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', init); } else { init(); }
})();
