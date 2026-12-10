/* Naghmeh Pardakht | admin screens. No external dependencies (wp.media used for the logo picker). */
(function () {
	'use strict';
	var cfg = window.NPAdmin || {};
	var FA = '۰۱۲۳۴۵۶۷۸۹';
	function toFa(s) { return String(s).replace(/\d/g, function (d) { return FA[d]; }); }
	function fmt(n) { return toFa(String(Math.round(n)).replace(/\B(?=(\d{3})+(?!\d))/g, '٬')); }
	function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
	var queue = Promise.resolve();
	// Requests run one after another: settings are a single option, so two parallel writes
	// would each save their own stale copy and one change would be lost.
	function post(action, data) {
		var run = function () { return send(action, data); };
		var p = queue.then(run, run);
		queue = p.then(function () {}, function () {});
		return p;
	}
	function send(action, data) {
		var fd = new FormData();
		fd.append('action', 'np_admin_' + action);
		fd.append('nonce', cfg.nonce);
		Object.keys(data || {}).forEach(function (k) {
			if (Array.isArray(data[k])) { data[k].forEach(function (v) { fd.append(k + '[]', v); }); } else { fd.append(k, data[k]); }
		});
		return fetch(cfg.ajaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' })
			.then(function (r) { return r.json(); })
			.catch(function () { return { success: false, data: { message: 'خطای ارتباط با سرور' } }; });
	}

	/* ---------- keep the active tab visible on narrow screens ---------- */
	var activeTab = document.querySelector('.np-a-tab.is-active');
	if (activeTab && activeTab.parentNode.scrollWidth > activeTab.parentNode.clientWidth) {
		activeTab.scrollIntoView({ block: 'nearest', inline: 'center' });
		window.scrollTo(0, 0);
	}

	/* ---------- theme font detection ----------
	 * Loads the home page in a hidden, script-less, same-origin iframe and reads the computed
	 * font of a paragraph and a heading plus the matching @font-face rules. Runs automatically
	 * when the stored result is missing/old or the theme changed, and from the appearance tab. */
	var GENERIC = /^(serif|sans-serif|monospace|cursive|fantasy|system-ui|ui-sans-serif|ui-serif|ui-monospace|ui-rounded|math|emoji|fangsong|-apple-system|blinkmacsystemfont)$/i;
	function families(stack) {
		return String(stack || '').split(',').map(function (f) { return f.trim().replace(/^["']|["']$/g, ''); }).filter(Boolean);
	}
	function probeFonts(url) {
		return new Promise(function (resolve, reject) {
			var fr = document.createElement('iframe');
			fr.setAttribute('sandbox', 'allow-same-origin');
			fr.setAttribute('aria-hidden', 'true');
			fr.tabIndex = -1;
			fr.style.cssText = 'position:fixed;top:0;right:0;width:1280px;max-width:100vw;height:720px;visibility:hidden;pointer-events:none;border:0;z-index:-1;opacity:0';
			var done = false;
			var finish = function (err, data) {
				if (done) { return; }
				done = true;
				clearTimeout(timer);
				if (fr.parentNode) { fr.parentNode.removeChild(fr); }
				if (err) { reject(err); } else { resolve(data); }
			};
			var timer = setTimeout(function () { finish(new Error('timeout')); }, 25000);
			fr.addEventListener('load', function () {
				if (!fr.srcdoc) { return; }
				// Give stylesheets and web fonts a moment to apply.
				setTimeout(function () { try { finish(null, readFonts(fr.contentDocument, fr.contentWindow)); } catch (e) { finish(e); } }, 400);
			});
			// Fetch the page and drop its scripts and inline handlers first: the theme's code never
			// runs here and the console stays clean (a sandboxed frame logs an error per script).
			fetch(url, { credentials: 'same-origin' }).then(function (r) { return r.text(); }).then(function (html) {
				html = html.replace(/<script\b[\s\S]*?<\/script\s*>/gi, '').replace(/<script\b[^>]*\/?>/gi, '')
					.replace(/\son[a-z]+\s*=\s*("[^"]*"|'[^']*'|[^\s>]+)/gi, '')
					.replace(/<meta[^>]+http-equiv[^>]*>/gi, '');
				var base = '<base href="' + url.replace(/"/g, '&quot;') + '">';
				html = /<head[^>]*>/i.test(html) ? html.replace(/<head[^>]*>/i, function (m) { return m + base; }) : base + html;
				document.body.appendChild(fr);
				fr.srcdoc = html;
			}, function (e) { finish(e); });
		});
	}
	function readFonts(doc, win) {
		if (!doc || !doc.body) { throw new Error('no document'); }
		var root = doc.querySelector('main, #main, .site-main, #content, .elementor, article') || doc.body;
		var probe = function (tag, parent) {
			var el = doc.createElement(tag);
			el.textContent = 'نمونه متن';
			parent.appendChild(el);
			var ff = win.getComputedStyle(el).fontFamily;
			parent.removeChild(el);
			return ff;
		};
		var body = probe('p', root) || win.getComputedStyle(doc.body).fontFamily;
		var heading = probe('h2', root);
		if (heading === body) {
			var real = Array.prototype.filter.call(doc.querySelectorAll('h1, h2, h3'), function (h) { return !h.closest('header, nav, footer, #wpadminbar') && h.textContent.trim(); })[0];
			if (real) { heading = win.getComputedStyle(real).fontFamily; }
		}
		var wanted = {};
		families(body).concat(families(heading)).forEach(function (f) { if (!GENERIC.test(f)) { wanted[f.toLowerCase()] = true; } });
		var faces = [], links = [], seen = {};
		var walk = function (rules, base) {
			Array.prototype.forEach.call(rules || [], function (r) {
				if (r.type === 5 && r.style) {
					var fam = r.style.getPropertyValue('font-family').trim().replace(/^["']|["']$/g, '');
					if (!wanted[fam.toLowerCase()]) { return; }
					var src = [], re = /url\(\s*(["']?)(.*?)\1\s*\)\s*(?:format\(\s*["']?([\w-]+)["']?\s*\))?/g, m;
					var raw = r.style.getPropertyValue('src');
					while ((m = re.exec(raw))) {
						if (/^data:/i.test(m[2])) { continue; }
						try { src.push([new URL(m[2], base).href, (m[3] || '').toLowerCase()]); } catch (e) {}
					}
					var key = fam + '|' + r.style.getPropertyValue('font-weight') + '|' + r.style.getPropertyValue('font-style') + '|' + r.style.getPropertyValue('unicode-range');
					if (src.length && !seen[key]) {
						seen[key] = true;
						faces.push({ family: fam, src: src, weight: r.style.getPropertyValue('font-weight') || '400', style: r.style.getPropertyValue('font-style') || 'normal', range: r.style.getPropertyValue('unicode-range') || '' });
					}
				} else if (r.type === 3 && r.styleSheet) {
					sheet(r.styleSheet);
				} else if (r.cssRules) {
					walk(r.cssRules, base);
				}
			});
		};
		var sheet = function (s) {
			var rules;
			try { rules = s.cssRules; } catch (e) { if (s.href) { links.push(s.href); } return; }
			walk(rules, s.href || doc.baseURI);
		};
		Array.prototype.forEach.call(doc.styleSheets, sheet);
		Array.prototype.forEach.call(doc.querySelectorAll('link[rel~="stylesheet"][href]'), function (l) {
			if (/fonts\.googleapis|fonts\.bunny|typekit|cdnfonts|fontcdn|fontapi|jsdelivr.*(font|vazir)/i.test(l.href) && links.indexOf(l.href) < 0) { links.push(l.href); }
		});
		return { body: body, heading: heading, faces: faces, links: links };
	}
	function detectFonts() {
		return probeFonts(cfg.fontProbe.url).then(function (data) {
			return post('save_theme_fonts', { data: JSON.stringify(data) });
		});
	}
	var fontBox = document.querySelector('[data-np-theme-fonts]');
	if (fontBox) {
		var fontBtn = fontBox.querySelector('[data-np-detect-fonts]'), fontOut = fontBox.querySelector('[data-np-detect-result]');
		var runDetect = function (auto) {
			fontBtn.disabled = true; fontBtn.classList.add('is-loading');
			fontOut.className = 'np-a-result'; fontOut.textContent = 'در حال بررسی صفحه اصلی سایت…';
			detectFonts().then(function (j) {
				fontBtn.disabled = false; fontBtn.classList.remove('is-loading');
				fontOut.className = 'np-a-result ' + (j.success ? 'is-ok' : 'is-err');
				fontOut.textContent = (j.data && j.data.message) || 'خطا';
				// Manual run: reload so previews use the new fonts. Automatic run: never reload under the user.
				if (j.success && !auto) { setTimeout(function () { location.reload(); }, 900); }
			}, function () {
				fontBtn.disabled = false; fontBtn.classList.remove('is-loading');
				fontOut.className = 'np-a-result is-err';
				fontOut.textContent = 'صفحه اصلی سایت قابل بررسی نبود (ممکن است نمایش در iframe مسدود باشد). می‌توانید فونت را دستی انتخاب یا بارگذاری کنید.';
			});
		};
		fontBtn.addEventListener('click', function () { runDetect(false); });
		if (cfg.fontProbe && cfg.fontProbe.stale) { setTimeout(function () { runDetect(true); }, 600); }
	} else if (cfg.fontProbe && cfg.fontProbe.stale) {
		// Silent background refresh; failures are ignored and retried on the next visit.
		setTimeout(function () { detectFonts().then(function () {}, function () {}); }, 1200);
	}

	/* ---------- media picker ---------- */
	document.querySelectorAll('[data-np-media]').forEach(function (box) {
		var input = box.querySelector('input'), img = box.querySelector('img'), clear = box.querySelector('[data-np-media-clear]');
		box.querySelector('[data-np-media-pick]').addEventListener('click', function () {
			if (!window.wp || !wp.media) { return; }
			var frame = wp.media({ title: box.getAttribute('data-title') || 'انتخاب لوگوی بانک', library: { type: 'image' }, multiple: false });
			frame.on('select', function () {
				var a = frame.state().get('selection').first().toJSON();
				input.value = a.id;
				img.src = (a.sizes && a.sizes.medium ? a.sizes.medium.url : (a.sizes && a.sizes.thumbnail ? a.sizes.thumbnail.url : a.url));
				img.hidden = false; clear.hidden = false;
			});
			frame.open();
		});
		clear.addEventListener('click', function () { input.value = '0'; img.hidden = true; clear.hidden = true; });
	});

	/* ---------- card theme live preview ---------- */
	var themeBox = document.querySelector('[data-np-card-themes]');
	if (themeBox) {
		var prevCard = themeBox.querySelector('.np-bankcard');
		themeBox.addEventListener('change', function (e) {
			if (e.target.name !== 'card_theme' || !prevCard) { return; }
			prevCard.className = prevCard.className.replace(/\bnp-bankcard--[a-z]+\b/g, '').trim() + ' np-bankcard--' + e.target.value;
			prevCard.setAttribute('data-theme', e.target.value);
			prevCard.classList.remove('is-switching'); void prevCard.offsetWidth; prevCard.classList.add('is-switching');
		});
	}

	/* ---------- inline email preview ---------- */
	var mailBox = document.querySelector('[data-np-mail-frame]');
	if (mailBox) {
		var mailFrame = mailBox.querySelector('iframe');
		var fit = function () {
			try { mailFrame.style.height = Math.max(400, mailFrame.contentDocument.documentElement.scrollHeight) + 'px'; } catch (e) {}
		};
		mailFrame.addEventListener('load', function () { fit(); mailBox.classList.add('is-ready'); });
		document.querySelectorAll('[data-np-mail-size]').forEach(function (b) {
			b.addEventListener('click', function () {
				document.querySelectorAll('[data-np-mail-size]').forEach(function (x) { x.classList.toggle('is-active', x === b); });
				mailBox.classList.toggle('is-mobile', b.getAttribute('data-np-mail-size') === 'mobile');
				setTimeout(fit, 320);
			});
		});
		window.addEventListener('resize', fit);
	}

	/* ---------- permanent deletion (transactions tab) ---------- */
	var delDlg = document.querySelector('[data-np-delete-dialog]');
	if (delDlg) {
		var delForm = delDlg.querySelector('form'), delInput = delDlg.querySelector('[data-np-del-input]'), delCheck = delDlg.querySelector('[data-np-del-check]'), delBtn = delDlg.querySelector('[data-np-del-submit]'), delUid = '';
		var delSync = function () { delBtn.disabled = !(delInput.value.trim().toUpperCase() === delUid && delCheck.checked); };
		delInput.addEventListener('input', delSync);
		delCheck.addEventListener('change', delSync);
		document.addEventListener('click', function (e) {
			var b = e.target.closest('[data-np-hard-delete]');
			if (!b) { return; }
			delUid = b.getAttribute('data-uid');
			delForm.receipt_id.value = b.getAttribute('data-np-hard-delete');
			delForm._wpnonce.value = b.getAttribute('data-nonce');
			delDlg.querySelector('[data-np-del-uid]').textContent = delUid;
			delDlg.querySelector('[data-np-del-order]').hidden = !b.getAttribute('data-order');
			delInput.value = ''; delCheck.checked = false; delSync();
			if (delDlg.showModal) { delDlg.showModal(); } else { delDlg.setAttribute('open', ''); }
			setTimeout(function () { delInput.focus(); }, 50);
		});
		delDlg.querySelector('[data-np-del-cancel]').addEventListener('click', function () { if (delDlg.close) { delDlg.close(); } else { delDlg.removeAttribute('open'); } });
		delForm.addEventListener('submit', function (e) { if (delBtn.disabled) { e.preventDefault(); } else { delBtn.disabled = true; delBtn.textContent = 'در حال حذف…'; } });
	}

	/* ---------- copy link ---------- */
	document.querySelectorAll('[data-np-copy-link]').forEach(function (b) {
		b.addEventListener('click', function () {
			var i = b.parentNode.querySelector('[data-np-copy-input]');
			i.select();
			var done = function () { b.textContent = 'کپی شد ✓'; setTimeout(function () { b.textContent = 'کپی لینک'; }, 1500); };
			if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(i.value).then(done); } else { try { document.execCommand('copy'); done(); } catch (e) {} }
		});
	});

	/* ---------- test buttons ---------- */
	document.querySelectorAll('[data-np-test]').forEach(function (b) {
		b.addEventListener('click', function () {
			var out = b.parentNode.querySelector('[data-np-test-result]');
			b.disabled = true; out.className = 'np-a-result'; out.textContent = 'در حال ارسال…';
			post(b.getAttribute('data-np-test'), { event: b.getAttribute('data-event') || '' }).then(function (j) {
				b.disabled = false;
				out.className = 'np-a-result ' + (j.success ? 'is-ok' : 'is-err');
				out.textContent = (j.data && j.data.message) || (j.success ? 'انجام شد' : 'خطا');
			});
		});
	});

	/* ---------- clear logs ---------- */
	var clearBtn = document.querySelector('[data-np-clear-logs]');
	if (clearBtn) {
		clearBtn.addEventListener('click', function () {
			if (!window.confirm('همه گزارش‌های اعلان برای همیشه حذف شوند؟ این کار قابل بازگشت نیست.')) { return; }
			clearBtn.disabled = true;
			post('clear_logs', {}).then(function (j) { alert(j.data.message); location.reload(); });
		});
	}

	/* ---------- selected products: order + display overrides ----------
	 * One save for the whole section. Earlier versions saved each row on its own and then
	 * re-rendered the list, which threw away unsaved edits in the other rows, and parallel
	 * requests overwrote each other's copy of the settings option. Now edits are tracked
	 * locally and sent together in a single request; re-renders keep unsaved values. */
	var selBox = document.querySelector('[data-np-selected]');
	var reloadSelected = function () {};
	if (selBox) {
		var list = selBox.querySelector('[data-np-sel-list]');
		var bar = selBox.querySelector('[data-np-courses-bar]');
		var saveBtn = selBox.querySelector('[data-np-courses-save]');
		var barMsg = selBox.querySelector('[data-np-courses-msg]');
		var hideAll = selBox.querySelector('[data-np-hide-prices]');
		var dirty = { rows: {}, order: false, global: false };
		var countDirty = function () { return Object.keys(dirty.rows).length + (dirty.order ? 1 : 0) + (dirty.global ? 1 : 0); };
		var syncBar = function () {
			var n = countDirty();
			bar.classList.toggle('is-dirty', n > 0);
			saveBtn.disabled = n === 0;
			barMsg.className = 'np-a-result';
			barMsg.textContent = n ? toFa(n) + ' تغییر ذخیره‌نشده' : 'همه تغییرات ذخیره شده است.';
		};
		var markRow = function (li) { if (li) { dirty.rows[li.getAttribute('data-sid')] = true; li.classList.add('is-dirty'); syncBar(); } };
		var rowValues = function (li) {
			return { name: li.querySelector('[data-f=name]').value, price: li.querySelector('[data-f=price]').value, image_id: li.querySelector('[data-f=image_id]').value, img: (li.querySelector('.np-a-sel__img img') || {}).src || '' };
		};
		var rowHtml = function (p, i) {
			var img = p.img || p.image || p.wc_image;
			return '<li class="np-a-sel' + (dirty.rows[p.id] ? ' is-dirty' : '') + '" draggable="true" data-sid="' + p.id + '">' +
				'<span class="np-a-sel__handle" aria-hidden="true">⋮⋮</span>' +
				'<span class="np-a-sel__num">' + toFa(i + 1) + '</span>' +
				'<button type="button" class="np-a-sel__img" data-pick="' + p.id + '" title="تغییر تصویر نمایشی" aria-label="تغییر تصویر نمایشی ' + esc(p.wc_name) + '">' + (img ? '<img src="' + esc(img) + '" alt="">' : '<span>تصویر</span>') + '</button>' +
				'<input type="hidden" data-f="image_id" value="' + esc(p.image_id || 0) + '">' +
				'<label class="np-a-sel__f"><span>نام نمایشی</span><input class="np-a-input" data-f="name" value="' + esc(p.name) + '" placeholder="' + esc(p.wc_name) + '"></label>' +
				'<label class="np-a-sel__f np-a-sel__f--price"><span>قیمت نمایشی (تومان)</span><input class="np-a-input" data-f="price" value="' + esc(p.price) + '" inputmode="numeric" dir="ltr" placeholder="' + esc(fmt(p.wc_price)) + '"></label>' +
				'<span class="np-a-sel__btns">' +
					'<button type="button" class="np-icon-btn" data-move="-1" aria-label="انتقال به بالا">▲</button>' +
					'<button type="button" class="np-icon-btn" data-move="1" aria-label="انتقال به پایین">▼</button>' +
					((+p.image_id) ? '<button type="button" class="np-btn np-btn--ghost np-btn--xs" data-clear-img="' + p.id + '">تصویر پیش‌فرض</button>' : '') +
				'</span>' +
				(p.eligible ? '' : '<small class="np-a-sel__warn">این محصول دیگر منتشرشده/ساده نیست و در فرم نمایش داده نمی‌شود.</small>') +
			'</li>';
		};
		reloadSelected = function () {
			// Keep unsaved edits of dirty rows across re-renders (e.g. after enabling a product below).
			var keep = {};
			list.querySelectorAll('[data-sid]').forEach(function (li) { if (dirty.rows[li.getAttribute('data-sid')]) { keep[li.getAttribute('data-sid')] = rowValues(li); } });
			var order = dirty.order ? Array.prototype.map.call(list.querySelectorAll('[data-sid]'), function (li) { return li.getAttribute('data-sid'); }) : null;
			return post('selected_products', {}).then(function (j) {
				if (!j.success) { return; }
				var rows = j.data.rows;
				if (order) { rows.sort(function (a, b) { var ia = order.indexOf(String(a.id)), ib = order.indexOf(String(b.id)); return (ia < 0 ? 1e6 : ia) - (ib < 0 ? 1e6 : ib); }); }
				rows.forEach(function (p) { if (keep[p.id]) { p.name = keep[p.id].name; p.price = keep[p.id].price; p.image_id = keep[p.id].image_id; p.img = keep[p.id].img; } });
				Object.keys(dirty.rows).forEach(function (id) { if (!rows.some(function (p) { return String(p.id) === id; })) { delete dirty.rows[id]; } });
				list.innerHTML = rows.length ? rows.map(rowHtml).join('') : '<li class="np-a-empty">هنوز دوره‌ای فعال نشده است؛ از جدول «همه محصولات» دوره‌ها را فعال کنید.</li>';
				syncBar();
			});
		};
		var renumber = function () { list.querySelectorAll('.np-a-sel__num').forEach(function (n, i) { n.textContent = toFa(i + 1); }); };
		var orderChanged = function () { dirty.order = true; renumber(); syncBar(); };
		var dragEl = null;
		list.addEventListener('dragstart', function (e) { dragEl = e.target.closest('[data-sid]'); if (dragEl) { dragEl.classList.add('is-drag'); e.dataTransfer.effectAllowed = 'move'; } });
		list.addEventListener('dragend', function () { if (dragEl) { dragEl.classList.remove('is-drag'); dragEl = null; orderChanged(); } });
		list.addEventListener('dragover', function (e) {
			e.preventDefault();
			var over = e.target.closest('[data-sid]');
			if (!dragEl || !over || over === dragEl) { return; }
			var r = over.getBoundingClientRect();
			list.insertBefore(dragEl, (e.clientY - r.top) > r.height / 2 ? over.nextSibling : over);
		});
		list.addEventListener('input', function (e) { markRow(e.target.closest('[data-sid]')); });
		hideAll.addEventListener('change', function () { dirty.global = true; syncBar(); });
		list.addEventListener('click', function (e) {
			var b = e.target.closest('button');
			if (!b) { return; }
			var li = b.closest('[data-sid]');
			if (b.hasAttribute('data-move')) {
				var dir = +b.getAttribute('data-move');
				var sib = dir < 0 ? li.previousElementSibling : li.nextElementSibling;
				if (sib) { list.insertBefore(li, dir < 0 ? sib : sib.nextSibling); orderChanged(); b.focus(); }
			} else if (b.hasAttribute('data-clear-img')) {
				li.querySelector('[data-f=image_id]').value = '0';
				li.querySelector('.np-a-sel__img').innerHTML = '<span>تصویر</span>';
				b.remove(); markRow(li);
			} else if (b.hasAttribute('data-pick')) {
				if (!window.wp || !wp.media) { return; }
				var frame = wp.media({ title: 'تصویر نمایشی دوره', library: { type: 'image' }, multiple: false });
				frame.on('select', function () {
					var a = frame.state().get('selection').first().toJSON();
					li.querySelector('[data-f=image_id]').value = a.id;
					b.innerHTML = '<img src="' + esc(a.sizes && a.sizes.thumbnail ? a.sizes.thumbnail.url : a.url) + '" alt="">';
					markRow(li);
				});
				frame.open();
			}
		});
		saveBtn.addEventListener('click', function () {
			var payload = { order: [], rows: {}, hide_prices: hideAll.checked ? 1 : 0 };
			list.querySelectorAll('[data-sid]').forEach(function (li) {
				var id = li.getAttribute('data-sid');
				payload.order.push(id);
				var v = rowValues(li);
				payload.rows[id] = { name: v.name, price: v.price, image_id: v.image_id };
			});
			saveBtn.disabled = true; saveBtn.classList.add('is-loading');
			barMsg.className = 'np-a-result'; barMsg.textContent = 'در حال ذخیره…';
			post('save_courses', { data: JSON.stringify(payload) }).then(function (j) {
				saveBtn.classList.remove('is-loading');
				if (!j.success) {
					saveBtn.disabled = false;
					barMsg.className = 'np-a-result is-err';
					barMsg.textContent = j.data.message;
					(j.data.rows || []).forEach(function (id) { var li = list.querySelector('[data-sid="' + id + '"]'); if (li) { li.classList.add('is-error'); li.querySelector('[data-f=price]').focus(); } });
					return;
				}
				dirty = { rows: {}, order: false, global: false };
				list.querySelectorAll('.is-error').forEach(function (li) { li.classList.remove('is-error'); });
				reloadSelected().then(function () { barMsg.className = 'np-a-result is-ok'; barMsg.textContent = j.data.message; });
			});
		});
		window.addEventListener('beforeunload', function (e) { if (countDirty()) { e.preventDefault(); e.returnValue = ''; } });
		reloadSelected();
	}

	/* ---------- products ---------- */
	var pbox = document.querySelector('[data-np-products]');
	if (pbox) {
		var st = { page: 1, search: '', filter: 'all' };
		var rows = pbox.querySelector('[data-np-p-rows]');
		var pager = pbox.querySelector('[data-np-p-pager]');
		var bulk = pbox.querySelectorAll('[data-np-bulk]');
		var all = pbox.querySelector('[data-np-p-all]');
		var load = function () {
			rows.innerHTML = '<tr><td colspan="4">در حال بارگذاری…</td></tr>';
			post('products', st).then(function (j) {
				if (!j.success) { rows.innerHTML = '<tr><td colspan="4">' + esc(j.data.message) + '</td></tr>'; return; }
				var d = j.data;
				if (!d.rows.length) { rows.innerHTML = '<tr><td colspan="4" class="np-a-empty">محصولی یافت نشد.</td></tr>'; pager.innerHTML = ''; return; }
				rows.innerHTML = d.rows.map(function (p) {
					return '<tr class="' + (p.eligible ? '' : 'np-row-disabled') + '"><td class="np-a-cb"><input type="checkbox" data-pid="' + p.id + '"' + (p.eligible ? '' : ' disabled') + ' aria-label="انتخاب ' + esc(p.name) + '"></td>' +
						'<td data-label="محصول"><a href="' + esc(p.edit) + '" target="_blank" rel="noopener">' + esc(p.name) + '</a>' + (p.eligible ? '' : '<br><small>غیرقابل انتخاب (منتشرنشده یا محصول متغیر)</small>') + '</td>' +
						'<td data-label="قیمت">' + esc(p.price) + '</td>' +
						'<td data-label="نمایش در فرم"><label class="np-switch np-switch--sm"><input type="checkbox" data-toggle="' + p.id + '"' + (p.visible ? ' checked' : '') + (p.eligible || p.visible ? '' : ' disabled') + '><span class="np-switch__track"></span><span>' + (p.visible ? 'فعال' : 'غیرفعال') + '</span></label></td></tr>';
				}).join('');
				pager.innerHTML = d.pages > 1 ? '<button type="button" class="np-btn np-btn--ghost np-btn--sm" data-pg="' + (st.page - 1) + '"' + (st.page <= 1 ? ' disabled' : '') + '>قبلی</button><span>صفحه ' + toFa(st.page) + ' از ' + toFa(d.pages) + '</span><button type="button" class="np-btn np-btn--ghost np-btn--sm" data-pg="' + (st.page + 1) + '"' + (st.page >= d.pages ? ' disabled' : '') + '>بعدی</button>' : '<span>' + toFa(d.total) + ' محصول</span>';
				all.checked = false; syncBulk();
			});
		};
		var syncBulk = function () {
			var any = rows.querySelectorAll('[data-pid]:checked').length > 0;
			bulk.forEach(function (b) { b.disabled = !any; });
		};
		var toggle = function (ids, enable) {
			return post('toggle_products', { ids: ids, enable: enable ? '1' : '' }).then(function () { load(); reloadSelected(); });
		};
		rows.addEventListener('change', function (e) {
			if (e.target.matches('[data-toggle]')) { toggle([e.target.getAttribute('data-toggle')], e.target.checked); }
			if (e.target.matches('[data-pid]')) { syncBulk(); }
		});
		all.addEventListener('change', function () { rows.querySelectorAll('[data-pid]:not(:disabled)').forEach(function (c) { c.checked = all.checked; }); syncBulk(); });
		bulk.forEach(function (b) {
			b.addEventListener('click', function () {
				var ids = Array.prototype.map.call(rows.querySelectorAll('[data-pid]:checked'), function (c) { return c.getAttribute('data-pid'); });
				toggle(ids, b.getAttribute('data-np-bulk') === '1');
			});
		});
		var t;
		pbox.querySelector('[data-np-p-search]').addEventListener('input', function (e) { clearTimeout(t); t = setTimeout(function () { st.search = e.target.value; st.page = 1; load(); }, 350); });
		pbox.querySelector('[data-np-p-filter]').addEventListener('change', function (e) { st.filter = e.target.value; st.page = 1; load(); });
		pager.addEventListener('click', function (e) { var b = e.target.closest('[data-pg]'); if (b && !b.disabled) { st.page = +b.getAttribute('data-pg'); load(); } });
		load();
	}

	/* ---------- analytics ---------- */
	var filters = document.querySelector('[data-np-analytics-filters]');
	if (filters) {
		var NS = 'http://www.w3.org/2000/svg';
		var el = function (tag, attrs, parent) {
			var n = document.createElementNS(NS, tag);
			Object.keys(attrs).forEach(function (k) { n.setAttribute(k, attrs[k]); });
			if (parent) { parent.appendChild(n); }
			return n;
		};
		var css = getComputedStyle(document.documentElement);
		var primary = css.getPropertyValue('--np-primary').trim() || '#630000';
		var soft = css.getPropertyValue('--np-primary-line').trim() || '#e8d4d4';

		var lastSeries = null;
		var seriesChart = function (box, data) {
			lastSeries = { box: box, data: data };
			box.innerHTML = '';
			if (!data.length) { box.innerHTML = '<div class="np-a-empty">داده‌ای برای این بازه وجود ندارد.</div>'; return; }
			// Draw at the box's real width so text stays readable on phones.
			var W = Math.max(300, Math.round(box.clientWidth) || 900), narrow = W < 560;
			var H = narrow ? 200 : 240, P = { t: 10, r: narrow ? 34 : 46, b: 28, l: 6 };
			var svg = el('svg', { viewBox: '0 0 ' + W + ' ' + H, role: 'img', 'aria-label': 'نمودار روند رسیدها' }, box);
			var max = Math.max.apply(null, data.map(function (d) { return d.submitted; })) || 1;
			var step = Math.ceil(max / 4) || 1; max = step * 4;
			for (var i = 0; i <= 4; i++) {
				var y = P.t + (H - P.t - P.b) * (1 - i / 4);
				el('line', { x1: P.l, x2: W - P.r, y1: y, y2: y, stroke: '#f0eaea' }, svg);
				var tx = el('text', { x: W - P.r + 8, y: y + 4, 'font-size': 11, fill: '#8a8a8a', 'text-anchor': 'start' }, svg); tx.textContent = toFa(step * i);
			}
			var cw = (W - P.l - P.r) / data.length, bw = Math.max(2, Math.min(28, cw * 0.62));
			var tip = document.createElement('div'); tip.className = 'np-tip'; tip.hidden = true; box.appendChild(tip);
			data.slice().reverse().forEach(function (d, idx) {
				// RTL: newest on the left, oldest on the right.
				var x = P.l + idx * cw + (cw - bw) / 2;
				var h1 = (H - P.t - P.b) * d.submitted / max, h2 = (H - P.t - P.b) * d.approved / max;
				var g = el('g', { tabindex: 0 }, svg);
				el('rect', { x: x, y: H - P.b - h1, width: bw, height: Math.max(0, h1), rx: 3, fill: soft }, g);
				el('rect', { x: x + bw * 0.2, y: H - P.b - h2, width: bw * 0.6, height: Math.max(0, h2), rx: 2, fill: primary }, g);
				el('rect', { x: P.l + idx * cw, y: P.t, width: cw, height: H - P.t - P.b, fill: 'transparent' }, g);
				if (idx % Math.max(1, Math.ceil(data.length / Math.max(1, Math.floor((W - P.l - P.r) / 44)))) === 0) {
					var t = el('text', { x: x + bw / 2, y: H - 8, 'font-size': 11, fill: '#8a8a8a', 'text-anchor': 'middle' }, svg); t.textContent = d.label;
				}
				var show = function () {
					tip.innerHTML = esc(d.label) + '<br>ثبت: ' + toFa(d.submitted) + ' | تأیید: ' + toFa(d.approved) + '<br>' + fmt(d.amount) + ' تومان';
					var r = box.getBoundingClientRect(), s = svg.getBoundingClientRect();
					tip.style.left = ((x + bw / 2) / W * s.width + (s.left - r.left)) + 'px';
					tip.style.top = ((H - P.b - h1) / H * s.height) + 'px';
					tip.style.transform = 'translate(-50%, -110%)';
					tip.hidden = false;
				};
				g.addEventListener('mouseenter', show); g.addEventListener('focus', show);
				g.addEventListener('mouseleave', function () { tip.hidden = true; }); g.addEventListener('blur', function () { tip.hidden = true; });
			});
		};

		var resizeT;
		window.addEventListener('resize', function () { clearTimeout(resizeT); resizeT = setTimeout(function () { if (lastSeries) { seriesChart(lastSeries.box, lastSeries.data); } }, 200); });

		var donut = function (box, items) {
			box.innerHTML = '';
			var total = items.reduce(function (a, b) { return a + b.value; }, 0);
			if (!total) { box.innerHTML = '<div class="np-a-empty">داده‌ای وجود ندارد.</div>'; return; }
			var colors = { approved: '#1f7a4d', pending: '#d98a00', needs_review: '#b5651d', rejected: '#b3261e' };
			var svg = el('svg', { viewBox: '0 0 150 150', role: 'img', 'aria-label': 'نمودار وضعیت رسیدها', 'class': 'np-a-donut' }, box);
			var cx = 75, cy = 75, R = 70, r = 46, a0 = -Math.PI / 2;
			items.forEach(function (it) {
				if (!it.value) { return; }
				var a1 = a0 + (it.value / total) * Math.PI * 2 - (it.value === total ? 0.0001 : 0);
				var large = a1 - a0 > Math.PI ? 1 : 0;
				var p = function (rad, ang) { return (cx + rad * Math.cos(ang)) + ' ' + (cy + rad * Math.sin(ang)); };
				el('path', { d: 'M ' + p(R, a0) + ' A ' + R + ' ' + R + ' 0 ' + large + ' 1 ' + p(R, a1) + ' L ' + p(r, a1) + ' A ' + r + ' ' + r + ' 0 ' + large + ' 0 ' + p(r, a0) + ' Z', fill: colors[it.key] || primary }, svg)
					.appendChild(document.createElementNS(NS, 'title')).textContent = it.label + ': ' + toFa(it.value);
				a0 = a1;
			});
			var c = el('text', { x: cx, y: cy + 7, 'text-anchor': 'middle', 'font-size': 20, 'font-weight': 700, fill: '#121212' }, svg); c.textContent = toFa(total);
			var legend = document.createElement('ul');
			legend.className = 'np-a-donut-legend';
			legend.innerHTML = items.map(function (it) {
				return '<li><i style="background:' + (colors[it.key] || primary) + '"></i>' + esc(it.label) + '<strong>' + toFa(it.value) + '</strong></li>';
			}).join('');
			box.appendChild(legend);
		};

		var bars = function (box, list, label, value, sub) {
			if (!list.length) { box.innerHTML = '<div class="np-a-empty">داده‌ای وجود ندارد.</div>'; return; }
			var max = Math.max.apply(null, list.map(value)) || 1;
			box.innerHTML = list.map(function (x) {
				return '<div class="np-a-bar-row"><span>' + esc(label(x)) + '</span><strong>' + toFa(value(x)) + '</strong><span class="np-a-bar"><i style="width:' + (value(x) / max * 100).toFixed(1) + '%"></i></span>' + (sub ? '<small>' + esc(sub(x)) + '</small>' : '') + '</div>';
			}).join('');
		};

		var loadReport = function () {
			var data = {};
			new FormData(filters).forEach(function (v, k) { data[k] = v; });
			var cards = document.querySelector('[data-np-cards]');
			cards.style.opacity = '.5';
			post('analytics', data).then(function (j) {
				cards.style.opacity = '';
				if (!j.success) { cards.innerHTML = '<div class="np-alert np-alert--error">' + esc(j.data.message) + '</div>'; return; }
				var d = j.data;
				cards.innerHTML = d.cards.map(function (c, i) {
					return '<div class="np-a-card np-a-card--' + esc(c.key) + '" style="animation-delay:' + (i * 40) + 'ms"><div class="np-a-card__label">' + esc(c.label) + '</div><div class="np-a-card__value">' + esc(c.value) + '</div>' + (c.sub ? '<div class="np-a-card__sub">' + esc(c.sub) + '</div>' : '') + '</div>';
				}).join('');
				seriesChart(document.querySelector('[data-np-chart-series]'), d.series);
				donut(document.querySelector('[data-np-chart-status]'), d.status);
				bars(document.querySelector('[data-np-top]'), d.top, function (x) { return x.name; }, function (x) { return x.cnt; }, function (x) { return 'درآمد تأییدشده: ' + x.revenue_fmt; });
				bars(document.querySelector('[data-np-reviewers]'), d.reviewers, function (x) { return x.name; }, function (x) { return +x.cnt; }, function (x) { return 'تأیید: ' + toFa(x.approved) + ' | رد: ' + toFa(x.rejected); });
			});
		};
		filters.addEventListener('submit', function (e) { e.preventDefault(); loadReport(); });
		loadReport();
	}
})();
