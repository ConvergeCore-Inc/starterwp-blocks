/* Slideshow Background: fades from one image to the next. Without this the first image is the background. */
(function () {
	'use strict';
	function setup(el) {
		var slides = Array.prototype.slice.call(el.querySelectorAll(':scope > .swp-slideshow__slides > .swp-slideshow__slide'));
		if (slides.length < 2 || window.matchMedia('(prefers-reduced-motion: reduce)').matches) { return; }
		var style = getComputedStyle(el);
		var seconds = parseFloat(style.getPropertyValue('--swp-slideshow-seconds')) || 3;
		var fade = parseFloat(style.getPropertyValue('--swp-slideshow-fade')) || 1;
		var random = el.getAttribute('data-random') === '1';
		var current = 0;
		el.classList.add('is-js');
		function show(next) {
			var from = slides[current], to = slides[next];
			to.loading = 'eager';
			var swap = function () {
				from.classList.add('is-leaving');
				from.classList.remove('is-active');
				to.classList.add('is-active');
				setTimeout(function () { from.classList.remove('is-leaving'); }, fade * 1000);
				current = next;
			};
			// Never fade to an image that has not arrived yet.
			if (to.complete) { swap(); } else { to.addEventListener('load', swap, { once: true }); }
		}
		setInterval(function () {
			if (document.hidden) { return; }
			var next = (current + 1) % slides.length;
			if (random && slides.length > 2) { do { next = Math.floor(Math.random() * slides.length); } while (next === current); }
			show(next);
		}, (seconds + fade) * 1000);
	}
	function init() { Array.prototype.forEach.call(document.querySelectorAll('.swp-slideshow:not(.is-js)'), setup); }
	if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', init); } else { init(); }
})();
