<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $spec['app'] }} · API Docs</title>
<script>if(localStorage.docsSideW)document.documentElement.style.setProperty('--side-w',localStorage.docsSideW)</script>
<style>
*{box-sizing:border-box}
:root{color-scheme:dark}
body{margin:0;font:14px/1.5 system-ui,sans-serif;color:#cbd5e1;background:#0b1120;display:grid;grid-template:56px 1fr/var(--side-w,270px) 5px 1fr;height:100vh;overflow:hidden}
header{grid-column:1/-1;display:flex;gap:12px;align-items:center;padding:0 16px;background:#020617;color:#f1f5f9;border-bottom:1px solid #1e293b}
header b{font-size:16px;margin-right:auto}
header input{width:280px}
button{cursor:pointer;border:0;border-radius:4px;padding:6px 12px;background:#2563eb;color:#fff}
button.ghost{background:#334155}
aside{overflow:auto;background:#0f172a;padding:10px}
#drag{cursor:col-resize;background:#1e293b;touch-action:none;user-select:none;transition:background .15s}
#drag:hover,.resizing #drag{background:#3b82f6}
.resizing{user-select:none}
.resizing *{cursor:col-resize!important}
aside input{width:100%;margin-bottom:8px}
input,select,textarea{background:#020617;color:#e2e8f0;border:1px solid #334155;border-radius:4px;padding:6px}
h2{color:#f1f5f9}
details>summary{cursor:pointer;font-weight:600;padding:4px 0}
.struct{margin-top:20px;border-top:1px solid #1e293b;padding-top:8px}.struct>summary{color:#94a3b8}
.grp{font-size:11px;text-transform:uppercase;color:#94a3b8;margin:6px 0 2px 8px}
.ep{display:flex;gap:6px;align-items:center;padding:3px 8px;border-radius:4px;cursor:pointer;font-size:13px}
.ep:hover{background:#1e293b}
.ep:focus{background:#1e293b;outline:1px solid #3b82f6}
.ep.on{background:#1e3a8a;color:#fff}
.ep.on:focus{background:#2563eb;outline:1px solid #60a5fa}
.m{font:600 10px monospace;padding:2px 5px;border-radius:3px;color:#fff;min-width:46px;text-align:center}
.GET{background:#16a34a}.POST{background:#2563eb}.PUT{background:#d97706}.PATCH{background:#9333ea}.DELETE{background:#dc2626}
main{overflow:auto;padding:20px 28px}
h2{margin:0 0 4px}.path{font:15px monospace;margin-bottom:12px}
table{border-collapse:collapse;margin:8px 0 16px;font-size:13px}td,th{border:1px solid #1e293b;padding:4px 10px;text-align:left}th{background:#0f172a}
label{display:block;font-weight:600;margin:10px 0 4px}
code{font:12.5px monospace;color:#7dd3fc}td button{padding:0 7px}
.in{width:100%;font:13px monospace}
textarea.in{min-height:140px}
/* Body editor: textarea transparan di atas <pre> berwarna (metrik font/padding harus identik) */
.ed{position:relative}
.ed textarea,.ed pre{font:13px/1.5 monospace;padding:6px;margin:0;border:1px solid #334155;border-radius:4px;white-space:pre;tab-size:2}
.ed textarea{position:relative;display:block;background:transparent;color:transparent;caret-color:#e2e8f0;resize:vertical;overflow:auto}
.ed pre{position:absolute;inset:0;overflow:hidden;max-height:none;pointer-events:none;background:#020617}
pre{background:#020617;border:1px solid #1e293b;color:#e2e8f0;padding:12px;border-radius:6px;overflow:auto;font-size:12.5px;position:relative;max-height:420px}
.cols{display:grid;grid-template-columns:1fr 1fr;gap:20px}.cols>div{min-width:0}
.copy{position:absolute;top:6px;right:6px;padding:2px 8px;font-size:11px}
.st{font-weight:600}.ok{color:#4ade80}.err{color:#f87171}
.muted{color:#64748b}
.k{color:#7dd3fc}.s{color:#a5d6a7}.n{color:#fbbf24}.l{color:#f472b6}.kw{color:#c084fc}.c{color:#64748b;font-style:italic}
</style>
</head>
<body>
<header>
  <b>{{ $spec['app'] }} · API Docs</b>
  <span class="muted">{{ $spec['baseUrl'] }}</span>
  <input id="token" placeholder="Authorization (Bearer ...)">
  <button class="ghost" onclick="login()">Login</button>
</header>
<aside><input id="q" placeholder="Cari endpoint... (Esc = clear)" oninput="renderNav()" onkeydown="if(event.key==='Escape'){this.value='';renderNav()}"><div id="nav"></div></aside>
<div id="drag" title="Geser untuk ubah lebar (double-click = reset)"></div>
<main id="main"><p class="muted">Pilih endpoint di sidebar.</p></main>
<script>
const SPEC = @json($spec);
SPEC.baseUrl = location.origin + new URL(SPEC.baseUrl).pathname.replace(/\/$/, ''); // ikut domain di url bar (tunnel/proxy)
const API = SPEC.baseUrl + '/' + SPEC.prefix;
const resTitle = r => r.isStandard ? (r.name.replace(/\bcontroller\b/gi, '').trim() || 'Api') : r.name;
const toTitle = s => String(s).replace(/([a-z0-9])([A-Z])/g, '$1 $2').replace(/[_-]+/g, ' ').replace(/\b\w/g, c => c.toUpperCase());
const $ = s => document.querySelector(s);
const esc = s => String(s).replace(/[&<>"]/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]));
const pretty = v => JSON.stringify(v, null, 2);
// Syntax highlight mini untuk JSON & snippet JS (internal, tanpa library).
// ponytail: tokenizer regex, cukup utk JSON/fetch; pakai lib bila butuh bahasa lain.
const TOK = /(\/\/.*)|("(?:\\.|[^"\\\n])*"|'(?:\\.|[^'\\\n])*')(\s*:)?|\b(const|let|await|async|new|return|function)\b|\b(true|false|null|undefined)\b|(-?\b\d+(?:\.\d+)?)/g;
function hl(src){
  const s = String(src); let out = '', last = 0;
  s.replace(TOK, (m, com, str, colon, kw, lit, num, off) => {
    out += esc(s.slice(last, off)); last = off + m.length;
    out += str && colon ? `<span class="k">${esc(str)}</span>${colon}`
      : `<span class="${com ? 'c' : str ? 's' : kw ? 'kw' : lit ? 'l' : 'n'}">${esc(m)}</span>`;
  });
  return out + esc(s.slice(last));
}
const tokenEl = $('#token');
tokenEl.value = localStorage.docsToken || '';
tokenEl.onchange = () => localStorage.docsToken = tokenEl.value.trim();
function setToken(t){
  if (!t) return;
  tokenEl.value = 'Bearer ' + t; tokenEl.onchange();
  tokenEl.style.outline = '2px solid #4ade80'; setTimeout(() => tokenEl.style.outline = '', 1500);
}
function sample(col){
  const t = col.type.toLowerCase();
  if (/int|serial/.test(t)) return 1;
  if (/numeric|decimal|float|double|real|money/.test(t)) return 0;
  if (/bool/.test(t)) return true;
  if (/timestamp|datetime/.test(t)) return '2026-01-01 00:00:00';
  if (/date/.test(t)) return '2026-01-01';
  if (/json/.test(t)) return {};
  return 'string';
}
const row = r => Object.fromEntries(r.columns.map(c => [c.name, sample(c)]));
const AUTO_COLS = ['created_at', 'updated_at','id','deleted_at']; // diisi otomatis server, jangan dikirim (akan teroverwrite)
const body = (r, fields) => Object.fromEntries(r.columns.filter(c => fields.includes(c.name) && !AUTO_COLS.includes(c.name)).map(c => [c.name, sample(c)]));
const okMsg = op => ({message: op + ' Data sukses', success: [], errors: [], id: 1, processed_time: 0.01});
// Bangun daftar endpoint per resource: CRUD, actions, scopes.
// Endpoint statis UserController (routesApi.php, tanpa route_prefix). root:true = URL dari baseUrl, noAuth = tanpa header Authorization.
// Batch GET di bawah route_prefix, hanya tampil bila route /{prefix}/_batch terdaftar (SPEC.batch).
const AUTH = {name: 'authentication', auth: true, columns: [], required: [], details: [], params: [], actions: [], publics: [], scopes: []};
SPEC.resources.unshift(AUTH);
function authEndpoints(){
  const u = SPEC.resources.find(r => r.name === 'users'), user = u ? row(u) : {id: 1, name: 'string', email: 'string'};
  const m = SPEC.resources.find(r => !r.auth && !r.isStandard), mName = m ? m.name : 'users', mRow = m ? row(m) : user;
  const batch = SPEC.batch ? [{key: 'api-batch', title: 'Batch GET', method: 'GET', path: '/_batch',
      query: `${mName}[paginate]=5&${mName}[page]=1&${mName}/1=`,
      note: 'Gabungkan beberapa GET dalam satu panggilan. Tiap key query = sub-request <code>GET /' + esc(SPEC.prefix) + '/{key}</code> (key boleh <code>' + esc(mName) + '/1</code>); nilai array diteruskan sebagai query string sub-request, nilai kosong = tanpa parameter. Header Authorization ikut diteruskan dan middleware tujuan tetap berlaku. Satu item gagal tidak menggagalkan batch; lihat <code>batch_log</code>. Maks <code>API_BATCH_MAX</code> key (default 10). Key <code>_batch</code>, <code>login</code>, <code>logout</code> ditolak (400 di <code>batch_log</code>).',
      example: {data: {[mName]: {data: [mRow], current_page: 1}, [mName + '/1']: {data: mRow}}, batch_log: {[mName]: {success: true, code: 200}, [mName + '/1']: {success: true, code: 200}}}}] : [];
  return {'': [
    {key: 'login', title: 'Login', method: 'POST', path: '/login', root: true, noAuth: true, body: {email: 'user@mail.com', password: 'secret'},
      example: {access_token: 'eyJ0eXAiOiJKV1Qi...', token_type: 'bearer', expires_in_mins: 60, data: user}},
    {key: 'user', title: 'Current user', method: 'GET', path: '/user', root: true, example: user},
    {key: 'logout', title: 'Logout', method: 'GET', path: '/logout', root: true, example: {message: 'Successfully logged out'}},
    ...batch,
  ], 'OAuth PKCE (Passport, routes/web.php)': [
    {key: 'oauth-authorize', title: '1. Authorize (browser redirect)', method: 'GET', path: '/oauth/authorize', root: true, noAuth: true,
      query: 'client_id=CLIENT_UUID&redirect_uri=https://app/callback&response_type=code&scope=&state=RANDOM_STATE&code_challenge=BASE64URL_SHA256_VERIFIER&code_challenge_method=S256',
      note: 'Buka di browser, bukan fetch. Belum login session &rarr; redirect ke <code>/oauth/login</code> (form email/password, POST <code>/oauth/login</code>, throttle 10/menit), lalu halaman approve (POST/DELETE <code>/oauth/authorize</code>). Hasil: redirect ke <code>redirect_uri?code=...&amp;state=...</code>. Verifier: 43-128 char acak; challenge = base64url(sha256(verifier)) tanpa padding.',
      example: {redirect: 'https://app/callback?code=def50200...&state=RANDOM_STATE'}},
    {key: 'oauth-token', title: '2. Tukar code \u2192 token', method: 'POST', path: '/oauth/token', root: true, noAuth: true,
      note: 'Public client PKCE: tanpa <code>client_secret</code>. CSRF dikecualikan (bootstrap/app.php). Access token 15 hari, refresh 30 hari.',
      body: {grant_type: 'authorization_code', client_id: 'CLIENT_UUID', redirect_uri: 'https://app/callback', code_verifier: 'VERIFIER', code: 'CODE_DARI_CALLBACK'},
      example: {token_type: 'Bearer', expires_in: 1296000, access_token: 'eyJ0eXAiOiJKV1Qi...', refresh_token: 'def50200...'}},
    {key: 'oauth-refresh', title: '3. Refresh token', method: 'POST', path: '/oauth/token', root: true, noAuth: true,
      body: {grant_type: 'refresh_token', client_id: 'CLIENT_UUID', refresh_token: 'REFRESH_TOKEN', scope: ''},
      example: {token_type: 'Bearer', expires_in: 1296000, access_token: 'eyJ0eXAiOiJKV1Qi...', refresh_token: 'def50200...'}},
  ]};
}
function endpoints(r){
  if (r.auth) return authEndpoints();
  if (r.isStandard) return { '': r.actions.map(a => ({
      key: 'std-' + a.method + '-' + a.path.replace(/[\/{}\.]/g, '-'), title: toTitle(a.name), method: a.method, path: '/' + a.path, root: true, body: a.body, anyMethod: false,
      // anotasi params di docblock/komentar => tabel query params
      params: (a.params || []).length ? 'list' : undefined, paramSrc: {params: a.params || []},
      query: (a.params || []).includes('paginate') ? 'paginate=25&page=1' : undefined,
      example: a.response ?? '// tidak terdeteksi: definisikan return [...] atau response()->json([...])',
      description: a.description,
      note: Object.keys(a.rules).length ? `<table><tr><th>Field</th><th>Rules</th></tr>${Object.entries(a.rules).map(([k, v]) => `<tr><td><code>${esc(k)}</code></td><td>${esc(v)}</td></tr>`).join('')}</table>`
        : 'Rules tidak terdeteksi: definisikan <code>$rules = [...]</code> atau <code>->validate([...])</code>.'
  })) };
  const base = '/' + r.name, list = {data: [row(r)], total: 1, current_page: 1, per_page: 25, from: 1, to: 1, last_page: 1, has_next: false, prev: null, next: null, processed_time: 0.01};
  return {
    CRUD: [
      {key: 'list', title: 'List ' + r.name, method: 'GET', path: base, query: 'paginate=25&page=1', example: list, params: 'list'},
      {key: 'read', title: 'Read ' + r.name, method: 'GET', path: base + '/{id}', query: '', example: {data: row(r)}, params: 'read'},
      {key: 'create', title: 'Create ' + r.name, method: 'POST', path: base, body: body(r, r.createable), example: okMsg('Create')},
      {key: 'update', title: 'Update ' + r.name, method: 'PUT', path: base + '/{id}', body: body(r, r.updateable), example: okMsg('Update')},
      {key: 'patch', title: 'Patch ' + r.name, method: 'PATCH', path: base + '/{id}', body: body(r, r.patchable), example: r.patchable.length ? okMsg('Update') : {message: 'PATCH tidak diizinkan: no column available to be patched', errors: []},
        note: r.patchable.length ? 'Partial update. Hanya boleh kolom: <code>' + r.patchable.map(esc).join(', ') + '</code>. Kolom lain ditolak 422. Detail tidak boleh dikirim.'
          : 'No column available to be patched (enablePatchColumns kosong). Semua request PATCH ditolak 422.'},
      {key: 'delete', title: 'Delete ' + r.name, method: 'DELETE', path: base + '/{id}', example: okMsg('Delete')},
    ],
    // body dari $rules, contoh response dari $response / return di method action (dibaca ActionDoc, tanpa eksekusi)
    Actions: (r.actions || []).map(a => ({key: 'action-' + a.name, title: a.name, method: 'POST', path: base + '/' + a.name, body: a.body, anyMethod: true,
      description: a.description,
      example: a.response ?? '// tidak terdeteksi: definisikan $response = [...] atau return [...] di action' + a.name.charAt(0).toUpperCase() + a.name.slice(1) + '()',
      note: Object.keys(a.rules).length ? `<table><tr><th>Field</th><th>Rules</th></tr>${Object.entries(a.rules).map(([k, v]) => `<tr><td><code>${esc(k)}</code></td><td>${esc(v)}</td></tr>`).join('')}</table>`
        : 'Rules tidak terdeteksi: definisikan <code>$rules = [...]</code> / <code>Validator::make($x, [...])</code>.'})),
    // scope dipanggil lewat list (?scopes=nama); param dibaca dari request => contoh param masuk query string, bukan body
    Scopes: (r.scopes || []).map(s => ({key: 'scope-' + s.name, title: s.name, method: 'GET', path: base,
      query: new URLSearchParams({scopes: s.name, ...(s.body || {})}).toString(), example: list,
      description: s.description,
      note: Object.keys(s.rules || {}).length ? `<table><tr><th>Param</th><th>Rules</th></tr>${Object.entries(s.rules).map(([k, v]) => `<tr><td><code>${esc(k)}</code></td><td>${esc(v)}</td></tr>`).join('')}</table>`
        : 'Rules tidak terdeteksi: definisikan <code>$rules = [...]</code> / <code>Validator::make($x, [...])</code> di scope' + s.name.charAt(0).toUpperCase() + s.name.slice(1) + '().'})),
    'Public API': (r.publics || []).map(p => ({key: 'public-' + p.name, title: p.name, method: 'POST', path: '/public/' + r.name + '/' + p.name, root: true, noAuth: true, body: p.body, anyMethod: true,
      description: p.description,
      example: p.response ?? '// tidak terdeteksi: definisikan $response = [...] atau return [...] di public_' + p.name + '()',
      note: Object.keys(p.rules).length ? `<table><tr><th>Field</th><th>Rules</th></tr>${Object.entries(p.rules).map(([k, v]) => `<tr><td><code>${esc(k)}</code></td><td>${esc(v)}</td></tr>`).join('')}</table>`
        : 'Rules tidak terdeteksi: definisikan <code>$rules = [...]</code> / <code>Validator::make($x, [...])</code>.'})),
  };
}
// Katalog query param (dibaca di ApiFunc::getData/getById & ModelTrait). on: endpoint yg memakai; gated: hanya jika ada di allowedParams/allowedDangerousParams model.
const PARAMS = [
  ['paginate', '25', 'Jumlah data per halaman (default 25)', 'list'],
  ['page', '2', 'Nomor halaman (default 1)', 'list'],
  ['search', 'budi', 'Cari teks di kolom searchable', 'list'],
  ['searchfield', 'name,email', 'Batasi kolom yang dicari oleh search', 'list'],
  ['filter_{kolom}', 'filter_name=budi', 'Filter per kolom (pgsql: regex ~*, lainnya: LIKE)', 'list'],
  ['filter_operator', '=', 'Ganti operator untuk filter_*', 'list'],
  ['if_{kolom}', 'if_qty=>= 5', 'Operator: <code>= != <> > >= < <= ~*</code><br>Variasi: <code>>= 5</code> <code>ilike budi</code> <code>start PO</code> <code>not in a,b</code> <code>between 1,10</code> <code>is null</code>', 'list'],
  ['in_{kolom}', 'in_status=open,close', 'WHERE kolom IN (pisah koma)', 'list'],
  ['order_by', 'created_at', 'Kolom urutan (default id)', 'list'],
  ['order_type', 'ASC', 'ASC / DESC (default DESC)', 'list'],
  ['order_by_raw', 'this.name asc, this.id desc', 'ORDER BY mentah', 'list'],
  ['notin', 'id:1,2,3', 'Kecualikan nilai kolom (kolom:v1,v2)', 'list'],
  ['group_by', 'this.status', 'GROUP BY mentah', 'list'],
  ['simplest', 'true', 'Paginasi ringan tanpa total/last_page (read: tanpa join & scopes)', 'list read'],
  ['join', 'true', 'Join semua relasi parent (default false / $alwaysJoin model); selectfield/searchfield relasi (customer.name) auto-join', 'list read'],
  ['unjoin', 'company,party', 'Lepas join relasi tertentu', 'list'],
  ['selectfield', 'this.id,this.name', 'Pilih kolom yang dikembalikan', 'list read', 1],
  ['addselect', 'this.price*this.qty as total', 'Tambah kolom select mentah', 'list', 1],
  ['addjoin', 'other_table', 'Tambah join', 'list read', 1],
  ['where', "this.status='active'", 'WHERE mentah (berbahaya)', 'list', 1],
  ['transform', 'false', 'Lewati transformRowData model', 'list read'],
];
function paramsTable(r, on){
  // hanya param di allowedParams + allowedDangerousParams model (override CustomModel / default ModelTrait)
  const key = n => n.split('_{')[0].toLowerCase(); // filter_{kolom} -> filter
  const allowed = r.params.map(p => p.toLowerCase()), known = PARAMS.map(p => key(p[0]));
  const rows = PARAMS.filter(([n, , , o]) => o.includes(on) && allowed.includes(key(n)));
  if (on === 'list') allowed.filter(p => !known.includes(p)).forEach(p => rows.push([p, '', '-', on]));

  return `<details class="struct"><summary>Query params (${rows.length})</summary><table><tr><th></th><th>Param</th><th>Contoh</th><th>Keterangan</th></tr>${rows.map(([n, ex, d]) => {
    const pair = n.includes('_{') ? ex : n + '=' + ex; // filter_/if_/in_: contoh sudah key=value
    return `<tr><td><button class="ghost" title="Tambahkan ke query string" onclick='addParam(${JSON.stringify(pair).replace(/'/g, '&#39;')})'>+</button></td><td><code>${esc(n)}</code></td><td><code>${esc(pair)}</code></td><td>${esc(d).replace(/&lt;(\/?(?:br|code|b))&gt;/g, '<$1>')}</td></tr>`;
  }).join('')}</table></details>`;
}
function addParam(pair){
  const qEl = $('#query'), key = pair.split('=')[0], val = pair.substring(key.length + 1);
  if (!qEl) return;
  let qStr = qEl.value.trim();
  if (qStr.startsWith('{')) {
    try {
      let obj = JSON.parse(qStr);
      obj[key] = val;
      qEl.value = pretty(obj);
    } catch(e) {}
  } else {
    const kept = qStr.split('&').filter(p => p && p.split('=')[0] !== key);
    qEl.value = [...kept, pair].join('&');
  }
  snippet();
}
function addScope(scopeName){
  const qEl = $('#query');
  if (!qEl) return;
  let qStr = qEl.value.trim();
  if (qStr.startsWith('{')) {
    try {
      let obj = JSON.parse(qStr);
      let cur = (obj.scopes || '').split(',').map(s => s.trim()).filter(Boolean);
      if (!cur.includes(scopeName)) cur.push(scopeName);
      obj.scopes = cur.join(',');
      qEl.value = pretty(obj);
    } catch(err) {
      alert('Format JSON pada Query string tidak valid');
    }
  } else {
    let params = new URLSearchParams(qStr);
    let cur = (params.get('scopes') || '').split(',').map(s => s.trim()).filter(Boolean);
    if (!cur.includes(scopeName)) cur.push(scopeName);
    params.set('scopes', cur.join(','));
    qEl.value = params.toString();
  }
  snippet();
}
// State sidebar (resource terbuka + endpoint aktif) disimpan di localStorage agar bertahan saat refresh.
const opened = new Set(JSON.parse(localStorage.docsOpen || '[]'));
function toggleRes(el){
  if ($('#q').value) return; // buka/tutup akibat pencarian tidak disimpan
  el.open ? opened.add(el.dataset.r) : opened.delete(el.dataset.r);
  localStorage.docsOpen = JSON.stringify([...opened]);
}
let current = null;
let activeSection = 'sidebar';

$('aside').addEventListener('pointerdown', e => {
  activeSection = 'sidebar';
  if (e.target.tagName !== 'INPUT') {
    const active = $('#nav .ep.on') || $('#nav .ep');
    if (active && document.activeElement !== $('#q')) {
      active.focus({ preventScroll: true });
    }
  }
});
$('aside').addEventListener('focusin', () => activeSection = 'sidebar');
$('#main').addEventListener('pointerdown', () => activeSection = 'main');
$('#main').addEventListener('focusin', () => activeSection = 'main');
$('header').addEventListener('pointerdown', () => activeSection = 'header');
$('header').addEventListener('focusin', () => activeSection = 'header');

window.addEventListener('keydown', e => {
  if (['ArrowUp', 'ArrowDown'].includes(e.key)) {
    const tag = document.activeElement?.tagName;
    const isEditable = tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT';
    if (isEditable && document.activeElement !== $('#q')) return;

    if (document.activeElement === $('#q')) {
      if (e.key !== 'ArrowDown') return;
      $('#q').blur();
    }

    if (activeSection === 'main') return;

    e.preventDefault();
    e.stopPropagation();

    const eps = Array.from(document.querySelectorAll('#nav .ep'));
    if (!eps.length) return;

    let idx = eps.findIndex(el => el.classList.contains('on'));
    if (idx === -1) {
      idx = 0;
    } else if (e.key === 'ArrowDown') {
      idx = Math.min(idx + 1, eps.length - 1);
    } else if (e.key === 'ArrowUp') {
      idx = Math.max(idx - 1, 0);
    }

    const target = eps[idx];
    if (target) {
      target.click();
    }
  } else if (e.key === 'Enter' && document.activeElement && document.activeElement.classList.contains('ep')) {
    document.activeElement.click();
  }
}, { capture: true });

function renderNav(){
  const q = $('#q').value.toLowerCase();
  $('#nav').innerHTML = SPEC.resources.map((r, i) => {
    const title = resTitle(r);
    const groups = Object.entries(endpoints(r)).map(([g, eps]) => {
      const items = eps.filter(e => !q || (title + ' ' + e.title + ' ' + e.path + ' ' + (e.description || '')).toLowerCase().includes(q));
      return items.length ? (g && g !== 'Standard API' ? `<div class="grp">${g}</div>` : '') + items.map(e =>
        `<div class="ep ${current === r.name + e.key ? 'on' : ''}" tabindex="0" onclick="show(${i},'${g}','${e.key}')" ${e.description ? `title="${esc(e.description)}"` : ''}><span class="m ${e.method}">${e.method}</span>${esc(e.title)}</div>`).join('') : '';
    }).join('');
    return groups ? `<details data-r="${esc(r.name)}" ontoggle="toggleRes(this)" ${q || opened.has(r.name) ? 'open' : ''}><summary>${esc(title)}</summary>${groups}</details>` : '';
  }).join('') || '<p class="muted">Tidak ada resource. Isi config/project.php → models_auto_generated.</p>';

  const activeEp = $('#nav .ep.on');
  if (activeEp && activeSection === 'sidebar' && document.activeElement !== $('#q')) {
    activeEp.focus({ preventScroll: true });
    activeEp.scrollIntoView({ block: 'nearest' });
  }
}
function show(i, g, key){
  const r = SPEC.resources[i], e = endpoints(r)[g].find(x => x.key === key);
  opened.add(r.name);
  localStorage.docsOpen = JSON.stringify([...opened]);
  current = r.name + key; renderNav();
  localStorage.docsCurrent = JSON.stringify([r.name, g, key]);
  const hasId = e.path.includes('{id}'), hasBody = e.method !== 'GET' || e.anyMethod;
  const cols = g === 'Actions' || !r.columns.length ? '' : `<table><tr><th>Kolom</th><th>Tipe</th><th>Nullable</th><th>Required</th></tr>${r.columns.map(c =>
      `<tr><td>${esc(c.name)}</td><td>${esc(c.type)}</td><td>${c.nullable ? '✓' : ''}</td><td>${r.required.includes(c.name) ? '✓' : ''}</td></tr>`).join('')}</table>`;
  const title = resTitle(r);
  const grpLabel = g && g !== 'CRUD' && g !== 'Standard API' ? ' / ' + g : '';
  $('#main').innerHTML = `
    <h2>${esc(e.title)} <small class="muted">· ${esc(title)}${grpLabel}</small></h2>
    ${e.description ? `<p style="margin:-4px 0 12px 0; font-size:13px; color:#a3b8cc;">${esc(e.description)}</p>` : ''}
    <div class="path"><span class="m ${e.method}" id="mb">${e.method}</span> ${e.root ? '' : '/' + esc(SPEC.prefix)}${esc(e.path)}</div>
    ${r.details.length ? `<div class="muted">Details: ${r.details.map(esc).join(', ')}</div>` : ''}
    ${e.params ? paramsTable(e.paramSrc || r, e.params) : ''}
    ${e.note ? `<div class="muted">${e.note}</div>` : ''}
    <div class="cols"><div>
      ${e.anyMethod ? `<label>Method</label><select class="in" id="method">${['POST','GET'].map(m => `<option>${m}</option>`).join('')}</select>` : ''}
      ${hasId ? '<label>id</label><input class="in" id="id" value="1">' : ''}
      ${e.query !== undefined || e.method === 'GET' ? (() => {
        let defaultQ = e.query || '';
        if (typeof defaultQ === 'string' && defaultQ.includes('=')) {
          try { defaultQ = pretty(Object.fromEntries(new URLSearchParams(defaultQ))); } catch(e){}
        } else if (!defaultQ) {
          defaultQ = '{\n  \n}';
        }
        const scopesBox = (r.scopes && r.scopes.length) ? `
          <div style="margin:10px 0 6px 0;background:#0f172a;border:1px solid #1e293b;border-radius:6px;padding:8px 12px;">
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px;">
              <span style="font-weight:600;font-size:12px;color:#94a3b8;text-transform:uppercase;letter-spacing:0.5px;">Available Scopes (${r.scopes.length})</span>
              <span class="muted" style="font-size:11px;">Klik + untuk tambah ke query</span>
            </div>
            <div style="display:flex;flex-direction:column;gap:4px;">
              ${r.scopes.map(s => {
                const name = typeof s === 'string' ? s : s.name;
                const desc = typeof s === 'string' ? '' : (s.description || '');
                return `<div style="display:flex;align-items:baseline;gap:8px;font-size:12.5px;">
                  <button class="ghost" style="padding:0 6px;font-size:11px;line-height:18px;" title="Tambahkan scope ke query string" onclick="addScope('${esc(name)}')">+</button>
                  <code>${esc(name)}</code>
                  ${desc ? `<span class="muted" style="font-size:12px;">— ${esc(desc)}</span>` : ''}
                </div>`;
              }).join('')}
            </div>
          </div>` : '';
        return `${scopesBox}<label>Query string (JSON format)</label><div class="ed"><pre id="qhl"></pre><textarea class="in" id="query" wrap="off" spellcheck="false" onscroll="$('#qhl').scrollTop=this.scrollTop;$('#qhl').scrollLeft=this.scrollLeft">${esc(defaultQ)}</textarea></div>`;
      })() : ''}
      ${hasBody ? `<label>Body (JSON)</label><div class="ed"><pre id="bodyhl"></pre><textarea class="in" id="body" wrap="off" spellcheck="false" onscroll="$('#bodyhl').scrollTop=this.scrollTop;$('#bodyhl').scrollLeft=this.scrollLeft">${esc(pretty(e.body || {}))}</textarea></div>` : ''}
      <p><button onclick="send()">Kirim request</button> <span id="status"></span></p>
      <label>Response</label><pre id="resp" class="muted">-</pre>
    </div><div>
      <label>Contoh response</label><pre>${hl(typeof e.example === 'string' ? e.example : pretty(e.example))}</pre>
      <label>fetch (JS)</label><pre id="snip"></pre>
    </div></div>
    ${cols ? `<details class="struct"><summary>Struktur tabel (${r.columns.length} kolom)</summary>${cols}</details>` : ''}
`;

  current_ep = e;
  const saved = JSON.parse(localStorage['docsResp:' + current] || 'null'); // response terakhir endpoint ini
  if (saved) { $('#status').innerHTML = saved.status + ' · ' + esc(saved.at); $('#resp').innerHTML = hl(saved.out); $('#resp').className = ''; }
  document.querySelectorAll('#main .in').forEach(el => el.oninput = el.onchange = snippet);
  snippet();
}
let current_ep = null, lastCode = '';
function req(){
  const e = current_ep, v = id => document.getElementById(id)?.value;
  const method = v('method') || e.method;
  let q = v('query') || '';
  if (q.trim().startsWith('{')) {
    try { q = new URLSearchParams(JSON.parse(q)).toString(); } catch(err) {}
  }
  const url = (e.root ? SPEC.baseUrl : API) + e.path.replace('{id}', encodeURIComponent(v('id') || '')) + (q ? '?' + q : '');
  return {method, url, body: method !== 'GET' && v('body') !== undefined ? v('body') : null};
}
function snippet(){
  const bodyEl = $('#body'), qEl = $('#query');
  if (bodyEl) $('#bodyhl').innerHTML = hl(bodyEl.value) + '\n';
  if (qEl) $('#qhl').innerHTML = hl(qEl.value) + '\n';
  const {method, url, body} = req();
  $('#mb').textContent = method; $('#mb').className = 'm ' + method;
  let b = '';
  if (body !== null) { try { b = `,\n  body: JSON.stringify(${pretty(JSON.parse(body || '{}')).replace(/\n/g, '\n  ')})`; } catch { b = ',\n  body: /* JSON tidak valid */ null'; } }
  const code = `const res = await fetch('${url}', {\n  method: '${method}',\n  headers: {\n    'Content-Type': 'application/json',\n    'Accept': 'application/json'${current_ep.noAuth ? '' : ",\n    'Authorization': 'Bearer YOUR_TOKEN'"}\n  }${b}\n});\nconst data = await res.json();`;
  lastCode = code;
  $('#snip').innerHTML = `<button class="copy ghost" onclick="copySnip(this)">copy</button>` + hl(code);
}
function copySnip(btn){
  navigator.clipboard.writeText(lastCode).then(() => { btn.textContent = 'copied'; setTimeout(() => btn.textContent = 'copy', 1200); });
}
async function send(){
  const {method, url, body} = req(), t0 = performance.now();
  const headers = {'Content-Type': 'application/json', 'Accept': 'application/json'};
  if (tokenEl.value.trim()) headers.Authorization = tokenEl.value.trim();
  $('#status').textContent = '...';
  try {
    const res = await fetch(url, {method, headers, body: body || undefined});
    const text = await res.text();
    let out; try { out = pretty(JSON.parse(text)); } catch { out = text; }
    $('#status').innerHTML = `<span class="st ${res.ok ? 'ok' : 'err'}">${res.status}</span> · ${Math.round(performance.now() - t0)} ms`;
    $('#resp').innerHTML = hl(out); $('#resp').className = '';
    // ponytail: simpan per endpoint, potong 100KB agar kuota localStorage (~5MB) aman
    try { localStorage['docsResp:' + current] = JSON.stringify({status: $('#status').innerHTML, out: out.length > 1e5 ? out.slice(0, 1e5) + '\n… (dipotong)' : out, at: new Date().toLocaleString()}); } catch {}
    if (['login', 'oauth-token', 'oauth-refresh'].includes(current_ep.key) && res.ok) setToken(JSON.parse(text).access_token); // auto-isi kotak Authorization
  } catch (err) { $('#status').innerHTML = `<span class="st err">${esc(err.message)}</span>`; }
}
async function login(){
  const email = prompt('Email'); if (!email) return;
  const password = prompt('Password'); if (!password) return;
  const res = await fetch(SPEC.baseUrl + '/login', {method: 'POST', headers: {'Content-Type': 'application/json', 'Accept': 'application/json'}, body: JSON.stringify({email, password})});
  const d = await res.json().catch(() => ({}));
  if (!d.access_token) return alert('Login gagal: ' + (d.message || res.status));
  setToken(d.access_token);
}
// Sidebar resizer: geser drag-handle, simpan lebar di localStorage. Double-click reset 270px.
const drag = $('#drag');
if (drag) {
  drag.onpointerdown = e => {
    e.preventDefault();
    document.body.classList.add('resizing');
    const move = ev => {
      const w = Math.max(180, Math.min(ev.clientX, window.innerWidth - 300));
      document.documentElement.style.setProperty('--side-w', w + 'px');
    };
    const up = () => {
      document.body.classList.remove('resizing');
      window.removeEventListener('pointermove', move);
      window.removeEventListener('pointerup', up);
      window.removeEventListener('pointercancel', up);
      localStorage.docsSideW = document.documentElement.style.getPropertyValue('--side-w');
    };
    window.addEventListener('pointermove', move);
    window.addEventListener('pointerup', up);
    window.addEventListener('pointercancel', up);
  };
  drag.ondblclick = () => {
    document.documentElement.style.setProperty('--side-w', '270px');
    localStorage.docsSideW = '270px';
  };
}
renderNav();
// Pulihkan endpoint terakhir setelah refresh.
try {
  const [name, g, key] = JSON.parse(localStorage.docsCurrent || '[]'), i = SPEC.resources.findIndex(r => r.name === name);
  if (i >= 0 && endpoints(SPEC.resources[i])[g]?.some(e => e.key === key)) show(i, g, key);
} catch {}
</script>
</body>
</html>