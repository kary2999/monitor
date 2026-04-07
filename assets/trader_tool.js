(function () {
  'use strict';

  const boot = window.TRADER_TOOL_BOOT || {};
  const API = boot.apiUrl || 'trader_tool_api.php';

  const LS = {
    symbolId: 'trader_tool_symbol_id',
    defaultUid: 'trader_tool_default_uid',
    usdt: 'trader_tool_avail_usdt',
    base: 'trader_tool_avail_base',
    follow: 'trader_tool_follow_ratio',
  };

  const state = {
    symbols: [],
    symbolId: null,
    currentSymbol: null,
    depth: null,
    lastMid: null,
    midChangePct: 0,
    pollTimer: null,
    selecting: false,
    selSide: null,
    anchorIdx: 0,
    endIdx: 0,
    selection: null,
    dragPointerId: null,
    captureEl: null,
    totalVol: 500000,
    splitN: 20,
    distMode: 'uniform',
  };

  function $(sel, root) {
    return (root || document).querySelector(sel);
  }

  function el(html) {
    const t = document.createElement('template');
    t.innerHTML = html.trim();
    return t.content.firstElementChild;
  }

  function loadLs(key, def) {
    try {
      const v = localStorage.getItem(key);
      return v == null || v === '' ? def : v;
    } catch {
      return def;
    }
  }

  function saveLs(key, val) {
    try {
      localStorage.setItem(key, String(val));
    } catch (_) {}
  }

  function parseNum(s) {
    const n = parseFloat(String(s).replace(/,/g, ''));
    return Number.isFinite(n) ? n : 0;
  }

  function fmtU(n) {
    if (!Number.isFinite(n) || n === 0) return '0';
    if (Math.abs(n) >= 1e6) return (n / 1e6).toFixed(2) + 'M';
    if (Math.abs(n) >= 1e4) return (n / 1e4).toFixed(2) + '万';
    return n.toLocaleString('en-US', { maximumFractionDigits: 0 });
  }

  function fmtPrice(p, prec) {
    const n = parseNum(p);
    return n.toLocaleString('en-US', {
      minimumFractionDigits: prec,
      maximumFractionDigits: prec,
    });
  }

  function isUserRow(uid) {
    const du = parseInt(loadLs(LS.defaultUid, ''), 10);
    if (!Number.isFinite(du) || du <= 0) return false;
    return Number(uid) === du;
  }

  function identityLabel(uid) {
    return isUserRow(uid) ? 'User' : 'Market Maker';
  }

  function identityClass(uid) {
    return isUserRow(uid) ? 'tt-id-user' : 'tt-id-mm';
  }

  async function fetchJSON(url) {
    const r = await fetch(url, { credentials: 'same-origin' });
    const t = await r.text();
    try {
      return JSON.parse(t);
    } catch {
      return { status: -1, msg: 'invalid json', raw: t.slice(0, 200) };
    }
  }

  function coinFromName(name) {
    if (!name || typeof name !== 'string') return 'BASE';
    const p = name.indexOf('_');
    return p > 0 ? name.slice(0, p).toUpperCase() : name.toUpperCase();
  }

  function displayPair(name) {
    if (!name || typeof name !== 'string') return name || '';
    const p = name.indexOf('_');
    if (p < 0) return name.toUpperCase();
    return name.slice(0, p).toUpperCase() + '/' + name.slice(p + 1).toUpperCase();
  }

  function normalizeSymbols(payload) {
    const arr = payload && payload.data;
    if (!Array.isArray(arr)) return [];
    return arr
      .filter((s) => s && Number(s.status) === 1 && Number(s.is_show) === 1)
      .sort((a, b) => Number(a.order_by) - Number(b.order_by));
  }

  function distributionWeights(mode, n) {
    if (n < 1) return [];
    if (mode === 'uniform') {
      const w = 1 / n;
      return Array.from({ length: n }, () => w);
    }
    if (mode === 'increasing') {
      let sum = (n * (n + 1)) / 2;
      return Array.from({ length: n }, (_, i) => (i + 1) / sum);
    }
    /* normal: bell-shaped weights */
    const mid = (n - 1) / 2;
    const sigma = Math.max(n / 4, 0.8);
    const raw = Array.from({ length: n }, (_, i) => {
      const x = i - mid;
      return Math.exp(-(x * x) / (2 * sigma * sigma));
    });
    const s = raw.reduce((a, b) => a + b, 0) || 1;
    return raw.map((x) => x / s);
  }

  function mockPlaceOrders(payload) {
    console.info('[TraderTool] mock place order (接口未开放)', payload);
    alert('下单接口暂未开放。已在控制台打印预览参数。');
  }

  function buildLayout() {
    const root = $('#trader-tool-root');
    if (!root) return;
    if (!boot.aclAllowed || boot.operatorRole === 'guest') {
      root.innerHTML =
        '<div class="tt-denied">无访问权限，请联系管理员配置 ACL。</div>';
      return;
    }

    root.innerHTML = `
<div class="tt-page">
  <div class="tt-head">
    <div class="tt-title-block">
      <h1>Maker order tool</h1>
      <div class="tt-sub">当前交易对 <span id="tt-active-pair">—</span></div>
    </div>
    <div class="tt-pair-tabs" id="tt-pair-tabs"></div>
  </div>

  <div class="tt-account-bar">
    <div class="tt-card-mini">
      <h3>默认账号</h3>
      <div class="tt-kv">
        <span class="lbl">操作员 / ACL 名称</span>
        <strong id="tt-op-name">—</strong>
        <span class="lbl">访问 IP</span>
        <strong id="tt-op-ip">—</strong>
        <span class="lbl">用于深度「User」标识的 UID</span>
        <input type="text" class="tt-inp" id="tt-default-uid" placeholder="填写 user_id，与深度 user_id 一致" autocomplete="off">
        <p class="tt-hint">未填写时深度身份列仅显示 Market Maker。UID 来自深度接口 <code>user_id</code> 字段。</p>
      </div>
    </div>
    <div class="tt-card-mini">
      <h3>资产（本地参考）</h3>
      <div class="tt-kv">
        <span class="lbl">可用 USDT</span>
        <input type="text" class="tt-inp" id="tt-asset-usdt" placeholder="0" autocomplete="off">
        <span class="lbl">可用基础币 <span id="tt-base-label">BASE</span></span>
        <input type="text" class="tt-inp" id="tt-asset-base" placeholder="0" autocomplete="off">
        <p class="tt-hint">下单接口未接入，此处仅作展示与校验参考；数值保存在本机浏览器。</p>
      </div>
    </div>
  </div>

  <div class="tt-status">
    <button type="button" class="tt-refresh" id="tt-refresh">刷新深度</button>
    <span id="tt-depth-msg"></span>
  </div>

  <div class="tt-metrics" id="tt-metrics"></div>

  <div class="tt-hold-row">
    <div class="tt-bar-wrap">
      <div style="display:flex;justify-content:space-between;font-size:11px;color:var(--text3);margin-bottom:4px">
        <span>User <span id="tt-bar-u-pct">0%</span></span>
        <span>Market Maker <span id="tt-bar-mm-pct">0%</span></span>
      </div>
      <div class="tt-bar" title="按当前深度档位金额占比（User UID 匹配）">
        <div class="tt-bar-user" id="tt-bar-user" style="width:50%"></div>
        <div class="tt-bar-mm" id="tt-bar-mm" style="width:50%"></div>
      </div>
    </div>
    <div class="tt-ctrl-inline">
      <label>交易对</label>
      <select class="tt-select" id="tt-symbol-select"></select>
      <label>价格跟随比例</label>
      <input type="range" class="tt-range" id="tt-follow" min="0" max="100" value="65">
      <span id="tt-follow-lbl" style="font-weight:700;min-width:36px">65%</span>
    </div>
  </div>

  <div class="tt-depth-wrap">
    <div class="tt-depth-head">
      <div class="tt-depth-side-title bid">Bids（买盘）</div>
      <div class="tt-depth-side-title ask">Asks（卖盘）</div>
    </div>
    <div class="tt-depth-grid">
      <div class="tt-depth-col bid">
        <div class="tt-depth-hint">拖拽选择区间</div>
        <table class="tt-tbl" id="tt-tbl-bid">
          <thead><tr>
            <th>Time</th><th>Price</th><th>Qty</th><th>Total(U)</th><th>Identity</th>
          </tr></thead>
          <tbody></tbody>
        </table>
      </div>
      <div class="tt-depth-col ask">
        <table class="tt-tbl" id="tt-tbl-ask">
          <thead><tr>
            <th>Time</th><th>Price</th><th>Qty</th><th>Total(U)</th><th>Identity</th>
          </tr></thead>
          <tbody></tbody>
        </table>
      </div>
    </div>
    <div class="tt-mid-row" id="tt-mid">Mid-price —</div>
  </div>

  <div class="tt-panel" id="tt-panel" style="display:none;margin-top:14px">
    <h2 id="tt-panel-title">委托配置</h2>
    <div class="tt-panel-row">
      <span>选中区间 <strong id="tt-sel-range">—</strong></span>
      <span>档内现有深度约 <strong id="tt-sel-depth">—</strong> U</span>
      <span>共 <strong id="tt-sel-n">0</strong> 笔挂单</span>
    </div>
    <div class="tt-form-grid">
      <div>
        <label>总金额 (USDT)</label>
        <input type="text" class="tt-inp" id="tt-vol" value="500000">
      </div>
      <div>
        <label>拆单数量</label>
        <input type="number" class="tt-inp" id="tt-split" min="1" value="20">
        <div class="tt-hint" id="tt-each-hint"></div>
      </div>
    </div>
    <div class="tt-tabs-inner" id="tt-dist-tabs">
      <button type="button" data-mode="uniform" class="active">均匀分布</button>
      <button type="button" data-mode="normal">正态分布</button>
      <button type="button" data-mode="increasing">递增分布</button>
    </div>
    <div class="tt-preview" id="tt-preview"></div>
    <div class="tt-panel-actions">
      <div class="tt-legend">
        <span><i style="background:var(--teal)"></i>Market Maker</span>
        <span><i style="background:var(--purple)"></i>User</span>
        <span><i style="background:var(--blue)"></i>选中区间</span>
      </div>
      <div>
        <button type="button" class="tt-btn tt-btn-ghost" id="tt-cancel-sel">取消</button>
        <button type="button" class="tt-btn tt-btn-buy" id="tt-confirm" style="display:none">确认买入</button>
        <button type="button" class="tt-btn tt-btn-sell" id="tt-confirm-sell" style="display:none">确认卖出</button>
      </div>
    </div>
  </div>
</div>
<div class="tt-tooltip" id="tt-tooltip" style="display:none"></div>`;

    $('#tt-op-name').textContent = boot.operatorName || '—';
    $('#tt-op-ip').textContent = boot.clientIp || '—';

    const uidInp = $('#tt-default-uid');
    uidInp.value = loadLs(LS.defaultUid, '');
    uidInp.addEventListener('change', () => {
      saveLs(LS.defaultUid, uidInp.value.trim());
      renderDepthTables();
      updateMetrics();
    });

    const usdtInp = $('#tt-asset-usdt');
    const baseInp = $('#tt-asset-base');
    usdtInp.value = loadLs(LS.usdt, '');
    baseInp.value = loadLs(LS.base, '');
    usdtInp.addEventListener('change', () => saveLs(LS.usdt, usdtInp.value.trim()));
    baseInp.addEventListener('change', () => saveLs(LS.base, baseInp.value.trim()));

    const follow = $('#tt-follow');
    follow.value = loadLs(LS.follow, '65');
    const followLbl = $('#tt-follow-lbl');
    followLbl.textContent = follow.value + '%';
    follow.addEventListener('input', () => {
      followLbl.textContent = follow.value + '%';
      saveLs(LS.follow, follow.value);
    });

    $('#tt-refresh').addEventListener('click', () => loadDepth());

    $('#tt-symbol-select').addEventListener('change', (e) => {
      clearSelection();
      const sid = e.target.value;
      state.symbolId = sid;
      saveLs(LS.symbolId, sid);
      syncSymbolMeta();
      loadDepth();
      renderTabs();
    });

    $('#tt-dist-tabs').addEventListener('click', (e) => {
      const btn = e.target.closest('button[data-mode]');
      if (!btn) return;
      state.distMode = btn.dataset.mode;
      $$('#tt-dist-tabs button').forEach((b) => b.classList.remove('active'));
      btn.classList.add('active');
      updatePanelPreview();
    });

    $('#tt-vol').addEventListener('input', () => {
      state.totalVol = parseNum($('#tt-vol').value);
      updatePanelPreview();
    });
    $('#tt-split').addEventListener('input', () => {
      state.splitN = Math.max(1, parseInt($('#tt-split').value, 10) || 1);
      updatePanelPreview();
    });

    $('#tt-cancel-sel').addEventListener('click', clearSelection);
    $('#tt-confirm').addEventListener('click', () => confirmOrder('buy'));
    $('#tt-confirm-sell').addEventListener('click', () => confirmOrder('sell'));

    document.addEventListener('pointermove', onPointerMove);
    document.addEventListener('pointerup', onPointerUp);
    document.addEventListener('pointercancel', onPointerUp);

    initSymbolsAndPoll();
  }

  function $$(sel, root) {
    return Array.from((root || document).querySelectorAll(sel));
  }

  function syncSymbolMeta() {
    const s = state.symbols.find((x) => String(x.symbol_id) === String(state.symbolId));
    state.currentSymbol = s || null;
    const pair = s ? displayPair(s.name) : '—';
    const elPair = $('#tt-active-pair');
    if (elPair) elPair.textContent = pair;
    const bl = $('#tt-base-label');
    if (bl) bl.textContent = s ? coinFromName(s.name) : 'BASE';
  }

  async function initSymbolsAndPoll() {
    const msg = $('#tt-depth-msg');
    msg.textContent = '加载交易对…';
    const data = await fetchJSON(API + '?action=symbols');
    state.symbols = normalizeSymbols(data);
    if (state.symbols.length === 0) {
      msg.textContent = '交易对加载失败';
      return;
    }
    let sid = loadLs(LS.symbolId, '');
    if (!state.symbols.some((s) => String(s.symbol_id) === String(sid))) {
      sid = String(state.symbols[0].symbol_id);
    }
    state.symbolId = sid;
    saveLs(LS.symbolId, sid);
    fillSymbolSelect();
    syncSymbolMeta();
    renderTabs();
    await loadDepth();
    if (state.pollTimer) clearInterval(state.pollTimer);
    state.pollTimer = setInterval(loadDepth, 4000);
    msg.textContent = '';
  }

  function fillSymbolSelect() {
    const sel = $('#tt-symbol-select');
    sel.innerHTML = state.symbols
      .map(
        (s) =>
          `<option value="${s.symbol_id}">${displayPair(s.name)}</option>`
      )
      .join('');
    sel.value = String(state.symbolId);
  }

  function renderTabs() {
    const wrap = $('#tt-pair-tabs');
    const list = state.symbols.filter((s) => /_usdt$/i.test(s.name || '')).slice(0, 8);
    wrap.innerHTML = list
      .map((s) => {
        const active = String(s.symbol_id) === String(state.symbolId) ? ' active' : '';
        return `<button type="button" class="tt-pair-tab${active}" data-sid="${s.symbol_id}">${displayPair(s.name)}</button>`;
      })
      .join('');
    wrap.querySelectorAll('.tt-pair-tab').forEach((btn) => {
      btn.addEventListener('click', () => {
        clearSelection();
        const sid = btn.getAttribute('data-sid');
        state.symbolId = sid;
        saveLs(LS.symbolId, sid);
        $('#tt-symbol-select').value = sid;
        syncSymbolMeta();
        renderTabs();
        loadDepth();
      });
    });
  }

  async function loadDepth() {
    const btn = $('#tt-refresh');
    const msg = $('#tt-depth-msg');
    if (btn) btn.disabled = true;
    const data = await fetchJSON(
      API + '?action=depth&symbol_id=' + encodeURIComponent(state.symbolId)
    );
    if (btn) btn.disabled = false;
    if (Number(data.status) !== 200 || !data.data || !data.data.depth) {
      msg.textContent = data.msg || '深度加载失败';
      state.depth = null;
      renderDepthTables();
      updateMetrics();
      return;
    }
    msg.textContent = '';
    state.depth = data.data;
    renderDepthTables();
    updateMetrics();
    updatePanelPreview();
  }

  function depthRows(side) {
    if (!state.depth || !state.depth.depth) return [];
    const raw = side === 'bid' ? state.depth.depth.bid : state.depth.depth.ask;
    if (!Array.isArray(raw)) return [];
    const prec = Number(state.depth.$pricePrecision) || 4;
    const nprec = Number(state.depth.$numPrecision) || 6;
    return raw.map((r, idx) => {
      const price = parseNum(r.price);
      const qty = parseNum(r.over_qty != null ? r.over_qty : r.number);
      const u = price * qty;
      return {
        idx,
        time: r.intval_time || r.date || '—',
        price,
        priceStr: fmtPrice(r.price, prec),
        qty,
        qtyStr: qty.toLocaleString('en-US', { maximumFractionDigits: nprec }),
        u,
        uid: r.user_id,
      };
    });
  }

  function renderDepthTables() {
    const bids = depthRows('bid');
    const asks = depthRows('ask');
    fillTableBody($('#tt-tbl-bid tbody'), bids, 'bid');
    fillTableBody($('#tt-tbl-ask tbody'), asks, 'ask');

    let midText = 'Mid-price —';
    const bestBid = bids[0]?.price;
    const bestAsk = asks[0]?.price;
    if (Number.isFinite(bestBid) && Number.isFinite(bestAsk)) {
      const mid = (bestBid + bestAsk) / 2;
      const prec = Number(state.depth && state.depth.$pricePrecision) || 4;
      if (state.lastMid != null && state.lastMid > 0) {
        state.midChangePct = ((mid - state.lastMid) / state.lastMid) * 100;
      }
      state.lastMid = mid;
      const chg = state.midChangePct;
      const chgStr =
        (chg >= 0 ? '+' : '') + chg.toFixed(2) + '%';
      const cls = chg >= 0 ? 'up' : 'down';
      midText = `Mid-price $${fmtPrice(String(mid), prec)} <span class="${cls}" style="font-weight:800">${chgStr}</span>`;
    }
    const midEl = $('#tt-mid');
    if (midEl) midEl.innerHTML = midText;

    applySelectionClass();
  }

  function fillTableBody(tbody, rows, side) {
    if (!tbody) return;
    tbody.innerHTML = rows
      .map((r) => {
        const pc = side === 'bid' ? 'tt-price-bid' : 'tt-price-ask';
        const ic = identityClass(r.uid);
        return `<tr data-tt-side="${side}" data-tt-idx="${r.idx}">
          <td>${escapeHtml(String(r.time))}</td>
          <td class="${pc}">${r.priceStr}</td>
          <td>${r.qtyStr}</td>
          <td>${fmtU(r.u)}</td>
          <td class="${ic}">${identityLabel(r.uid)}</td>
        </tr>`;
      })
      .join('');

    tbody.querySelectorAll('tr').forEach((tr) => {
      tr.addEventListener('pointerdown', (ev) => onRowPointerDown(ev, tr));
    });
  }

  function escapeHtml(s) {
    return s
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;');
  }

  function onRowPointerDown(ev, tr) {
    if (ev.button !== 0) return;
    const side = tr.getAttribute('data-tt-side');
    const idx = parseInt(tr.getAttribute('data-tt-idx'), 10);
    state.selecting = true;
    state.selSide = side;
    state.anchorIdx = idx;
    state.endIdx = idx;
    state.dragPointerId = ev.pointerId;
    state.captureEl = tr;
    try {
      tr.setPointerCapture(ev.pointerId);
    } catch (_) {}
    updateSelectionRange();
    showTooltip(ev.clientX, ev.clientY);
    ev.preventDefault();
  }

  function onPointerMove(ev) {
    if (!state.selecting) return;
    const under = document.elementFromPoint(ev.clientX, ev.clientY);
    const tr = under && under.closest && under.closest('tr[data-tt-side]');
    if (!tr) return;
    if (tr.getAttribute('data-tt-side') !== state.selSide) return;
    const idx = parseInt(tr.getAttribute('data-tt-idx'), 10);
    if (idx === state.endIdx) {
      moveTooltip(ev.clientX, ev.clientY);
      return;
    }
    state.endIdx = idx;
    updateSelectionRange();
    moveTooltip(ev.clientX, ev.clientY);
  }

  function onPointerUp(ev) {
    if (!state.selecting) return;
    state.selecting = false;
    if (state.captureEl) {
      try {
        state.captureEl.releasePointerCapture(ev.pointerId);
      } catch (_) {}
      state.captureEl = null;
    }
    hideTooltip();
    finalizeSelection();
  }

  function selIndexRange() {
    const a = state.anchorIdx;
    const b = state.endIdx;
    return [Math.min(a, b), Math.max(a, b)];
  }

  function updateSelectionRange() {
    applySelectionClass();
    const [lo, hi] = selIndexRange();
    const rows = depthRows(state.selSide);
    const slice = rows.filter((r) => r.idx >= lo && r.idx <= hi);
    const n = slice.length;
    const vol = slice.reduce((s, r) => s + r.qty, 0);
    const pMin = slice.length ? Math.min(...slice.map((r) => r.price)) : 0;
    const pMax = slice.length ? Math.max(...slice.map((r) => r.price)) : 0;
    const tip = $('#tt-tooltip');
    if (tip && state.selecting) {
      tip.style.display = 'block';
      tip.textContent = `${n} 笔 | ${fmtPrice(String(Math.min(pMin, pMax)), Number(state.depth && state.depth.$pricePrecision) || 4)} ~ ${fmtPrice(String(Math.max(pMin, pMax)), Number(state.depth && state.depth.$pricePrecision) || 4)} | 数量 ${vol.toLocaleString('en-US', { maximumFractionDigits: 8 })}`;
    }
  }

  function showTooltip(x, y) {
    const tip = $('#tt-tooltip');
    if (!tip) return;
    tip.style.display = 'block';
    moveTooltip(x, y);
  }

  function moveTooltip(x, y) {
    const tip = $('#tt-tooltip');
    if (!tip) return;
    tip.style.left = Math.min(x + 12, window.innerWidth - 300) + 'px';
    tip.style.top = Math.min(y + 12, window.innerHeight - 80) + 'px';
  }

  function hideTooltip() {
    const tip = $('#tt-tooltip');
    if (tip) tip.style.display = 'none';
  }

  function applySelectionClass() {
    $$('#tt-tbl-bid tr, #tt-tbl-ask tr').forEach((tr) => tr.classList.remove('tt-sel'));
    if (!state.selecting && !state.selection) return;
    const side = state.selecting ? state.selSide : state.selection.side;
    const lo = state.selecting ? selIndexRange()[0] : state.selection.lo;
    const hi = state.selecting ? selIndexRange()[1] : state.selection.hi;
    const sel = `#tt-tbl-${side} tr[data-tt-idx]`;
    $$(sel).forEach((tr) => {
      const idx = parseInt(tr.getAttribute('data-tt-idx'), 10);
      if (idx >= lo && idx <= hi) tr.classList.add('tt-sel');
    });
  }

  function finalizeSelection() {
    const [lo, hi] = selIndexRange();
    if (state.selSide == null) return;
    state.selection = { side: state.selSide, lo, hi };
    state.selecting = false;
    applySelectionClass();
    openPanel();
  }

  function clearSelection() {
    state.selection = null;
    state.selSide = null;
    applySelectionClass();
    const panel = $('#tt-panel');
    if (panel) panel.style.display = 'none';
  }

  function selectedSlice() {
    if (!state.selection) return [];
    const rows = depthRows(state.selection.side);
    const { lo, hi } = state.selection;
    return rows.filter((r) => r.idx >= lo && r.idx <= hi);
  }

  function openPanel() {
    const panel = $('#tt-panel');
    const slice = selectedSlice();
    if (!panel || slice.length === 0) {
      if (panel) panel.style.display = 'none';
      return;
    }
    const side = state.selection.side;
    const isBuy = side === 'bid';
    panel.style.display = 'block';
    $('#tt-panel-title').textContent = isBuy ? '买入委托配置' : '卖出委托配置';
    $('#tt-confirm').style.display = isBuy ? 'inline-block' : 'none';
    $('#tt-confirm-sell').style.display = isBuy ? 'none' : 'inline-block';

    const prec = Number(state.depth && state.depth.$pricePrecision) || 4;
    const prices = slice.map((r) => r.price);
    const pLo = Math.min(...prices);
    const pHi = Math.max(...prices);
    $('#tt-sel-range').textContent = `${fmtPrice(String(pLo), prec)} ~ ${fmtPrice(String(pHi), prec)}`;
    const depthU = slice.reduce((s, r) => s + r.u, 0);
    $('#tt-sel-depth').textContent = fmtU(depthU);
    $('#tt-sel-n').textContent = String(slice.length);

    state.totalVol = parseNum($('#tt-vol').value) || 500000;
    state.splitN = Math.max(1, parseInt($('#tt-split').value, 10) || 20);
    updatePanelPreview();
  }

  function updatePanelPreview() {
    const panel = $('#tt-panel');
    if (!panel || panel.style.display === 'none' || !state.selection) return;

    const slice = selectedSlice();
    const prec = Number(state.depth && state.depth.$pricePrecision) || 4;
    const prices = slice.map((r) => r.price);
    const pLo = prices.length ? Math.min(...prices) : 0;
    const pHi = prices.length ? Math.max(...prices) : 0;

    const totalVol = parseNum($('#tt-vol').value) || 0;
    const n = Math.max(1, parseInt($('#tt-split').value, 10) || 1);
    state.totalVol = totalVol;
    state.splitN = n;
    const each = n > 0 ? totalVol / n : 0;
    $('#tt-each-hint').textContent =
      '单笔约 ' + fmtU(each) + ' U（按金额拆单，非最终成交）';

    const depthU = slice.reduce((s, r) => s + r.u, 0);
    const newTotal = depthU + totalVol;
    const pct = depthU > 0 ? ((totalVol / depthU) * 100).toFixed(0) : '—';

    const side = state.selection.side;
    const sideWord = side === 'bid' ? '买' : '卖';
    const preview = $('#tt-preview');
    preview.textContent = `预览：在 ${fmtPrice(String(pLo), prec)}~${fmtPrice(String(pHi), prec)} 区间挂${sideWord}单，共 ${n} 笔，合计约 ${fmtU(totalVol)} USDT。完成后该区间深度约 ${fmtU(newTotal)} U（相对当前区间约 +${pct}%）。`;
  }

  function confirmOrder(kind) {
    const slice = selectedSlice();
    if (!slice.length) return;
    const totalVol = parseNum($('#tt-vol').value) || 0;
    const n = Math.max(1, parseInt($('#tt-split').value, 10) || 1);
    const weights = distributionWeights(state.distMode, n);
    const orders = weights.map((w) => ({
      usdt: totalVol * w,
      weight: w,
    }));
    const prices = slice.map((r) => r.price);
    const pMin = Math.min(...prices);
    const pMax = Math.max(...prices);

    mockPlaceOrders({
      kind,
      symbol_id: state.symbolId,
      symbol: state.currentSymbol && state.currentSymbol.name,
      priceRange: [pMin, pMax],
      side: state.selection.side,
      totalUsdt: totalVol,
      split: n,
      distMode: state.distMode,
      weights,
      ordersPreview: orders,
      note: '下单接口未开放',
    });
  }

  function updateMetrics() {
    const bids = depthRows('bid');
    const asks = depthRows('ask');
    let uUser = 0;
    let uMm = 0;
    const add = (rows) => {
      rows.forEach((r) => {
        if (isUserRow(r.uid)) uUser += r.u;
        else uMm += r.u;
      });
    };
    add(bids);
    add(asks);
    const tot = uUser + uMm;
    const pctU = tot > 0 ? (uUser / tot) * 100 : 50;
    const pctM = tot > 0 ? (uMm / tot) * 100 : 50;
    $('#tt-bar-user').style.width = pctU + '%';
    $('#tt-bar-mm').style.width = pctM + '%';
    $('#tt-bar-u-pct').textContent = pctU.toFixed(1) + '%';
    $('#tt-bar-mm-pct').textContent = pctM.toFixed(1) + '%';

    const prec = Number(state.depth && state.depth.$pricePrecision) || 2;
    const bestBid = bids[0]?.price;
    const bestAsk = asks[0]?.price;
    let mid = null;
    if (Number.isFinite(bestBid) && Number.isFinite(bestAsk)) {
      mid = (bestBid + bestAsk) / 2;
    }

    const chg = state.midChangePct;
    const chgStr = (chg >= 0 ? '+' : '') + chg.toFixed(2) + '%';
    const chgCls = chg >= 0 ? 'up' : 'down';

    const metrics = $('#tt-metrics');
    if (!metrics) return;
    metrics.innerHTML = `
<div class="tt-metric">
  <div class="k">Current Mid-price</div>
  <div class="v">${mid == null ? '—' : '$' + fmtPrice(String(mid), prec)}</div>
  <div class="chg ${chgCls}">${mid == null ? '—' : chgStr}</div>
</div>
<div class="tt-metric">
  <div class="k">User 深度金额占比</div>
  <div class="v">${fmtU(uUser)}</div>
  <div class="chg">${pctU.toFixed(1)}%</div>
</div>
<div class="tt-metric">
  <div class="k">MM 深度金额占比</div>
  <div class="v">${fmtU(uMm)}</div>
  <div class="chg">${pctM.toFixed(1)}%</div>
</div>
<div class="tt-metric">
  <div class="k">User 参考成本价</div>
  <div class="v">${mid == null ? '—' : '$' + fmtPrice(String(mid * 0.985), prec)}</div>
  <div class="chg up">演示 +0%</div>
</div>
<div class="tt-metric">
  <div class="k">24h 成交量</div>
  <div class="v">—</div>
  <div class="chg">接口未接</div>
</div>`;
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', buildLayout);
  } else {
    buildLayout();
  }
})();
