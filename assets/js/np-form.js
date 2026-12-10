/* Naghmeh Pardakht | customer receipt form. No dependencies. */
(function () {
	'use strict';

	var cfg = window.NPForm || {};
	var root = document.querySelector('[data-np-form]');
	// The card (and its copy buttons) also works when no course is enabled and the form is absent.
	var wrap = root ? root.closest('.np-form-wrap') : document.querySelector('.np-form-wrap');
	if (!wrap || !wrap.querySelector('.np-bankcard')) { return; }

	/* ---------- helpers ---------- */
	var FA = '۰۱۲۳۴۵۶۷۸۹', AR = '٠١٢٣٤٥٦٧٨٩';
	function toEn(s) {
		return String(s || '').replace(/[۰-۹]/g, function (d) { return FA.indexOf(d); })
			.replace(/[٠-٩]/g, function (d) { return AR.indexOf(d); });
	}
	function toFa(s) { return String(s).replace(/\d/g, function (d) { return FA[d]; }); }
	function money(n) { return toFa(String(n).replace(/\B(?=(\d{3})+(?!\d))/g, '٬')) + ' تومان'; }
	function parseAmount(v) {
		var s = toEn(v).replace(/[\s,٬،.]/g, '');
		return /^\d{1,13}$/.test(s) ? parseInt(s, 10) : null;
	}
	function normName(v) {
		return String(v || '').replace(/[يى]/g, 'ی').replace(/ك/g, 'ک').replace(/\s+/g, ' ').trim();
	}
	function normPhone(v) {
		var s = toEn(v).replace(/[\s\-().]/g, '');
		var m = s.match(/^(?:\+98|0098)(9\d{9})$/) || s.match(/^98(9\d{9})$/);
		return m ? '0' + m[1] : s;
	}
	/* ---------- bank card (card vs IBAN, or both together) ---------- */
	var card = wrap.querySelector('.np-bankcard');
	var both = !!cfg.showBoth && card.getAttribute('data-mode') === 'both';
	var copyBtn = wrap.querySelector('[data-np-copy]');
	function updateBank() {
		if (both || !copyBtn) { return; } // Both numbers always visible: nothing to switch.
		var v = root ? (parseAmount(root.querySelector('#np-amount').value) || 0) : 0;
		var useIban = cfg.hasIban && (!cfg.hasCard || (cfg.threshold > 0 && v >= cfg.threshold));
		card.setAttribute('data-mode', useIban ? 'iban' : 'card');
		card.querySelector('[data-np-card-view]').hidden = useIban;
		card.querySelector('[data-np-iban-view]').hidden = !useIban;
		copyBtn.querySelector('[data-np-copy-label]').textContent = useIban ? 'کپی شماره شبا' : 'کپی شماره کارت';
	}
	function copyText(btn, text) {
		var done = function () {
			var label = btn.querySelector('[data-np-copy-label]');
			var old = label.getAttribute('data-label') || label.textContent;
			label.setAttribute('data-label', old);
			label.textContent = 'کپی شد ✓';
			btn.classList.add('is-copied');
			clearTimeout(btn._t);
			btn._t = setTimeout(function () { label.textContent = old; btn.classList.remove('is-copied'); }, 1600);
		};
		if (navigator.clipboard && window.isSecureContext) {
			navigator.clipboard.writeText(text).then(done);
		} else {
			var t = document.createElement('textarea');
			t.value = text; t.setAttribute('readonly', ''); t.style.position = 'fixed'; t.style.opacity = '0';
			document.body.appendChild(t); t.select();
			try { document.execCommand('copy'); done(); } catch (e) { /* ignore */ }
			document.body.removeChild(t);
		}
	}
	function sourceOf(el) { return el.getAttribute('data-np-copy-source').replace(/\s/g, ''); }
	if (copyBtn) {
		copyBtn.addEventListener('click', function () {
			var view = card.querySelector(card.getAttribute('data-mode') === 'iban' ? '[data-np-iban-view]' : '[data-np-card-view]');
			copyText(copyBtn, sourceOf(view.querySelector('[data-np-copy-source]')));
		});
	}
	Array.prototype.forEach.call(card.querySelectorAll('[data-np-copy-target]'), function (btn) {
		btn.addEventListener('click', function () {
			copyText(btn, sourceOf(card.querySelector('[data-np-source="' + btn.getAttribute('data-np-copy-target') + '"]')));
		});
	});

	if (!root) { return; } // Everything below needs the form.

	var NAME_RE = /^[ء-غف-يپچژکگیۀآأؤئ‌ ]+$/;
	var EMAIL_RE = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/;

	function field(name) { return root.querySelector('[data-field="' + name + '"]'); }
	function setState(name, state, msg) {
		var f = field(name);
		if (!f) { return; }
		f.classList.remove('is-valid', 'is-invalid', 'is-checking');
		if (state) { f.classList.add('is-' + state); }
		var m = f.querySelector('[data-np-msg]');
		if (m) { m.textContent = msg || ''; }
		var input = f.querySelector('input:not([type=checkbox])');
		if (input) { input.setAttribute('aria-invalid', state === 'invalid' ? 'true' : 'false'); }
	}

	/* ---------- result page: what was submitted + screenshot prompt ---------- */
	function renderSummary(s, d) {
		s.querySelectorAll('[data-np-ref]').forEach(function (el) { el.textContent = d.receipt_uid || ''; });
		if (!d.amount) { return; } // Older server response: only the tracking ID.
		var rows = [['نام', d.name], ['مبلغ واریزی', d.amount]];
		(d.courses || []).forEach(function (c, i) { rows.push([i ? '' : (d.courses.length > 1 ? 'دوره‌ها' : 'دوره'), c.name, '', d.courses.length > 1 ? c.amount : '']); });
		if (d.phone) { rows.push(['موبایل', d.phone, 'ltr']); }
		if (d.overseas) { rows.push(['محل سکونت', 'خارج از کشور']); }
		if (d.email) { rows.push(['ایمیل', d.email, 'ltr']); }
		rows.push(['زمان ثبت', d.date]);
		var dl = s.querySelector('[data-np-sum-list]');
		dl.innerHTML = '';
		rows.forEach(function (r) {
			var div = document.createElement('div');
			var dt = document.createElement('dt'); dt.textContent = r[0];
			var dd = document.createElement('dd'); dd.textContent = r[1] || ''; if (r[2]) { dd.setAttribute('dir', r[2]); }
			if (r[3]) { var sm = document.createElement('small'); sm.textContent = r[3]; dd.appendChild(sm); }
			div.appendChild(dt); div.appendChild(dd); dl.appendChild(div);
		});
		var thumb = root.querySelector('[data-np-preview]');
		var img = s.querySelector('[data-np-sum-img]');
		if (thumb && thumb.getAttribute('src')) { img.src = thumb.getAttribute('src'); img.hidden = false; }
		s.querySelector('[data-np-summary]').hidden = false;
		s.querySelector('[data-np-shot]').hidden = false;
		s.querySelector('[data-np-ref-plain]').hidden = true;
	}

	function shake(el) {
		if (!el || !el.classList) { return; }
		el.classList.remove('np-shake');
		void el.offsetWidth; // Restart the animation.
		el.classList.add('np-shake');
		setTimeout(function () { el.classList.remove('np-shake'); }, 450);
	}

	var timers = {};
	function debounced(name, fn) {
		var f = field(name);
		if (f) { f.classList.add('is-checking'); }
		clearTimeout(timers[name]);
		timers[name] = setTimeout(fn, 380);
	}

	/* ---------- validators (mirror server rules) ---------- */
	var overseas = root.querySelector('[data-np-overseas]');
	var fileInput = root.querySelector('#np-receipt');
	var validators = {
		receipt: function () {
			var f = fileInput.files && fileInput.files[0];
			if (!f) { return 'لطفاً تصویر رسید پرداخت را بارگذاری کنید.'; }
			if (['image/jpeg', 'image/png', 'image/webp'].indexOf(f.type) === -1 || !/\.(jpe?g|png|webp)$/i.test(f.name)) {
				return 'فرمت فایل پشتیبانی نمی‌شود. فقط تصاویر JPG، PNG و WebP پذیرفته می‌شوند.';
			}
			if (f.size > cfg.maxBytes) { return 'حجم فایل بیش از حد مجاز (' + toFa(cfg.maxMb) + ' مگابایت) است.'; }
			return '';
		},
		amount: function () {
			var raw = root.querySelector('#np-amount').value;
			var v = parseAmount(raw);
			if (!raw.trim() || v === null) { return 'لطفاً مبلغ واریزی را به تومان و فقط با رقم وارد کنید.'; }
			if (v < cfg.minAmount) { return 'مبلغ واریزی نمی‌تواند کمتر از ' + money(cfg.minAmount) + ' باشد.'; }
			if (v > cfg.maxAmount) { return 'مبلغ واریزی نمی‌تواند بیشتر از ' + money(cfg.maxAmount) + ' باشد.'; }
			return '';
		},
		products: function () {
			return root.querySelectorAll('.np-course__check:checked').length ? '' : 'لطفاً حداقل یک دوره را انتخاب کنید.';
		},
		first_name: function () {
			var v = normName(root.querySelector('#np-first').value);
			if (!v) { return 'لطفاً نام را وارد کنید.'; }
			return NAME_RE.test(v) && v.length >= 2 ? '' : 'نام باید فقط با حروف فارسی نوشته شود.';
		},
		last_name: function () {
			var v = normName(root.querySelector('#np-last').value);
			if (!v) { return 'لطفاً نام خانوادگی را وارد کنید.'; }
			return NAME_RE.test(v) && v.length >= 2 ? '' : 'نام خانوادگی باید فقط با حروف فارسی نوشته شود.';
		},
		phone: function () {
			if (overseas.checked) { return ''; }
			var v = normPhone(root.querySelector('#np-phone').value);
			if (!v) { return 'لطفاً شماره موبایل را وارد کنید.'; }
			return /^09\d{9}$/.test(v) ? '' : 'شماره موبایل باید ۱۱ رقم باشد و با ۰۹ شروع شود.';
		},
		email: function () {
			var v = toEn(root.querySelector('#np-email').value).trim();
			if (!v) { return overseas.checked ? 'برای هنرجویان خارج از کشور وارد کردن ایمیل الزامی است.' : ''; }
			return EMAIL_RE.test(v) ? '' : 'آدرس ایمیل معتبر نیست.';
		},
		password: function () {
			var v = root.querySelector('#np-password').value;
			if (v.length < 12) { return 'رمز عبور باید حداقل ۱۲ کاراکتر باشد.'; }
			if (!/\p{L}/u.test(v)) { return 'رمز عبور باید حداقل یک حرف داشته باشد.'; }
			if (!/[0-9۰-۹٠-٩]/.test(v)) { return 'رمز عبور باید حداقل یک عدد داشته باشد.'; }
			if (cfg.pwAlnum && /[^\p{L}\p{N}]/u.test(v)) { return 'رمز عبور فقط می‌تواند شامل حروف و اعداد باشد (بدون فاصله و نماد).'; }
			return '';
		}
	};
	function check(name, silentEmpty) {
		var err = validators[name]();
		var f = field(name);
		var input = f && f.querySelector('input:not([type=checkbox])');
		if (silentEmpty && input && !input.value && name !== 'email') { setState(name, null, ''); return !err; }
		if (name === 'email' && !err && !root.querySelector('#np-email').value) { setState(name, null, ''); return true; }
		setState(name, err ? 'invalid' : 'valid', err);
		return !err;
	}

	/* ---------- amount formatting ---------- */
	var amount = root.querySelector('#np-amount');
	amount.addEventListener('input', function () {
		var digits = toEn(amount.value).replace(/\D/g, '').replace(/^0+(?=\d)/, '').slice(0, 13);
		amount.value = digits ? toFa(digits.replace(/\B(?=(\d{3})+(?!\d))/g, '٬')) : '';
		updateBank();
		renderAlloc();
		debounced('amount', function () { check('amount'); });
	});

	/* ---------- allocation preview ---------- */
	var products = {};
	(cfg.products || []).forEach(function (p) { products[p.id] = p; });
	function renderAlloc() {
		var box = root.querySelector('[data-np-alloc]');
		var rows = root.querySelector('[data-np-alloc-rows]');
		var sel = Array.prototype.map.call(root.querySelectorAll('.np-course__check:checked'), function (c) { return products[c.value]; }).filter(Boolean);
		var total = parseAmount(amount.value) || 0;
		if (!sel.length || !total) { box.hidden = true; return; }
		var share = Math.floor(total / sel.length);
		var html = '';
		sel.forEach(function (p, i) {
			var a = share + (i === sel.length - 1 ? total - share * sel.length : 0);
			var priced = p.price_toman != null && +p.price_toman > 0; // Hidden or zero prices: no discount hints.
			var disc = priced ? p.price_toman - a : 0;
			html += '<div class="np-alloc__row"><span class="np-alloc__name"></span><span class="np-alloc__vals">' +
				'<span>' + money(a) + '</span>' +
				(disc > 0 ? '<small class="np-alloc__disc">تخفیف ' + money(disc) + '</small>' : '') +
				(disc < 0 ? '<small class="np-alloc__warn">بیشتر از قیمت دوره</small>' : '') +
				'</span></div>';
		});
		rows.innerHTML = html;
		Array.prototype.forEach.call(rows.querySelectorAll('.np-alloc__name'), function (el, i) { el.textContent = sel[i].name; });
		box.hidden = false;
	}
	Array.prototype.forEach.call(root.querySelectorAll('.np-course__check'), function (c) {
		c.addEventListener('change', function () {
			c.closest('.np-course').classList.toggle('is-selected', c.checked);
			renderAlloc();
			check('products');
		});
	});

	/* ---------- upload ---------- */
	var drop = root.querySelector('[data-np-drop]');
	function showPreview() {
		var ok = check('receipt');
		var f = fileInput.files && fileInput.files[0];
		var prev = drop.querySelector('.np-drop__preview');
		var empty = drop.querySelector('.np-drop__empty');
		if (ok && f) {
			var img = drop.querySelector('[data-np-preview]');
			if (img.src && img.src.indexOf('blob:') === 0) { URL.revokeObjectURL(img.src); }
			img.src = URL.createObjectURL(f);
			drop.querySelector('[data-np-file-name]').textContent = f.name + ' (' + toFa((f.size / 1048576).toFixed(1)) + ' مگابایت)';
			prev.hidden = false; empty.hidden = true;
		} else {
			prev.hidden = true; empty.hidden = false;
		}
	}
	fileInput.addEventListener('change', showPreview);
	['dragenter', 'dragover'].forEach(function (ev) {
		drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.add('is-drag'); });
	});
	['dragleave', 'drop'].forEach(function (ev) {
		drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.remove('is-drag'); });
	});
	drop.addEventListener('drop', function (e) {
		if (e.dataTransfer && e.dataTransfer.files.length) {
			fileInput.files = e.dataTransfer.files;
			showPreview();
		}
	});

	/* ---------- text fields ---------- */
	[['first_name', '#np-first'], ['last_name', '#np-last'], ['phone', '#np-phone'], ['email', '#np-email'], ['password', '#np-password']].forEach(function (pair) {
		var el = root.querySelector(pair[1]);
		el.addEventListener('input', function () { debounced(pair[0], function () { check(pair[0], true); }); });
		el.addEventListener('blur', function () { clearTimeout(timers[pair[0]]); check(pair[0], pair[0] === 'email'); });
	});
	root.querySelector('#np-phone').addEventListener('input', function (e) {
		var v = toEn(e.target.value);
		if (v !== e.target.value) { e.target.value = v; }
	});

	/* ---------- overseas toggle ---------- */
	function applyOverseas() {
		var on = overseas.checked;
		var pw = root.querySelector('[data-np-phone-wrap]');
		pw.hidden = on;
		root.querySelector('[data-np-phone-label]').classList.toggle('is-muted', on);
		root.querySelector('#np-phone').required = !on;
		root.querySelector('#np-email').required = on;
		root.querySelector('[data-np-email-req]').hidden = !on;
		root.querySelector('[data-np-email-opt]').hidden = on;
		setState('phone', null, '');
		if (on || root.querySelector('#np-email').value) { check('email', !on); } else { setState('email', null, ''); }
	}
	overseas.addEventListener('change', applyOverseas);

	/* ---------- password strength + toggle ---------- */
	var pwInput = root.querySelector('#np-password');
	var meter = root.querySelector('[data-np-strength]');
	var meterText = root.querySelector('[data-np-strength-text]');
	pwInput.addEventListener('input', function () {
		var v = pwInput.value, score = 0;
		if (v.length >= 12) { score++; }
		if (/\p{L}/u.test(v) && /\d/.test(toEn(v))) { score++; }
		if (/[A-Z]/.test(v) && /[a-z]/.test(v) || /[؀-ۿ]/.test(v)) { score++; }
		if (/[^\p{L}\d]/u.test(v) || v.length >= 16) { score++; }
		if (validators.password()) { score = Math.min(score, 1); }
		var labels = [cfg.pwAlnum ? 'حداقل ۱۲ کاراکتر، فقط حرف و عدد' : 'حداقل ۱۲ کاراکتر، شامل حرف و عدد', 'ضعیف', 'متوسط', 'خوب', 'قوی'];
		meter.setAttribute('data-level', v ? String(Math.max(1, score)) : '0');
		meterText.textContent = v ? labels[Math.max(1, score)] : labels[0];
	});
	var toggle = root.querySelector('[data-np-pw-toggle]');
	toggle.addEventListener('click', function () {
		var show = pwInput.type === 'password';
		pwInput.type = show ? 'text' : 'password';
		toggle.setAttribute('aria-pressed', show ? 'true' : 'false');
		toggle.setAttribute('aria-label', show ? 'پنهان کردن رمز عبور' : 'نمایش رمز عبور');
	});

	/* ---------- nonce (fetched fresh so cached pages keep working) ---------- */
	var tokens = null;
	function loadTokens() {
		var fd = new FormData();
		fd.append('action', 'np_form_nonce');
		return fetch(cfg.ajaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' })
			.then(function (r) { return r.json(); })
			.then(function (j) { if (j && j.success) { tokens = j.data; } return tokens; });
	}
	loadTokens();

	/* ---------- submit ---------- */
	var submitBtn = root.querySelector('[data-np-submit]');
	var formError = root.querySelector('[data-np-form-error]');
	root.addEventListener('submit', function (e) {
		e.preventDefault();
		formError.hidden = true;
		var ok = true, first = null;
		Object.keys(validators).forEach(function (k) {
			if (!check(k)) { ok = false; first = first || field(k); }
		});
		if (!ok) {
			if (first) { shake(first); first.scrollIntoView({ behavior: 'smooth', block: 'center' }); var i = first.querySelector('input'); if (i) { i.focus({ preventScroll: true }); } }
			return;
		}
		var send = function () {
			var fd = new FormData(root);
			fd.set('amount', String(parseAmount(amount.value)));
			fd.set('phone', overseas.checked ? '' : normPhone(root.querySelector('#np-phone').value));
			fd.set('email', toEn(root.querySelector('#np-email').value).trim());
			fd.append('action', 'np_submit_receipt');
			fd.append('_np_nonce', tokens ? tokens.nonce : '');
			fd.append('_np_ts', tokens ? tokens.ts : '');
			submitBtn.disabled = true;
			submitBtn.classList.add('is-loading');
			fetch(cfg.ajaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' })
				.then(function (r) { return r.json().catch(function () { return { success: false, data: { errors: { form: 'پاسخ نامعتبر از سرور دریافت شد. لطفاً دوباره تلاش کنید.' } } }; }); })
				.then(function (j) {
					if (j && j.success) {
						root.hidden = true;
						wrap.querySelector('.np-bankcard').classList.add('is-done');
						var s = wrap.querySelector('[data-np-success]');
						renderSummary(s, j.data);
						s.hidden = false;
						s.focus();
						s.scrollIntoView({ behavior: 'smooth', block: 'center' });
						return;
					}
					var errs = (j && j.data && j.data.errors) || { form: 'خطای ناشناخته‌ای رخ داد.' };
					var firstErr = null;
					Object.keys(errs).forEach(function (k) {
						if (k === 'form') { formError.textContent = errs[k]; formError.hidden = false; firstErr = firstErr || formError; }
						else { setState(k, 'invalid', errs[k]); firstErr = firstErr || field(k); }
					});
					if (firstErr) { shake(firstErr); firstErr.scrollIntoView({ behavior: 'smooth', block: 'center' }); }
					loadTokens();
				})
				.catch(function () {
					formError.textContent = 'ارتباط با سرور برقرار نشد. اتصال اینترنت خود را بررسی و دوباره تلاش کنید.';
					formError.hidden = false;
				})
				.then(function () { submitBtn.disabled = false; submitBtn.classList.remove('is-loading'); });
		};
		if (tokens) { send(); } else { loadTokens().then(send, send); }
	});

	updateBank();
})();
