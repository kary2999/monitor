/**
 * 现货深度铺单配置 — 前端逻辑（提示文案、表单标签、枚举说明主要改本文件即可）
 * 依赖 mm.php 内联的 window.MM_CONFIG
 */
var MM_CFG = typeof window !== 'undefined' && window.MM_CONFIG ? window.MM_CONFIG : {};
var MM_API = MM_CFG.apiUrl || 'mm_api.php';
var EXCHANGE_PRICE_LIST = MM_CFG.exchangePriceList || 'https://app.nn88zl.com/spot/read/debug/exchangePriceList';
var DEPTH_OUR = MM_CFG.depthOurPrefix || (MM_API + '?proxy=depth&symbol_id=');
var BN_PROXY = MM_CFG.bnProxy || 'index.php?proxy=bn_depth&symbol=';
var BN_DEPTH_REST_LIMIT = 5000;
/** WS 增量推盘后防抖刷新 UI（避免每帧拉铺单 depth） */
var BN_WS_UI_DEBOUNCE_MS = 500;
/** 铺单 depth 解析档位数上限，须 ≥ 币安档位数，否则远价区间会误显示 0 */
var OUR_DEPTH_BOOK_ROW_LIMIT = 5000;

function depthOurUrlFromApiBase(apiBase) {
  var s = String(apiBase || '').trim();
  if (!s) return 'mm_api.php?proxy=depth&symbol_id=';
  return s + (s.indexOf('?') >= 0 ? '&' : '?') + 'proxy=depth&symbol_id=';
}

/** 从 localStorage 覆盖接口地址（换环境） */
function loadMmEndpointOverridesFromStorage() {
  var def = typeof window !== 'undefined' && window.MM_CONFIG ? window.MM_CONFIG : {};
  try {
    var a = localStorage.getItem('mm_cfg_mm_api');
    if (a && String(a).trim()) {
      MM_API = String(a).trim();
      DEPTH_OUR = depthOurUrlFromApiBase(MM_API);
    } else {
      MM_API = def.apiUrl || 'mm_api.php';
      DEPTH_OUR = def.depthOurPrefix || depthOurUrlFromApiBase(MM_API);
    }
    var e = localStorage.getItem('mm_cfg_exchange_price_list');
    if (e && String(e).trim()) EXCHANGE_PRICE_LIST = String(e).trim();
    else EXCHANGE_PRICE_LIST = def.exchangePriceList || EXCHANGE_PRICE_LIST;
  } catch (err) { void err; }
}

loadMmEndpointOverridesFromStorage();

/** 侧栏输入非空则覆盖；否则用 localStorage / MM_CONFIG 默认（nn88zl） */
function getExchangePriceListUrl() {
  try {
    var el = document.getElementById('cfgExchangePriceList');
    if (el && String(el.value).trim()) return String(el.value).trim();
  } catch (e) { void e; }
  return EXCHANGE_PRICE_LIST;
}

/** 与对标价一致：侧栏有输入则立即用于请求（不必先点保存）。无 DOM 时用已加载的 MM_API。 */
function getEffectiveMmApi() {
  try {
    var el = document.getElementById('cfgMmApi');
    if (el && String(el.value).trim()) return String(el.value).trim();
  } catch (e) { void e; }
  return MM_API;
}

/** Axon 铺单 depth：由 mm_api 基址拼 ?proxy=depth&symbol_id=（与 exchangePriceList 无关） */
function getEffectiveDepthOur() {
  return depthOurUrlFromApiBase(getEffectiveMmApi());
}

/** 币安深度 URL：走同源 PHP 代理避免 CORS */
function buildBnDepthUrl(symbol) {
  return BN_PROXY + encodeURIComponent(symbol);
}

/** POST 到 mm_api 时用，去掉已有 query */
function mmApiBasePathOnly() {
  var s = getEffectiveMmApi();
  var q = s.indexOf('?');
  return (q >= 0 ? s.slice(0, q) : s) || 'mm_api.php';
}

function mergeMmEndpointsFromServer() {
  var base = mmApiBasePathOnly();
  fetch(base + '?mm_meta=endpoints', { cache: 'no-store' })
    .then(function(r) { return r.json(); })
    .then(function(j) {
      if (!j || !j.ok || !j.endpoints) return;
      var ep = j.endpoints;
      var dEl = document.getElementById('cfgDepthUpstream');
      var eEl = document.getElementById('cfgExchangePriceList');
      if (dEl && !String(dEl.value).trim() && ep.depth_upstream) dEl.value = String(ep.depth_upstream);
      if (eEl && !String(eEl.value).trim() && ep.exchange_price_list) eEl.value = String(ep.exchange_price_list);
    })
    .catch(function() { /* 忽略 */ });
}

function initMmEndpointSidebarForm() {
  var i1 = document.getElementById('cfgMmApi');
  var i2 = document.getElementById('cfgExchangePriceList');
  var i4 = document.getElementById('cfgDepthUpstream');
  if (i1) i1.value = MM_API;
  if (i2) {
    try {
      var epSaved = localStorage.getItem('mm_cfg_exchange_price_list');
      var defEp = (window.MM_CONFIG && window.MM_CONFIG.exchangePriceList) || '';
      i2.value = epSaved && String(epSaved).trim() ? String(epSaved).trim() : String(defEp || '').trim();
    } catch (e2) { i2.value = ''; }
  }
  if (i4) {
    try {
      var ds = localStorage.getItem('mm_cfg_depth_upstream');
      var defD = (window.MM_CONFIG && window.MM_CONFIG.depthUpstream) || '';
      i4.value = ds && String(ds).trim() ? String(ds).trim() : String(defD || '').trim();
    } catch (e4) { i4.value = ''; }
  }
  setTimeout(mergeMmEndpointsFromServer, 0);
}

async function saveMmEndpointConfig() {
  var i1 = document.getElementById('cfgMmApi');
  var i2 = document.getElementById('cfgExchangePriceList');
  var i4 = document.getElementById('cfgDepthUpstream');
  if (i1 && String(i1.value).trim()) localStorage.setItem('mm_cfg_mm_api', String(i1.value).trim());
  else localStorage.removeItem('mm_cfg_mm_api');
  if (i2 && String(i2.value).trim()) localStorage.setItem('mm_cfg_exchange_price_list', String(i2.value).trim());
  else localStorage.removeItem('mm_cfg_exchange_price_list');
  if (i4 && String(i4.value).trim()) localStorage.setItem('mm_cfg_depth_upstream', String(i4.value).trim());
  else localStorage.removeItem('mm_cfg_depth_upstream');
  loadMmEndpointOverridesFromStorage();
  initMmEndpointSidebarForm();
  var apiPost = i1 && String(i1.value).trim() ? String(i1.value).trim().split('?')[0] : MM_API.split('?')[0];
  try {
    var fd = new FormData();
    fd.append('action', 'save_mm_endpoints');
    fd.append('depth_upstream', i4 && i4.value ? String(i4.value).trim() : '');
    fd.append('exchange_price_list', i2 && i2.value ? String(i2.value).trim() : '');
    var pr = await fetch(apiPost, { method: 'POST', body: fd });
    var raw = await pr.text();
    var pj;
    try {
      pj = JSON.parse(raw);
    } catch (parseErr) {
      var hint = raw.replace(/\s+/g, ' ').trim().slice(0, 200);
      toast('⚠️ 服务端返回非 JSON（多为 PHP 告警或权限错误）：' + (hint || '(空响应)') + ' — 请给 ' + apiPost + ' 同目录下 data/ 写权限或设 MM_ENDPOINTS_FILE（浏览器本地仍已保存）');
      return;
    }
    if (!pj || !pj.ok) {
      toast('⚠️ 服务端未写入中转地址：' + (pj && pj.error ? pj.error : '未知错误') + '（浏览器本地仍已保存）');
      return;
    }
  } catch (e) {
    toast('⚠️ 同步服务端失败：' + (e.message || e) + '（浏览器本地仍已保存）');
    return;
  }
  toast('✅ 接口已保存：本地 + 服务端中转地址已更新');
}

/**
 * 与 FastAdmin 列表类似的字段枚举（searchList / formatter 可参考）
 * 说明：本页侧栏「运行中」仍按 status==1；若库内与后台一致为 1/2/3，可后续改 filter 与展示
 */
var MM_FIELD_ENUMS = {
  status_fastadmin: { 1: '正常【1】', 2: '暂停【2】', 3: '暂停且撤单【3】' },
  hedge_mode: { 0: '非对冲（自主）【0】', 1: '对冲【1】' },
  depth_optimization: { 0: '关闭【0】', 1: '激活深度系数【1】', 2: '激活限价优化方案【2】', 3: '激活快速消费【3】' },
  strategy: { 1: '平均【1】', 2: '最优【2】', 3: '最差【3】' },
  benchmark_type: { 6: '对标系数价缓存【6】', 1: '对标系数价【1】', 2: '标记价格【2】', 3: '指数价格【3】', 4: '盘口价【4】', 5: '最新价【5】' },
  is_knock: { 0: '关闭', 1: '开启' }
};

/** 策略弹窗：枚举/小整型字段用下拉，order 为选项顺序 */
var STRATEGY_FORM_ENUM_SELECT = {
  hedge_mode: { key: 'hedge_mode', order: ['0', '1'] },
  depth_optimization: { key: 'depth_optimization', order: ['0', '1', '2', '3'] },
  strategy: { key: 'strategy', order: ['1', '2', '3'] },
  benchmark_type: { key: 'benchmark_type', order: ['6', '1', '2', '3', '4', '5'] }
};

/** 常用 UI 文案（随意改） */
var MM_TEXT = {
  toastSaved: '✅ 已保存',
  toastUpdated: '✅ 已更新',
  toastBoxSaved: '✅ Box 已保存',
  toastStrategySaved: '✅ 策略参数已保存',
  toastBoxNotFound: '未找到 Box',
  strategyFormHint: '运行开关 status、敲单 is_knock 请在详情页顶部快捷开关修改，此处不重复。其余为库内原始值；策略/对标等为数字代码。',
  paramsFoot: '除 status / is_knock（见上方快捷开关）、Box 开关（见表格列）外，其余字段在弹窗中编辑保存。',
  knockJsonInvalidPrefix: '❌ knock_data JSON 无效: '
};

var D = {lists:[], boxes:{}};
var curPid = null;
var curFilter = 'all';
var epListCache = null;
var depthPollTimer = null;
/** 手动「±10% 深度偏离」检测结果 pid → { rMin, goal, state }，仅按钮触发写入，无自动全量 */
var _depthDevByPid = {};
var _depthScanRunning = false;
/** 深度偏离（手动检测）：对标币安目标占比 %，与详情页「深度目标」独立 */
var DEPTH_DEV_BN_TARGET_KEY = 'mmDepthDevBnTargetPct';

function getDepthDevBnTargetPct() {
  var el = document.getElementById('depthDevBnTargetPct');
  if (el) {
    var n = parseFloat(el.value);
    if (isFinite(n)) return Math.max(0, Math.min(100, n));
  }
  var s = sessionStorage.getItem(DEPTH_DEV_BN_TARGET_KEY);
  var n2 = parseFloat(s != null ? s : '30');
  return isFinite(n2) ? Math.max(0, Math.min(100, n2)) : 30;
}

function onDepthDevBnTargetInput() {
  var el = document.getElementById('depthDevBnTargetPct');
  if (!el) return;
  var n = parseFloat(el.value);
  if (isFinite(n)) sessionStorage.setItem(DEPTH_DEV_BN_TARGET_KEY, String(Math.max(0, Math.min(100, n))));
}

function syncDepthDevBnTargetInput() {
  var el = document.getElementById('depthDevBnTargetPct');
  if (!el) return;
  var s = sessionStorage.getItem(DEPTH_DEV_BN_TARGET_KEY);
  if (s != null && s !== '') {
    var n = parseFloat(s);
    if (isFinite(n)) el.value = String(Math.max(0, Math.min(100, n)));
  }
}
var bnWs = null;
var bnWsDebounce = null;
var bnWsUiDebounce = null;
/**
 * 币安本地订单簿：首次 REST /api/v3/depth limit=5000 快照 + 官方流程合并 WS buffer，
 * 之后仅应用 depthUpdate，不再每次依赖 REST（REST 不可用时只要快照能通一次即可由 WS 续步）。
 */
var bnBookState = {
  sym: '',
  bids: null,
  asks: null,
  lastUpdateId: 0,
  ready: false,
  bootstrapping: false,
  buffer: [],
  wsSymLower: ''
};
/** 避免每次 renderDetail 都 stopDepthLive，否则本地币安簿会被清空 */
var _depthPanelCtx = { pid: null, symbolKey: null };
var _lastOurDepthStats = {};
var DEPTH_COMPARE_REF_KEY = 'mmDepthCompareRefPrice';
/** 曲线图横轴：以「对比参考价」为中心对称 ± 该百分比（5–80，默认 5） */
var DEPTH_COMPARE_SPAN_KEY = 'mmDepthCompareSpanPct';
var DEPTH_COMPARE_SPAN_DEF = 5;
var DEPTH_COMPARE_SPAN_MIN = 5;
var DEPTH_COMPARE_SPAN_MAX = 80;
/** 详情深度面板内「我方订单簿」展示名 */
var MM_BRAND_OUR = 'Axon';

var LIST_LABELS = {
  pid:'PID', symbol_id:'交易对ID', symbol:'交易对代码', show_name:'展示名称', status:'开关(0关1开)',
  maker_tag:'账户标记', api_agent_host:'API代理地址',
  unilateral_limit:'敞单限额', hedge_mode:'对冲模式',
  depth_optimization:'深度优化', show_name:'展示名称',
  benchmark_exchange:'对标交易所', strategy:'策略',
  benchmark_type:'对标方式', trading_gap:'Gap%',
  contract_ratio:'合约系数', is_knock:'敲单',
  knock_data:'敲单配置', not_hedge_number:'不对冲笔数',
  paving_ratio:'Axon比', price_step:'步长',
  price_precision:'价格精度', number_precision:'数量精度'
};
var BOX_LABELS = {
  box_id:'BoxID', pid:'PID', direction:'方向', dom:'层',
  trust_num:'委笔数', price_float:'价格区间',
  number_float:'固量区间', change_trust_num:'变笔数',
  change_number_float:'变量区间', change_survival_time:'过期时间',
  status:'开关'
};
var STRATEGY_MAP = {1:'平均', 2:'最优', 3:'最差'};
var BENCH_TYPE_MAP = {0:'对标系数价', 1:'对标系数价(1)', 2:'对标价格'};

