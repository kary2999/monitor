/**
 * MM Pro 深度看板 — 渲染层
 * 复用 mm_app.js 全部数据/业务逻辑（loadData, refreshDepthNow, K 应用, Modal）
 * 通过覆盖 renderList / renderDetail 实现新版面布局：HUD + DOM 阶梯 + Box 卡片网格
 */
(function() {
  'use strict';

  /** ========== 工具 ========== */
  function fmtPrice(p, prec) {
    var n = parseFloat(p);
    if (!isFinite(n)) return '—';
    var pp = (prec != null && isFinite(prec)) ? Math.min(8, Math.max(0, prec)) : 4;
    return n.toFixed(pp);
  }

  function fmtQty(n, prec) {
    if (!isFinite(n) || n <= 0) return '0';
    if (n >= 1e6) return (n / 1e6).toFixed(2) + 'M';
    if (n >= 1e3) return (n / 1e3).toFixed(2) + 'K';
    var p = prec != null ? Math.min(prec, 4) : 4;
    return n.toFixed(p);
  }

  function fmtPct(v) {
    if (!isFinite(v)) return '—';
    return v.toFixed(1) + '%';
  }

  function classifyRatio(rPct, goal) {
    if (!isFinite(rPct) || !isFinite(goal) || goal <= 0) return 'na';
    var x = rPct / goal;
    if (x >= 0.8 && x <= 1.3) return 'good';
    if (x >= 0.4 && x <= 2.5) return 'warn';
    return 'bad';
  }

  /** ========== 覆盖 renderList ========== */
  window.renderList = function() {
    var sb = document.getElementById('sidebarList');
    if (!sb || !window.D || !D.lists) return;
    var q = (document.getElementById('searchInput').value || '').toLowerCase();
    var filter = window.curFilter || 'all';
    var items = D.lists.filter(function(it) {
      if (filter === 'on' && it.status != 1) return false;
      if (filter === 'off' && it.status == 1) return false;
      if (!q) return true;
      var sym = (it.symbol || '').toLowerCase();
      return sym.indexOf(q) !== -1 || String(it.pid).indexOf(q) !== -1 || String(it.symbol_id).indexOf(q) !== -1;
    });
    if (!items.length) {
      sb.innerHTML = '<div class="empty" style="padding:30px 10px">暂无策略</div>';
      return;
    }
    var h = '';
    items.forEach(function(it) {
      var on = it.status == 1;
      var active = it.pid == window.curPid;
      h += '<div class="pro-pid' + (active ? ' active' : '') + (on ? '' : ' off') + '" onclick="selectPid(' + it.pid + ')">';
      h += '<div class="pro-pid-dot ' + (on ? 'on' : 'off') + '"></div>';
      h += '<div class="pro-pid-info">';
      h += '<div class="pro-pid-sym">' + (it.symbol || ('#' + it.pid)) + '</div>';
      h += '<div class="pro-pid-sub">PID ' + it.pid + ' · SID ' + it.symbol_id + '</div>';
      h += '</div>';
      h += '</div>';
    });
    sb.innerHTML = h;
  };

  /** 切换策略：调用 mm_app 的方法（如果存在） */
  window.selectPid = function(pid) {
    window.curPid = pid;
    window.renderList();
    window.renderDetail();
  };

  /** ========== 覆盖 renderDetail ========== */
  window.renderDetail = function() {
    var detail = document.getElementById('detail');
    if (!detail) return;
    if (!window.D || !D.lists || !D.lists.length) {
      detail.innerHTML = '<div class="empty">暂无策略数据，点上方「刷新数据」</div>';
      return;
    }
    var item = window.getItem ? window.getItem(window.curPid) : null;
    if (!item) {
      detail.innerHTML = '<div class="empty">从左侧选择策略</div>';
      return;
    }
    var ep = window.getEpEntry ? window.getEpEntry(item.symbol_id) : null;
    var benchMidStr = ep && window.pickBenchMidStr ? window.pickBenchMidStr(ep, item.benchmark_exchange) : '';
    var benchMid = parseFloat(benchMidStr || 0);

    var h = '';
    h += renderHud(item, benchMid);
    h += '<div class="dom-panel" id="domPanel">';
    h += '<div class="dom-head"><span class="dom-title">📊 DOM 价格阶梯</span>';
    h += '<span class="dom-head-meta" id="domHeadMeta">按 Box 价格区间分桶 · 卖侧上 / 买侧下</span></div>';
    h += '<div id="domTblWrap"><table class="dom-tbl"><tbody><tr><td class="dom-empty-bucket" style="text-align:center;padding:30px">点「刷新深度」加载</td></tr></tbody></table></div>';
    h += '</div>';
    h += renderBoxesPanel(item);
    detail.innerHTML = h;

    if (typeof restoreDepthGoalPctInput === 'function') restoreDepthGoalPctInput();
    if (typeof restoreKStepSelect === 'function') restoreKStepSelect();
    if (typeof ensureBoxKControlsInstalled === 'function') ensureBoxKControlsInstalled();
    if (typeof initDepthPanel === 'function') initDepthPanel(item, benchMid);
  };

  function renderHud(item, benchMid) {
    var bandFrac = window.getDepthBandFrac ? window.getDepthBandFrac() : 0.01;
    var bandLbl = window.getDepthBandLabel ? window.getDepthBandLabel(bandFrac) : '1%';
    var goalEl = document.getElementById('depthTargetGoalPct');
    var goalVal = goalEl ? goalEl.value : 30;
    var symLab = item.symbol || '';

    var h = '<div class="hud">';
    h += '<div class="hud-row">';
    h += '<div class="hud-symbol">' + symLab + ' · <span class="hud-mid" id="hudMid">' + (benchMid > 0 ? benchMid.toFixed(4) : '--') + '</span></div>';
    h += '<div class="hud-meta" id="hudMeta">';
    h += '<span>PID <b>' + item.pid + '</b></span>';
    h += '<span>SID <b>' + item.symbol_id + '</b></span>';
    h += '<span>对标 <b>' + (item.benchmark_exchange || '—') + '</b></span>';
    h += '<span>状态 <b style="color:' + (item.status == 1 ? 'var(--green)' : 'var(--red)') + '">' + (item.status == 1 ? '运行' : '关闭') + '</b></span>';
    h += '</div>';

    h += '<div class="hud-actions">';
    h += '<select id="depthBandSelect" class="hud-band-sel" onchange="onDepthBandChange()" title="深度对比的价格带宽">';
    if (window.DEPTH_BAND_OPTIONS) {
      window.DEPTH_BAND_OPTIONS.forEach(function(o) {
        h += '<option value="' + o.frac + '"' + (o.frac === bandFrac ? ' selected' : '') + '>±' + o.label + '</option>';
      });
    }
    h += '</select>';
    h += '<span class="hud-goal">目标 <input type="number" id="depthTargetGoalPct" min="0" max="100" step="1" value="' + goalVal + '" oninput="onDepthGoalPctInput()"> %</span>';
    h += '<button class="pro-btn pro-btn-primary" onclick="refreshDepthNow()">↻ 刷新深度</button>';
    h += '</div></div>';

    h += '<div class="hud-bars">';
    h += renderHudSide('buy', '买侧 ±' + bandLbl);
    h += renderHudSide('sell', '卖侧 ±' + bandLbl);
    h += '</div>';
    h += '</div>';

    h += '<input type="hidden" id="depthTargetPct" value="30">';
    h += '<input type="hidden" id="depthTargetLbl">';
    h += '<input type="hidden" id="depthRatioVal">';
    h += '<input type="hidden" id="depthRatioBreakdown">';
    h += '<div id="depthCoverageRows" class="hide-pro"></div>';
    h += '<div id="depthBookMeta" class="hide-pro"></div>';
    h += '<div id="depthOverviewPanel" class="hide-pro">';
    h += '<span id="dovTgtBuy"></span><span id="dovTgtSell"></span><span id="dovTgtPct"></span>';
    h += '<span id="dovOurBuy"></span><span id="dovOurSell"></span><span id="dovOurPct"></span>';
    h += '<span id="dovBnBuy"></span><span id="dovBnSell"></span>';
    h += '</div>';
    h += '<div id="depthCompareChart" class="hide-pro"></div>';
    return h;
  }

  function renderHudSide(side, label) {
    var cls = side === 'buy' ? 'hud-side-buy' : 'hud-side-sell';
    var fillCls = side === 'buy' ? 'buy' : 'sell';
    var h = '<div class="hud-side ' + cls + '">';
    h += '<div class="hud-side-head"><span>' + label + '</span><b id="hudPct_' + side + '">—</b></div>';
    h += '<div class="hud-bar"><div class="hud-bar-fill ' + fillCls + '" id="hudBar_' + side + '" style="width:0%"></div><div class="hud-bar-mark" id="hudMark_' + side + '" style="left:30%"></div></div>';
    h += '<div class="hud-side-detail" id="hudDetail_' + side + '"><span>Axon 0</span><span>币安 0</span></div>';
    h += '</div>';
    return h;
  }

  function renderBoxesPanel(item) {
    var boxes = (window.D.boxes && D.boxes[item.pid]) || [];
    if (window.sortBoxesForDisplay) boxes = window.sortBoxesForDisplay(boxes);
    var buyN = boxes.filter(function(b) { return b.direction == 1 || b.direction == '1'; }).length;
    var sellN = boxes.length - buyN;

    var h = '<div class="boxes-panel">';
    h += '<div class="boxes-head"><span class="boxes-title">📋 Box 配置</span>';
    h += '<div class="boxes-counts"><span class="cnt-buy">Buy ' + buyN + '</span><span class="cnt-sell">Sell ' + sellN + '</span></div>';
    h += '<div class="boxes-actions">';
    h += '<label style="font-size:10px;color:var(--text3);display:flex;align-items:center;gap:5px">k 步幅 <select id="kStepSelect" class="kstep-sel" onchange="onKStepSelectChange()">';
    h += '<option value="0.01">±1%</option><option value="0.03">±3%</option><option value="0.05">±5%</option>';
    h += '<option value="0.08" selected>±8%</option><option value="0.15">±15%</option><option value="0.25">±25%</option><option value="0.50">±50%</option>';
    h += '</select></label>';
    h += '<button class="pro-btn pro-btn-primary" onclick="batchApplyBoxKNumberFloat(event)">批量应用 k → 固量</button>';
    h += '</div></div>';

    if (!boxes.length) {
      h += '<div class="empty" style="padding:40px;font-size:12px">暂无 Box 配置</div>';
    } else {
      h += '<div class="boxes-grid" id="boxesGrid">';
      boxes.forEach(function(box) { h += renderBoxCard(box, item); });
      h += '</div>';
      // 隐藏镜像表：满足 mm_app.js 中 `#detail .box-tbl tbody` 选择器的兼容性
      h += '<table class="box-tbl" style="display:none"><tbody>';
      boxes.forEach(function(box) {
        h += '<tr data-box-id="' + box.box_id + '"><td><input type="hidden" class="box-k-input" data-box-id="' + box.box_id + '"></td></tr>';
      });
      h += '</tbody></table>';
    }
    h += '</div>';
    return h;
  }

  function renderBoxCard(box, item) {
    var isSell = (box.direction == -1 || box.direction == '-1');
    var sideCls = isSell ? 'sell' : 'buy';
    var sideLab = isSell ? 'SELL' : 'BUY';
    var ep = window.getEpEntry ? window.getEpEntry(item.symbol_id) : null;
    var benchMidStr = ep && window.pickBenchMidStr ? window.pickBenchMidStr(ep, item.benchmark_exchange) : '';
    var spread = window.realAbsoluteSpreadFromPriceFloat ? window.realAbsoluteSpreadFromPriceFloat(box.price_float, benchMidStr) : null;
    var pricePrec = item.price_precision != null ? item.price_precision : 4;

    var h = '<div class="boxcard bx-' + sideCls + '" data-box-row-id="' + box.box_id + '">';
    h += '<div class="boxcard-status ' + (box.status == 1 ? 'ok' : 'off') + '" title="' + (box.status == 1 ? '运行中' : '已关闭') + '"></div>';
    h += '<div class="boxcard-head">';
    h += '<span class="boxcard-side ' + sideCls + '">' + sideLab + '</span>';
    h += '<span class="boxcard-dom">第 ' + box.dom + ' 层</span>';
    h += '</div>';

    if (spread && spread.loAbs && spread.hiAbs) {
      h += '<div class="boxcard-price">' + fmtPrice(spread.loAbs, pricePrec) + ' ~ ' + fmtPrice(spread.hiAbs, pricePrec) + '</div>';
    } else {
      h += '<div class="boxcard-price">' + (box.price_float || '—') + '</div>';
    }
    h += '<div class="boxcard-mid">price_float: ' + (box.price_float || '—') + '</div>';

    h += '<div class="boxcard-stats">';
    h += '<div class="boxcard-stat"><div class="boxcard-stat-lbl">委笔数</div><div class="boxcard-stat-val">' + box.trust_num + ' <span class="box-depth-hit" data-box-id="' + box.box_id + '" style="font-size:9px;color:var(--text3);margin-left:4px">/ —</span></div></div>';
    h += '<div class="boxcard-stat"><div class="boxcard-stat-lbl">变笔数</div><div class="boxcard-stat-val">' + (box.change_trust_num || 0) + '</div></div>';
    h += '</div>';

    h += '<div class="boxcard-ratio na" data-box-ratio-id="' + box.box_id + '"><b>—</b> · 占比未计算</div>';

    h += '<div class="boxcard-nf">固量 <b class="box-nf-val" data-raw="' + escAttr(String(box.number_float || '')) + '" onclick="openBoxEdit(' + box.box_id + ',\'number_float\',this)" style="cursor:pointer">' + (box.number_float || '—') + '</b></div>';

    h += '<div class="boxcard-k">';
    h += '<button type="button" class="btn-k-step" data-box-id="' + box.box_id + '" data-dir="down">−</button>';
    h += '<input type="number" class="box-k-input" data-box-id="' + box.box_id + '" step="0.001" min="0.001" placeholder="k">';
    h += '<button type="button" class="btn-k-step" data-box-id="' + box.box_id + '" data-dir="up">+</button>';
    h += '<button type="button" class="btn-k-apply k-apply" data-box-id="' + box.box_id + '">应用</button>';
    h += '</div>';
    h += '<div class="boxcard-k-rec box-k-rec" data-box-id="' + box.box_id + '">推 k：—</div>';
    h += '<div class="box-k-intent" data-box-id="' + box.box_id + '" style="font-size:9px;color:var(--text3);margin-top:3px;text-align:center"></div>';
    h += '<div class="box-nf-preview" data-box-id="' + box.box_id + '" style="font-size:9px;color:var(--cyan);margin-top:3px;text-align:center"></div>';

    h += '</div>';
    return h;
  }

  function escAttr(s) { return String(s).replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;').replace(/>/g, '&gt;'); }

  /** ========== DOM 阶梯：按 Box 价格区间分桶 ========== */
  function renderDomLadder() {
    var wrap = document.getElementById('domTblWrap');
    if (!wrap) return;
    var item = window.getItem ? window.getItem(window.curPid) : null;
    if (!item) return;
    var bmid = window._depthLastMid;
    var ourB = window._depthLastOurBids || [];
    var ourA = window._depthLastOurAsks || [];
    var bnB = window._depthLastBnBids || [];
    var bnA = window._depthLastBnAsks || [];
    if (!(bmid > 0)) { wrap.innerHTML = '<div class="dom-empty-bucket" style="text-align:center;padding:30px">暂无中间价</div>'; return; }

    var ep = window.getEpEntry ? window.getEpEntry(item.symbol_id) : null;
    var benchMidStr = ep && window.pickBenchMidStr ? window.pickBenchMidStr(ep, item.benchmark_exchange) : '';
    var boxes = (window.D.boxes && D.boxes[item.pid]) || [];
    var pricePrec = item.price_precision != null ? item.price_precision : 4;
    var numPrec = item.number_precision != null ? item.number_precision : 6;
    var useBase = window.depthCompareUseBaseQty ? window.depthCompareUseBaseQty(item.symbol) : true;

    var buckets = [];
    boxes.forEach(function(box) {
      var sp = window.realAbsoluteSpreadFromPriceFloat ? window.realAbsoluteSpreadFromPriceFloat(box.price_float, benchMidStr) : null;
      if (!sp || !sp.loAbs || !sp.hiAbs) return;
      var lo = parseFloat(sp.loAbs), hi = parseFloat(sp.hiAbs);
      if (!isFinite(lo) || !isFinite(hi)) return;
      var isSell = (box.direction == -1 || box.direction == '-1');
      buckets.push({
        lo: Math.min(lo, hi), hi: Math.max(lo, hi),
        side: isSell ? 'sell' : 'buy',
        box: box,
        dom: box.dom
      });
    });

    if (!buckets.length) {
      wrap.innerHTML = '<div class="dom-empty-bucket" style="text-align:center;padding:30px">暂无 Box 价格区间数据</div>';
      return;
    }

    function sumInRange(rows, lo, hi) {
      var sum = 0, cnt = 0;
      for (var i = 0; i < rows.length; i++) {
        var p = parseFloat(rows[i][0]);
        if (p >= lo && p <= hi) {
          sum += parseFloat(rows[i][1]);
          cnt++;
        }
      }
      return { qty: sum, cnt: cnt };
    }

    var rowsData = buckets.map(function(b) {
      var bnSell = b.side === 'sell' ? sumInRange(bnA, b.lo, b.hi) : { qty: 0, cnt: 0 };
      var ourSell = b.side === 'sell' ? sumInRange(ourA, b.lo, b.hi) : { qty: 0, cnt: 0 };
      var bnBuy = b.side === 'buy' ? sumInRange(bnB, b.lo, b.hi) : { qty: 0, cnt: 0 };
      var ourBuy = b.side === 'buy' ? sumInRange(ourB, b.lo, b.hi) : { qty: 0, cnt: 0 };
      return {
        bucket: b,
        bnSell: bnSell, ourSell: ourSell, bnBuy: bnBuy, ourBuy: ourBuy
      };
    });

    var maxBn = 0, maxOur = 0;
    rowsData.forEach(function(r) {
      if (r.bnSell.qty > maxBn) maxBn = r.bnSell.qty;
      if (r.bnBuy.qty > maxBn) maxBn = r.bnBuy.qty;
      if (r.ourSell.qty > maxOur) maxOur = r.ourSell.qty;
      if (r.ourBuy.qty > maxOur) maxOur = r.ourBuy.qty;
    });

    var sellRows = rowsData.filter(function(r) { return r.bucket.side === 'sell'; });
    var buyRows = rowsData.filter(function(r) { return r.bucket.side === 'buy'; });
    sellRows.sort(function(a, b) { return parseFloat(b.bucket.hi) - parseFloat(a.bucket.hi); });
    buyRows.sort(function(a, b) { return parseFloat(b.bucket.hi) - parseFloat(a.bucket.hi); });

    var h = '<table class="dom-tbl"><thead><tr>';
    h += '<th>币安卖</th><th>Axon卖</th><th class="dom-c">价格区间</th><th>Axon买</th><th>币安买</th><th class="dom-c">Box</th>';
    h += '</tr></thead><tbody>';

    function rowHtml(r) {
      var bk = r.bucket;
      var priceCell = fmtPrice(bk.lo, pricePrec) + ' ~ ' + fmtPrice(bk.hi, pricePrec);
      var boxTag = '<span class="dom-box-tag ' + bk.side + '">#' + bk.dom + ' ' + (bk.side === 'buy' ? 'B' : 'S') + '</span> 笔: B' + (bk.side === 'sell' ? r.bnSell.cnt : r.bnBuy.cnt) + '/A' + (bk.side === 'sell' ? r.ourSell.cnt : r.ourBuy.cnt);

      var bnSellW = maxBn > 0 ? Math.min(100, r.bnSell.qty / maxBn * 100) : 0;
      var ourSellW = maxOur > 0 ? Math.min(100, r.ourSell.qty / maxOur * 100) : 0;
      var bnBuyW = maxBn > 0 ? Math.min(100, r.bnBuy.qty / maxBn * 100) : 0;
      var ourBuyW = maxOur > 0 ? Math.min(100, r.ourBuy.qty / maxOur * 100) : 0;

      var html = '<tr>';
      html += '<td class="dom-cell-with-bar dom-cell-bn-sell"><div class="dom-bar dom-bar-bn-sell" style="width:' + bnSellW + '%"></div><span class="dom-cell-val">' + (r.bnSell.qty > 0 ? fmtQty(r.bnSell.qty, numPrec) : '—') + '</span></td>';
      html += '<td class="dom-cell-with-bar dom-cell-our-sell"><div class="dom-bar dom-bar-our-sell" style="width:' + ourSellW + '%"></div><span class="dom-cell-val">' + (r.ourSell.qty > 0 ? fmtQty(r.ourSell.qty, numPrec) : '—') + '</span></td>';
      html += '<td class="dom-price">' + priceCell + '</td>';
      html += '<td class="dom-cell-with-bar dom-cell-our-buy"><div class="dom-bar dom-bar-our-buy" style="width:' + ourBuyW + '%"></div><span class="dom-cell-val">' + (r.ourBuy.qty > 0 ? fmtQty(r.ourBuy.qty, numPrec) : '—') + '</span></td>';
      html += '<td class="dom-cell-with-bar dom-cell-bn-buy"><div class="dom-bar dom-bar-bn-buy" style="width:' + bnBuyW + '%"></div><span class="dom-cell-val">' + (r.bnBuy.qty > 0 ? fmtQty(r.bnBuy.qty, numPrec) : '—') + '</span></td>';
      html += '<td class="dom-box">' + boxTag + '</td>';
      html += '</tr>';
      return html;
    }

    sellRows.forEach(function(r) { h += rowHtml(r); });
    h += '<tr class="dom-mid-row"><td colspan="6">═══ Mid ' + fmtPrice(bmid, pricePrec) + ' ═══</td></tr>';
    buyRows.forEach(function(r) { h += rowHtml(r); });

    h += '</tbody></table>';
    wrap.innerHTML = h;

    var meta = document.getElementById('domHeadMeta');
    if (meta) meta.textContent = '共 ' + buckets.length + ' 桶 · 卖 ' + sellRows.length + ' / 买 ' + buyRows.length + ' · 条宽=该桶最大值归一';
  }

  /** ========== HUD 占比更新 ========== */
  function updateHud() {
    var snap = window._lastDepthRatio;
    var goalEl = document.getElementById('depthTargetGoalPct');
    var goal = goalEl ? parseFloat(goalEl.value) : 30;
    if (!isFinite(goal)) goal = 30;
    var item = window.getItem ? window.getItem(window.curPid) : null;
    var useBase = item && window.depthCompareUseBaseQty ? window.depthCompareUseBaseQty(item.symbol) : true;
    var numPrec = item && item.number_precision != null ? item.number_precision : 6;
    var baseAsset = item && window.depthCompareBaseAssetFromSymbol ? window.depthCompareBaseAssetFromSymbol(item.symbol) : '币';
    var unit = useBase ? baseAsset : 'USDT';

    var hudMid = document.getElementById('hudMid');
    if (hudMid && window._depthLastMid > 0) hudMid.textContent = window._depthLastMid.toFixed(4);

    function setSide(side, rPct, ourQ, bnQ) {
      var bar = document.getElementById('hudBar_' + side);
      var pct = document.getElementById('hudPct_' + side);
      var det = document.getElementById('hudDetail_' + side);
      var mark = document.getElementById('hudMark_' + side);
      var w = isFinite(rPct) ? Math.min(100, Math.max(0, rPct)) : 0;
      if (bar) bar.style.width = w + '%';
      if (mark) mark.style.left = Math.min(100, goal) + '%';
      if (pct) {
        pct.textContent = isFinite(rPct) ? rPct.toFixed(1) + '%' : '—';
        var cls = classifyRatio(rPct, goal);
        pct.style.color = cls === 'good' ? 'var(--green)' : cls === 'warn' ? 'var(--yellow)' : cls === 'bad' ? 'var(--red)' : 'var(--text3)';
      }
      if (det) det.innerHTML = '<span>Axon ' + fmtQty(ourQ, numPrec) + ' ' + unit + '</span><span>币安 ' + fmtQty(bnQ, numPrec) + ' ' + unit + '</span>';
    }

    if (snap && snap.bmid > 0) {
      setSide('buy', snap.rBid, snap.o1 ? snap.o1.bid : 0, snap.b1 ? snap.b1.bid : 0);
      setSide('sell', snap.rAsk, snap.o1 ? snap.o1.ask : 0, snap.b1 ? snap.b1.ask : 0);
    } else {
      setSide('buy', null, 0, 0);
      setSide('sell', null, 0, 0);
    }
  }

  /** ========== Box 卡片占比更新 ========== */
  function updateBoxCards() {
    var item = window.getItem ? window.getItem(window.curPid) : null;
    if (!item) return;
    var goalEl = document.getElementById('depthTargetGoalPct');
    var goal = goalEl ? parseFloat(goalEl.value) : 30;
    if (!isFinite(goal)) goal = 30;
    var ep = window.getEpEntry ? window.getEpEntry(item.symbol_id) : null;
    var benchMidStr = ep && window.pickBenchMidStr ? window.pickBenchMidStr(ep, item.benchmark_exchange) : '';
    var ourB = window._depthLastOurBids || [];
    var ourA = window._depthLastOurAsks || [];
    var bnB = window._depthLastBnBids || [];
    var bnA = window._depthLastBnAsks || [];
    var useBase = window.depthCompareUseBaseQty ? window.depthCompareUseBaseQty(item.symbol) : true;
    var boxes = (window.D.boxes && D.boxes[item.pid]) || [];

    boxes.forEach(function(box) {
      var ratioEl = document.querySelector('.boxcard-ratio[data-box-ratio-id="' + box.box_id + '"]');
      if (!ratioEl) return;
      var rPct = null;
      if (window._depthLastMid > 0 && benchMidStr && window.boxRowDepthPair) {
        var pair = window.boxRowDepthPair(box, benchMidStr, ourB, ourA, bnB, bnA, useBase);
        if (pair && pair.bnU != null && pair.bnU > 1e-12 && pair.ourU != null) {
          rPct = (pair.ourU / pair.bnU) * 100;
        }
      }
      var cls = classifyRatio(rPct, goal);
      ratioEl.className = 'boxcard-ratio ' + cls;
      if (rPct == null || !isFinite(rPct)) {
        ratioEl.innerHTML = '<b>—</b> · 无对比数据';
      } else {
        var x = goal > 0 ? rPct / goal : null;
        var status = cls === 'good' ? '✓ 达标' : cls === 'warn' ? (rPct < goal ? '↑ 偏低' : '↓ 偏厚') : (rPct < goal ? '⚠ 严重不足' : '⚠ 严重过厚');
        ratioEl.innerHTML = '<b>' + rPct.toFixed(1) + '%</b> · ' + status + ' (目标 ' + goal + '%)';
      }
    });

    if (typeof window.updateBoxTierKColumns === 'function') {
      window.updateBoxTierKColumns();
    }
  }

  /** ========== 钩入数据更新 ========== */
  function hookDepthRefresh() {
    var origRefresh = window.refreshDepthNow;
    if (typeof origRefresh !== 'function') return;
    window.refreshDepthNow = async function() {
      var r = await origRefresh.apply(this, arguments);
      try {
        renderDomLadder();
        updateHud();
        updateBoxCards();
      } catch (e) { console.error('mm_pro refresh hook:', e); }
      return r;
    };
  }

  function hookGoalChange() {
    var orig = window.onDepthGoalPctInput;
    window.onDepthGoalPctInput = function() {
      if (typeof orig === 'function') orig.apply(this, arguments);
      try { updateHud(); updateBoxCards(); } catch (e) {}
    };
    var origBand = window.onDepthBandChange;
    window.onDepthBandChange = function() {
      if (typeof origBand === 'function') origBand.apply(this, arguments);
      try { updateHud(); updateBoxCards(); renderDomLadder(); } catch (e) {}
    };
  }

  /** 覆盖 mm_app 的 computeBoxKChangePlan：原版查找 #detail tr[data-box-id] .box-nf-val
   *  我们的卡片布局没有 tr，改为从 .boxcard 查找 .box-nf-val */
  function patchComputeBoxKChangePlan() {
    var orig = window.computeBoxKChangePlan;
    if (typeof orig !== 'function') return;
    window.computeBoxKChangePlan = function(boxIdStr) {
      var boxId = parseInt(boxIdStr, 10);
      var bx = window.getBoxById ? window.getBoxById(boxId) : null;
      if (!isFinite(boxId) || !bx) return { boxId: boxId, status: 'fail', reason: '未找到 box' };
      var inp = document.querySelector('.box-k-input[data-box-id="' + String(boxId) + '"]');
      var card = document.querySelector('.boxcard[data-box-row-id="' + String(boxId) + '"]');
      var span = card ? card.querySelector('.box-nf-val') : null;
      if (!inp || !span) return { boxId: boxId, status: 'fail', reason: '未找到控件' };

      var kRec = parseFloat(inp.getAttribute('data-k-rec'));
      if (!isFinite(kRec) || kRec <= 0) kRec = 1;
      var kUser = parseFloat(inp.value);
      if (!isFinite(kUser) || kUser <= 0) return { boxId: boxId, status: 'fail', reason: 'k 非法' };

      var raw = String(span.getAttribute('data-raw') || '').trim();
      if (!raw || raw === '—') return { boxId: boxId, status: 'fail', reason: '固量为空' };
      var rng = window.parseNumericRange ? window.parseNumericRange(raw) : null;
      if (!rng) return { boxId: boxId, status: 'fail', reason: '固量格式错' };

      var factor = kUser / kRec;
      if (!isFinite(factor) || factor <= 0) return { boxId: boxId, status: 'fail', reason: 'factor 非法' };

      var st = window.getItem ? (window.getItem(bx.pid) || window.getItem(window.curPid)) : null;
      var numPrec = st && st.number_precision != null ? st.number_precision : 8;
      var pricePrec = st && st.price_precision != null ? st.price_precision : 8;

      var sn = window.snapNumberFloatLoHiToTenGrid(rng.lo * factor, rng.hi * factor, numPrec);
      var merged = window.normalizeRangeFieldValue('number_float', window.formatQtyRangeAtPrecision(sn.lo, sn.hi, numPrec), pricePrec);
      if (!merged || merged === raw) return { boxId: boxId, status: 'skip', reason: '无变化' };
      if (window.numberFloatMergeIsNegligible && window.numberFloatMergeIsNegligible(raw, merged, numPrec)) return { boxId: boxId, status: 'skip', reason: '变动过小' };

      var newRng = window.parseNumericRange(merged);
      if (!newRng) return { boxId: boxId, status: 'fail', reason: '解析新固量失败' };

      var oldAvg = (rng.lo + rng.hi) / 2;
      var newAvg = (newRng.lo + newRng.hi) / 2;
      var deltaAvg = newAvg - oldAvg;
      var changePct = oldAvg > 0 ? (deltaAvg / oldAvg) * 100 : null;

      var ep = window.getEpEntry ? window.getEpEntry(st.symbol_id) : null;
      var benchMidStr = ep && window.pickBenchMidStr ? window.pickBenchMidStr(ep, st.benchmark_exchange) : '';
      var spread = window.realAbsoluteSpreadFromPriceFloat ? window.realAbsoluteSpreadFromPriceFloat(bx.price_float, benchMidStr) : null;
      var priceLo = spread ? spread.loAbs : '';
      var priceHi = spread ? spread.hiAbs : '';

      var goalEl = document.getElementById('depthTargetGoalPct');
      var goal = goalEl ? parseFloat(goalEl.value) : 30;
      if (!isFinite(goal)) goal = 30;

      var rPctNow = null, rPctNew = null;
      if (window._depthLastMid > 0 && benchMidStr && spread) {
        var useBase = window.depthCompareUseBaseQty ? window.depthCompareUseBaseQty(st.symbol) : true;
        var ourB = window._depthLastOurBids || [];
        var ourA = window._depthLastOurAsks || [];
        var bnB = window._depthLastBnBids || [];
        var bnA = window._depthLastBnAsks || [];
        if (window.boxRowDepthPair) {
          var pair = window.boxRowDepthPair(bx, benchMidStr, ourB, ourA, bnB, bnA, useBase);
          if (pair && pair.bnU != null && pair.bnU > 1e-12 && pair.ourU != null) {
            rPctNow = (pair.ourU / pair.bnU) * 100;
            var avgRatio = oldAvg > 0 ? newAvg / oldAvg : factor;
            rPctNew = rPctNow * avgRatio;
          }
        }
      }

      return {
        boxId: boxId, status: 'ok',
        dir: (bx.direction == 1 || bx.direction == '1') ? 'Buy' : 'Sell',
        side: (bx.direction == 1 || bx.direction == '1') ? 'bid' : 'ask',
        dom: bx.dom, factor: factor, kRec: kRec, kUser: kUser,
        oldRaw: raw, newMerged: merged,
        oldLo: rng.lo, oldHi: rng.hi, oldAvg: oldAvg,
        newLo: newRng.lo, newHi: newRng.hi, newAvg: newAvg,
        deltaAvg: deltaAvg, changePct: changePct,
        priceLo: priceLo, priceHi: priceHi,
        rPctNow: rPctNow, rPctNew: rPctNew, goal: goal,
        span: span, backupRaw: raw, backupText: span.textContent,
        numPrec: numPrec
      };
    };
  }

  /** 启动 */
  document.addEventListener('DOMContentLoaded', function() {
    hookDepthRefresh();
    hookGoalChange();
    patchComputeBoxKChangePlan();
  });

  /** 暴露给外部以便 K 值变更时刷新卡片 */
  window.mmProUpdateUi = function() {
    try { renderDomLadder(); updateHud(); updateBoxCards(); } catch (e) {}
  };
})();
