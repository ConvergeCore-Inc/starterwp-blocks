(function () {
	document.querySelectorAll('.swp-before-after').forEach(function (el) {
		var range = el.querySelector('.swp-before-after__range');
		if (!range) { return; }
		range.hidden = false;
		el.classList.add('is-enhanced');
		range.addEventListener('input', function () { el.style.setProperty('--swp-pos', range.value + '%'); });
	});
})();
