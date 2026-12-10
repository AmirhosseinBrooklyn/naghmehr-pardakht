/* Naghmeh Pardakht | "check for updates" on the Plugins page and in the settings. No dependencies. */
(function () {
	'use strict';
	var cfg = window.NPUpdater;
	if (!cfg) { return; }
	var FA = '۰۱۲۳۴۵۶۷۸۹';
	function fa(s) { return String(s).replace(/\d/g, function (d) { return FA[d]; }); }

	function check() {
		var fd = new FormData();
		fd.append('action', 'np_check_update');
		fd.append('nonce', cfg.nonce);
		return fetch(cfg.ajaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' })
			.then(function (r) { return r.json(); })
			.catch(function () { return { success: false, data: { message: cfg.i18n.failed } }; });
	}
	function link(text, href, cls) {
		var a = document.createElement('a');
		a.textContent = text;
		a.href = href;
		if (cls) { a.className = cls; }
		return a;
	}
	function show(box, j) {
		box.textContent = '';
		box.className = 'np-upd-result ' + (j.success ? (j.data.update ? 'is-new' : 'is-ok') : 'is-err');
		if (!j.success) { box.textContent = (j.data && j.data.message) || cfg.i18n.failed; return; }
		var d = j.data;
		box.appendChild(document.createTextNode(d.update ? cfg.i18n.newer.replace('%s', fa(d.latest)) + ' ' : cfg.i18n.latest + ' '));
		if (d.update && d.updateUrl) { box.appendChild(link(cfg.i18n.update, d.updateUrl, 'button button-primary button-small')); box.appendChild(document.createTextNode(' ')); }
		if (d.notesUrl) { var n = link(cfg.i18n.notes, d.notesUrl); n.target = '_blank'; n.rel = 'noopener noreferrer'; box.appendChild(n); }
	}

	/* Plugins page: the action link checks in place. */
	document.addEventListener('click', function (e) {
		var a = e.target.closest('[data-np-check-update]');
		if (!a) { return; }
		e.preventDefault();
		var box = a.parentNode.querySelector('.np-upd-result');
		if (!box) { box = document.createElement('span'); a.parentNode.appendChild(box); }
		box.className = 'np-upd-result';
		box.textContent = ' ' + cfg.i18n.checking;
		box.style.marginInlineStart = '6px';
		check().then(function (j) { show(box, j); });
	});

	/* Settings panel. */
	var panel = document.querySelector('[data-np-update-panel]');
	if (panel) {
		var btn = panel.querySelector('[data-np-update-btn]'), out = panel.querySelector('[data-np-update-out]'), latest = panel.querySelector('[data-np-latest]');
		btn.addEventListener('click', function () {
			btn.disabled = true;
			out.className = 'np-upd-result';
			out.textContent = cfg.i18n.checking;
			check().then(function (j) {
				btn.disabled = false;
				if (j.success) { latest.textContent = fa(j.data.latest); }
				show(out, j);
			});
		});
	}
})();
