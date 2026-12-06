(function () {
  'use strict';

  var KEY = 'sg_consent_v2';
  var banner = document.getElementById('sg-consent-banner');
  var revisit = document.getElementById('sg-floating-revisit');
  var prefPanel = document.getElementById('sg-pref-panel');
  var saveBtn = document.getElementById('sg-btn-save');
  var chkAn = document.getElementById('sg-chk-analytics');
  var chkMk = document.getElementById('sg-chk-marketing');

  function activateGated(state) {
    if (typeof window.gtag === 'function') {
      window.gtag('consent', 'update', {
        ad_storage: state.marketing ? 'granted' : 'denied',
        ad_user_data: state.marketing ? 'granted' : 'denied',
        ad_personalization: state.marketing ? 'granted' : 'denied',
        analytics_storage: state.analytics ? 'granted' : 'denied'
      });
    }
    document.querySelectorAll('script[type="text/plain"][data-sg-cat]').forEach(function (node) {
      var cat = node.getAttribute('data-sg-cat');
      if ((cat === 'analytics' && state.analytics) || (cat === 'marketing' && state.marketing)) {
        var live = document.createElement('script');
        live.text = node.textContent || '';
        live.setAttribute('data-sg-activated', cat);
        node.parentNode.replaceChild(live, node);
      }
    });
  }

  function saveState(state) {
    try { localStorage.setItem(KEY, JSON.stringify(state)); } catch (e) {}
    if (banner) banner.hidden = true;
    if (revisit) revisit.hidden = false;
    activateGated(state);
  }

  var existing = null;
  try {
    var raw = localStorage.getItem(KEY);
    if (raw) existing = JSON.parse(raw);
  } catch (e) {}

  if (existing) {
    if (revisit) revisit.hidden = false;
    activateGated(existing);
  } else if (banner) {
    banner.hidden = false;
  }

  var custToggle = document.getElementById('sg-customize-toggle');
  if (custToggle && prefPanel) {
    custToggle.addEventListener('click', function () {
      var open = prefPanel.hidden;
      prefPanel.hidden = !open;
      if (saveBtn) saveBtn.hidden = !open;
    });
  }

  var btnAcc = document.getElementById('sg-btn-accept');
  if (btnAcc) {
    btnAcc.addEventListener('click', function () {
      saveState({ essential: true, analytics: true, marketing: true });
    });
  }

  var btnEss = document.getElementById('sg-btn-essential');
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

  document.querySelectorAll('[data-sg-open-prefs="1"]').forEach(function (el) {
    el.addEventListener('click', function () {
      if (banner) banner.hidden = false;
      if (revisit) revisit.hidden = true;
    });
  });
})();
