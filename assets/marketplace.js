/* TLDers Domain Marketplace: offer/submit forms (JSON POST) and grid filter/sort. */
(function () {
	'use strict';
	var cfg = window.TLDersConfig || { restUrl: '/wp-json/tlders/v1/', i18n: {} };

	function post(path, data) {
		var url = new URL(cfg.restUrl + path, window.location.href);
		return fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json' }, body: JSON.stringify(data), credentials: 'same-origin' })
			.then(function (res) {
				return res.json().catch(function () { return {}; }).then(function (j) {
					if (!res.ok) throw new Error(j.message || cfg.i18n.error);
					return j;
				});
			});
	}

	document.querySelectorAll('.tlders-mk__form').forEach(function (form) {
		form.addEventListener('submit', function (e) {
			e.preventDefault();
			var out = form.querySelector('.tlders-mk__result');
			var btn = form.querySelector('[type=submit]');
			btn.disabled = true;
			out.className = 'tlders-mk__result';
			out.textContent = cfg.i18n.loading || '…';
			post(form.getAttribute('data-endpoint'), Object.fromEntries(new FormData(form)))
				.then(function (j) {
					out.classList.add('is-ok');
					out.textContent = j.message;
					form.querySelectorAll('input:not([type=hidden]), textarea').forEach(function (el) { el.disabled = true; });
				})
				.catch(function (err) { out.classList.add('is-error'); out.textContent = err.message; btn.disabled = false; });
		});
	});

	document.querySelectorAll('.tlders-mk').forEach(function (root) {
		var bar = root.querySelector('.tlders-mk__filters');
		if (!bar) return;
		var cards = Array.prototype.slice.call(root.querySelectorAll('.tlders-mk__card'));
		var grid = root.querySelector('.tlders-mk__grid');
		var q = bar.querySelector('.tlders-mk__q'), cat = bar.querySelector('.tlders-mk__cat'), sort = bar.querySelector('.tlders-mk__sort');
		var none = root.querySelector('.tlders-mk__none');
		function num(el, k, d) { var v = el.getAttribute('data-' + k); return v === '' ? d : parseFloat(v); }
		function apply() {
			var text = (q.value || '').trim().toLowerCase(), c = cat ? cat.value : '', shown = 0;
			cards.forEach(function (el) {
				var ok = (!text || el.getAttribute('data-name').indexOf(text) !== -1) && (!c || (' ' + el.getAttribute('data-cats') + ' ').indexOf(' ' + c + ' ') !== -1);
				el.hidden = !ok; if (ok) shown++;
			});
			var order = cards.slice(), s = sort.value;
			if (s === 'price') order.sort(function (a, b) { return num(a, 'price', Infinity) - num(b, 'price', Infinity); });
			else if (s === 'length') order.sort(function (a, b) { return num(a, 'length', 99) - num(b, 'length', 99); });
			else order.sort(function (a, b) { return num(b, 'date', 0) - num(a, 'date', 0); });
			order.forEach(function (el) { grid.appendChild(el); });
			none.hidden = shown > 0;
		}
		[q, cat, sort].forEach(function (el) { if (el) el.addEventListener(el === q ? 'input' : 'change', apply); });
	});
})();
