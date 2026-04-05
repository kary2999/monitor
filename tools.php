<?php
// ===================== 访问控制（纯 IP 白名单）=====================
require_once __DIR__ . '/acl_check.php';
session_start();

$aclPerm = checkIpPermission();

// 未授权或访客 -> 重定向到引导页
if (!$aclPerm['allowed'] || $aclPerm['role'] === 'guest') {
    header('Location: /monitor/welcome.html'); exit;
}

$tools = [
  'debug'     => ['现货查问题', '🔍', 'tools/debug.php'],
  'price'     => ['价格面板',   '💹', 'tools/price.php'],
  'depth'     => ['深度观察',   '🔭', 'tools/depth.php'],
  'ws'        => ['WebSocket',  '🔌', 'tools/ws.php'],
  'translate' => ['多语言翻译', '🌐', 'tools/translate.php'],
  'devtools'  => ['开发者工具', '⚙️',  'tools/devtools.php'],
  'sku'       => ['金融卡SKU',  '💳', 'sku-export.html'],
];

// 每个工具的骨架屏 HTML
$skeletons = [
  'debug' => '
    <div class="sk-section">
      <div class="sk-bar"><div class="sk-block" style="width:120px;height:28px"></div><div class="sk-block" style="width:200px;height:28px"></div><div class="sk-block" style="width:80px;height:28px"></div></div>
      <div class="sk-bar mt8"><div class="sk-block w100" style="height:1px;opacity:.3"></div></div>
      <div class="sk-bar mt12"><div class="sk-block" style="width:80px;height:13px"></div></div>
      <div class="sk-block mt6 w100" style="height:48px;border-radius:10px"></div>
      <div class="sk-bar mt12"><div class="sk-block" style="width:80px;height:13px"></div></div>
      <div class="sk-block mt6 w100" style="height:48px;border-radius:10px"></div>
      <div class="sk-bar mt12"><div class="sk-block" style="width:100px;height:32px;border-radius:8px"></div></div>
    </div>
    <div class="sk-section mt12">
      <div class="sk-bar"><div class="sk-block" style="width:120px;height:28px"></div><div class="sk-block" style="width:200px;height:28px"></div><div class="sk-block" style="width:80px;height:28px"></div></div>
      <div class="sk-block mt12 w100" style="height:48px;border-radius:10px"></div>
      <div class="sk-bar mt12"><div class="sk-block" style="width:100px;height:32px;border-radius:8px"></div></div>
    </div>',

  'price' => '
    <div class="sk-section">
      <div class="sk-bar"><div class="sk-block" style="width:80px;height:28px"></div><div class="sk-block" style="width:160px;height:28px"></div><div class="sk-block" style="width:200px;height:28px"></div></div>
      <div class="sk-block mt12 w100" style="height:1px;opacity:.3"></div>
    </div>
    <div class="sk-section mt10">
      <div class="sk-bar"><div class="sk-block" style="width:180px;height:20px"></div><div class="sk-block" style="width:60px;height:20px"></div></div>
      <div class="sk-grid mt10">
        ' . implode('', array_fill(0, 8, '<div class="sk-card"><div class="sk-block" style="height:16px;width:80%"></div><div class="sk-block mt6" style="height:22px;width:60%"></div><div class="sk-block mt4" style="height:22px;width:60%"></div><div class="sk-block mt4" style="height:10px;width:40%"></div></div>')) . '
      </div>
    </div>
    <div class="sk-section mt10">
      <div class="sk-bar"><div class="sk-block" style="width:180px;height:20px"></div></div>
      <div class="sk-grid mt10">
        ' . implode('', array_fill(0, 6, '<div class="sk-card"><div class="sk-block" style="height:14px;width:70%"></div>' . implode('', array_fill(0, 3, '<div class="sk-bar mt6"><div class="sk-block" style="width:50px;height:12px"></div><div class="sk-block" style="width:70px;height:12px"></div></div>')) . '</div>')) . '
      </div>
    </div>',

  'depth' => '
    <div class="sk-section">
      <div class="sk-bar"><div class="sk-block" style="width:160px;height:28px"></div><div class="sk-block" style="width:110px;height:28px"></div><div class="sk-block" style="width:55px;height:28px"></div><div class="sk-block" style="width:80px;height:28px"></div><div class="sk-block" style="width:80px;height:28px"></div></div>
    </div>
    <div class="sk-block mt10 w100" style="height:50px;border-radius:10px"></div>
    <div class="sk-bar mt10">
      ' . implode('', array_fill(0, 5, '<div class="sk-block" style="width:140px;height:28px;border-radius:8px"></div>')) . '
    </div>
    <div class="sk-block mt10 w100" style="height:320px;border-radius:10px"></div>
    <div class="sk-grid2 mt10">
      <div class="sk-block" style="height:320px;border-radius:10px"></div>
      <div class="sk-block" style="height:320px;border-radius:10px"></div>
    </div>',

  'ws' => '
    <div class="sk-section">
      <div class="sk-bar"><div class="sk-block" style="width:100px;height:13px"></div></div>
      <div class="sk-block mt6 w100" style="height:38px;border-radius:8px"></div>
      <div class="sk-bar mt8"><div class="sk-block" style="width:80px;height:28px;border-radius:8px"></div><div class="sk-block" style="width:80px;height:28px;border-radius:8px"></div></div>
    </div>
    <div class="sk-block mt10 w100" style="height:420px;border-radius:10px"></div>
    <div class="sk-section mt10">
      <div class="sk-bar"><div class="sk-block" style="width:100px;height:13px"></div></div>
      <div class="sk-block mt6 w100" style="height:80px;border-radius:8px"></div>
      <div class="sk-bar mt8">
        ' . implode('', array_fill(0, 4, '<div class="sk-block" style="width:90px;height:26px;border-radius:8px"></div>')) . '
      </div>
    </div>',

  'devtools'  => '
    <div style="display:flex;gap:10px">
      <div style="width:130px;flex-shrink:0"><div class="sk-block w100" style="height:100%;min-height:300px;border-radius:8px"></div></div>
      <div style="flex:1">
        <div class="sk-block" style="height:22px;width:180px"></div>
        <div class="sk-block mt10 w100" style="height:120px;border-radius:8px"></div>
        <div class="sk-bar mt8">'.implode('',array_fill(0,4,'<div class="sk-block" style="width:70px;height:28px;border-radius:8px"></div>')).'</div>
        <div class="sk-block mt10 w100" style="height:60px;border-radius:8px"></div>
      </div>
    </div>',
  'translate' => '
    <div class="sk-section">
      <div class="sk-bar"><div class="sk-block" style="width:120px;height:28px"></div><div class="sk-block" style="width:80px;height:28px;border-radius:8px"></div></div>
      <div class="sk-block mt10 w100" style="height:80px;border-radius:8px"></div>
      <div class="sk-bar mt8">
        ' . implode('', array_fill(0, 3, '<div class="sk-block" style="width:80px;height:26px;border-radius:8px"></div>')) . '
      </div>
    </div>
    <div class="sk-block mt10 w100" style="height:1px;opacity:.3"></div>
    <div class="sk-lang-grid mt10">
      ' . implode('', array_fill(0, 18, '<div class="sk-card"><div class="sk-block" style="height:13px;width:60%"></div>' . implode('', array_fill(0, 2, '<div class="sk-block mt5" style="height:16px;width:90%"></div>')) . '</div>')) . '
    </div>',

  'sku' => '
    <div class="sk-section">
      <div class="sk-bar"><div class="sk-block" style="width:120px;height:28px"></div><div class="sk-block" style="width:150px;height:28px"></div><div class="sk-block" style="width:80px;height:28px;border-radius:8px"></div><div class="sk-block" style="width:120px;height:28px;border-radius:8px"></div></div>
    </div>
    <div class="sk-block mt10 w100" style="height:400px;border-radius:10px"></div>',
];
?>
<!DOCTYPE html>
<html lang="zh" data-theme="dark">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>工具箱 - 铺单监控</title>
<style>
:root{
  --bg:#0d1117;--bg2:#161b22;--bg3:#21262d;--bg4:#30363d;
  --text:#c9d1d9;--text2:#8b949e;--text3:#6e7681;
  --border:#30363d;--border2:#21262d;
  --green:#3fb950;--yellow:#e3b341;--red:#f85149;--blue:#58a6ff;
  --green-bg:#0d2a0d;--yellow-bg:#2d2200;--red-bg:#3d1c1c;--blue-bg:#0c1e36;
  --topbar-h:48px;--sidebar-w:190px;
  --sk:#21262d;--sk2:#30363d;
}
[data-theme=light]{
  --bg:#f6f8fa;--bg2:#ffffff;--bg3:#f0f2f5;--bg4:#d0d7de;
  --text:#1f2328;--text2:#57606a;--text3:#8c959f;
  --border:#d0d7de;--border2:#e6eaef;
  --green:#1a7f37;--yellow:#9a6700;--red:#cf222e;--blue:#0969da;
  --green-bg:#dafbe1;--yellow-bg:#fff8c5;--red-bg:#ffebe9;--blue-bg:#ddf4ff;
  --sk:#e6eaef;--sk2:#d0d7de;
}
*{box-sizing:border-box;margin:0;padding:0}
html,body{height:100%;background:var(--bg);color:var(--text);
  font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',system-ui,sans-serif;font-size:14px;overflow:hidden}

/* ── Topbar ── */
.topbar{position:fixed;top:0;left:0;right:0;height:var(--topbar-h);z-index:200;
  background:var(--bg2);border-bottom:1px solid var(--border);
  display:flex;align-items:center;gap:8px;padding:0 12px}
.topbar-logo{font-size:16px;font-weight:800;flex-shrink:0}
.tab-nav-top{display:flex;gap:2px;overflow-x:auto;scrollbar-width:none;flex:1}
.tab-nav-top::-webkit-scrollbar{display:none}
.tab-nav-top a{flex-shrink:0;padding:6px 14px;border-radius:7px;font-size:13px;font-weight:600;
  color:var(--text2);text-decoration:none;border:1px solid transparent;transition:.15s;white-space:nowrap}
.tab-nav-top a:hover{color:var(--text);background:var(--bg3)}
.tab-nav-top a.active{color:var(--blue);background:var(--blue-bg);border-color:rgba(88,166,255,.3)}
.btn-icon{width:32px;height:32px;border-radius:7px;border:1px solid var(--border);background:var(--bg3);
  color:var(--text);display:flex;align-items:center;justify-content:center;cursor:pointer;font-size:15px;transition:.15s;flex-shrink:0}
.btn-icon:hover{background:var(--bg4)}

/* ── Layout ── */
.layout{display:flex;height:calc(100vh - var(--topbar-h));margin-top:var(--topbar-h)}
.sidebar{width:var(--sidebar-w);flex-shrink:0;background:var(--bg2);border-right:1px solid var(--border);
  overflow-y:auto;scrollbar-width:thin;padding:8px 0}
.sidebar-section{padding:8px 12px 3px;font-size:10px;font-weight:700;color:var(--text3);
  text-transform:uppercase;letter-spacing:.5px}
.sidebar-item{display:flex;align-items:center;gap:8px;padding:8px 14px;font-size:13px;font-weight:500;
  color:var(--text2);cursor:pointer;border-left:3px solid transparent;transition:.1s;user-select:none}
.sidebar-item:hover{background:var(--bg3);color:var(--text)}
.sidebar-item.active{background:var(--blue-bg);color:var(--blue);border-left-color:var(--blue)}
.sidebar-icon{width:18px;text-align:center;font-size:15px}
.content{flex:1;overflow:hidden;position:relative}
.content iframe{position:absolute;inset:0;width:100%;height:100%;border:none;background:var(--bg)}

/* ── 骨架屏 overlay ── */
.loading-overlay{
  position:absolute;inset:0;z-index:10;background:var(--bg);
  overflow-y:auto;padding:14px 16px;
  opacity:1;transition:opacity .2s;pointer-events:none;
}
.loading-overlay.hidden{opacity:0}

/* ── 骨架元素 ── */
@keyframes sk-shimmer{
  0%  { background-position: -600px 0 }
  100%{ background-position:  600px 0 }
}
.sk-block{
  background:linear-gradient(90deg, var(--sk) 25%, var(--sk2) 50%, var(--sk) 75%);
  background-size:1200px 100%;
  animation:sk-shimmer 1.4s infinite linear;
  border-radius:6px;
  height:14px;flex-shrink:0;
}
.sk-bar{ display:flex;align-items:center;gap:8px;flex-wrap:wrap }
.sk-section{ background:var(--bg2);border:1px solid var(--border);border-radius:12px;padding:14px }
.sk-grid{ display:grid;grid-template-columns:repeat(auto-fill,minmax(180px,1fr));gap:8px }
.sk-grid2{ display:grid;grid-template-columns:1fr 1fr;gap:8px }
.sk-lang-grid{ display:grid;grid-template-columns:repeat(auto-fill,minmax(155px,1fr));gap:8px }
.sk-card{ background:var(--bg3);border:1px solid var(--border);border-radius:10px;padding:10px }
.w100{ width:100% }
.mt4{margin-top:4px} .mt5{margin-top:5px} .mt6{margin-top:6px}
.mt8{margin-top:8px} .mt10{margin-top:10px} .mt12{margin-top:12px}
/* AGENT FAB */
#agentFab{position:fixed;bottom:20px;right:16px;width:52px;height:52px;border-radius:50%;background:#1f6feb;border:2px solid #388bfd;display:flex;align-items:center;justify-content:center;font-size:24px;cursor:pointer;z-index:9999;box-shadow:0 4px 16px rgba(31,111,235,.5);transition:.2s;user-select:none;-webkit-tap-highlight-color:transparent}
#agentFab:active{transform:scale(.88)}
#agentFab.busy{background:#1a5c2a;border-color:#3fb950;box-shadow:0 4px 16px rgba(63,185,80,.5);animation:agentPulse 2s ease-in-out infinite}
@keyframes agentPulse{0%,100%{box-shadow:0 4px 16px rgba(63,185,80,.5)}50%{box-shadow:0 4px 24px rgba(63,185,80,.9)}}
#agentOverlay{display:none;position:fixed;inset:0;background:rgba(0,0,0,.55);z-index:10000}
#agentPanel{display:none;position:fixed;bottom:0;left:0;right:0;max-height:68vh;background:#161b22;border-radius:18px 18px 0 0;border-top:1px solid #30363d;z-index:10001;padding:18px 16px 28px;overflow-y:auto}
#agentOverlay.open,#agentPanel.open{display:block}
</style>
</head>
<body>

<div class="topbar">
  <span class="topbar-logo">🛠</span>
  <div class="tab-nav-top">
    <a href="index.php">📊 铺单监控</a>
    <a href="services.php">🖥 业务服务监控</a>
    <a href="tools.php" class="active">🛠 工具箱</a>
    <a href="skills.php">🔌 Skills</a>
    <a href="mysql.php">🗄️ MySQL</a>
    <a href="/golang/">🐹 Go学习</a>
  <a href="token_usage.php">📊 Token消耗</a>
  </div>
  <div class="btn-icon" onclick="toggleTheme()" id="btnTheme">🌙</div>
</div>

<div class="layout">
  <div class="sidebar">
    <div class="sidebar-section">工具</div>
    <?php foreach ($tools as $key => [$label, $icon, $src]): ?>
    <div class="sidebar-item <?= $key==='debug'?'active':'' ?>"
         data-key="<?= $key ?>"
         data-src="<?= $src ?>"
         onclick="loadTool(this)">
      <span class="sidebar-icon"><?= $icon ?></span> <?= $label ?>
    </div>
    <?php endforeach; ?>
  </div>

  <div class="content" id="contentArea">
    <!-- 骨架屏 overlay -->
    <div class="loading-overlay" id="loadingOverlay">
      <?php foreach ($tools as $key => [$label, $icon, $src]): ?>
      <div id="sk_<?= $key ?>" style="display:none"><?= $skeletons[$key] ?></div>
      <?php endforeach; ?>
    </div>

    <?php foreach ($tools as $key => [$label, $icon, $src]): ?>
    <iframe id="frame_<?= $key ?>" src=""
            style="display:none;opacity:0;transition:opacity .2s"
            onload="onFrameLoad('<?= $key ?>')"></iframe>
    <?php endforeach; ?>
  </div>
</div>

<script>
let currentTheme = localStorage.getItem('monitor_theme') || 'dark';
let currentKey   = 'debug';
let loaded       = {};

function applyTheme(t) {
  document.documentElement.setAttribute('data-theme', t);
  document.getElementById('btnTheme').textContent = t === 'dark' ? '🌙' : '☀️';
  document.querySelectorAll('.content iframe').forEach(f => {
    try { f.contentWindow.postMessage({theme: t}, '*'); } catch(e){}
  });
}
function toggleTheme() {
  currentTheme = currentTheme === 'dark' ? 'light' : 'dark';
  localStorage.setItem('monitor_theme', currentTheme);
  applyTheme(currentTheme);
}
applyTheme(currentTheme);

function showSkeleton(key) {
  // 显示对应骨架
  document.querySelectorAll('[id^="sk_"]').forEach(el => el.style.display='none');
  const sk = document.getElementById('sk_' + key);
  if (sk) sk.style.display = 'block';
  const ov = document.getElementById('loadingOverlay');
  ov.classList.remove('hidden');
  ov.style.display = 'block';
}
function hideSkeleton() {
  const ov = document.getElementById('loadingOverlay');
  ov.classList.add('hidden');
  setTimeout(() => { ov.style.display='none'; ov.classList.remove('hidden'); }, 200);
}

function loadTool(el) {
  const key = el.getAttribute('data-key');
  const src = el.getAttribute('data-src');
  if (key === currentKey) return;

  document.querySelectorAll('.sidebar-item').forEach(e => e.classList.remove('active'));
  el.classList.add('active');

  const cur = document.getElementById('frame_' + currentKey);
  if (cur) { cur.style.display='none'; cur.style.opacity='0'; }

  currentKey = key;
  const frame = document.getElementById('frame_' + key);

  if (!loaded[key]) {
    showSkeleton(key);
    frame.src = src;
    loaded[key] = true;
  } else {
    frame.style.display = 'block';
    frame.style.opacity = '1';
  }
}

function onFrameLoad(key) {
  if (key !== currentKey) return;
  const frame = document.getElementById('frame_' + key);
  frame.style.display = 'block';
  frame.style.opacity = '1';
  hideSkeleton();
  try { frame.contentWindow.postMessage({theme: currentTheme}, '*'); } catch(e){}
}

// 初始加载
(function() {
  const first = document.querySelector('.sidebar-item.active');
  if (!first) return;
  const key = first.getAttribute('data-key');
  const src = first.getAttribute('data-src');
  currentKey = key;
  showSkeleton(key);
  const frame = document.getElementById('frame_' + key);
  frame.src = src;
  loaded[key] = true;
})();
</script>

<!-- AGENT FAB -->
<div id="agentFab" onclick="agentToggle()" title="Agent 状态">🤖</div>
<div id="agentOverlay" onclick="agentToggle()"></div>
<div id="agentPanel">
  <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:16px">
    <span style="font-size:16px;font-weight:700;color:#f0f6fc">🤖 Agent 实时状态</span>
    <button onclick="agentToggle()" style="background:none;border:none;color:#8b949e;font-size:20px;cursor:pointer;padding:4px;line-height:1">✕</button>
  </div>
  <div id="agentContent"><div style="color:#6e7681;text-align:center;padding:24px 0">加载中...</div></div>
  <div style="margin-top:14px;text-align:center">
    <button onclick="agentRefresh()" style="background:#21262d;border:1px solid #30363d;color:#8b949e;border-radius:8px;padding:7px 18px;font-size:12px;cursor:pointer">🔄 刷新</button>
  </div>
</div>
<script>
let _agentTimer=null;
function agentToggle(){const ov=document.getElementById('agentOverlay'),pn=document.getElementById('agentPanel'),open=!pn.classList.contains('open');ov.classList.toggle('open',open);pn.classList.toggle('open',open);if(open){agentRefresh();_agentTimer=setInterval(agentRefresh,30000);}else{clearInterval(_agentTimer);}}
async function agentRefresh(){const el=document.getElementById('agentContent');try{const d=await fetch('agent_status.php?_='+Date.now()).then(r=>r.json());const isIdle=d.status==='idle';document.getElementById('agentFab').classList.toggle('busy',!isIdle);const tc=isIdle?'#8b949e':'#3fb950',ico=isIdle?'💤':'⚡';const busyBar=(!isIdle&&d.busy_until>0)?`<div style="margin-top:8px;font-size:11px;color:#6e7681">预计任务结束：${new Date(d.busy_until*1000).toLocaleTimeString('zh-CN')}</div>`:'';const noteHtml=d.note?`<div style="margin-top:10px;background:#21262d;border-radius:8px;padding:10px 12px;font-size:12px;color:#8b949e;line-height:1.6">${d.note}</div>`:'';el.innerHTML=`<div style="background:#21262d;border-radius:12px;padding:14px 16px;border-left:3px solid ${isIdle?'#30363d':'#3fb950'}"><div style="font-size:17px;font-weight:700;color:${tc}">${ico} ${d.task||'未知'}</div><div style="margin-top:6px;font-size:11px;color:#6e7681">最后更新：${d.updated_str||'—'}</div>${busyBar}</div>${noteHtml}`;}catch(e){document.getElementById('agentContent').innerHTML=`<div style="color:#f85149;font-size:13px;text-align:center">⚠️ 加载失败：${e.message}</div>`;}}
setInterval(async()=>{try{const d=await fetch('agent_status.php?_='+Date.now()).then(r=>r.json());document.getElementById('agentFab').classList.toggle('busy',d.status!=='idle');}catch(e){}},120000);
</script>
</body>
</html>
