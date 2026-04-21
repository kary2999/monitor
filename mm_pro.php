<?php
/**
 * MM Pro 深度看板 — 实验版面板
 * 与 mm.php 并行运行，复用 mm_app.js 全部业务逻辑（loadData / 深度获取 / K 应用 / Modal）
 * 在此基础上覆盖 renderDetail()，渲染 HUD + DOM 阶梯 + Box 卡片网格的全新布局
 */
define('MM_PRO_UI_VERSION', '0.1.0');
require_once __DIR__ . '/acl_check.php';
require_once __DIR__ . '/panel_tabs.php';
session_start();
$aclPerm = checkIpPermission();
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>MM Pro 深度看板</title>
<style>
:root{
  --bg:#0f172a;--bg2:#1e293b;--bg3:#0b1220;--bg4:#1a2538;
  --text:#f1f5f9;--text2:#cbd5e1;--text3:#64748b;
  --border:#334155;--border2:#1e293b;
  --blue:#3b82f6;--green:#10b981;--yellow:#f59e0b;--red:#ef4444;--purple:#8b5cf6;--cyan:#06b6d4;
  --green-bg:rgba(16,185,129,.12);--yellow-bg:rgba(245,158,11,.12);--red-bg:rgba(239,68,68,.12);--blue-bg:rgba(59,130,246,.12);
}
*{box-sizing:border-box;margin:0;padding:0}
html,body{
  background:radial-gradient(ellipse at top, #1e293b 0%, #0f172a 70%);
  color:var(--text);
  font-family:-apple-system,BlinkMacSystemFont,'Segoe UI','SF Pro Display',system-ui,sans-serif;
  font-size:13px;
  min-height:100vh;
}
.tab-nav{background:rgba(15,23,42,.85);backdrop-filter:blur(10px);border-bottom:1px solid var(--border);display:flex;overflow-x:auto;scrollbar-width:none;position:sticky;top:0;z-index:100}
.tab-nav::-webkit-scrollbar{display:none}
.tab-nav a{flex-shrink:0;padding:14px 20px;font-size:13px;font-weight:600;color:var(--text2);text-decoration:none;border-bottom:2px solid transparent;white-space:nowrap}
.tab-nav a.active{color:var(--cyan);border-color:var(--cyan)}
.tab-nav a:hover{color:var(--text)}

.page{max-width:1600px;margin:0 auto;padding:14px 16px 60px}

/* 顶部工具栏 */
.pro-toolbar{display:flex;align-items:center;gap:12px;margin-bottom:12px;flex-wrap:wrap}
.pro-toolbar h1{font-size:16px;font-weight:700;letter-spacing:.5px}
.pro-toolbar .badge-beta{background:var(--purple);color:#fff;font-size:9px;font-weight:800;padding:2px 6px;border-radius:3px;letter-spacing:.5px}
.pro-toolbar-spacer{flex:1}
.pro-btn{background:var(--bg2);color:var(--text);border:1px solid var(--border);border-radius:6px;padding:6px 12px;font-size:12px;font-weight:600;cursor:pointer;transition:.15s;display:inline-flex;align-items:center;gap:6px}
.pro-btn:hover{border-color:var(--cyan);color:var(--cyan)}
.pro-btn-primary{background:var(--cyan);color:#0f172a;border-color:var(--cyan)}
.pro-btn-primary:hover{background:#22d3ee;color:#0f172a}

/* 主布局：左侧策略列 + 右侧主区 */
.pro-layout{display:grid;grid-template-columns:240px 1fr;gap:14px}

/* 左侧策略列表 */
.pro-sidebar{background:rgba(30,41,59,.6);border:1px solid var(--border);border-radius:10px;overflow:hidden;backdrop-filter:blur(8px);max-height:calc(100vh - 110px);display:flex;flex-direction:column}
.pro-sidebar-head{padding:10px;border-bottom:1px solid var(--border)}
.pro-search{width:100%;background:var(--bg3);border:1px solid var(--border);border-radius:6px;padding:7px 10px;color:var(--text);font-size:12px;outline:none}
.pro-search:focus{border-color:var(--cyan)}
.pro-search::placeholder{color:var(--text3)}
.pro-filters{display:flex;gap:4px;margin-top:6px}
.pro-filter{flex:1;padding:5px;border-radius:5px;font-size:10px;font-weight:700;text-align:center;cursor:pointer;border:1px solid var(--border);background:var(--bg3);color:var(--text3)}
.pro-filter.active{background:var(--cyan);color:#0f172a;border-color:var(--cyan)}
.pro-list{flex:1;overflow-y:auto}
.pro-list::-webkit-scrollbar{width:6px}
.pro-list::-webkit-scrollbar-thumb{background:var(--border);border-radius:3px}
.pro-pid{padding:10px 12px;cursor:pointer;border-bottom:1px solid var(--border2);transition:.1s;display:flex;align-items:center;gap:8px}
.pro-pid:hover{background:rgba(6,182,212,.06)}
.pro-pid.active{background:rgba(6,182,212,.14);border-left:3px solid var(--cyan);padding-left:9px}
.pro-pid.off{opacity:.4}
.pro-pid-dot{width:7px;height:7px;border-radius:50%;flex-shrink:0}
.pro-pid-dot.on{background:var(--green);box-shadow:0 0 6px var(--green)}
.pro-pid-dot.off{background:var(--red)}
.pro-pid-info{flex:1;min-width:0}
.pro-pid-sym{font-size:12px;font-weight:700;color:var(--text);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.pro-pid-sub{font-size:9px;color:var(--text3);margin-top:2px}
.pro-pid-ratio{font-size:10px;font-weight:700;font-variant-numeric:tabular-nums}
.pro-pid-ratio.good{color:var(--green)}
.pro-pid-ratio.warn{color:var(--yellow)}
.pro-pid-ratio.bad{color:var(--red)}

/* 主区：HUD + DOM + 卡片 */
.pro-main{display:flex;flex-direction:column;gap:14px;min-width:0}

/* HUD 面板 */
.hud{background:linear-gradient(135deg,rgba(30,41,59,.85),rgba(15,23,42,.95));border:1px solid var(--border);border-radius:12px;padding:14px 18px}
.hud-row{display:flex;align-items:center;gap:18px;flex-wrap:wrap}
.hud-symbol{font-size:18px;font-weight:800;letter-spacing:.5px;display:flex;align-items:center;gap:8px}
.hud-mid{color:var(--cyan);font-variant-numeric:tabular-nums}
.hud-meta{font-size:11px;color:var(--text3);display:flex;gap:14px;flex-wrap:wrap}
.hud-meta b{color:var(--text2);font-weight:700}
.hud-actions{margin-left:auto;display:flex;gap:8px;align-items:center}
.hud-band-sel{background:var(--bg3);color:var(--text);border:1px solid var(--border);border-radius:5px;padding:5px 8px;font-size:11px;cursor:pointer}
.hud-goal{font-size:11px;color:var(--text2)}
.hud-goal input{width:50px;background:var(--bg3);color:var(--text);border:1px solid var(--border);border-radius:4px;padding:3px 6px;font-size:11px;font-variant-numeric:tabular-nums}

.hud-bars{display:grid;grid-template-columns:1fr 1fr;gap:18px;margin-top:14px}
.hud-side{padding:10px 12px;background:var(--bg3);border-radius:8px;border:1px solid var(--border2)}
.hud-side-head{display:flex;justify-content:space-between;align-items:baseline;margin-bottom:6px;font-size:11px;color:var(--text3);font-weight:700}
.hud-side-head b{font-size:20px;font-weight:800;font-variant-numeric:tabular-nums}
.hud-side-buy b{color:var(--green)}
.hud-side-sell b{color:var(--red)}
.hud-bar{position:relative;height:10px;background:var(--bg);border-radius:5px;overflow:hidden}
.hud-bar-fill{position:absolute;left:0;top:0;height:100%;border-radius:5px;transition:width .35s cubic-bezier(.4,0,.2,1)}
.hud-bar-fill.buy{background:linear-gradient(90deg,#10b981,#34d399)}
.hud-bar-fill.sell{background:linear-gradient(90deg,#ef4444,#f87171)}
.hud-bar-mark{position:absolute;top:-2px;width:2px;height:14px;background:var(--cyan);border-radius:1px}
.hud-side-detail{font-size:10px;color:var(--text3);margin-top:5px;display:flex;justify-content:space-between}

/* DOM 价格阶梯 */
.dom-panel{background:rgba(30,41,59,.6);border:1px solid var(--border);border-radius:12px;overflow:hidden}
.dom-head{padding:10px 16px;border-bottom:1px solid var(--border);display:flex;align-items:center;gap:14px;font-size:12px;font-weight:700;color:var(--text2)}
.dom-head .dom-title{font-size:13px;color:var(--text)}
.dom-head-meta{font-size:10px;color:var(--text3);font-weight:500;margin-left:auto}
.dom-tbl{width:100%;border-collapse:collapse;font-variant-numeric:tabular-nums;font-size:11px}
.dom-tbl th{background:var(--bg3);color:var(--text3);font-weight:700;font-size:9px;letter-spacing:.5px;padding:7px 10px;text-align:right;border-bottom:1px solid var(--border);text-transform:uppercase}
.dom-tbl th.dom-c{text-align:center}
.dom-tbl td{padding:7px 10px;text-align:right;font-size:11px;border-bottom:1px solid var(--border2)}
.dom-tbl tr.dom-mid-row td{background:var(--cyan);color:#0f172a;font-weight:800;font-size:12px;text-align:center;padding:6px}
.dom-cell-bn-sell{color:#ef4444}
.dom-cell-our-sell{color:#fca5a5}
.dom-cell-bn-buy{color:#10b981}
.dom-cell-our-buy{color:#86efac}
.dom-tbl td.dom-price{color:var(--text);font-weight:700;text-align:center;background:rgba(0,0,0,.2)}
.dom-tbl td.dom-box{text-align:left;font-size:10px;color:var(--text3)}
.dom-tbl td.dom-box .dom-box-tag{display:inline-block;padding:1px 6px;border-radius:3px;font-weight:700;font-size:9px;margin-right:4px}
.dom-tbl td.dom-box .dom-box-tag.buy{background:var(--green-bg);color:var(--green);border:1px solid var(--green)}
.dom-tbl td.dom-box .dom-box-tag.sell{background:var(--red-bg);color:var(--red);border:1px solid var(--red)}
.dom-cell-with-bar{position:relative}
.dom-bar{position:absolute;top:50%;transform:translateY(-50%);height:18px;border-radius:2px;opacity:.16;pointer-events:none}
.dom-bar-bn-sell,.dom-bar-our-sell{right:0;background:var(--red)}
.dom-bar-bn-buy,.dom-bar-our-buy{left:0;background:var(--green)}
.dom-bar-our-sell,.dom-bar-our-buy{opacity:.34}
.dom-cell-val{position:relative;z-index:1}
.dom-empty-bucket{color:var(--text3);font-size:10px}

/* Box 卡片网格 */
.boxes-panel{background:rgba(30,41,59,.6);border:1px solid var(--border);border-radius:12px;padding:14px}
.boxes-head{display:flex;align-items:center;gap:12px;margin-bottom:12px}
.boxes-head .boxes-title{font-size:14px;font-weight:700}
.boxes-head .boxes-counts{display:flex;gap:8px;font-size:11px;color:var(--text3)}
.boxes-head .boxes-counts span{padding:3px 8px;border-radius:4px;font-weight:700}
.boxes-head .cnt-buy{background:var(--green-bg);color:var(--green)}
.boxes-head .cnt-sell{background:var(--red-bg);color:var(--red)}
.boxes-head .boxes-actions{margin-left:auto;display:flex;gap:8px;align-items:center}
.kstep-sel{background:var(--bg3);color:var(--text);border:1px solid var(--border);border-radius:5px;padding:4px 6px;font-size:11px}
.boxes-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(260px,1fr));gap:10px}
.boxcard{background:var(--bg3);border:1px solid var(--border);border-radius:8px;padding:10px;position:relative;overflow:hidden;transition:.15s}
.boxcard:hover{border-color:var(--cyan)}
.boxcard.bx-buy{border-left:3px solid var(--green)}
.boxcard.bx-sell{border-left:3px solid var(--red)}
.boxcard-status{position:absolute;top:8px;right:8px;width:6px;height:6px;border-radius:50%}
.boxcard-status.ok{background:var(--green);box-shadow:0 0 4px var(--green)}
.boxcard-status.off{background:var(--text3)}
.boxcard-head{display:flex;align-items:baseline;gap:6px;margin-bottom:6px}
.boxcard-side{font-size:12px;font-weight:800;letter-spacing:.5px}
.boxcard-side.buy{color:var(--green)}
.boxcard-side.sell{color:var(--red)}
.boxcard-dom{font-size:10px;color:var(--text3);font-weight:700}
.boxcard-price{font-size:10px;color:var(--text2);font-variant-numeric:tabular-nums;margin-bottom:6px}
.boxcard-mid{font-size:9px;color:var(--text3);margin-bottom:8px}

.boxcard-stats{display:grid;grid-template-columns:1fr 1fr;gap:6px;font-size:10px;margin-bottom:8px}
.boxcard-stat{background:var(--bg);padding:5px 7px;border-radius:5px}
.boxcard-stat-lbl{color:var(--text3);font-size:9px;letter-spacing:.4px;text-transform:uppercase;margin-bottom:1px}
.boxcard-stat-val{color:var(--text);font-weight:700;font-variant-numeric:tabular-nums}

.boxcard-ratio{padding:6px 8px;border-radius:5px;margin-bottom:8px;font-size:10px;text-align:center;font-weight:700}
.boxcard-ratio.good{background:var(--green-bg);color:var(--green);border:1px solid var(--green)}
.boxcard-ratio.warn{background:var(--yellow-bg);color:var(--yellow);border:1px solid var(--yellow)}
.boxcard-ratio.bad{background:var(--red-bg);color:var(--red);border:1px solid var(--red)}
.boxcard-ratio.na{background:var(--bg);color:var(--text3);border:1px solid var(--border)}
.boxcard-ratio b{font-size:13px;font-variant-numeric:tabular-nums}

.boxcard-nf{font-size:11px;color:var(--text2);margin-bottom:6px}
.boxcard-nf b{color:var(--text);font-weight:700;font-variant-numeric:tabular-nums}

.boxcard-k{display:flex;align-items:center;gap:4px;margin-top:6px}
.boxcard-k input{flex:1;background:var(--bg);color:var(--text);border:1px solid var(--border);border-radius:4px;padding:4px 6px;font-size:11px;font-variant-numeric:tabular-nums;text-align:center;outline:none}
.boxcard-k input:focus{border-color:var(--cyan)}
.boxcard-k button{background:var(--bg);color:var(--text2);border:1px solid var(--border);border-radius:4px;padding:4px 8px;font-size:11px;font-weight:700;cursor:pointer;flex-shrink:0}
.boxcard-k button:hover{background:var(--bg4);color:var(--text)}
.boxcard-k button.k-apply{background:var(--cyan);color:#0f172a;border-color:var(--cyan);font-weight:800}
.boxcard-k button.k-apply:hover{background:#22d3ee}
.boxcard-k-rec{font-size:9px;color:var(--text3);margin-top:4px;text-align:center}

/* Modal（与 mm.php 风格一致，深色主题适配） */
.form-mask{display:none;position:fixed;inset:0;background:rgba(0,0,0,.65);z-index:520;align-items:center;justify-content:center;padding:16px;overflow-y:auto}
.form-mask.open{display:flex}
.form-panel{background:var(--bg2);border:1px solid var(--border);border-radius:12px;padding:18px;color:var(--text);max-width:680px;width:100%;box-shadow:0 20px 60px rgba(0,0,0,.5)}
.form-panel h3{margin-bottom:14px;font-size:15px;font-weight:700}
.kapply-panel{max-width:880px;width:96vw}
.kapply-body{max-height:65vh;overflow:auto;font-size:12px}
.kapply-summary{display:flex;flex-wrap:wrap;gap:14px;padding:10px 12px;background:var(--bg3);border-radius:6px;margin-bottom:10px;font-size:12px}
.kapply-summary b{font-variant-numeric:tabular-nums;font-weight:800}
.kapply-summary .kapply-sm-item{display:flex;flex-direction:column;gap:2px;min-width:120px}
.kapply-summary .kapply-sm-lbl{font-size:10px;color:var(--text3);font-weight:700}
.kapply-pred{padding:8px 12px;background:rgba(59,130,246,.08);border:1px solid rgba(59,130,246,.22);border-radius:6px;margin-bottom:10px;font-size:12px;line-height:1.6}
.kapply-pred .kp-row{display:flex;gap:14px;flex-wrap:wrap;align-items:center}
.kapply-pred .kp-arrow{color:var(--text3);margin:0 4px}
.kapply-pred .kp-good{color:var(--green);font-weight:800}
.kapply-pred .kp-warn{color:var(--yellow);font-weight:800}
.kapply-pred .kp-bad{color:var(--red);font-weight:800}
.kapply-tbl{width:100%;border-collapse:collapse;font-size:11px;font-variant-numeric:tabular-nums}
.kapply-tbl th,.kapply-tbl td{padding:5px 7px;border-bottom:1px solid var(--border2);text-align:right;white-space:nowrap}
.kapply-tbl th{background:var(--bg3);color:var(--text3);font-weight:700;font-size:10px;text-align:right;position:sticky;top:0}
.kapply-tbl td.ka-l{text-align:left}
.kapply-tbl td.ka-buy{color:var(--green);font-weight:700}
.kapply-tbl td.ka-sell{color:var(--red);font-weight:700}
.kapply-tbl tr.ka-skip{opacity:.45}
.kapply-tbl .ka-up{color:var(--green);font-weight:700}
.kapply-tbl .ka-down{color:var(--red);font-weight:700}
.kapply-tbl .ka-flat{color:var(--text3)}
.kapply-singlecard{display:grid;grid-template-columns:max-content 1fr;gap:6px 14px;padding:10px 12px;background:var(--bg3);border-radius:6px;margin-bottom:10px;font-size:12px;line-height:1.5}
.kapply-singlecard .ka-k{color:var(--text3);font-weight:700}
.kapply-singlecard .ka-v{font-variant-numeric:tabular-nums;font-weight:700}

.form-actions{display:flex;justify-content:flex-end;gap:8px;margin-top:14px}
.btn{background:var(--bg3);color:var(--text);border:1px solid var(--border);border-radius:6px;padding:7px 14px;font-size:12px;font-weight:700;cursor:pointer}
.btn-ghost:hover{border-color:var(--cyan);color:var(--cyan)}
.btn-primary{background:var(--cyan);color:#0f172a;border-color:var(--cyan)}
.btn-primary:hover{background:#22d3ee}
.edit-mask{display:none;position:fixed;inset:0;background:rgba(0,0,0,.6);z-index:520;align-items:center;justify-content:center;padding:16px}
.edit-mask.open{display:flex}
.edit-box{background:var(--bg2);border:1px solid var(--border);border-radius:10px;padding:18px;max-width:520px;width:100%}
.edit-box h3{font-size:14px;margin-bottom:10px}
.edit-box label{display:block;font-size:11px;color:var(--text3);margin-bottom:6px}
.edit-box input,.edit-box textarea{width:100%;background:var(--bg3);color:var(--text);border:1px solid var(--border);border-radius:5px;padding:8px;font-size:13px;outline:none}
.edit-box input:focus{border-color:var(--cyan)}
.edit-textarea{display:none;min-height:200px;font-family:ui-monospace,monospace;font-size:11px}
.edit-textarea.show{display:block}
.edit-input.hide{display:none}
.edit-btns{display:flex;justify-content:flex-end;gap:8px;margin-top:12px}

.toast{position:fixed;top:64px;left:50%;transform:translateX(-50%) translateY(-20px);background:var(--bg3);color:var(--text);border:1px solid var(--cyan);padding:8px 18px;border-radius:20px;font-size:13px;opacity:0;transition:.25s;z-index:600;pointer-events:none}
.toast.show{opacity:1;transform:translateX(-50%) translateY(0)}
.empty{text-align:center;padding:80px 20px;color:var(--text3);font-size:14px}
.loading{display:flex;align-items:center;justify-content:center;padding:80px;gap:10px;color:var(--text3)}
.spinner{width:18px;height:18px;border:2px solid var(--border);border-top-color:var(--cyan);border-radius:50%;animation:spin .8s linear infinite}
@keyframes spin{to{transform:rotate(360deg)}}

/* 隐藏 mm_app.js 不需要的旧 DOM 元素 */
.hide-pro{display:none!important}
</style>
</head>
<body>

<?php render_panel_tabs('mm_pro', $aclPerm); ?>

<div class="page">
  <div class="pro-toolbar">
    <h1>🚀 MM Pro 深度看板 <span class="badge-beta">BETA</span></h1>
    <span style="font-size:11px;color:var(--text3)">v<?php echo htmlspecialchars(MM_PRO_UI_VERSION); ?> · 与 <a href="mm.php" style="color:var(--cyan);text-decoration:none">现货深度铺单配置</a> 共用数据源</span>
    <div class="pro-toolbar-spacer"></div>
    <button class="pro-btn" onclick="loadData()">🔄 刷新数据</button>
  </div>

  <div class="pro-layout">
    <!-- 左侧 -->
    <aside class="pro-sidebar">
      <div class="pro-sidebar-head">
        <input class="pro-search" id="searchInput" type="search" placeholder="🔎 搜索 PID / 交易对" oninput="renderList()" autocomplete="off">
        <div class="pro-filters">
          <div class="pro-filter active" id="sfAll" onclick="setFilter('all')">全部</div>
          <div class="pro-filter" id="sfOn" onclick="setFilter('on')">运行</div>
          <div class="pro-filter" id="sfOff" onclick="setFilter('off')">关闭</div>
        </div>
      </div>
      <div class="pro-list" id="sidebarList">
        <div class="loading"><div class="spinner"></div></div>
      </div>
    </aside>

    <!-- 主区 -->
    <main class="pro-main" id="detail">
      <div class="empty">从左侧选择策略</div>
    </main>
  </div>
</div>

<!-- K 应用预览弹窗（复用 mm_app.js 的逻辑） -->
<div class="form-mask" id="kApplyMask" onclick="if(event.target===this)closeKApplyModal()">
  <div class="form-panel kapply-panel" onclick="event.stopPropagation()">
    <h3 id="kApplyTitle">应用 K 调整 · 预览</h3>
    <div id="kApplyBody" class="kapply-body"></div>
    <div class="form-actions">
      <button type="button" class="btn btn-ghost" onclick="closeKApplyModal()">取消</button>
      <button type="button" class="btn btn-primary" id="kApplyConfirmBtn" onclick="confirmKApply()">✓ 确认应用</button>
    </div>
  </div>
</div>

<!-- 编辑弹窗（复用 mm_app.js）-->
<div class="edit-mask" id="editMask" onclick="if(event.target===this)closeEdit()">
  <div class="edit-box">
    <h3 id="editTitle">编辑</h3>
    <label id="editLabel"></label>
    <input id="editInput" onkeydown="if(event.key==='Enter'&&!document.getElementById('editTextarea').classList.contains('show'))saveEdit()">
    <textarea id="editTextarea" class="edit-textarea"></textarea>
    <div class="edit-btns">
      <button class="btn btn-ghost" onclick="closeEdit()">取消</button>
      <button class="btn btn-primary" id="editSaveBtn" onclick="saveEdit()">💾 保存</button>
    </div>
  </div>
</div>

<!-- mm_app.js 还需要这些隐藏占位元素，避免空指针 -->
<input type="hidden" id="depthDevBnTargetPct" value="30">
<div id="depthScanProgress" class="hide-pro"></div>
<div id="sidebarCount" class="hide-pro"></div>
<input type="hidden" id="cfgMmApi"><input type="hidden" id="cfgDepthUpstream"><input type="hidden" id="cfgExchangePriceList">
<div class="form-mask" id="strategyFormMask"><div class="form-panel"><h3 id="sfTitle"></h3><p class="form-hint" id="strategyFormHint"></p><div class="form-grid" id="strategyFormGrid"></div><div class="form-actions"><button type="button" class="btn btn-ghost" onclick="closeStrategyForm()">取消</button><button type="button" class="btn btn-primary" id="strategyFormSave" onclick="saveStrategyForm()">💾 保存全部</button></div></div></div>
<div class="form-mask" id="boxFormMask"><div class="form-panel"><h3 id="bfTitle"></h3><div class="form-grid" id="boxFormGrid"></div><div class="form-actions"><button type="button" class="btn btn-ghost" onclick="closeBoxForm()">取消</button><button type="button" class="btn btn-primary" id="boxFormSave" onclick="saveBoxForm()">💾 保存</button></div></div></div>

<div class="toast" id="toast"></div>

<script>
window.MM_CONFIG = {
  apiUrl: 'mm_api.php',
  depthUpstream: '',
  exchangePriceList: 'https://app.nn88zl.com/spot/read/debug/exchangePriceList',
  bnProxy: 'index.php?proxy=bn_depth&symbol=',
  uiVersion: <?php echo json_encode(MM_PRO_UI_VERSION, JSON_UNESCAPED_UNICODE); ?>
};
</script>
<?php
$mmJs = file_exists(__DIR__ . '/mm_app.js') ? '?v=' . filemtime(__DIR__ . '/mm_app.js') : '';
$proJs = file_exists(__DIR__ . '/mm_pro.js') ? '?v=' . filemtime(__DIR__ . '/mm_pro.js') : '';
?>
<script src="mm_app.js<?php echo $mmJs; ?>"></script>
<script src="mm_pro.js<?php echo $proJs; ?>"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
  if (typeof loadData === 'function') loadData();
});
</script>
</body>
</html>
