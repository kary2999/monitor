<?php
require '_base.php';
tool_head('深度观察面板', '
body{padding:10px}
.ctrl-bar{display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:10px}
.stats-bar{background:var(--bg2);border:1px solid var(--border);border-radius:10px;
  padding:10px 16px;display:flex;flex-wrap:wrap;gap:10px 24px;margin-bottom:10px}
.stat-kv{display:flex;flex-direction:column;gap:1px}
.stat-k{font-size:10px;font-weight:700;color:var(--text3);text-transform:uppercase;letter-spacing:.4px}
.stat-v{font-family:monospace;font-size:14px;font-weight:700}
.c-red{color:var(--red)} .c-green{color:var(--green)} .c-blue{color:var(--blue)} .c-text{color:var(--text)}
/* 外部交易所延迟 */
.ws-bar{display:flex;gap:12px;flex-wrap:wrap;margin-bottom:10px;align-items:center}
.ws-badge{display:flex;align-items:center;gap:5px;font-size:12px;font-weight:600;padding:4px 10px;
  border-radius:7px;border:1px solid var(--border);background:var(--bg2)}
.ws-dot{width:8px;height:8px;border-radius:50%}
.dot-green{background:var(--green)} .dot-yellow{background:var(--yellow)} .dot-red{background:var(--red)} .dot-grey{background:var(--text3)}
/* 图表 */
.chart-wrap{width:100%;height:340px;position:relative;margin-bottom:10px}
.chart-wrap canvas{border-radius:10px;border:1px solid var(--border)}
/* 表格 */
.depth-tables{display:grid;grid-template-columns:1fr 1fr;gap:10px}
@media(max-width:640px){.depth-tables{grid-template-columns:1fr}}
.depth-table{background:var(--bg2);border:1px solid var(--border);border-radius:10px;overflow:hidden}
.depth-table-head{display:grid;grid-template-columns:1fr 1fr 1fr 60px 50px;padding:6px 10px;
  background:var(--bg3);border-bottom:1px solid var(--border);font-size:11px;font-weight:700;
  color:var(--text3);text-transform:uppercase;letter-spacing:.4px;gap:4px}
.depth-table-body{max-height:360px;overflow-y:auto;scrollbar-width:thin}
.depth-row{display:grid;grid-template-columns:1fr 1fr 1fr 60px 50px;padding:5px 10px;
  border-bottom:1px solid var(--border2);font-family:monospace;font-size:11px;align-items:center;
  position:relative;gap:4px}
.depth-row:last-child{border:none}
.depth-row.filtered{display:none}
.depth-row .bar{position:absolute;top:0;bottom:0;opacity:.1;pointer-events:none}
.ask-bar{background:var(--red);right:0} .bid-bar{background:var(--green);left:0}
.ask-price{font-weight:700;color:var(--red)} .bid-price{font-weight:700;color:var(--green)}
.cell-r{text-align:right;color:var(--text2)} .cell-uid{text-align:right;color:var(--text3)}
.cell-age{text-align:right;color:var(--text3);font-size:10px}
.uid-tag{display:inline-block;padding:1px 5px;border-radius:4px;font-size:10px;background:var(--bg3)}
/* 可搜索下拉框 */
.search-select{position:relative;display:inline-block}
.search-select input{background:var(--bg3);border:1px solid var(--border);border-radius:7px;color:var(--text);font-size:13px;padding:7px 10px;outline:none;cursor:pointer}
.search-select input:focus{border-color:var(--blue);box-shadow:0 0 0 3px rgba(88,166,255,.1)}
.search-dropdown{display:none;position:absolute;top:100%;left:0;right:0;min-width:200px;max-height:320px;overflow-y:auto;background:var(--bg2);border:1px solid var(--border);border-radius:8px;box-shadow:0 8px 24px rgba(0,0,0,.4);z-index:1000;margin-top:4px}
.search-dropdown.open{display:block}
.search-dropdown-item{padding:8px 12px;font-size:13px;cursor:pointer;border-bottom:1px solid var(--border2)}
.search-dropdown-item:last-child{border:none}
.search-dropdown-item:hover,.search-dropdown-item.active{background:var(--bg3)}
.search-dropdown-item.selected{background:var(--blue-bg);color:var(--blue)}
.search-dropdown-empty{padding:12px;text-align:center;color:var(--text3);font-size:12px}
');
?>

<script src="../assets/chart.min.js"></script>

<!-- 控制栏 -->
<div class="ctrl-bar">
  <div style="position:relative">
    <label>交易对</label>
    <div class="search-select" id="symbolSelectWrap">
      <input type="text" id="symbolSearch" placeholder="搜索..." autocomplete="off" style="width:165px">
      <div class="search-dropdown" id="symbolDropdown"></div>
    </div>
    <input type="hidden" id="symbolSelect" value="22">
  </div>
  <div>
    <label>环境</label>
    <select id="depthEnv" style="width:115px">
      <option value="http://18.177.36.184/spot/debug/depth">Len</option>
      <option value="https://app.hxexchge1.com/spot/read/debug/depth">DEV1</option>
      <option value="https://app.bullxcow.com/spot/read/debug/depth" selected>生产</option>
    </select>
  </div>
  <div>
    <label>档数</label>
    <input id="depthLimit" type="number" value="50" style="width:58px">
  </div>
  <div>
    <label>UID筛选</label>
    <input id="uidFilter" type="text" placeholder="全部" style="width:80px" oninput="applyUidFilter()">
  </div>
  <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
    <button class="btn btn-blue" onclick="loadDepth()">查询</button>
    <label style="margin:0;display:flex;align-items:center;gap:4px;font-size:12px;color:var(--text2);cursor:pointer;white-space:nowrap">
      <input type="checkbox" id="autoDepth" onchange="toggleAuto()" style="all:revert;cursor:pointer">
      自动
      <input id="autoSec" type="number" value="3"
        style="width:38px;padding:3px 5px;font-size:12px;background:var(--bg3);border:1px solid var(--border);border-radius:5px;color:var(--text);text-align:center">
      s
    </label>
    <span id="depthStatus"></span>
    <span class="text2" id="depthTime" style="font-size:11px"></span>
  </div>
</div>

<!-- 统计栏 -->
<div class="stats-bar" id="statsBar" style="display:none">
  <div class="stat-kv"><span class="stat-k">Ask Price</span> <span class="stat-v c-red"   id="st_ap">-</span></div>
  <div class="stat-kv"><span class="stat-k">Bid Price</span> <span class="stat-v c-green" id="st_bp">-</span></div>
  <div class="stat-kv"><span class="stat-k">Ask Vol(U)</span><span class="stat-v c-red"   id="st_av">-</span></div>
  <div class="stat-kv"><span class="stat-k">Bid Vol(U)</span><span class="stat-v c-green" id="st_bv">-</span></div>
  <div class="stat-kv"><span class="stat-k">Mid Price</span> <span class="stat-v c-blue"  id="st_mp">-</span></div>
  <div class="stat-kv"><span class="stat-k">Spread</span>   <span class="stat-v c-text"  id="st_sp">-</span></div>
  <div class="stat-kv"><span class="stat-k">Ask Orders</span><span class="stat-v c-red"  id="st_ac">-</span></div>
  <div class="stat-kv"><span class="stat-k">Bid Orders</span><span class="stat-v c-green" id="st_bc">-</span></div>
</div>

<!-- 外部交易所 WS 状态栏 -->
<div class="ws-bar">
  <span style="font-size:12px;color:var(--text3);font-weight:600;white-space:nowrap">对比交易所：</span>
  <div class="ws-badge"><div class="ws-dot dot-grey" id="bn_dot"></div><span style="color:#F0A500;font-weight:700">Binance</span><span class="text2" id="bn_info" style="font-size:11px">未连接</span></div>
  <div class="ws-badge"><div class="ws-dot dot-grey" id="gt_dot"></div><span style="color:#1677ff;font-weight:700">Gate</span><span class="text2" id="gt_info" style="font-size:11px">未连接</span></div>
  <div class="ws-badge"><div class="ws-dot dot-grey" id="okx_dot"></div><span style="color:#6B57FF;font-weight:700">OKX</span><span class="text2" id="okx_info" style="font-size:11px">未连接</span></div>
  <div class="ws-badge"><div class="ws-dot dot-grey" id="kc_dot"></div><span style="color:#23AF91;font-weight:700">KuCoin</span><span class="text2" id="kc_info" style="font-size:11px">未连接</span></div>
  <div class="ws-badge"><div class="ws-dot dot-grey" id="bg_dot"></div><span style="color:#FF7043;font-weight:700">Bitget</span><span class="text2" id="bg_info" style="font-size:11px">未连接</span></div>
  <button class="btn btn-green" style="padding:4px 12px;font-size:12px" onclick="connectExchanges()" title="服务端REST轮询（推荐）">连接</button>
  <button class="btn btn-blue" style="padding:4px 12px;font-size:12px" onclick="connectExchangesWs()" title="浏览器WebSocket">WS</button>
  <button class="btn btn-red"   style="padding:4px 12px;font-size:12px" onclick="disconnectExchanges()">断开</button>
</div>

<!-- 深度图 -->
<div class="chart-wrap" id="chartWrap" style="display:none">
  <canvas id="depthChart"></canvas>
</div>

<!-- 深度对比分析表 -->
<div id="cmpWrap" style="display:none;margin-bottom:10px">
  <div style="background:var(--bg2);border:1px solid var(--border);border-radius:10px;overflow:hidden">
    <div style="padding:8px 14px;background:var(--bg3);border-bottom:1px solid var(--border);font-size:13px;font-weight:700;display:flex;align-items:center;gap:10px">
      📊 深度对比（距中间价范围内累计量）
      <span style="font-size:11px;font-weight:400;color:var(--text3)">覆盖率 = 本平台 / Binance</span>
    </div>
    <div style="overflow-x:auto">
      <table style="width:100%;border-collapse:collapse;font-size:12px">
        <thead>
          <tr style="background:var(--bg3);color:var(--text3)">
            <th style="padding:6px 12px;text-align:left;font-weight:600;border-bottom:1px solid var(--border)">范围</th>
            <th style="padding:6px 10px;text-align:right;color:var(--red);font-weight:600;border-bottom:1px solid var(--border)">本平台 Ask</th>
            <th style="padding:6px 10px;text-align:right;color:var(--green);font-weight:600;border-bottom:1px solid var(--border)">本平台 Bid</th>
            <th style="padding:6px 10px;text-align:right;color:#f0a500;font-weight:600;border-bottom:1px solid var(--border)">Binance Ask</th>
            <th style="padding:6px 10px;text-align:right;color:#f0a500;font-weight:600;border-bottom:1px solid var(--border)">Binance Bid</th>
            <th style="padding:6px 10px;text-align:right;color:#58a6ff;font-weight:600;border-bottom:1px solid var(--border)">Gate Ask</th>
            <th style="padding:6px 10px;text-align:right;color:#58a6ff;font-weight:600;border-bottom:1px solid var(--border)">Gate Bid</th>
            <th style="padding:6px 10px;text-align:right;font-weight:600;border-bottom:1px solid var(--border)">Ask 覆盖%</th>
            <th style="padding:6px 10px;text-align:right;font-weight:600;border-bottom:1px solid var(--border)">Bid 覆盖%</th>
          </tr>
        </thead>
        <tbody id="cmpBody"></tbody>
      </table>
    </div>
  </div>
</div>

<!-- 买卖表格 -->
<div class="depth-tables" id="depthTables" style="display:none">
  <div class="depth-table">
    <div style="padding:7px 10px;background:var(--bg3);border-bottom:1px solid var(--border);font-size:13px;font-weight:700;color:var(--red)">卖盘 Ask</div>
    <div class="depth-table-head"><span>价格</span><span style="text-align:right">数量</span><span style="text-align:right">累计</span><span style="text-align:right">UID</span><span style="text-align:right">时长</span></div>
    <div class="depth-table-body" id="askTable"></div>
  </div>
  <div class="depth-table">
    <div style="padding:7px 10px;background:var(--bg3);border-bottom:1px solid var(--border);font-size:13px;font-weight:700;color:var(--green)">买盘 Bid</div>
    <div class="depth-table-head"><span>价格</span><span style="text-align:right">数量</span><span style="text-align:right">累计</span><span style="text-align:right">UID</span><span style="text-align:right">时长</span></div>
    <div class="depth-table-body" id="bidTable"></div>
  </div>
</div>

<script>
const EXCHANGE_INFO = 'https://app.nn88zl.com/spot/read/pub/exchangeInfo?app_id=AwyOTFRlsfQ5mRkqwCNaEd5T';
let depthChart = null, autoTimer = null;
let bnWs = null, gtWs = null;
// 统一使用 extDepth，保留兼容引用
let bnDepth = {asks:[], bids:[]};
let gtDepth = {asks:[], bids:[]};
let symbolMap = {};  // id -> {name, bnSym, gtSym}
let symbolList = []; // [{id, name, display}]

// ── 可搜索下拉框 ──
const searchInput = null;
const dropdown = null;

function initSearchSelect() {
  const input = document.getElementById('symbolSearch');
  const dropdown = document.getElementById('symbolDropdown');
  const hidden = document.getElementById('symbolSelect');
  
  // 点击输入框显示下拉
  input.addEventListener('focus', () => {
    renderDropdown('');
    dropdown.classList.add('open');
  });
  
  // 输入搜索
  input.addEventListener('input', (e) => {
    renderDropdown(e.target.value);
    dropdown.classList.add('open');
  });
  
  // 点击外部关闭
  document.addEventListener('click', (e) => {
    if (!e.target.closest('#symbolSelectWrap')) {
      dropdown.classList.remove('open');
    }
  });
  
  // 键盘导航
  input.addEventListener('keydown', (e) => {
    const items = dropdown.querySelectorAll('.search-dropdown-item');
    const active = dropdown.querySelector('.search-dropdown-item.active');
    let idx = Array.from(items).indexOf(active);
    
    if (e.key === 'ArrowDown') {
      e.preventDefault();
      idx = Math.min(idx + 1, items.length - 1);
      items.forEach((it, i) => it.classList.toggle('active', i === idx));
      items[idx]?.scrollIntoView({block: 'nearest'});
    } else if (e.key === 'ArrowUp') {
      e.preventDefault();
      idx = Math.max(idx - 1, 0);
      items.forEach((it, i) => it.classList.toggle('active', i === idx));
      items[idx]?.scrollIntoView({block: 'nearest'});
    } else if (e.key === 'Enter') {
      e.preventDefault();
      if (active) active.click();
    } else if (e.key === 'Escape') {
      dropdown.classList.remove('open');
    }
  });
}

function renderDropdown(query) {
  const dropdown = document.getElementById('symbolDropdown');
  const hidden = document.getElementById('symbolSelect');
  const currentVal = hidden.value;
  const q = query.toLowerCase().trim();
  
  const filtered = symbolList.filter(s => 
    !q || s.name.toLowerCase().includes(q) || s.display.toLowerCase().includes(q) || String(s.id).includes(q)
  );
  
  if (filtered.length === 0) {
    dropdown.innerHTML = '<div class="search-dropdown-empty">无匹配结果</div>';
    return;
  }
  
  dropdown.innerHTML = filtered.map((s, i) => 
    `<div class="search-dropdown-item${s.id == currentVal ? ' selected' : ''}${i === 0 ? ' active' : ''}" data-id="${s.id}" data-name="${s.display}">${s.display}</div>`
  ).join('');
  
  // 绑定点击
  dropdown.querySelectorAll('.search-dropdown-item').forEach(item => {
    item.addEventListener('click', () => {
      const id = item.dataset.id;
      const name = item.dataset.name;
      hidden.value = id;
      document.getElementById('symbolSearch').value = name;
      dropdown.classList.remove('open');
      onSymbolChange();
    });
  });
}

// ── 初始化 ──
window.addEventListener('load', function() {
  initSearchSelect();
  
  fetch(EXCHANGE_INFO)
    .then(r => r.json())
    .then(d => {
      const symbols = (d.data || {}).symbols || [];
      symbolList = [];
      symbols.filter(s=>s.status===1).sort((a,b)=>a.symbol_id-b.symbol_id).forEach(s => {
        const raw  = String(s.name || '');
        const name = raw.replace('_','/').toUpperCase();
        const parts = raw.split('_');
        symbolMap[s.symbol_id] = {
          name,
          bnSym: parts.join('').toUpperCase(),
          gtSym: parts.join('_').toUpperCase(),
        };
        symbolList.push({
          id: s.symbol_id,
          name: name,
          display: name + ' (' + s.symbol_id + ')'
        });
      });
      // 设置默认值
      const defaultSym = symbolList.find(s => s.id === 22) || symbolList[0];
      if (defaultSym) {
        document.getElementById('symbolSelect').value = defaultSym.id;
        document.getElementById('symbolSearch').value = defaultSym.display;
      }
      loadDepth();
    })
    .catch(() => {
      symbolMap[22] = {name:'BTC/USDT', bnSym:'BTCUSDT', gtSym:'BTC_USDT'};
      symbolList = [{id: 22, name: 'BTC/USDT', display: 'BTC/USDT (22)'}];
      document.getElementById('symbolSelect').value = '22';
      document.getElementById('symbolSearch').value = 'BTC/USDT (22)';
      loadDepth();
    });
});

function onSymbolChange() {
  disconnectExchanges();
  // 切换交易对时重置图表（价格范围不同需要重建）
  if (depthChart) { depthChart.destroy(); depthChart = null; }
  loadDepth();
}

// ── 平台深度 ──
function loadDepth() {
  const sid  = document.getElementById('symbolSelect').value || '22';
  const base = document.getElementById('depthEnv').value;
  document.getElementById('depthStatus').innerHTML = '<span class="tag tag-blue">⏳</span>';
  fetch(base + '?symbol_id=' + encodeURIComponent(sid))
    .then(r => r.json())
    .then(d => { renderDepth(d); document.getElementById('depthTime').textContent = new Date().toLocaleTimeString(); document.getElementById('depthStatus').innerHTML = '<span class="tag tag-ok">✅</span>'; })
    .catch(e => { document.getElementById('depthStatus').innerHTML = '<span class="tag tag-err">❌ ' + e.message + '</span>'; });
}

function fmtP(n,dec){ const v=parseFloat(n); if(isNaN(v)) return '-'; return v.toLocaleString('en-US',{minimumFractionDigits:dec||2,maximumFractionDigits:8}); }
function fmtQ(n){ const v=parseFloat(n); if(isNaN(v)||v===0) return '0'; if(v>=1e6) return (v/1e6).toFixed(3)+'M'; if(v>=1e3) return (v/1e3).toFixed(3)+'K'; return v.toFixed(4); }

function renderDepth(resp) {
  const data  = resp.data || resp;
  const stats = data.stats || {};
  const limit = parseInt(document.getElementById('depthLimit').value) || 50;

  // 详细档位来自 depth.ask / depth.bid（含 user_id）
  const rawAskDetail = (data.depth && data.depth.ask) ? data.depth.ask : [];
  const rawBidDetail = (data.depth && data.depth.bid) ? data.depth.bid : [];

  // 简化价格数组用于图表
  function normSimple(arr) {
    return (arr||[]).slice(0,limit).map(r=>Array.isArray(r)?[parseFloat(r[0]),parseFloat(r[1])]:[parseFloat(r.price||0),parseFloat(r.over_qty||r.qty||0)]).filter(r=>r[0]>0&&r[1]>0);
  }
  const asks = normSimple(rawAskDetail.length ? rawAskDetail : data.asks).sort((a,b)=>a[0]-b[0]);
  const bids = normSimple(rawBidDetail.length ? rawBidDetail : data.bids).sort((a,b)=>b[0]-a[0]);

  const topAsk = asks.length ? asks[0][0] : parseFloat(stats.ask_price||0);
  const topBid = bids.length ? bids[0][0] : parseFloat(stats.bid_price||0);
  const mid    = topAsk&&topBid ? (topAsk+topBid)/2 : (topAsk||topBid);
  const spread = topAsk&&topBid ? ((topAsk-topBid)/mid*100) : 0;
  let askU=0, bidU=0;
  asks.forEach(r=>askU+=r[1]*r[0]);
  bids.forEach(r=>bidU+=r[1]*r[0]);

  document.getElementById('statsBar').style.display='flex';
  document.getElementById('st_ap').textContent = fmtP(topAsk||stats.ask_price);
  document.getElementById('st_bp').textContent = fmtP(topBid||stats.bid_price);
  document.getElementById('st_av').textContent = fmtQ(askU);
  document.getElementById('st_bv').textContent = fmtQ(bidU);
  document.getElementById('st_mp').textContent = fmtP(mid);
  document.getElementById('st_sp').textContent = spread ? spread.toFixed(4)+'%' : (stats.diff_rate||'-');
  document.getElementById('st_ac').textContent = asks.length;
  document.getElementById('st_bc').textContent = bids.length;

  document.getElementById('chartWrap').style.display='block';
  
  // 保存本平台数据，供 refreshOverlay 使用
  _lastMyAsks = asks;
  _lastMyBids = bids;
  _lastMid = mid;

  buildChart(asks, bids);
  buildCmpTable(asks, bids, mid);

  // ── 详细表格（含 user_id）──
  document.getElementById('depthTables').style.display='grid';

  function buildTable(detailArr, type, container) {
    const isAsk = type==='ask';
    const sorted = [...detailArr].sort((a,b) => isAsk ? parseFloat(a.price)-parseFloat(b.price) : parseFloat(b.price)-parseFloat(a.price));
    const maxCum = sorted.reduce((s,r)=>s+parseFloat(r.over_qty||0),0);
    let cum=0;
    container.innerHTML = sorted.slice(0,limit).map(row => {
      const p   = parseFloat(row.price||0);
      const q   = parseFloat(row.over_qty||row.qty||0);
      const uid = row.user_id || '-';
      const age = row.intval_time || '-';
      cum += q;
      const pct = maxCum>0 ? (cum/maxCum*100).toFixed(1) : 0;
      return '<div class="depth-row" data-uid="'+uid+'">' +
        '<div class="bar '+(isAsk?'ask-bar':'bid-bar')+'" style="width:'+pct+'%"></div>' +
        '<span class="'+(isAsk?'ask-price':'bid-price')+'">'+fmtP(p)+'</span>' +
        '<span class="cell-r">'+fmtQ(q)+'</span>' +
        '<span class="cell-r">'+fmtQ(cum)+'</span>' +
        '<span class="cell-uid uid-tag">'+uid+'</span>' +
        '<span class="cell-age">'+age+'</span>' +
      '</div>';
    }).join('');
  }

  buildTable(rawAskDetail.length ? rawAskDetail : asks.map(([p,q])=>({price:p,over_qty:q})), 'ask', document.getElementById('askTable'));
  buildTable(rawBidDetail.length ? rawBidDetail : bids.map(([p,q])=>({price:p,over_qty:q})), 'bid', document.getElementById('bidTable'));

  applyUidFilter();
}

// ── UID 筛选 ──
function applyUidFilter() {
  const uid = document.getElementById('uidFilter').value.trim();
  document.querySelectorAll('.depth-row').forEach(row => {
    row.classList.toggle('filtered', uid && row.getAttribute('data-uid') !== uid);
  });
}

// ── 深度对比分析表 ──
function buildCmpTable(myAsks, myBids, mid) {
  if (!mid) return;
  const ranges = [0.001, 0.003, 0.005, 0.01, 0.02, 0.05];

  function volInRange(arr, isBid, pct) {
    const lo = mid * (1 - pct), hi = mid * (1 + pct);
    // 不限制必须在 mid 的一侧，只要在 [lo, hi] 范围内的都算
    return arr.filter(([p]) => p >= lo && p <= hi)
              .reduce((s,[,q]) => s + q, 0);
  }

  // 使用统一的 extDepth 对象
  const bnA  = (extDepth.bn.asks||[]).map(r=>[parseFloat(r[0]),parseFloat(r[1])]);
  const bnB  = (extDepth.bn.bids||[]).map(r=>[parseFloat(r[0]),parseFloat(r[1])]);
  const gtA  = (extDepth.gt.asks||[]).map(r=>[parseFloat(r[0]),parseFloat(r[1])]);
  const gtB  = (extDepth.gt.bids||[]).map(r=>[parseFloat(r[0]),parseFloat(r[1])]);
  const hasBn = bnA.length > 0, hasGt = gtA.length > 0;

  document.getElementById('cmpWrap').style.display = 'block';
  const tbody = document.getElementById('cmpBody');
  tbody.innerHTML = ranges.map((pct, i) => {
    const pctLabel = (pct * 100).toFixed(1) + '%';
    const mA  = volInRange(myAsks, false, pct);
    const mB  = volInRange(myBids, true,  pct);
    const bA  = hasBn ? volInRange(bnA, false, pct) : null;
    const bB  = hasBn ? volInRange(bnB, true,  pct) : null;
    const gA  = hasGt ? volInRange(gtA, false, pct) : null;
    const gB  = hasGt ? volInRange(gtB, true,  pct) : null;
    const rA  = bA > 0 ? (mA / bA * 100) : null;
    const rB  = bB > 0 ? (mB / bB * 100) : null;

    function coverColor(r) {
      if (r === null) return 'var(--text3)';
      if (r >= 80) return 'var(--green)';
      if (r >= 40) return 'var(--yellow)';
      return 'var(--red)';
    }
    const bg = i % 2 === 0 ? '' : 'background:var(--bg3)';
    return '<tr style="border-bottom:1px solid var(--border2);'+bg+'">' +
      '<td style="padding:5px 12px;font-weight:700;color:var(--text2)">±' + pctLabel + '</td>' +
      '<td style="padding:5px 10px;text-align:right;color:var(--red);font-family:monospace">' + fmtQ(mA*mid) + 'U</td>' +
      '<td style="padding:5px 10px;text-align:right;color:var(--green);font-family:monospace">' + fmtQ(mB*mid) + 'U</td>' +
      '<td style="padding:5px 10px;text-align:right;color:#f0a500;font-family:monospace">' + (bA!==null ? fmtQ(bA*mid)+'U' : '<span style="color:var(--text3)">-</span>') + '</td>' +
      '<td style="padding:5px 10px;text-align:right;color:#f0a500;font-family:monospace">' + (bB!==null ? fmtQ(bB*mid)+'U' : '<span style="color:var(--text3)">-</span>') + '</td>' +
      '<td style="padding:5px 10px;text-align:right;color:#58a6ff;font-family:monospace">' + (gA!==null ? fmtQ(gA*mid)+'U' : '<span style="color:var(--text3)">-</span>') + '</td>' +
      '<td style="padding:5px 10px;text-align:right;color:#58a6ff;font-family:monospace">' + (gB!==null ? fmtQ(gB*mid)+'U' : '<span style="color:var(--text3)">-</span>') + '</td>' +
      '<td style="padding:5px 10px;text-align:right;font-family:monospace;font-weight:700;color:' + coverColor(rA) + '">' + (rA!==null ? rA.toFixed(1)+'%' : '-') + '</td>' +
      '<td style="padding:5px 10px;text-align:right;font-family:monospace;font-weight:700;color:' + coverColor(rB) + '">' + (rB!==null ? rB.toFixed(1)+'%' : '-') + '</td>' +
    '</tr>';
  }).join('');
}

// ── 深度图（含外部交易所对比）──
// 数据集定义模板
const chartDatasetTemplates = {
  myAsk:  { label:'本平台 Ask', borderColor:'rgba(248,81,73,.9)',  backgroundColor:'rgba(248,81,73,.12)', borderWidth:2, fill:true, pointRadius:0, tension:0.1 },
  myBid:  { label:'本平台 Bid', borderColor:'rgba(63,185,80,.9)',  backgroundColor:'rgba(63,185,80,.12)', borderWidth:2, fill:true, pointRadius:0, tension:0.1 },
  bnAsk:  { label:'Binance Ask', borderColor:'rgba(248,81,73,.5)',  backgroundColor:'transparent', borderWidth:1.5, borderDash:[4,3], fill:false, pointRadius:0, tension:0.1 },
  bnBid:  { label:'Binance Bid', borderColor:'rgba(63,185,80,.5)',  backgroundColor:'transparent', borderWidth:1.5, borderDash:[4,3], fill:false, pointRadius:0, tension:0.1 },
  gtAsk:  { label:'Gate Ask',    borderColor:'rgba(255,196,0,.7)',  backgroundColor:'transparent', borderWidth:1.5, borderDash:[2,4], fill:false, pointRadius:0, tension:0.1 },
  gtBid:  { label:'Gate Bid',    borderColor:'rgba(88,166,255,.7)', backgroundColor:'transparent', borderWidth:1.5, borderDash:[2,4], fill:false, pointRadius:0, tension:0.1 },
};

function buildChart(asks, bids) {
  function cumCurve(arr, asc) {
    const sorted = [...arr].sort((a,b) => asc ? a[0]-b[0] : b[0]-a[0]);
    let cum=0, out=[];
    sorted.forEach(([p,q])=>{ cum+=q; out.push({x:p,y:cum}); });
    return asc ? out : out.reverse();
  }

  const myAskCurve = cumCurve(asks, true);
  const myBidCurve = cumCurve(bids, false);

  // 外部交易所累计曲线
  function normExternal(arr){ return (arr||[]).map(r=>Array.isArray(r)?[parseFloat(r[0]),parseFloat(r[1])]:[parseFloat(r.price||r[0]||0),parseFloat(r.qty||r[1]||0)]).filter(r=>r[0]>0&&r[1]>0); }
  const bnAskCurve = cumCurve(normExternal(extDepth.bn.asks), true);
  const bnBidCurve = cumCurve(normExternal(extDepth.bn.bids), false);
  const gtAskCurve = cumCurve(normExternal(extDepth.gt.asks), true);
  const gtBidCurve = cumCurve(normExternal(extDepth.gt.bids), false);

  const isDark = document.documentElement.getAttribute('data-theme') !== 'light';
  const grid   = isDark ? 'rgba(255,255,255,0.06)' : 'rgba(0,0,0,0.06)';
  const tc     = isDark ? '#8b949e' : '#57606a';
  const canvas = document.getElementById('depthChart');

  // 准备新数据集
  const newDatasets = [
    { ...chartDatasetTemplates.myAsk, data: myAskCurve },
    { ...chartDatasetTemplates.myBid, data: myBidCurve },
  ];
  if (bnAskCurve.length) newDatasets.push({ ...chartDatasetTemplates.bnAsk, data: bnAskCurve });
  if (bnBidCurve.length) newDatasets.push({ ...chartDatasetTemplates.bnBid, data: bnBidCurve });
  if (gtAskCurve.length) newDatasets.push({ ...chartDatasetTemplates.gtAsk, data: gtAskCurve });
  if (gtBidCurve.length) newDatasets.push({ ...chartDatasetTemplates.gtBid, data: gtBidCurve });

  // 如果图表已存在，平滑更新数据
  if (depthChart) {
    // 更新每个数据集的数据
    newDatasets.forEach((newDs, i) => {
      if (depthChart.data.datasets[i]) {
        depthChart.data.datasets[i].data = newDs.data;
      } else {
        depthChart.data.datasets.push(newDs);
      }
    });
    // 移除多余的数据集
    while (depthChart.data.datasets.length > newDatasets.length) {
      depthChart.data.datasets.pop();
    }
    // 更新主题色
    depthChart.options.scales.x.grid.color = grid;
    depthChart.options.scales.y.grid.color = grid;
    depthChart.options.scales.x.ticks.color = tc;
    depthChart.options.scales.y.ticks.color = tc;
    depthChart.options.plugins.legend.labels.color = tc;
    // 平滑过渡更新
    depthChart.update('default');
    return;
  }

  // 首次创建图表
  depthChart = new Chart(canvas, {
    type:'line', data:{datasets: newDatasets},
    options:{
      responsive:true, maintainAspectRatio:false,
      animation: {
        duration: 400,
        easing: 'easeOutQuart'
      },
      transitions: {
        active: { animation: { duration: 200 } }
      },
      interaction:{mode:'index',intersect:false},
      plugins:{
        legend:{labels:{color:tc,boxWidth:14,font:{size:11}}},
        tooltip:{
          backgroundColor:isDark?'#161b22':'#fff',
          borderColor:isDark?'#30363d':'#d0d7de',borderWidth:1,
          titleColor:tc,bodyColor:isDark?'#c9d1d9':'#1f2328',
          callbacks:{title:items=>'价格: '+fmtP(items[0].parsed.x),label:item=>item.dataset.label+': '+fmtQ(item.parsed.y)}
        }
      },
      scales:{
        x:{type:'linear',grid:{color:grid},ticks:{color:tc,font:{size:11},maxTicksLimit:8,callback:v=>fmtP(v,0)}},
        y:{grid:{color:grid},ticks:{color:tc,font:{size:11},callback:v=>fmtQ(v)}}
      }
    }
  });
}

// ═══════════════════════════════════════════════════════
// 交易所颜色 & 深度数据统一管理
// ═══════════════════════════════════════════════════════
const EX = {
  bn:  { label:'Binance', color:'#F0A500' },
  gt:  { label:'Gate',    color:'#1677ff' },
  okx: { label:'OKX',     color:'#6B57FF' },
  kc:  { label:'KuCoin',  color:'#23AF91' },
  bg:  { label:'Bitget',  color:'#FF7043' },
};
// 各交易所深度
const extDepth = { bn:{asks:[],bids:[]}, gt:{asks:[],bids:[]}, okx:{asks:[],bids:[]}, kc:{asks:[],bids:[]}, bg:{asks:[],bids:[]} };

function ts() { return new Date().toLocaleTimeString('zh',{hour:'2-digit',minute:'2-digit',second:'2-digit'}); }
function setBadge(id, color, text) {
  const dot = document.getElementById(id+'_dot');
  const info = document.getElementById(id+'_info');
  if (dot)  dot.className  = 'ws-dot dot-'+color;
  if (info) info.textContent = ' '+text;
}

let _lastMyAsks=[], _lastMyBids=[], _lastMid=0;
function refreshOverlay() {
  if (!_lastMid) return;
  buildChart(_lastMyAsks, _lastMyBids);
  buildCmpTable(_lastMyAsks, _lastMyBids, _lastMid);
}
function normDepth(arr) { return (arr||[]).map(r=>[parseFloat(r[0]),parseFloat(r[1])]).filter(r=>r[0]>0&&r[1]>0); }

// ── 通用 WS 建造器（含心跳+断线重连）──
function makeWs(url, onOpen, onMsg, badgeId, pingMsg, pingMs) {
  let ws, pingTimer, reconnTimer, stopped=false;
  function connect() {
    setBadge(badgeId,'yellow','连接中...');
    ws = new WebSocket(url);
    ws.onopen = () => {
      onOpen(ws);
      if (pingMsg) {
        pingTimer = setInterval(()=>{ if(ws.readyState===1) ws.send(typeof pingMsg==='string'?pingMsg:JSON.stringify(pingMsg)); }, pingMs||30000);
      }
    };
    ws.onmessage = onMsg;
    ws.onerror   = ()=> setBadge(badgeId,'red','错误');
    ws.onclose   = ()=> {
      clearInterval(pingTimer);
      extDepth[badgeId]={asks:[],bids:[]};
      if (stopped) { setBadge(badgeId,'grey','已断开'); return; }
      setBadge(badgeId,'yellow','3s后重连...');
      reconnTimer = setTimeout(connect, 3000);
    };
  }
  connect();
  return { close(){ stopped=true; clearInterval(pingTimer); clearTimeout(reconnTimer); if(ws) ws.close(); } };
}

let wsHandles = {};  // {bn, gt, okx, kc, bg}

// ════════════ Binance ════════════
// WS diff 流 + 服务端快照初始化
let bnBook={asks:{},bids:{},lastUpdateId:0}, bnBuffer=[], bnReady=false;

function connectBinance() {
  const sid = document.getElementById('symbolSelect').value||'22';
  const sym = (symbolMap[sid]||{bnSym:'BTCUSDT'}).bnSym;
  if (wsHandles.bn) { wsHandles.bn.close(); wsHandles.bn=null; }
  bnBook={asks:{},bids:{},lastUpdateId:0}; bnBuffer=[]; bnReady=false;

  wsHandles.bn = makeWs(
    'wss://stream.binance.com:9443/ws/'+sym.toLowerCase()+'@depth@100ms',
    ws => { setBadge('bn','yellow','WS已连·拉快照...'); setTimeout(()=>fetchBnSnap(sym),500); },
    e  => {
      try {
        const d=JSON.parse(e.data);
        if (!bnReady){bnBuffer.push(d);return;}
        applyBnDiff(d);
      }catch(err){}
    },
    'bn',
    {method:'ping'},  // Binance application ping
    180000            // 3分钟
  );
}

function fetchBnSnap(sym) {
  const controller = new AbortController();
  const timeoutId = setTimeout(() => controller.abort(), 8000);
  fetch('common.php?proxy=bn_depth&symbol='+encodeURIComponent(sym)+'&limit=1000', {signal: controller.signal})
    .then(r=>{ clearTimeout(timeoutId); return r.json(); })
    .then(snap=>{
      if (!snap.lastUpdateId){setBadge('bn','red','快照无数据');return;}
      bnBook={asks:{},bids:{},lastUpdateId:snap.lastUpdateId};
      (snap.asks||[]).forEach(([p,q])=>{ if(+q>0) bnBook.asks[p]=q; else delete bnBook.asks[p]; });
      (snap.bids||[]).forEach(([p,q])=>{ if(+q>0) bnBook.bids[p]=q; else delete bnBook.bids[p]; });
      bnReady=true;
      let started=false;
      bnBuffer.forEach(d=>{
        if(d.u<=bnBook.lastUpdateId) return;
        if(!started&&!(d.U<=bnBook.lastUpdateId+1&&d.u>=bnBook.lastUpdateId+1)) return;
        started=true; applyBnDiff(d);
      });
      bnBuffer=[];
      updateBnDepth();
    }).catch(e=>{
      clearTimeout(timeoutId);
      setBadge('bn','red', e.name==='AbortError'?'快照超时':'快照失败:'+e.message);
    });
}
function applyBnDiff(d) {
  if(d.u<=bnBook.lastUpdateId) return;
  (d.a||[]).forEach(([p,q])=>{ if(+q>0) bnBook.asks[p]=q; else delete bnBook.asks[p]; });
  (d.b||[]).forEach(([p,q])=>{ if(+q>0) bnBook.bids[p]=q; else delete bnBook.bids[p]; });
  bnBook.lastUpdateId=d.u; updateBnDepth();
}
function updateBnDepth() {
  extDepth.bn.asks=Object.entries(bnBook.asks).map(([p,q])=>[+p,+q]).sort((a,b)=>a[0]-b[0]).slice(0,100);
  extDepth.bn.bids=Object.entries(bnBook.bids).map(([p,q])=>[+p,+q]).sort((a,b)=>b[0]-a[0]).slice(0,100);
  setBadge('bn','green','100档·'+ts()); refreshOverlay();
}

// ════════════ Gate ════════════
function connectGate() {
  const sid = document.getElementById('symbolSelect').value||'22';
  const sym = (symbolMap[sid]||{gtSym:'BTC_USDT'}).gtSym;
  if (wsHandles.gt) { wsHandles.gt.close(); wsHandles.gt=null; }
  wsHandles.gt = makeWs(
    'wss://api.gateio.ws/ws/v4/',
    ws => {
      ws.send(JSON.stringify({time:Math.floor(Date.now()/1000),channel:'spot.order_book',event:'subscribe',payload:[sym,'100','1000ms']}));
      setBadge('gt','yellow','已连·等待数据...');
    },
    e => {
      try {
        const d=JSON.parse(e.data);
        if(d.channel!=='spot.order_book') return;
        const r=d.result||{};
        if(d.event==='all'||d.event==='update'){
          const a=r.a||r.asks||[], b=r.b||r.bids||[];
          if(a.length||b.length){
            extDepth.gt.asks=normDepth(a); extDepth.gt.bids=normDepth(b);
            setBadge('gt','green','100档·'+ts()); refreshOverlay();
          }
        }
      }catch(err){}
    },
    'gt',
    JSON.stringify({channel:'spot.ping',event:'',time:0}),  // Gate ping
    30000
  );
}

// ════════════ OKX ════════════
function connectOkx() {
  const sid = document.getElementById('symbolSelect').value||'22';
  const sym = (symbolMap[sid]||{}).bnSym||'BTCUSDT'; // BTCUSDT → BTC-USDT
  const instId = sym.replace(/([A-Z]+)(USDT|BTC|ETH|BNB)$/,'$1-$2');
  if (wsHandles.okx) { wsHandles.okx.close(); wsHandles.okx=null; }
  // OKX 公共 WebSocket（无需 8443 端口）
  wsHandles.okx = makeWs(
    'wss://ws.okx.com:8443/ws/v5/public',
    ws => {
      // books5 = 5档快照，books50-l2-tbt = 50档增量
      ws.send(JSON.stringify({op:'subscribe',args:[{channel:'books5',instId}]}));
      setBadge('okx','yellow','已连·等待数据...');
    },
    e => {
      try {
        const d=JSON.parse(e.data);
        if(d.event) return; // subscribe ack
        if(d.arg&&d.data&&d.data[0]){
          const row=d.data[0];
          extDepth.okx.asks=normDepth(row.asks); extDepth.okx.bids=normDepth(row.bids);
          setBadge('okx','green',row.asks.length+'档·'+ts()); refreshOverlay();
        }
      }catch(err){}
    },
    'okx', 'ping', 25000
  );
}

// ════════════ KuCoin ════════════
let kcPingTimer=null;
async function connectKucoin() {
  const sid = document.getElementById('symbolSelect').value||'22';
  const bnSym = (symbolMap[sid]||{bnSym:'BTCUSDT'}).bnSym||'BTCUSDT';
  const kcSym = bnSym.replace(/([A-Z]+)(USDT|BTC|ETH)$/,'$1-$2'); // BTC-USDT
  if (wsHandles.kc) { wsHandles.kc.close(); wsHandles.kc=null; }
  setBadge('kc','yellow','获取Token...');
  try {
    const r = await fetch('common.php?proxy=kc_token');
    const j = await r.json();
    if (!j.data) { setBadge('kc','red','Token失败'); return; }
    const token   = j.data.token;
    const endpoint= j.data.instanceServers[0].endpoint;
    const pingMs  = j.data.instanceServers[0].pingInterval||18000;
    let kws = new WebSocket(endpoint+'?token='+token);
    kws.onopen = ()=>{
      kws.send(JSON.stringify({id:Date.now()+'',type:'subscribe',topic:'/spotMarket/level2Depth100:'+kcSym,response:true}));
      setBadge('kc','yellow','已连·等待数据...');
      kcPingTimer=setInterval(()=>{ if(kws.readyState===1) kws.send(JSON.stringify({id:Date.now()+'',type:'ping'})); },pingMs);
    };
    kws.onmessage = e=>{
      try {
        const d=JSON.parse(e.data);
        if(d.type==='message'&&d.data){
          extDepth.kc.asks=normDepth(d.data.asks); extDepth.kc.bids=normDepth(d.data.bids);
          setBadge('kc','green','100档·'+ts()); refreshOverlay();
        }
      }catch(err){}
    };
    kws.onerror=()=>setBadge('kc','red','错误');
    kws.onclose=()=>{ clearInterval(kcPingTimer); setBadge('kc','grey','已断开'); extDepth.kc={asks:[],bids:[]}; };
    wsHandles.kc={ close(){ clearInterval(kcPingTimer); kws.close(); } };
  } catch(e) { setBadge('kc','red',e.message); }
}

// ════════════ Bitget ════════════
function connectBitget() {
  const sid = document.getElementById('symbolSelect').value||'22';
  const sym = (symbolMap[sid]||{bnSym:'BTCUSDT'}).bnSym||'BTCUSDT'; // BTCUSDT
  if (wsHandles.bg) { wsHandles.bg.close(); wsHandles.bg=null; }
  // Bitget v2 公共 WebSocket
  wsHandles.bg = makeWs(
    'wss://ws.bitget.com/v2/ws/public',
    ws => {
      // Bitget v2 格式：instType=SPOT, channel=books15(15档)/books(全量), instId=BTCUSDT
      ws.send(JSON.stringify({op:'subscribe',args:[{instType:'SPOT',channel:'books15',instId:sym}]}));
      setBadge('bg','yellow','已连·等待数据...');
    },
    e => {
      try {
        const d=JSON.parse(e.data);
        if(d.event) return;
        if(d.action==='snapshot'||d.action==='update'){
          if(d.data&&d.data[0]){
            extDepth.bg.asks=normDepth(d.data[0].asks); extDepth.bg.bids=normDepth(d.data[0].bids);
            setBadge('bg','green','15档·'+ts()); refreshOverlay();
          }
        }
      }catch(err){}
    },
    'bg', 'ping', 30000
  );
}

// ════════════ 服务端 REST API 模式（更稳定）════════════
let restPollTimer = null;

function fetchAllDepthRest() {
  const sid = document.getElementById('symbolSelect').value||'22';
  const sym = (symbolMap[sid]||{bnSym:'BTCUSDT'}).bnSym;
  const limit = parseInt(document.getElementById('depthLimit').value)||50;

  Object.keys(EX).forEach(id=>setBadge(id,'yellow','拉取中...'));

  fetch('common.php?proxy=all_depth&symbol='+encodeURIComponent(sym)+'&limit='+limit)
    .then(r=>r.json())
    .then(data=>{
      const t = ts();
      ['bn','gt','okx','kc','bg'].forEach(ex=>{
        const d = data[ex];
        if(d && !d.error && (d.asks?.length || d.bids?.length)){
          extDepth[ex].asks = normDepth(d.asks);
          extDepth[ex].bids = normDepth(d.bids);
          setBadge(ex,'green', extDepth[ex].asks.length+'档·'+t);
        } else {
          extDepth[ex] = {asks:[],bids:[]};
          setBadge(ex,'red', d?.error||'无数据');
        }
      });
      refreshOverlay();
    })
    .catch(e=>{
      Object.keys(EX).forEach(id=>setBadge(id,'red','请求失败'));
    });
}

function connectExchanges() {
  // 默认使用服务端 REST API（更稳定）
  fetchAllDepthRest();
  // 自动轮询
  if(restPollTimer) clearInterval(restPollTimer);
  restPollTimer = setInterval(fetchAllDepthRest, 3000);
}

function connectExchangesWs() {
  // WebSocket 模式（备用）
  if(restPollTimer) { clearInterval(restPollTimer); restPollTimer=null; }
  connectBinance(); connectGate(); connectOkx(); connectKucoin(); connectBitget();
}

function disconnectExchanges() {
  if(restPollTimer) { clearInterval(restPollTimer); restPollTimer=null; }
  bnBook={asks:{},bids:{},lastUpdateId:0}; bnBuffer=[]; bnReady=false;
  Object.values(wsHandles).forEach(h=>h&&h.close()); wsHandles={};
  Object.keys(extDepth).forEach(k=>extDepth[k]={asks:[],bids:[]});
  Object.keys(EX).forEach(id=>setBadge(id,'grey','未连接'));
  refreshOverlay();
}

function toggleAuto() {
  if (autoTimer) { clearInterval(autoTimer); autoTimer=null; }
  if (document.getElementById('autoDepth').checked) {
    const sec = parseInt(document.getElementById('autoSec').value)||3;
    autoTimer = setInterval(loadDepth, sec*1000);
  }
}

window.addEventListener('message', e => {
  if (e.data?.theme) { document.documentElement.setAttribute('data-theme', e.data.theme); if(depthChart) loadDepth(); }
});

// 页面加载完成后自动连接外部交易所（REST模式）
window.addEventListener('load', function() {
  setTimeout(connectExchanges, 1500); // 等交易对列表加载后再连接
});
</script>

<?php tool_foot(); ?>
