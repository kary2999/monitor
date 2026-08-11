<?php
/** 现货深度铺单配置 — 页面壳；JSON 接口 mm_api.php；前端逻辑 mm_app.js */
// 界面版本号：执行 ./install-hooks.sh（会 git config --local core.hooksPath .githooks）后，每次 commit 自动 +1；勿仅用全局 ~/.git-hooks，否则本仓库 pre-commit 不跑、版本不变。
// 亦可手工改 x.y.z 或运行 php tools/bump_mm_version.php
define('MM_UI_VERSION', '1.5.17');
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
<title>现货深度铺单配置</title>
<style>
:root{
  --bg:#e2e8f0;--bg2:#ffffff;--bg3:#f8fafc;--bg4:#f1f5f9;
  --text:#0f172a;--text2:#475569;--text3:#64748b;
  --border:#cbd5e1;--border2:#e2e8f0;
  --blue:#2563eb;--green:#059669;--yellow:#b45309;--red:#dc2626;--purple:#7c3aed;
  --green-bg:#d1fae5;--yellow-bg:#fef3c7;--red-bg:#fee2e2;--blue-bg:#dbeafe;
  --card-shadow:0 1px 3px rgba(15,23,42,.06),0 4px 14px rgba(15,23,42,.04);
}
*{box-sizing:border-box;margin:0;padding:0}
html,body{
  background:linear-gradient(165deg,#dbeafe 0%,#e0e7ef 22%,#eef2f7 55%,#e8edf4 100%);
  color:var(--text);
  font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',system-ui,sans-serif;
  font-size:13px;
  min-height:100vh
}

/* 顶部导航 */
.tab-nav{background:rgba(255,255,255,.92);backdrop-filter:blur(10px);border-bottom:1px solid var(--border);display:flex;overflow-x:auto;scrollbar-width:none;position:sticky;top:0;z-index:100;box-shadow:0 1px 0 rgba(255,255,255,.8) inset}
.tab-nav::-webkit-scrollbar{display:none}
.tab-nav a{flex-shrink:0;padding:14px 20px;font-size:14px;font-weight:600;color:var(--text2);text-decoration:none;border-bottom:2px solid transparent;transition:.15s;white-space:nowrap}
.tab-nav a.active{color:var(--blue);border-color:var(--blue)}
.tab-nav a:hover{color:var(--text)}

.page{max-width:1400px;margin:0 auto;padding:12px 12px 48px}

/* 主布局：左侧列表 + 右侧详情 */
.main-layout{display:flex;gap:16px;min-height:calc(100vh - 120px)}

/* 左侧策略列表 */
.sidebar{width:260px;flex-shrink:0;display:flex;flex-direction:column;background:var(--bg2);border:1px solid var(--border);border-radius:14px;overflow:hidden;box-shadow:var(--card-shadow)}
.sidebar-header{padding:12px;border-bottom:1px solid var(--border2)}
.sidebar-search{width:100%;background:var(--bg3);border:1px solid var(--border);border-radius:8px;padding:8px 10px;color:var(--text);font-size:12px;outline:none}
.sidebar-search:focus{border-color:var(--blue)}
.sidebar-search::placeholder{color:var(--text3)}
.sidebar-filters{display:flex;gap:4px;margin-top:8px}
.sf-btn{flex:1;padding:5px 0;border-radius:6px;font-size:11px;font-weight:600;text-align:center;cursor:pointer;border:1px solid var(--border);background:var(--bg4);color:var(--text3);transition:.15s}
.sf-btn:hover{color:var(--text)}
.sf-btn.active{border-color:var(--blue);color:var(--blue);background:var(--blue-bg)}
.sf-btn.sf-on.active{border-color:var(--green);color:var(--green);background:var(--green-bg)}
.sf-btn.sf-off.active{border-color:var(--red);color:var(--red);background:var(--red-bg)}
.sidebar-count{font-size:10px;color:var(--text3);padding:6px 12px;border-bottom:1px solid var(--border2)}
.sidebar-api-cfg{padding:8px 10px 10px;border-bottom:1px solid var(--border2);background:var(--bg4)}
.sac-title{font-size:10px;font-weight:800;color:var(--text2);margin-bottom:6px}
.sac-lbl{display:block;font-size:8px;font-weight:700;color:var(--text3);text-transform:uppercase;margin-top:5px;margin-bottom:2px}
.sac-inp{width:100%;font-size:10px;padding:4px 6px;border:1px solid var(--border);border-radius:5px;background:var(--bg2)}
.sac-hint{font-size:8px;color:var(--text3);margin:6px 0 4px;line-height:1.35}
.sac-hint code{font-size:8px;background:var(--bg3);padding:0 3px;border-radius:2px}
.sac-btn{width:100%;margin-top:6px;font-size:10px;padding:5px}

.sidebar-list{flex:1;overflow-y:auto;scrollbar-width:thin;scrollbar-color:var(--bg4) transparent}
.sidebar-list::-webkit-scrollbar{width:4px}
.sidebar-list::-webkit-scrollbar-thumb{background:var(--bg4);border-radius:2px}

.pid-item{display:flex;align-items:flex-start;gap:8px;padding:10px 12px;cursor:pointer;border-bottom:1px solid var(--border2);transition:.1s;font-size:12px}
.pid-item:hover{background:var(--bg4)}
.pid-item.active{background:var(--blue-bg);border-left:3px solid var(--blue)}
.pid-item.off{opacity:.5}
.pid-item .dot{width:7px;height:7px;border-radius:50%;flex-shrink:0;margin-top:4px}
.pid-item .dot.on{background:var(--green)}
.pid-item .dot.off{background:var(--red)}
.pid-item .item-info{flex:1;min-width:0;display:flex;flex-direction:column;gap:2px}
.pid-item .item-top{display:flex;align-items:baseline;justify-content:space-between;gap:8px;width:100%;min-width:0}
.pid-item .item-sym{font-weight:700;color:var(--text);flex:1;min-width:0;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.pid-item .item-meta{font-size:10px;color:var(--text3);margin-top:0;line-height:1.4;word-break:break-word;overflow-wrap:anywhere}
.pid-item .item-pid{font-size:10px;color:var(--text3);flex-shrink:0;font-variant-numeric:tabular-nums}
.pid-item .item-depth-line{margin-top:3px;width:100%;min-width:0}
.pid-item .depth-pct-badge{font-size:10px;font-weight:700;padding:2px 7px;border-radius:5px;display:inline-block;max-width:100%;box-sizing:border-box;line-height:1.35;word-break:break-word}
.depth-pct-bad{background:rgba(239,68,68,.12);color:var(--red);border:1px solid rgba(239,68,68,.22)}
.depth-pct-ok{background:rgba(34,197,94,.1);color:var(--green);border:1px solid rgba(34,197,94,.2)}
.depth-pct-unk{background:var(--bg4);color:var(--text3);border:1px solid var(--border2)}

/* 右侧详情 */
.detail-pane{flex:1;min-width:0}

/* 工具栏 */
.toolbar{display:flex;align-items:center;gap:8px;margin-bottom:8px;flex-wrap:wrap}
.toolbar-title{font-size:14px;font-weight:700;color:var(--text);flex:1}
.toolbar-version{margin-left:auto;display:flex;align-items:center;gap:8px;flex-wrap:wrap;font-size:12px;color:var(--text2)}
.toolbar-version code{background:var(--bg4);padding:2px 8px;border-radius:6px;font-size:12px;color:var(--text)}
.btn{padding:5px 12px;border-radius:6px;border:none;cursor:pointer;font-size:12px;font-weight:600;transition:.15s}
.btn-primary{background:var(--blue);color:#fff}.btn-primary:hover{background:#1d4ed8}
.btn-ghost{background:var(--bg2);border:1px solid var(--border);color:var(--text2)}.btn-ghost:hover{color:var(--text);background:var(--bg3)}

/* 移动端：侧栏变顶部 */
@media(max-width:768px){
  .main-layout{flex-direction:column}
  .sidebar{width:100%;max-height:200px}
  .sidebar-list{max-height:120px}
}

/* 策略信息头 */
.info-bar{background:var(--bg2);border:1px solid var(--border);border-radius:10px;padding:8px 12px;margin-bottom:8px;display:flex;align-items:center;gap:8px;flex-wrap:wrap;box-shadow:var(--card-shadow)}
.info-sym{font-size:16px;font-weight:800;color:var(--text)}
.info-sid{font-size:10px;color:var(--text3)}
.info-tag{padding:2px 8px;border-radius:5px;font-size:10px;font-weight:700}
.info-tag-on{background:var(--green-bg);color:var(--green)}
.info-tag-off{background:var(--red-bg);color:var(--red)}
.info-tag-hedge{background:var(--blue-bg);color:var(--blue)}
.info-tag-self{background:#ede9fe;color:var(--purple)}
.info-spacer{flex:1}
.info-switch{display:flex;align-items:center;gap:6px;font-size:12px;color:var(--text2)}

/* 策略参数（仪表盘式：徽章 + 快切 + 统一编辑） */
.params-card{background:var(--bg2);border:1px solid var(--border);border-radius:10px;margin-bottom:8px;overflow:hidden;box-shadow:var(--card-shadow)}
.params-toolbar{display:flex;flex-wrap:wrap;align-items:flex-start;justify-content:space-between;gap:8px 12px;padding:8px 10px;border-bottom:1px solid var(--border2);background:linear-gradient(180deg,#f8fafc,var(--bg2))}
.params-brand{flex:1;min-width:200px}
.params-title{display:block;font-size:11px;font-weight:800;color:var(--text);letter-spacing:.02em;margin-bottom:5px}
.metric-row{display:flex;flex-wrap:wrap;gap:5px}
.metric-badge{display:inline-flex;align-items:center;gap:5px;background:linear-gradient(180deg,#eff6ff,#e0f2fe);border:1px solid #bae6fd;border-radius:6px;padding:3px 8px;font-size:10px;box-shadow:0 1px 2px rgba(14,165,233,.08)}
.metric-badge .mb-k{color:#0369a1;font-weight:700;font-size:8px;letter-spacing:.05em;text-transform:uppercase}
.metric-badge .mb-v{color:#0c4a6e;font-weight:700;font-variant-numeric:tabular-nums;max-width:120px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;font-size:10px}
.params-quick-actions{display:flex;flex-wrap:wrap;align-items:center;gap:8px}
.quick-tog{display:inline-flex;align-items:center;gap:5px;background:var(--bg3);padding:4px 10px;border-radius:8px;border:1px solid var(--border2)}
.quick-lbl{font-size:10px;color:var(--text2);font-weight:700;white-space:nowrap}
.btn-pill{border-radius:999px;padding:5px 12px;font-size:11px;font-weight:700}
.params-foot{font-size:9px;color:var(--text3);padding:6px 10px 8px;margin:0;line-height:1.35;background:#f8fafc;border-top:1px solid var(--border2)}

/* Box 表格：紧凑行高与字号，减少一屏内滚动 */
.box-card{background:var(--bg2);border:1px solid var(--border);border-radius:10px;overflow:hidden;box-shadow:var(--card-shadow);margin-bottom:8px}
.box-title{font-size:10px;font-weight:800;color:var(--text);letter-spacing:.03em;text-transform:uppercase;padding:5px 10px 4px;display:flex;align-items:center;gap:6px;flex-wrap:wrap;border-bottom:1px solid var(--border2);background:linear-gradient(180deg,#f8fafc,var(--bg2))}
.box-title-row{display:flex;align-items:flex-start;justify-content:space-between;gap:10px;padding:6px 10px 5px;border-bottom:1px solid var(--border2);background:linear-gradient(180deg,#f8fafc,var(--bg2))}
.box-title-main{flex:1;min-width:0;display:flex;align-items:center;flex-wrap:wrap;gap:6px}
.box-title-label{font-size:10px;font-weight:800;color:var(--text);letter-spacing:.03em;text-transform:uppercase}
.sw-sm{width:30px;height:17px}
.sw-sm .sl:before{width:13px;height:13px}
.sw-sm input:checked+.sl:before{transform:translateX(13px)}
.btn-box-icon-refresh{flex-shrink:0;border:1px solid var(--border);background:var(--bg3);border-radius:10px;padding:6px 10px;font-size:15px;line-height:1;cursor:pointer;color:var(--text);transition:.12s}
.btn-box-icon-refresh:hover{background:var(--blue-bg);border-color:var(--blue)}
.box-toolbar{display:flex;align-items:center;flex-wrap:wrap;gap:6px;padding:4px 10px 5px;border-bottom:1px solid var(--border2);background:var(--bg2)}
.box-toolbar-compact .box-toolbar-hint{margin-left:0}
.box-toolbar-hint{font-size:9px;color:var(--text3);margin-left:auto;line-height:1.2}
.pid-depth-bad{background:rgba(239,68,68,.09)!important;border-left:3px solid var(--red)!important}
.pid-depth-ok{background:rgba(34,197,94,.07)!important;border-left:3px solid var(--green)!important}
.pid-depth-warn{background:rgba(180,83,9,.06)!important;border-left:3px solid var(--yellow)!important}
.depth-meta-bad{color:var(--red);font-weight:700}
.depth-meta-ok{color:var(--green);font-weight:600}
.depth-meta-muted{color:var(--text3)}
.sidebar-depth-scan{padding:8px 12px 10px;border-bottom:1px solid var(--border2);background:var(--bg4)}
.sidebar-depth-scan .sds-title{font-size:10px;font-weight:700;color:var(--text2);margin-bottom:6px}
.sidebar-depth-scan .sds-target-row{display:flex;align-items:center;gap:6px;margin-bottom:8px;flex-wrap:wrap}
.sidebar-depth-scan .sds-target-lbl{font-size:9px;color:var(--text3);flex:1;min-width:120px;line-height:1.3}
.sidebar-depth-scan .sds-target-inp{width:52px;padding:5px 6px;border:1px solid var(--border);border-radius:6px;background:var(--bg2);font-size:12px;font-variant-numeric:tabular-nums}
.sidebar-depth-scan .sds-target-unit{font-size:10px;color:var(--text3)}
.btn-depth-scan{width:100%;padding:8px 10px;border-radius:8px;border:1px solid var(--border);background:var(--bg3);color:var(--text);font-size:11px;cursor:pointer;transition:.12s}
.btn-depth-scan:hover:not(:disabled){background:var(--blue-bg);border-color:var(--blue)}
.btn-depth-scan:disabled{opacity:.55;cursor:not-allowed}
.depth-scan-prog{font-size:10px;color:var(--text3);margin-top:6px;text-align:center;min-height:14px}
.box-count{padding:1px 6px;border-radius:8px;font-size:9px;font-weight:700}
.box-count-sell{background:var(--red-bg);color:var(--red)}
.box-count-buy{background:var(--green-bg);color:var(--green)}

.box-tbl{width:100%;border-collapse:collapse;font-size:10px;line-height:1.25}
.box-tbl thead th{padding:3px 5px;text-align:left;font-size:8px;font-weight:800;letter-spacing:.02em;text-transform:uppercase;color:var(--text3);background:transparent;border-bottom:1px solid var(--border2);white-space:nowrap}
.box-tbl thead th .th-sub{display:block;font-size:7px;font-weight:600;text-transform:none;letter-spacing:0;color:var(--text3);margin-top:2px;line-height:1.2;white-space:normal}
.price-stack-cell{vertical-align:top;max-width:140px}
.price-stack-row{margin-bottom:3px}
.price-stack-real{padding-top:2px;border-top:1px dashed var(--border2)}
.price-stack-real .price-usd-range{font-size:9px}
.box-tbl tbody tr{transition:background .12s}
.box-tbl tbody tr:hover{background:#f8fafc}
.box-tbl tbody td{padding:3px 5px;font-variant-numeric:tabular-nums;border-bottom:1px solid #f1f5f9;vertical-align:middle}
.box-tbl tbody tr:last-child td{border-bottom:none}
.box-tbl .sw{width:30px;height:17px}
.box-tbl .sw .sl:before{width:13px;height:13px}
.box-tbl .sw input:checked+.sl:before{transform:translateX(13px)}
.dir-buy{color:var(--green);font-weight:700;font-size:10px}
.dir-sell{color:var(--red);font-weight:700;font-size:10px}
.editable{cursor:pointer;border-bottom:1px dashed var(--border);padding-bottom:0;display:inline;font-size:10px}
.editable:hover{color:var(--blue);border-color:var(--blue)}
.box-nf-cell{vertical-align:middle;padding:2px 4px!important}
.box-nf-row{display:flex;align-items:center;gap:5px;min-width:0;max-width:220px}
.box-nf-drag{flex-shrink:0;width:24px;height:24px;padding:0;border:1px dashed var(--border);border-radius:8px;background:var(--bg3);cursor:ew-resize;color:var(--text3);font-size:11px;line-height:1;touch-action:none;-webkit-user-select:none;user-select:none}
.box-nf-drag:hover,.box-nf-drag:focus{background:var(--blue-bg);border-color:var(--blue);color:var(--blue);outline:none}
.box-nf-val{flex:1;min-width:0;word-break:break-all}
.mm-nf-dragging{cursor:ew-resize!important}
tr.box-nf-row-active td{background:rgba(37,99,235,.07)!important}
.box-k-cell{vertical-align:top;padding:4px 5px!important;min-width:132px}
.box-k-wrap{display:flex;flex-direction:column;gap:4px}
.box-k-rec{font-size:9px;font-weight:700;color:var(--text2);line-height:1.25;cursor:help}
.box-k-row2{display:flex;align-items:center;flex-wrap:wrap;gap:3px}
.box-k-input{width:64px;padding:3px 5px;border:1px solid var(--border);border-radius:6px;background:var(--bg2);font-size:10px;font-variant-numeric:tabular-nums}
.btn-k-step{flex-shrink:0;min-width:22px;height:22px;padding:0 4px;border:1px solid var(--border);border-radius:6px;background:var(--bg3);font-size:12px;line-height:1;cursor:pointer;color:var(--text2)}
.btn-k-step:hover{background:var(--blue-bg);border-color:var(--blue);color:var(--blue)}
.btn-k-apply{font-size:9px;padding:3px 7px;border-radius:6px;border:1px solid var(--border);background:var(--bg3);cursor:pointer;color:var(--text2);font-weight:600}
.btn-k-apply:hover{background:var(--green-bg);border-color:var(--green);color:var(--green)}
.box-nf-drag-ico{opacity:.65;font-size:10px}
.k-step-select{padding:3px 6px;border:1px solid var(--border);border-radius:6px;background:var(--bg2);font-size:11px;color:var(--text);cursor:pointer}
.box-k-step-lbl{font-size:11px;color:var(--text2);display:inline-flex;align-items:center;gap:4px;font-weight:600}
.box-k-intent{font-size:8px;font-weight:700;padding:1px 5px;border-radius:4px;margin-top:2px;line-height:1.4;display:inline-block;white-space:nowrap}
.intent-critical{color:#dc2626;background:rgba(220,38,38,.1);border:1px solid rgba(220,38,38,.2)}
.intent-low{color:#b45309;background:rgba(180,83,9,.08);border:1px solid rgba(180,83,9,.15)}
.intent-ok{color:#059669;background:rgba(5,150,105,.08);border:1px solid rgba(5,150,105,.15)}
.intent-high{color:#2563eb;background:rgba(37,99,235,.08);border:1px solid rgba(37,99,235,.15)}
.intent-excess{color:#7c3aed;background:rgba(124,58,237,.08);border:1px solid rgba(124,58,237,.15)}
.box-tbl .btn-icon{padding:2px 5px;font-size:9px;border-radius:4px}

/* 开关 */
.sw{position:relative;width:36px;height:20px;display:inline-block;vertical-align:middle;cursor:pointer}
.sw input{opacity:0;width:0;height:0}
.sw .sl{position:absolute;inset:0;background:var(--border);border-radius:10px;transition:.3s}
.sw .sl:before{content:'';position:absolute;width:16px;height:16px;left:2px;top:2px;background:#fff;border-radius:50%;transition:.3s;box-shadow:0 1px 2px rgba(0,0,0,.12)}
.sw input:checked+.sl{background:var(--green)}
.sw input:checked+.sl:before{transform:translateX(16px)}

/* 编辑弹窗 */
.edit-mask{display:none;position:fixed;inset:0;background:rgba(15,23,42,.35);z-index:500;align-items:center;justify-content:center}
.edit-mask.open{display:flex}
.edit-box{background:var(--bg2);border:1px solid var(--border);border-radius:14px;padding:20px;width:380px;max-width:90vw;box-shadow:0 20px 50px rgba(15,23,42,.12)}
.edit-box h3{font-size:15px;font-weight:700;color:var(--text);margin-bottom:14px}
.edit-box label{display:block;font-size:11px;color:var(--text3);font-weight:600;letter-spacing:.3px;margin-bottom:4px}
.edit-box input,.edit-box textarea{width:100%;background:var(--bg3);border:1px solid var(--border);border-radius:8px;padding:8px 12px;color:var(--text);font-size:13px;margin-bottom:12px;outline:none;font-family:ui-monospace,monospace}
.edit-box textarea{min-height:140px;resize:vertical;display:none}
.edit-box textarea.show{display:block}
.edit-box input.hide{display:none}
.edit-box input:focus,.edit-box textarea:focus{border-color:var(--blue)}
.edit-btns{display:flex;gap:8px;justify-content:flex-end;margin-top:4px}

/* 表单弹窗（策略 / Box 整表编辑） */
.form-mask{display:none;position:fixed;inset:0;background:rgba(15,23,42,.35);z-index:520;align-items:center;justify-content:center;padding:16px;overflow-y:auto}
.form-mask.open{display:flex}
.form-panel{background:var(--bg2);border:1px solid var(--border);border-radius:14px;padding:18px 20px;width:100%;max-width:560px;max-height:90vh;overflow-y:auto;box-shadow:0 24px 64px rgba(15,23,42,.12)}
.form-panel h3{margin:0 0 14px;font-size:16px;font-weight:700;color:var(--text)}
.form-panel .form-hint{font-size:11px;color:var(--text3);margin-bottom:12px;line-height:1.5}
.form-grid{display:flex;flex-direction:column;gap:10px}
.form-row label{display:block;font-size:11px;color:var(--text3);font-weight:600;margin-bottom:3px}
.form-row input,.form-row select,.form-row textarea{width:100%;background:var(--bg3);border:1px solid var(--border);border-radius:8px;padding:7px 10px;color:var(--text);font-size:13px;outline:none;font-family:inherit}
.form-row textarea{min-height:72px;resize:vertical;font-family:ui-monospace,monospace;font-size:12px}
.form-row-range .range-pair{display:flex;align-items:center;gap:8px;width:100%}
.form-row-range .range-pair input{flex:1;min-width:0;font-variant-numeric:tabular-nums}
.form-row-range .range-sep{color:var(--text3);font-weight:800;flex-shrink:0;font-size:14px}
.form-range-foot{font-size:11px;color:var(--blue);margin:8px 0 0;font-weight:600;line-height:1.45}
.form-actions{display:flex;gap:8px;justify-content:flex-end;margin-top:16px;padding-top:12px;border-top:1px solid var(--border2)}
.card-actions{display:flex;align-items:center;gap:8px;margin-left:auto}
.btn-sm{padding:5px 12px;font-size:11px;border-radius:6px}
.btn-icon{background:transparent;border:1px solid var(--border);color:var(--text2);padding:4px 8px;border-radius:6px;cursor:pointer;font-size:12px}
.btn-icon:hover{color:var(--blue);border-color:var(--blue)}

/* 对标价 + 深度 */
.market-card{background:var(--bg2);border:1px solid var(--border);border-radius:10px;margin-bottom:8px;overflow:hidden;box-shadow:var(--card-shadow)}
.market-head{display:flex;align-items:center;gap:8px;flex-wrap:wrap;padding:6px 10px;border-bottom:1px solid var(--border2)}
.market-head h4{font-size:11px;font-weight:700;color:var(--text3);letter-spacing:.3px;text-transform:uppercase;margin:0}
.ep-table{width:100%;font-size:12px;border-collapse:collapse}
.ep-table th,.ep-table td{padding:6px 10px;text-align:left;border-bottom:1px solid var(--border2)}
.ep-table th{color:var(--text3);font-size:10px;text-transform:uppercase}
.ep-mid{font-weight:800;color:var(--blue);font-variant-numeric:tabular-nums}
.pct-hint{font-size:11px;color:var(--text3);margin-top:6px;line-height:1.5}
.ep-compact{padding:6px 10px 8px;font-size:10px}
.ep-line1{display:flex;flex-wrap:wrap;align-items:center;gap:6px 10px;margin-bottom:5px}
.ep-line1 code{font-size:9px;background:var(--bg3);padding:1px 4px;border-radius:3px}
.ep-chips{display:flex;flex-wrap:wrap;gap:4px}
.ep-chip{display:inline-flex;align-items:center;gap:3px;background:var(--bg3);border:1px solid var(--border2);border-radius:5px;padding:2px 6px;font-size:9px;font-weight:600}
.ep-chip .ep-a{color:var(--red);font-variant-numeric:tabular-nums}
.ep-chip .ep-b{color:var(--green);font-variant-numeric:tabular-nums}
.trust-ticks-cell{vertical-align:top;line-height:1.2}
.trust-ticks-cell .ticks-n{display:block;font-size:8px;color:var(--purple);font-weight:800;margin-top:1px;font-variant-numeric:tabular-nums}
.price-real-note{font-size:8px;color:var(--text3);margin-top:2px;font-weight:500;line-height:1.2}

.depth-overview{padding:10px;border-bottom:1px solid var(--border2)}
.depth-overview-grid{display:grid;grid-template-columns:1fr 1fr 1fr;gap:8px}
@media(max-width:700px){.depth-overview-grid{grid-template-columns:1fr}}
.depth-ov-col{background:var(--bg3);border:1px solid var(--border2);border-radius:8px;padding:10px 12px;text-align:center;transition:border-color .15s}
.depth-ov-tgt{border-left:3px solid var(--green)}
.depth-ov-our{border-left:3px solid var(--blue)}
.depth-ov-bn{border-left:3px solid var(--yellow)}
.depth-ov-title{font-size:10px;font-weight:800;color:var(--text2);margin-bottom:6px;letter-spacing:.02em}
.depth-ov-buy{font-size:13px;font-weight:700;color:var(--green);margin-bottom:3px;font-variant-numeric:tabular-nums}
.depth-ov-sell{font-size:13px;font-weight:700;color:var(--red);font-variant-numeric:tabular-nums}
.depth-ov-pct{font-size:9px;color:var(--text3);margin-top:5px;font-weight:600}
.depth-legend{font-size:8px;color:var(--text3);margin-top:3px}
.depth-legend-compact{font-size:8px;line-height:1.35}
.depth-meta-bar{display:flex;flex-wrap:wrap;gap:10px 16px;padding:6px 10px;background:var(--bg3);border-top:1px solid var(--border2);font-size:10px;line-height:1.45;color:var(--text2);align-items:center}
.depth-meta-seg{display:inline-flex;align-items:center;gap:3px;flex-wrap:wrap}
.depth-meta-seg b{color:var(--text);font-weight:700}
.depth-meta-dim{color:var(--text3);font-size:9px}
.depth-ratio-brk{flex:1;min-width:160px;font-size:10px;line-height:1.4}
.depth-help-ico{cursor:help;color:var(--blue);font-weight:800;font-size:11px;vertical-align:middle}
.depth-cov-lbl{font-weight:700;color:var(--text2);font-size:10px}
.depth-tabs-bar{display:flex;flex-wrap:wrap;gap:4px;padding:6px 10px 0;border-bottom:1px solid var(--border2);background:var(--bg2)}
.depth-tab{background:var(--bg3);border:1px solid var(--border2);color:var(--text2);font-size:10px;font-weight:600;padding:5px 10px;border-radius:6px 6px 0 0;cursor:pointer;margin-bottom:-1px}
.depth-tab:hover{color:var(--text);border-color:var(--border)}
.depth-tab.active{background:var(--bg2);color:var(--blue);border-bottom-color:var(--bg2);z-index:1;position:relative}
.depth-tab-body{min-height:140px}
.depth-tab-pane{display:none;padding:0}
.depth-tab-pane.active{display:block}
.depth-coverage-hint{font-size:9px;color:var(--text3);padding:8px 10px 4px;line-height:1.45}
.depth-coverage-list{padding:4px 10px 10px;display:flex;flex-direction:column;gap:6px}
.cov-row{display:grid;grid-template-columns:44px 1fr auto auto;align-items:center;gap:8px;padding:8px 10px;background:var(--bg3);border:1px solid var(--border2);border-radius:8px;box-shadow:0 1px 2px rgba(15,23,42,.04)}
.cov-row.cov-row-active{outline:1px solid var(--blue);outline-offset:0}
.cov-lab{font-size:12px;font-weight:800;color:var(--text)}
.cov-bar-wrap{position:relative;height:22px;background:linear-gradient(180deg,#fef3c7,#fde68a);border-radius:6px;overflow:hidden;border:1px solid rgba(180,83,9,.15)}
.cov-bar-fill{position:absolute;left:0;top:0;bottom:0;background:linear-gradient(180deg,#fdba74,#fb923c);border-radius:0 4px 4px 0;min-width:2px;transition:width .25s}
.cov-bar-marker{position:absolute;top:-2px;bottom:-2px;width:2px;background:rgba(30,64,175,.85);transform:translateX(-1px);pointer-events:none;z-index:2;box-shadow:0 0 4px rgba(30,64,175,.4)}
.cov-pct-main{font-size:13px;font-weight:800;color:var(--red);font-variant-numeric:tabular-nums;min-width:48px;text-align:right}
.cov-bs{font-size:10px;color:var(--text2);font-variant-numeric:tabular-nums;white-space:nowrap}
.cov-badge-row{display:flex;flex-wrap:wrap;gap:4px;justify-content:flex-end}
.cov-badge{font-size:9px;font-weight:700;background:rgba(59,130,246,.15);color:var(--blue);padding:2px 8px;border-radius:999px;border:1px solid rgba(59,130,246,.25)}
.depth-our-chart-wrap{padding:8px 10px;background:var(--bg3);border-top:1px solid var(--border2)}
.depth-compare-curve-bar{display:flex;flex-wrap:wrap;align-items:center;gap:8px 12px;padding:8px 10px;background:var(--bg4);border-bottom:1px solid var(--border2);font-size:11px}
.depth-compare-curve-bar label{display:flex;align-items:center;gap:6px;flex-wrap:wrap;color:var(--text2)}
.depth-compare-curve-bar input[type=number]{width:130px;padding:5px 8px;border:1px solid var(--border);border-radius:6px;background:var(--bg2);font-size:12px}
.depth-compare-curve-hint{font-size:9px;color:var(--text3);max-width:220px;line-height:1.35}
#depthCompareCanvas{display:block;width:100%;max-width:100%;height:auto;border-radius:8px;background:var(--bg2);border:1px solid var(--border2)}
.depth-our-foot{display:flex;flex-direction:column;align-items:flex-start;gap:6px;padding:8px 10px;font-size:10px;font-variant-numeric:tabular-nums;border-top:1px solid var(--border2);background:var(--bg4)}
.depth-our-foot .dof-row1{display:flex;flex-wrap:wrap;gap:10px 14px;align-items:center}
.depth-our-foot .dof-row2{display:flex;flex-wrap:wrap;gap:8px 12px;align-items:center}
.depth-our-foot .dof-pvuv{color:var(--text2);font-weight:600}
.depth-bn-foot{padding:6px 10px 8px;font-size:10px;border-top:1px solid var(--border2);background:var(--bg3);color:var(--text2)}
.depth-bn-foot .dof-bn-tag{font-weight:800;color:var(--yellow);margin-right:6px}
.depth-our-foot .dof-ap{color:var(--red);font-weight:700}
.depth-our-foot .dof-bp{color:var(--green);font-weight:700}
.depth-our-foot .dof-mp{color:var(--blue);font-weight:700}
.depth-our-tooltip{position:fixed;z-index:800;display:none;pointer-events:none;background:#fef9c3;border:1px solid #ca8a04;color:#422006;padding:6px 10px;border-radius:6px;font-size:10px;line-height:1.5;box-shadow:0 8px 24px rgba(0,0,0,.12);max-width:280px}
.ratio-row{display:flex;align-items:center;gap:8px;flex-wrap:wrap;padding:5px 10px;background:var(--bg4);border-top:1px solid var(--border2);font-size:10px}
.ratio-row label{font-size:12px;color:var(--text2)}
.ratio-row input[type=range]{width:160px;accent-color:var(--blue)}
.ratio-val{font-weight:800;font-variant-numeric:tabular-nums;color:var(--yellow)}
.depth-goal-row{align-items:center}
.depth-opt-warn{color:var(--red);font-weight:700}
.btn-icon-only{min-width:32px;padding:4px 8px;font-size:14px;line-height:1}
.box-tbl .ticks-inline{font-size:9px;color:var(--purple);font-weight:700;margin-left:4px;font-variant-numeric:tabular-nums}
.box-tbl .box-depth-hit{display:inline-block;margin-left:6px;margin-top:2px;padding:1px 5px;border-radius:4px;font-size:8px;font-weight:800;color:var(--text2);background:var(--bg3);border:1px solid var(--border2);vertical-align:middle;white-space:nowrap}
.box-tbl .box-depth-hit-warn{color:var(--red);background:rgba(239,68,68,.08);border-color:rgba(239,68,68,.22)}
.box-tbl .box-depth-hit-ok{color:var(--green);background:rgba(34,197,94,.08);border-color:rgba(34,197,94,.18)}
.kapply-panel{max-width:880px;width:96vw}
.kapply-body{max-height:65vh;overflow:auto;font-size:12px}
.kapply-summary{display:flex;flex-wrap:wrap;gap:14px;padding:10px 12px;background:var(--bg3);border-radius:6px;margin-bottom:10px;font-size:12px}
.kapply-summary b{font-variant-numeric:tabular-nums;font-weight:800}
.kapply-summary .kapply-sm-item{display:flex;flex-direction:column;gap:2px;min-width:120px}
.kapply-summary .kapply-sm-lbl{font-size:10px;color:var(--text3);font-weight:700;letter-spacing:.04em}
.kapply-pred{padding:8px 12px;background:rgba(59,130,246,.06);border:1px solid rgba(59,130,246,.18);border-radius:6px;margin-bottom:10px;font-size:12px;line-height:1.6}
.kapply-pred .kp-row{display:flex;gap:14px;flex-wrap:wrap}
.kapply-pred .kp-arrow{color:var(--text3);margin:0 4px}
.kapply-pred .kp-good{color:var(--green);font-weight:800}
.kapply-pred .kp-warn{color:var(--orange,#f59e0b);font-weight:800}
.kapply-pred .kp-bad{color:var(--red);font-weight:800}
.kapply-tbl{width:100%;border-collapse:collapse;font-size:11px;font-variant-numeric:tabular-nums}
.kapply-tbl th,.kapply-tbl td{padding:5px 7px;border-bottom:1px solid var(--border2);text-align:right;white-space:nowrap}
.kapply-tbl th{background:var(--bg3);color:var(--text2);font-weight:700;font-size:10px;text-align:right;position:sticky;top:0;z-index:1}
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
.kapply-empty{padding:20px;text-align:center;color:var(--text3)}
.box-depth-dist{min-width:100px;padding:3px 6px!important;vertical-align:middle}
.depth-dist-wrap{position:relative;height:16px;background:var(--bg3);border-radius:3px;overflow:hidden}
.depth-dist-bar{position:absolute;left:0;top:0;height:100%;border-radius:3px;opacity:.25;transition:width .3s}
.depth-dist-lbl{position:relative;z-index:1;font-size:10px;font-weight:700;line-height:16px;padding:0 4px;white-space:nowrap}
.depth-dist-cnt{display:block;font-size:9px;color:var(--text3);margin-top:1px;white-space:nowrap}
.depth-dist-placeholder{color:var(--text3);font-size:10px}
.ws-dot{display:inline-block;width:8px;height:8px;border-radius:50%;background:var(--text3);margin-left:6px;vertical-align:middle}
.ws-dot.on{background:var(--green);box-shadow:0 0 6px var(--green)}
.ws-dot.err{background:var(--red)}

.knock-json{font-size:10px;font-family:ui-monospace,monospace;background:var(--bg3);padding:6px 8px;border-radius:6px;max-height:72px;overflow:auto;white-space:pre-wrap;word-break:break-all;cursor:pointer;border:1px dashed var(--border)}
.price-float-cell{vertical-align:top;max-width:118px;white-space:normal!important;font-size:10px;line-height:1.2}
.price-usd-cell{vertical-align:top;font-size:10px;line-height:1.2;max-width:160px}
.price-usd-range{color:var(--blue);font-weight:800;font-variant-numeric:tabular-nums;font-size:10px}
.th-help{cursor:help;border-bottom:1px dotted var(--text3)}
.knock-json:hover{border-color:var(--blue)}

.loading{display:flex;align-items:center;justify-content:center;padding:60px;gap:10px;color:var(--text3)}
.spinner{width:18px;height:18px;border:2px solid var(--border);border-top-color:var(--blue);border-radius:50%;animation:spin .8s linear infinite}
@keyframes spin{to{transform:rotate(360deg)}}
.toast{position:fixed;top:64px;left:50%;transform:translateX(-50%) translateY(-20px);background:#1e293b;color:#f8fafc;padding:8px 18px;border-radius:20px;font-size:13px;opacity:0;transition:.25s;z-index:600;pointer-events:none;box-shadow:0 8px 24px rgba(15,23,42,.2)}
.toast.show{opacity:1;transform:translateX(-50%) translateY(0)}
.empty{text-align:center;padding:60px 20px;color:var(--text3);font-size:15px}
@media(max-width:700px){.box-toolbar-hint{width:100%;margin-left:0;margin-top:4px}}
</style>
</head>
<body>

<?php render_panel_tabs('mm', $aclPerm); ?>

<div class="page">
  <div class="toolbar">
    <span class="toolbar-title">⚙️ 现货深度铺单配置</span>
    <button class="btn btn-primary" onclick="loadData()">🔄 刷新数据</button>
    <div class="toolbar-version" title="前端界面版本，用于确认部署与逻辑是否已更新">
      <span>version <code id="mmUiVersionCode"><?php echo htmlspecialchars(MM_UI_VERSION, ENT_QUOTES, 'UTF-8'); ?></code></span>
      <button type="button" class="btn btn-ghost" id="mmCopyVersionBtn" onclick="copyMmUiVersion(event)">提交版本</button>
    </div>
  </div>

  <div class="main-layout">
    <!-- 左侧策略列表 -->
    <div class="sidebar">
      <div class="sidebar-header">
        <input class="sidebar-search" id="searchInput" type="search" placeholder="🔎 搜索交易对 / PID..." oninput="renderList()" autocomplete="off">
        <div class="sidebar-filters">
          <div class="sf-btn active" id="sfAll" onclick="setFilter('all')">全部</div>
          <div class="sf-btn sf-on" id="sfOn" onclick="setFilter('on')">运行中</div>
          <div class="sf-btn sf-off" id="sfOff" onclick="setFilter('off')">已关闭</div>
        </div>
        <div class="sidebar-depth-scan">
          <div class="sds-title">深度偏离（仅手动 · 对标 Binance）</div>
          <div class="sds-target-row">
            <label class="sds-target-lbl" for="depthDevBnTargetPct" title="±10% 价格带内，Axon 累计深度相对币安的目标占比；检测时与此比较，偏差超过 10 个百分点标红">对标币安目标</label>
            <input type="number" id="depthDevBnTargetPct" class="sds-target-inp" min="0" max="100" step="1" value="30" inputmode="numeric" oninput="onDepthDevBnTargetInput()" title="例如 30 表示希望 Axon 深度达到币安同带的约 30%">
            <span class="sds-target-unit">%</span>
          </div>
          <button type="button" class="btn-depth-scan" id="btnDepthDeviationScan" onclick="runManualDepthDeviationScan()" title="顺序请求每条策略 depth；列表展示「对币安」实际占比 %，与上方目标相差 &gt;10 个百分点则标红">±10% 价带 · 一键检测全部</button>
          <div class="depth-scan-prog" id="depthScanProgress"></div>
        </div>
      </div>
      <div class="sidebar-count" id="sidebarCount">加载中...</div>
      <div class="sidebar-api-cfg">
        <div class="sac-title">外部接口（本地保存，换环境可改）</div>
        <label class="sac-lbl">mm_api.php</label>
        <input type="text" id="cfgMmApi" class="sac-inp" placeholder="mm_api.php" autocomplete="off">
        <label class="sac-lbl">Axon depth 上游（服务端中转目标）</label>
        <input type="text" id="cfgDepthUpstream" class="sac-inp" placeholder="https://…/spot/read/debug/depth" autocomplete="off">
        <label class="sac-lbl">exchangePriceList（完整 URL，经 mm_api 中转）</label>
        <input type="text" id="cfgExchangePriceList" class="sac-inp" placeholder="https://…/spot/read/debug/exchangePriceList" autocomplete="off">
        <p class="sac-hint"><strong>说明：</strong><code>mm_api.php</code> 负责本页 POST、<strong>Axon depth</strong>（<code>?proxy=depth&amp;symbol_id=</code>）与 <strong>exchangePriceList</strong>（每次刷新对标由服务端按输入框 URL 中转拉取）。<strong>Axon depth 上游</strong>须点「保存并应用」写入服务端（默认 <code>data/mm_endpoints.json</code>，无写权限时设环境变量 <code>MM_ENDPOINTS_FILE</code>）后 depth 代理才生效（<code>MM_DEPTH_UPSTREAM</code> 环境变量仍优先）。Binance 深度走同源 PHP 代理（<code>index.php?proxy=bn_depth</code>），limit=5000。</p>
        <button type="button" class="btn btn-ghost sac-btn" onclick="saveMmEndpointConfig()">保存并应用</button>
      </div>
      <div class="sidebar-list" id="sidebarList">
        <div class="loading"><div class="spinner"></div></div>
      </div>
    </div>

    <!-- 右侧详情 -->
    <div class="detail-pane" id="detail">
      <div class="loading"><div class="spinner"></div>加载中...</div>
    </div>
  </div>
</div>

<div class="edit-mask" id="editMask" onclick="if(event.target===this)closeEdit()">
  <div class="edit-box" style="max-width:520px">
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
<div class="form-mask" id="strategyFormMask" onclick="if(event.target===this)closeStrategyForm()">
  <div class="form-panel" onclick="event.stopPropagation()">
    <h3 id="sfTitle">编辑策略参数</h3>
    <p class="form-hint" id="strategyFormHint"></p>
    <div class="form-grid" id="strategyFormGrid"></div>
    <div class="form-actions">
      <button type="button" class="btn btn-ghost" onclick="closeStrategyForm()">取消</button>
      <button type="button" class="btn btn-primary" id="strategyFormSave" onclick="saveStrategyForm()">💾 保存全部</button>
    </div>
  </div>
</div>

<div class="form-mask" id="boxFormMask" onclick="if(event.target===this)closeBoxForm()">
  <div class="form-panel" onclick="event.stopPropagation()">
    <h3 id="bfTitle">编辑 Box</h3>
    <div class="form-grid" id="boxFormGrid"></div>
    <div class="form-actions">
      <button type="button" class="btn btn-ghost" onclick="closeBoxForm()">取消</button>
      <button type="button" class="btn btn-primary" id="boxFormSave" onclick="saveBoxForm()">💾 保存</button>
    </div>
  </div>
</div>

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

<div class="toast" id="toast"></div>

<script>
window.MM_CONFIG = {
  apiUrl: 'mm_api.php',
  depthUpstream: '',
  exchangePriceList: 'https://app.nn88zl.com/spot/read/debug/exchangePriceList',
  bnProxy: 'index.php?proxy=bn_depth&symbol=',
  uiVersion: <?php echo json_encode(MM_UI_VERSION, JSON_UNESCAPED_UNICODE); ?>
};
</script>
<?php
// 避免浏览器长期缓存旧 mm_app.js（无参数时更新界面不生效）
$_mmAppMtime = @filemtime(__DIR__ . '/mm_app.js');
$_mmAppQ = ($_mmAppMtime !== false) ? '?v=' . (string)(int)$_mmAppMtime : '?v=' . rawurlencode(MM_UI_VERSION);
?>
<script src="mm_app.js<?php echo $_mmAppQ; ?>" defer></script>
</body>
</html>
