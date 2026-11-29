@php
  $lib = '/blueprint_extensions/prmautomation/lib';
  if (!is_dir($lib)) {
    $lib = base_path('.blueprint/extensions/prmautomation/lib');
  }
  if (!is_dir($lib)) {
    $lib = __DIR__ . '/lib';
  }
  require_once rtrim($lib, '/') . '/BlockCatalog.php';
  $catalog = \PrmAutomation\BlockCatalog::blocks();
  $envVars = \PrmAutomation\BlockCatalog::envVars();
  $byCat = [];
  foreach ($catalog as $b) {
    $byCat[$b['category']]['label'] = $b['categoryLabel'];
    $byCat[$b['category']]['items'][] = $b;
  }
@endphp

<div id="prmauto-root">
  <style>
    /* phpMyAdmin / PRM MySQL Browser tarzı — beyaz sade */
    #prmauto-root {
      --line: #d5d5d5;
      --head: #e7eef4;
      --nav: #f3f3f3;
      --ink: #333;
      --link: #235a81;
      --muted: #666;
      margin-top: 8px;
      background: #fff;
      border: 1px solid var(--line);
      color: var(--ink);
      font-family: "Segoe UI", "Open Sans", Tahoma, Verdana, sans-serif;
      font-size: 12px;
      line-height: 1.35;
    }
    #prmauto-root * { box-sizing: border-box; }
    #prmauto-root button,
    #prmauto-root input,
    #prmauto-root select,
    #prmauto-root textarea {
      font-family: inherit;
      font-size: 12px;
      line-height: 1.35;
    }
    .pa-layout { display: grid; grid-template-columns: 228px minmax(0, 1fr); align-items: start; min-height: 640px; }
    .pa-side {
      background: var(--nav);
      border-right: 1px solid var(--line);
      padding: 8px 6px 16px;
      overflow: auto;
      max-height: calc(100vh - 70px);
      position: sticky;
      top: 0;
    }
    .pa-side h2 {
      margin: 0 0 8px;
      padding: 0 4px;
      font-size: 11px;
      letter-spacing: .02em;
      text-transform: uppercase;
      color: #666;
      font-weight: 700;
    }
    .pa-cat { margin-bottom: 10px; }
    .pa-cat-title {
      font-size: 11px;
      font-weight: 700;
      letter-spacing: .02em;
      text-transform: uppercase;
      color: #666;
      margin: 0 0 4px;
      padding: 0 4px;
    }
    .pa-block {
      display: flex; align-items: center; gap: 8px;
      background: #fff;
      border: 1px solid #e1e1e1;
      border-radius: 2px;
      padding: 6px 8px;
      margin-bottom: 4px;
      cursor: grab;
      user-select: none;
    }
    .pa-block:hover { background: #e6e6e6; border-color: #c8c8c8; }
    .pa-block:active { cursor: grabbing; }
    .pa-block-dot {
      width: 8px; height: 8px; border-radius: 50%; flex: 0 0 auto;
    }
    .pa-block-meta { min-width: 0; }
    .pa-block-title { font-size: 12px; font-weight: 650; line-height: 1.2; color: #1d3f5c; }
    .pa-block-hint { font-size: 11px; color: #777; margin-top: 1px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }

    .pa-main { min-width: 0; display: flex; flex-direction: column; background: #fff; }
    .pa-toolbar {
      display: flex; align-items: center; gap: 6px 8px; flex-wrap: wrap;
      padding: 5px 8px;
      border-bottom: 1px solid #e1e1e1;
      background: #f7f7f7;
    }
    .pa-title-input {
      flex: 1 1 180px;
      min-width: 160px;
      height: 24px;
      border: 1px solid #c5c5c5;
      border-radius: 1px;
      background: #fff;
      color: #222;
      padding: 2px 6px;
      font-size: 12px;
      font-weight: 650;
      box-shadow: inset 0 1px 1px rgba(0,0,0,.05);
    }
    .pa-btn {
      display: inline-flex; align-items: center; gap: 4px;
      height: 24px;
      padding: 0 9px;
      border: 1px solid #c8c8c8;
      border-radius: 2px;
      background: #fbfbfb;
      color: #333;
      cursor: pointer;
      font-weight: 400;
    }
    .pa-btn:hover { background: #fff; border-color: #999; }
    .pa-btn:disabled { opacity: .45; cursor: default; }
    .pa-btn-primary { background: #3c7ab5; border-color: #2d6294; color: #fff; }
    .pa-btn-primary:hover { background: #32689c; }
    .pa-btn-danger { background: #fff; border-color: #e3b4b4; color: #a32020; }
    .pa-btn-danger:hover { background: #fff1f1; }
    .pa-btn-ok { background: #ebffd6; border-color: #b2d87a; color: #234000; }

    .pa-body { padding: 8px 10px 12px; display: flex; flex-direction: column; gap: 10px; flex: 1; }
    .pa-card {
      background: #fafafa;
      border: 1px solid #e1e1e1;
      border-radius: 0;
      padding: 8px;
    }
    .pa-card h3 { margin: 0 0 6px; font-size: 13px; color: #333 !important; font-weight: 700; text-transform: none; letter-spacing: 0; background: transparent !important; }
    .pa-card p,
    .pa-card-hint { margin: 0 0 8px; font-size: 12px; color: #555 !important; background: transparent !important; }
    .pa-card code { color: #235a81 !important; background: transparent !important; }
    .pa-env {
      width: 100%;
      border-collapse: collapse;
      font-size: 12px;
      background: #fff !important;
      color: #333 !important;
    }
    .pa-env th, .pa-env td {
      text-align: left;
      padding: 3px 8px;
      border: 1px solid #d7dee4 !important;
      vertical-align: middle;
      color: #333 !important;
      background: #fff !important;
    }
    .pa-env th { background: #e7eef4 !important; color: #24323d !important; font-weight: 700; }
    .pa-env tbody tr:nth-child(even) td { background: #f4f8fb !important; color: #333 !important; }
    .pa-env tbody tr:hover td { background: #fff6cc !important; color: #111 !important; }
    .pa-env code { color: #235a81 !important; background: transparent !important; font-size: 12px; padding: 0; }

    .pa-canvas {
      min-height: 280px;
      border: 1px dashed #c5c5c5;
      border-radius: 0;
      background: #fff;
      padding: 8px;
      position: relative;
    }
    .pa-canvas.is-dragover { border-color: #3c7ab5; background: #f4f8fb; }
    .pa-empty {
      position: absolute; inset: 0;
      display: flex; flex-direction: column; align-items: center; justify-content: center;
      color: #888; pointer-events: none; gap: 6px;
    }
    .pa-empty svg { opacity: .45; stroke: #888; }
    .pa-empty span { font-size: 12px; }

    .pa-step {
      background: #fff;
      border: 1px solid #e1e1e1;
      border-radius: 0;
      margin-bottom: 6px;
      overflow: hidden;
    }
    .pa-step-head {
      display: flex; align-items: center; gap: 8px;
      padding: 5px 8px;
      background: #f6f6f6;
      border-bottom: 1px solid transparent;
      cursor: pointer;
    }
    .pa-step.is-open .pa-step-head { border-bottom-color: #e1e1e1; background: #e7eef4; }
    .pa-step-num {
      width: 20px; height: 20px; border-radius: 2px;
      background: #3c7ab5; color: #fff;
      display: inline-flex; align-items: center; justify-content: center;
      font-size: 11px; font-weight: 700;
    }
    .pa-step-title { flex: 1; font-weight: 650; font-size: 12px; color: #1d3f5c; }
    .pa-step-actions { display: flex; gap: 2px; }
    .pa-icon-btn {
      width: 22px; height: 22px; border-radius: 2px; border: 1px solid #c8c8c8;
      background: #fbfbfb; color: #555; cursor: pointer; line-height: 1;
    }
    .pa-icon-btn:hover { background: #fff; border-color: #999; color: #111; }
    .pa-step-body { padding: 8px; display: none; background: #fff; }
    .pa-step.is-open .pa-step-body { display: block; }
    .pa-field { margin-bottom: 8px; }
    .pa-field label { display: block; font-size: 11px; color: #555; margin-bottom: 3px; font-weight: 400; }
    .pa-field input, .pa-field select, .pa-field textarea {
      width: 100%;
      border: 1px solid #c5c5c5;
      border-radius: 1px;
      background: #fff;
      color: #222;
      padding: 2px 6px;
      height: 24px;
      box-shadow: inset 0 1px 1px rgba(0,0,0,.05);
    }
    .pa-field textarea {
      height: auto;
      min-height: 72px;
      padding: 6px 8px;
      resize: vertical;
      font-family: Consolas, "Courier New", monospace;
      line-height: 1.45;
    }

    .pa-footer {
      display: flex; gap: 6px 8px; flex-wrap: wrap;
      padding: 5px 8px;
      border-top: 1px solid #e1e1e1;
      background: #f7f7f7;
    }
    .pa-log {
      max-height: 220px; overflow: auto;
      font-family: Consolas, "Courier New", monospace;
      font-size: 12px;
      line-height: 1.45;
      background: #fff;
      border: 1px solid #d7dee4;
      border-radius: 0;
      padding: 8px;
      display: none;
      color: #333;
    }
    .pa-log.is-open { display: block; }
    .pa-log .l-info { color: #235a81; }
    .pa-log .l-error { color: #a32020; }
    .pa-log .l-success { color: #234000; }
    .pa-log .l-step { color: #8a5a00; font-weight: 700; }
    .pa-log .l-debug { color: #888; }
    .pa-modal-backdrop {
      position: fixed; inset: 0; background: rgba(0,0,0,.35);
      display: none; align-items: center; justify-content: center; z-index: 9999;
    }
    .pa-modal-backdrop.is-open { display: flex; }
    .pa-modal {
      width: min(520px, 92vw); max-height: 80vh; overflow: auto;
      background: #fff; border: 1px solid #ccc; border-radius: 2px; padding: 12px;
      box-shadow: 0 8px 24px rgba(0,0,0,.18);
    }
    .pa-modal h3 { margin: 0 0 10px; font-size: 14px; font-weight: 700; color: #333; }
    .pa-scripts-table { width: 100%; border-collapse: collapse; background: #fff !important; }
    .pa-scripts-table th, .pa-scripts-table td {
      border: 1px solid #d7dee4 !important;
      padding: 4px 8px;
      text-align: left;
      vertical-align: middle;
      color: #333 !important;
      background: #fff !important;
      font-size: 12px;
    }
    .pa-scripts-table th { background: #e7eef4 !important; color: #24323d !important; font-weight: 700; }
    .pa-scripts-table tbody tr { cursor: pointer; }
    .pa-scripts-table tbody tr:nth-child(even) td { background: #f4f8fb !important; }
    .pa-scripts-table tbody tr:hover td { background: #fff6cc !important; }
    .pa-scripts-table tbody tr.is-active td { background: #d3e4f3 !important; color: #111 !important; }
    .pa-scripts-table .pa-ops { width: 1%; white-space: nowrap; }
    .pa-scripts-empty { color: #666 !important; margin: 0; padding: 6px 2px; }
    .pa-editor-label {
      display: flex; align-items: center; justify-content: space-between; gap: 8px;
      margin: 0 0 6px; font-size: 13px; font-weight: 700; color: #333 !important;
    }
    .pa-editor-label span { color: #666; font-weight: 400; font-size: 12px; }
    @media (max-width: 900px) {
      .pa-layout { grid-template-columns: 1fr; }
      .pa-side { max-height: 260px; position: static; }
    }
    .pa-top-tabs {
      display: flex; gap: 0; border-bottom: 1px solid #d5d5d5; background: #f3f3f3;
    }
    .pa-top-tab {
      height: 32px; padding: 0 14px; border: 0; border-right: 1px solid #d5d5d5;
      background: transparent; color: #444; font-weight: 650; cursor: pointer;
    }
    .pa-top-tab:hover { background: #e9e9e9; }
    .pa-top-tab.is-active { background: #fff; color: #1d3f5c; box-shadow: inset 0 -2px 0 #235a81; }
    .pa-tab-panel { background: #fff; }
    .pa-run-wrap { padding: 14px 16px 18px; max-width: 760px; }
    .pa-run-wrap h2 { margin: 0 0 6px; font-size: 16px; color: #1d3f5c; }
    .pa-run-lead { margin: 0 0 14px; color: #666; font-size: 12px; }
    .pa-run-field { margin-bottom: 10px; }
    .pa-run-field label {
      display: block; margin: 0 0 3px; font-weight: 700; color: #333; font-size: 12px;
    }
    .pa-run-field .pa-req { color: #a32020; font-weight: 700; }
    .pa-run-field input, .pa-run-field select {
      width: 100%; max-width: 420px; height: 28px; padding: 2px 8px;
      border: 1px solid #c5c5c5; border-radius: 1px; background: #fff; color: #222;
      box-shadow: inset 0 1px 1px rgba(0,0,0,.05);
    }
    .pa-run-actions { display: flex; gap: 8px; flex-wrap: wrap; margin-top: 14px; }
    .pa-run-meta { margin: 0 0 12px; color: #666; font-size: 12px; }
    .pa-run-empty { color: #666; padding: 8px 0; }
    #pa-run-log { margin-top: 14px; }
    .pa-host-box {
      margin: 0 0 14px; padding: 10px 12px; border: 1px solid #d7dee4; background: #f4f8fb;
    }
    .pa-host-box.is-ready { border-color: #b2d87a; background: #f3ffe6; }
    .pa-host-box.is-warn { border-color: #e3c27a; background: #fff8e8; }
    .pa-host-title { margin: 0 0 4px; font-weight: 700; color: #1d3f5c; font-size: 12px; }
    .pa-host-meta { margin: 0 0 8px; color: #555; font-size: 12px; }
    .pa-host-fields { display: none; grid-template-columns: 1fr 1fr; gap: 8px; margin-top: 8px; }
    .pa-host-fields.is-open { display: grid; }
    .pa-host-fields .pa-run-field { margin: 0; }
    .pa-host-fields .pa-run-field input { max-width: none; }
    @media (max-width: 640px) { .pa-host-fields { grid-template-columns: 1fr; } }
  </style>

  <div class="pa-top-tabs">
    <button type="button" class="pa-top-tab is-active" data-pa-tab="run">Çalıştır</button>
    <button type="button" class="pa-top-tab" data-pa-tab="builder">Script Builder</button>
  </div>

  <div id="pa-tab-run" class="pa-tab-panel">
    <div class="pa-run-wrap">
      <h2>Script çalıştır</h2>
      <p class="pa-run-lead">Kurulum bu makinede (local) yapılır. Script seç, domain yaz, Çalıştır.</p>
      <p class="pa-run-meta" id="pa-host-priv-hint" style="display:none;color:#a33"></p>

      <div class="pa-run-field">
        <label for="pa-run-script">Script</label>
        <select id="pa-run-script">
          <option value="">— Script seç —</option>
        </select>
      </div>
      <p class="pa-run-meta" id="pa-run-meta"></p>

      <div id="pa-run-fields">
        <p class="pa-run-empty">Önce bir script seçin.</p>
      </div>

      <div class="pa-run-actions">
        <button type="button" class="pa-btn pa-btn-primary" id="pa-run-go" disabled>Çalıştır</button>
        <button type="button" class="pa-btn" id="pa-run-dry" disabled>Dry-run</button>
      </div>

      <div class="pa-log is-open" id="pa-run-log" style="display:none"></div>
    </div>
  </div>

  <div id="pa-tab-builder" class="pa-tab-panel" style="display:none">
  <div class="pa-layout">
    <aside class="pa-side">
      <h2>Bloklar</h2>
      @foreach($byCat as $catKey => $cat)
        <div class="pa-cat">
          <div class="pa-cat-title">{{ $cat['label'] }}</div>
          @foreach($cat['items'] as $block)
            <div class="pa-block"
                 draggable="true"
                 data-block-id="{{ $block['id'] }}"
                 title="{{ $block['hint'] }}">
              <span class="pa-block-dot" style="background:{{ $block['color'] }}"></span>
              <div class="pa-block-meta">
                <div class="pa-block-title">{{ $block['title'] }}</div>
                <div class="pa-block-hint">{{ $block['hint'] }}</div>
              </div>
            </div>
          @endforeach
        </div>
      @endforeach
    </aside>

    <section class="pa-main">
      <div class="pa-toolbar">
        <input type="text" class="pa-title-input" id="pa-name" value="Yeni Script" placeholder="Script adı">
        <button type="button" class="pa-btn" id="pa-new">Yeni</button>
        <button type="button" class="pa-btn" id="pa-export">Export</button>
        <button type="button" class="pa-btn" id="pa-import">Import</button>
        <input type="file" id="pa-import-file" accept="application/json,.json,application/zip,.zip,.prm.json,.prm.zip" style="display:none">
        <button type="button" class="pa-btn pa-btn-primary" id="pa-save">Kaydet</button>
        <button type="button" class="pa-btn pa-btn-danger" id="pa-clear">Temizle</button>
      </div>

      <div class="pa-body">
        <div class="pa-card">
          <h3>Kayıtlı scriptler</h3>
          <p class="pa-card-hint">Bir satıra tıkla — içeriği altta açılır. Çift tık veya “Aç” ile düzenlemeye al.</p>
          <div id="pa-scripts-wrap">
            <p class="pa-scripts-empty">Yükleniyor…</p>
          </div>
        </div>

        <div class="pa-card" id="pa-preview-card" style="display:none">
          <h3>Script özeti <span id="pa-preview-meta" style="font-weight:400;color:#666;font-size:12px"></span></h3>
          <div id="pa-preview"></div>
        </div>

        <div class="pa-card">
          <h3>Ortam değişkenleri</h3>
          <p class="pa-card-hint">Tetiklenince backend bunları otomatik doldurur. Blok alanlarında <code>$degisken</code> kullan.</p>
          <table class="pa-env">
            <thead><tr><th>Değişken</th><th>Açıklama</th></tr></thead>
            <tbody>
              @foreach($envVars as $ev)
                <tr><td><code>{{ $ev['key'] }}</code></td><td>{{ $ev['label'] }}</td></tr>
              @endforeach
            </tbody>
          </table>
        </div>

        <div class="pa-editor-label">
          <strong>Editör</strong>
          <span id="pa-editor-hint">Blokları sürükle veya listeden script seç</span>
        </div>
        <div class="pa-canvas" id="pa-canvas">
          <div class="pa-empty" id="pa-empty">
            <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M8 12h8M12 8v8"/><rect x="3" y="3" width="18" height="18" rx="3"/></svg>
            <span>Blokları buraya sürükleyin veya yukarıdan script seçin</span>
          </div>
          <div id="pa-steps"></div>
        </div>

        <div class="pa-log" id="pa-log"></div>
      </div>

      <div class="pa-footer">
        <button type="button" class="pa-btn pa-btn-primary" id="pa-run">Çalıştır</button>
        <button type="button" class="pa-btn" id="pa-testrun">Test Run (dry)</button>
        <button type="button" class="pa-btn" id="pa-stepwise" disabled title="Yakında">Adım Adım</button>
        <button type="button" class="pa-btn pa-btn-ok" id="pa-validate">Doğrula</button>
      </div>
    </section>
  </div>
  </div>

</div>

<script>
(function () {
  var CATALOG = @json($catalog);
  var byId = {};
  CATALOG.forEach(function (b) { byId[b.id] = b; });

  var state = {
    id: '',
    name: 'Yeni Script',
    steps: []
  };

  var canvas = document.getElementById('pa-canvas');
  var stepsEl = document.getElementById('pa-steps');
  var emptyEl = document.getElementById('pa-empty');
  var nameEl = document.getElementById('pa-name');
  var logEl = document.getElementById('pa-log');
  function csrfToken() {
    var m = document.querySelector('meta[name="_token"], meta[name="csrf-token"]');
    if (m && m.content) return m.content;
    var match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);
    if (match) {
      try { return decodeURIComponent(match[1]); } catch (e) { return match[1]; }
    }
    return '';
  }

  var runState = { scriptId: '', requirements: [] };

  function uid() {
    return 's' + Math.random().toString(36).slice(2, 10);
  }

  function api(path, opts) {
    opts = opts || {};
    opts.credentials = 'same-origin';
    opts.headers = Object.assign({
      'Accept': 'application/json',
      'X-Requested-With': 'XMLHttpRequest',
      'X-CSRF-TOKEN': csrfToken()
    }, opts.headers || {});
    if (opts.body && typeof opts.body !== 'string') {
      opts.headers['Content-Type'] = 'application/json';
      opts.body = JSON.stringify(opts.body);
    }
    return fetch('/extensions/prmautomation' + path, opts).then(function (r) {
      return r.json().then(function (j) {
        if (!r.ok) throw new Error((j && j.message) || ('HTTP ' + r.status));
        return j;
      }).catch(function () {
        if (!r.ok) throw new Error('HTTP ' + r.status);
        return {};
      });
    });
  }

  /* ——— Top tabs: Çalıştır | Builder ——— */
  document.querySelectorAll('.pa-top-tab').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var tab = btn.getAttribute('data-pa-tab');
      document.querySelectorAll('.pa-top-tab').forEach(function (b) {
        b.classList.toggle('is-active', b === btn);
      });
      document.getElementById('pa-tab-run').style.display = tab === 'run' ? 'block' : 'none';
      document.getElementById('pa-tab-builder').style.display = tab === 'builder' ? 'block' : 'none';
    });
  });

  function showRunLog(lines) {
    var box = document.getElementById('pa-run-log');
    box.style.display = 'block';
    box.className = 'pa-log is-open';
    box.innerHTML = (lines || []).map(function (l) {
      var cls = 'l-' + (l.level || 'info');
      return '<div class="' + cls + '">' + escapeHtml(String(l.message || '')) + '</div>';
    }).join('');
  }

  function renderRunFields(reqs) {
    var wrap = document.getElementById('pa-run-fields');
    runState.requirements = reqs || [];
    var prompt = (reqs || []).filter(function (r) { return r.prompt !== false && !r.auto; });
    if (!reqs || !reqs.length) {
      wrap.innerHTML = '<p class="pa-run-empty">Bu script ek alan istemiyor — doğrudan çalıştırabilirsiniz.</p>';
      return;
    }
    if (!prompt.length) {
      wrap.innerHTML = '<p class="pa-run-empty">Ek alan yok — domain dışında bir şey istemiyor.</p>';
      return;
    }
    wrap.innerHTML = prompt.map(function (r) {
      var type = r.secret ? 'password' : 'text';
      var req = r.required ? ' <span class="pa-req">*</span>' : '';
      var ph = r.key === 'domainName' ? 'ornek.site.com' : '';
      return '<div class="pa-run-field">' +
        '<label for="pa-env-' + r.key + '">' + escapeHtml(r.label || r.key) + req + '</label>' +
        '<input id="pa-env-' + r.key + '" data-env-key="' + escapeHtml(r.key) + '" type="' + type + '" ' +
        (r.required ? 'required ' : '') + 'autocomplete="off" placeholder="' + escapeHtml(ph) + '">' +
        '</div>';
    }).join('');
  }

  function collectRunEnv() {
    var env = {};
    document.querySelectorAll('#pa-run-fields [data-env-key]').forEach(function (inp) {
      env[inp.getAttribute('data-env-key')] = inp.value;
    });
    return env;
  }

  function fillRunScripts(list) {
    var sel = document.getElementById('pa-run-script');
    var cur = sel.value;
    sel.innerHTML = '<option value="">— Script seç —</option>';
    (list || []).forEach(function (s) {
      var opt = document.createElement('option');
      opt.value = s.id;
      opt.textContent = s.name + (s.steps ? ' (' + s.steps + ' adım)' : '');
      sel.appendChild(opt);
    });
    if (cur) sel.value = cur;
  }

  function loadRunRequirements(id) {
    runState.scriptId = id || '';
    var go = document.getElementById('pa-run-go');
    var dry = document.getElementById('pa-run-dry');
    var meta = document.getElementById('pa-run-meta');
    if (!id) {
      meta.textContent = '';
      document.getElementById('pa-run-fields').innerHTML = '<p class="pa-run-empty">Önce bir script seçin.</p>';
      go.disabled = true;
      dry.disabled = true;
      return;
    }
    meta.textContent = 'Yükleniyor…';
    api('/api/scripts/' + encodeURIComponent(id) + '/requirements').then(function (res) {
      var reqs = res.requirements || [];
      var promptN = reqs.filter(function (r) { return r.prompt !== false && !r.auto; }).length;
      meta.textContent = (res.name || id) + ' · ' + (res.steps || 0) + ' adım · ' + promptN + ' alan';
      renderRunFields(reqs);
      go.disabled = false;
      dry.disabled = false;
    }).catch(function (err) {
      meta.textContent = '';
      showRunLog([{ level: 'error', message: err.message }]);
      go.disabled = true;
      dry.disabled = true;
    });
  }

  document.getElementById('pa-run-script').addEventListener('change', function () {
    loadRunRequirements(this.value);
  });

  var pollTimer = null;
  var pollAfter = 0;
  var pollLines = [];

  function stopPoll() {
    if (pollTimer) {
      clearInterval(pollTimer);
      pollTimer = null;
    }
  }

  function renderPoll() {
    showRunLog(pollLines);
  }

  function startJobPoll(jobId, resume) {
    stopPoll();
    if (!resume) {
      pollAfter = 0;
      pollLines = [{ level: 'info', message: 'Job ' + jobId + ' — canlı log…' }];
      renderPoll();
    } else {
      pollAfter = 0;
      (pollLines || []).forEach(function () { /* full reload each tick via after */ });
      // On resume, re-fetch from 0 once then continue
      pollAfter = 0;
    }
    document.getElementById('pa-run-go').disabled = true;
    document.getElementById('pa-run-dry').disabled = true;

    function tick() {
      api('/api/jobs/' + encodeURIComponent(jobId) + '?after=' + pollAfter).then(function (res) {
        var job = res.job || {};
        var added = false;
        (res.log || []).forEach(function (row) {
          if (row._n) pollAfter = Math.max(pollAfter, row._n);
          pollLines.push({ level: row.level || 'info', message: row.message || '' });
          added = true;
        });
        pollLines = pollLines.filter(function (l) { return l._status !== 1; });
        pollLines.push({
          level: job.status === 'done' ? 'success' : (job.status === 'error' ? 'error' : 'info'),
          message: 'Durum: ' + (job.status || '?') + (job.ok === false ? ' (başarısız)' : (job.ok === true ? ' (OK)' : '')),
          _status: 1
        });
        if (added || job.status) renderPoll();
        if (job.status === 'done' || job.status === 'error') {
          stopPoll();
          document.getElementById('pa-run-go').disabled = false;
          document.getElementById('pa-run-dry').disabled = false;
        }
      }).catch(function (err) {
        pollLines.push({ level: 'error', message: 'Log alınamadı: ' + err.message });
        renderPoll();
      });
    }
    tick();
    pollTimer = setInterval(tick, 1500);
  }

  function doRunPanel(dry) {
    var id = document.getElementById('pa-run-script').value;
    if (!id) {
      showRunLog([{ level: 'error', message: 'Script seçin.' }]);
      return;
    }
    var env = collectRunEnv();
    var missing = [];
    (runState.requirements || []).forEach(function (r) {
      if (!r.prompt || r.auto) return;
      if (r.required && !String(env[r.key] || '').trim()) missing.push(r.label || r.key);
    });
    if (missing.length) {
      showRunLog([{ level: 'error', message: 'Zorunlu alanlar: ' + missing.join(', ') }]);
      return;
    }
    if (!dry && !confirm('Script gerçek çalışacak. Devam?')) return;
    showRunLog([{ level: 'info', message: dry ? 'Dry-run…' : 'Başlatılıyor…' }]);
    if (dry) {
      api('/api/dry-run', { method: 'POST', body: { script_id: id, env: env } }).then(function (res) {
        showRunLog(res.log || [{ level: res.ok ? 'success' : 'error', message: res.ok ? 'Tamam' : 'Hata' }]);
      }).catch(function (err) {
        showRunLog([{ level: 'error', message: err.message }]);
      });
      return;
    }
    api('/api/run', {
      method: 'POST',
      body: { script_id: id, env: env, async: true }
    }).then(function (res) {
      if (res.job_id) {
        startJobPoll(res.job_id);
        return;
      }
      showRunLog(res.log || [{ level: res.ok ? 'success' : 'error', message: res.ok ? 'Tamam' : 'Hata' }]);
    }).catch(function (err) {
      showRunLog([{ level: 'error', message: err.message }]);
    });
  }

  document.getElementById('pa-run-go').addEventListener('click', function () { doRunPanel(false); });
  document.getElementById('pa-run-dry').addEventListener('click', function () { doRunPanel(true); });

  function render() {
    nameEl.value = state.name || 'Yeni Script';
    emptyEl.style.display = state.steps.length ? 'none' : 'flex';
    stepsEl.innerHTML = '';
    state.steps.forEach(function (step, idx) {
      var def = byId[step.type] || { title: step.type, fields: [], color: '#3c7ab5' };
      var wrap = document.createElement('div');
      wrap.className = 'pa-step' + (step.open ? ' is-open' : '');
      wrap.dataset.sid = step.sid;

      var head = document.createElement('div');
      head.className = 'pa-step-head';
      head.innerHTML =
        '<span class="pa-step-num">' + (idx + 1) + '</span>' +
        '<span class="pa-block-dot" style="background:' + (def.color || '#64748b') + '"></span>' +
        '<span class="pa-step-title">' + escapeHtml(def.title) + '</span>' +
        '<div class="pa-step-actions">' +
          '<button type="button" class="pa-icon-btn" data-act="up" title="Yukarı">↑</button>' +
          '<button type="button" class="pa-icon-btn" data-act="down" title="Aşağı">↓</button>' +
          '<button type="button" class="pa-icon-btn" data-act="del" title="Sil">✕</button>' +
        '</div>';
      head.addEventListener('click', function (e) {
        if (e.target.closest('[data-act]')) return;
        step.open = !step.open;
        render();
      });
      head.querySelector('[data-act="up"]').addEventListener('click', function (e) {
        e.stopPropagation();
        if (idx === 0) return;
        var t = state.steps[idx - 1];
        state.steps[idx - 1] = state.steps[idx];
        state.steps[idx] = t;
        render();
      });
      head.querySelector('[data-act="down"]').addEventListener('click', function (e) {
        e.stopPropagation();
        if (idx >= state.steps.length - 1) return;
        var t = state.steps[idx + 1];
        state.steps[idx + 1] = state.steps[idx];
        state.steps[idx] = t;
        render();
      });
      head.querySelector('[data-act="del"]').addEventListener('click', function (e) {
        e.stopPropagation();
        state.steps.splice(idx, 1);
        render();
      });

      var body = document.createElement('div');
      body.className = 'pa-step-body';
      (def.fields || []).forEach(function (field) {
        var row = document.createElement('div');
        row.className = 'pa-field';
        var lab = document.createElement('label');
        lab.textContent = field.label;
        row.appendChild(lab);
        var input;
        var val = (step.config && step.config[field.key] != null) ? step.config[field.key] : (field.default || '');
        if (field.type === 'textarea') {
          input = document.createElement('textarea');
          input.value = val;
        } else if (field.type === 'select') {
          input = document.createElement('select');
          (field.options || []).forEach(function (opt) {
            var o = document.createElement('option');
            o.value = opt;
            o.textContent = opt;
            if (opt === val) o.selected = true;
            input.appendChild(o);
          });
        } else {
          input = document.createElement('input');
          input.type = 'text';
          input.value = val;
        }
        input.addEventListener('input', function () {
          step.config[field.key] = input.value;
        });
        input.addEventListener('change', function () {
          step.config[field.key] = input.value;
        });
        row.appendChild(input);
        body.appendChild(row);
      });

      wrap.appendChild(head);
      wrap.appendChild(body);
      stepsEl.appendChild(wrap);
    });
  }

  function escapeHtml(s) {
    return String(s).replace(/[&<>"']/g, function (c) {
      return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c];
    });
  }

  function addBlock(type) {
    var def = byId[type];
    if (!def) return;
    var cfg = {};
    (def.fields || []).forEach(function (f) { cfg[f.key] = f.default || ''; });
    state.steps.push({ sid: uid(), type: type, config: cfg, open: true });
    render();
  }

  document.querySelectorAll('.pa-block').forEach(function (el) {
    el.addEventListener('dragstart', function (e) {
      e.dataTransfer.setData('text/prmauto-block', el.getAttribute('data-block-id'));
      e.dataTransfer.effectAllowed = 'copy';
    });
    el.addEventListener('dblclick', function () {
      addBlock(el.getAttribute('data-block-id'));
    });
  });

  canvas.addEventListener('dragover', function (e) {
    e.preventDefault();
    canvas.classList.add('is-dragover');
  });
  canvas.addEventListener('dragleave', function () {
    canvas.classList.remove('is-dragover');
  });
  canvas.addEventListener('drop', function (e) {
    e.preventDefault();
    canvas.classList.remove('is-dragover');
    var type = e.dataTransfer.getData('text/prmauto-block');
    if (type) addBlock(type);
  });

  nameEl.addEventListener('input', function () {
    state.name = nameEl.value;
  });

  function showLog(lines) {
    logEl.classList.add('is-open');
    logEl.innerHTML = (lines || []).map(function (l) {
      var cls = 'l-' + (l.level || 'info');
      var msg = escapeHtml(l.message || '');
      if (l.config) msg += ' <span class="l-debug">' + escapeHtml(JSON.stringify(l.config)) + '</span>';
      return '<div class="' + cls + '">' + msg + '</div>';
    }).join('');
  }

  document.getElementById('pa-save').addEventListener('click', function () {
    state.name = nameEl.value;
    api('/api/scripts', {
      method: 'POST',
      body: { id: state.id, name: state.name, steps: state.steps.map(function (s) {
        return { type: s.type, config: s.config };
      }) }
    }).then(function (res) {
      state.id = res.script.id;
      state.name = res.script.name;
      showLog([{ level: 'success', message: 'Kaydedildi: ' + res.script.name + ' (' + res.script.id + ')' }]);
      render();
      refreshScriptList(state.id);
      showPreview(res.script);
    }).catch(function (err) {
      showLog([{ level: 'error', message: err.message }]);
    });
  });

  document.getElementById('pa-clear').addEventListener('click', function () {
    if (!confirm('Canvas temizlensin mi?')) return;
    state = { id: '', name: 'Yeni Script', steps: [] };
    render();
    highlightActive('');
    document.getElementById('pa-preview-card').style.display = 'none';
    document.getElementById('pa-editor-hint').textContent = 'Blokları sürükle veya listeden script seç';
    logEl.classList.remove('is-open');
  });

  document.getElementById('pa-new').addEventListener('click', function () {
    state = { id: '', name: 'Yeni Script', steps: [] };
    render();
    highlightActive('');
    document.getElementById('pa-preview-card').style.display = 'none';
    document.getElementById('pa-editor-hint').textContent = 'Yeni script — blok ekle ve kaydet';
  });

  function downloadBlob(blob, filename) {
    var a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = filename;
    a.click();
    URL.revokeObjectURL(a.href);
  }

  function activeScriptId() {
    if (state.id) return state.id;
    var tr = document.querySelector('.pa-scripts-table tbody tr.is-active');
    return tr ? (tr.getAttribute('data-id') || '') : '';
  }

  document.getElementById('pa-export').addEventListener('click', function () {
    var btn = document.getElementById('pa-export');
    btn.disabled = true;
    var sid = activeScriptId();
    if (!sid) {
      showLog([{ level: 'error', message: 'Export: önce listeden script seç (satıra tıkla veya Aç).' }]);
      btn.disabled = false;
      return;
    }
    var nameGuess = (nameEl.value || sid || 'script').replace(/\s+/g, '-').toLowerCase();
    // Always export by saved id so helpers are read from disk (not empty editor state)
    var url = '/extensions/prmautomation/api/scripts/' + encodeURIComponent(sid) + '/export?format=zip';
    fetch(url, {
      method: 'GET',
      credentials: 'same-origin',
      headers: {
        'Accept': 'application/zip, application/json',
        'X-Requested-With': 'XMLHttpRequest',
        'X-CSRF-TOKEN': csrfToken()
      }
    }).then(function (r) {
      var ct = (r.headers.get('content-type') || '');
      if (!r.ok) {
        return r.json().then(function (j) {
          throw new Error((j && j.message) || ('HTTP ' + r.status));
        }).catch(function () { throw new Error('HTTP ' + r.status); });
      }
      if (ct.indexOf('zip') !== -1 || ct.indexOf('octet-stream') !== -1) {
        return r.blob().then(function (blob) {
          if (blob.size < 64) throw new Error('ZIP boş geldi');
          downloadBlob(blob, nameGuess + '.prm.zip');
          showLog([
            { level: 'success', message: 'Export OK — ' + sid + ' (' + Math.round(blob.size / 1024) + ' KB zip)' },
            { level: 'info', message: 'Açınca examples/ altında .php / .sh olmalı.' }
          ]);
        });
      }
      return r.json().then(function (bundle) {
        var assets = (bundle.assets && bundle.assets.length) ? bundle.assets.length : 0;
        if (!assets) throw new Error('Asset yok — script helper yolu bulunamadı');
        downloadBlob(new Blob([JSON.stringify(bundle, null, 2)], { type: 'application/json' }), nameGuess + '.prm.json');
        showLog([{ level: 'success', message: 'Export JSON — ' + assets + ' dosya gömülü' }]);
      });
    }).catch(function (err) {
      showLog([{ level: 'error', message: 'Export: ' + err.message }]);
    }).finally(function () { btn.disabled = false; });
  });

  document.getElementById('pa-import').addEventListener('click', function () {
    document.getElementById('pa-import-file').click();
  });

  document.getElementById('pa-import-file').addEventListener('change', function () {
    var file = this.files && this.files[0];
    this.value = '';
    if (!file) return;
    var lower = (file.name || '').toLowerCase();
    var isZip = lower.endsWith('.zip') || file.type === 'application/zip';

    function applyImport(res) {
      var s = res.script || {};
      var lines = [{ level: 'success', message: 'Import OK — ' + (s.name || s.id || 'script') }];
      (res.assets_written || []).forEach(function (p) {
        lines.push({ level: 'info', message: 'Dosya yazıldı: ' + p });
      });
      (res.warnings || []).forEach(function (w) {
        lines.push({ level: 'info', message: 'Uyarı: ' + w });
      });
      showLog(lines);
      if (s.id) {
        state.id = s.id;
        nameEl.value = s.name || nameEl.value;
        state.steps = (s.steps || []).map(function (st) {
          return { id: uid(), type: st.type, config: Object.assign({}, st.config || {}) };
        });
        render();
        highlightActive(s.id);
      }
      refreshScriptList(s.id);
    }

    if (isZip) {
      var fd = new FormData();
      fd.append('file', file);
      fetch('/extensions/prmautomation/api/scripts/import', {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
          'Accept': 'application/json',
          'X-Requested-With': 'XMLHttpRequest',
          'X-CSRF-TOKEN': csrfToken()
        },
        body: fd
      }).then(function (r) {
        return r.json().then(function (j) {
          if (!r.ok) throw new Error((j && j.message) || ('HTTP ' + r.status));
          return j;
        });
      }).then(applyImport).catch(function (err) {
        showLog([{ level: 'error', message: 'Import: ' + err.message }]);
      });
      return;
    }

    var reader = new FileReader();
    reader.onload = function () {
      var text = String(reader.result || '');
      var parsed;
      try { parsed = JSON.parse(text); }
      catch (e) {
        showLog([{ level: 'error', message: 'Import: geçersiz JSON' }]);
        return;
      }
      api('/api/scripts/import', { method: 'POST', body: parsed }).then(applyImport).catch(function (err) {
        showLog([{ level: 'error', message: 'Import: ' + err.message }]);
      });
    };
    reader.readAsText(file);
  });

  document.getElementById('pa-validate').addEventListener('click', function () {
    api('/api/validate', {
      method: 'POST',
      body: { name: nameEl.value, steps: state.steps.map(function (s) { return { type: s.type, config: s.config }; }) }
    }).then(function (res) {
      var lines = (res.errors || []).map(function (e) {
        return { level: String(e).indexOf('Uyarı:') === 0 ? 'info' : 'error', message: e };
      });
      if (res.ok && !lines.length) lines.push({ level: 'success', message: 'Script geçerli (' + res.steps + ' adım).' });
      else if (res.ok) lines.push({ level: 'success', message: 'Script kullanılabilir (uyarılarla).' });
      showLog(lines);
    }).catch(function (err) {
      showLog([{ level: 'error', message: err.message }]);
    });
  });

  function defaultEnv() {
    return {
      domainName: '',
      ftpUser: '',
      ftpPass: '',
      ip: '',
      sshHost: '',
      sshUser: 'root',
      sshPass: '',
      dbHost: '127.0.0.1',
      dbName: '',
      dbUser: '',
      dbPass: ''
    };
  }

  function promptEnv(base) {
    var env = Object.assign({}, base || defaultEnv());
    // optional override from window prompt JSON — keep simple for now
    var pass = window.prompt('SSH şifresi (boş bırakılırsa env.sshPass kullanılır):', env.sshPass || '');
    if (pass === null) return null;
    if (pass !== '') env.sshPass = pass;
    return env;
  }

  document.getElementById('pa-testrun').addEventListener('click', function () {
    var env = promptEnv();
    if (!env) return;
    api('/api/dry-run', {
      method: 'POST',
      body: {
        name: nameEl.value,
        steps: state.steps.map(function (s) { return { type: s.type, config: s.config }; }),
        env: env
      }
    }).then(function (res) {
      showLog(res.log || []);
    }).catch(function (err) {
      showLog([{ level: 'error', message: err.message }]);
    });
  });

  document.getElementById('pa-run').addEventListener('click', function () {
    if (!state.steps.length) {
      showLog([{ level: 'error', message: 'Çalıştırılacak adım yok.' }]);
      return;
    }
    if (!confirm('Script GERÇEK çalışacak. Devam?')) return;
    var env = promptEnv();
    if (!env) return;
    if (!env.sshPass) {
      showLog([{ level: 'error', message: 'SSH şifresi gerekli.' }]);
      return;
    }
    showLog([{ level: 'info', message: 'Çalıştırılıyor…' }]);
    api('/api/run', {
      method: 'POST',
      body: {
        script_id: state.id || '',
        name: nameEl.value,
        steps: state.steps.map(function (s) { return { type: s.type, config: s.config }; }),
        env: env
      }
    }).then(function (res) {
      showLog(res.log || []);
    }).catch(function (err) {
      showLog([{ level: 'error', message: err.message }]);
    });
  });

  function highlightActive(id) {
    document.querySelectorAll('.pa-scripts-table tbody tr').forEach(function (tr) {
      tr.classList.toggle('is-active', tr.getAttribute('data-id') === id);
    });
  }

  function showPreview(script) {
    var card = document.getElementById('pa-preview-card');
    var box = document.getElementById('pa-preview');
    var meta = document.getElementById('pa-preview-meta');
    var steps = script.steps || [];
    meta.textContent = '— ' + steps.length + ' adım · id: ' + script.id;
    var rows = steps.map(function (st, i) {
      var def = byId[st.type] || { title: st.type };
      var cfg = st.config || {};
      var bits = Object.keys(cfg).map(function (k) {
        var v = String(cfg[k] || '');
        if (v.length > 80) v = v.slice(0, 80) + '…';
        return '<code>' + escapeHtml(k) + '</code>=' + escapeHtml(v);
      }).join(' · ');
      return '<tr><td>' + (i + 1) + '</td><td><strong>' + escapeHtml(def.title) + '</strong></td><td>' + bits + '</td></tr>';
    }).join('');
    box.innerHTML =
      '<table class="pa-scripts-table"><thead><tr><th>#</th><th>Blok</th><th>Ayarlar</th></tr></thead><tbody>' +
      (rows || '<tr><td colspan="3">Adım yok</td></tr>') +
      '</tbody></table>';
    card.style.display = 'block';
  }

  function loadScript(id, intoEditor) {
    return api('/api/scripts/' + encodeURIComponent(id)).then(function (r) {
      var script = r.script;
      // Always remember selection so Export/Run use the right saved script
      state.id = script.id;
      state.name = script.name;
      nameEl.value = script.name || nameEl.value;
      highlightActive(script.id);
      showPreview(script);
      if (intoEditor) {
        state.steps = (script.steps || []).map(function (st, idx) {
          return { sid: uid(), type: st.type, config: st.config || {}, open: idx < 3 };
        });
        document.getElementById('pa-editor-hint').textContent = 'Düzenleniyor: ' + script.name;
        render();
        canvas.scrollIntoView({ behavior: 'smooth', block: 'start' });
      }
      return script;
    }).catch(function (err) {
      showLog([{ level: 'error', message: err.message }]);
    });
  }

  function refreshScriptList(selectId) {
    var wrap = document.getElementById('pa-scripts-wrap');
    api('/api/scripts').then(function (res) {
      var list = res.scripts || [];
      fillRunScripts(list);
      if (!list.length) {
        wrap.innerHTML = '<p class="pa-scripts-empty">Henüz kayıtlı script yok. Editörde oluşturup Kaydet.</p>';
        return;
      }
      var body = list.map(function (s) {
        return '<tr data-id="' + escapeHtml(s.id) + '">' +
          '<td><strong>' + escapeHtml(s.name) + '</strong></td>' +
          '<td><code>' + escapeHtml(s.id) + '</code></td>' +
          '<td>' + s.steps + '</td>' +
          '<td>' + escapeHtml((s.updated_at || '').replace('T', ' ').slice(0, 19)) + '</td>' +
          '<td class="pa-ops">' +
            '<button type="button" class="pa-btn" data-open="' + escapeHtml(s.id) + '">Aç</button> ' +
            '<button type="button" class="pa-btn pa-btn-danger" data-del="' + escapeHtml(s.id) + '">Sil</button>' +
          '</td></tr>';
      }).join('');
      wrap.innerHTML =
        '<table class="pa-scripts-table"><thead><tr>' +
        '<th>Ad</th><th>ID</th><th>Adım</th><th>Güncelleme</th><th></th>' +
        '</tr></thead><tbody>' + body + '</tbody></table>';

      wrap.querySelectorAll('tbody tr').forEach(function (tr) {
        var id = tr.getAttribute('data-id');
        tr.addEventListener('click', function (e) {
          if (e.target.closest('button')) return;
          loadScript(id, false);
        });
        tr.addEventListener('dblclick', function (e) {
          if (e.target.closest('button')) return;
          loadScript(id, true);
        });
      });
      wrap.querySelectorAll('[data-open]').forEach(function (btn) {
        btn.addEventListener('click', function (e) {
          e.stopPropagation();
          loadScript(btn.getAttribute('data-open'), true);
        });
      });
      wrap.querySelectorAll('[data-del]').forEach(function (btn) {
        btn.addEventListener('click', function (e) {
          e.stopPropagation();
          var id = btn.getAttribute('data-del');
          if (!confirm('Silinsin mi? ' + id)) return;
          api('/api/scripts/' + encodeURIComponent(id), { method: 'DELETE' }).then(function () {
            if (state.id === id) {
              state = { id: '', name: 'Yeni Script', steps: [] };
              render();
              document.getElementById('pa-preview-card').style.display = 'none';
            }
            refreshScriptList();
          });
        });
      });

      if (selectId) {
        highlightActive(selectId);
      } else if (list.length === 1) {
        loadScript(list[0].id, true);
      } else if (list.length) {
        loadScript(list[0].id, false);
      }
    }).catch(function (err) {
      wrap.innerHTML = '<p class="pa-scripts-empty" style="color:#a32020">Liste alınamadı: ' + escapeHtml(err.message) + '</p>';
    });
  }

  render();
  refreshScriptList();
  api('/api/host').then(function (res) {
    var h = (res && res.host) || {};
    var el = document.getElementById('pa-host-priv-hint');
    if (!el) return;
    if (h.mode === 'local' && h.localPrivOk === false && h.localPrivHint) {
      el.style.display = '';
      el.textContent = h.localPrivHint;
    } else {
      el.style.display = 'none';
      el.textContent = '';
    }
  }).catch(function () {});
  // Resume live log if a job is still running (page refresh safe)
  api('/api/jobs-active').then(function (res) {
    if (res && res.job && res.job.id && (res.job.status === 'running' || res.job.status === 'queued')) {
      pollLines = (res.log || []).map(function (row) {
        if (row._n) pollAfter = Math.max(pollAfter, row._n);
        return { level: row.level || 'info', message: row.message || '' };
      });
      if (!pollLines.length) {
        pollLines = [{ level: 'info', message: 'Aktif job bulundu: ' + res.job.id }];
      }
      renderPoll();
      startJobPoll(res.job.id, true);
    }
  }).catch(function () {});
})();
</script>
