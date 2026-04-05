<?php
require '_base.php';
tool_head('价格面板', '
/* 折叠卡片 */
.collapsible-card{padding:0!important;overflow:hidden}
.card-header{display:flex;align-items:center;justify-content:space-between;padding:12px 16px;
  cursor:pointer;user-select:none;transition:background .15s}
.card-header:hover{background:var(--bg3)}
.collapse-arrow{font-size:12px;color:var(--text3);transition:transform .2s;display:inline-block}
.card-body{padding:12px 16px 16px;transition:none}
.card-body.collapsed{display:none}
.collapsible-card.is-collapsed .collapse-arrow{transform:rotate(-90deg)}
.refresh-bar{display:flex;align-items:center;gap:10px;margin-bottom:12px;flex-wrap:wrap}
/* ── 铺单对标价 ── */
.sym-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(340px,1fr));gap:12px}
.sym-card{background:var(--bg3);border:1px solid var(--border);border-radius:10px;overflow:hidden}
.sym-header{display:flex;align-items:center;justify-content:space-between;padding:9px 12px;background:var(--bg2);border-bottom:1px solid var(--border)}
.sym-name{font-size:13px;font-weight:700;color:var(--text);text-transform:uppercase}
.sym-mid{font-family:monospace;font-size:12px;color:var(--blue)}
.ex-row{display:grid;grid-template-columns:80px 1fr 1fr 60px;align-items:center;padding:6px 12px;border-bottom:1px solid var(--border2);gap:4px}
.ex-row:last-child{border:none}
.ex-name{font-size:12px;font-weight:600;color:var(--text2);text-transform:capitalize}
.ex-ask{font-family:monospace;font-size:12px;color:var(--red);text-align:right}
.ex-bid{font-family:monospace;font-size:12px;color:var(--green);text-align:right}
.ex-lag{font-size:11px;text-align:right;font-weight:600}
.lag-ok{color:var(--green)}
.lag-warn{color:var(--yellow)}
.lag-err{color:var(--red)}
.ex-header-row{display:grid;grid-template-columns:80px 1fr 1fr 60px;padding:4px 12px;gap:4px;border-bottom:1px solid var(--border)}
.ex-header-row span{font-size:10px;font-weight:700;color:var(--text3);text-transform:uppercase;letter-spacing:.4px;text-align:right}
.ex-header-row span:first-child{text-align:left}
/* ── 牌价 ── */
.ticker-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(180px,1fr));gap:8px}
.ticker-item{background:var(--bg3);border:1px solid var(--border);border-radius:8px;padding:10px 12px;display:flex;flex-direction:column;gap:3px}
.ticker-sym{font-size:11px;font-weight:700;color:var(--text2);text-transform:uppercase}
.ticker-price{font-family:monospace;font-size:16px;font-weight:800;color:var(--text)}
.ticker-change{font-size:12px;font-weight:600}
.ticker-sub{font-size:11px;color:var(--text3)}
.change-up{color:var(--green)}
.change-dn{color:var(--red)}
.change-flat{color:var(--text3)}
/* ── exchange price ── */
.ep-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(300px,1fr));gap:10px}
.ep-card{background:var(--bg3);border:1px solid var(--border);border-radius:10px;overflow:hidden}
.ep-header{padding:8px 12px;background:var(--bg2);border-bottom:1px solid var(--border);font-size:13px;font-weight:700}
.ep-row{display:grid;grid-template-columns:90px 1fr 1fr 50px;padding:5px 12px;border-bottom:1px solid var(--border2);gap:4px;align-items:center}
.ep-row:last-child{border:none}
.ep-exname{font-size:12px;color:var(--text2);text-transform:capitalize;font-weight:600}
.ep-val{font-family:monospace;font-size:12px;text-align:right}
');
?>

