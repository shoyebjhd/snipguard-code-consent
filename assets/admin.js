(function () {
	'use strict';

	var root = document.querySelector('.eosite-svault-studio');
	if (!root) {
		return;
	}

	var cfg = typeof EOSITE_SVAULT_ADMIN !== 'undefined' ? EOSITE_SVAULT_ADMIN : null;
	var toast = document.getElementById('eosite-svault-toast');

	function showToast(msg) {
		if (!toast || !msg) {
			return;
		}
		toast.textContent = msg;
		toast.classList.add('is-visible');
		setTimeout(function () {
			toast.classList.remove('is-visible');
		}, 2800);
	}

	async function postRest(route, payload) {
		if (!cfg) {
			return {};
		}
		var res = await fetch(cfg.restRoot + route, {
			method: 'POST',
			headers: {
				'Content-Type': 'application/json',
				'X-WP-Nonce': cfg.nonce
			},
			body: JSON.stringify(payload || {})
		});
		return res.json();
	}

	function formToObj(form) {
		var obj = {};
		form.querySelectorAll('input, select, textarea').forEach(function (el) {
			if (!el.name) {
				return;
			}
			if (el.type === 'checkbox') {
				obj[el.name] = el.checked ? 1 : 0;
			} else {
				obj[el.name] = el.value;
			}
		});
		return obj;
	}

	var tabs = Array.prototype.slice.call(root.querySelectorAll('.eosite-svault-tab'));
	var panes = Array.prototype.slice.call(root.querySelectorAll('.eosite-svault-tab-pane'));

	function activateTab(btn) {
		var target = btn.getAttribute('data-tab');
		tabs.forEach(function (t) {
			var active = t === btn;
			t.classList.toggle('is-active', active);
			t.setAttribute('aria-selected', active ? 'true' : 'false');
		});
		panes.forEach(function (p) {
			p.classList.toggle('is-active', p.getAttribute('data-pane') === target);
		});
	}

	tabs.forEach(function (btn, idx) {
		btn.addEventListener('click', function () {
			activateTab(btn);
		});
		btn.addEventListener('keydown', function (ev) {
			if (ev.key === 'ArrowRight') {
				var next = tabs[(idx + 1) % tabs.length];
				next.focus();
				activateTab(next);
			} else if (ev.key === 'ArrowLeft') {
				var prev = tabs[(idx - 1 + tabs.length) % tabs.length];
				prev.focus();
				activateTab(prev);
			}
		});
	});

	var searchInput = document.getElementById('eosite-svault-search');
	if (searchInput) {
		searchInput.addEventListener('input', function () {
			var q = searchInput.value.trim().toLowerCase();
			root.querySelectorAll('#eosite-svault-table tbody tr').forEach(function (tr) {
				var hay = tr.getAttribute('data-search') || '';
				if (hay) {
					tr.style.display = (!q || hay.indexOf(q) !== -1) ? '' : 'none';
				}
			});
		});
	}

	root.querySelectorAll('.eosite-svault-copy-btn').forEach(function (btn) {
		btn.addEventListener('click', function () {
			if (!navigator.clipboard) {
				return;
			}
			var targetId = btn.getAttribute('data-copy-target');
			var el = targetId ? document.getElementById(targetId) : null;
			if (!el) {
				return;
			}
			navigator.clipboard.writeText(el.textContent || '').then(function () {
				showToast(cfg ? cfg.i18n.copied : 'Copied.');
			});
		});
	});

	var lintBox = document.getElementById('eosite-svault-code-lint');
	var fType = document.getElementById('eosite-svault-f-type');
	var fCode = document.getElementById('eosite-svault-f-code');

	function validateClientCode(type, code) {
		var errors = [];
		var warnings = [];
		var trimmed = (code || '').trim();
		if (!trimmed) {
			return { ok: false, errors: ['Line 1: Code or URL cannot be empty.'], warnings: [] };
		}
		if (type === 'external_js') {
			if (!/^https?:\/\/\S+$/i.test(trimmed)) {
				errors.push('Line 1: External script must be an HTTP/HTTPS URL.');
			}
			return { ok: errors.length === 0, errors: errors, warnings: warnings };
		}
		if (type === 'jsonld') {
			try {
				JSON.parse(trimmed);
			} catch (e) {
				errors.push('JSON-LD syntax error: ' + (e && e.message ? e.message : 'Invalid JSON'));
			}
		}
		['script', 'style'].forEach(function (tag) {
			var re = new RegExp('<(\/?)' + tag + '\\b[^>]*>', 'gi');
			var stack = [];
			var m;
			while ((m = re.exec(code)) !== null) {
				var line = code.slice(0, m.index).split('\n').length;
				if (!m[1]) {
					stack.push(line);
				} else if (stack.length === 0) {
					errors.push('Line ' + line + ': Unexpected closing </' + tag + '> tag.');
				} else {
					stack.pop();
				}
			}
			stack.forEach(function (ln) {
				errors.push('Line ' + ln + ': Unclosed <' + tag + '> tag detected.');
			});
		});
		if (type === 'js' || type === 'css' || type === 'jsonld') {
			var pairs = { '(': ')', '{': '}', '[': ']' };
			var closers = { ')': '(', '}': '{', ']': '[' };
			var bStack = [];
			var lineNo = 1;
			var inStr = '';
			var inLc = false;
			var inBc = false;
			for (var i = 0; i < code.length; i++) {
				var ch = code[i];
				var nx = i + 1 < code.length ? code[i + 1] : '';
				if (ch === '\n') { lineNo++; inLc = false; continue; }
				if (inLc) { continue; }
				if (inBc) { if (ch === '*' && nx === '/') { inBc = false; i++; } continue; }
				if (inStr) { if (ch === '\\') { i++; continue; } if (ch === inStr) { inStr = ''; } continue; }
				if (ch === '/' && nx === '/') { inLc = true; i++; continue; }
				if (ch === '/' && nx === '*') { inBc = true; i++; continue; }
				if (ch === '"' || ch === "'" || ch === '`') { inStr = ch; continue; }
				if (pairs[ch]) {
					bStack.push({ ch: ch, line: lineNo });
				} else if (closers[ch]) {
					if (bStack.length === 0) {
						warnings.push('Line ' + lineNo + ': Unmatched "' + ch + '".');
					} else {
						var top = bStack.pop();
						if (pairs[top.ch] !== ch) {
							warnings.push('Line ' + lineNo + ': Expected "' + pairs[top.ch] + '" before "' + ch + '".');
						}
					}
				}
			}
			bStack.slice(0, 3).forEach(function (u) {
				warnings.push('Line ' + u.line + ': Potentially unclosed "' + u.ch + '".');
			});
		}
		return { ok: errors.length === 0, errors: errors, warnings: warnings.slice(0, 3) };
	}

	function renderLintStatus() {
		if (!lintBox || !fType || !fCode) {
			return { ok: true, errors: [], warnings: [] };
		}
		var val = validateClientCode(fType.value, fCode.value);
		lintBox.className = 'eosite-svault-lint-box';
		if (!fCode.value.trim()) {
			lintBox.textContent = '';
			return val;
		}
		if (!val.ok) {
			lintBox.classList.add('is-err');
			lintBox.textContent = val.errors.join(' ');
		} else if (val.warnings.length > 0) {
			lintBox.classList.add('is-warn');
			lintBox.textContent = 'Warning: ' + val.warnings.join(' ');
		} else {
			lintBox.classList.add('is-ok');
			lintBox.textContent = 'Syntax & tag balance check passed.';
		}
		return val;
	}

	if (fType && fCode) {
		fType.addEventListener('change', renderLintStatus);
		fCode.addEventListener('input', renderLintStatus);
	}

	var form = document.getElementById('eosite-svault-form');
	if (form) {
		form.addEventListener('submit', async function (ev) {
			ev.preventDefault();
			var precheck = renderLintStatus();
			if (!precheck.ok) {
				showToast(precheck.errors[0] || 'Fix syntax errors before saving.');
				return;
			}
			var res = await postRest('save-snippet', formToObj(form));
			showToast(res.message || 'Saved');
			if (res.snippet) {
				setTimeout(function () { window.location.reload(); }, 600);
			} else if (lintBox && Array.isArray(res.errors) && res.errors.length > 0) {
				lintBox.className = 'eosite-svault-lint-box is-err';
				lintBox.textContent = res.errors.join(' ');
			}
		});
	}

	root.querySelectorAll('.eosite-svault-preset-btn').forEach(function (btn) {
		btn.addEventListener('click', function () {
			var data = JSON.parse(btn.getAttribute('data-preset') || '{}');
			document.getElementById('eosite-svault-f-id').value = '';
			document.getElementById('eosite-svault-f-name').value = data.name || '';
			document.getElementById('eosite-svault-f-type').value = data.type || 'html';
			document.getElementById('eosite-svault-f-location').value = data.location || 'wp_head';
			document.getElementById('eosite-svault-f-category').value = data.category || 'essential';
			document.getElementById('eosite-svault-f-load').value = data.load_mode || 'defer';
			document.getElementById('eosite-svault-f-code').value = data.code || '';
			showToast('Preset loaded into editor.');
		});
	});

	root.querySelectorAll('.eosite-svault-edit-btn').forEach(function (btn) {
		btn.addEventListener('click', function () {
			if (!cfg || !Array.isArray(cfg.snippets)) {
				return;
			}
			var sid = btn.getAttribute('data-id');
			var snip = cfg.snippets.find(function (s) { return s.id === sid; });
			if (!snip) {
				return;
			}
			document.getElementById('eosite-svault-f-id').value = snip.id || '';
			document.getElementById('eosite-svault-f-name').value = snip.name || '';
			document.getElementById('eosite-svault-f-type').value = snip.type || 'html';
			document.getElementById('eosite-svault-f-location').value = snip.location || 'wp_head';
			document.getElementById('eosite-svault-f-category').value = snip.category || 'essential';
			document.getElementById('eosite-svault-f-scope').value = snip.scope || 'sitewide';
			document.getElementById('eosite-svault-f-load').value = snip.load_mode || 'defer';
			document.getElementById('eosite-svault-f-pt').value = snip.post_types || 'post,page';
			document.getElementById('eosite-svault-f-urls').value = snip.url_slugs || '';
			document.getElementById('eosite-svault-f-auth').value = snip.auth || 'all';
			document.getElementById('eosite-svault-f-device').value = snip.device || 'all';
			document.getElementById('eosite-svault-f-active').checked = Boolean(snip.active);
			document.getElementById('eosite-svault-f-code').value = snip.code || '';
			if (tabs[1]) {
				activateTab(tabs[1]);
			}
		});
	});

	root.querySelectorAll('.eosite-svault-toggle-btn').forEach(function (btn) {
		btn.addEventListener('click', async function () {
			var res = await postRest('toggle-snippet', { id: btn.getAttribute('data-id') });
			showToast(res.message || 'Updated');
			setTimeout(function () { window.location.reload(); }, 400);
		});
	});

	root.querySelectorAll('.eosite-svault-del-btn').forEach(function (btn) {
		btn.addEventListener('click', async function () {
			var res = await postRest('delete-snippet', { id: btn.getAttribute('data-id') });
			showToast(res.message || 'Deleted');
			setTimeout(function () { window.location.reload(); }, 400);
		});
	});

	root.querySelectorAll('.eosite-svault-restore-rev-btn').forEach(function (btn) {
		btn.addEventListener('click', async function () {
			btn.disabled = true;
			var res = await postRest('restore-revision', { rev_id: btn.getAttribute('data-rev') });
			showToast(res.message || 'Restored');
			if (res && res.restored) {
				setTimeout(function () { window.location.reload(); }, 450);
			} else {
				btn.disabled = false;
			}
		});
	});

	var pauseBtn = document.getElementById('eosite-svault-pause-btn');
	if (pauseBtn) {
		pauseBtn.addEventListener('click', async function () {
			var nextPaused = pauseBtn.getAttribute('data-paused') !== '1';
			var res = await postRest('toggle-pause', { paused: nextPaused ? 1 : 0 });
			showToast(res.message || 'Updated');
			setTimeout(function () { window.location.reload(); }, 450);
		});
	}

	var consentForm = document.getElementById('eosite-svault-consent-form');
	if (consentForm) {
		consentForm.addEventListener('submit', async function (ev) {
			ev.preventDefault();
			var res = await postRest('save-consent', formToObj(consentForm));
			showToast(res.message || 'Saved');
		});
	}

	var dlBundleBtn = document.getElementById('eosite-svault-download-bundle-btn');
	if (dlBundleBtn && cfg) {
		dlBundleBtn.addEventListener('click', async function () {
			dlBundleBtn.disabled = true;
			try {
				var res = await fetch(cfg.restRoot + 'bundle', {
					method: 'GET',
					headers: { 'X-WP-Nonce': cfg.nonce }
				});
				var data = await res.json();
				var blob = new Blob([JSON.stringify(data, null, 2)], { type: 'application/json' });
				var url = URL.createObjectURL(blob);
				var a = document.createElement('a');
				a.href = url;
				a.download = 'eosite-snipvault-bundle.json';
				document.body.appendChild(a);
				a.click();
				document.body.removeChild(a);
				URL.revokeObjectURL(url);
				showToast('Bundle exported.');
			} finally {
				dlBundleBtn.disabled = false;
			}
		});
	}

	var bundleFile = document.getElementById('eosite-svault-bundle-file');
	var bundlePayload = document.getElementById('eosite-svault-bundle-payload');
	if (bundleFile && bundlePayload) {
		bundleFile.addEventListener('change', function () {
			var file = bundleFile.files && bundleFile.files[0];
			if (!file) {
				return;
			}
			var reader = new FileReader();
			reader.onload = function (ev) {
				bundlePayload.value = String((ev && ev.target && ev.target.result) || '');
			};
			reader.readAsText(file);
		});
	}

	var importForm = document.getElementById('eosite-svault-import-form');
	if (importForm) {
		importForm.addEventListener('submit', async function (ev) {
			ev.preventDefault();
			var res = await postRest('bundle', formToObj(importForm));
			showToast(res.message || 'Imported');
			if (res.imported > 0 || res.consent_updated) {
				setTimeout(function () { window.location.reload(); }, 550);
			}
		});
	}

	// Live Consent Banner Preview Sync
	var cTheme = document.getElementById('eosite-svault-c-theme');
	var cHead = document.getElementById('eosite-svault-c-head');
	var cMsg = document.getElementById('eosite-svault-c-msg');
	var cAcc = document.getElementById('eosite-svault-c-acc');
	var cEss = document.getElementById('eosite-svault-c-ess');
	var pBox = document.getElementById('eosite-svault-preview-box');

	function syncBannerPreview() {
		if (!pBox) {
			return;
		}
		if (cTheme) {
			pBox.className = 'eosite-svault-preview-box is-' + cTheme.value;
		}
		var pH = document.getElementById('eosite-svault-prev-h');
		var pM = document.getElementById('eosite-svault-prev-m');
		var pA = document.getElementById('eosite-svault-prev-acc');
		var pE = document.getElementById('eosite-svault-prev-ess');
		if (pH && cHead) {
			pH.textContent = cHead.value;
		}
		if (pM && cMsg) {
			pM.textContent = cMsg.value;
		}
		if (pA && cAcc) {
			pA.textContent = cAcc.value;
		}
		if (pE && cEss) {
			pE.textContent = cEss.value;
		}
	}

	[cTheme, cHead, cMsg, cAcc, cEss].forEach(function (el) {
		if (el) {
			el.addEventListener('input', syncBannerPreview);
			el.addEventListener('change', syncBannerPreview);
		}
	});
})();
