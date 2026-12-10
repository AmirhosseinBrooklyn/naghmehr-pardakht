/* Naghmeh Pardakht | reviewer portal. No dependencies. */
(function () {
	'use strict';

	var cfg = window.NPPortal || {};
	var root = document.querySelector('[data-np-portal]');
	if (!root) { return; }

	var FA = '۰۱۲۳۴۵۶۷۸۹';
	function toFa(s) { return String(s).replace(/\d/g, function (d) { return FA[d]; }); }
	function toEn(s) { return String(s || '').replace(/[۰-۹]/g, function (d) { return FA.indexOf(d); }).replace(/[٠-٩]/g, function (d) { return '٠١٢٣٤٥٦٧٨٩'.indexOf(d); }); }
	function money(n) { return toFa(String(n).replace(/\B(?=(\d{3})+(?!\d))/g, '٬')) + ' تومان'; }
	function esc(s) {
		return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
			return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
		});
	}
	function parseAmount(v) { var s = toEn(v).replace(/[\s,٬،]/g, ''); return /^\d{1,13}$/.test(s) ? parseInt(s, 10) : null; }
	function q(sel, el) { return (el || root).querySelector(sel); }
	function qa(sel, el) { return Array.prototype.slice.call((el || root).querySelectorAll(sel)); }

	function api(action, data) {
		var fd = new FormData();
		fd.append('action', 'np_portal_' + action);
		fd.append('nonce', cfg.nonce);
		Object.keys(data || {}).forEach(function (k) {
			var v = data[k];
			if (v && typeof v === 'object') {
				Object.keys(v).forEach(function (kk) { fd.append(k + '[' + kk + ']', v[kk]); });
			} else {
				fd.append(k, v == null ? '' : v);
			}
		});
		return fetch(cfg.ajaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' })
			.then(function (r) { return r.json().catch(function () { return { success: false, data: { message: 'پاسخ نامعتبر از سرور.' } }; }); })
			.then(function (j) {
				if (!j.success && j.data && j.data.relogin) { setTimeout(function () { location.reload(); }, 1500); }
				return j;
			})
			.catch(function () { return { success: false, data: { message: 'ارتباط با سرور برقرار نشد.' } }; });
	}

	var REDUCED = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
	var toastEl = q('[data-np-toast]');
	var toastTimer;
	function toast(msg, type) {
		toastEl.textContent = msg;
		toastEl.className = 'np-toast np-toast--' + (type || 'ok');
		toastEl.hidden = false;
		clearTimeout(toastTimer);
		toastTimer = setTimeout(function () { toastEl.hidden = true; }, 4200);
	}
	function badge(status) {
		return '<span class="np-badge np-badge--' + esc(status) + '">' + esc(cfg.statuses[status] || status) + '</span>';
	}
	function pager(el, d, onPage) {
		if (!d.pages || d.pages <= 1) { el.innerHTML = d.total ? '<span class="np-pager__info">' + toFa(d.total) + ' مورد</span>' : ''; return; }
		el.innerHTML = '<button type="button" class="np-btn np-btn--ghost np-btn--sm" data-page="' + (d.page - 1) + '"' + (d.page <= 1 ? ' disabled' : '') + '>قبلی</button>' +
			'<span class="np-pager__info">صفحه ' + toFa(d.page) + ' از ' + toFa(d.pages) + '</span>' +
			'<button type="button" class="np-btn np-btn--ghost np-btn--sm" data-page="' + (d.page + 1) + '"' + (d.page >= d.pages ? ' disabled' : '') + '>بعدی</button>';
		el.onclick = function (e) { var b = e.target.closest('[data-page]'); if (b && !b.disabled) { onPage(+b.getAttribute('data-page')); } };
	}
	var SKELETON = '<div class="np-skeleton np-skeleton--tall"></div><div class="np-skeleton np-skeleton--tall"></div><div class="np-skeleton np-skeleton--tall"></div>';
	var ICON_EDIT = '<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path fill="currentColor" d="M3 17.25V21h3.75L17.8 9.94l-3.75-3.75L3 17.25Zm17.7-10.2a1 1 0 0 0 0-1.41l-2.34-2.34a1 1 0 0 0-1.41 0l-1.83 1.83 3.75 3.75 1.83-1.83Z"/></svg>';
	var ICON_ZOOM = '<svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><path fill="currentColor" d="M15.5 14h-.8l-.3-.3A6.5 6.5 0 1 0 14 15.5l.3.3v.8l5 5 1.5-1.5-5-5Zm-6 0a4.5 4.5 0 1 1 0-9 4.5 4.5 0 0 1 0 9Zm.5-7H9v2H7v1h2v2h1v-2h2V9h-2V7Z"/></svg>';

	/* ================= 1. queue (cards) ================= */
	var queueEl = q('[data-np-queue]');
	var queuePage = 1;
	var cards = {};
	function cardHtml(c, i) {
		cards[c.id] = c;
		var img = c.image
			? '<button type="button" class="np-rcard__img" data-img="' + c.id + '" aria-label="بزرگنمایی تصویر رسید ' + esc(c.uid) + '"><img src="' + esc(c.image) + '" alt="" loading="lazy"><span class="np-rcard__zoom">' + ICON_ZOOM + ' بزرگنمایی</span></button>'
			: '<div class="np-rcard__img np-rcard__img--empty">تصویری موجود نیست</div>';
		var courses = c.products.map(function (p) {
			return '<li><span>' + esc(p.name) + '</span><small>' + esc(p.allocated) + '</small></li>';
		}).join('');
		return '<article class="np-rcard' + (c.flag ? ' is-flagged' : '') + '" data-card="' + c.id + '" style="animation-delay:' + (Math.min(i || 0, 8) * 45) + 'ms">' + img +
			'<div class="np-rcard__body">' +
				'<div class="np-rcard__top"><span class="np-mono" dir="ltr">' + esc(c.uid) + '</span>' + badge(c.status) + '</div>' +
				'<h3 class="np-rcard__name">' + esc(c.name) + (c.overseas ? ' <span class="np-tag">خارج از کشور</span>' : '') + '</h3>' +
				'<div class="np-rcard__amount">' + esc(c.amount) + '</div>' +
				'<ul class="np-rcard__courses">' + courses + '</ul>' +
				'<dl class="np-rcard__meta">' +
					(c.phone ? '<div><dt>موبایل</dt><dd dir="ltr">' + esc(toFa(c.phone)) + '</dd></div>' : '') +
					(c.email ? '<div><dt>ایمیل</dt><dd dir="ltr">' + esc(c.email) + '</dd></div>' : '') +
					'<div><dt>ثبت</dt><dd>' + esc(c.submitted) + ' <small>(' + esc(c.ago) + ')</small></dd></div>' +
				'</dl>' +
				(c.flag ? '<div class="np-alert np-alert--warn np-alert--sm">' + esc(c.flag).replace(/\n/g, '<br>') + '</div>' : '') +
			'</div>' +
			'<div class="np-rcard__actions">' +
				'<button type="button" class="np-btn np-btn--success" data-approve="' + c.id + '">' +
					'<svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><path fill="currentColor" d="M9 16.2 4.8 12l-1.4 1.4L9 19 21 7l-1.4-1.4L9 16.2Z"/></svg> <span>تأیید رسید</span></button>' +
				'<button type="button" class="np-btn np-btn--danger-ghost" data-reject="' + c.id + '">رد</button>' +
				'<button type="button" class="np-icon-btn np-rcard__edit" data-edit="' + c.id + '" aria-label="ویرایش اطلاعات رسید" title="ویرایش">' + ICON_EDIT + '</button>' +
			'</div>' +
		'</article>';
	}
	function loadQueue(page) {
		queuePage = page || queuePage;
		if (!queueEl.children.length) { queueEl.innerHTML = SKELETON; }
		api('queue', { page: queuePage }).then(function (j) {
			if (!j.success) { queueEl.innerHTML = '<div class="np-alert np-alert--error">' + esc(j.data.message) + '</div>'; return; }
			var d = j.data;
			q('[data-np-queue-count]').textContent = d.total ? toFa(d.total) : '';
			queueEl.innerHTML = d.rows.length ? d.rows.map(cardHtml).join('') :
				'<div class="np-empty np-empty--wide"><svg viewBox="0 0 24 24" width="42" height="42" aria-hidden="true"><path fill="currentColor" d="M9 16.2 4.8 12l-1.4 1.4L9 19 21 7l-1.4-1.4L9 16.2Z"/></svg><p>رسید بررسی‌نشده‌ای وجود ندارد.</p></div>';
			pager(q('[data-np-queue-pager]'), d, loadQueue);
		});
	}
	q('[data-np-refresh]').addEventListener('click', function () { loadQueue(); loadArchive(); loadStats(); });

	queueEl.addEventListener('click', function (e) {
		var t = e.target.closest('button');
		if (!t) { return; }
		if (t.hasAttribute('data-img')) { var c = cards[t.getAttribute('data-img')]; openViewer(c.image, c.download); }
		else if (t.hasAttribute('data-edit')) { openReceipt({ id: t.getAttribute('data-edit') }, true); }
		else if (t.hasAttribute('data-reject')) { openReject(cards[t.getAttribute('data-reject')]); }
		else if (t.hasAttribute('data-approve')) { approve(t, t.getAttribute('data-approve')); }
	});

	function approve(btn, id) {
		if (!btn.classList.contains('is-confirm')) {
			btn.classList.add('is-confirm');
			var label = btn.querySelector('span') || btn;
			var old = label.textContent;
			label.textContent = 'برای تأیید نهایی دوباره بزنید';
			setTimeout(function () { if (btn.isConnected && !btn.disabled) { btn.classList.remove('is-confirm'); label.textContent = old; } }, 4000);
			return;
		}
		btn.disabled = true;
		btn.classList.add('is-loading');
		api('approve', { id: id }).then(function (j) {
			toast(j.data.message, j.success ? 'ok' : 'error');
			btn.disabled = false;
			btn.classList.remove('is-loading', 'is-confirm');
			if (j.data.receipt && !drawer.hidden && current && String(current.id) === String(id)) { render(j.data.receipt); }
			var card = j.success ? btn.closest('.np-rcard') : null;
			if (card && !REDUCED) { card.classList.add('is-leaving'); setTimeout(function () { loadQueue(); }, 300); } else { loadQueue(); }
			loadArchive(); loadStats();
		});
	}

	/* ================= 2. archive: history / customers ================= */
	var archive = { view: 'history', status: 'approved', page: 1, search: '', date_from: '', date_to: '' };
	var archiveEl = q('[data-np-archive]');
	function loadArchive(page) {
		archive.page = page || archive.page;
		archiveEl.innerHTML = '<div class="np-skeleton"></div><div class="np-skeleton"></div>';
		var action = archive.view === 'customers' ? 'customers' : 'history';
		api(action, archive).then(function (j) {
			if (!j.success) { archiveEl.innerHTML = '<div class="np-alert np-alert--error">' + esc(j.data.message) + '</div>'; return; }
			var d = j.data, html;
			if (!d.rows.length) {
				archiveEl.innerHTML = '<div class="np-empty"><p>موردی برای نمایش وجود ندارد.</p></div>';
				pager(q('[data-np-archive-pager]'), d, loadArchive);
				return;
			}
			if (archive.view === 'customers') {
				html = '<table class="np-table"><thead><tr><th>مشتری</th><th>موبایل</th><th>ایمیل / نام کاربری</th><th>تعداد رسید</th><th>جمع پرداخت</th><th>آخرین پرداخت</th></tr></thead><tbody>' +
					d.rows.map(function (c) {
						return '<tr class="is-static"><td data-label="مشتری"><span class="np-cellv"><strong>' + esc(c.name) + '</strong>' + (c.overseas ? '<span class="np-tag">خارج از کشور</span>' : '') + '</span></td>' +
							'<td data-label="موبایل"><span dir="ltr">' + esc(c.phone ? toFa(c.phone) : '-') + '</span></td>' +
							'<td data-label="ایمیل / نام کاربری"><span class="np-cellv"><span dir="ltr">' + esc(c.email) + '</span>' + (c.username ? '<small dir="ltr">' + esc(c.username) + '</small>' : '') + '</span></td>' +
							'<td data-label="تعداد رسید">' + toFa(c.receipts) + '</td>' +
							'<td data-label="جمع پرداخت" class="np-num">' + esc(c.paid) + '</td>' +
							'<td data-label="آخرین پرداخت">' + esc(c.last_paid) + '</td></tr>';
					}).join('') + '</tbody></table>';
			} else {
				html = '<table class="np-table"><thead><tr><th>شناسه</th><th>مشتری</th><th>مبلغ</th><th>دوره‌ها</th><th>تاریخ تصمیم</th><th>وضعیت</th><th>بررسی‌کننده</th></tr></thead><tbody>' +
					d.rows.map(function (r) {
						cards[r.id] = r;
						return '<tr tabindex="0" data-id="' + r.id + '">' +
							'<td data-label="شناسه"><span class="np-mono" dir="ltr">' + esc(r.uid) + '</span></td>' +
							'<td data-label="مشتری"><span class="np-cellv"><strong>' + esc(r.name) + '</strong><small dir="ltr">' + esc(r.overseas ? r.email : toFa(r.phone)) + '</small></span></td>' +
							'<td data-label="مبلغ" class="np-num">' + esc(r.amount) + '</td>' +
							'<td data-label="دوره‌ها">' + esc(r.products.map(function (p) { return p.name; }).join('، ')) + '</td>' +
							'<td data-label="تاریخ تصمیم">' + esc(r.decided || '-') + '</td>' +
							'<td data-label="وضعیت">' + badge(r.status) + '</td>' +
							'<td data-label="بررسی‌کننده">' + esc(r.reviewer || '-') + '</td></tr>';
					}).join('') + '</tbody></table>';
			}
			archiveEl.innerHTML = html;
			pager(q('[data-np-archive-pager]'), d, loadArchive);
		});
	}
	q('[data-np-seg]').addEventListener('click', function (e) {
		var b = e.target.closest('button');
		if (!b) { return; }
		qa('[data-np-seg] button').forEach(function (x) { x.classList.remove('is-active'); x.setAttribute('aria-selected', 'false'); });
		b.classList.add('is-active'); b.setAttribute('aria-selected', 'true');
		archive.view = b.getAttribute('data-view');
		archive.status = b.getAttribute('data-status') || '';
		qa('[data-np-datefilter]').forEach(function (x) { x.hidden = archive.view === 'customers'; });
		loadArchive(1);
	});
	q('[data-np-filters]').addEventListener('submit', function (e) {
		e.preventDefault();
		archive.search = e.target.search.value.trim();
		archive.date_from = e.target.date_from.value.trim();
		archive.date_to = e.target.date_to.value.trim();
		loadArchive(1);
	});
	function openRow(e) { var tr = e.target.closest('tr[data-id]'); if (tr) { openReceipt({ id: tr.getAttribute('data-id') }); } }
	archiveEl.addEventListener('click', openRow);
	archiveEl.addEventListener('keydown', function (e) { if (e.key === 'Enter') { openRow(e); } });

	/* ================= 3. statistics ================= */
	var stats = null, period = 'daily';
	function loadStats() {
		api('stats', {}).then(function (j) {
			if (!j.success) { return; }
			stats = j.data;
			q('[data-np-stat-cards]').innerHTML = stats.cards.map(function (c) {
				return '<div class="np-stat np-stat--' + esc(c.key) + '"><span class="np-stat__label">' + esc(c.label) + '</span><strong class="np-stat__value">' + esc(c.value) + '</strong>' + (c.sub ? '<small>' + esc(c.sub) + '</small>' : '') + '</div>';
			}).join('');
			drawChart();
			var top = stats.top;
			var max = top.reduce(function (m, x) { return Math.max(m, x.count); }, 1);
			q('[data-np-top]').innerHTML = top.length ? top.map(function (x) {
				return '<div class="np-bar-row"><span>' + esc(x.name) + '</span><strong>' + toFa(x.count) + '</strong><span class="np-bar"><i style="width:' + (x.count / max * 100).toFixed(1) + '%"></i></span><small>' + esc(x.revenue) + '</small></div>';
			}).join('') : '<div class="np-empty"><p>هنوز داده‌ای ثبت نشده است.</p></div>';
		});
	}
	function drawChart() {
		var box = q('[data-np-chart]');
		var data = stats[period];
		var NS = 'http://www.w3.org/2000/svg';
		// Size the drawing to the box so labels stay readable on phones.
		var W = Math.max(280, Math.round(box.clientWidth) || 640), H = W < 480 ? 190 : 220, P = { t: 22, b: 30, l: 8, r: 8 };
		var max = data.reduce(function (m, x) { return Math.max(m, x.amount); }, 0);
		box.innerHTML = '';
		if (!max) { box.innerHTML = '<div class="np-empty"><p>در این بازه پرداخت تأییدشده‌ای ثبت نشده است.</p></div>'; return; }
		var svg = document.createElementNS(NS, 'svg');
		svg.setAttribute('viewBox', '0 0 ' + W + ' ' + H);
		svg.setAttribute('role', 'img');
		svg.setAttribute('aria-label', 'نمودار مبالغ تأییدشده');
		var cw = (W - P.l - P.r) / data.length, bw = Math.min(34, cw * 0.62);
		var step = Math.max(1, Math.ceil(data.length / Math.max(1, Math.floor((W - P.l - P.r) / 38))));
		var base = document.createElementNS(NS, 'line');
		base.setAttribute('x1', P.l); base.setAttribute('x2', W - P.r); base.setAttribute('y1', H - P.b + .5); base.setAttribute('y2', H - P.b + .5); base.setAttribute('class', 'np-chart__axis');
		svg.appendChild(base);
		var maxT = document.createElementNS(NS, 'text');
		maxT.setAttribute('x', W - P.r); maxT.setAttribute('y', 12); maxT.setAttribute('text-anchor', 'start'); maxT.setAttribute('direction', 'rtl'); maxT.setAttribute('class', 'np-chart__max');
		maxT.textContent = 'بیشترین: ' + money(max);
		svg.appendChild(maxT);
		var tip = document.createElement('div'); tip.className = 'np-tip'; tip.hidden = true;
		data.slice().reverse().forEach(function (d, i) {
			// RTL: newest on the left.
			var h = (H - P.t - P.b) * d.amount / max;
			var x = P.l + i * cw + (cw - bw) / 2;
			var g = document.createElementNS(NS, 'g');
			g.setAttribute('tabindex', '0');
			var rect = document.createElementNS(NS, 'rect');
			rect.setAttribute('x', x); rect.setAttribute('y', H - P.b - h); rect.setAttribute('width', bw);
			rect.setAttribute('height', Math.max(d.amount ? 2 : 0, h)); rect.setAttribute('rx', 4);
			rect.setAttribute('class', 'np-chart__bar');
			rect.style.animationDelay = (i * 25) + 'ms';
			g.appendChild(rect);
			var hit = document.createElementNS(NS, 'rect');
			hit.setAttribute('x', P.l + i * cw); hit.setAttribute('y', P.t); hit.setAttribute('width', cw); hit.setAttribute('height', H - P.t - P.b); hit.setAttribute('fill', 'transparent');
			g.appendChild(hit);
			var t = document.createElementNS(NS, 'text');
			t.setAttribute('x', x + bw / 2); t.setAttribute('y', H - 9); t.setAttribute('text-anchor', 'middle'); t.setAttribute('class', 'np-chart__label');
			t.textContent = d.label;
			svg.appendChild(g);
			if (i % step === 0) { svg.appendChild(t); }
			var show = function () {
				tip.innerHTML = esc(d.label) + '<br><b>' + money(d.amount) + '</b><br>' + toFa(d.count) + ' رسید';
				var r = box.getBoundingClientRect(), s = svg.getBoundingClientRect();
				tip.style.left = ((x + bw / 2) / W * s.width + (s.left - r.left)) + 'px';
				tip.style.top = ((H - P.b - h) / H * s.height) + 'px';
				tip.hidden = false;
			};
			g.addEventListener('mouseenter', show); g.addEventListener('focus', show);
			g.addEventListener('mouseleave', function () { tip.hidden = true; }); g.addEventListener('blur', function () { tip.hidden = true; });
		});
		box.appendChild(svg);
		box.appendChild(tip);
	}
	var resizeT;
	window.addEventListener('resize', function () { clearTimeout(resizeT); resizeT = setTimeout(function () { if (stats) { drawChart(); } }, 200); });
	q('[data-np-period]').addEventListener('click', function (e) {
		var b = e.target.closest('button');
		if (!b || !stats) { return; }
		qa('[data-np-period] button').forEach(function (x) { x.classList.remove('is-active'); });
		b.classList.add('is-active');
		period = b.getAttribute('data-period');
		drawChart();
	});

	/* ================= drawer: details + edit ================= */
	var drawer = q('[data-np-drawer]');
	var body = q('[data-np-d-body]');
	var actions = q('[data-np-d-actions]');
	var current = null, lastFocus = null;

	function openReceipt(query, focusEdit) {
		lastFocus = document.activeElement;
		drawer.hidden = false;
		document.documentElement.classList.add('np-lock');
		body.innerHTML = '<div class="np-skeleton np-skeleton--tall"></div><div class="np-skeleton"></div>';
		actions.innerHTML = '';
		api('get', query).then(function (j) {
			if (!j.success) { body.innerHTML = '<div class="np-alert np-alert--error">' + esc(j.data.message) + '</div>'; return; }
			render(j.data);
			var first = focusEdit ? body.querySelector('input.np-input') : drawer.querySelector('.np-drawer__head .np-icon-btn');
			if (first) { first.focus(); }
		});
	}
	function closeDrawer() {
		drawer.hidden = true;
		document.documentElement.classList.remove('np-lock');
		current = null;
		if (lastFocus && lastFocus.focus) { lastFocus.focus(); }
	}
	qa('[data-np-close]', drawer).forEach(function (b) { b.addEventListener('click', closeDrawer); });

	function field(label, name, value, opts) {
		opts = opts || {};
		if (!current.editable) {
			return '<div class="np-kv"><span class="np-kv__label">' + esc(label) + '</span><span class="np-kv__value"' + (opts.ltr ? ' dir="ltr"' : '') + '>' + (esc(opts.display || value) || '-') + '</span></div>';
		}
		return '<label class="np-kv np-kv--edit"><span class="np-kv__label">' + esc(label) + '</span>' +
			'<input class="np-input" name="' + name + '" value="' + esc(value) + '"' + (opts.ltr ? ' dir="ltr"' : '') + (opts.inputmode ? ' inputmode="' + opts.inputmode + '"' : '') + '>' +
			'<span class="np-kv__err" data-err="' + name + '"></span></label>';
	}

	function render(d) {
		current = d;
		q('[data-np-d-title]', drawer).textContent = 'رسید ' + d.uid;
		var st = q('[data-np-d-status]', drawer);
		st.className = 'np-badge np-badge--' + d.status;
		st.textContent = cfg.statuses[d.status] || d.status;

		var h = '';
		if (d.flag) { h += '<div class="np-alert np-alert--warn"><strong>نیازمند بررسی دستی:</strong><br>' + esc(d.flag).replace(/\n/g, '<br>') + '</div>'; }
		h += '<div class="np-detail-grid"><section class="np-section np-section--image"><h4>تصویر رسید</h4>';
		h += d.image ? '<button type="button" class="np-receipt-thumb" data-np-open-image><img src="' + esc(d.image) + '" alt="تصویر رسید ' + esc(d.uid) + '"><span>' + ICON_ZOOM + ' بزرگنمایی</span></button>'
			: '<div class="np-empty np-empty--sm">' + (d.image_deleted ? 'تصویر رسید طبق سیاست نگهداری در ' + esc(d.image_deleted) + ' حذف شده است.' : 'تصویری موجود نیست.') + '</div>';
		h += '</section><div>';

		h += '<section class="np-section"><h4>' + (d.editable ? ICON_EDIT + ' ویرایش اطلاعات مشتری' : 'اطلاعات مشتری') + '</h4><div class="np-kv-grid">';
		h += field('نام', 'first_name', d.first_name);
		h += field('نام خانوادگی', 'last_name', d.last_name);
		h += field('شماره موبایل', 'phone', d.phone, { ltr: true, inputmode: 'numeric', display: toFa(d.phone) });
		h += field('ایمیل', 'email', d.email, { ltr: true });
		h += '</div><div class="np-kv"><span class="np-kv__label">هنرجوی خارج از کشور</span><span class="np-kv__value">' +
			(d.editable ? '<label class="np-switch np-switch--sm"><input type="checkbox" name="is_overseas" value="1"' + (d.overseas ? ' checked' : '') + '><span class="np-switch__track"></span><span>' + (d.overseas ? 'بله' : 'خیر') + '</span></label>' : (d.overseas ? 'بله' : 'خیر')) + '</span></div>';
		h += '<div class="np-kv"><span class="np-kv__label">زمان ثبت</span><span class="np-kv__value">' + esc(d.submitted) + '</span></div>';
		if (d.match) { h += '<p class="np-note">' + esc(d.match) + '</p>'; }
		h += '</section>';

		h += '<section class="np-section"><h4>پرداخت و تخصیص</h4>';
		h += field('مبلغ واریزی', 'amount', d.editable ? toFa(d.amount_raw) : d.amount, { ltr: true, inputmode: 'numeric' });
		h += '<div class="np-table-wrap"><table class="np-alloc-table"><thead><tr><th>دوره</th><th>قیمت اصلی</th><th>سهم پرداخت</th><th>تخفیف</th></tr></thead><tbody>';
		d.items.forEach(function (it) {
			var note = (it.price_now !== null && it.price_now !== it.price) ? '<small class="np-warn-text">قیمت فعلی: ' + esc(money(it.price_now)) + '</small>' : '';
			h += '<tr><td>' + esc(it.name) + '</td><td>' + (it.price ? esc(it.price_fmt) : 'رایگان / آزاد') + note + '</td><td>' +
				(d.editable ? '<input class="np-input np-input--sm" data-alloc="' + it.product_id + '" value="' + esc(toFa(it.allocated)) + '" inputmode="numeric" dir="ltr" aria-label="سهم ' + esc(it.name) + '">' : esc(it.allocated_fmt)) +
				'</td><td data-disc="' + it.product_id + '">' + esc(it.discount_fmt) + '</td></tr>';
		});
		h += '</tbody></table></div><p class="np-kv__err" data-err="allocations"></p>';
		if (d.editable && d.items.length > 1) { h += '<button type="button" class="np-btn np-btn--ghost np-btn--sm" data-np-split>تقسیم مساوی مبلغ</button>'; }
		h += '</section>';

		if (d.status === 'approved' || d.status === 'rejected') {
			h += '<section class="np-section"><h4>نتیجه بررسی</h4>';
			h += '<div class="np-kv"><span class="np-kv__label">بررسی‌کننده</span><span class="np-kv__value">' + esc(d.reviewer || '-') + '</span></div>';
			h += '<div class="np-kv"><span class="np-kv__label">زمان تصمیم</span><span class="np-kv__value">' + esc(d.decided) + '</span></div>';
			if (d.order_id) { h += '<div class="np-kv"><span class="np-kv__label">سفارش ووکامرس</span><span class="np-kv__value">' + (d.order_url ? '<a href="' + esc(d.order_url) + '" target="_blank" rel="noopener">#' + toFa(d.order_id) + '</a>' : '#' + toFa(d.order_id)) + '</span></div>'; }
			if (d.reject_internal) { h += '<div class="np-kv"><span class="np-kv__label">دلیل داخلی</span><span class="np-kv__value">' + esc(d.reject_internal) + '</span></div>'; }
			if (d.reject_customer) { h += '<div class="np-kv"><span class="np-kv__label">توضیح برای مشتری</span><span class="np-kv__value">' + esc(d.reject_customer) + '</span></div>'; }
			h += '</section>';
		}
		h += '</div></div>';

		if (d.notifications.length) {
			var chan = { sms: 'پیامک', email: 'ایمیل', telegram: 'تلگرام' };
			var ev = { submitted: 'ثبت رسید', approved: 'تأیید', rejected: 'رد' };
			var stl = { sent: 'ارسال شد', failed: 'ناموفق', skipped: 'ارسال نشد' };
			h += '<section class="np-section"><h4>اعلان‌ها</h4><ul class="np-notes">';
			d.notifications.forEach(function (n) {
				h += '<li class="np-notes__item np-notes__item--' + esc(n.status) + '"><span class="np-notes__chan">' + esc(chan[n.channel] || n.channel) + ' · ' + esc(ev[n.event] || n.event) + '</span>' +
					'<span class="np-notes__status">' + esc(stl[n.status] || n.status) + (n.attempts > 1 ? ' (' + toFa(n.attempts) + ' تلاش)' : '') + '</span>' +
					'<span class="np-notes__meta" dir="auto">' + esc(n.recipient) + ' | ' + esc(n.date) + (n.msgid ? ' | شناسه پیام: ' + esc(n.msgid) : '') + '</span>' +
					(n.message ? '<span class="np-notes__msg">' + esc(n.message) + '</span>' : '') +
					(n.status === 'failed' ? '<button type="button" class="np-btn np-btn--ghost np-btn--xs" data-retry="' + n.id + '">ارسال مجدد</button>' : '') + '</li>';
			});
			h += '</ul></section>';
		}
		var labels = { submitted: 'ثبت رسید', edited: 'ویرایش اطلاعات', approved: 'تأیید', rejected: 'رد', flagged: 'علامت‌گذاری برای بررسی دستی', notify_retry: 'ارسال مجدد اعلان', notify_error: 'خطای اعلان', image_purged: 'حذف تصویر', privacy_erased: 'حذف داده شخصی' };
		h += '<section class="np-section"><h4>تاریخچه</h4><ol class="np-timeline">';
		d.audit.forEach(function (a) {
			var diff = '';
			if (a.action === 'edited' && a.before && a.after) {
				Object.keys(a.after).forEach(function (k) {
					if (JSON.stringify(a.before[k]) !== JSON.stringify(a.after[k])) {
						diff += '<li><code>' + esc(k) + '</code>: <del>' + esc(JSON.stringify(a.before[k])) + '</del> ← <ins>' + esc(JSON.stringify(a.after[k])) + '</ins></li>';
					}
				});
				diff = diff ? '<ul class="np-diff">' + diff + '</ul>' : '';
			}
			h += '<li class="np-timeline__item np-timeline__item--' + esc(a.action) + '"><strong>' + esc(labels[a.action] || a.action) + '</strong><span class="np-timeline__meta">' + esc(a.actor) + ' | ' + esc(a.date) + '</span>' +
				(a.note ? '<span class="np-timeline__note">' + esc(a.note).replace(/\n/g, '<br>') + '</span>' : '') + diff + '</li>';
		});
		h += '</ol></section>';
		body.innerHTML = h;

		var a = '';
		if (d.editable) {
			a += '<button type="button" class="np-btn np-btn--ghost" data-np-save disabled>ذخیره تغییرات</button>';
			a += '<span class="np-foot-spacer"></span>';
			a += '<button type="button" class="np-btn np-btn--danger-ghost" data-np-reject-open>رد رسید</button>';
			a += '<button type="button" class="np-btn np-btn--success" data-np-approve><span>تأیید رسید و ساخت سفارش</span></button>';
		} else {
			a += '<span class="np-foot-note">این رسید در وضعیت «' + esc(cfg.statuses[d.status] || d.status) + '» است و قابل تغییر نیست.</span>';
		}
		actions.innerHTML = a;
		bindDetail();
	}

	function markDirty() {
		var s = q('[data-np-save]', actions);
		if (s) { s.disabled = false; s.classList.add('np-btn--primary'); s.classList.remove('np-btn--ghost'); }
		var ap = q('[data-np-approve]', actions);
		if (ap) { ap.disabled = true; ap.title = 'ابتدا تغییرات را ذخیره کنید'; }
	}
	function bindDetail() {
		qa('input', body).forEach(function (inp) { inp.addEventListener('input', markDirty); inp.addEventListener('change', markDirty); });
		qa('[data-alloc]', body).forEach(function (inp) {
			inp.addEventListener('input', function () {
				var digits = toEn(inp.value).replace(/\D/g, '');
				inp.value = digits ? toFa(digits.replace(/\B(?=(\d{3})+(?!\d))/g, '٬')) : '';
				var it = current.items.filter(function (x) { return String(x.product_id) === inp.getAttribute('data-alloc'); })[0];
				var v = parseAmount(inp.value) || 0;
				var cell = q('[data-disc="' + it.product_id + '"]', body);
				var over = it.price > 0 && v > it.price;
				cell.textContent = over ? 'بیشتر از قیمت!' : money(it.price > 0 ? it.price - v : 0);
				cell.classList.toggle('np-warn-text', over);
			});
		});
		var split = q('[data-np-split]', body);
		if (split) {
			split.addEventListener('click', function () {
				var total = parseAmount(q('input[name=amount]', body).value) || 0;
				var inputs = qa('[data-alloc]', body);
				var share = Math.floor(total / inputs.length);
				inputs.forEach(function (inp, i) {
					inp.value = toFa(String(share + (i === inputs.length - 1 ? total - share * inputs.length : 0)));
					inp.dispatchEvent(new Event('input'));
				});
			});
		}
		var img = q('[data-np-open-image]', body);
		if (img) { img.addEventListener('click', function () { openViewer(current.image, current.download); }); }
		qa('[data-retry]', body).forEach(function (b) {
			b.addEventListener('click', function () {
				b.disabled = true;
				api('retry', { notification_id: b.getAttribute('data-retry') }).then(function (j) {
					toast(j.data.message, j.success ? 'ok' : 'error');
					if (j.data.receipt) { render(j.data.receipt); } else { b.disabled = false; }
				});
			});
		});
	}
	function collect() {
		var data = { id: current.id };
		['first_name', 'last_name', 'phone', 'email'].forEach(function (k) { data[k] = toEn(q('input[name=' + k + ']', body).value); });
		var amt = q('input[name=amount]', body).value;
		data.amount = parseAmount(amt) === null ? amt : String(parseAmount(amt));
		data.is_overseas = q('input[name=is_overseas]', body).checked ? '1' : '';
		var alloc = {};
		qa('[data-alloc]', body).forEach(function (inp) { alloc[inp.getAttribute('data-alloc')] = parseAmount(inp.value) === null ? inp.value : String(parseAmount(inp.value)); });
		data.allocations = alloc;
		return data;
	}
	actions.addEventListener('click', function (e) {
		var t = e.target.closest('button');
		if (!t || t.disabled) { return; }
		if (t.hasAttribute('data-np-save')) {
			t.disabled = true;
			qa('[data-err]', body).forEach(function (x) { x.textContent = ''; });
			api('update', collect()).then(function (j) {
				if (j.success) { toast(j.data.message); render(j.data.receipt); loadQueue(); return; }
				t.disabled = false;
				toast(j.data.message, 'error');
				var f = j.data.fields || {};
				Object.keys(f).forEach(function (k) { var el = q('[data-err="' + k + '"]', body); if (el) { el.textContent = f[k]; } });
			});
		} else if (t.hasAttribute('data-np-approve')) {
			approve(t, current.id);
		} else if (t.hasAttribute('data-np-reject-open')) {
			openReject(current);
		}
	});

	/* ================= reject modal ================= */
	var rejectModal = q('[data-np-reject]');
	var rejectId = null;
	function openReject(c) {
		rejectId = c.id;
		q('[data-np-reject-uid]', rejectModal).textContent = c.uid;
		rejectModal.hidden = false;
		q('#np-rj-internal', rejectModal).focus();
	}
	q('[data-np-reject-cancel]', rejectModal).addEventListener('click', function () { rejectModal.hidden = true; });
	q('[data-np-reject-confirm]', rejectModal).addEventListener('click', function (e) {
		var b = e.currentTarget;
		b.disabled = true;
		api('reject', { id: rejectId, internal: q('#np-rj-internal', rejectModal).value, customer: q('#np-rj-customer', rejectModal).value }).then(function (j) {
			b.disabled = false;
			toast(j.data.message, j.success ? 'ok' : 'error');
			if (j.success) {
				rejectModal.hidden = true;
				q('#np-rj-internal', rejectModal).value = '';
				q('#np-rj-customer', rejectModal).value = '';
				if (!drawer.hidden && current && current.id === rejectId) { render(j.data.receipt); }
				loadQueue(); loadArchive(); loadStats();
			}
		});
	});

	/* ================= image lightbox (zoom, pan, download) ================= */
	var viewer = q('[data-np-viewer]');
	var vImg = q('[data-np-viewer-img]', viewer);
	var stage = q('[data-np-stage]', viewer);
	var z = { s: 1, x: 0, y: 0 };
	function apply() { vImg.style.transform = 'translate(' + z.x + 'px,' + z.y + 'px) scale(' + z.s + ')'; }
	function openViewer(src, download) {
		vImg.src = src;
		q('[data-np-download]', viewer).href = download || src;
		z = { s: 1, x: 0, y: 0 }; apply();
		viewer.hidden = false;
		document.documentElement.classList.add('np-lock');
		q('[data-np-viewer-close]', viewer).focus();
	}
	function closeViewer() {
		viewer.hidden = true;
		if (drawer.hidden) { document.documentElement.classList.remove('np-lock'); }
	}
	q('[data-np-viewer-close]', viewer).addEventListener('click', closeViewer);
	stage.addEventListener('click', function (e) { if (e.target === stage) { closeViewer(); } });
	viewer.addEventListener('click', function (e) {
		var b = e.target.closest('[data-zoom]');
		if (!b) { return; }
		var k = b.getAttribute('data-zoom');
		if (k === 'in') { z.s = Math.min(6, z.s * 1.3); } else if (k === 'out') { z.s = Math.max(0.5, z.s / 1.3); } else { z = { s: 1, x: 0, y: 0 }; }
		apply();
	});
	stage.addEventListener('wheel', function (e) { e.preventDefault(); z.s = Math.min(6, Math.max(0.5, z.s * (e.deltaY < 0 ? 1.12 : 0.89))); apply(); }, { passive: false });
	var drag = null;
	vImg.addEventListener('pointerdown', function (e) { drag = { x: e.clientX - z.x, y: e.clientY - z.y }; vImg.setPointerCapture(e.pointerId); });
	vImg.addEventListener('pointermove', function (e) { if (drag) { z.x = e.clientX - drag.x; z.y = e.clientY - drag.y; apply(); } });
	vImg.addEventListener('pointerup', function () { drag = null; });
	vImg.addEventListener('dblclick', function () { z.s = z.s > 1 ? 1 : 2.5; if (z.s === 1) { z.x = 0; z.y = 0; } apply(); });

	document.addEventListener('keydown', function (e) {
		if (e.key !== 'Escape') { return; }
		if (!viewer.hidden) { closeViewer(); } else if (!rejectModal.hidden) { rejectModal.hidden = true; } else if (!drawer.hidden) { closeDrawer(); }
	});

	loadQueue(1);
	loadArchive(1);
	loadStats();
	if (cfg.openUid) { openReceipt({ uid: cfg.openUid }); }
})();