<div class="refresh-bar">
  <button class="btn btn-blue" onclick="loadAll()">🔄 全部刷新</button>
  <input id="filterInput" type="text" placeholder="🔍 交易对筛选，如 btc / eth"
    style="width:200px" oninput="applyFilter()">
  <label style="margin:0;display:flex;align-items:center;gap:5px;font-size:12px;text-transform:none;letter-spacing:0">
    <input type="checkbox" id="autoRefresh" onchange="toggleAuto()"> 自动(s)
  </label>
  <input id="refreshSec" type="number" value="10" style="width:50px">
  <span class="text2" id="lastUpdate"></span>
</div>

<div class="data-tabs">
  <div class="data-tab active" data-mode="all" onclick="setDataFilter('all')">全部 <b id="cnt_all">0</b></div>
  <div class="data-tab tab-has" data-mode="has" onclick="setDataFilter('has')">✓ 有数据 <b id="cnt_has">0</b></div>
  <div class="data-tab tab-no" data-mode="no" onclick="setDataFilter('no')">✗ 无数据 <b id="cnt_no">0</b></div>
</div>

<style>
.data-tabs{display:flex;gap:6px;margin-bottom:12px;overflow-x:auto;-webkit-overflow-scrolling:touch;scrollbar-width:none}
.data-tabs::-webkit-scrollbar{display:none}
.data-tab{flex-shrink:0;padding:6px 14px;border-radius:20px;font-size:13px;font-weight:500;border:1px solid var(--border);background:var(--bg2);color:var(--text2);cursor:pointer;transition:.15s}
.data-tab:hover{background:var(--bg3)}
.data-tab.active{color:#fff;border-color:transparent;background:#1f6feb}
.data-tab.tab-has.active{background:var(--green-bg);color:var(--green);border-color:var(--green)}
.data-tab.tab-no.active{background:var(--red-bg);color:var(--red);border-color:var(--red)}
.data-tab b{font-weight:700}
.no-data-tag{display:inline-block;margin-left:6px;padding:1px 5px;border-radius:4px;font-size:9px;font-weight:700;background:var(--red-bg);color:var(--red);vertical-align:middle}
.sym-card[data-has-data="0"]{opacity:.6;border-color:var(--red)}
.ep-card[data-has-data="0"]{opacity:.6;border-color:var(--red)}
.ticker-item[data-has-data="0"]{opacity:.6;border-color:var(--red)}
</style>

<!-- 铺单对标价 -->
<div class="card collapsible-card" id="card_pl">
  <div class="card-header" onclick="toggleCard('pl')">
    <span><h3 style="display:inline;margin:0">📊 铺单对标价格</h3> <span class="text2" id="pl_cnt"></span></span>
    <span style="display:flex;align-items:center;gap:10px">
      <span class="text2" id="pl_time" style="font-size:11px"></span>
      <span class="collapse-arrow" id="arrow_pl">▼</span>
    </span>
  </div>
  <div class="card-body" id="body_pl">
    <div id="pl_body" class="sym-grid"><span class="text2">点击刷新加载</span></div>
  </div>
</div>

<!-- 交易所对标价 -->
<div class="card collapsible-card" id="card_ep">
  <div class="card-header" onclick="toggleCard('ep')">
    <span><h3 style="display:inline;margin:0">🏦 交易所对标价</h3> <span class="text2" id="ep_cnt"></span></span>
    <span class="collapse-arrow" id="arrow_ep">▼</span>
  </div>
  <div class="card-body" id="body_ep">
    <div id="ep_body" class="ep-grid"><span class="text2">点击刷新加载</span></div>
  </div>
</div>

<!-- 现货牌价 -->
<div class="card collapsible-card" id="card_tk">
  <div class="card-header" onclick="toggleCard('tk')">
    <span><h3 style="display:inline;margin:0">💱 现货牌价</h3> <span class="text2" id="tk_cnt"></span></span>
    <span class="collapse-arrow" id="arrow_tk">▼</span>
  </div>
  <div class="card-body" id="body_tk">
    <div id="tk_body" class="ticker-grid"><span class="text2">点击刷新加载</span></div>
  </div>
</div>

<script>
const APIS = {
  price_list:     'https://app.nn88zl.com/spot/read/debug/exchangePriceList',
  exchange_price: 'https://app.nn88zl.com/spot/read/debug/exchangePrice',
  ticker:         'https://app.nn88zl.com/spot/read/pub/ticker',
};
let autoTimer = null;

async function apiFetch(url) {
  const r = await fetch(url);
  return r.json();
}

function esc(s){ return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;'); }
function fmtNum(s){ const n=parseFloat(s); if(isNaN(n)) return s; return n.toLocaleString('en-US',{minimumFractionDigits:2,maximumFractionDigits:8}); }

/* ── 铺单对标价：结构 {symId: {symbol, price: {exchange: {ask,bid,时差,...}}}} ── */
async function loadPriceList() {
  const el = document.getElementById('pl_body');
  el.innerHTML = '<span class="text2">⏳ 加载中...</span>';
  try {
    const d = await apiFetch(APIS.price_list);
    const data = d.data || d;
    const entries = Object.entries(data);
    document.getElementById('pl_cnt').textContent = `(${entries.length} 交易对)`;
    document.getElementById('pl_time').textContent = new Date().toLocaleTimeString();
    setTimeout(applyFilter, 50);

    if (!entries.length) { el.innerHTML = '<span class="text2">暂无数据</span>'; return; }

    el.innerHTML = entries.map(([sid, item]) => {
      const sym = item.symbol || sid;
      const prices = item.price || {};
      const exEntries = Object.entries(prices);

      // 计算中间价 (取第一个交易所 ask+bid 均值)
      let midStr = '';
      if (exEntries.length) {
        const first = exEntries[0][1];
        const ask = parseFloat(first.ask||0), bid = parseFloat(first.bid||0);
        if (ask && bid) midStr = ((ask+bid)/2).toFixed(first.ask.includes('.')?first.ask.split('.')[1].length:2);
      }

      const rows = exEntries.map(([exName, ex]) => {
        const lagMs = parseInt(ex.time_out||ex['时差']||0);
        const lagStr = ex['时差'] || (lagMs?lagMs+'ms':'-');
        const lagCls = lagMs <= 100 ? 'lag-ok' : lagMs <= 500 ? 'lag-warn' : 'lag-err';
        return `<div class="ex-row">
          <span class="ex-name">${esc(exName)}</span>
          <span class="ex-ask">${fmtNum(ex.ask||'-')}</span>
          <span class="ex-bid">${fmtNum(ex.bid||'-')}</span>
          <span class="ex-lag ${lagCls}">${esc(lagStr)}</span>
        </div>`;
      }).join('');

      const hasData = exEntries.length > 0;
      return `<div class="sym-card" data-has-data="${hasData?1:0}">
        <div class="sym-header">
          <span class="sym-name">${esc(sym)}</span>
          ${midStr ? `<span class="sym-mid">mid: ${midStr}</span>` : hasData ? '' : '<span class="no-data-tag">无数据</span>'}
        </div>
        <div class="ex-header-row">
          <span>交易所</span><span>Ask 卖</span><span>Bid 买</span><span>延迟</span>
        </div>
        ${rows || '<div class="ex-row"><span class="text2" style="grid-column:1/-1;text-align:center">暂无价格源</span></div>'}
      </div>`;
    }).join('');
  } catch(e) {
    el.innerHTML = `<span style="color:var(--red)">❌ ${esc(e.message)}</span>`;
  }
}

/* ── 交易所对标价 ── */
async function loadExchangePrice() {
  const el = document.getElementById('ep_body');
  el.innerHTML = '<span class="text2">⏳ 加载中...</span>';
  try {
    const d = await apiFetch(APIS.exchange_price);
    const data = d.data || d;
    const entries = Object.entries(data);
    document.getElementById('ep_cnt').textContent = `(${entries.length} 交易对)`;

    if (!entries.length) { el.innerHTML = '<span class="text2">暂无数据</span>'; return; }

    el.innerHTML = entries.map(([id, item]) => {
      // 兼容两种结构：{symbol, price:{...}} 或直接 {exName: "卖:..."}
      const symName = item.symbol || id;
      const priceMap = (item.price && typeof item.price === 'object') ? item.price : item;

      const exRows = Object.entries(priceMap).map(([exName, val]) => {
        let ask = '-', bid = '-', lag = '';
        if (typeof val === 'string') {
          // 格式: "卖: 74271.5; 买: 74271.4; 时差: 58 ms"
          const am = val.match(/卖[：:]\s*([\d.]+)/);
          const bm = val.match(/买[：:]\s*([\d.]+)/);
          const lm = val.match(/时差[：:]\s*(\d+\s*ms)/i);
          ask = am ? am[1] : '-';
          bid = bm ? bm[1] : '-';
          lag = lm ? lm[1] : '';
        } else if (typeof val === 'object' && val) {
          ask = val.ask || val.sell || val.price || '-';
          bid = val.bid || val.buy || '-';
        }
        const lagColor = lag ? (parseInt(lag)>500?'var(--red)':parseInt(lag)>200?'var(--yellow)':'var(--text3)') : '';
        return `<div class="ep-row">
          <span class="ep-exname">${esc(exName)}</span>
          <span class="ep-val" style="color:var(--red)">${ask !== '-' ? fmtNum(ask) : '–'}</span>
          <span class="ep-val" style="color:var(--green)">${bid !== '-' ? fmtNum(bid) : '–'}</span>
          ${lag ? `<span style="font-size:10px;color:${lagColor}">${lag}</span>` : ''}
        </div>`;
      }).join('');
      // 检查是否有有效数据
      const hasValidData = Object.entries(priceMap).some(([k, v]) => {
        if (k === 'symbol') return false;
        if (typeof v === 'string') return v.includes('卖') || v.includes('买');
        return v && (v.ask || v.bid);
      });
      return `<div class="ep-card" data-has-data="${hasValidData?1:0}">
        <div class="ep-header">${esc(symName)}${hasValidData?'':'<span class="no-data-tag">无数据</span>'}</div>
        ${exRows || '<div class="ep-row"><span class="text2">无数据</span></div>'}
      </div>`;
    }).join('');
  } catch(e) {
    el.innerHTML = `<span style="color:var(--red)">❌ ${esc(e.message)}</span>`;
  }
}

/* ── 现货牌价 ── */
async function loadTicker() {
  const el = document.getElementById('tk_body');
  el.innerHTML = '<span class="text2">⏳ 加载中...</span>';
  try {
    const d = await apiFetch(APIS.ticker);
    const list = d.data || (Array.isArray(d) ? d : Object.values(d));
    document.getElementById('tk_cnt').textContent = `(${list.length})`;
    setTimeout(applyFilter, 50);

    el.innerHTML = list.map(item => {
      const sym = item.symbol || item.name || '';
      const last = item.last_price ?? item.close ?? item.price ?? 0;
      const hasData = last && parseFloat(last) > 0;
      const change = parseFloat(item.change_rate ?? item.change ?? 0);
      const chStr = isNaN(change) ? '' : (change >= 0 ? '+' : '') + change.toFixed(2) + '%';
      const chCls = change > 0 ? 'change-up' : change < 0 ? 'change-dn' : 'change-flat';
      const vol = item.volume ?? item.base_volume ?? '';
      const volStr = vol ? fmtNum(vol) : '';
      return `<div class="ticker-item" data-has-data="${hasData?1:0}">
        <div class="ticker-sym">${esc(sym)}${hasData?'':'<span class="no-data-tag">无</span>'}</div>
        <div class="ticker-price">${hasData ? fmtNum(last) : '—'}</div>
        ${chStr ? `<div class="ticker-change ${chCls}">${esc(chStr)}</div>` : ''}
        ${volStr ? `<div class="ticker-sub">Vol: ${volStr}</div>` : ''}
      </div>`;
    }).join('');
  } catch(e) {
    el.innerHTML = `<span style="color:var(--red)">❌ ${esc(e.message)}</span>`;
  }
}

// ── 数据筛选模式 ──
let dataFilterMode = 'all'; // 'all' | 'has' | 'no'

function setDataFilter(mode) {
  dataFilterMode = mode;
  document.querySelectorAll('.data-tab').forEach(tab => {
    tab.classList.toggle('active', tab.dataset.mode === mode);
  });
  applyFilter();
}

function updateDataCounts() {
  let all = 0, has = 0, no = 0;
  // 统计所有卡片
  document.querySelectorAll('.sym-card, .ep-card, .ticker-item').forEach(card => {
    all++;
    if (card.dataset.hasData === '1') has++; else no++;
  });
  document.getElementById('cnt_all').textContent = all;
  document.getElementById('cnt_has').textContent = has;
  document.getElementById('cnt_no').textContent = no;
}

// ── 模糊筛选 ──
function applyFilter() {
  const kw = document.getElementById('filterInput').value.trim().toLowerCase().replace('/', '_');
  
  // 铺单对标价
  document.querySelectorAll('#pl_body .sym-card').forEach(card => {
    const sym = (card.querySelector('.sym-name')?.textContent || '').toLowerCase().replace('/','_');
    const hasData = card.dataset.hasData === '1';
    const kwMatch = !kw || sym.includes(kw);
    const dataMatch = dataFilterMode === 'all' || (dataFilterMode === 'has' && hasData) || (dataFilterMode === 'no' && !hasData);
    card.style.display = (kwMatch && dataMatch) ? '' : 'none';
  });
  
  // 交易所对标价
  document.querySelectorAll('#ep_body .ep-card').forEach(card => {
    const sym = (card.querySelector('.ep-header')?.textContent || '').toLowerCase().replace('/','_');
    const hasData = card.dataset.hasData === '1';
    const kwMatch = !kw || sym.includes(kw);
    const dataMatch = dataFilterMode === 'all' || (dataFilterMode === 'has' && hasData) || (dataFilterMode === 'no' && !hasData);
    card.style.display = (kwMatch && dataMatch) ? '' : 'none';
  });
  
  // 牌价
  document.querySelectorAll('#tk_body .ticker-item').forEach(card => {
    const sym = (card.querySelector('.ticker-sym')?.textContent || '').toLowerCase().replace('/','_');
    const hasData = card.dataset.hasData === '1';
    const kwMatch = !kw || sym.includes(kw);
    const dataMatch = dataFilterMode === 'all' || (dataFilterMode === 'has' && hasData) || (dataFilterMode === 'no' && !hasData);
    card.style.display = (kwMatch && dataMatch) ? '' : 'none';
  });
}

// ── 折叠/展开 ──
const cardState = JSON.parse(localStorage.getItem('price_cards')||'{}');
['pl','ep','tk'].forEach(id => {
  if (cardState[id] === 'collapsed') {
    document.getElementById('body_'+id).classList.add('collapsed');
    document.getElementById('card_'+id).classList.add('is-collapsed');
  }
});

function toggleCard(id) {
  const body = document.getElementById('body_'+id);
  const card = document.getElementById('card_'+id);
  const collapsed = body.classList.toggle('collapsed');
  card.classList.toggle('is-collapsed', collapsed);
  cardState[id] = collapsed ? 'collapsed' : 'open';
  localStorage.setItem('price_cards', JSON.stringify(cardState));
}

async function loadAll() {
  await Promise.all([loadPriceList(), loadExchangePrice(), loadTicker()]);
  document.getElementById('lastUpdate').textContent = '更新: ' + new Date().toLocaleTimeString();
  setTimeout(updateDataCounts, 100);
}

function toggleAuto() {
  if (autoTimer) { clearInterval(autoTimer); autoTimer = null; }
  if (document.getElementById('autoRefresh').checked) {
    const sec = parseInt(document.getElementById('refreshSec').value) || 10;
    autoTimer = setInterval(loadAll, sec * 1000);
  }
}

loadAll();
</script>

<?php tool_foot(); ?>
