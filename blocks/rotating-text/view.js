(function () {
	if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) { return; }
	document.querySelectorAll('.swp-rotating').forEach(function (el) {
		var phrases = el.querySelectorAll('.swp-rotating__phrase');
		if (phrases.length < 2) { return; }
		var i = 0;
		phrases[0].classList.add('is-current');
		el.classList.add('is-enhanced');
		setInterval(function () { phrases[i].classList.remove('is-current'); i = (i + 1) % phrases.length; phrases[i].classList.add('is-current'); }, 2500);
	});
})();
