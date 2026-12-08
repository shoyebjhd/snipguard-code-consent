(function () {
	'use strict';

	var KEY = 'eosite_svault_consent_v2';
	var banner = document.getElementById('eosite-svault-banner');
	var revisit = document.getElementById('eosite-svault-revisit');
	var prefPanel = document.getElementById('eosite-svault-pref-panel');
	var saveBtn = document.getElementById('eosite-svault-btn-save');
	var chkAn = document.getElementById('eosite-svault-chk-analytics');
	var chkMk = document.getElementById('eosite-svault-chk-marketing');

	function activateGated(state) {
		if (typeof window.gtag === 'function') {
			window.gtag('consent', 'update', {
				ad_storage: state.marketing ? 'granted' : 'denied',
				ad_user_data: state.marketing ? 'granted' : 'denied',
				ad_personalization: state.marketing ? 'granted' : 'denied',
				analytics_storage: state.analytics ? 'granted' : 'denied'
			});
		}

		document.querySelectorAll('script[type="text/plain"][data-eosite-svault-cat]').forEach(function (node) {
			var cat = node.getAttribute('data-eosite-svault-cat');
			if ((cat === 'analytics' && state.analytics) || (cat === 'marketing' && state.marketing)) {
				var live = document.createElement('script');
				var extSrc = node.getAttribute('data-eosite-svault-src');
				var loadMode = node.getAttribute('data-eosite-svault-load') || 'defer';
				var sid = node.getAttribute('data-eosite-svault-id');

				if (sid) {
					live.setAttribute('data-eosite-svault-id', sid);
				}
				live.setAttribute('data-eosite-svault-activated', cat);

				if (extSrc) {
					live.src = extSrc;
					if (loadMode === 'async') {
						live.async = true;
					} else if (loadMode === 'defer') {
						live.defer = true;
					}
				} else {
					live.text = node.textContent || '';
				}

				if (node.parentNode) {
					node.parentNode.replaceChild(live, node);
				}
			}
		});
	}

	function saveState(state) {
		try {
			localStorage.setItem(KEY, JSON.stringify(state));
		} catch (e) {}
		if (banner) {
			banner.hidden = true;
		}
		if (revisit) {
			revisit.hidden = false;
		}
		activateGated(state);
	}

	var existing = null;
	try {
		var raw = localStorage.getItem(KEY);
		if (raw) {
			existing = JSON.parse(raw);
		}
	} catch (e) {}

	if (existing) {
		if (revisit) {
			revisit.hidden = false;
		}
		activateGated(existing);
	} else if (banner) {
		banner.hidden = false;
	}

	var custToggle = document.getElementById('eosite-svault-customize-toggle');
	if (custToggle && prefPanel) {
		custToggle.addEventListener('click', function () {
			var open = prefPanel.hidden;
			prefPanel.hidden = !open;
			if (saveBtn) {
				saveBtn.hidden = !open;
			}
		});
	}

	var btnAcc = document.getElementById('eosite-svault-btn-accept');
	if (btnAcc) {
		btnAcc.addEventListener('click', function () {
			saveState({ essential: true, analytics: true, marketing: true });
		});
	}

	var btnEss = document.getElementById('eosite-svault-btn-essential');
	if (btnEss) {
		btnEss.addEventListener('click', function () {
			saveState({ essential: true, analytics: false, marketing: false });
		});
	}

	if (saveBtn) {
		saveBtn.addEventListener('click', function () {
			saveState({
				essential: true,
				analytics: Boolean(chkAn && chkAn.checked),
				marketing: Boolean(chkMk && chkMk.checked)
			});
		});
	}

	document.querySelectorAll('[data-eosite-svault-open="1"]').forEach(function (el) {
		el.addEventListener('click', function () {
			if (banner) {
				banner.hidden = false;
			}
			if (revisit) {
				revisit.hidden = true;
			}
		});
	});
})();
