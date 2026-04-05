<?php
/**
 * MySQL 操作工具
 * 连接：35.189.134.70:3306 (len)
 */

// 配置
define('DB_HOST', '35.189.134.70');
define('DB_PORT', 3306);
define('DB_USER', 'len');
define('DB_PASS', 'tUn1KDRnjiStPjjlt28Y4LYRPtTJQPFL');

// 安全检查（依赖父页面认证）
$SESSION_KEY = 'monitor_auth_v1';
$IP_WHITELIST = ['101.201.208.88'];
session_start();
function getClientIp(): string {
    foreach (['HTTP_X_FORWARDED_FOR','HTTP_X_REAL_IP','REMOTE_ADDR'] as $k) {
        if (!empty($_SERVER[$k])) return trim(explode(',', $_SERVER[$k])[0]);
    }
    return '';
}
if (!in_array(getClientIp(), $IP_WHITELIST, true) && empty($_SESSION[$SESSION_KEY])) {
    http_response_code(403); die('Forbidden');
}

// 危险关键词检查（禁止 DROP/TRUNCATE/DELETE 无 WHERE）
function isDangerous(string $sql): ?string {
    $sql = trim(preg_replace('/\s+/', ' ', strtoupper($sql)));
    if (preg_match('/^DROP\s+(TABLE|DATABASE|INDEX|VIEW)/i', $sql)) return '禁止 DROP 操作';
    if (preg_match('/^TRUNCATE/i', $sql)) return '禁止 TRUNCATE 操作';
    if (preg_match('/^DELETE\s+FROM\s+\w+\s*$/i', $sql)) return 'DELETE 必须带 WHERE 条件';
    if (preg_match('/^UPDATE\s+\w+\s+SET\s+[^W]*$/i', $sql) && !preg_match('/WHERE/i', $sql)) return 'UPDATE 必须带 WHERE 条件';
    return null;
}

