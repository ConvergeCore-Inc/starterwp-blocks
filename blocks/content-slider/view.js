/* StarterWP content slider — no dependencies. */
(function () {
	'use strict';
	var reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

	function init(root) {
		if (root.dataset.swpReady) return;
		root.dataset.swpReady = '1';
		var track = root.querySelector('.swp-slider__track');
		var slides = Array.prototype.slice.call(root.querySelectorAll('.swp-slider__slide'));
		var dots = Array.prototype.slice.call(root.querySelectorAll('.swp-slider__dot'));
		var isFade = root.classList.contains('swp-slider--fade');
		var loop = root.dataset.loop === '1';
		var autoplay = root.dataset.autoplay === '1' && !reduceMotion;
		var delay = Math.max(1, parseFloat(root.dataset.delay || '5')) * 1000;
		var current = 0;
		var timer = null;
		var paused = false;
		if (slides.length < 2) return;

		function go(index) {
			if (index < 0) index = loop ? slides.length - 1 : 0;
			if (index >= slides.length) index = loop ? 0 : slides.length - 1;
			current = index;
			if (!isFade) track.style.transform = 'translateX(' + (-100 * index) + '%)';
			slides.forEach(function (s, i) {
				var active = i === index;
				s.classList.toggle('is-active', active);
				if (active) { s.removeAttribute('aria-hidden'); } else { s.setAttribute('aria-hidden', 'true'); }
				Array.prototype.forEach.call(s.querySelectorAll('a, button'), function (el) {
					if (active) { el.removeAttribute('tabindex'); } else { el.setAttribute('tabindex', '-1'); }
				});
			});
			dots.forEach(function (d, i) {
				d.classList.toggle('is-active', i === index);
				if (i === index) { d.setAttribute('aria-current', 'true'); } else { d.removeAttribute('aria-current'); }
			});
		}
		function next() { go(current + 1); }
		function prev() { go(current - 1); }
		function start() { stop(); if (autoplay && !paused) timer = window.setInterval(next, delay); }
		function stop() { if (timer) { window.clearInterval(timer); timer = null; } }

		var prevBtn = root.querySelector('.swp-slider__arrow--prev');
		var nextBtn = root.querySelector('.swp-slider__arrow--next');
		if (prevBtn) prevBtn.addEventListener('click', function () { prev(); start(); });
		if (nextBtn) nextBtn.addEventListener('click', function () { next(); start(); });
		dots.forEach(function (d, i) { d.addEventListener('click', function () { go(i); start(); }); });
		root.addEventListener('keydown', function (e) {
			if (e.key === 'ArrowLeft') { prev(); start(); }
			if (e.key === 'ArrowRight') { next(); start(); }
		});
		root.addEventListener('mouseenter', function () { paused = true; stop(); });
		root.addEventListener('mouseleave', function () { paused = false; start(); });
		root.addEventListener('focusin', function () { paused = true; stop(); });
		root.addEventListener('focusout', function (e) { if (!root.contains(e.relatedTarget)) { paused = false; start(); } });

		// Swipe on touch screens.
		var x0 = null;
		root.addEventListener('touchstart', function (e) { x0 = e.touches[0].clientX; }, { passive: true });
		root.addEventListener('touchend', function (e) {
			if (x0 === null) return;
			var dx = e.changedTouches[0].clientX - x0;
			if (Math.abs(dx) > 40) { if (dx < 0) { next(); } else { prev(); } start(); }
			x0 = null;
		});
		document.addEventListener('visibilitychange', function () { if (document.hidden) { stop(); } else { start(); } });

		go(0);
		start();
	}

	function boot() { Array.prototype.forEach.call(document.querySelectorAll('.swp-slider'), init); }
	if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', boot); } else { boot(); }
})();
