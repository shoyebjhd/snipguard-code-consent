(function () {
  'use strict';

  var cfg = window.SnipGuardAdmin || {};
  var toast = document.getElementById('sg-toast');

  function showToast(msg) {
    if (!toast) return;
    toast.textContent = msg;
    toast.classList.add('is-visible');
    setTimeout(function () { toast.classList.remove('is-visible'); }, 2500);
  }

  function postAjax(action, params, cb) {
    var body = new URLSearchParams(Object.assign({ action: action, nonce: cfg.nonce || '' }, params || {}));
    fetch(cfg.ajaxUrl || window.ajaxurl, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
      body: body.toString()
    }).then(function (r) { return r.json(); }).then(cb).catch(function () {
      showToast('Network error.');
    });
  }

  document.querySelectorAll('.sg-tab').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var target = btn.getAttribute('data-tab');
      document.querySelectorAll('.sg-tab').forEach(function (t) { t.classList.toggle('is-active', t === btn); });
      document.querySelectorAll('.sg-pane').forEach(function (p) { p.classList.toggle('is-active', p.getAttribute('data-pane') === target); });
    });
  });

  var presets = {
    ga4: {
      name: 'Google Analytics 4 (Consent Gated)',
      type: 'js',
      location: 'wp_head',
      category: 'analytics',
      scope: 'sitewide',
      code: "window.dataLayer = window.dataLayer || [];\nfunction gtag(){dataLayer.push(arguments);}\ngtag('js', new Date());\ngtag('config', 'G-XXXXXXXXXX');"
    },
    gsc: {
      name: 'Google Search Console Verification',
      type: 'html',
      location: 'wp_head',
      category: 'essential',
      scope: 'front_page',
      code: '<meta name="google-site-verification" content="REPLACE_WITH_TOKEN" />'
    },
    org: {
      name: 'Organization JSON-LD Schema',
      type: 'jsonld',
      location: 'wp_head',
      category: 'essential',
      scope: 'front_page',
      code: JSON.stringify({
        '@context': 'https://schema.org',
        '@type': 'Organization',
        name: document.title || 'My Brand',
        url: window.location.origin
      }, null, 2)
    },
    smooth: {
      name: 'Accessible Smooth Scroll Behavior',
      type: 'css',
      location: 'wp_head',
      category: 'essential',
      scope: 'sitewide',
      code: '@media (prefers-reduced-motion: no-preference) {\n  html { scroll-behavior: smooth; }\n}'
    }
  };

  var form = document.getElementById('sg-snippet-form');
  document.querySelectorAll('.sg-preset-btn').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var p = presets[btn.getAttribute('data-preset')];
      if (!p || !form) return;
      form.querySelector('[name="id"]').value = '';
      form.querySelector('[name="name"]').value = p.name;
      form.querySelector('[name="type"]').value = p.type;
      form.querySelector('[name="location"]').value = p.location;
      form.querySelector('[name="category"]').value = p.category;
      form.querySelector('[name="scope"]').value = p.scope;
      form.querySelector('[name="code"]').value = p.code;
      showToast('Preset loaded. Update IDs and click Save Snippet.');
    });
  });

  if (form) {
    form.addEventListener('submit', function (e) {
      e.preventDefault();
      var fd = new FormData(form);
      var obj = {};
      fd.forEach(function (v, k) { obj[k] = v; });
      if (!form.querySelector('[name="active"]').checked) obj.active = '0';
      postAjax('snipguard_save_snippet', obj, function (res) {
        showToast((res && res.data && res.data.message) || 'Saved');
        if (res && res.success) setTimeout(function () { window.location.reload(); }, 450);
      });
    });
  }

  var resetBtn = document.getElementById('sg-reset-btn');
  if (resetBtn && form) {
    resetBtn.addEventListener('click', function () {
      form.reset();
      form.querySelector('[name="id"]').value = '';
    });
  }

  document.querySelectorAll('.sg-edit-btn').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var sid = btn.getAttribute('data-id');
      var item = (cfg.snippets || []).find(function (s) { return s.id === sid; });
      if (!item || !form) return;
      Object.keys(item).forEach(function (k) {
        var el = form.querySelector('[name="' + k + '"]');
        if (!el) return;
        if (el.type === 'checkbox') el.checked = Boolean(item[k]);
        else el.value = item[k] || '';
      });
      form.scrollIntoView({ behavior: 'smooth', block: 'start' });
    });
  });

  document.querySelectorAll('.sg-toggle-btn').forEach(function (btn) {
    btn.addEventListener('click', function () {
      postAjax('snipguard_toggle_snippet', { id: btn.getAttribute('data-id') }, function (res) {
        showToast((res && res.data && res.data.message) || 'Updated');
        if (res && res.success) setTimeout(function () { window.location.reload(); }, 400);
      });
    });
  });

  document.querySelectorAll('.sg-del-btn').forEach(function (btn) {
    btn.addEventListener('click', function () {
      postAjax('snipguard_delete_snippet', { id: btn.getAttribute('data-id') }, function (res) {
        showToast((res && res.data && res.data.message) || 'Deleted');
        if (res && res.success) setTimeout(function () { window.location.reload(); }, 400);
      });
    });
  });

  var consentForm = document.getElementById('sg-consent-form');
  if (consentForm) {
    consentForm.addEventListener('submit', function (e) {
      e.preventDefault();
      var fd = new FormData(consentForm);
      var obj = {};
      fd.forEach(function (v, k) { obj[k] = v; });
      postAjax('snipguard_save_consent', obj, function (res) {
        showToast((res && res.data && res.data.message) || 'Saved');
      });
    });
  }

  var expBtn = document.getElementById('sg-export-btn');
  if (expBtn) {
    expBtn.addEventListener('click', function () {
      var blob = new Blob([JSON.stringify(cfg.snippets || [], null, 2)], { type: 'application/json' });
      var a = document.createElement('a');
      a.href = URL.createObjectURL(blob);
      a.download = 'snipguard-snippets.json';
      a.click();
    });
  }

  var snipSearch = document.getElementById('sg-snippet-search');
  if (snipSearch) {
    snipSearch.addEventListener('input', function () {
      var q = snipSearch.value.trim().toLowerCase();
      document.querySelectorAll('#sg-snippet-table tbody tr[data-sg-row]').forEach(function (tr) {
        var hay = tr.getAttribute('data-sg-row') || '';
        tr.style.display = (!q || hay.indexOf(q) !== -1) ? '' : 'none';
      });
    });
  }

  var sgImpBtn = document.getElementById('sg-import-toggle-btn');
  var sgImpBox = document.getElementById('sg-import-box');
  if (sgImpBtn && sgImpBox) {
    sgImpBtn.addEventListener('click', function () { sgImpBox.hidden = !sgImpBox.hidden; });
  }
  var sgImpRun = document.getElementById('sg-import-run-btn');
  var sgImpTxt = document.getElementById('sg-import-txt');
  if (sgImpRun && sgImpTxt) {
    sgImpRun.addEventListener('click', function () {
      var payload = sgImpTxt.value.trim();
      if (!payload) { showToast('Paste valid snippets JSON array.'); return; }
      postAjax('snipguard_import_json', { payload: payload }, function (res) {
        showToast((res && res.data && res.data.message) || 'Imported');
        if (res && res.success) setTimeout(function () { window.location.reload(); }, 450);
      });
    });
  }
})();
