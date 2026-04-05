<?php
require_once __DIR__ . '/acl_check.php';
session_start();
$aclPerm = checkIpPermission();
if (!$aclPerm['allowed'] || $aclPerm['role'] === 'guest') {
    header('Location: /monitor/welcome.html'); exit;
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>📊 Token 消耗</title>
<style>
:root{
  --bg:#0d1117;--bg2:#161b22;--bg3:#21262d;--bg4:#30363d;
  --text:#c9d1d9;--text2:#8b949e;--text3:#6e7681;
  --border:#30363d;--blue:#58a6ff;--green:#3fb950;
  --yellow:#e3b341;--red:#f85149;--purple:#a855f7;
}
*{box-sizing:border-box;margin:0;padding:0}
html,body{background:var(--bg);color:var(--text);font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',system-ui,sans-serif;font-size:14px;min-height:100vh}

/* ── tab-nav（与 monitor 一致）── */
.tab-nav{background:var(--bg2);border-bottom:1px solid var(--border);display:flex;overflow-x:auto;scrollbar-width:none;position:sticky;top:0;z-index:100}
.tab-nav::-webkit-scrollbar{display:none}
.tab-nav a{flex-shrink:0;padding:14px 20px;font-size:14px;font-weight:600;color:var(--text2);text-decoration:none;border-bottom:2px solid transparent;transition:.15s;white-space:nowrap}
.tab-nav a.active{color:var(--blue);border-color:var(--blue)}
.tab-nav a:hover{color:var(--text)}

/* ── 页面主体 ── */
.page{max-width:1100px;margin:0 auto;padding:20px 16px}

/* ── 汇总卡片 ── */
.summary{display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:10px;margin-bottom:20px}
.s-card{background:var(--bg2);border:1px solid var(--border);border-radius:10px;padding:14px 16px}
.s-label{font-size:10px;font-weight:700;letter-spacing:.6px;text-transform:uppercase;color:var(--text3);margin-bottom:6px}
.s-val{font-size:22px;font-weight:800;font-variant-numeric:tabular-nums;line-height:1}
.s-sub{font-size:11px;color:var(--text3);margin-top:4px}
.c-blue{color:var(--blue)}
.c-green{color:var(--green)}
.c-yellow{color:var(--yellow)}
.c-purple{color:var(--purple)}
.c-red{color:var(--red)}

/* ── 工具栏 ── */
.toolbar{display:flex;align-items:center;gap:10px;margin-bottom:14px;flex-wrap:wrap}
.toolbar-title{font-size:14px;font-weight:700;color:#f0f6fc;flex:1}
.btn{padding:6px 14px;border-radius:6px;border:none;cursor:pointer;font-size:12px;font-weight:600;transition:.15s}
.btn-primary{background:#1f6feb;color:#fff}
.btn-primary:hover{background:#388bfd}
.btn-ghost{background:var(--bg3);border:1px solid var(--border);color:var(--text2)}
.btn-ghost:hover{color:var(--text)}
.upd-time{font-size:11px;color:var(--text3)}

/* ── 表格 ── */
.tbl-wrap{background:var(--bg2);border:1px solid var(--border);border-radius:10px;overflow:hidden}
table{width:100%;border-collapse:collapse;font-size:12px}
thead th{background:var(--bg3);padding:8px 12px;text-align:left;font-size:10px;font-weight:700;letter-spacing:.5px;text-transform:uppercase;color:var(--text3);border-bottom:1px solid var(--border);white-space:nowrap}
tbody tr{border-bottom:1px solid var(--border2,#21262d);transition:.1s}
tbody tr:hover{background:var(--bg3)}
tbody tr:last-child{border-bottom:none}
td{padding:8px 12px;color:var(--text);font-variant-numeric:tabular-nums;white-space:nowrap}
.td-time{color:var(--text3);font-size:11px}
.td-model{color:var(--purple);font-size:11px}
.td-tokens{font-weight:600}
.td-cost{font-weight:700;color:var(--yellow)}
.td-in{color:var(--blue)}
.td-out{color:var(--green)}
.td-cache{color:var(--text3)}
.bar{height:4px;border-radius:2px;background:var(--bg4);margin-top:3px;overflow:hidden}
.bar-fill{height:100%;border-radius:2px;background:var(--blue);transition:width .3s}

/* 加载状态 */
.loading{display:flex;align-items:center;justify-content:center;padding:40px;gap:10px;color:var(--text3)}
.spinner{width:16px;height:16px;border:2px solid var(--border);border-top-color:var(--blue);border-radius:50%;animation:spin .8s linear infinite}
@keyframes spin{to{transform:rotate(360deg)}}
</style>
</head>
<body>

<!-- TAB NAV（与 monitor 统一）-->
<div class="tab-nav">
  <a href="index.php">📊 铺单监控</a>
  <a href="services.php">🖥 业务服务监控</a>
  <a href="tools.php">🛠 工具箱</a>
  <a href="skills.php">🔌 Skills</a>
  <a href="mysql.php">🗄️ MySQL</a>
  <a href="/golang/">🐹 Go学习</a>
  <a href="token_usage.php" class="active">📊 Token消耗</a>
  <?php if ($aclPerm['is_root']): ?><a href="acl.php">🔐 权限管理</a><?php endif; ?>
</div>

<div class="page">

  <!-- 汇总卡片 -->
  <div class="summary" id="summary">
    <div class="loading"><div class="spinner"></div>加载中...</div>
  </div>

  <!-- 明细表格 -->
  <div class="toolbar">
    <span class="toolbar-title">📋 对话轮次明细</span>
    <span class="upd-time" id="updTime"></span>
    <button class="btn btn-ghost" onclick="loadData()">🔄 刷新</button>
    <button class="btn btn-primary" onclick="syncNow()">⚡ 立即同步</button>
  </div>

  <div class="tbl-wrap" id="tblWrap">
    <div class="loading"><div class="spinner"></div>加载中...</div>
  </div>

</div>

<script>
let maxTotal = 0;

async function loadData() {
  try {
    const d = await fetch('token_usage.json?_=' + Date.now()).then(r => r.json());
    renderSummary(d.summary || {});
    renderTable(d.records || []);
    document.getElementById('updTime').textContent = '更新于 ' + (d.summary?.updated_at || '');
  } catch(e) {
    document.getElementById('tblWrap').innerHTML =
      `<div style="padding:20px;color:var(--red)">加载失败: ${e.message}</div>`;
  }
}

function renderSummary(s) {
  document.getElementById('summary').innerHTML = `
    <div class="s-card">
      <div class="s-label">总对话轮次</div>
      <div class="s-val c-blue">${(s.total_turns||0).toLocaleString()}</div>
      <div class="s-sub">AI 回复次数</div>
    </div>
    <div class="s-card">
      <div class="s-label">总 Token 消耗</div>
      <div class="s-val c-purple">${((s.total_tokens||0)/1000).toFixed(1)}K</div>
      <div class="s-sub">输入 ${((s.total_input||0)/1000).toFixed(1)}K · 输出 ${((s.total_output||0)/1000).toFixed(1)}K</div>
    </div>
    <div class="s-card">
      <div class="s-label">缓存命中</div>
      <div class="s-val c-green">${((s.total_cache_read||0)/1000).toFixed(1)}K</div>
      <div class="s-sub">写入 ${((s.total_cache_write||0)/1000).toFixed(1)}K</div>
    </div>
    <div class="s-card">
      <div class="s-label">累计费用</div>
      <div class="s-val c-yellow">$${(s.total_cost||0).toFixed(4)}</div>
      <div class="s-sub">最近 500 轮</div>
    </div>
  `;
}

function renderTable(records) {
  if (!records.length) {
    document.getElementById('tblWrap').innerHTML =
      '<div style="padding:30px;text-align:center;color:var(--text3)">暂无数据</div>';
    return;
  }
  maxTotal = Math.max(...records.map(r => r.total));
  const rows = records.map(r => {
    const pct = maxTotal ? Math.round(r.total / maxTotal * 100) : 0;
    const model = r.model.split('/').pop().replace('claude-','').replace('-latest','');
    return `<tr>
      <td class="td-time">${r.time_str}</td>
      <td class="td-model">${model}</td>
      <td class="td-in">${r.input.toLocaleString()}</td>
      <td class="td-out">${r.output.toLocaleString()}</td>
      <td class="td-cache" title="读:${r.cache_read} 写:${r.cache_write}">${(r.cache_read+r.cache_write).toLocaleString()}</td>
      <td class="td-tokens">
        ${r.total.toLocaleString()}
        <div class="bar"><div class="bar-fill" style="width:${pct}%"></div></div>
      </td>
      <td class="td-cost">$${r.cost_total.toFixed(4)}</td>
    </tr>`;
  }).join('');

  document.getElementById('tblWrap').innerHTML = `
    <table>
      <thead><tr>
        <th>时间</th><th>模型</th>
        <th>输入 Token</th><th>输出 Token</th><th>缓存 Token</th>
        <th>总计</th><th>费用</th>
      </tr></thead>
      <tbody>${rows}</tbody>
    </table>
  `;
}

async function syncNow() {
  const btn = document.querySelector('.btn-primary');
  btn.textContent = '⏳ 同步中...'; btn.disabled = true;
  try {
    const r = await fetch('token_sync.php?_=' + Date.now());
    const t = await r.text();
    await loadData();
    btn.textContent = '✅ 完成';
  } catch(e) {
    btn.textContent = '❌ 失败';
  }
  setTimeout(() => { btn.textContent = '⚡ 立即同步'; btn.disabled = false; }, 2000);
}

loadData();
</script>
</body>
</html>
