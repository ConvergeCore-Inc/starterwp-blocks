/* Carousel behaviour: one slide at a time, dots, arrows, autoplay that pauses on hover, focus and in a hidden tab. */
(function () {
	'use strict';
	var count = 0;
	function setup(el) {
		var track = el.querySelector(':scope > .swp-carousel__track');
		var slides = track ? Array.prototype.slice.call(track.children) : [];
		if (slides.length < 2) { return; }
		var id = 'swp-carousel-' + (++count);
		var current = 0, timer = null, paused = false, dots = [];
		var auto = el.getAttribute('data-autoplay') === '1' && !window.matchMedia('(prefers-reduced-motion: reduce)').matches;
		var seconds = parseFloat(el.getAttribute('data-seconds')) || 10;
		function show(index) {
			current = (index + slides.length) % slides.length;
			slides.forEach(function (slide, i) {
				slide.classList.toggle('is-active', i === current);
				slide.classList.toggle('is-before', i < current);
				slide.setAttribute('aria-hidden', i === current ? 'false' : 'true');
				if ('inert' in slide) { slide.inert = i !== current; }
			});
			dots.forEach(function (dot, i) { dot.setAttribute('aria-current', i === current ? 'true' : 'false'); });
		}
		function play() {
			clearInterval(timer);
			if (auto && !paused) { timer = setInterval(function () { if (!document.hidden) { show(current + 1); } }, seconds * 1000); }
		}
		function button(className, label, onClick) {
			var b = document.createElement('button');
			b.type = 'button'; b.className = className; b.setAttribute('aria-label', label);
			b.addEventListener('click', function () { onClick(); play(); });
			return b;
		}
		track.id = id;
		track.setAttribute('aria-live', auto ? 'off' : 'polite');
		slides.forEach(function (slide, i) {
			slide.setAttribute('role', 'group'); slide.setAttribute('aria-roledescription', 'slide');
			slide.setAttribute('aria-label', (i + 1) + ' / ' + slides.length);
		});
		if (el.getAttribute('data-arrows') === '1') {
			var prev = button('swp-carousel__arrow is-previous', 'Previous slide', function () { show(current - 1); });
			var next = button('swp-carousel__arrow is-next', 'Next slide', function () { show(current + 1); });
			prev.textContent = '‹'; next.textContent = '›';
			prev.setAttribute('aria-controls', id); next.setAttribute('aria-controls', id);
			el.insertBefore(prev, track); el.appendChild(next);
			el.classList.add('has-arrows');
		}
		if (el.getAttribute('data-dots') === '1') {
			var nav = document.createElement('div');
			nav.className = 'swp-carousel__dots';
			slides.forEach(function (_, i) {
				var dot = button('swp-carousel__dot', 'Slide ' + (i + 1), function () { show(i); });
				dot.setAttribute('aria-controls', id);
				dots.push(dot); nav.appendChild(dot);
			});
			el.appendChild(nav);
		}
		if (el.getAttribute('data-pause') === '1') {
			el.addEventListener('mouseenter', function () { paused = true; play(); });
			el.addEventListener('mouseleave', function () { paused = false; play(); });
		}
		el.addEventListener('focusin', function () { paused = true; play(); });
		el.addEventListener('focusout', function (e) { if (!el.contains(e.relatedTarget)) { paused = false; play(); } });
		el.classList.add('is-js');
		show(0);
		play();
	}
	function init() { Array.prototype.forEach.call(document.querySelectorAll('.swp-carousel:not(.is-js)'), setup); }
	if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', init); } else { init(); }
})();
