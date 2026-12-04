(function () {
	document.querySelectorAll('.swp-countdown[data-target]').forEach(function (el) {
		var target = Date.parse(el.getAttribute('data-target'));
		if (isNaN(target)) { return; }
		var units = el.querySelector('.swp-countdown__units'), expired = el.querySelector('.swp-countdown__expired');
		function tick() {
			var left = Math.max(0, Math.floor((target - Date.now()) / 1000));
			var values = { days: Math.floor(left / 86400), hours: Math.floor((left % 86400) / 3600), minutes: Math.floor((left % 3600) / 60), seconds: left % 60 };
			Object.keys(values).forEach(function (unit) { var n = el.querySelector('[data-unit="' + unit + '"]'); if (n) { n.textContent = values[unit]; } });
			if (!left) { units.hidden = true; expired.hidden = false; clearInterval(timer); }
		}
		var timer = setInterval(tick, 1000);
		tick();
	});
})();