function label(map, key) { return map[key] || key; }
function esc(s) { var d=document.createElement('div');d.textContent=s;return d.innerHTML; }
function escAttr(s) {
  return String(s === undefined || s === null ? '' : s).replace(/&/g,'&amp;').replace(/"/g,'&quot;').replace(/</g,'&lt;');
}

var STRATEGY_FORM_FIELDS = [
  ['symbol_id','交易对ID symbol_id','number'],
  ['symbol','交易对代码 symbol','text'],
  ['show_name','展示名称','text'],
  ['maker_tag','账户标记 maker_tag','text'],
  ['api_agent_host','API 代理地址','text'],
  ['unilateral_limit','敞单限额','text'],
  ['hedge_mode','对冲 hedge_mode','number'],
  ['depth_optimization','深度优化 depth_optimization（0~3）','number'],
  ['benchmark_exchange','对标交易所','text'],
  ['strategy','策略 strategy','number'],
  ['benchmark_type','对标方式 benchmark_type','number'],
  ['trading_gap','Gap% trading_gap','number'],
  ['contract_ratio','合约系数','number'],
  ['not_hedge_number','不对冲笔数','number'],
  ['paving_ratio','Axon比','text'],
  ['price_step','步长','text'],
  ['price_precision','价格精度','number'],
  ['number_precision','数量精度','number'],
];

function getBoxById(boxId) {
  var boxes = D.boxes[curPid] || [];
  for (var i = 0; i < boxes.length; i++) {
    if (String(boxes[i].box_id) === String(boxId)) return boxes[i];
  }
  return null;
}

/** 同层买卖相邻：先按 dom 升序，再买(1)在前、卖(-1)在后 */
function sortBoxesForDisplay(boxes) {
  return (boxes || []).slice().sort(function(a, b) {
    var da = parseInt(String(a.dom), 10);
    var db = parseInt(String(b.dom), 10);
    if (isNaN(da)) da = 0;
    if (isNaN(db)) db = 0;
    if (da !== db) return da - db;
    var ba = parseInt(String(a.direction), 10);
    var bb = parseInt(String(b.direction), 10);
    if (ba === bb) return 0;
    if (ba === 1) return -1;
    if (bb === 1) return 1;
    return ba - bb;
  });
}

async function loadData() {
  stopDepthLive();
  try {
    try { await fetchExchangePriceList(); } catch(x) { epListCache = null; }
    var fd = new FormData(); fd.append('action','load');
    var r = await fetch(getEffectiveMmApi(),{method:'POST',body:fd}).then(function(r){return r.json();});
    if (!r.ok) throw new Error(r.error);
    D = {lists:r.lists, boxes:r.boxes};
    if (!curPid && D.lists.length) curPid = D.lists[0].pid;
    syncDepthDevBnTargetInput();
    renderList();
    renderDetail();
  } catch(e) {
    document.getElementById('detail').innerHTML = '<div class="empty">❌ '+esc(e.message)+'</div>';
  }
}

function getFiltered() {
  var q = (document.getElementById('searchInput').value||'').toLowerCase();
  return D.lists.filter(function(item) {
    if (curFilter === 'on' && item.status != 1) return false;
    if (curFilter === 'off' && item.status == 1) return false;
    if (!q) return true;
    var sym = (item.symbol||'').toLowerCase();
    var name = (item.show_name||'').toLowerCase();
    var tag = (item.maker_tag||'').toLowerCase();
    return sym.indexOf(q) !== -1 || name.indexOf(q) !== -1 || tag.indexOf(q) !== -1 || String(item.pid).indexOf(q) !== -1 || String(item.symbol_id).indexOf(q) !== -1;
  });
}

function renderList() {
  var items = getFiltered();
  var onCnt = D.lists.filter(function(x){return x.status==1;}).length;
  var offCnt = D.lists.length - onCnt;
  document.getElementById('sidebarCount').textContent = '显示 '+items.length+' / '+D.lists.length+' 个策略 · 运行 '+onCnt+' · 关闭 '+offCnt;

  var html = '';
  items.forEach(function(item) {
    var sym = (item.symbol||'').toUpperCase().replace('_','/');
    var isOn = item.status == 1;
    var isActive = item.pid == curPid;
    var name = item.show_name || sym;
    var boxCnt = (D.boxes[item.pid] || []).length;
    var scan = _depthDevByPid[item.pid];
    var devCls = '';
    if (scan) {
      if (scan.state === 'bad') devCls = ' pid-depth-bad';
      else if (scan.state === 'ok') devCls = ' pid-depth-ok';
      else if (scan.state === 'err' || scan.state === 'na') devCls = ' pid-depth-warn';
    }
    html += '<div class="pid-item'+(isActive?' active':'')+(isOn?'':' off')+devCls+'" onclick="selectPid('+item.pid+')">';
    html += '<span class="dot '+(isOn?'on':'off')+'"></span>';
    html += '<div class="item-info">';
    html += '<div class="item-top"><span class="item-sym">'+esc(name)+'</span><span class="item-pid">#'+item.pid+'</span></div>';
    html += '<div class="item-meta">'+esc(sym)+' · '+boxCnt+'层 · '+(item.hedge_mode==1?'对冲':'自主')+'</div>';
    if (scan && scan.rMin != null && isFinite(scan.rMin)) {
      var bc = scan.state === 'bad' ? 'depth-pct-bad' : (scan.state === 'ok' ? 'depth-pct-ok' : 'depth-pct-unk');
      var tgt = scan.targetBnPct != null ? scan.targetBnPct : getDepthDevBnTargetPct();
      var dev = Math.abs(scan.rMin - tgt);
      var tip = '±10% 价格带内：' + MM_BRAND_OUR + ' 相对币安 ' + scan.rMin.toFixed(1) + '%（买卖取较小侧）。目标 ' + tgt + '%。偏差 ' + dev.toFixed(1) + ' 个百分点；超过 10 标红。';
      html += '<div class="item-depth-line"><span class="depth-pct-badge '+bc+'" title="'+escAttr(tip)+'">对币安 '+scan.rMin.toFixed(1)+'%</span></div>';
    } else if (scan && (scan.state === 'err' || scan.state === 'na')) {
      var errTip = scan.err ? String(scan.err) : '±10% 价带内无法计算占比（检查 ' + MM_BRAND_OUR + ' depth、Binance 代理）';
      html += '<div class="item-depth-line"><span class="depth-pct-badge depth-pct-unk" title="'+escAttr(errTip)+'">对币安 —</span></div>';
    }
    html += '</div></div>';
  });
  document.getElementById('sidebarList').innerHTML = html || '<div style="padding:20px;text-align:center;color:var(--text3)">无匹配结果</div>';
}

function setFilter(f) {
  curFilter = f;
  document.querySelectorAll('.sf-btn').forEach(function(el){el.classList.remove('active');});
  document.getElementById(f==='on'?'sfOn':f==='off'?'sfOff':'sfAll').classList.add('active');
  renderList();
}

function selectPid(pid) {
  stopDepthLive();
  curPid = pid;
  renderList();
  renderDetail();
  if (window.innerWidth <= 768) document.getElementById('detail').scrollIntoView({behavior:'smooth'});
}

function bnBookInvalidate() {
  bnBookState.ready = false;
  bnBookState.bids = null;
  bnBookState.asks = null;
  bnBookState.lastUpdateId = 0;
  bnBookState.bootstrapping = false;
  bnBookState.buffer = [];
  bnBookState.sym = '';
}

function stopDepthLive() {
  if (depthPollTimer) { clearInterval(depthPollTimer); depthPollTimer = null; }
  if (bnWsDebounce) { clearTimeout(bnWsDebounce); bnWsDebounce = null; }
  if (bnWsUiDebounce) { clearTimeout(bnWsUiDebounce); bnWsUiDebounce = null; }
  if (bnWs) { try { bnWs.close(); } catch(e) {} bnWs = null; }
  bnBookState.wsSymLower = '';
  bnBookInvalidate();
  _depthPanelCtx.pid = null;
  _depthPanelCtx.symbolKey = null;
  var d = document.getElementById('wsStatus');
  if (d) { d.className = 'ws-dot'; d.title = ''; }
}

function getItem(pid) {
  for (var i=0; i<D.lists.length; i++) { if (D.lists[i].pid == pid) return D.lists[i]; }
  return null;
}

function fmtDisplay(k, v) {
  if (k==='strategy') return (STRATEGY_MAP[v]||v) + ' ('+v+')';
  if (k==='benchmark_type') return BENCH_TYPE_MAP[v] || v;
  if (k==='hedge_mode') return v==1?'✅ 对冲':'❌ 关闭';
  if (k==='depth_optimization') return v==1?'✅ 开启':'❌ 关闭';
  if (k==='is_knock') return v==1?'✅ 开启':'❌ 关闭';
  if (v===null||v===undefined) return '—';
  return String(v);
}

function tickSize(prec) {
  var p = parseInt(prec, 10);
  if (isNaN(p) || p < 0) p = 2;
  p = Math.min(p, 18);
  return Math.pow(10, -p);
}

function tickDecimalStr(prec) {
  var p = parseInt(prec, 10);
  if (isNaN(p) || p < 0) p = 2;
  p = Math.min(p, 18);
  if (p === 0) return '1';
  return '0.' + new Array(p).join('0') + '1';
}

var DEC_SCALE = 18;

function decBigIntReady() {
  return typeof BigInt !== 'undefined';
}

function sanitizeUnsignedDecStr(s) {
  s = String(s == null ? '' : s).trim();
  if (!s) return null;
  if (!/^\d+\.?\d*$|^\d*\.\d+$/.test(s)) return null;
  return s;
}

function decStrToBI(s) {
  s = sanitizeUnsignedDecStr(s);
  if (s == null) return null;
  var p = s.split('.');
  var i = (p[0] || '0').replace(/^0+(?=\d)/, '') || '0';
  var fracRaw = ((p[1] || '').replace(/[^0-9]/g, '')).slice(0, DEC_SCALE);
  var frac = (fracRaw + '000000000000000000').slice(0, DEC_SCALE);
  try {
    return BigInt(i) * (BigInt(10) ** BigInt(DEC_SCALE)) + BigInt(frac || '0');
  } catch (e) { return null; }
}

function biToDecStr(bi) {
  if (bi == null) return '';
  var neg = bi < 0n;
  if (neg) bi = -bi;
  var s = bi.toString().padStart(DEC_SCALE + 1, '0');
  var intp = s.slice(0, -DEC_SCALE).replace(/^0+(?=\d)/, '') || '0';
  var frac = s.slice(-DEC_SCALE).replace(/0+$/, '');
  return (neg ? '-' : '') + (frac ? intp + '.' + frac : intp);
}

function midTimesPercentOver100(midStr, pctStr) {
  if (!decBigIntReady()) return null;
  var M = decStrToBI(midStr), P = decStrToBI(pctStr);
  if (M == null || P == null) return null;
  var denom = (BigInt(10) ** BigInt(DEC_SCALE)) * 100n;
  return biToDecStr((M * P) / denom);
}

function decStrAvg2(askStr, bidStr) {
  if (!decBigIntReady()) return null;
  var A = decStrToBI(askStr), B = decStrToBI(bidStr);
  if (A == null || B == null) return null;
  return biToDecStr((A + B) / 2n);
}

function countGridStepsDec(loStr, hiStr, pricePrec) {
  if (!decBigIntReady()) return null;
  var p = parseInt(pricePrec, 10);
  if (isNaN(p) || p < 0) p = 8;
  p = Math.min(p, DEC_SCALE);
  var loBI = decStrToBI(loStr), hiBI = decStrToBI(hiStr);
  if (loBI == null || hiBI == null) return null;
  if (hiBI < loBI) return null;
  var tickBI = BigInt(10) ** BigInt(DEC_SCALE - p);
  if (tickBI <= 0n) return null;
  var i0 = (loBI + tickBI - 1n) / tickBI;
  var i1 = hiBI / tickBI;
  if (i1 < i0) return null;
  var n = i1 - i0 + 1n;
  if (n > BigInt(Number.MAX_SAFE_INTEGER)) return null;
  return Number(n);
}

/** 仅用于界面展示：截断到 maxFrac 位后去掉小数尾部多余 0（0.0001200 → 0.00012；1.200 → 1.2） */
function trimDecStrFixed(s, maxFrac) {
  maxFrac = Math.min(18, Math.max(0, parseInt(maxFrac, 10) || 8));
  s = String(s || '').trim();
  if (!s) return '';
  var parts = s.split('.');
  var ip = (parts[0] || '0').replace(/^0+(?=\d)/, '') || '0';
  var fr = ((parts[1] || '').replace(/[^0-9]/g, '')).slice(0, maxFrac).replace(/0+$/, '');
  return fr ? ip + '.' + fr : ip;
}

/** 入库：只限制最多 maxFrac 位小数，保留中间与末尾的 0（不在此处做展示用去尾零） */
function capDecimalStrForStorage(s, maxFrac) {
  maxFrac = Math.min(18, Math.max(0, parseInt(maxFrac, 10) || 18));
  s = String(s || '').trim();
  if (!s) return '';
  var parts = s.split('.');
  var ip = (parts[0] || '0').replace(/^0+(?=\d)/, '') || '0';
  var fr = (parts[1] || '').replace(/[^0-9]/g, '').slice(0, maxFrac);
  return fr.length > 0 ? ip + '.' + fr : ip;
}

/**
 * 入库合并区间：两端各最多 18 位小数。
 * 策略的 price_precision 只用于界面展示与档位步长，不得在上传前按它截断用户输入。
 */
function joinRangeForStorage(field, loStr, hiStr, pricePrecision) {
  void field;
  void pricePrecision;
  var useP = 18;
  return capDecimalStrForStorage(loStr, useP) + '-' + capDecimalStrForStorage(hiStr, useP);
}

function usePercentPriceFloat(loNum, hiNum, midNum) {
  if (!(midNum > 0)) return false;
  var mx = Math.max(loNum, hiNum);
  if (!(mx > 0)) return false;
  return mx < midNum * 0.22 && mx < midNum;
}

function splitRangePartsLoHi(s) {
  s = String(s == null ? '' : s).trim();
  if (!s) return { lo: '', hi: '' };
  var i = s.indexOf('-');
  if (i < 0) return { lo: s, hi: '' };
  return { lo: s.slice(0, i).trim(), hi: s.slice(i + 1).trim() };
}

function cmpDecimalStrings(a, b) {
  a = String(a).trim();
  b = String(b).trim();
  if (a === b) return 0;
  var da = a.split('.'), db = b.split('.');
  var ia = (da[0] || '0').replace(/^0+/, '');
  if (ia === '') ia = '0';
  var ib = (db[0] || '0').replace(/^0+/, '');
  if (ib === '') ib = '0';
  if (ia.length !== ib.length) return ia.length < ib.length ? -1 : 1;
  if (ia !== ib) return ia < ib ? -1 : 1;
  var fa = da[1] || '', fb = db[1] || '';
  var n = Math.max(fa.length, fb.length);
  fa = fa.padEnd(n, '0');
  fb = fb.padEnd(n, '0');
  if (fa < fb) return -1;
  if (fa > fb) return 1;
  return 0;
}

function realAbsoluteSpreadFromPriceFloat(priceFloatRaw, benchMidStr) {
  var raw = String(priceFloatRaw == null ? '' : priceFloatRaw).replace(/\s/g, '');
  var ps = splitRangePartsLoHi(raw);
  if (!ps.lo || !ps.hi) return null;
  var loN = parseFloat(ps.lo), hiN = parseFloat(ps.hi);
  var midN = parseFloat(benchMidStr);
  if (!isFinite(loN) || !isFinite(hiN)) return null;
  if (benchMidStr && sanitizeUnsignedDecStr(benchMidStr) && isFinite(midN) && midN > 0 && usePercentPriceFloat(loN, hiN, midN)) {
    var a = decBigIntReady() ? midTimesPercentOver100(benchMidStr, ps.lo) : null;
    var b = decBigIntReady() ? midTimesPercentOver100(benchMidStr, ps.hi) : null;
    if (a == null || b == null) {
      a = String((midN * loN) / 100);
      b = String((midN * hiN) / 100);
    }
    var loAbs = cmpDecimalStrings(a, b) <= 0 ? a : b;
    var hiAbs = cmpDecimalStrings(a, b) > 0 ? a : b;
    return { loAbs: loAbs, hiAbs: hiAbs, mode: 'pct' };
  }
  var loAbs = cmpDecimalStrings(ps.lo, ps.hi) <= 0 ? ps.lo : ps.hi;
  var hiAbs = cmpDecimalStrings(ps.lo, ps.hi) > 0 ? ps.lo : ps.hi;
  return { loAbs: loAbs, hiAbs: hiAbs, mode: 'abs' };
}

function countPriceGridStepsForBox(rangeStr, pricePrecision, benchMidStr) {
  var sp = realAbsoluteSpreadFromPriceFloat(rangeStr, benchMidStr || '');
  if (sp && sp.loAbs && sp.hiAbs) {
    var n = countGridStepsDec(sp.loAbs, sp.hiAbs, pricePrecision);
    if (n != null) return n;
  }
  var r = parseTwoPartRange(rangeStr);
  if (!r) return null;
  var p = parseInt(pricePrecision, 10);
  if (isNaN(p) || p < 0) p = 3;
  p = Math.min(p, 18);
  var tick = Math.pow(10, -p);
  if (!(tick > 0)) return null;
  var i0 = Math.ceil(r.lo / tick - 1e-12);
  var i1 = Math.floor(r.hi / tick + 1e-12);
  if (i1 < i0) return null;
  return i1 - i0 + 1;
}

function parseTwoPartRange(str) {
  var t = String(str == null ? '' : str).replace(/\s/g, '');
  var m = t.match(/([\d.]+)\s*-\s*([\d.]+)/);
  if (!m) return null;
  var a = parseFloat(m[1]), b = parseFloat(m[2]);
  if (!isFinite(a) || !isFinite(b)) return null;
  return { lo: Math.min(a, b), hi: Math.max(a, b) };
}

function formatPriceNum(n, prec) {
  if (typeof n === 'string' && n !== '') return trimDecStrFixed(n, prec);
  var p = Math.min(18, Math.max(0, parseInt(prec, 10) || 8));
  if (typeof n !== 'number' || !isFinite(n)) return String(n);
  var s = n.toFixed(p);
  if (s.indexOf('.') >= 0) s = s.replace(/0+$/, '').replace(/\.$/, '');
  return s;
}

function formatRangeDisplay(str, prec) {
  var ps = splitRangePartsLoHi(String(str == null ? '' : str).replace(/\s/g, ''));
  if (!ps.lo || !ps.hi) return String(str == null ? '' : str);
  var a = ps.lo, b = ps.hi;
  if (cmpDecimalStrings(a, b) > 0) { var t = a; a = b; b = t; }
  return trimDecStrFixed(a, prec) + ' – ' + trimDecStrFixed(b, prec);
}

/** 价格区间等界面展示：最多 5 位小数，再按 trimDecStrFixed 去掉尾零 */
var PRICE_RANGE_UI_FRAC = 5;

function displayPriceStr(s) {
  return trimDecStrFixed(String(s == null ? '' : s), PRICE_RANGE_UI_FRAC);
}

/** exchangePriceList 对标价展示：按策略 price_precision 截取小数位 */
function formatEpListPrice(raw, pricePrecision) {
  var s = String(raw == null ? '' : raw).trim();
  if (!s || s === '—') return '—';
  return trimDecStrFixed(s, clampNumberPrecision(pricePrecision));
}

function formatPriceRangeDisplay(str) {
  var ps = splitRangePartsLoHi(String(str == null ? '' : str).replace(/\s/g, ''));
  if (!ps.lo || !ps.hi) return String(str == null ? '' : str);
  var a = ps.lo, b = ps.hi;
  if (cmpDecimalStrings(a, b) > 0) { var t = a; a = b; b = t; }
  return displayPriceStr(a) + ' – ' + displayPriceStr(b);
}

function parseNumericRange(raw) {
  var ps = splitRangePartsLoHi(String(raw == null ? '' : raw).replace(/\s/g, ''));
  if (!ps.lo || !ps.hi) return null;
  var lo = parseFloat(ps.lo), hi = parseFloat(ps.hi);
  if (!isFinite(lo) || !isFinite(hi)) return null;
  if (lo < 0 || hi < 0) return null;
  return { lo: Math.min(lo, hi), hi: Math.max(lo, hi) };
}

function clampNumberPrecision(qp) {
  var p = parseInt(qp, 10);
  if (isNaN(p) || p < 0) p = 8;
  return Math.min(18, p);
}

function roundToQtyPrecision(n, numberPrecision) {
  var p = clampNumberPrecision(numberPrecision);
  if (!isFinite(n)) return NaN;
  var f = Math.pow(10, p);
  return Math.round(n * f) / f;
}

/** 数量展示：按 number_precision 四舍五入后去尾零 */
function formatQtyAtPrecision(n, numberPrecision) {
  var p = clampNumberPrecision(numberPrecision);
  var r = roundToQtyPrecision(n, p);
  if (!isFinite(r)) return '';
  var s = r.toFixed(p);
  if (s.indexOf('.') >= 0) s = s.replace(/0+$/, '').replace(/\.$/, '');
  return s;
}

function formatQtyRangeAtPrecision(lo, hi, numberPrecision) {
  return formatQtyAtPrecision(lo, numberPrecision) + '-' + formatQtyAtPrecision(hi, numberPrecision);
}

/** 最小数量步长 ×10（固量网格，避免碎小数） */
function minQtyStepTimesTen(numberPrecision) {
  var p = clampNumberPrecision(numberPrecision);
  return 10 * Math.pow(10, -p);
}

/**
 * 推 k 向上进位：<0.1 按 0.01；<1 按 0.1；<5 取整向上；5～10 进到 10；更大按 5 的倍数向上。
 */
function snapRecommendedKCeil(k) {
  if (!isFinite(k) || k <= 0) return null;
  if (k < 0.1) return Math.ceil(k * 100 - 1e-12) / 100;
  if (k < 1) return Math.ceil(k * 10 - 1e-12) / 10;
  if (k < 5) return Math.ceil(k - 1e-12);
  if (k <= 10) return 10;
  return Math.ceil(k / 5 - 1e-12) * 5;
}

/** 固量两端按「10×最小步长」网格向上取整，再压回 number_precision */
function snapNumberFloatLoHiToTenGrid(lo, hi, numberPrecision) {
  if (!isFinite(lo) || !isFinite(hi)) return { lo: lo, hi: hi };
  var g = minQtyStepTimesTen(numberPrecision);
  if (!(g > 0)) return { lo: lo, hi: hi };
  var a = Math.min(lo, hi);
  var b = Math.max(lo, hi);
  a = Math.ceil(a / g - 1e-15) * g;
  b = Math.ceil(b / g - 1e-15) * g;
  if (a > b) {
    var t = a;
    a = b;
    b = t;
  }
  return {
    lo: roundToQtyPrecision(a, numberPrecision),
    hi: roundToQtyPrecision(b, numberPrecision)
  };
}

/** 相对/绝对变化过小则不必改库 */
function numberFloatMergeIsNegligible(prevRaw, nextMerged, numberPrecision) {
  var a = parseNumericRange(prevRaw);
  var b = parseNumericRange(nextMerged);
  if (!a || !b) return false;
  var g = minQtyStepTimesTen(numberPrecision);
  var dLo = Math.abs(a.lo - b.lo);
  var dHi = Math.abs(a.hi - b.hi);
  if (dLo < g * 0.5 && dHi < g * 0.5) return true;
  var rLo = dLo / Math.max(Math.abs(a.lo), 1e-12);
  var rHi = dHi / Math.max(Math.abs(a.hi), 1e-12);
  return rLo < 0.02 && rHi < 0.02;
}

/** 等比缩放后按策略 number_precision 量化（固量/变量建议） */
function scaleQtyRangeStr(raw, k, numberPrecision) {
  var r = parseNumericRange(raw);
  if (!r || !(k > 0) || !isFinite(k)) return null;
  var lo = roundToQtyPrecision(r.lo * k, numberPrecision);
  var hi = roundToQtyPrecision(r.hi * k, numberPrecision);
  if (!isFinite(lo) || !isFinite(hi)) return null;
  if (lo > hi) { var t = lo; lo = hi; hi = t; }
  return formatQtyRangeAtPrecision(lo, hi, numberPrecision);
}

/** 数量友好进位：大数靠 10/5，小数靠 0.5/0.1 等，最后再压回 number_precision */
function roundQtyFriendly(n, numberPrecision) {
  var r = roundToQtyPrecision(n, numberPrecision);
  if (!isFinite(r)) return r;
  if (r === 0) return 0;
  var x = Math.abs(r);
  var sign = r < 0 ? -1 : 1;
  var y;
  if (x >= 200) y = Math.round(x / 10) * 10;
  else if (x >= 50) y = Math.round(x / 5) * 5;
  else if (x >= 15) y = Math.round(x / 5) * 5;
  else if (x >= 5) y = Math.round(x);
  else if (x >= 1) y = Math.round(x * 2) / 2;
  else if (x >= 0.2) y = Math.round(x * 10) / 10;
  else if (x >= 0.05) y = Math.round(x * 20) / 20;
  else return r;
  return roundToQtyPrecision(sign * y, numberPrecision);
}

/**
 * 缩量（k<1）时的友好进位：与 roundQtyFriendly 档位一致，但用 floor 向零靠档。
 * 避免 Math.round(9.9)=10 导致「建议区间」与原文一致、等比例缩小看起来无效。
 */
function roundQtyFriendlyShrink(n, numberPrecision) {
  var r = roundToQtyPrecision(n, numberPrecision);
  if (!isFinite(r)) return r;
  if (r === 0) return 0;
  var x = Math.abs(r);
  var sign = r < 0 ? -1 : 1;
  var y;
  if (x >= 200) y = Math.floor(x / 10) * 10;
  else if (x >= 50) y = Math.floor(x / 5) * 5;
  else if (x >= 15) y = Math.floor(x / 5) * 5;
  else if (x >= 5) y = Math.floor(x);
  else if (x >= 1) y = Math.floor(x * 2) / 2;
  else if (x >= 0.2) y = Math.floor(x * 10 + 1e-12) / 10;
  else if (x >= 0.05) y = Math.floor(x * 20 + 1e-12) / 20;
  else return r;
  return roundToQtyPrecision(sign * y, numberPrecision);
}

function scaleQtyRangeStrFriendly(raw, k, numberPrecision) {
  var s = scaleQtyRangeStr(raw, k, numberPrecision);
  if (!s) return null;
  var r = parseNumericRange(s);
  if (!r) return s;
  var rf = k < 1 ? roundQtyFriendlyShrink : roundQtyFriendly;
  var lo = rf(r.lo, numberPrecision);
  var hi = rf(r.hi, numberPrecision);
  if (!isFinite(lo) || !isFinite(hi)) return s;
  if (lo > hi) { var t = lo; lo = hi; hi = t; }
  return formatQtyRangeAtPrecision(lo, hi, numberPrecision);
}

/** 绝对价区间 [lo,hi] 内、指定侧（bid=买盘 / ask=卖盘）累计 USDT */
function usdtInRangeOnBookSide(bookBids, bookAsks, loStr, hiStr, sideBook) {
  var lo = parseFloat(loStr), hi = parseFloat(hiStr);
  if (!isFinite(lo) || !isFinite(hi)) return 0;
  var a = Math.min(lo, hi), b = Math.max(lo, hi);
  var sum = 0;
  if (sideBook === 'bid') {
    (bookBids || []).forEach(function(row) {
      var p = parseFloat(row[0]);
      if (p >= a && p <= b) sum += p * parseFloat(row[1]);
    });
  } else {
    (bookAsks || []).forEach(function(row) {
      var p = parseFloat(row[0]);
      if (p >= a && p <= b) sum += p * parseFloat(row[1]);
    });
  }
  return sum;
}

/** 区间内指定侧委托数量（币本位）合计 */
function qtyInRangeOnBookSide(bookBids, bookAsks, loStr, hiStr, sideBook) {
  var lo = parseFloat(loStr), hi = parseFloat(hiStr);
  if (!isFinite(lo) || !isFinite(hi)) return 0;
  var a = Math.min(lo, hi), b = Math.max(lo, hi);
  var sum = 0;
  if (sideBook === 'bid') {
    (bookBids || []).forEach(function(row) {
      var p = parseFloat(row[0]);
      if (p >= a && p <= b) sum += parseFloat(row[1]);
    });
  } else {
    (bookAsks || []).forEach(function(row) {
      var p = parseFloat(row[0]);
      if (p >= a && p <= b) sum += parseFloat(row[1]);
    });
  }
  return sum;
}

function boxRowDepthPair(box, benchMidStr, ourBids, ourAsks, bnBids, bnAsks, useBase) {
  var spread = realAbsoluteSpreadFromPriceFloat(box.price_float, benchMidStr);
  if (!spread || !spread.loAbs || !spread.hiAbs) {
    return { ourU: null, bnU: null, ourBandU: null, bnBandU: null, ourQty: null };
  }
  var side = (box.direction == 1 || box.direction == '1') ? 'bid' : 'ask';
  var lo = String(spread.loAbs), hi = String(spread.hiAbs);
  var ourU, bnU, ourBandU, bnBandU;
  if (useBase) {
    ourU = qtyInRangeOnBookSide(ourBids, ourAsks, lo, hi, side);
    bnU = qtyInRangeOnBookSide(bnBids, bnAsks, lo, hi, side);
    ourBandU = qtyInRangeOnBookSide(ourBids, ourAsks, lo, hi, 'bid') + qtyInRangeOnBookSide(ourBids, ourAsks, lo, hi, 'ask');
    bnBandU = qtyInRangeOnBookSide(bnBids, bnAsks, lo, hi, 'bid') + qtyInRangeOnBookSide(bnBids, bnAsks, lo, hi, 'ask');
  } else {
    ourU = usdtInRangeOnBookSide(ourBids, ourAsks, lo, hi, side);
    bnU = usdtInRangeOnBookSide(bnBids, bnAsks, lo, hi, side);
    ourBandU = usdtInRangeOnBookSide(ourBids, ourAsks, lo, hi, 'bid') + usdtInRangeOnBookSide(ourBids, ourAsks, lo, hi, 'ask');
    bnBandU = usdtInRangeOnBookSide(bnBids, bnAsks, lo, hi, 'bid') + usdtInRangeOnBookSide(bnBids, bnAsks, lo, hi, 'ask');
  }
  var ourQty = qtyInRangeOnBookSide(ourBids, ourAsks, lo, hi, side);
  return { ourU: ourU, bnU: bnU, ourBandU: ourBandU, bnBandU: bnBandU, ourQty: ourQty };
}

function normalizeRangeFieldValue(field, val, pricePrecision) {
  var raw = String(val == null ? '' : val).replace(/\s/g, '');
  var ps = splitRangePartsLoHi(raw);
  if (!ps.lo || !ps.hi) return String(val == null ? '' : val).trim();
  var lo = ps.lo, hi = ps.hi;
  if (cmpDecimalStrings(lo, hi) > 0) { var t2 = lo; lo = hi; hi = t2; }
  return joinRangeForStorage(field, lo, hi, pricePrecision);
}

/** Box 弹窗：需左右拆分的区间字段（direction / dom / status 不拆） */
var BOX_RANGE_SPLIT_FIELDS = { price_float: 1, number_float: 1, change_number_float: 1, change_survival_time: 1 };

/**
 * 合并左右端：高精度比较后保证左≤右，再 normalize 写入库。
 * 左大于右时自动对调；相等允许（如 100-100）。
 */
function mergeBoxRangeField(loStr, hiStr, field, pricePrecision) {
  var lo = String(loStr).trim(), hi = String(hiStr).trim();
  if (lo === '' && hi === '') return '';
  if (lo === '' || hi === '') {
    toast('请填写区间左右两端');
    return null;
  }
  if (!/^[\d.]+$/.test(lo) || !/^[\d.]+$/.test(hi)) {
    toast('区间两端须为非负数字（可含小数点）');
    return null;
  }
  if (cmpDecimalStrings(lo, hi) > 0) {
    var t = lo;
    lo = hi;
    hi = t;
  }
  return normalizeRangeFieldValue(field, lo + '-' + hi, pricePrecision);
}

function setupBoxFormPriceRealRow(pricePrecision, benchMidStr) {
  var row = document.querySelector('#boxFormGrid .form-row-range[data-range-field="price_float"]');
  var realEl = document.getElementById('boxFormPriceReal');
  if (!row || !realEl) return;
  var p = parseInt(pricePrecision, 10);
  if (isNaN(p) || p < 0) p = 8;
  p = Math.min(18, p);
  function upd() {
    var loInp = row.querySelector('input[data-range-part="lo"]');
    var hiInp = row.querySelector('input[data-range-part="hi"]');
    var lo = loInp ? loInp.value.trim() : '';
    var hi = hiInp ? hiInp.value.trim() : '';
    if (!lo || !hi || !/^[\d.]+$/.test(lo) || !/^[\d.]+$/.test(hi)) {
      realEl.textContent = benchMidStr
        ? '填写完整后显示真实波动价（对标换算）'
        : '填写完整后显示真实波动价';
      return;
    }
    var tmp = lo + '-' + hi;
    var sp = realAbsoluteSpreadFromPriceFloat(tmp, benchMidStr || '');
    if (!sp) {
      realEl.textContent = '';
      return;
    }
    var showLo = trimDecStrFixed(String(sp.loAbs), p);
    var showHi = trimDecStrFixed(String(sp.hiAbs), p);
    realEl.textContent = '真实价格波动 ≈ ' + showLo + ' – ' + showHi;
  }
  row.querySelectorAll('input[data-range-part]').forEach(function(inp) {
    inp.addEventListener('input', upd);
    inp.addEventListener('change', upd);
  });
  upd();
}

function pctBandFromPrices(lo, hi, mid) {
  if (!(mid > 0) || !(lo > 0) || !(hi > 0)) return '';
  return ((lo / mid * 100).toFixed(2)) + '% – ' + ((hi / mid * 100).toFixed(2)) + '%';
}

/** 真实绝对价相对对标 Mid 的百分比带 */
function pctBandFromAbsSpread(absLoStr, absHiStr, midStr) {
  var l = parseFloat(absLoStr), h = parseFloat(absHiStr), m = parseFloat(midStr);
  if (!(m > 0) || !isFinite(l) || !isFinite(h)) return '';
  return ((l / m * 100).toFixed(2)) + '% – ' + ((h / m * 100).toFixed(2)) + '%';
}

function parseKnockPretty(raw) {
  if (!raw) return '（空）';
  try {
    var o = typeof raw === 'string' ? JSON.parse(raw) : raw;
    return JSON.stringify(o, null, 2);
  } catch(e) { return String(raw); }
}

async function fetchExchangePriceList() {
  var target = getExchangePriceListUrl();
  if (!target) throw new Error('exchangePriceList URL 为空');
  var fd = new FormData();
  fd.append('action', 'proxy_exchange_price_list');
  fd.append('exchange_price_list', target);
  var r = await fetch(mmApiBasePathOnly(), { method: 'POST', body: fd, cache: 'no-store' });
  var text = await r.text();
  var j;
  try {
    j = JSON.parse(text);
  } catch (e0) {
    throw new Error('exchangePriceList 响应非 JSON');
  }
  if (j && j.ok === false) {
    throw new Error(j.error || 'proxy_exchange_price_list 失败');
  }
  var data = j.data != null ? j.data : j;
  epListCache = data;
  return data;
}

function getEpEntry(symbolId) {
  if (!epListCache) return null;
  var k = String(symbolId);
  if (epListCache[k]) return epListCache[k];
  return epListCache[symbolId] || null;
}

function pickBenchMidStr(entry, preferEx) {
  if (!entry || !entry.price) return '';
  var prices = entry.price;
  var ex = preferEx && prices[preferEx] ? preferEx : Object.keys(prices)[0];
  if (!ex) return '';
  var p = prices[ex];
  var ask = p && p.ask != null ? String(p.ask).trim() : '';
  var bid = p && p.bid != null ? String(p.bid).trim() : '';
  if (/^\d/.test(ask) && /^\d/.test(bid)) {
    var v = decStrAvg2(ask, bid);
    if (v) return trimDecStrFixed(v, 18);
  }
  if (/^\d/.test(ask)) return trimDecStrFixed(ask, 18);
  if (/^\d/.test(bid)) return trimDecStrFixed(bid, 18);
  return '';
}

function pickBenchMid(entry, preferEx) {
  var s = pickBenchMidStr(entry, preferEx);
  if (!s) return null;
  var n = parseFloat(s);
  return isFinite(n) && n > 0 ? n : null;
}

function calcBnDepthAtBand(bids, asks, mid, useBase) {
  return pickDepthBandFn(!!useBase)(bids, asks, mid, getDepthBandFrac());
}

/** 以 mid 为锚的对称带宽：买侧累计 [mid*(1-frac), mid]、卖侧 [mid, mid*(1+frac)] 内 USDT（frac 为小数，0.0001=万1） */
function calcDepthBandUSDT(bids, asks, mid, frac) {
  if (!(mid > 0) || !(frac >= 0)) return {bid:0, ask:0};
  var low = mid * (1 - frac), high = mid * (1 + frac);
  var bidU = 0, askU = 0, i, p;
  for (i = 0; i < bids.length; i++) {
    p = parseFloat(bids[i][0]);
    if (p >= low && p <= mid) bidU += p * parseFloat(bids[i][1]);
  }
  for (i = 0; i < asks.length; i++) {
    p = parseFloat(asks[i][0]);
    if (p >= mid && p <= high) askU += p * parseFloat(asks[i][1]);
  }
  return {bid: bidU, ask: askU};
}

/**
 * 订单簿从盘口向外的价格覆盖：买侧取最低价档、卖侧取最高价档相对 mid 的偏离%（取较大者为「最远」）。
 * 约定 bids 为价高→价低，asks 为价低→价高（与 Binance / extractOurBook 一致）。
 */
function computeDepthBookExtent(bids, asks, mid) {
  var nb = bids ? bids.length : 0;
  var na = asks ? asks.length : 0;
  if (!(mid > 0) || !nb || !na) {
    return { nb: nb, na: na, bidFarPct: null, askFarPct: null, maxSpanPct: null };
  }
  var worstBid = parseFloat(bids[nb - 1][0]);
  var worstAsk = parseFloat(asks[na - 1][0]);
  var bidFar = (isFinite(worstBid) && worstBid > 0) ? (mid - worstBid) / mid * 100 : null;
  var askFar = (isFinite(worstAsk) && worstAsk > 0) ? (worstAsk - mid) / mid * 100 : null;
  var maxSpan = null;
  if (bidFar != null && askFar != null) maxSpan = Math.max(bidFar, askFar);
  else if (bidFar != null) maxSpan = bidFar;
  else if (askFar != null) maxSpan = askFar;
  return { nb: nb, na: na, bidFarPct: bidFar, askFarPct: askFar, maxSpanPct: maxSpan };
}

function updateDepthBookMetaBar(ourBids, ourAsks, bnBids, bnAsks, bmid) {
  var el = document.getElementById('depthBookMeta');
  if (!el) return;
  if (!(bmid > 0)) {
    el.innerHTML = '<span class="depth-meta-muted">刷新深度后显示档位与价格覆盖范围</span>';
    return;
  }
  var eo = computeDepthBookExtent(ourBids, ourAsks, bmid);
  var eb = computeDepthBookExtent(bnBids, bnAsks, bmid);
  var tipFar = '最远%：从中间价到当前订单簿中买侧最远档（最低价）、卖侧最远档（最高价）的较大偏离。';
  var h = '';
  h += '<span class="depth-meta-seg">' + esc(MM_BRAND_OUR) + ' <b>'+eo.nb+'</b>买/<b>'+eo.na+'</b>卖';
  if (eo.maxSpanPct != null && isFinite(eo.maxSpanPct)) h += ' · 最远<b>'+eo.maxSpanPct.toFixed(2)+'%</b>';
  h += '</span>';
  h += '<span class="depth-meta-sep" title="'+escAttr(tipFar)+'">币安 <b>'+eb.nb+'</b>买/<b>'+eb.na+'</b>卖';
  if (eb.maxSpanPct != null && isFinite(eb.maxSpanPct)) h += ' · 最远<b>'+eb.maxSpanPct.toFixed(2)+'%</b>';
  h += '</span>';
  h += '<span class="depth-meta-seg depth-meta-dim">币安 REST ' + BN_DEPTH_REST_LIMIT + ' 档 · 手动刷新</span>';
  el.innerHTML = h;
}

/** 展示用缩写 K/M */
function formatDepthCompact(n) {
  if (!(n >= 0) || !isFinite(n)) return '—';
  if (n >= 1e6) return (n / 1e6).toFixed(2) + 'M';
  if (n >= 1e3) return (n / 1e3).toFixed(2) + 'K';
  return n.toFixed(2);
}

/** 深度带宽汇总：USDT 用 K/M；USDT 计价现货下基准币数量用小数位（避免 0.0001 显示成 0.00） */
function formatDepthBandVal(n, useBaseQty, numberPrecision) {
  if (!(n >= 0) || !isFinite(n)) return '—';
  if (!useBaseQty) return formatDepthCompact(n);
  var prec = numberPrecision != null ? numberPrecision : 8;
  if (n >= 1e6) return (n / 1e6).toFixed(2) + 'M';
  if (n >= 1e3) return (n / 1e3).toFixed(2) + 'K';
  return formatQtyAtPrecision(n, prec);
}

function pickDepthBandFn(useBase) {
  return useBase ? calcDepthBandBaseQty : calcDepthBandUSDT;
}

function formatDepthPriceTip(p) {
  if (!isFinite(p)) return '—';
  var a = Math.abs(p);
  if (a >= 1000) return p.toFixed(2);
  if (a >= 1) return String(+p.toFixed(6));
  return String(+p.toFixed(8));
}

function formatBandPctForTip(frac) {
  var x = frac * 100;
  var s = x < 0.1 ? x.toFixed(3) : (x < 1 ? x.toFixed(2) : x.toFixed(1));
  return s.replace(/\.?0+$/, '') + '%';
}

function refreshDepthCoverageFromUI() {
  var m = window._depthLastMid;
  if (!(m > 0)) return;
  renderDepthCoverageRows(m, window._depthLastOurBids || [], window._depthLastOurAsks || [], window._depthLastBnBids || [], window._depthLastBnAsks || []);
}

var DEPTH_BAND_KEY = 'mmDepthBandFrac';
var DEPTH_BAND_OPTIONS = [
  { label: '万1', frac: 0.0001 },
  { label: '万5', frac: 0.0005 },
  { label: '千1', frac: 0.001 },
  { label: '千5', frac: 0.005 },
  { label: '百1', frac: 0.01 },
  { label: '百5', frac: 0.05 }
];

function getDepthBandFrac() {
  try {
    var v = sessionStorage.getItem(DEPTH_BAND_KEY);
    if (v) { var n = parseFloat(v); if (n > 0 && isFinite(n)) return n; }
  } catch (e) {}
  return 0.01;
}

function getDepthBandLabel(frac) {
  for (var i = 0; i < DEPTH_BAND_OPTIONS.length; i++) {
    if (DEPTH_BAND_OPTIONS[i].frac === frac) return DEPTH_BAND_OPTIONS[i].label;
  }
  return '±' + (frac * 100) + '%';
}

function onDepthBandChange() {
  var el = document.getElementById('depthBandSelect');
  if (!el) return;
  var frac = parseFloat(el.value);
  if (!isFinite(frac) || frac <= 0) return;
  try { sessionStorage.setItem(DEPTH_BAND_KEY, String(frac)); } catch (e) {}
  refreshDepthRatioFromCache();
}
window.onDepthBandChange = onDepthBandChange;

function refreshDepthRatioFromCache() {
  var bmid = window._depthLastMid || 0;
  if (!(bmid > 0)) return;
  var ourB = window._depthLastOurBids || [];
  var ourA = window._depthLastOurAsks || [];
  var bnB = window._depthLastBnBids || [];
  var bnA = window._depthLastBnAsks || [];
  var item = getItem(curPid);
  var useBase = item && depthCompareUseBaseQty(item.symbol);
  var bandFn = pickDepthBandFn(useBase);
  var frac = getDepthBandFrac();

  var o1 = bandFn(ourB, ourA, bmid, frac);
  var b1 = bandFn(bnB, bnA, bmid, frac);
  var rBid = b1.bid > 0 ? o1.bid / b1.bid * 100 : null;
  var rAsk = b1.ask > 0 ? o1.ask / b1.ask * 100 : null;
  var rMin = (rBid != null && rAsk != null) ? Math.min(rBid, rAsk) : (rBid != null ? rBid : rAsk);

  window._lastDepthRatio = { rBid: rBid, rAsk: rAsk, rMin: rMin, o1: o1, b1: b1, bmid: bmid };

  var rv = document.getElementById('depthRatioVal');
  if (rv) {
    var bandLbl = getDepthBandLabel(frac);
    rv.textContent = rMin != null ? rMin.toFixed(1) + '%' : '—';
  }
  updateDepthOverviewPanel();
  updateBoxTierKColumns();
}

/** 多档位覆盖：与 UI 万1/万5/千1… 对应的小数带宽 */
var DEPTH_COVERAGE_TIERS = [
  { label: '万1', frac: 0.0001, badges: ['L1'] },
  { label: '万5', frac: 0.0005, badges: ['L1'] },
  { label: '千1', frac: 0.001, badges: ['L1', 'L2'] },
  { label: '千5', frac: 0.005, badges: ['L2', 'L3'] },
  { label: '百1', frac: 0.01, badges: ['L3', 'L4'] },
  { label: '百5', frac: 0.05, badges: ['L4', 'L5', 'L6'] }
];

function renderDepthCoverageRows(mid, ourBids, ourAsks, bnBids, bnAsks) {
  var host = document.getElementById('depthCoverageRows');
  if (!host) return;
  if (!(mid > 0)) {
    host.innerHTML = '<div class="depth-coverage-hint">暂无中间价，请先刷新深度或对标。</div>';
    return;
  }
  var stCov = getItem(curPid);
  var useBaseCov = stCov && depthCompareUseBaseQty(stCov.symbol);
  var bandFn = pickDepthBandFn(useBaseCov);
  var tgtEl = document.getElementById('depthTargetPct');
  var tgtPct = tgtEl ? parseFloat(tgtEl.value) : 30;
  if (!isFinite(tgtPct)) tgtPct = 30;
  tgtPct = Math.max(0, Math.min(100, tgtPct));
  var stFmt = getItem(curPid);
  var useBaseFmt = stFmt && depthCompareUseBaseQty(stFmt.symbol);
  var numPrecFmt = stFmt && stFmt.number_precision != null ? stFmt.number_precision : 8;
  var unitFmt = useBaseFmt ? depthCompareBaseAssetFromSymbol(stFmt.symbol) : 'USDT';

  var html = '';
  DEPTH_COVERAGE_TIERS.forEach(function(tier, idx) {
    var o = bandFn(ourBids, ourAsks, mid, tier.frac);
    var b = bandFn(bnBids, bnAsks, mid, tier.frac);
    var hasBnBid = b.bid > 1e-12, hasBnAsk = b.ask > 1e-12;
    var hasOurBid = o.bid > 1e-12, hasOurAsk = o.ask > 1e-12;
    var rB = hasBnBid ? o.bid / b.bid * 100 : (hasOurBid ? Infinity : 0);
    var rA = hasBnAsk ? o.ask / b.ask * 100 : (hasOurAsk ? Infinity : 0);
    var bothEmpty = !hasBnBid && !hasOurBid && !hasBnAsk && !hasOurAsk;
    var rMain = Math.min(rB, rA);
    var fmtR = function(v) { return isFinite(v) ? v.toFixed(1) + '%' : '∞'; };
    var pctStr = bothEmpty ? '—' : (isFinite(rMain) ? rMain.toFixed(1) + '%' : (rMain === Infinity ? '∞' : '0%'));
    var bsStr = 'B ' + fmtR(rB) + ' / S ' + fmtR(rA);
    var barW = isFinite(rMain) ? Math.min(100, Math.max(0, rMain)) : 0;
    var badges = tier.badges.map(function(bn) { return '<span class="cov-badge">' + esc(bn) + '</span>'; }).join('');
    var tipParts = [
      '±' + tier.label + ' 带宽：',
      MM_BRAND_OUR + ' 买 ' + formatDepthBandVal(o.bid, useBaseFmt, numPrecFmt) + ' / 卖 ' + formatDepthBandVal(o.ask, useBaseFmt, numPrecFmt) + ' ' + unitFmt,
      '币安 买 ' + formatDepthBandVal(b.bid, useBaseFmt, numPrecFmt) + ' / 卖 ' + formatDepthBandVal(b.ask, useBaseFmt, numPrecFmt) + ' ' + unitFmt
    ];
    if (bothEmpty) tipParts.push('该带宽内双方均无挂单');
    html += '<div class="cov-row' + (idx === 0 ? ' cov-row-active' : '') + '">';
    html += '<span class="cov-lab">' + esc(tier.label) + '</span>';
    html += '<div class="cov-bar-wrap" title="'+escAttr(tipParts.join('\n'))+'">';
    html += '<div class="cov-bar-fill" style="width:' + barW + '%"></div>';
    html += '<div class="cov-bar-marker" style="left:' + tgtPct + '%"></div>';
    html += '</div>';
    html += '<span class="cov-pct-main">' + esc(pctStr) + '</span>';
    html += '<div><div class="cov-bs">' + esc(bsStr) + '</div><div class="cov-badge-row">' + badges + '</div></div>';
    html += '</div>';
  });
  host.innerHTML = html;
}

function pickFirstStat(stats, keys) {
  if (!stats) return null;
  for (var i = 0; i < keys.length; i++) {
    var k = keys[i];
    if (stats[k] !== undefined && stats[k] !== null && String(stats[k]).trim() !== '') return stats[k];
  }
  return null;
}

function sumBookSidesUSDT(bids, asks) {
  var bidU = 0, askU = 0, i;
  for (i = 0; i < (bids || []).length; i++) bidU += bids[i][0] * bids[i][1];
  for (i = 0; i < (asks || []).length; i++) askU += asks[i][0] * asks[i][1];
  return { bidU: bidU, askU: askU };
}

function sumBookSidesBaseQty(bids, asks) {
  var bidQ = 0, askQ = 0, i;
  for (i = 0; i < (bids || []).length; i++) bidQ += parseFloat(bids[i][1]);
  for (i = 0; i < (asks || []).length; i++) askQ += parseFloat(asks[i][1]);
  return { bidQ: bidQ, askQ: askQ };
}

/**
 * bids 价高→低、asks 价低→高；refMid 为对比竖线锚定价（两侧累积在此闭合）
 * opts.cumInQuote：true=累计 USDT（价×量），false=累计基础资产数量（仅量，适用于 USDT 计价现货）
 */
function buildCumulativeDepthPts(bids, asks, refMid, opts) {
  opts = opts || {};
  var cumInQuote = opts.cumInQuote !== false;
  if (!bids || !bids.length || !asks || !asks.length) return null;
  var bestBid = parseFloat(bids[0][0]), bestAsk = parseFloat(asks[0][0]);
  var midUse = (refMid > 0 && isFinite(refMid)) ? refMid : (bestBid + bestAsk) / 2;
  var bidsAsc = bids.slice().sort(function(a, b) { return parseFloat(a[0]) - parseFloat(b[0]); });
  var asksAsc = asks.slice().sort(function(a, b) { return parseFloat(a[0]) - parseFloat(b[0]); });
  var i, cum, ptsB = [], ptsA = [];
  cum = 0;
  for (i = bidsAsc.length - 1; i >= 0; i--) {
    var qb = parseFloat(bidsAsc[i][1]);
    cum += cumInQuote ? parseFloat(bidsAsc[i][0]) * qb : qb;
    ptsB.push({ p: parseFloat(bidsAsc[i][0]), c: cum });
  }
  ptsB.reverse();
  cum = 0;
  for (i = 0; i < asksAsc.length; i++) {
    var qa = parseFloat(asksAsc[i][1]);
    cum += cumInQuote ? parseFloat(asksAsc[i][0]) * qa : qa;
    ptsA.push({ p: parseFloat(asksAsc[i][0]), c: cum });
  }
  var pMin = ptsB.length ? ptsB[0].p : bestBid;
  var pMax = ptsA.length ? ptsA[ptsA.length - 1].p : bestAsk;
  if (!(pMax > pMin)) pMax = pMin * 1.001;
  pMin = Math.min(pMin, midUse * 0.9995);
  pMax = Math.max(pMax, midUse * 1.0005);
  var maxC = Math.max(ptsB.length ? ptsB[ptsB.length - 1].c : 0, ptsA.length ? ptsA[ptsA.length - 1].c : 0, 1);
  return { ptsB: ptsB, ptsA: ptsA, pMin: pMin, pMax: pMax, maxC: maxC, bestBid: bestBid, bestAsk: bestAsk, midUse: midUse, cumInQuote: cumInQuote };
}

/** 当前价窗内累积量的最大值，用于纵轴缩放（避免横轴收窄后曲线仍被全簿 max 压扁） */
function maxDepthCumInPriceWindow(ptsB, ptsA, pLo, pHi) {
  var m = 0;
  function scan(pts) {
    (pts || []).forEach(function(pt) {
      if (pt.p >= pLo && pt.p <= pHi && pt.c > m) m = pt.c;
    });
  }
  scan(ptsB);
  scan(ptsA);
  return m > 0 ? m : 0;
}

/** USDT 等稳定币计价现货：深度对比图用基础币累计量，而非价×量(USDT)；支持 BTC_USDT 与 BTCUSDT */
function depthCompareUseBaseQty(symbol) {
  var parts = String(symbol || '').split('_');
  if (parts.length >= 2) {
    var q = parts[parts.length - 1].toUpperCase();
    if (q === 'USDT' || q === 'USDC' || q === 'BUSD' || q === 'FDUSD' || q === 'TUSD') return true;
  }
  var c = String(symbol || '').replace(/_/g, '').toUpperCase();
  var quotes = ['USDT', 'USDC', 'BUSD', 'FDUSD', 'TUSD'];
  for (var qi = 0; qi < quotes.length; qi++) {
    var suf = quotes[qi];
    if (c.length > suf.length && c.endsWith(suf)) return true;
  }
  return false;
}

/** 展示名如 BTC */
function depthCompareBaseAssetFromSymbol(symbol) {
  var parts = String(symbol || '').split('_');
  if (parts.length >= 2) {
    var q = parts[parts.length - 1].toUpperCase();
    if (q === 'USDT' || q === 'USDC' || q === 'BUSD' || q === 'FDUSD' || q === 'TUSD') {
      return (parts[0] || '币').toUpperCase();
    }
  }
  var c = String(symbol || '').replace(/_/g, '').toUpperCase();
  if (c.length > 4 && c.endsWith('USDT')) return c.slice(0, -4);
  return '币';
}

/** 与 calcDepthBandUSDT 对称，但统计基础资产数量（币） */
function calcDepthBandBaseQty(bids, asks, mid, frac) {
  if (!(mid > 0) || !(frac >= 0)) return { bid: 0, ask: 0 };
  var low = mid * (1 - frac), high = mid * (1 + frac);
  var bidQ = 0, askQ = 0, i, p;
  for (i = 0; i < bids.length; i++) {
    p = parseFloat(bids[i][0]);
    if (p >= low && p <= mid) bidQ += parseFloat(bids[i][1]);
  }
  for (i = 0; i < asks.length; i++) {
    p = parseFloat(asks[i][0]);
    if (p >= mid && p <= high) askQ += parseFloat(asks[i][1]);
  }
  return { bid: bidQ, ask: askQ };
}

function renderDepthChartsFooter(ourBids, ourAsks, ourMid, bnBids, bnAsks, bnMid, stats) {
  var footOur = document.getElementById('depthOurFoot');
  var footBn = document.getElementById('depthBnFoot');
  var stItem = getItem(curPid);
  var baseLab = stItem ? depthCompareBaseAssetFromSymbol(stItem.symbol) : '币';
  var useBaseFoot = stItem && depthCompareUseBaseQty(stItem.symbol);
  if (footOur) {
    if (ourBids && ourBids.length && ourAsks && ourAsks.length) {
      var bestBid = parseFloat(ourBids[0][0]), bestAsk = parseFloat(ourAsks[0][0]);
      var mp = (ourMid > 0 && isFinite(ourMid)) ? ourMid : (bestBid + bestAsk) / 2;
      var t = sumBookSidesUSDT(ourBids, ourAsks);
      var tq = sumBookSidesBaseQty(ourBids, ourAsks);
      var pv = pickFirstStat(stats, ['pv', 'PV', 'page_pv', 'pagePv']);
      var uv = pickFirstStat(stats, ['uv', 'UV', 'unique_visitor', 'unique_visitors', 'uniqueVisitor']);
      var on = pickFirstStat(stats, ['order_num', 'orderNum']);
      var row2 = '<div class="dof-row2">';
      if (pv != null || uv != null) {
        row2 += '<span class="dof-pvuv" title="来自 depth API data.stats（若后端未返回则显示 —）">PV ' + esc(String(pv != null ? pv : '—')) + ' · UV ' + esc(String(uv != null ? uv : '—')) + '</span>';
      }
      if (useBaseFoot) {
        row2 += '<span title="全簿买/卖侧基础资产数量（' + escAttr(baseLab) + '），与曲线一致">总买 ' + esc(formatDepthCompact(tq.bidQ)) + ' · 总卖 ' + esc(formatDepthCompact(tq.askQ)) + ' ' + esc(baseLab) + '</span>';
      } else {
        row2 += '<span title="全簿买/卖侧累计 USDT">总买 ' + esc(formatDepthCompact(t.bidU)) + ' · 总卖 ' + esc(formatDepthCompact(t.askU)) + '</span>';
      }
      if (on != null) row2 += ' · <span title="stats.order_num">挂单 ' + esc(String(on)) + '</span>';
      row2 += '</div>';
      footOur.innerHTML = '<div class="dof-row1">' +
        '<span class="dof-ap">AP ' + esc(String(bestAsk)) + '</span>' +
        '<span class="dof-bp">BP ' + esc(String(bestBid)) + '</span>' +
        '<span class="dof-mp">MP ' + esc(String(+mp.toFixed(12)).replace(/(\.\d*?[1-9])0+$/, '$1').replace(/\.0+$/, '')) + '</span></div>' + row2;
    } else {
      footOur.innerHTML = '';
    }
  }
  if (footBn) {
    if (bnBids && bnBids.length && bnAsks && bnAsks.length) {
      var bb = parseFloat(bnBids[0][0]), ba = parseFloat(bnAsks[0][0]);
      var bmp = (bnMid > 0 && isFinite(bnMid)) ? bnMid : (bb + ba) / 2;
      footBn.innerHTML = '<span class="dof-bn-tag">Binance</span> AP ' + esc(String(ba)) + ' · BP ' + esc(String(bb)) + ' · Mid ' + esc(String(+bmp.toFixed(2)));
    } else {
      footBn.innerHTML = '<span class="dof-bn-tag">Binance</span> <span class="depth-meta-muted">暂无深度（需 REST 快照成功后再由 WS 同步）</span>';
    }
  }
}

function getDepthCompareRefMid(fallbackMid) {
  var inp = document.getElementById('depthCompareRefPrice');
  if (inp && String(inp.value).trim()) {
    var v = parseFloat(inp.value);
    if (isFinite(v) && v > 0) return v;
  }
  try {
    var s = sessionStorage.getItem(DEPTH_COMPARE_REF_KEY);
    if (s) {
      var v2 = parseFloat(s);
      if (isFinite(v2) && v2 > 0) return v2;
    }
  } catch (e) { void e; }
  return fallbackMid > 0 ? fallbackMid : 0;
}

function syncDepthCompareRefFromMid() {
  var m = window._depthLastMid;
  if (!(m > 0) && window._depthLastOurBids && window._depthLastOurAsks && window._depthLastOurBids.length && window._depthLastOurAsks.length) {
    m = (parseFloat(window._depthLastOurBids[0][0]) + parseFloat(window._depthLastOurAsks[0][0])) / 2;
  }
  var inp = document.getElementById('depthCompareRefPrice');
  if (inp && m > 0) {
    inp.value = String(+m.toFixed(8)).replace(/\.?0+$/, '');
    try { sessionStorage.setItem(DEPTH_COMPARE_REF_KEY, inp.value); } catch (e2) { void e2; }
  }
  renderDepthCompareChart();
}

function saveDepthCompareRefFromInput() {
  var inp = document.getElementById('depthCompareRefPrice');
  if (!inp) return;
  var v = parseFloat(inp.value);
  if (isFinite(v) && v > 0) {
    try { sessionStorage.setItem(DEPTH_COMPARE_REF_KEY, String(v)); } catch (e) { void e; }
  }
  renderDepthCompareChart();
}

function getDepthCompareSpanPct() {
  var el = document.getElementById('depthCompareSpanPct');
  if (el) {
    var n = parseFloat(el.value);
    if (isFinite(n)) return Math.max(DEPTH_COMPARE_SPAN_MIN, Math.min(DEPTH_COMPARE_SPAN_MAX, n));
  }
  try {
    var s = sessionStorage.getItem(DEPTH_COMPARE_SPAN_KEY);
    if (s != null && s !== '') {
      var n2 = parseFloat(s);
      if (isFinite(n2)) return Math.max(DEPTH_COMPARE_SPAN_MIN, Math.min(DEPTH_COMPARE_SPAN_MAX, n2));
    }
  } catch (e) { void e; }
  return DEPTH_COMPARE_SPAN_DEF;
}

function onDepthCompareSpanInput() {
  var el = document.getElementById('depthCompareSpanPct');
  if (!el) return;
  var n = parseFloat(el.value);
  if (!isFinite(n)) return;
  var clamped = Math.max(DEPTH_COMPARE_SPAN_MIN, Math.min(DEPTH_COMPARE_SPAN_MAX, n));
  if (clamped !== n) el.value = String(clamped);
  try { sessionStorage.setItem(DEPTH_COMPARE_SPAN_KEY, String(clamped)); } catch (e2) { void e2; }
  renderDepthCompareChart();
}

function restoreDepthCompareSpanInput() {
  var el = document.getElementById('depthCompareSpanPct');
  if (!el) return;
  var s = sessionStorage.getItem(DEPTH_COMPARE_SPAN_KEY);
  if (s != null && s !== '') {
    var n = parseFloat(s);
    if (isFinite(n)) {
      el.value = String(Math.max(DEPTH_COMPARE_SPAN_MIN, Math.min(DEPTH_COMPARE_SPAN_MAX, n)));
      return;
    }
  }
  el.value = String(DEPTH_COMPARE_SPAN_DEF);
}

function drawDepthBookOnCtx(ctx, ptsB, ptsA, xOf, yOf, padT, H, xRef, fillBid, fillAsk, strokeBid, strokeAsk) {
  var j;
  ctx.fillStyle = fillBid;
  ctx.beginPath();
  if (ptsB.length) {
    ctx.moveTo(xOf(ptsB[0].p), padT + H);
    for (j = 0; j < ptsB.length; j++) ctx.lineTo(xOf(ptsB[j].p), yOf(ptsB[j].c));
    ctx.lineTo(xRef, padT + H);
    ctx.closePath();
    ctx.fill();
  }
  ctx.fillStyle = fillAsk;
  ctx.beginPath();
  if (ptsA.length) {
    ctx.moveTo(xRef, padT + H);
    for (j = 0; j < ptsA.length; j++) ctx.lineTo(xOf(ptsA[j].p), yOf(ptsA[j].c));
    ctx.lineTo(xOf(ptsA[ptsA.length - 1].p), padT + H);
    ctx.closePath();
    ctx.fill();
  }
  ctx.strokeStyle = strokeBid;
  ctx.lineWidth = 1.1;
  ctx.beginPath();
  for (j = 0; j < ptsB.length; j++) {
    if (j === 0) ctx.moveTo(xOf(ptsB[j].p), yOf(ptsB[j].c));
    else ctx.lineTo(xOf(ptsB[j].p), yOf(ptsB[j].c));
  }
  ctx.stroke();
  ctx.strokeStyle = strokeAsk;
  ctx.beginPath();
  for (j = 0; j < ptsA.length; j++) {
    if (j === 0) ctx.moveTo(xOf(ptsA[j].p), yOf(ptsA[j].c));
    else ctx.lineTo(xOf(ptsA[j].p), yOf(ptsA[j].c));
  }
  ctx.stroke();
}

/** 铺单 + Binance 累积深度同坐标对比；竖线 = 可编辑参考价 */
function renderDepthCompareChart() {
  var cv = document.getElementById('depthCompareCanvas');
  if (!cv) return;
  var ob = window._depthLastOurBids || [], oa = window._depthLastOurAsks || [];
  var bb = window._depthLastBnBids || [], ba = window._depthLastBnAsks || [];
  var bmid = window._depthLastMid || 0;
  var inpRef = document.getElementById('depthCompareRefPrice');
  if (inpRef && !String(inpRef.value).trim() && bmid > 0) {
    try {
      var sv = sessionStorage.getItem(DEPTH_COMPARE_REF_KEY);
      if (sv) inpRef.value = sv;
      else inpRef.value = String(+bmid.toFixed(8)).replace(/\.?0+$/, '');
    } catch (e0) {
      inpRef.value = String(+bmid.toFixed(8)).replace(/\.?0+$/, '');
    }
  }
  var refMid = getDepthCompareRefMid(bmid);
  if (!(refMid > 0) && ob.length && oa.length) {
    refMid = (parseFloat(ob[0][0]) + parseFloat(oa[0][0])) / 2;
  }
  var dcItem = getItem(curPid);
  var dcSym = dcItem ? dcItem.symbol : '';
  var useBaseCurve = dcItem && depthCompareUseBaseQty(dcSym);
  var baseLabCurve = depthCompareBaseAssetFromSymbol(dcSym);
  var baseNumPrec = dcItem && dcItem.number_precision != null ? dcItem.number_precision : 8;
  var curveOpts = { cumInQuote: !useBaseCurve };
  var our = buildCumulativeDepthPts(ob, oa, refMid, curveOpts);
  var bn = (bb.length && ba.length) ? buildCumulativeDepthPts(bb, ba, refMid, curveOpts) : null;
  renderDepthChartsFooter(ob, oa, bmid, bb, ba, bmid, _lastOurDepthStats || {});

  var dpr = typeof window.devicePixelRatio === 'number' ? window.devicePixelRatio : 1;
  var cssW = cv.clientWidth || 720;
  if (cssW < 200) cssW = 720;
  var cssH = 240;
  cv.width = Math.floor(cssW * dpr);
  cv.height = Math.floor(cssH * dpr);
  cv.style.height = cssH + 'px';
  var ctx = cv.getContext('2d');
  if (!ctx) return;
  ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
  ctx.clearRect(0, 0, cssW, cssH);
  var padL = 44, padR = 52, padT = 18, padB = 32;
  var W = cssW - padL - padR, H = cssH - padT - padB;
  if (!our) {
    ctx.fillStyle = '#94a3b8';
    ctx.font = '12px system-ui,sans-serif';
    ctx.fillText('暂无 ' + MM_BRAND_OUR + ' 深度数据', padL, padT + 40);
    window._depthCompareMeta = null;
    return;
  }
  var spanPct = getDepthCompareSpanPct();
  var half = spanPct / 100;
  var pMin, pMax;
  if (refMid > 0 && isFinite(refMid)) {
    pMin = refMid * (1 - half);
    pMax = refMid * (1 + half);
  } else {
    pMin = our.pMin;
    pMax = our.pMax;
    if (bn) {
      pMin = Math.min(pMin, bn.pMin);
      pMax = Math.max(pMax, bn.pMax);
    }
    if (!(pMax > pMin)) pMax = pMin * 1.001;
  }
  var maxC = maxDepthCumInPriceWindow(our.ptsB, our.ptsA, pMin, pMax);
  if (bn) maxC = Math.max(maxC, maxDepthCumInPriceWindow(bn.ptsB, bn.ptsA, pMin, pMax));
  if (!(maxC > 0)) {
    maxC = Math.max(our.maxC || 0, bn ? (bn.maxC || 0) : 0, 1);
  }
  maxC = Math.max(maxC * 1.02, 1e-12);
  function xOf(price) {
    return padL + (price - pMin) / (pMax - pMin) * W;
  }
  function yOf(cumV) {
    return padT + H - (cumV / maxC) * H;
  }
  var xRef = xOf(refMid);
  xRef = Math.max(padL, Math.min(padL + W, xRef));
  ctx.save();
  ctx.beginPath();
  ctx.rect(padL, padT, W, H);
  ctx.clip();
  if (bn) {
    ctx.globalAlpha = 0.45;
    drawDepthBookOnCtx(ctx, bn.ptsB, bn.ptsA, xOf, yOf, padT, H, xRef, 'rgba(59,130,246,.45)', 'rgba(249,115,22,.45)', 'rgba(37,99,235,.95)', 'rgba(194,65,12,.95)');
    ctx.globalAlpha = 1;
  }
  drawDepthBookOnCtx(ctx, our.ptsB, our.ptsA, xOf, yOf, padT, H, xRef, 'rgba(16,185,129,.4)', 'rgba(239,68,68,.4)', 'rgba(5,150,105,.95)', 'rgba(220,38,38,.95)');
  ctx.restore();
  ctx.strokeStyle = 'rgba(15,23,42,.85)';
  ctx.lineWidth = 2;
  ctx.setLineDash([4, 3]);
  ctx.beginPath();
  ctx.moveTo(xRef, padT);
  ctx.lineTo(xRef, padT + H);
  ctx.stroke();
  ctx.setLineDash([]);
  ctx.fillStyle = '#64748b';
  ctx.font = '9px system-ui,sans-serif';
  ctx.textAlign = 'center';
  ctx.fillText('价格（绿/红=' + MM_BRAND_OUR + ' 蓝/橙=Binance）', cssW / 2, cssH - 8);
  ctx.save();
  ctx.translate(12, padT + H / 2);
  ctx.rotate(-Math.PI / 2);
  ctx.textAlign = 'center';
  ctx.fillText(useBaseCurve ? ('累计 ' + baseLabCurve) : '累计 USDT', 0, 0);
  ctx.restore();
  ctx.textAlign = 'left';
  ctx.fillText(formatDepthBandVal(maxC, useBaseCurve, baseNumPrec), padL, padT - 2);
  ctx.fillText('0', padL, padT + H + 14);
  ctx.textAlign = 'right';
  ctx.fillText(String(+pMin.toFixed(6)), padL, padT + H + 14);
  ctx.textAlign = 'right';
  ctx.fillText(String(+pMax.toFixed(6)), padL + W, padT + H + 14);
  ctx.fillStyle = '#0f172a';
  ctx.font = 'bold 9px system-ui,sans-serif';
  ctx.textAlign = 'center';
  ctx.fillText('参考价 ' + formatDepthPriceTip(refMid), xRef, padT - 4);

  if (cv.dataset.depthCmpBound !== '1') {
    cv.dataset.depthCmpBound = '1';
    cv.addEventListener('mousemove', onDepthCompareCanvasMove);
    cv.addEventListener('mouseleave', onDepthCompareCanvasLeave);
  }
  window._depthCompareMeta = {
    refMid: refMid,
    pMin: pMin,
    pMax: pMax,
    maxC: maxC,
    ourMid: bmid,
    padL: padL,
    padT: padT,
    W: W,
    H: H,
    cssW: cssW,
    cssH: cssH,
    hasBn: !!bn,
    tooltipBaseQty: useBaseCurve,
    baseLabel: baseLabCurve,
    baseNumberPrec: baseNumPrec
  };
}

function onDepthCompareCanvasLeave() {
  var tip = document.getElementById('depthOurTooltip');
  if (tip) tip.style.display = 'none';
}

function onDepthCompareCanvasMove(ev) {
  var meta = window._depthCompareMeta;
  var tip = document.getElementById('depthOurTooltip');
  var cv = document.getElementById('depthCompareCanvas');
  if (!meta || !tip || !cv) return;
  var rect = cv.getBoundingClientRect();
  var mx = ev.clientX - rect.left;
  var my = ev.clientY - rect.top;
  var price = meta.pMin + (mx - meta.padL) / meta.W * (meta.pMax - meta.pMin);
  if (price < meta.pMin || price > meta.pMax || mx < meta.padL || mx > meta.padL + meta.W) {
    tip.style.display = 'none';
    return;
  }
  var lines = [];
  lines.push('<b>' + formatDepthPriceTip(price) + '</b>');
  lines.push('对比参考价 <b>' + formatDepthPriceTip(meta.refMid) + '</b>');
  lines.push('— ' + MM_BRAND_OUR + ' —');
  var bandMid = meta.refMid > 0 && isFinite(meta.refMid) ? meta.refMid : (meta.ourMid > 0 ? meta.ourMid : 0);
  var bandFn = meta.tooltipBaseQty ? calcDepthBandBaseQty : calcDepthBandUSDT;
  var unitHint = meta.tooltipBaseQty ? (' ' + (meta.baseLabel || '币')) : ' USDT';
  var precTip = meta.baseNumberPrec != null ? meta.baseNumberPrec : 8;
  DEPTH_COVERAGE_TIERS.forEach(function(tier) {
    var o = bandFn(window._depthLastOurBids || [], window._depthLastOurAsks || [], bandMid, tier.frac);
    lines.push(formatBandPctForTip(tier.frac) + ' : ' + formatDepthBandVal(o.bid, meta.tooltipBaseQty, precTip) + ' / ' + formatDepthBandVal(o.ask, meta.tooltipBaseQty, precTip) + unitHint);
  });
  if (meta.hasBn) {
    lines.push('— Binance —');
    DEPTH_COVERAGE_TIERS.forEach(function(tier) {
      var b = bandFn(window._depthLastBnBids || [], window._depthLastBnAsks || [], bandMid, tier.frac);
      lines.push(formatBandPctForTip(tier.frac) + ' : ' + formatDepthBandVal(b.bid, meta.tooltipBaseQty, precTip) + ' / ' + formatDepthBandVal(b.ask, meta.tooltipBaseQty, precTip) + unitHint);
    });
  }
  tip.innerHTML = lines.join('<br>');
  tip.style.display = 'block';
  tip.style.left = (ev.clientX + 12) + 'px';
  tip.style.top = (ev.clientY + 12) + 'px';
}

/** @deprecated 使用 renderDepthCompareChart */
function renderAutonomousDepthChart(mid, bids, asks) {
  void mid;
  void bids;
  void asks;
  renderDepthCompareChart();
}

function switchDepthTab(name) {
  document.querySelectorAll('.depth-tab').forEach(function(b) {
    b.classList.toggle('active', b.getAttribute('data-depth-tab') === name);
  });
  document.querySelectorAll('.depth-tab-pane').forEach(function(p) {
    p.classList.toggle('active', p.getAttribute('data-depth-pane') === name);
  });
  if (name === 'ourdepth' && window._depthLastOurBids) {
    setTimeout(function() { renderDepthCompareChart(); }, 30);
  }
}

function normDepthRows(arr, limit) {
  limit = limit || 200;
  return (arr || []).slice(0, limit).map(function(r) {
    if (Array.isArray(r)) return [parseFloat(r[0]), parseFloat(r[1])];
    return [parseFloat(r.price || 0), parseFloat(r.over_qty || r.qty || 0)];
  }).filter(function(r) { return r[0] > 0 && r[1] > 0; });
}

/** 自主 depth 原始委托行（优先 data.depth.bid/ask 对象数组；否则退化为 asks/bids） */
var DEPTH_ORDER_ROWS_CAP = 20000;

function depthOrderRowPrice(r) {
  if (r == null) return NaN;
  if (Array.isArray(r)) return parseFloat(r[0]);
  var p = r.price != null ? r.price : r.Price;
  return parseFloat(p != null ? p : 0);
}

function extractDepthOrderRows(d) {
  if (!d || !depthListResponseOk(d)) return { bids: [], asks: [] };
  var data = d.data;
  if (!data) return { bids: [], asks: [] };
  var rawAsk = (data.depth && data.depth.ask && data.depth.ask.length) ? data.depth.ask : (data.asks || []);
  var rawBid = (data.depth && data.depth.bid && data.depth.bid.length) ? data.depth.bid : (data.bids || []);
  return {
    bids: (rawBid || []).slice(0, DEPTH_ORDER_ROWS_CAP),
    asks: (rawAsk || []).slice(0, DEPTH_ORDER_ROWS_CAP)
  };
}

/** 统计指定侧委托中，成交价落在 [loStr,hiStr]（绝对价，闭区间）的条数 */
function countDepthOrdersInAbsRange(sideRows, loStr, hiStr) {
  var lo = parseFloat(loStr), hi = parseFloat(hiStr);
  if (!isFinite(lo) || !isFinite(hi)) return null;
  var a = Math.min(lo, hi), b = Math.max(lo, hi);
  var cnt = 0;
  (sideRows || []).forEach(function(r) {
    var p = depthOrderRowPrice(r);
    if (!isFinite(p) || p <= 0) return;
    if (p >= a && p <= b) cnt++;
  });
  return cnt;
}

/**
 * 仅更新 Box 表「委笔数」旁命中数，不触发 renderDetail。
 * 依赖 _lastOurDepth 与当前对标价计算各层绝对区间。
 */
function updateBoxTableDepthHits() {
  var item = getItem(curPid);
  var tb = document.querySelector('#detail .box-tbl tbody');
  if (!item || !tb) return;
  var d = _lastOurDepth;
  var orows = extractDepthOrderRows(d);
  var ep = getEpEntry(item.symbol_id);
  var benchMidStr = ep ? pickBenchMidStr(ep, item.benchmark_exchange) : '';
  var boxes = D.boxes[item.pid] || [];
  var hasDepth = depthListResponseOk(d);
  boxes.forEach(function(box) {
    var bid = String(box.box_id);
    var el = tb.querySelector('.box-depth-hit[data-box-id="' + bid.replace(/\\/g, '\\\\').replace(/"/g, '\\"') + '"]');
    if (!el) return;
    var spread = realAbsoluteSpreadFromPriceFloat(box.price_float, benchMidStr);
    if (!hasDepth) {
      el.textContent = '—';
      el.title = '尚无有效自主 depth 响应，请刷新深度';
      el.classList.remove('box-depth-hit-warn', 'box-depth-hit-ok');
      return;
    }
    if (!spread || !spread.loAbs || !spread.hiAbs) {
      el.textContent = '—';
      el.title = '无法计算本层绝对价区间（需有效对标 Mid 与 price_float）';
      el.classList.remove('box-depth-hit-warn', 'box-depth-hit-ok');
      return;
    }
    var side = (box.direction == 1 || box.direction == '1') ? 'bid' : 'ask';
    var rawRows = side === 'bid' ? orows.bids : orows.asks;
    var n = countDepthOrdersInAbsRange(rawRows, spread.loAbs, spread.hiAbs);
    if (n == null) {
      el.textContent = '—';
      el.title = '';
      return;
    }
    el.textContent = String(n);
    var cfg = parseInt(String(box.trust_num || '').trim(), 10);
    var sideLab = side === 'bid' ? '买' : '卖';
    el.title = '自主 depth（data.depth.' + (side === 'bid' ? 'bid' : 'ask') + '）中，' + sideLab + '侧委托价落在绝对区间 ['
      + spread.loAbs + ', ' + spread.hiAbs + '] 的笔数：' + n
      + '。与配置委笔数对比；无 depth 子结构时退化为 asks/bids 档条计数。';
    el.classList.remove('box-depth-hit-warn', 'box-depth-hit-ok');
    if (isFinite(cfg) && cfg > 0) {
      if (n < cfg) el.classList.add('box-depth-hit-warn');
      else if (n >= cfg) el.classList.add('box-depth-hit-ok');
    }
  });
}

function updateBoxDepthDistribution() {
  var item = getItem(curPid);
  var tb = document.querySelector('#detail .box-tbl tbody');
  if (!item || !tb) return;
  var ourB = window._depthLastOurBids || [];
  var ourA = window._depthLastOurAsks || [];
  var ep = getEpEntry(item.symbol_id);
  var benchMidStr = ep ? pickBenchMidStr(ep, item.benchmark_exchange) : '';
  var useBase = depthCompareUseBaseQty(item.symbol);
  var numPrec = item.number_precision != null ? item.number_precision : 8;
  var baseAsset = depthCompareBaseAssetFromSymbol(item.symbol);
  var boxes = D.boxes[item.pid] || [];
  var hasData = ourB.length > 0 || ourA.length > 0;

  var allQty = [];
  var boxStats = [];
  boxes.forEach(function(box) {
    var spread = realAbsoluteSpreadFromPriceFloat(box.price_float, benchMidStr);
    if (!spread || !spread.loAbs || !spread.hiAbs || !hasData) {
      boxStats.push(null);
      return;
    }
    var side = (box.direction == 1 || box.direction == '1') ? 'bid' : 'ask';
    var qty = qtyInRangeOnBookSide(ourB, ourA, spread.loAbs, spread.hiAbs, side);
    var cnt = 0;
    var rows = side === 'bid' ? ourB : ourA;
    var lo = parseFloat(spread.loAbs), hi = parseFloat(spread.hiAbs);
    var a = Math.min(lo, hi), b = Math.max(lo, hi);
    for (var i = 0; i < rows.length; i++) {
      var p = parseFloat(rows[i][0]);
      if (p >= a && p <= b) cnt++;
    }
    allQty.push(qty);
    boxStats.push({ qty: qty, cnt: cnt, side: side, lo: spread.loAbs, hi: spread.hiAbs });
  });

  var maxQty = 0;
  for (var i = 0; i < allQty.length; i++) {
    if (allQty[i] > maxQty) maxQty = allQty[i];
  }

  boxes.forEach(function(box, idx) {
    var cell = tb.querySelector('.box-depth-dist[data-box-id="' + String(box.box_id) + '"]');
    if (!cell) return;
    var st = boxStats[idx];
    if (!st) {
      cell.innerHTML = '<span class="depth-dist-placeholder">—</span>';
      cell.title = '';
      return;
    }
    var barPct = maxQty > 0 ? Math.min(100, (st.qty / maxQty) * 100) : 0;
    var qFmt = formatDepthBandVal(st.qty, true, numPrec);
    var sideLab = st.side === 'bid' ? '买' : '卖';
    var barColor = st.side === 'bid' ? 'var(--green)' : 'var(--red)';

    var h = '<div class="depth-dist-wrap">';
    h += '<div class="depth-dist-bar" style="width:'+barPct+'%;background:'+barColor+'"></div>';
    h += '<span class="depth-dist-lbl">'+esc(qFmt)+' '+esc(baseAsset)+'</span>';
    h += '</div>';
    h += '<span class="depth-dist-cnt">'+st.cnt+' 笔</span>';
    cell.innerHTML = h;
    cell.title = sideLab + '侧 [' + st.lo + ' ~ ' + st.hi + '] 内：' + st.cnt + ' 笔，合计 ' + qFmt + ' ' + baseAsset;
  });
}

/** 铺单 depth 接口常见 status 为数字 200 或字符串 "200"，严格 === 会导致整簿为空 */
function depthListResponseOk(d) {
  if (!d || d.data == null) return false;
  var s = d.status;
  return s === 200 || s === '200' || Number(s) === 200;
}

function extractOurBook(d) {
  if (!d || !depthListResponseOk(d)) return {bids:[], asks:[], mid:0, stats:{}};
  var data = d.data;
  var stats = data.stats || {};
  var mid = parseFloat(stats.mark_price || 0);
  var rawAsk = (data.depth && data.depth.ask && data.depth.ask.length) ? data.depth.ask : (data.asks || []);
  var rawBid = (data.depth && data.depth.bid && data.depth.bid.length) ? data.depth.bid : (data.bids || []);
  var asks = normDepthRows(rawAsk, OUR_DEPTH_BOOK_ROW_LIMIT).sort(function(a,b){ return a[0]-b[0]; });
  var bids = normDepthRows(rawBid, OUR_DEPTH_BOOK_ROW_LIMIT).sort(function(a,b){ return b[0]-a[0]; });
  if (!(mid > 0) && bids.length && asks.length) {
    mid = (bids[0][0] + asks[0][0]) / 2;
  }
  return {bids: bids, asks: asks, mid: mid, stats: stats};
}

function updateDepthOverviewPanel() {
  var item = getItem(curPid);
  if (!item) return;
  var useBase = depthCompareUseBaseQty(item.symbol);
  var numPrec = item.number_precision != null ? item.number_precision : 8;
  var unit = useBase ? depthCompareBaseAssetFromSymbol(item.symbol) : 'USDT';
  var fmtV = function(n) { return formatDepthBandVal(n, useBase, numPrec); };

  var goalEl = document.getElementById('depthTargetGoalPct');
  var goalPct = goalEl ? parseFloat(goalEl.value) : 30;
  if (!isFinite(goalPct)) goalPct = 30;
  goalPct = Math.max(0, Math.min(100, goalPct));
  var goalFrac = goalPct / 100;

  var els = {
    tgtBuy: document.getElementById('dovTgtBuy'),
    tgtSell: document.getElementById('dovTgtSell'),
    tgtPct: document.getElementById('dovTgtPct'),
    ourBuy: document.getElementById('dovOurBuy'),
    ourSell: document.getElementById('dovOurSell'),
    ourPct: document.getElementById('dovOurPct'),
    bnBuy: document.getElementById('dovBnBuy'),
    bnSell: document.getElementById('dovBnSell')
  };

  var snap = window._lastDepthRatio;
  var bmid = window._depthLastMid || 0;
  var ourB = window._depthLastOurBids || [];
  var ourA = window._depthLastOurAsks || [];
  var bnB = window._depthLastBnBids || [];
  var bnA = window._depthLastBnAsks || [];
  var bandFn = pickDepthBandFn(useBase);

  var o1 = { bid: 0, ask: 0 };
  var b1 = { bid: 0, ask: 0 };

  var bandFrac = getDepthBandFrac();
  var bandLbl = getDepthBandLabel(bandFrac);

  var dovTgtTitle = document.querySelector('#depthOverviewPanel .depth-ov-tgt .depth-ov-title');
  var dovOurTitle = document.querySelector('#depthOverviewPanel .depth-ov-our .depth-ov-title');
  var dovBnTitle = document.querySelector('#depthOverviewPanel .depth-ov-bn .depth-ov-title');
  if (dovTgtTitle) dovTgtTitle.textContent = '🎯 深度目标 (±' + bandLbl + ')';
  if (dovOurTitle) dovOurTitle.textContent = '🔵 ' + MM_BRAND_OUR + ' 实际 (±' + bandLbl + ')';
  if (dovBnTitle) dovBnTitle.textContent = '🟡 Binance (±' + bandLbl + ')';

  if (bmid > 0 && (ourB.length || ourA.length)) {
    o1 = bandFn(ourB, ourA, bmid, bandFrac);
    if (els.ourBuy) els.ourBuy.textContent = '买 ' + fmtV(o1.bid) + ' ' + unit;
    if (els.ourSell) els.ourSell.textContent = '卖 ' + fmtV(o1.ask) + ' ' + unit;
  } else {
    if (els.ourBuy) els.ourBuy.textContent = '买 —';
    if (els.ourSell) els.ourSell.textContent = '卖 —';
  }
  if (els.ourPct && snap && snap.rMin != null) {
    els.ourPct.textContent = 'Axon/币安 ' + snap.rMin.toFixed(1) + '%';
  }

  if (bmid > 0 && (bnB.length || bnA.length)) {
    b1 = bandFn(bnB, bnA, bmid, bandFrac);
    if (els.bnBuy) els.bnBuy.textContent = '买 ' + fmtV(b1.bid) + ' ' + unit;
    if (els.bnSell) els.bnSell.textContent = '卖 ' + (b1.ask > 0 ? fmtV(b1.ask) : '0') + ' ' + unit;
  } else {
    if (els.bnBuy) els.bnBuy.textContent = '买 —';
    if (els.bnSell) els.bnSell.textContent = '卖 —';
  }

  var tgtBid = b1.bid * goalFrac;
  var tgtAsk = b1.ask * goalFrac;
  if (els.tgtBuy) els.tgtBuy.textContent = (bmid > 0) ? '买 ' + (tgtBid > 0 ? fmtV(tgtBid) : '0') + ' ' + unit : '买 —';
  if (els.tgtSell) els.tgtSell.textContent = (bmid > 0) ? '卖 ' + (tgtAsk > 0 ? fmtV(tgtAsk) : '0') + ' ' + unit : '卖 —';

  if (els.tgtPct) {
    if (tgtBid > 0 || tgtAsk > 0) {
      var minTgt = Math.min(tgtBid || Infinity, tgtAsk || Infinity);
      var minOur = Math.min(o1.bid || 0, o1.ask || 0);
      if (minTgt > 0 && minTgt < Infinity && minOur > 0) {
        var fillPct = (minOur / minTgt) * 100;
        els.tgtPct.textContent = '完成 ' + fillPct.toFixed(1) + '%';
        els.tgtPct.style.color = fillPct >= 90 ? 'var(--green)' : (fillPct >= 50 ? 'var(--yellow)' : 'var(--red)');
      } else {
        els.tgtPct.textContent = '';
      }
    } else {
      els.tgtPct.textContent = '';
    }
  }
}

function renderDetail() {
  var item = getItem(curPid);
  if (!item) { document.getElementById('detail').innerHTML = '<div class="empty">请选择一个策略</div>'; return; }

  var sym = (item.symbol||'').toUpperCase().replace('_','/');
  var isOn = item.status==1;
  var isHedge = item.hedge_mode==1;
  var boxes = D.boxes[item.pid] || [];
  var sellBoxes = boxes.filter(function(b){return b.direction==-1||b.direction=='-1';});
  var buyBoxes  = boxes.filter(function(b){return b.direction==1||b.direction=='1';});
  var tickStr = tickDecimalStr(item.price_precision);
  var ep = getEpEntry(item.symbol_id);
  var benchMidStr = ep ? pickBenchMidStr(ep, item.benchmark_exchange) : '';
  var benchMid = benchMidStr ? parseFloat(benchMidStr) : null;

  var html = '';

  html += '<div class="info-bar">';
  html += '<span class="info-sym">'+esc(sym)+'</span>';
  html += '<span class="info-sid">SID:'+item.symbol_id+' · PID:'+item.pid+'</span>';
  html += '<span class="info-tag '+(isOn?'info-tag-on':'info-tag-off')+'">'+(isOn?'● 运行中':'● 已关闭')+'</span>';
  html += '<span class="info-tag '+(isHedge?'info-tag-hedge':'info-tag-self')+'">'+(isHedge?'对冲模式':'自主做市')+'</span>';
  html += '<span class="info-tag" style="background:'+(item.is_knock==1?'var(--green-bg)':'var(--bg4)')+';color:'+(item.is_knock==1?'var(--green)':'var(--text3)')+'">'+(item.is_knock==1?'● 敲单开':'○ 敲单关')+'</span>';
  html += '</div>';

  // 对标价（exchangePriceList）
  html += '<div class="market-card" id="epCard">';
  html += '<div class="market-head"><h4>🏦 对标价格 · exchangePriceList</h4>';
  html += '<button class="btn btn-ghost" style="font-size:11px;padding:4px 10px" onclick="refreshEpBlock()">🔄 刷新对标</button></div>';
  html += '<div id="epBlockInner">';
  if (ep && ep.price) {
    var chips = '';
    var epPrec = clampNumberPrecision(item.price_precision);
    Object.keys(ep.price).forEach(function(ex) {
      var p = ep.price[ex];
      chips += '<span class="ep-chip">'+esc(ex)+' <span class="ep-a">'+esc(formatEpListPrice(p.ask, item.price_precision))+'</span>/<span class="ep-b">'+esc(formatEpListPrice(p.bid, item.price_precision))+'</span></span>';
    });
    html += '<div class="ep-compact">';
    html += '<div class="ep-line1"><b>'+esc(ep.symbol||sym)+'</b>';
    if (benchMidStr) html += ' · Mid <span class="ep-mid" title="按策略 price_precision='+escAttr(String(epPrec))+' 截取展示">'+esc(formatEpListPrice(benchMidStr, item.price_precision))+'</span>';
    html += ' · 步长 <code>'+esc(tickStr)+'</code> · price_precision <b>'+esc(String(item.price_precision))+'</b></div>';
    html += '<div class="ep-chips">'+chips+'</div>';
    html += '</div>';
  } else {
    html += '<div class="pct-hint" style="padding:10px 14px">暂无对标，点击「刷新对标」拉取 exchangePriceList。</div>';
  }
  html += '</div></div>';

  // 深度对比（选项卡：柱状 / 多档覆盖 / 自主深度曲线）
  html += '<div class="market-card">';
  html += '<div class="market-head"><h4 title="配置预估、自主实际深度与币安深度的对比概览">📊 深度对比 · '+esc(MM_BRAND_OUR)+' vs Binance</h4>';
  html += '<span class="ws-dot on" title="币安深度：PHP 代理 REST 全量快照（5000 档）"></span>';
  html += '<button class="btn btn-ghost" style="font-size:11px;padding:4px 10px;margin-left:auto" onclick="refreshDepthNow()">🔄 刷新深度</button></div>';
  // 深度概览面板（目标 vs Axon 实际 vs 币安）
  html += '<div id="depthOverviewPanel" class="depth-overview">';
  html += '<div class="depth-overview-grid">';
  html += '<div class="depth-ov-col depth-ov-tgt"><div class="depth-ov-title">🎯 深度目标</div><div class="depth-ov-buy" id="dovTgtBuy">买 —</div><div class="depth-ov-sell" id="dovTgtSell">卖 —</div><div class="depth-ov-pct" id="dovTgtPct"></div></div>';
  html += '<div class="depth-ov-col depth-ov-our"><div class="depth-ov-title">🔵 '+esc(MM_BRAND_OUR)+' 实际</div><div class="depth-ov-buy" id="dovOurBuy">买 —</div><div class="depth-ov-sell" id="dovOurSell">卖 —</div><div class="depth-ov-pct" id="dovOurPct"></div></div>';
  html += '<div class="depth-ov-col depth-ov-bn"><div class="depth-ov-title">🟡 Binance</div><div class="depth-ov-buy" id="dovBnBuy">买 —</div><div class="depth-ov-sell" id="dovBnSell">卖 —</div><div class="depth-ov-pct" id="dovBnPct"></div></div>';
  html += '</div></div>';

  html += '<div class="depth-meta-bar" id="depthBookMeta"><span class="depth-meta-muted">刷新深度后显示档位与最远价格偏离</span></div>';
  html += '<div class="ratio-row">';
  html += '<span>较小侧：<span class="ratio-val" id="depthRatioVal">—</span></span>';
  html += '<label style="margin-left:12px">对比带宽 <select id="depthBandSelect" class="k-step-select" onchange="onDepthBandChange()" title="深度对比的价格带宽">';
  var _curBandFrac = getDepthBandFrac();
  DEPTH_BAND_OPTIONS.forEach(function(opt) {
    html += '<option value="' + opt.frac + '"' + (opt.frac === _curBandFrac ? ' selected' : '') + '>±' + opt.label + '</option>';
  });
  html += '</select></label>';
  html += '<label title="仅作用于「覆盖」选项卡内条形图上的竖线刻度，与下方深度目标占比无关。" style="margin-left:12px">目标线 <input type="range" id="depthTargetPct" min="10" max="100" value="30" oninput="document.getElementById(\'depthTargetLbl\').textContent=this.value+\'%\';refreshDepthCoverageFromUI()"> <span id="depthTargetLbl">30%</span></label>';
  html += '</div>';
  html += '<div class="ratio-row depth-goal-row">';
  html += '<label>深度目标 <input type="number" id="depthTargetGoalPct" min="0" max="100" step="1" value="30" style="width:56px;margin-left:6px" oninput="onDepthGoalPctInput()"> %</label>';
  html += '<span id="depthRatioBreakdown" class="depth-ratio-brk"></span>';
  html += '</div>';

  html += '<div class="depth-tabs-bar">';
  html += '<button type="button" class="depth-tab active" data-depth-tab="coverage" onclick="switchDepthTab(\'coverage\')">API / Binance 覆盖</button>';
  html += '<button type="button" class="depth-tab" data-depth-tab="ourdepth" onclick="switchDepthTab(\'ourdepth\')">'+esc(MM_BRAND_OUR)+'/币安曲线</button>';
  html += '</div>';
  html += '<div class="depth-tab-body">';
  html += '<div class="depth-tab-pane active" data-depth-pane="coverage">';
  html += '<div class="depth-coverage-hint"><span class="depth-cov-lbl">多档覆盖</span> <span class="depth-help-ico" title="各档为距中间价对称带宽内的累计 USDT 深度；主百分比=min(买侧占比,卖侧占比)；B/S 为 '+escAttr(MM_BRAND_OUR)+' 相对币安单侧占比。万1=0.01%，万5=0.05%，千1=0.1%…">ⓘ</span></div>';
  html += '<div id="depthCoverageRows" class="depth-coverage-list"></div></div>';
  html += '<div class="depth-tab-pane" data-depth-pane="ourdepth">';
  html += '<div class="depth-compare-curve-bar">';
  html += '<label>对比参考价 <input type="number" id="depthCompareRefPrice" step="any" placeholder="默认盘口 Mid" title="两侧累积深度在此价闭合；可与实际 Mid 不同便于对齐观察" onchange="saveDepthCompareRefFromInput()"></label>';
  html += '<label title="价格横轴为「对比参考价」对称 ± 本百分比，与订单簿实际最远档无关">横轴 ± <input type="number" id="depthCompareSpanPct" min="'+DEPTH_COMPARE_SPAN_MIN+'" max="'+DEPTH_COMPARE_SPAN_MAX+'" step="1" value="'+DEPTH_COMPARE_SPAN_DEF+'" style="width:44px;margin:0 4px" oninput="onDepthCompareSpanInput()"> %</label>';
  html += '<button type="button" class="btn btn-ghost" style="font-size:11px;padding:4px 10px" onclick="syncDepthCompareRefFromMid()">同步 Mid</button>';
  html += '<button type="button" class="btn btn-primary" style="font-size:11px;padding:4px 10px" onclick="saveDepthCompareRefFromInput()">应用参考价</button>';
  html += '<span class="depth-compare-curve-hint" title="下层半透明为 Binance，上层为 '+escAttr(MM_BRAND_OUR)+'；虚线=参考价。USDT 等现货对纵轴与悬停为基准币累计量。">同图叠加对比 · 悬停看分带宽累计量</span>';
  html += '</div>';
  html += '<div class="depth-our-chart-wrap"><canvas id="depthCompareCanvas" width="720" height="240"></canvas></div>';
  html += '<div class="depth-our-foot" id="depthOurFoot"></div>';
  html += '<div class="depth-bn-foot" id="depthBnFoot"></div>';
  html += '<p class="depth-legend depth-legend-compact" style="padding:4px 10px 10px;margin:0" title="stats 含 pv/uv 时展示在 '+escAttr(MM_BRAND_OUR)+' 行；USDT 等现货对总买/卖为全簿基准币数量，否则为 USDT。">PV/UV 来自 depth API stats；总买、总卖为全簿累计（USDT 现货对为基准币量）</p>';
  html += '</div></div>';
  html += '<div id="depthOurTooltip" class="depth-our-tooltip"></div></div>';

  var knockOn = item.is_knock == 1;
  var stratTxt = (STRATEGY_MAP[item.strategy] || '') + (item.strategy != null ? ' ('+item.strategy+')' : '');
  html += '<div class="params-card">';
  html += '<div class="params-toolbar">';
  html += '<div class="params-brand">';
  html += '<span class="params-title">📋 策略参数</span>';
  html += '<div class="metric-row">';
  html += '<span class="metric-badge"><span class="mb-k">PID</span><span class="mb-v">'+item.pid+'</span></span>';
  html += '<span class="metric-badge"><span class="mb-k">SID</span><span class="mb-v">'+esc(String(item.symbol_id))+'</span></span>';
    html += '<span class="metric-badge"><span class="mb-k">价精</span><span class="mb-v">'+esc(String(item.price_precision))+'</span></span>';
    html += '<span class="metric-badge"><span class="mb-k">量精</span><span class="mb-v">'+esc(String(item.number_precision != null ? item.number_precision : '—'))+'</span></span>';
  html += '<span class="metric-badge"><span class="mb-k">账户</span><span class="mb-v">'+esc(String(item.maker_tag||'—'))+'</span></span>';
  html += '<span class="metric-badge"><span class="mb-k">对标</span><span class="mb-v">'+esc(String(item.benchmark_exchange||'—'))+'</span></span>';
  html += '<span class="metric-badge"><span class="mb-k">策略</span><span class="mb-v">'+esc(stratTxt||'—')+'</span></span>';
  html += '</div></div>';
  html += '<div class="params-quick-actions">';
  html += '<div class="quick-tog"><span class="quick-lbl">运行开关</span><label class="sw"><input type="checkbox" '+(isOn?'checked':'')+' onchange="quickToggle(\'list\','+item.pid+',this.checked?1:0,\'status\')"><span class="sl"></span></label></div>';
  html += '<div class="quick-tog"><span class="quick-lbl">敲单</span><label class="sw"><input type="checkbox" '+(knockOn?'checked':'')+' onchange="quickToggle(\'list\','+item.pid+',this.checked?1:0,\'is_knock\')"><span class="sl"></span></label></div>';
  html += '<button type="button" class="btn btn-primary btn-pill" onclick="openStrategyForm('+item.pid+')">⚙️ 统一修改参数</button>';
  html += '</div></div>';
  html += '<p class="params-foot">' + esc(MM_TEXT.paramsFoot) + '</p>';
  html += '</div>';

  html += '<div class="box-card">';
  html += '<div class="box-title-row">';
  html += '<div class="box-title-main">';
  html += '<span class="box-title-label">📦 Box 配置层</span>';
  html += '<span class="box-count box-count-sell">Sell '+sellBoxes.length+'</span>';
  html += '<span class="box-count box-count-buy">Buy '+buyBoxes.length+'</span>';
  html += '</div>';
  html += '<button type="button" class="btn-box-icon-refresh" onclick="loadData()" title="刷新数据">🔄</button>';
  html += '</div>';
  html += '<div class="box-toolbar box-toolbar-compact">';
  html += '<span class="box-toolbar-hint">固量：点击编辑或拖手柄；k 按深度目标对标币安；意图推测基于当前深度占比与目标差距。</span>';
  html += '<label class="box-k-step-lbl">k 步幅 <select id="kStepSelect" class="k-step-select" onchange="onKStepSelectChange()">';
  html += '<option value="0.01">±1%</option><option value="0.03">±3%</option><option value="0.05">±5%</option>';
  html += '<option value="0.08" selected>±8%</option><option value="0.15">±15%</option>';
  html += '<option value="0.25">±25%</option><option value="0.50">±50%</option>';
  html += '</select></label>';
  html += '<button type="button" class="btn btn-ghost btn-sm" onclick="batchApplyBoxKNumberFloat(event)" title="对当前表各行：有有效推 k 且固量合法则按 k 缩放并提交（过小跳过）">批量应用 k→固量</button>';
  html += '</div>';

  var pricePrecUi = clampNumberPrecision(item.price_precision);
  var boxesOrdered = sortBoxesForDisplay(boxes);

  if (boxes.length) {
    html += '<div style="overflow-x:auto"><table class="box-tbl"><thead><tr>';
    html += '<th>方向</th><th>层</th><th>委笔数<br><span class="th-sub">deep 命中 / 配置</span></th><th>价格区间<br><span class="th-sub">真实波动价（精度'+esc(String(pricePrecUi))+'）</span></th><th>相对 Mid%</th><th title="该档位价格区间内的自主深度委托量（刷新深度后更新）">深度分布</th><th>固量区间</th><th title="k = 深度目标(%) ÷ 本层价带内我方相对币安的深度占比；可调 k 后「应用」按比例缩放固量区间">k（对标深度）</th><th>变笔数</th><th>变量区间</th><th>过期</th><th>开关</th><th></th>';
    html += '</tr></thead><tbody>';
    boxesOrdered.forEach(function(box) {
      var isSell = (box.direction==-1||box.direction=='-1');
      var spread = realAbsoluteSpreadFromPriceFloat(box.price_float, benchMidStr);
      var ticks = countPriceGridStepsForBox(box.price_float, item.price_precision, benchMidStr);
      var pctTxt = '';
      if (benchMidStr && spread && spread.loAbs && spread.hiAbs) {
        pctTxt = pctBandFromAbsSpread(spread.loAbs, spread.hiAbs, benchMidStr);
      }
      var priceLine = formatPriceRangeDisplay(box.price_float);
      html += '<tr data-box-id="'+escAttr(String(box.box_id))+'">';
      html += '<td class="'+(isSell?'dir-sell':'dir-buy')+'">'+(isSell?'Sell':'Buy')+'</td>';
      html += '<td style="font-weight:700"><span class="editable" data-raw="'+escAttr(String(box.dom))+'" onclick="openBoxEdit('+box.box_id+',\'dom\',this)">'+box.dom+'</span></td>';
      html += '<td class="trust-ticks-cell"><span class="editable" data-raw="'+escAttr(String(box.trust_num))+'" onclick="openBoxEdit('+box.box_id+',\'trust_num\',this)">'+esc(String(box.trust_num))+'</span>';
      html += '<span class="ticks-inline" title="步长 '+esc(tickStr)+'">'+(ticks!=null?' '+ticks:'')+'</span>';
      html += '<span class="box-depth-hit" data-box-id="'+escAttr(String(box.box_id))+'" title="刷新深度后更新：自主 depth 委托落在本层绝对价区间的笔数">—</span></td>';
      html += '<td class="price-float-cell price-stack-cell">';
      html += '<div class="price-stack-row"><span class="editable" data-raw="'+escAttr(String(box.price_float||''))+'" onclick="openBoxEdit('+box.box_id+',\'price_float\',this)">'+esc(priceLine)+'</span></div>';
      if (spread && spread.loAbs && spread.hiAbs) {
        html += '<div class="price-stack-real"><span class="price-usd-range">'+esc(trimDecStrFixed(String(spread.loAbs), pricePrecUi))+' – '+esc(trimDecStrFixed(String(spread.hiAbs), pricePrecUi))+'</span></div>';
      } else {
        html += '<div class="price-stack-real"><span style="color:var(--text3)">—</span></div>';
      }
      html += '</td>';
      html += '<td style="font-size:11px;color:var(--text2)">'+esc(pctTxt||'—')+'</td>';
      html += '<td class="box-depth-dist" data-box-id="'+escAttr(String(box.box_id))+'"><span class="depth-dist-placeholder">—</span></td>';
      html += '<td class="box-nf-cell"><div class="box-nf-stack">';
      html += '<div class="box-nf-row">';
      html += '<button type="button" class="box-nf-drag" data-box-id="'+escAttr(String(box.box_id))+'" title="拖动：左缩右放（等比例）" aria-label="拖动调整固量">⠿</button>';
      html += '<span class="editable box-nf-val" data-raw="'+escAttr(String(box.number_float||''))+'" onclick="openBoxEdit('+box.box_id+',\'number_float\',this)">'+esc(box.number_float)+'</span>';
      html += '</div>';
      html += '<div class="box-nf-preview" data-box-id="'+escAttr(String(box.box_id))+'" title="按当前 k 与推 k 比例、经网格进位后的固量预览">按 k 固量：—</div>';
      html += '</div></td>';
      html += '<td class="box-k-cell"><div class="box-k-wrap">';
      html += '<div class="box-k-rec" data-box-id="'+escAttr(String(box.box_id))+'">—</div>';
      html += '<div class="box-k-intent" data-box-id="'+escAttr(String(box.box_id))+'"></div>';
      html += '<div class="box-k-row2">';
      html += '<button type="button" class="btn-k-step" data-box-id="'+escAttr(String(box.box_id))+'" data-dir="down" title="减小 k">−</button>';
      html += '<input type="number" class="box-k-input" data-box-id="'+escAttr(String(box.box_id))+'" step="0.001" min="0.001" value="" title="调节 k：调大则「应用」时固量放大，调小则缩小" />';
      html += '<button type="button" class="btn-k-step" data-box-id="'+escAttr(String(box.box_id))+'" data-dir="up" title="增大 k">+</button>';
      html += '<button type="button" class="btn-k-apply" data-box-id="'+escAttr(String(box.box_id))+'" title="按 k÷推 k 的比例缩放本行固量区间">应用</button>';
      html += '</div></div></td>';
      html += '<td><span class="editable" data-raw="'+escAttr(String(box.change_trust_num))+'" onclick="openBoxEdit('+box.box_id+',\'change_trust_num\',this)">'+box.change_trust_num+'</span></td>';
      html += '<td><span class="editable" data-raw="'+escAttr(String(box.change_number_float||''))+'" onclick="openBoxEdit('+box.box_id+',\'change_number_float\',this)">'+esc(box.change_number_float)+'</span></td>';
      html += '<td><span class="editable" data-raw="'+escAttr(String(box.change_survival_time||''))+'" onclick="openBoxEdit('+box.box_id+',\'change_survival_time\',this)">'+esc(box.change_survival_time)+'</span></td>';
      html += '<td><label class="sw"><input type="checkbox" '+(box.status==1?'checked':'')+' onchange="quickToggle(\'box\','+box.box_id+',this.checked?1:0)"><span class="sl"></span></label></td>';
      html += '<td><button type="button" class="btn-icon btn-icon-only" title="编辑整行" onclick="event.stopPropagation();openBoxForm('+box.box_id+')">✏️</button></td>';
      html += '</tr>';
    });
    html += '</tbody></table></div>';
  } else {
    html += '<div style="padding:20px;text-align:center;color:var(--text3)">暂无 Box 配置</div>';
  }
  html += '</div>';

  document.getElementById('detail').innerHTML = html;
  restoreDepthGoalPctInput();
  restoreDepthCompareSpanInput();
  restoreKStepSelect();
  ensureBoxNfDragInstalled();
  ensureBoxKControlsInstalled();
  updateDepthOverviewPanel();
  updateBoxTierKColumns();
  initDepthPanel(item, benchMid);
}

async function refreshEpBlock() {
  var el = document.getElementById('epBlockInner');
  if (el) el.innerHTML = '<span class="pct-hint">加载中...</span>';
  try {
    await fetchExchangePriceList();
    renderDetail();
  } catch(e) {
    if (el) el.innerHTML = '<span style="color:var(--red)">'+esc(e.message)+'</span>';
  }
}

var _lastOurDepth = null;
var _lastBnDepth = null;

function bnLoadSnapshotRowsIntoMaps(map, rows) {
  if (!map || !rows) return;
  for (var i = 0; i < rows.length; i++) {
    var row = rows[i];
    if (!row || row.length < 2) continue;
    map.set(String(row[0]), String(row[1]));
  }
}

function bnApplySideDiff(map, rows) {
  if (!map || !rows || !rows.length) return;
  for (var i = 0; i < rows.length; i++) {
    var row = rows[i];
    if (!row || row.length < 2) continue;
    var p = String(row[0]), q = String(row[1]);
    var qf = parseFloat(q);
    if (!isFinite(qf) || qf === 0) map.delete(p);
    else map.set(p, q);
  }
}

function bnMapsToSortedArrays(bidsMap, asksMap, limit) {
  limit = limit || BN_DEPTH_REST_LIMIT;
  var bidEnt = [];
  bidsMap.forEach(function(q, p) { bidEnt.push([p, q]); });
  bidEnt.sort(function(a, b) { return parseFloat(b[0]) - parseFloat(a[0]); });
  var askEnt = [];
  asksMap.forEach(function(q, p) { askEnt.push([p, q]); });
  askEnt.sort(function(a, b) { return parseFloat(a[0]) - parseFloat(b[0]); });
  if (bidEnt.length > limit) bidEnt = bidEnt.slice(0, limit);
  if (askEnt.length > limit) askEnt = askEnt.slice(0, limit);
  return { bids: bidEnt, asks: askEnt };
}

function bnSingleDiffFromMsg(d) {
  var U = d.U != null ? +d.U : NaN;
  var u = d.u != null ? +d.u : NaN;
  if (!isFinite(U) || !isFinite(u)) return null;
  return { U: U, u: u, b: d.b || [], a: d.a || [], pu: d.pu != null ? +d.pu : null };
}

function bnApplyOneDiff(ev) {
  if (ev.u <= bnBookState.lastUpdateId) return true;
  if (ev.U > bnBookState.lastUpdateId + 1) return false;
  bnApplySideDiff(bnBookState.bids, ev.b);
  bnApplySideDiff(bnBookState.asks, ev.a);
  bnBookState.lastUpdateId = ev.u;
  return true;
}

function bnReplayBufferedDiffs(snapshotLastId) {
  var raw = bnBookState.buffer.slice();
  bnBookState.buffer = [];
  var evs = [];
  var i;
  for (i = 0; i < raw.length; i++) {
    if (raw[i].u > snapshotLastId) evs.push(raw[i]);
  }
  bnBookState.lastUpdateId = snapshotLastId;
  if (!evs.length) return true;
  var first = evs[0];
  if (!(first.U <= snapshotLastId + 1 && first.u >= snapshotLastId + 1)) return false;
  for (i = 0; i < evs.length; i++) {
    if (!bnApplyOneDiff(evs[i])) return false;
  }
  return true;
}

async function tryBootstrapBnBook(bnSym) {
  if (bnBookState.ready && bnBookState.sym === bnSym) return;
  if (bnBookState.bootstrapping) return;
  bnBookState.bootstrapping = true;
  try {
    bnBookState.sym = bnSym;
    var r = await fetch(buildBnDepthUrl(bnSym));
    var bnJ = await r.json();
    if (!bnJ || !bnJ.bids || !bnJ.asks || bnJ.lastUpdateId == null) {
      bnBookState.ready = false;
      return;
    }
    var lid = parseInt(bnJ.lastUpdateId, 10);
    if (!isFinite(lid)) {
      bnBookState.ready = false;
      return;
    }
    bnBookState.bids = new Map();
    bnBookState.asks = new Map();
    bnLoadSnapshotRowsIntoMaps(bnBookState.bids, bnJ.bids);
    bnLoadSnapshotRowsIntoMaps(bnBookState.asks, bnJ.asks);
    if (!bnReplayBufferedDiffs(lid)) {
      bnBookState.ready = false;
      bnBookState.bids = null;
      bnBookState.asks = null;
      bnBookState.lastUpdateId = 0;
      bnBookState.buffer = [];
      return;
    }
    bnBookState.ready = true;
  } catch (e) {
    bnBookState.ready = false;
  } finally {
    bnBookState.bootstrapping = false;
  }
}

function scheduleBnBookUiRefresh() {
  if (bnWsUiDebounce) return;
  bnWsUiDebounce = setTimeout(function() {
    bnWsUiDebounce = null;
    refreshDepthNow();
  }, BN_WS_UI_DEBOUNCE_MS);
}

var DEPTH_GOAL_STORAGE_KEY = 'mmDepthGoalPct';

function restoreDepthGoalPctInput() {
  var el = document.getElementById('depthTargetGoalPct');
  if (!el) return;
  var v = sessionStorage.getItem(DEPTH_GOAL_STORAGE_KEY);
  if (v != null && v !== '') {
    var n = parseFloat(v);
    if (isFinite(n)) el.value = String(Math.max(0, Math.min(100, n)));
  }
}

function onDepthGoalPctInput() {
  var el = document.getElementById('depthTargetGoalPct');
  if (el) {
    var n = parseFloat(el.value);
    if (isFinite(n)) sessionStorage.setItem(DEPTH_GOAL_STORAGE_KEY, String(Math.max(0, Math.min(100, n))));
  }
  updateDepthOverviewPanel();
  updateBoxTierKColumns();
}

var _mmNfDrag = null;

function ensureBoxNfDragInstalled() {
  if (window._mmBoxNfDragInstalled) return;
  window._mmBoxNfDragInstalled = true;
  document.addEventListener('pointerdown', onBoxNfPointerDown, true);
  document.addEventListener('pointermove', onBoxNfPointerMove, true);
  document.addEventListener('pointerup', onBoxNfPointerUp, true);
  document.addEventListener('pointercancel', onBoxNfPointerUp, true);
}

function onBoxNfPointerDown(ev) {
  var btn = ev.target.closest('.box-nf-drag');
  if (!btn || !document.getElementById('detail') || !document.getElementById('detail').contains(btn)) return;
  var boxId = btn.getAttribute('data-box-id');
  var row = btn.closest('.box-nf-row');
  var span = row ? row.querySelector('.box-nf-val') : null;
  if (!boxId || !span) return;
  ev.preventDefault();
  ev.stopPropagation();
  var raw = String(span.getAttribute('data-raw') || '').trim();
  if (!raw || raw === '—') {
    toast('请先点击固量单元格填写「数字-数字」区间');
    return;
  }
  var rng = parseNumericRange(raw);
  if (!rng) {
    toast('固量格式须为 数字-数字，例如 10-100');
    return;
  }
  var bx = getBoxById(parseInt(boxId, 10));
  var st = bx ? getItem(bx.pid) : getItem(curPid);
  var numPrec = st && st.number_precision != null ? st.number_precision : 8;
  var pricePrec = st && st.price_precision != null ? st.price_precision : 8;
  _mmNfDrag = {
    captureEl: btn,
    boxId: boxId,
    span: span,
    tr: btn.closest('tr'),
    lo0: rng.lo,
    hi0: rng.hi,
    numPrec: numPrec,
    pricePrec: pricePrec,
    startX: ev.clientX,
    backupRaw: raw,
    backupText: span.textContent,
    lastScale: 1
  };
  try {
    btn.setPointerCapture(ev.pointerId);
  } catch (e) {}
  document.body.classList.add('mm-nf-dragging');
  if (_mmNfDrag.tr) _mmNfDrag.tr.classList.add('box-nf-row-active');
}

function onBoxNfPointerMove(ev) {
  if (!_mmNfDrag) return;
  var dx = ev.clientX - _mmNfDrag.startX;
  var scale = Math.exp(dx * 0.0028);
  if (scale < 0.02) scale = 0.02;
  if (scale > 100) scale = 100;
  _mmNfDrag.lastScale = scale;
  var lo = roundToQtyPrecision(_mmNfDrag.lo0 * scale, _mmNfDrag.numPrec);
  var hi = roundToQtyPrecision(_mmNfDrag.hi0 * scale, _mmNfDrag.numPrec);
  if (lo > hi) {
    var t = lo;
    lo = hi;
    hi = t;
  }
  _mmNfDrag.span.textContent = formatQtyRangeAtPrecision(lo, hi, _mmNfDrag.numPrec);
}

function onBoxNfPointerUp(ev) {
  if (!_mmNfDrag) return;
  var drag = _mmNfDrag;
  _mmNfDrag = null;
  document.body.classList.remove('mm-nf-dragging');
  if (drag.tr) drag.tr.classList.remove('box-nf-row-active');
  try {
    if (drag.captureEl && ev.pointerId != null) drag.captureEl.releasePointerCapture(ev.pointerId);
  } catch (e2) {}
  var dx = ev.clientX - drag.startX;
  var scale = drag.lastScale;
  if (Math.abs(dx) < 3 && Math.abs(scale - 1) < 1e-4) {
    drag.span.textContent = drag.backupText;
    drag.span.setAttribute('data-raw', drag.backupRaw);
    return;
  }
  var lo = roundToQtyPrecision(drag.lo0 * scale, drag.numPrec);
  var hi = roundToQtyPrecision(drag.hi0 * scale, drag.numPrec);
  if (lo > hi) {
    var t2 = lo;
    lo = hi;
    hi = t2;
  }
  var merged = normalizeRangeFieldValue('number_float', formatQtyRangeAtPrecision(lo, hi, drag.numPrec), drag.pricePrec);
  if (!merged || merged === drag.backupRaw) {
    drag.span.textContent = drag.backupText;
    drag.span.setAttribute('data-raw', drag.backupRaw);
    return;
  }
  saveBoxNumberFloatRange(drag.boxId, merged, drag.backupRaw, drag.backupText, drag.span);
}

async function saveBoxNumberFloatRange(boxId, mergedVal, backupRaw, backupText, spanEl, opts) {
  opts = opts || {};
  var fd = new FormData();
  fd.append('action', 'update_box_row');
  fd.append('box_id', boxId);
  fd.append('fields', JSON.stringify({ number_float: mergedVal, change_number_float: mergedVal }));
  try {
    var r = await fetch(getEffectiveMmApi(), { method: 'POST', body: fd }).then(function(res) { return res.json(); });
    if (!r.ok) throw new Error(r.error || 'fail');
    if (!opts.silent) toast('✅ 固量已更新');
    spanEl.setAttribute('data-raw', mergedVal);
    var bxSv = getBoxById(parseInt(String(boxId), 10));
    var it = bxSv ? getItem(bxSv.pid) : getItem(curPid);
    var np = it && it.number_precision != null ? it.number_precision : 8;
    var pr = parseNumericRange(String(mergedVal || '').trim());
    if (pr) spanEl.textContent = formatQtyRangeAtPrecision(pr.lo, pr.hi, np);
    else spanEl.textContent = String(mergedVal || '');
    if (!opts.noReload) loadData();
  } catch (e) {
    if (!opts.silent) toast('❌ ' + (e.message || e));
    spanEl.textContent = backupText;
    spanEl.setAttribute('data-raw', backupRaw);
    throw e;
  }
}

function ensureBoxKControlsInstalled() {
  if (window._mmBoxKControlsInstalled) return;
  window._mmBoxKControlsInstalled = true;
  document.addEventListener('click', onBoxKControlsClick, true);
  document.addEventListener('input', onBoxKInputPersist, true);
  document.addEventListener('change', onBoxKInputPersist, true);
}

function boxKStorageKey(boxId) {
  return 'mm_box_k_' + curPid + '_' + boxId;
}

function onBoxKInputPersist(ev) {
  var inp = ev.target && ev.target.closest ? ev.target.closest('.box-k-input') : null;
  if (!inp || !document.getElementById('detail') || !document.getElementById('detail').contains(inp)) return;
  var bid = inp.getAttribute('data-box-id');
  if (!bid) return;
  try {
    sessionStorage.setItem(boxKStorageKey(bid), String(inp.value));
  } catch (e) {}
  updateBoxKPreviewForBoxId(bid);
}

var K_STEP_STORAGE_KEY = 'mmKStepPct';

function getKStepPct() {
  var el = document.getElementById('kStepSelect');
  if (el) return parseFloat(el.value) || 0.08;
  try {
    var v = sessionStorage.getItem(K_STEP_STORAGE_KEY);
    if (v) return parseFloat(v) || 0.08;
  } catch (e) {}
  return 0.08;
}

function onKStepSelectChange() {
  var el = document.getElementById('kStepSelect');
  if (!el) return;
  try { sessionStorage.setItem(K_STEP_STORAGE_KEY, el.value); } catch (e) {}
}

function restoreKStepSelect() {
  var el = document.getElementById('kStepSelect');
  if (!el) return;
  try {
    var v = sessionStorage.getItem(K_STEP_STORAGE_KEY);
    if (v) {
      for (var i = 0; i < el.options.length; i++) {
        if (el.options[i].value === v) { el.selectedIndex = i; break; }
      }
    }
  } catch (e) {}
}
window.onKStepSelectChange = onKStepSelectChange;

function onBoxKControlsClick(ev) {
  var detail = document.getElementById('detail');
  if (!detail) return;
  var t = ev.target;
  var step = t && t.closest ? t.closest('.btn-k-step') : null;
  if (step && detail.contains(step)) {
    ev.preventDefault();
    var bid = step.getAttribute('data-box-id');
    var wrap = step.closest('.box-k-wrap');
    var inp = wrap ? wrap.querySelector('.box-k-input') : null;
    if (!inp) return;
    var dir = step.getAttribute('data-dir');
    var v = parseFloat(inp.value);
    if (!isFinite(v) || v <= 0) v = 1;
    var stepPct = getKStepPct();
    var f = dir === 'up' ? (1 + stepPct) : (1 - stepPct);
    var nv = Math.max(0.001, Math.round(v * f * 1000) / 1000);
    inp.value = String(nv);
    try {
      sessionStorage.setItem(boxKStorageKey(bid), inp.value);
    } catch (e2) {}
    updateBoxKPreviewForBoxId(bid);
    return;
  }
  var ap = t && t.closest ? t.closest('.btn-k-apply') : null;
  if (ap && detail.contains(ap)) {
    ev.preventDefault();
    previewBoxKApply(ap.getAttribute('data-box-id'));
  }
}

function updateBoxKPreviewForBoxId(boxIdStr) {
  var inp = document.querySelector('#detail .box-k-input[data-box-id="' + String(boxIdStr) + '"]');
  var prevEl = document.querySelector('#detail .box-nf-preview[data-box-id="' + String(boxIdStr) + '"]');
  var span = document.querySelector('#detail tr[data-box-id="' + String(boxIdStr) + '"] .box-nf-val');
  if (!inp || !prevEl || !span) return;
  var bx = getBoxById(parseInt(boxIdStr, 10));
  var st = bx ? getItem(bx.pid) : getItem(curPid);
  var numPrec = st && st.number_precision != null ? st.number_precision : 8;
  var pricePrec = st && st.price_precision != null ? st.price_precision : 8;
  var raw = String(span.getAttribute('data-raw') || '').trim();
  var kRec = parseFloat(inp.getAttribute('data-k-rec'));
  if (!isFinite(kRec) || kRec <= 0) kRec = 1;
  var kUser = parseFloat(inp.value);
  if (!raw || raw === '—' || !isFinite(kUser) || kUser <= 0) {
    prevEl.textContent = '按 k 固量：—';
    return;
  }
  var rng = parseNumericRange(raw);
  if (!rng) {
    prevEl.textContent = '按 k 固量：—';
    return;
  }
  var factor = kUser / kRec;
  if (!isFinite(factor) || factor <= 0) {
    prevEl.textContent = '按 k 固量：—';
    return;
  }
  var sn = snapNumberFloatLoHiToTenGrid(rng.lo * factor, rng.hi * factor, numPrec);
  var merged = normalizeRangeFieldValue('number_float', formatQtyRangeAtPrecision(sn.lo, sn.hi, numPrec), pricePrec);
  if (!merged) {
    prevEl.textContent = '按 k 固量：—';
    return;
  }
  var pr = parseNumericRange(merged);
  prevEl.textContent = '按 k 固量：' + (pr ? formatQtyRangeAtPrecision(pr.lo, pr.hi, numPrec) : merged);
}

/**
 * 计算单行 K 缩放后的变更明细（不提交），返回：
 *  { boxId, status:'ok'|'skip'|'fail', reason?, dir, dom, side, factor, kRec, kUser,
 *    oldRaw, newMerged, oldLo, oldHi, newLo, newHi, oldAvg, newAvg,
 *    deltaAvg, changePct, priceLo, priceHi, rPctNow, rPctNew, goal,
 *    span (DOM ref), backupRaw, backupText }
 */
function computeBoxKChangePlan(boxIdStr) {
  var boxId = parseInt(boxIdStr, 10);
  var bx = getBoxById(boxId);
  if (!isFinite(boxId) || !bx) return { boxId: boxId, status: 'fail', reason: '未找到 box' };
  var inp = document.querySelector('#detail .box-k-input[data-box-id="' + String(boxId) + '"]');
  var span = document.querySelector('#detail tr[data-box-id="' + String(boxId) + '"] .box-nf-val');
  if (!inp || !span) return { boxId: boxId, status: 'fail', reason: '未找到控件' };

  var kRec = parseFloat(inp.getAttribute('data-k-rec'));
  if (!isFinite(kRec) || kRec <= 0) kRec = 1;
  var kUser = parseFloat(inp.value);
  if (!isFinite(kUser) || kUser <= 0) return { boxId: boxId, status: 'fail', reason: 'k 非法' };

  var raw = String(span.getAttribute('data-raw') || '').trim();
  if (!raw || raw === '—') return { boxId: boxId, status: 'fail', reason: '固量为空' };
  var rng = parseNumericRange(raw);
  if (!rng) return { boxId: boxId, status: 'fail', reason: '固量格式错' };

  var factor = kUser / kRec;
  if (!isFinite(factor) || factor <= 0) return { boxId: boxId, status: 'fail', reason: 'factor 非法' };

  var st = getItem(bx.pid) || getItem(curPid);
  var numPrec = st && st.number_precision != null ? st.number_precision : 8;
  var pricePrec = st && st.price_precision != null ? st.price_precision : 8;

  var sn = snapNumberFloatLoHiToTenGrid(rng.lo * factor, rng.hi * factor, numPrec);
  var merged = normalizeRangeFieldValue('number_float', formatQtyRangeAtPrecision(sn.lo, sn.hi, numPrec), pricePrec);
  if (!merged || merged === raw) return { boxId: boxId, status: 'skip', reason: '无变化' };
  if (numberFloatMergeIsNegligible(raw, merged, numPrec)) return { boxId: boxId, status: 'skip', reason: '变动过小' };

  var newRng = parseNumericRange(merged);
  if (!newRng) return { boxId: boxId, status: 'fail', reason: '解析新固量失败' };

  var oldAvg = (rng.lo + rng.hi) / 2;
  var newAvg = (newRng.lo + newRng.hi) / 2;
  var deltaAvg = newAvg - oldAvg;
  var changePct = oldAvg > 0 ? (deltaAvg / oldAvg) * 100 : null;

  var ep = getEpEntry(st.symbol_id);
  var benchMidStr = ep ? pickBenchMidStr(ep, st.benchmark_exchange) : '';
  var spread = realAbsoluteSpreadFromPriceFloat(bx.price_float, benchMidStr);
  var priceLo = spread ? spread.loAbs : '';
  var priceHi = spread ? spread.hiAbs : '';

  var goalEl = document.getElementById('depthTargetGoalPct');
  var goal = goalEl ? parseFloat(goalEl.value) : 30;
  if (!isFinite(goal)) goal = 30;

  var rPctNow = null, rPctNew = null;
  if (window._depthLastMid > 0 && benchMidStr && spread) {
    var useBase = depthCompareUseBaseQty(st.symbol);
    var ourB = window._depthLastOurBids || [];
    var ourA = window._depthLastOurAsks || [];
    var bnB = window._depthLastBnBids || [];
    var bnA = window._depthLastBnAsks || [];
    var pair = boxRowDepthPair(bx, benchMidStr, ourB, ourA, bnB, bnA, useBase);
    if (pair && pair.bnU != null && pair.bnU > 1e-12 && pair.ourU != null) {
      rPctNow = (pair.ourU / pair.bnU) * 100;
      var avgRatio = oldAvg > 0 ? newAvg / oldAvg : factor;
      rPctNew = rPctNow * avgRatio;
    }
  }

  return {
    boxId: boxId,
    status: 'ok',
    dir: (bx.direction == 1 || bx.direction == '1') ? 'Buy' : 'Sell',
    side: (bx.direction == 1 || bx.direction == '1') ? 'bid' : 'ask',
    dom: bx.dom,
    factor: factor,
    kRec: kRec,
    kUser: kUser,
    oldRaw: raw,
    newMerged: merged,
    oldLo: rng.lo, oldHi: rng.hi, oldAvg: oldAvg,
    newLo: newRng.lo, newHi: newRng.hi, newAvg: newAvg,
    deltaAvg: deltaAvg,
    changePct: changePct,
    priceLo: priceLo, priceHi: priceHi,
    rPctNow: rPctNow, rPctNew: rPctNew, goal: goal,
    span: span,
    backupRaw: raw,
    backupText: span.textContent,
    numPrec: numPrec
  };
}

async function executeBoxKChangePlan(plan, opts) {
  opts = opts || {};
  if (!plan || plan.status !== 'ok') return plan ? plan.status : 'fail';
  try {
    await saveBoxNumberFloatRange(String(plan.boxId), plan.newMerged, plan.backupRaw, plan.backupText, plan.span, {
      noReload: !!opts.batch,
      silent: !!opts.batch
    });
    return 'ok';
  } catch (e) {
    return 'fail';
  }
}

/** 兼容旧调用：直接执行（无预览），仅供内部调用 */
async function applyBoxKScaleToNumberFloat(boxIdStr, opts) {
  opts = opts || {};
  var plan = computeBoxKChangePlan(boxIdStr);
  if (!plan || plan.status !== 'ok') {
    if (!opts.quiet && plan && plan.reason) toast('跳过: ' + plan.reason);
    return plan ? plan.status : 'fail';
  }
  return executeBoxKChangePlan(plan, opts);
}

/** ========== K 应用预览弹窗 ========== */
var _kApplyPending = null;

function fmtBaseQty(n, prec) {
  if (!isFinite(n)) return '—';
  var p = prec != null ? prec : 8;
  var abs = Math.abs(n);
  if (abs >= 1e6) return (n / 1e6).toFixed(3) + 'M';
  if (abs >= 1e3) return (n / 1e3).toFixed(3) + 'K';
  if (abs >= 1) return n.toFixed(Math.min(p, 4));
  return n.toFixed(Math.min(p, 6));
}

function fmtPctSign(v) {
  if (!isFinite(v)) return '—';
  var s = v >= 0 ? '+' : '';
  return s + v.toFixed(1) + '%';
}

function classifyChangePct(v) {
  if (!isFinite(v)) return 'ka-flat';
  if (Math.abs(v) < 0.5) return 'ka-flat';
  return v > 0 ? 'ka-up' : 'ka-down';
}

function classifyRPctVsGoal(rPct, goal) {
  if (!isFinite(rPct) || !isFinite(goal) || goal <= 0) return 'kp-warn';
  var x = rPct / goal;
  if (x >= 0.8 && x <= 1.3) return 'kp-good';
  if (x >= 0.5 && x <= 2) return 'kp-warn';
  return 'kp-bad';
}

function openKApplyModal(html, mode) {
  var body = document.getElementById('kApplyBody');
  var title = document.getElementById('kApplyTitle');
  var mask = document.getElementById('kApplyMask');
  if (!body || !mask) return;
  if (title) title.textContent = mode === 'batch' ? '批量应用 K → 固量 · 预览' : '应用 K → 固量 · 预览';
  body.innerHTML = html;
  mask.classList.add('open');
}

function closeKApplyModal() {
  var mask = document.getElementById('kApplyMask');
  if (mask) mask.classList.remove('open');
  _kApplyPending = null;
}
window.closeKApplyModal = closeKApplyModal;

function previewBoxKApply(boxIdStr) {
  var plan = computeBoxKChangePlan(boxIdStr);
  if (!plan || plan.status === 'fail') {
    toast('无法预览：' + (plan && plan.reason ? plan.reason : '未知错误'));
    return;
  }
  if (plan.status === 'skip') {
    toast('跳过：' + (plan.reason || '无变化'));
    return;
  }
  var item = getItem(curPid) || {};
  var baseAsset = depthCompareBaseAssetFromSymbol(item.symbol || '');
  var pricePrec = item.price_precision != null ? item.price_precision : 4;

  var deltaCls = classifyChangePct(plan.changePct);
  var deltaSign = plan.deltaAvg >= 0 ? '+' : '';
  var rNowCls = classifyRPctVsGoal(plan.rPctNow, plan.goal);
  var rNewCls = classifyRPctVsGoal(plan.rPctNew, plan.goal);

  var h = '<div class="kapply-singlecard">';
  h += '<div class="ka-k">方向 / 层</div><div class="ka-v"><span class="' + (plan.dir === 'Buy' ? 'ka-buy' : 'ka-sell') + '">' + plan.dir + '</span> · 第 ' + esc(String(plan.dom)) + ' 层</div>';
  if (plan.priceLo && plan.priceHi) {
    h += '<div class="ka-k">价格区间</div><div class="ka-v">' + esc(trimDecStrFixed(String(plan.priceLo), pricePrec)) + ' ~ ' + esc(trimDecStrFixed(String(plan.priceHi), pricePrec)) + '</div>';
  }
  h += '<div class="ka-k">k 值</div><div class="ka-v">推荐 ' + (isFinite(plan.kRec) ? plan.kRec.toFixed(3) : '1.000') + '  →  使用 <b>' + plan.kUser.toFixed(3) + '</b>  (factor ' + plan.factor.toFixed(3) + ')</div>';
  h += '<div class="ka-k">原固量</div><div class="ka-v">' + esc(plan.oldRaw) + '  (avg ' + fmtBaseQty(plan.oldAvg, plan.numPrec) + ')</div>';
  h += '<div class="ka-k">新固量</div><div class="ka-v"><b>' + esc(plan.newMerged) + '</b>  (avg ' + fmtBaseQty(plan.newAvg, plan.numPrec) + ')</div>';
  h += '<div class="ka-k">单笔均量变化</div><div class="ka-v"><span class="' + deltaCls + '">' + deltaSign + fmtBaseQty(plan.deltaAvg, plan.numPrec) + ' ' + esc(baseAsset) + '  (' + fmtPctSign(plan.changePct) + ')</span></div>';
  h += '</div>';

  if (plan.rPctNow != null && isFinite(plan.rPctNow)) {
    h += '<div class="kapply-pred">';
    h += '<div class="kp-row"><span>本层深度占比预测：</span>';
    h += '<span class="' + rNowCls + '">' + plan.rPctNow.toFixed(1) + '%</span>';
    h += '<span class="kp-arrow">→</span>';
    h += '<span class="' + rNewCls + '">' + (plan.rPctNew != null ? plan.rPctNew.toFixed(1) + '%' : '—') + '</span>';
    h += '<span style="color:var(--text3)">（目标 ' + plan.goal + '%）</span></div>';
    h += '<div style="font-size:10px;color:var(--text3);margin-top:4px">注：基于本层固量与币安当前深度的线性外推；实际成交后档位可能略有差异。</div>';
    h += '</div>';
  } else {
    h += '<div class="kapply-pred"><span style="color:var(--text3)">本层价带内币安无深度，无法预测占比；K 直接当乘数应用。</span></div>';
  }

  _kApplyPending = { mode: 'single', plans: [plan] };
  openKApplyModal(h, 'single');
}
window.previewBoxKApply = previewBoxKApply;

function previewBatchBoxKApply(ev) {
  if (ev) ev.preventDefault();
  var inputs = document.querySelectorAll('#detail .box-tbl tbody .box-k-input');
  if (!inputs.length) { toast('当前无 Box 表'); return; }

  var item = getItem(curPid) || {};
  var baseAsset = depthCompareBaseAssetFromSymbol(item.symbol || '');
  var pricePrec = item.price_precision != null ? item.price_precision : 4;

  var plans = [];
  for (var i = 0; i < inputs.length; i++) {
    var id = inputs[i].getAttribute('data-box-id');
    if (!id) continue;
    plans.push(computeBoxKChangePlan(id));
  }
  var okPlans = plans.filter(function(p) { return p && p.status === 'ok'; });
  var skipPlans = plans.filter(function(p) { return p && p.status === 'skip'; });
  var failPlans = plans.filter(function(p) { return p && p.status === 'fail'; });

  if (!okPlans.length) {
    toast('无可应用变更（' + skipPlans.length + ' 跳过 / ' + failPlans.length + ' 失败）');
    return;
  }

  var totalDeltaBuy = 0, totalDeltaSell = 0;
  okPlans.forEach(function(p) {
    if (p.side === 'bid') totalDeltaBuy += p.deltaAvg;
    else totalDeltaSell += p.deltaAvg;
  });

  var goal = okPlans[0].goal;
  var sumOldAxonBid = 0, sumOldAxonAsk = 0, sumNewAxonBid = 0, sumNewAxonAsk = 0;
  var sumBnBid = 0, sumBnAsk = 0;
  var bandValid = false;
  if (window._depthLastMid > 0) {
    var ourB = window._depthLastOurBids || [];
    var ourA = window._depthLastOurAsks || [];
    var bnB = window._depthLastBnBids || [];
    var bnA = window._depthLastBnAsks || [];
    var bandFn = pickDepthBandFn(true);
    var bandFrac = getDepthBandFrac();
    var oNow = bandFn(ourB, ourA, window._depthLastMid, bandFrac);
    var bNow = bandFn(bnB, bnA, window._depthLastMid, bandFrac);
    sumOldAxonBid = oNow.bid; sumOldAxonAsk = oNow.ask;
    sumBnBid = bNow.bid; sumBnAsk = bNow.ask;
    sumNewAxonBid = sumOldAxonBid + totalDeltaBuy;
    sumNewAxonAsk = sumOldAxonAsk + totalDeltaSell;
    bandValid = (sumBnBid > 0 || sumBnAsk > 0);
  }

  var h = '<div class="kapply-summary">';
  h += '<div class="kapply-sm-item"><span class="kapply-sm-lbl">变更行</span><b>' + okPlans.length + '</b> 行</div>';
  h += '<div class="kapply-sm-item"><span class="kapply-sm-lbl">跳过</span><b>' + skipPlans.length + '</b> 行</div>';
  h += '<div class="kapply-sm-item"><span class="kapply-sm-lbl">失败</span><b>' + failPlans.length + '</b> 行</div>';
  h += '<div class="kapply-sm-item"><span class="kapply-sm-lbl">买侧均量变化</span><span class="' + classifyChangePct(totalDeltaBuy) + '">' + (totalDeltaBuy >= 0 ? '+' : '') + fmtBaseQty(totalDeltaBuy) + ' ' + esc(baseAsset) + '</span></div>';
  h += '<div class="kapply-sm-item"><span class="kapply-sm-lbl">卖侧均量变化</span><span class="' + classifyChangePct(totalDeltaSell) + '">' + (totalDeltaSell >= 0 ? '+' : '') + fmtBaseQty(totalDeltaSell) + ' ' + esc(baseAsset) + '</span></div>';
  h += '</div>';

  if (bandValid) {
    var bandLbl = getDepthBandLabel(getDepthBandFrac());
    var rBidNow = sumBnBid > 0 ? sumOldAxonBid / sumBnBid * 100 : null;
    var rBidNew = sumBnBid > 0 ? sumNewAxonBid / sumBnBid * 100 : null;
    var rAskNow = sumBnAsk > 0 ? sumOldAxonAsk / sumBnAsk * 100 : null;
    var rAskNew = sumBnAsk > 0 ? sumNewAxonAsk / sumBnAsk * 100 : null;
    h += '<div class="kapply-pred">';
    h += '<div class="kp-row"><b>±' + bandLbl + ' 占比预测</b>（线性外推，基于当前币安深度）</div>';
    h += '<div class="kp-row" style="margin-top:4px">';
    h += '<span>买侧：<span class="' + classifyRPctVsGoal(rBidNow, goal) + '">' + (rBidNow != null ? rBidNow.toFixed(1) + '%' : '—') + '</span><span class="kp-arrow">→</span><span class="' + classifyRPctVsGoal(rBidNew, goal) + '">' + (rBidNew != null ? rBidNew.toFixed(1) + '%' : '—') + '</span></span>';
    h += '<span style="margin-left:18px">卖侧：<span class="' + classifyRPctVsGoal(rAskNow, goal) + '">' + (rAskNow != null ? rAskNow.toFixed(1) + '%' : '—') + '</span><span class="kp-arrow">→</span><span class="' + classifyRPctVsGoal(rAskNew, goal) + '">' + (rAskNew != null ? rAskNew.toFixed(1) + '%' : '—') + '</span></span>';
    h += '<span style="margin-left:18px;color:var(--text3)">目标 ' + goal + '%</span>';
    h += '</div></div>';
  }

  h += '<table class="kapply-tbl"><thead><tr>';
  h += '<th class="ka-l">方向</th><th>层</th><th class="ka-l">价格区间</th><th>k</th>';
  h += '<th class="ka-l">原固量</th><th class="ka-l">新固量</th><th>Δ均量(' + esc(baseAsset) + ')</th><th>变化</th><th>本层占比 →</th>';
  h += '</tr></thead><tbody>';
  okPlans.forEach(function(p) {
    h += '<tr>';
    h += '<td class="ka-l ' + (p.dir === 'Buy' ? 'ka-buy' : 'ka-sell') + '">' + p.dir + '</td>';
    h += '<td>' + esc(String(p.dom)) + '</td>';
    h += '<td class="ka-l" style="font-size:10px">' + (p.priceLo && p.priceHi ? esc(trimDecStrFixed(String(p.priceLo), pricePrec)) + ' ~ ' + esc(trimDecStrFixed(String(p.priceHi), pricePrec)) : '—') + '</td>';
    h += '<td>' + p.kUser.toFixed(2) + '</td>';
    h += '<td class="ka-l">' + esc(p.oldRaw) + '</td>';
    h += '<td class="ka-l"><b>' + esc(p.newMerged) + '</b></td>';
    h += '<td class="' + classifyChangePct(p.changePct) + '">' + (p.deltaAvg >= 0 ? '+' : '') + fmtBaseQty(p.deltaAvg, p.numPrec) + '</td>';
    h += '<td class="' + classifyChangePct(p.changePct) + '">' + fmtPctSign(p.changePct) + '</td>';
    if (p.rPctNow != null) {
      h += '<td>' + p.rPctNow.toFixed(1) + '% → <span class="' + classifyRPctVsGoal(p.rPctNew, p.goal) + '">' + (p.rPctNew != null ? p.rPctNew.toFixed(1) + '%' : '—') + '</span></td>';
    } else {
      h += '<td style="color:var(--text3)">—</td>';
    }
    h += '</tr>';
  });
  if (skipPlans.length) {
    skipPlans.slice(0, 5).forEach(function(p) {
      var bx = getBoxById(p.boxId);
      var dirLab = bx && (bx.direction == 1 || bx.direction == '1') ? 'Buy' : 'Sell';
      h += '<tr class="ka-skip"><td class="ka-l">' + dirLab + '</td><td>' + (bx ? bx.dom : '—') + '</td><td class="ka-l" colspan="7" style="color:var(--text3)">跳过：' + esc(p.reason || '') + '</td></tr>';
    });
    if (skipPlans.length > 5) {
      h += '<tr class="ka-skip"><td colspan="9" style="text-align:center;color:var(--text3)">…还有 ' + (skipPlans.length - 5) + ' 行跳过</td></tr>';
    }
  }
  h += '</tbody></table>';

  _kApplyPending = { mode: 'batch', plans: okPlans };
  openKApplyModal(h, 'batch');
}
window.previewBatchBoxKApply = previewBatchBoxKApply;

async function confirmKApply() {
  var pending = _kApplyPending;
  if (!pending || !pending.plans || !pending.plans.length) {
    closeKApplyModal();
    return;
  }
  var btn = document.getElementById('kApplyConfirmBtn');
  if (btn) { btn.disabled = true; btn.textContent = '应用中…'; }

  var ok = 0, fl = 0;
  if (pending.mode === 'single') {
    var st = await executeBoxKChangePlan(pending.plans[0], {});
    if (st === 'ok') ok++; else fl++;
  } else {
    for (var i = 0; i < pending.plans.length; i++) {
      try {
        var s = await executeBoxKChangePlan(pending.plans[i], { batch: true });
        if (s === 'ok') ok++; else fl++;
      } catch (e) { fl++; }
    }
    if (ok > 0) loadData();
  }

  closeKApplyModal();
  if (btn) { btn.disabled = false; btn.textContent = '✓ 确认应用'; }
  toast(pending.mode === 'batch'
    ? ('批量应用：成功 ' + ok + (fl ? '，失败 ' + fl : ''))
    : (ok ? '✓ 已应用' : '应用失败'));
}
window.confirmKApply = confirmKApply;

/** 兼容旧函数名（按钮 onclick 仍用 batchApplyBoxKNumberFloat） */
function batchApplyBoxKNumberFloat(ev) { return previewBatchBoxKApply(ev); }
window.batchApplyBoxKNumberFloat = batchApplyBoxKNumberFloat;

function updateBoxTierKColumns() {
  var goalEl = document.getElementById('depthTargetGoalPct');
  var goal = goalEl ? parseFloat(goalEl.value) : 30;
  if (!isFinite(goal)) goal = 30;
  goal = Math.max(0, Math.min(100, goal));

  var hintItem = getItem(curPid);
  var useBaseOpt = hintItem && depthCompareUseBaseQty(hintItem.symbol);
  var baseLabOpt = hintItem ? depthCompareBaseAssetFromSymbol(hintItem.symbol) : '币';
  var numPrecHint = hintItem && hintItem.number_precision != null ? hintItem.number_precision : 8;

  var br = document.getElementById('depthRatioBreakdown');
  var snap = window._lastDepthRatio;
  if (br) {
    br.removeAttribute('title');
    if (snap && snap.bmid > 0 && snap.b1 && (snap.b1.bid > 0 || snap.b1.ask > 0)) {
      var brkBandLbl = getDepthBandLabel(getDepthBandFrac());
      var btxt = snap.rBid != null ? snap.rBid.toFixed(1) + '%' : '—';
      var stxt = snap.rAsk != null ? snap.rAsk.toFixed(1) + '%' : '—';
      br.textContent = '买 ' + btxt + ' · 卖 ' + stxt + ' · Bn±' + brkBandLbl + ' ' + formatDepthBandVal(snap.b1.bid, useBaseOpt, numPrecHint) + '/' + formatDepthBandVal(snap.b1.ask, useBaseOpt, numPrecHint);
      br.title = useBaseOpt
        ? ('买侧/卖侧：' + MM_BRAND_OUR + ' 相对币安在 ±' + brkBandLbl + ' 带宽内单侧占比（按基准币数量）')
        : ('买侧/卖侧：' + MM_BRAND_OUR + ' 相对币安在 ±' + brkBandLbl + ' 带宽内单侧占比');
    } else {
      br.textContent = '明细：刷新深度后显示';
    }
  }

  var item = getItem(curPid);
  if (!item || !document.querySelector('#detail .box-k-input')) return;

  var ep = getEpEntry(item.symbol_id);
  var benchMidStr = ep ? pickBenchMidStr(ep, item.benchmark_exchange) : '';
  var bmid = window._depthLastMid;
  var ourB = window._depthLastOurBids || [];
  var ourA = window._depthLastOurAsks || [];
  var bnB = window._depthLastBnBids || [];
  var bnA = window._depthLastBnAsks || [];
  var useBase = depthCompareUseBaseQty(item.symbol);
  var boxes = D.boxes[item.pid] || [];

  boxes.forEach(function(box) {
    var recEl = document.querySelector('#detail .box-k-rec[data-box-id="' + String(box.box_id) + '"]');
    var inp = document.querySelector('#detail .box-k-input[data-box-id="' + String(box.box_id) + '"]');
    if (!recEl || !inp) return;

    var rPct = null;
    var kRaw = null;
    var kRecSnap = null;
    if (bmid > 0 && benchMidStr && (ourB.length || ourA.length) && (bnB.length || bnA.length)) {
      var pair = boxRowDepthPair(box, benchMidStr, ourB, ourA, bnB, bnA, useBase);
      var bnU = pair.bnU;
      var ourU = pair.ourU;
      if (bnU != null && isFinite(bnU) && bnU > 1e-12 && ourU != null && isFinite(ourU) && ourU >= 0) {
        rPct = (ourU / bnU) * 100;
      }
    }
    if (rPct != null && isFinite(rPct) && rPct > 1e-6 && goal > 0) {
      kRaw = goal / rPct;
      kRecSnap = snapRecommendedKCeil(kRaw);
    }

    var tr = document.querySelector('#detail tr[data-box-id="' + String(box.box_id) + '"]');
    if (tr) {
      tr.classList.remove('box-row-depth-warn');
      if (rPct != null && isFinite(rPct) && isFinite(goal) && Math.abs(rPct - goal) > 10) {
        tr.classList.add('box-row-depth-warn');
      }
    }

    if (kRecSnap != null && isFinite(kRecSnap) && kRecSnap > 0) {
      recEl.textContent = '推 k≈' + String(kRecSnap);
      recEl.title = '原始推算约 ' + (kRaw != null ? kRaw.toFixed(4) : '—') + '，已向上进位；本层深度比≈' + (rPct != null ? rPct.toFixed(2) : '—')
        + '% vs 深度目标 ' + goal + '%；|差|>10% 时整行浅红提示。';
    } else {
      recEl.textContent = '推 k：—';
      recEl.title = '需刷新深度，且本层价带在盘口内有币安深度；或检查对标价与 price_float。';
    }
    inp.setAttribute('data-k-rec', kRecSnap != null && isFinite(kRecSnap) ? String(kRecSnap) : '');
    inp.setAttribute('data-k-rec-raw', kRaw != null && isFinite(kRaw) ? String(kRaw) : '');

    var intentEl = document.querySelector('#detail .box-k-intent[data-box-id="' + String(box.box_id) + '"]');
    if (intentEl) {
      if (rPct == null || !isFinite(rPct) || goal <= 0) {
        intentEl.textContent = '无对比数据';
        intentEl.className = 'box-k-intent';
        intentEl.title = '该层价带内币安无深度，无法计算占比（k 可直接当乘数用）';
      } else if (rPct < 0.01) {
        intentEl.textContent = '0% · 无自主深度';
        intentEl.className = 'box-k-intent intent-critical';
        intentEl.title = '自主侧在该层价带内深度为 0';
      } else {
        var xTgt = rPct / goal;
        var rFix = rPct.toFixed(0);
        var xFix = xTgt.toFixed(1);
        if (xTgt < 0.3) {
          intentEl.textContent = rFix + '% · ' + xFix + 'x 目标 ↑需补';
          intentEl.className = 'box-k-intent intent-critical';
          intentEl.title = '当前 ' + rPct.toFixed(1) + '%，目标 ' + goal + '%（' + xFix + '倍），差距较大';
        } else if (xTgt < 0.8) {
          intentEl.textContent = rFix + '% · ' + xFix + 'x 目标 ↑偏低';
          intentEl.className = 'box-k-intent intent-low';
          intentEl.title = '当前 ' + rPct.toFixed(1) + '%，目标 ' + goal + '%（' + xFix + '倍）';
        } else if (xTgt <= 1.3) {
          intentEl.textContent = rFix + '% · ≈目标 ✓';
          intentEl.className = 'box-k-intent intent-ok';
          intentEl.title = '当前 ' + rPct.toFixed(1) + '% ≈ 目标 ' + goal + '%';
        } else if (xTgt <= 3) {
          intentEl.textContent = rFix + '% · ' + xFix + 'x 目标';
          intentEl.className = 'box-k-intent intent-high';
          intentEl.title = '当前 ' + rPct.toFixed(1) + '%，目标 ' + goal + '%（' + xFix + '倍），可缩小 k';
        } else {
          intentEl.textContent = rFix + '% · ' + xFix + 'x 目标';
          intentEl.className = 'box-k-intent intent-excess';
          intentEl.title = '当前 ' + rPct.toFixed(1) + '%，目标 ' + goal + '%（' + xFix + '倍），建议缩减 k';
        }
      }
    }

    var key = boxKStorageKey(String(box.box_id));
    var stored = null;
    try {
      stored = sessionStorage.getItem(key);
    } catch (e) {}
    var parsedStore = stored != null && String(stored).trim() !== '' ? parseFloat(stored) : NaN;
    if (stored != null && String(stored).trim() !== '' && isFinite(parsedStore) && parsedStore > 0) {
      inp.value = String(Math.round(parsedStore * 1000) / 1000);
    } else if (kRecSnap != null && isFinite(kRecSnap) && kRecSnap > 0) {
      inp.value = String(kRecSnap);
    } else {
      inp.value = '';
    }
    updateBoxKPreviewForBoxId(String(box.box_id));
  });
}

async function refreshDepthNow() {
  var item = getItem(curPid);
  if (!item) return;
  var useBaseDepth = depthCompareUseBaseQty(item.symbol);
  var depthRefreshPid = item.pid;
  var sid = item.symbol_id;
  var bnSym = String(item.symbol||'').replace(/_/g,'').toUpperCase();
  var bnBids = [], bnAsks = [];
  try {
    var ourJ = await fetch(getEffectiveDepthOur() + sid).then(function(r){return r.json();});
    _lastOurDepth = ourJ;
    var our = extractOurBook(ourJ);
    _lastOurDepthStats = our.stats || {};
    var mid = our.mid || 0;

    var bnJ = await fetch(buildBnDepthUrl(bnSym)).then(function(r){return r.json();});
    if (bnJ && bnJ.bids && bnJ.bids.length) bnBids = bnJ.bids;
    if (bnJ && bnJ.asks && bnJ.asks.length) bnAsks = bnJ.asks;
    _lastBnDepth = { bids: bnBids, asks: bnAsks };

    var bmid = mid;
    if (!(bmid > 0) && bnBids.length && bnAsks.length) {
      bmid = (parseFloat(bnBids[0][0]) + parseFloat(bnAsks[0][0])) / 2;
    }

    var rv = document.getElementById('depthRatioVal');
    var bandFrac = getDepthBandFrac();
    var bandLbl = getDepthBandLabel(bandFrac);
    var o1 = calcBnDepthAtBand(our.bids, our.asks, bmid, useBaseDepth);
    var b1 = { bid: 0, ask: 0 };
    var rBid = null, rAsk = null, rMin = null;

    if (bnBids.length && bnAsks.length) {
      b1 = calcBnDepthAtBand(bnBids, bnAsks, bmid, useBaseDepth);
      rBid = b1.bid > 0 ? o1.bid / b1.bid * 100 : null;
      rAsk = b1.ask > 0 ? o1.ask / b1.ask * 100 : null;
      rMin = (rBid != null && rAsk != null) ? Math.min(rBid, rAsk) : (rBid != null ? rBid : rAsk);
    }
    if (rv) {
      rv.textContent = rMin != null ? rMin.toFixed(1) + '%' : '—';
      rv.title = rMin != null
        ? (MM_BRAND_OUR + '/币安 ±' + bandLbl + ' 带宽内深度占比（按' + (useBaseDepth ? '基准币数量' : 'USDT') + '计），买卖取较小值')
        : '缺 ' + MM_BRAND_OUR + ' 或币安深度，无法计算';
    }

    window._lastDepthRatio = {
      rBid: rBid,
      rAsk: rAsk,
      rMin: rMin,
      o1: o1,
      b1: b1,
      bmid: bmid
    };

    window._depthLastMid = bmid;
    window._depthLastOurBids = our.bids;
    window._depthLastOurAsks = our.asks;
    window._depthLastBnBids = bnBids;
    window._depthLastBnAsks = bnAsks;
    renderDepthCoverageRows(bmid, our.bids, our.asks, bnBids, bnAsks);
    renderDepthCompareChart();
    updateDepthBookMetaBar(our.bids, our.asks, bnBids, bnAsks, bmid);
    updateDepthOverviewPanel();
    updateBoxTierKColumns();
  } catch(e) {
    toast('深度加载失败: '+e.message);
    var meta = document.getElementById('depthBookMeta');
    if (meta) meta.innerHTML = '<span class="depth-meta-muted">深度加载失败</span>';
  } finally {
    var itD = getItem(curPid);
    if (itD && itD.pid == depthRefreshPid) {
      updateBoxTableDepthHits();
      updateBoxDepthDistribution();
    }
  }
}

function initBinanceWs(symLower, bnSymUpper) {
  if (!symLower || !bnSymUpper) return;
  if (bnWs) { try { bnWs.close(); } catch(x) {} bnWs = null; }
  bnBookState.wsSymLower = symLower;
  var symU = String(bnSymUpper).toUpperCase();
  var url = 'wss://stream.binance.com:9443/ws/' + symLower + '@depth';
  try {
    bnWs = new WebSocket(url);
    bnWs.onopen = function() {
      var d = document.getElementById('wsStatus');
      if (d) { d.className = 'ws-dot on'; d.title = 'Binance depthUpdate 已连接（REST 5000 档快照后由本机增量维护）'; }
    };
    bnWs.onerror = bnWs.onclose = function() {
      var d = document.getElementById('wsStatus');
      if (d) { d.className = 'ws-dot err'; d.title = 'WS 断开'; }
    };
    bnWs.onmessage = function(evt) {
      var d;
      try { d = JSON.parse(evt.data); } catch (x) { return; }
      if (String(d.s || '').toUpperCase() !== symU) return;
      var diff = bnSingleDiffFromMsg(d);
      if (!diff) return;
      if (!bnBookState.ready) {
        if (bnBookState.buffer.length < 2000) bnBookState.buffer.push(diff);
        return;
      }
      if (!bnApplyOneDiff(diff)) {
        bnBookState.ready = false;
        bnBookState.bids = null;
        bnBookState.asks = null;
        bnBookState.lastUpdateId = 0;
        bnBookState.buffer = [diff];
        setTimeout(function() {
          tryBootstrapBnBook(symU).then(function() { refreshDepthNow(); });
        }, 0);
        return;
      }
      scheduleBnBookUiRefresh();
    };
  } catch(e) {
    var d = document.getElementById('wsStatus');
    if (d) { d.className = 'ws-dot err'; d.title = 'WS 不可用'; }
  }
}

function initDepthPanel(item, benchMid) {
  var pid = item.pid;
  var symKey = String(item.symbol || '').replace(/_/g, '').toUpperCase();
  var needReset = _depthPanelCtx.pid !== pid || _depthPanelCtx.symbolKey !== symKey;
  if (needReset) {
    stopDepthLive();
    _depthPanelCtx.pid = pid;
    _depthPanelCtx.symbolKey = symKey;
  }
  refreshDepthNow();
}

/**
 * 手动：顺序拉取每条策略的铺单 depth + 币安 depth，在 ±10% 价格带内算「铺单深度 / 币安深度 ×100%」（买卖取较小侧）；
 * 与侧栏「对标币安目标 %」比较，|实际−目标|>10 个百分点标红。仅按钮触发，无定时全量。
 */
async function runManualDepthDeviationScan() {
  if (_depthScanRunning) {
    toast('深度偏离检测正在进行中…');
    return;
  }
  if (!D.lists || !D.lists.length) {
    toast('暂无策略列表');
    return;
  }
  onDepthDevBnTargetInput();
  _depthScanRunning = true;
  var btn = document.getElementById('btnDepthDeviationScan');
  if (btn) btn.disabled = true;
  var prog = document.getElementById('depthScanProgress');
  var targetBn = getDepthDevBnTargetPct();
  var frac = 0.10;
  _depthDevByPid = {};
  var total = D.lists.length;
  for (var i = 0; i < total; i++) {
    var item = D.lists[i];
    var sid = item.symbol_id;
    var bnSym = String(item.symbol || '').replace(/_/g, '').toUpperCase();
    var pid = item.pid;
    if (prog) prog.textContent = String(i + 1) + '/' + String(total);
    try {
      var ourJ = await fetch(getEffectiveDepthOur() + sid).then(function(r) { return r.json(); });
      var our = extractOurBook(ourJ);
      var mid = our.mid || 0;
      if (!(mid > 0) && our.bids.length && our.asks.length) {
        mid = (parseFloat(our.bids[0][0]) + parseFloat(our.asks[0][0])) / 2;
      }
      var bnBids = [], bnAsks = [];
      var bnJ = await fetch(buildBnDepthUrl(bnSym)).then(function(r) { return r.json(); });
      bnBids = bnJ && bnJ.bids && bnJ.bids.length ? bnJ.bids : [];
      bnAsks = bnJ && bnJ.asks && bnJ.asks.length ? bnJ.asks : [];
      if (!(mid > 0) && bnBids.length && bnAsks.length) {
        mid = (parseFloat(bnBids[0][0]) + parseFloat(bnAsks[0][0])) / 2;
      }
      var rMin = null;
      if (mid > 0 && bnBids.length && bnAsks.length) {
        var useBaseScan = depthCompareUseBaseQty(item.symbol);
        var bandFnScan = pickDepthBandFn(useBaseScan);
        var o10 = bandFnScan(our.bids, our.asks, mid, frac);
        var b10 = bandFnScan(bnBids, bnAsks, mid, frac);
        var rBid = b10.bid > 0 ? o10.bid / b10.bid * 100 : null;
        var rAsk = b10.ask > 0 ? o10.ask / b10.ask * 100 : null;
        rMin = (rBid != null && rAsk != null) ? Math.min(rBid, rAsk) : (rBid != null ? rBid : rAsk);
      }
      var state = 'na';
      var errHint = '';
      if (rMin != null && isFinite(rMin)) {
        state = Math.abs(rMin - targetBn) > 10 ? 'bad' : 'ok';
      } else {
        state = 'err';
        var bits = [];
        if (!depthListResponseOk(ourJ)) bits.push(MM_BRAND_OUR + ' 接口 status≠200');
        if (!our.bids.length && !our.asks.length) bits.push(MM_BRAND_OUR + ' 侧深度为空');
        if (!bnBids.length || !bnAsks.length) bits.push('币安侧深度为空');
        if (!(mid > 0)) bits.push('无有效中间价');
        errHint = bits.length ? bits.join('；') : (depthCompareUseBaseQty(item.symbol) ? '价带内无法汇总基准币深度' : '价带内无法汇总 USDT 深度');
      }
      _depthDevByPid[pid] = { rMin: rMin, targetBnPct: targetBn, state: state, err: errHint || undefined };
    } catch (e) {
      _depthDevByPid[pid] = { rMin: null, targetBnPct: targetBn, state: 'err', err: String(e.message || e) };
    }
    if ((i + 1) % 5 === 0 || i === total - 1) renderList();
  }
  _depthScanRunning = false;
  if (btn) btn.disabled = false;
  if (prog) prog.textContent = '';
  renderList();
  toast('✅ 检测完成：列表为对币安占比 %，对标目标 ' + targetBn + '%，偏差>10 个百分点已标红');
}

// ========== 编辑 ==========
var editCtx = {};
var strategyFormCtx = {};
var boxFormCtx = {};

function openListEdit(pid, field, el) {
  editCtx = {type:'list', pid:pid, field:field};
  document.getElementById('editTitle').textContent = '策略 #'+pid+' · '+label(LIST_LABELS,field);
  document.getElementById('editLabel').textContent = label(LIST_LABELS,field);
  var inp = document.getElementById('editInput');
  var ta = document.getElementById('editTextarea');
  var isJson = (field === 'knock_data');
  if (isJson) {
    inp.classList.add('hide');
    ta.classList.add('show');
    var row = getItem(pid);
    ta.value = row && row.knock_data != null ? String(row.knock_data) : '';
    setTimeout(function(){ ta.focus(); }, 100);
  } else {
    inp.classList.remove('hide');
    ta.classList.remove('show');
    var raw = el && el.getAttribute ? el.getAttribute('data-raw') : null;
    var cur = raw !== null ? raw : String(el.textContent||'');
    if (cur==='—') cur='';
    inp.value = cur;
    setTimeout(function(){ inp.focus(); }, 100);
  }
  document.getElementById('editMask').classList.add('open');
}

function openBoxEdit(boxId, field, el) {
  editCtx = {type:'box', box_id:boxId, field:field};
  document.getElementById('editTitle').textContent = 'Box #'+boxId+' · '+label(BOX_LABELS,field);
  document.getElementById('editLabel').textContent = label(BOX_LABELS,field);
  document.getElementById('editInput').classList.remove('hide');
  document.getElementById('editTextarea').classList.remove('show');
  var raw = el && el.getAttribute ? el.getAttribute('data-raw') : null;
  var cur = raw !== null ? raw : String(el.textContent||'').trim();
  if (field === 'price_float' || field === 'number_float' || field === 'change_number_float' || field === 'change_survival_time') {
    var bx = getBoxById(boxId);
    var st = bx ? getItem(bx.pid) : getItem(curPid);
    var prec = st && st.price_precision != null ? st.price_precision : 8;
    if (parseTwoPartRange(cur)) cur = normalizeRangeFieldValue(field, cur, prec);
  }
  document.getElementById('editInput').value = cur;
  document.getElementById('editMask').classList.add('open');
  setTimeout(function(){document.getElementById('editInput').focus();},100);
}

function closeEdit() {
  document.getElementById('editMask').classList.remove('open');
  document.getElementById('editInput').classList.remove('hide');
  document.getElementById('editTextarea').classList.remove('show');
  editCtx={};
}

async function saveEdit() {
  var btn = document.getElementById('editSaveBtn');
  btn.disabled=true; btn.textContent='保存中...';
  var val = document.getElementById('editTextarea').classList.contains('show')
    ? document.getElementById('editTextarea').value.trim()
    : document.getElementById('editInput').value;
  if (editCtx.type === 'box' && (editCtx.field === 'price_float' || editCtx.field === 'number_float' || editCtx.field === 'change_number_float' || editCtx.field === 'change_survival_time')) {
    var bx = getBoxById(editCtx.box_id);
    var st = bx ? getItem(bx.pid) : getItem(curPid);
    var prec = st && st.price_precision != null ? st.price_precision : 8;
    val = normalizeRangeFieldValue(editCtx.field, val, prec);
  }
  if (editCtx.field === 'knock_data' && val) {
    try { JSON.parse(val); } catch(e) {
      toast('❌ JSON 格式错误: '+e.message);
      btn.disabled=false; btn.textContent='💾 保存';
      return;
    }
  }
  var fd = new FormData();
  fd.append('value', val);
  if (editCtx.type==='list') {
    fd.append('action','update_list');
    fd.append('pid', editCtx.pid);
    fd.append('field', editCtx.field);
  } else {
    fd.append('action','update_box');
    fd.append('box_id', editCtx.box_id);
    fd.append('field', editCtx.field);
  }
  try {
    var r = await fetch(getEffectiveMmApi(),{method:'POST',body:fd}).then(function(r){return r.json();});
    if (!r.ok) throw new Error(r.error);
    toast(MM_TEXT.toastSaved);
    closeEdit();
    loadData();
  } catch(e) { toast('❌ '+e.message); }
  btn.disabled=false; btn.textContent='💾 保存';
}

async function quickToggle(type, id, val, field) {
  field = field || 'status';
  var fd = new FormData();
  fd.append('action', type==='list'?'update_list':'update_box');
  fd.append('field', field);
  fd.append('value', val);
  if (type==='list') fd.append('pid',id); else fd.append('box_id',id);
  try {
    var r = await fetch(getEffectiveMmApi(),{method:'POST',body:fd}).then(function(r){return r.json();});
    if (!r.ok) throw new Error(r.error);
    toast(MM_TEXT.toastUpdated);
    loadData();
  } catch(e) { toast('❌ '+e.message); }
}

var BOX_FORM_FIELDS = [
  ['direction','方向 direction（1=bid / -1=ask）','number'],
  ['dom','层 dom','number'],
  ['trust_num','委笔数 trust_num','number'],
  ['price_float','价格区间 price_float','text'],
  ['number_float','固量区间 number_float','text'],
  ['change_trust_num','变笔数 change_trust_num','number'],
  ['change_number_float','变量区间 change_number_float','text'],
  ['change_survival_time','过期时间 change_survival_time','text'],
];

function openStrategyForm(pid) {
  var item = getItem(pid);
  if (!item) return;
  strategyFormCtx = { pid: pid };
  document.getElementById('sfTitle').textContent = '编辑策略参数 · PID '+pid;
  var g = document.getElementById('strategyFormGrid');
  var html = '';
  STRATEGY_FORM_FIELDS.forEach(function(row) {
    var k = row[0], lbl = row[1], typ = row[2];
    var v = item[k];
    if (v === undefined || v === null) v = '';
    var selSpec = STRATEGY_FORM_ENUM_SELECT[k];
    if (selSpec) {
      var em = MM_FIELD_ENUMS[selSpec.key] || {};
      var ord = selSpec.order;
      html += '<div class="form-row"><label>'+esc(lbl)+'</label><select data-field="'+escAttr(k)+'">';
      var j, key, lab, vs = String(v);
      for (j = 0; j < ord.length; j++) {
        key = ord[j];
        lab = em[key] != null ? em[key] : key;
        html += '<option value="'+escAttr(key)+'"'+(vs === String(key) ? ' selected' : '')+'>'+esc(lab)+'</option>';
      }
      html += '</select></div>';
      return;
    }
    if (k === 'price_precision' || k === 'number_precision') {
      html += '<div class="form-row"><label>'+esc(lbl)+'</label><select data-field="'+escAttr(k)+'">';
      var p, vs2 = String(v === '' ? '8' : v);
      for (p = 0; p <= 18; p++) {
        html += '<option value="'+p+'"'+(vs2 === String(p) ? ' selected' : '')+'>'+p+'</option>';
      }
      html += '</select></div>';
      return;
    }
    html += '<div class="form-row"><label>'+esc(lbl)+'</label><input type="'+(typ==='number'?'number':'text')+'" data-field="'+escAttr(k)+'" value="'+escAttr(String(v))+'"></div>';
  });
  g.innerHTML = html;
  var taRow = document.createElement('div');
  taRow.className = 'form-row';
  var lab = document.createElement('label');
  lab.textContent = 'knock_data（JSON）';
  var ta = document.createElement('textarea');
  ta.setAttribute('data-field', 'knock_data');
  ta.rows = 10;
  ta.value = item.knock_data != null ? String(item.knock_data) : '';
  taRow.appendChild(lab);
  taRow.appendChild(ta);
  g.appendChild(taRow);
  document.getElementById('strategyFormMask').classList.add('open');
}

function closeStrategyForm() {
  document.getElementById('strategyFormMask').classList.remove('open');
  strategyFormCtx = {};
}

async function saveStrategyForm() {
  var pid = strategyFormCtx.pid;
  if (!pid) return;
  var btn = document.getElementById('strategyFormSave');
  btn.disabled = true;
  btn.textContent = '保存中...';
  var g = document.getElementById('strategyFormGrid');
  var fields = {};
  g.querySelectorAll('[data-field]').forEach(function(inp) {
    var k = inp.getAttribute('data-field');
    if (!k) return;
    fields[k] = inp.value;
  });
  if (fields.knock_data !== undefined && String(fields.knock_data).trim()) {
    try { JSON.parse(fields.knock_data); } catch(e) {
      toast(MM_TEXT.knockJsonInvalidPrefix + e.message);
      btn.disabled = false;
      btn.textContent = '💾 保存全部';
      return;
    }
  }
  var fd = new FormData();
  fd.append('action', 'update_list_row');
  fd.append('pid', pid);
  fd.append('fields', JSON.stringify(fields));
  try {
    var r = await fetch(getEffectiveMmApi(), { method: 'POST', body: fd }).then(function(r){ return r.json(); });
    if (!r.ok) throw new Error(r.error);
    toast(MM_TEXT.toastStrategySaved);
    closeStrategyForm();
    loadData();
  } catch(e) { toast('❌ '+e.message); }
  btn.disabled = false;
  btn.textContent = '💾 保存全部';
}

function openBoxForm(boxId) {
  var box = getBoxById(boxId);
  if (!box) { toast(MM_TEXT.toastBoxNotFound); return; }
  boxFormCtx = { box_id: boxId };
  document.getElementById('bfTitle').textContent = '编辑 Box #'+boxId+' · PID '+String(box.pid);
  var g = document.getElementById('boxFormGrid');
  var html = '';
  var st = getItem(box.pid);
  var prec = st && st.price_precision != null ? st.price_precision : 8;
  BOX_FORM_FIELDS.forEach(function(row) {
    var k = row[0], lbl = row[1], typ = row[2];
    var v = box[k];
    if (v === undefined || v === null) v = '';
    if (BOX_RANGE_SPLIT_FIELDS[k]) {
      var norm = String(v);
      if (parseTwoPartRange(norm.replace(/\s/g, ''))) {
        norm = normalizeRangeFieldValue(k, norm, prec);
      }
      var parts = splitRangePartsLoHi(norm);
      html += '<div class="form-row form-row-range" data-range-field="'+escAttr(k)+'">';
      html += '<label>'+esc(lbl)+'</label>';
      html += '<div class="range-pair">';
      html += '<input type="text" inputmode="decimal" autocomplete="off" data-range-part="lo" placeholder="左端（小）" value="'+escAttr(parts.lo)+'">';
      html += '<span class="range-sep">—</span>';
      html += '<input type="text" inputmode="decimal" autocomplete="off" data-range-part="hi" placeholder="右端（大）" value="'+escAttr(parts.hi)+'">';
      html += '</div>';
      if (k === 'price_float') {
        html += '<p class="form-range-foot" id="boxFormPriceReal"></p>';
      }
      html += '</div>';
    } else {
      html += '<div class="form-row"><label>'+esc(lbl)+'</label><input type="'+(typ==='number'?'number':'text')+'" data-field="'+escAttr(k)+'" value="'+escAttr(String(v))+'"></div>';
    }
  });
  g.innerHTML = html;
  var ep = st ? getEpEntry(st.symbol_id) : null;
  var bmStr = st && ep ? pickBenchMidStr(ep, st.benchmark_exchange) : '';
  setupBoxFormPriceRealRow(prec, bmStr);
  document.getElementById('boxFormMask').classList.add('open');
}

function closeBoxForm() {
  document.getElementById('boxFormMask').classList.remove('open');
  boxFormCtx = {};
}

async function saveBoxForm() {
  var bid = boxFormCtx.box_id;
  if (!bid) return;
  var btn = document.getElementById('boxFormSave');
  btn.disabled = true;
  btn.textContent = '保存中...';
  var g = document.getElementById('boxFormGrid');
  var fields = {};
  var bx = getBoxById(bid);
  var st = bx ? getItem(bx.pid) : getItem(curPid);
  var prec = st && st.price_precision != null ? st.price_precision : 8;

  var rangeRows = g.querySelectorAll('.form-row-range[data-range-field]');
  for (var ri = 0; ri < rangeRows.length; ri++) {
    var row = rangeRows[ri];
    var fk = row.getAttribute('data-range-field');
    var loInp = row.querySelector('input[data-range-part="lo"]');
    var hiInp = row.querySelector('input[data-range-part="hi"]');
    if (!loInp || !hiInp) continue;
    var merged = mergeBoxRangeField(loInp.value, hiInp.value, fk, prec);
    if (merged === null) {
      btn.disabled = false;
      btn.textContent = '💾 保存';
      return;
    }
    fields[fk] = merged;
  }

  g.querySelectorAll('input[data-field],textarea[data-field]').forEach(function(inp) {
    var k = inp.getAttribute('data-field');
    if (!k) return;
    fields[k] = inp.value;
  });

  ['price_float', 'number_float', 'change_number_float', 'change_survival_time'].forEach(function(k) {
    if (Object.prototype.hasOwnProperty.call(fields, k) && fields[k] != null) fields[k] = String(fields[k]);
  });

  var fd = new FormData();
  fd.append('action', 'update_box_row');
  fd.append('box_id', bid);
  fd.append('fields', JSON.stringify(fields));
  try {
    var r = await fetch(getEffectiveMmApi(), { method: 'POST', body: fd }).then(function(r){ return r.json(); });
    if (!r.ok) throw new Error(r.error);
    toast(MM_TEXT.toastBoxSaved);
    closeBoxForm();
    loadData();
  } catch(e) { toast('❌ '+e.message); }
  btn.disabled = false;
  btn.textContent = '💾 保存';
}

function toast(msg) {
  var t=document.getElementById('toast');
  t.textContent=msg; t.classList.add('show');
  setTimeout(function(){t.classList.remove('show');},2000);
}

(function syncMmFormHints() {
  var h = document.getElementById('strategyFormHint');
  if (h) h.textContent = MM_TEXT.strategyFormHint;
})();

function initMmUiVersion() {
  var v = window.MM_CONFIG && window.MM_CONFIG.uiVersion;
  var el = document.getElementById('mmUiVersionCode');
  if (el && v) el.textContent = v;
}

function copyMmUiVersion(ev) {
  if (ev) ev.preventDefault();
  var v = (window.MM_CONFIG && window.MM_CONFIG.uiVersion) || '';
  var line = v ? ('MM UI ' + v) : '';
  if (!line) {
    toast('未配置 uiVersion');
    return;
  }
  function done() { toast('已复制：' + line); }
  function fallbackCopy() {
    var ta = document.createElement('textarea');
    ta.value = line;
    ta.setAttribute('readonly', '');
    ta.style.position = 'fixed';
    ta.style.left = '-9999px';
    document.body.appendChild(ta);
    ta.select();
    try {
      document.execCommand('copy');
      done();
    } catch (e) {
      toast('复制失败，请手动复制版本号');
    }
    document.body.removeChild(ta);
  }
  if (navigator.clipboard && navigator.clipboard.writeText) {
    navigator.clipboard.writeText(line).then(done).catch(fallbackCopy);
  } else {
    fallbackCopy();
  }
}
window.copyMmUiVersion = copyMmUiVersion;

initMmEndpointSidebarForm();
syncDepthDevBnTargetInput();
initMmUiVersion();
loadData();