// JSON API
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['action'])) {
    header('Content-Type: application/json; charset=utf-8');
    
    try {
        $pdo = new PDO(
            "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";charset=utf8mb4",
            DB_USER, DB_PASS,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 10]
        );
    } catch (PDOException $e) {
        echo json_encode(['ok' => false, 'error' => '连接失败: ' . $e->getMessage()]);
        exit;
    }
    
    $action = $_POST['action'];
    
    // 获取数据库列表
    if ($action === 'databases') {
        $rows = $pdo->query("SHOW DATABASES")->fetchAll(PDO::FETCH_COLUMN);
        echo json_encode(['ok' => true, 'data' => $rows]);
        exit;
    }
    
    // 获取表列表
    if ($action === 'tables' && !empty($_POST['db'])) {
        $db = $_POST['db'];
        $pdo->exec("USE `" . str_replace('`', '', $db) . "`");
        $rows = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
        echo json_encode(['ok' => true, 'data' => $rows]);
        exit;
    }
    
    // 获取表结构
    if ($action === 'describe' && !empty($_POST['db']) && !empty($_POST['table'])) {
        $db = str_replace('`', '', $_POST['db']);
        $table = str_replace('`', '', $_POST['table']);
        $pdo->exec("USE `{$db}`");
        $rows = $pdo->query("DESCRIBE `{$table}`")->fetchAll(PDO::FETCH_ASSOC);
        echo json_encode(['ok' => true, 'data' => $rows]);
        exit;
    }
    
    // 执行 SQL
    if ($action === 'query' && !empty($_POST['sql'])) {
        $db = $_POST['db'] ?? '';
        $sql = trim($_POST['sql']);
        
        // 安全检查
        $danger = isDangerous($sql);
        if ($danger) {
            echo json_encode(['ok' => false, 'error' => $danger]);
            exit;
        }
        
        if ($db) $pdo->exec("USE `" . str_replace('`', '', $db) . "`");
        
        $t0 = microtime(true);
        try {
            $stmt = $pdo->query($sql);
            $ms = round((microtime(true) - $t0) * 1000, 2);
            
            if ($stmt->columnCount() > 0) {
                // SELECT 类查询
                $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
                $cols = array_keys($rows[0] ?? []);
                echo json_encode([
                    'ok' => true, 
                    'type' => 'select',
                    'cols' => $cols,
                    'rows' => $rows,
                    'count' => count($rows),
                    'ms' => $ms
                ]);
            } else {
                // INSERT/UPDATE/DELETE
                echo json_encode([
                    'ok' => true,
                    'type' => 'exec',
                    'affected' => $stmt->rowCount(),
                    'ms' => $ms
                ]);
            }
        } catch (PDOException $e) {
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }
    
    echo json_encode(['ok' => false, 'error' => 'Unknown action']);
    exit;
}
?>
<!DOCTYPE html>
<html lang="zh" data-theme="dark">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>MySQL 工具</title>
<style>
:root{
  --bg:#0d1117;--bg2:#161b22;--bg3:#21262d;--bg4:#30363d;
  --text:#c9d1d9;--text2:#8b949e;--text3:#6e7681;
  --border:#30363d;--border2:#21262d;
  --green:#3fb950;--yellow:#e3b341;--red:#f85149;--blue:#58a6ff;
  --green-bg:#0d2a0d;--yellow-bg:#2d2200;--red-bg:#3d1c1c;--blue-bg:#0c1e36;
}
[data-theme=light]{
  --bg:#f6f8fa;--bg2:#ffffff;--bg3:#f0f2f5;--bg4:#d0d7de;
  --text:#1f2328;--text2:#57606a;--text3:#8c959f;
  --border:#d0d7de;--border2:#e6eaef;
  --green:#1a7f37;--yellow:#9a6700;--red:#cf222e;--blue:#0969da;
  --green-bg:#dafbe1;--yellow-bg:#fff8c5;--red-bg:#ffebe9;--blue-bg:#ddf4ff;
}
*{box-sizing:border-box;margin:0;padding:0}
html,body{min-height:100%;background:var(--bg);color:var(--text);
  font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',system-ui,sans-serif;font-size:14px}

.container{display:flex;height:100vh}

/* 侧边栏 */
.sidebar{width:220px;flex-shrink:0;background:var(--bg2);border-right:1px solid var(--border);
  display:flex;flex-direction:column;overflow:hidden}
.sidebar-header{padding:12px 14px;border-bottom:1px solid var(--border);display:flex;align-items:center;gap:8px}
.sidebar-header h3{font-size:14px;font-weight:700;color:var(--blue);flex:1}
.btn-refresh{width:28px;height:28px;border-radius:6px;border:1px solid var(--border);
  background:var(--bg3);color:var(--text2);cursor:pointer;font-size:13px;transition:.15s}
.btn-refresh:hover{background:var(--bg4);color:var(--text)}

.db-list{flex:1;overflow-y:auto;padding:6px 0}
.db-item{padding:6px 14px;font-size:13px;color:var(--text2);cursor:pointer;
  display:flex;align-items:center;gap:6px;transition:.1s}
.db-item:hover{background:var(--bg3);color:var(--text)}
.db-item.active{background:var(--blue-bg);color:var(--blue)}
.db-icon{font-size:11px}

.table-list{padding-left:18px}
.table-item{padding:4px 12px;font-size:12px;color:var(--text3);cursor:pointer;
  display:flex;align-items:center;gap:5px;transition:.1s}
.table-item:hover{color:var(--text);background:var(--bg3)}
.table-item.active{color:var(--green)}

/* 主区域 */
.main{flex:1;display:flex;flex-direction:column;overflow:hidden}

/* 工具栏 */
.toolbar{padding:10px 14px;border-bottom:1px solid var(--border);background:var(--bg2);
  display:flex;align-items:center;gap:10px;flex-wrap:wrap}
.toolbar-label{font-size:12px;color:var(--text2)}
.toolbar-db{padding:5px 10px;border-radius:6px;background:var(--blue-bg);
  border:1px solid var(--blue);color:var(--blue);font-size:12px;font-weight:600}
.btn{padding:6px 14px;border-radius:6px;font-size:13px;font-weight:600;
  border:1px solid var(--border);background:var(--bg3);color:var(--text);cursor:pointer;transition:.15s}
.btn:hover{background:var(--bg4)}
.btn-primary{background:var(--blue);border-color:var(--blue);color:#fff}
.btn-primary:hover{background:#388bfd}
.btn-danger{background:var(--red-bg);border-color:var(--red);color:var(--red)}

/* SQL 编辑器 */
.editor-wrap{padding:14px;border-bottom:1px solid var(--border);background:var(--bg2)}
.editor{width:100%;min-height:100px;max-height:200px;resize:vertical;
  background:var(--bg);border:1px solid var(--border);border-radius:8px;
  color:var(--text);font-family:'JetBrains Mono',Consolas,monospace;font-size:13px;
  padding:10px 12px;outline:none;line-height:1.5}
.editor:focus{border-color:var(--blue)}
.editor-hint{margin-top:6px;font-size:11px;color:var(--text3)}

/* 结果区 */
.result-wrap{flex:1;overflow:auto;padding:14px}
.result-info{display:flex;align-items:center;gap:12px;margin-bottom:10px;flex-wrap:wrap}
.result-badge{padding:4px 10px;border-radius:6px;font-size:12px;font-weight:600}
.badge-ok{background:var(--green-bg);color:var(--green)}
.badge-err{background:var(--red-bg);color:var(--red)}
.badge-time{background:var(--bg3);color:var(--text2)}

/* 表格 */
.result-table{width:100%;border-collapse:collapse;font-size:13px}
.result-table th{position:sticky;top:0;background:var(--bg2);padding:8px 10px;
  text-align:left;font-weight:600;color:var(--text);border-bottom:2px solid var(--border);white-space:nowrap}
.result-table td{padding:6px 10px;border-bottom:1px solid var(--border2);color:var(--text2);
  max-width:300px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.result-table tr:hover td{background:var(--bg3)}
.result-table td.null{color:var(--text3);font-style:italic}

/* 描述表格 */
.desc-table{width:100%;border-collapse:collapse;font-size:12px}
.desc-table th,.desc-table td{padding:6px 10px;border:1px solid var(--border2);text-align:left}
.desc-table th{background:var(--bg2);font-weight:600}

/* 消息 */
.msg{padding:14px 16px;border-radius:8px;font-size:13px;line-height:1.5}
.msg-error{background:var(--red-bg);color:var(--red);border:1px solid var(--red)}
.msg-success{background:var(--green-bg);color:var(--green);border:1px solid var(--green)}
.msg-info{background:var(--blue-bg);color:var(--blue);border:1px solid var(--blue)}

/* 快捷键提示 */
.shortcuts{position:fixed;bottom:14px;left:14px;background:var(--bg2);border:1px solid var(--border);
  border-radius:8px;padding:8px 12px;font-size:11px;color:var(--text3)}
.shortcuts kbd{background:var(--bg3);padding:2px 5px;border-radius:3px;margin:0 2px;
  font-family:inherit;border:1px solid var(--border)}

/* Loading */
.loading{text-align:center;padding:40px;color:var(--text3)}
.loading::after{content:'';display:inline-block;width:20px;height:20px;
  border:2px solid var(--border);border-top-color:var(--blue);border-radius:50%;
  animation:spin .8s linear infinite;margin-left:10px;vertical-align:middle}
@keyframes spin{to{transform:rotate(360deg)}}
</style>
</head>
<body>

<div class="container">
  <!-- 侧边栏 -->
  <div class="sidebar">
    <div class="sidebar-header">
      <h3>🗄️ MySQL</h3>
      <button class="btn-refresh" onclick="loadDatabases()" title="刷新">🔄</button>
    </div>
    <div class="db-list" id="dbList">
      <div class="loading">加载中</div>
    </div>
  </div>

  <!-- 主区域 -->
  <div class="main">
    <div class="toolbar">
      <span class="toolbar-label">当前数据库:</span>
      <span class="toolbar-db" id="currentDb">未选择</span>
      <div style="flex:1"></div>
      <button class="btn" onclick="insertTemplate('select')">SELECT</button>
      <button class="btn" onclick="insertTemplate('insert')">INSERT</button>
      <button class="btn" onclick="insertTemplate('update')">UPDATE</button>
      <button class="btn btn-primary" onclick="executeQuery()">▶ 执行 (Ctrl+Enter)</button>
    </div>

    <div class="editor-wrap">
      <textarea class="editor" id="sqlEditor" placeholder="输入 SQL 语句..."></textarea>
      <div class="editor-hint">
        💡 点击左侧表名可自动生成 SELECT 语句 &nbsp;|&nbsp; 
        禁止 DROP/TRUNCATE，DELETE/UPDATE 必须带 WHERE
      </div>
    </div>

    <div class="result-wrap" id="resultWrap">
      <div class="msg msg-info">
        👆 选择左侧数据库和表，或直接输入 SQL 执行
      </div>
    </div>
  </div>
</div>

<div class="shortcuts">
  <kbd>Ctrl</kbd>+<kbd>Enter</kbd> 执行 &nbsp;|&nbsp; 
  <kbd>Ctrl</kbd>+<kbd>/</kbd> 注释
</div>

<script>
const API = 'mysql.php';
let currentDb = '';
let currentTable = '';

// 加载数据库列表
async function loadDatabases() {
  const el = document.getElementById('dbList');
  el.innerHTML = '<div class="loading">加载中</div>';
  
  try {
    const r = await fetch(API, {
      method: 'POST',
      headers: {'Content-Type': 'application/x-www-form-urlencoded'},
      body: 'action=databases'
    }).then(r => r.json());
    
    if (!r.ok) throw new Error(r.error);
    
    el.innerHTML = r.data.map(db => 
      `<div class="db-item" onclick="selectDb('${db}')" data-db="${db}">
        <span class="db-icon">📁</span>${db}
      </div>`
    ).join('');
  } catch(e) {
    el.innerHTML = `<div class="msg msg-error" style="margin:10px">${e.message}</div>`;
  }
}

// 选择数据库
async function selectDb(db) {
  // 高亮
  document.querySelectorAll('.db-item').forEach(el => {
    el.classList.toggle('active', el.dataset.db === db);
    // 移除旧的表列表
    const next = el.nextElementSibling;
    if (next?.classList.contains('table-list')) next.remove();
  });
  
  currentDb = db;
  document.getElementById('currentDb').textContent = db;
  
  // 加载表
  const dbEl = document.querySelector(`.db-item[data-db="${db}"]`);
  const tableList = document.createElement('div');
  tableList.className = 'table-list';
  tableList.innerHTML = '<div style="padding:4px 12px;color:var(--text3);font-size:11px">加载中...</div>';
  dbEl.after(tableList);
  
  try {
    const r = await fetch(API, {
      method: 'POST',
      headers: {'Content-Type': 'application/x-www-form-urlencoded'},
      body: `action=tables&db=${encodeURIComponent(db)}`
    }).then(r => r.json());
    
    if (!r.ok) throw new Error(r.error);
    
    tableList.innerHTML = r.data.map(t =>
      `<div class="table-item" onclick="selectTable('${db}','${t}')" data-table="${t}">
        <span>📄</span>${t}
      </div>`
    ).join('') || '<div style="padding:4px 12px;color:var(--text3);font-size:11px">无表</div>';
  } catch(e) {
    tableList.innerHTML = `<div style="padding:4px 12px;color:var(--red);font-size:11px">${e.message}</div>`;
  }
}

// 选择表
async function selectTable(db, table) {
  document.querySelectorAll('.table-item').forEach(el => {
    el.classList.toggle('active', el.dataset.table === table);
  });
  
  currentDb = db;
  currentTable = table;
  document.getElementById('currentDb').textContent = `${db}.${table}`;
  
  // 生成 SELECT 语句
  document.getElementById('sqlEditor').value = `SELECT * FROM \`${table}\` LIMIT 100`;
  
  // 自动加载表结构
  await describeTable(db, table);
}

// 描述表结构
async function describeTable(db, table) {
  const wrap = document.getElementById('resultWrap');
  wrap.innerHTML = '<div class="loading">加载表结构</div>';
  
  try {
    const r = await fetch(API, {
      method: 'POST',
      headers: {'Content-Type': 'application/x-www-form-urlencoded'},
      body: `action=describe&db=${encodeURIComponent(db)}&table=${encodeURIComponent(table)}`
    }).then(r => r.json());
    
    if (!r.ok) throw new Error(r.error);
    
    let html = `<div class="result-info">
      <span class="result-badge badge-ok">📋 表结构: ${table}</span>
      <button class="btn" onclick="executeQuery()">▶ 执行 SELECT</button>
    </div>`;
    
    html += '<table class="desc-table"><tr>';
    Object.keys(r.data[0] || {}).forEach(k => html += `<th>${k}</th>`);
    html += '</tr>';
    r.data.forEach(row => {
      html += '<tr>';
      Object.values(row).forEach(v => html += `<td>${v ?? '<i>NULL</i>'}</td>`);
      html += '</tr>';
    });
    html += '</table>';
    
    wrap.innerHTML = html;
  } catch(e) {
    wrap.innerHTML = `<div class="msg msg-error">${e.message}</div>`;
  }
}

// 执行 SQL
async function executeQuery() {
  const sql = document.getElementById('sqlEditor').value.trim();
  if (!sql) return;
  
  const wrap = document.getElementById('resultWrap');
  wrap.innerHTML = '<div class="loading">执行中</div>';
  
  try {
    const r = await fetch(API, {
      method: 'POST',
      headers: {'Content-Type': 'application/x-www-form-urlencoded'},
      body: `action=query&db=${encodeURIComponent(currentDb)}&sql=${encodeURIComponent(sql)}`
    }).then(r => r.json());
    
    if (!r.ok) throw new Error(r.error);
    
    let html = '<div class="result-info">';
    
    if (r.type === 'select') {
      html += `<span class="result-badge badge-ok">✅ ${r.count} 行</span>`;
      html += `<span class="result-badge badge-time">⏱ ${r.ms}ms</span>`;
      html += '</div>';
      
      if (r.rows.length === 0) {
        html += '<div class="msg msg-info">查询成功，无数据返回</div>';
      } else {
        html += '<div style="overflow-x:auto"><table class="result-table"><tr>';
        r.cols.forEach(c => html += `<th>${c}</th>`);
        html += '</tr>';
        r.rows.forEach(row => {
          html += '<tr>';
          r.cols.forEach(c => {
            const v = row[c];
            if (v === null) {
              html += '<td class="null">NULL</td>';
            } else {
              html += `<td title="${String(v).replace(/"/g,'&quot;')}">${escapeHtml(String(v))}</td>`;
            }
          });
          html += '</tr>';
        });
        html += '</table></div>';
      }
    } else {
      html += `<span class="result-badge badge-ok">✅ 影响 ${r.affected} 行</span>`;
      html += `<span class="result-badge badge-time">⏱ ${r.ms}ms</span>`;
      html += '</div>';
      html += '<div class="msg msg-success">执行成功</div>';
    }
    
    wrap.innerHTML = html;
  } catch(e) {
    wrap.innerHTML = `<div class="msg msg-error">❌ ${e.message}</div>`;
  }
}

// 模板
function insertTemplate(type) {
  const editor = document.getElementById('sqlEditor');
  const table = currentTable || 'table_name';
  
  const templates = {
    select: `SELECT * FROM \`${table}\` WHERE 1=1 LIMIT 100`,
    insert: `INSERT INTO \`${table}\` (col1, col2) VALUES ('val1', 'val2')`,
    update: `UPDATE \`${table}\` SET col1 = 'value' WHERE id = 1`
  };
  
  editor.value = templates[type] || '';
  editor.focus();
}

function escapeHtml(s) {
  return s.replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
}

// 快捷键
document.addEventListener('keydown', e => {
  if (e.ctrlKey && e.key === 'Enter') {
    e.preventDefault();
    executeQuery();
  }
});

// 初始化
loadDatabases();

// 主题同步
window.addEventListener('message', function(e){
  if(e.data && e.data.theme) {
    document.documentElement.setAttribute('data-theme', e.data.theme);
  }
});
try {
  var t = window.parent.document.documentElement.getAttribute('data-theme');
  if(t) document.documentElement.setAttribute('data-theme', t);
} catch(e){}
</script>

<!-- AGENT FAB -->
<style>
#agentFab{position:fixed;bottom:16px;right:16px;width:48px;height:48px;border-radius:50%;background:#1f6feb;border:2px solid #388bfd;display:flex;align-items:center;justify-content:center;font-size:22px;cursor:pointer;z-index:9999;box-shadow:0 4px 16px rgba(31,111,235,.5);transition:.2s;user-select:none;-webkit-tap-highlight-color:transparent}
#agentFab:active{transform:scale(.88)}
#agentFab.busy{background:#1a5c2a;border-color:#3fb950;box-shadow:0 4px 16px rgba(63,185,80,.5);animation:agentPulse 2s ease-in-out infinite}
@keyframes agentPulse{0%,100%{box-shadow:0 4px 16px rgba(63,185,80,.5)}50%{box-shadow:0 4px 24px rgba(63,185,80,.9)}}
#agentOverlay{display:none;position:fixed;inset:0;background:rgba(0,0,0,.55);z-index:10000}
#agentPanel{display:none;position:fixed;bottom:0;left:0;right:0;max-height:68vh;background:var(--bg2);border-radius:18px 18px 0 0;border-top:1px solid var(--border);z-index:10001;padding:18px 16px 28px;overflow-y:auto}
#agentOverlay.open,#agentPanel.open{display:block}
</style>
<div id="agentFab" onclick="agentToggle()" title="Agent 状态">🤖</div>
<div id="agentOverlay" onclick="agentToggle()"></div>
<div id="agentPanel">
  <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:16px">
    <span style="font-size:16px;font-weight:700;color:#f0f6fc">🤖 Agent 实时状态</span>
    <button onclick="agentToggle()" style="background:none;border:none;color:var(--text2);font-size:20px;cursor:pointer;padding:4px;line-height:1">✕</button>
  </div>
  <div id="agentContent"><div style="color:var(--text3);text-align:center;padding:24px 0">加载中...</div></div>
  <div style="margin-top:14px;text-align:center">
    <button onclick="agentRefresh()" style="background:var(--bg3);border:1px solid var(--border);color:var(--text2);border-radius:8px;padding:7px 18px;font-size:12px;cursor:pointer">🔄 刷新</button>
  </div>
</div>
<script>
let _agentTimer=null;
function agentToggle(){const ov=document.getElementById('agentOverlay'),pn=document.getElementById('agentPanel'),open=!pn.classList.contains('open');ov.classList.toggle('open',open);pn.classList.toggle('open',open);if(open){agentRefresh();_agentTimer=setInterval(agentRefresh,30000);}else{clearInterval(_agentTimer);}}
async function agentRefresh(){const el=document.getElementById('agentContent');try{const d=await fetch('/monitor/agent_status.php?_='+Date.now()).then(r=>r.json());const isIdle=d.status==='idle';document.getElementById('agentFab').classList.toggle('busy',!isIdle);const tc=isIdle?'var(--text2)':'var(--green)',ico=isIdle?'💤':'⚡';const busyBar=(!isIdle&&d.busy_until>0)?'<div style="margin-top:8px;font-size:11px;color:var(--text3)">预计任务结束：'+new Date(d.busy_until*1000).toLocaleTimeString('zh-CN')+'</div>':'';const noteHtml=d.note?'<div style="margin-top:10px;background:var(--bg3);border-radius:8px;padding:10px 12px;font-size:12px;color:var(--text2);line-height:1.6">'+d.note+'</div>':'';el.innerHTML='<div style="background:var(--bg3);border-radius:12px;padding:14px 16px;border-left:3px solid '+(isIdle?'var(--border)':'var(--green)')+'"><div style="font-size:17px;font-weight:700;color:'+tc+'">'+ico+' '+(d.task||'未知')+'</div><div style="margin-top:6px;font-size:11px;color:var(--text3)">最后更新：'+(d.updated_str||'—')+'</div>'+busyBar+'</div>'+noteHtml;}catch(e){document.getElementById('agentContent').innerHTML='<div style="color:var(--red);font-size:13px;text-align:center">⚠️ 加载失败：'+e.message+'</div>';}}
setInterval(async()=>{try{const d=await fetch('/monitor/agent_status.php?_='+Date.now()).then(r=>r.json());document.getElementById('agentFab').classList.toggle('busy',d.status!=='idle');}catch(e){}},120000);
</script>
</body>
</html>
