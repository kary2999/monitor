<?php
/**
 * 现货深度铺单配置管理 - spot_market_making_list / spot_market_making_box
 */
require_once __DIR__ . '/acl_check.php';
session_start();
$aclPerm = checkIpPermission();

// 数据库连接
function getMMPdo(): PDO {
    $file = __DIR__ . '/acl.json';
    if (!file_exists($file)) {
        throw new RuntimeException('acl.json 不存在，请在 ' . $file . ' 创建配置文件');
    }
    $acl = json_decode(file_get_contents($file), true);
    if (empty($acl['mysql_config']) || count($acl['mysql_config']) < 5) {
        throw new RuntimeException('acl.json 缺少 mysql_config 配置，格式: ["user","pass","host","port","dbname"]');
    }
    $c = $acl['mysql_config'];
    return new PDO(
        "mysql:host={$c[2]};port={$c[3]};dbname={$c[4]};charset=utf8mb4",
        $c[0], $c[1],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 15]
    );
}

// ===================== API =====================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['action'])) {
    header('Content-Type: application/json; charset=utf-8');
    try {
        $pdo = getMMPdo();
        $action = $_POST['action'];

        if ($action === 'load') {
            $lists = $pdo->query("SELECT * FROM spot_market_making_list ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC);
            $boxes = $pdo->query("SELECT * FROM spot_market_making_box ORDER BY pid, direction, layer")->fetchAll(PDO::FETCH_ASSOC);
            // 按 pid 分组 box
            $boxMap = [];
            foreach ($boxes as $b) {
                $boxMap[$b['pid']][] = $b;
            }
            echo json_encode(['ok' => true, 'lists' => $lists, 'boxes' => $boxMap], JSON_UNESCAPED_UNICODE);
            exit;
        }

        if ($action === 'update_list') {
            $id = (int)$_POST['id'];
            $field = preg_replace('/[^a-z0-9_]/i', '', $_POST['field']);
            $value = $_POST['value'];
            $stmt = $pdo->prepare("UPDATE spot_market_making_list SET `{$field}` = :val WHERE id = :id");
            $stmt->execute([':val' => $value, ':id' => $id]);
            echo json_encode(['ok' => true, 'affected' => $stmt->rowCount()]);
            exit;
        }

        if ($action === 'update_box') {
            $id = (int)$_POST['id'];
            $field = preg_replace('/[^a-z0-9_]/i', '', $_POST['field']);
            $value = $_POST['value'];
            $stmt = $pdo->prepare("UPDATE spot_market_making_box SET `{$field}` = :val WHERE id = :id");
            $stmt->execute([':val' => $value, ':id' => $id]);
            echo json_encode(['ok' => true, 'affected' => $stmt->rowCount()]);
            exit;
        }

        if ($action === 'schema') {
            $listCols = $pdo->query("DESCRIBE spot_market_making_list")->fetchAll(PDO::FETCH_ASSOC);
            $boxCols  = $pdo->query("DESCRIBE spot_market_making_box")->fetchAll(PDO::FETCH_ASSOC);
            echo json_encode(['ok' => true, 'list_cols' => $listCols, 'box_cols' => $boxCols], JSON_UNESCAPED_UNICODE);
            exit;
        }

        echo json_encode(['ok' => false, 'error' => '未知操作']);
    } catch (PDOException $e) {
        echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
    }
    exit;
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>现货深度铺单配置管理</title>
<style>
:root{
  --bg:#0d1117;--bg2:#161b22;--bg3:#21262d;--bg4:#30363d;
  --text:#c9d1d9;--text2:#8b949e;--text3:#6e7681;
  --border:#30363d;--border2:#21262d;
  --blue:#58a6ff;--green:#3fb950;--yellow:#e3b341;--red:#f85149;--purple:#a855f7;
  --green-bg:#0d2a0d;--yellow-bg:#2d2200;--red-bg:#3d1c1c;--blue-bg:#0c1e36;
}
*{box-sizing:border-box;margin:0;padding:0}
html,body{background:var(--bg);color:var(--text);font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',system-ui,sans-serif;font-size:14px;min-height:100vh}

.tab-nav{background:var(--bg2);border-bottom:1px solid var(--border);display:flex;overflow-x:auto;scrollbar-width:none;position:sticky;top:0;z-index:100}
.tab-nav::-webkit-scrollbar{display:none}
.tab-nav a{flex-shrink:0;padding:14px 20px;font-size:14px;font-weight:600;color:var(--text2);text-decoration:none;border-bottom:2px solid transparent;transition:.15s;white-space:nowrap}
.tab-nav a.active{color:var(--blue);border-color:var(--blue)}
.tab-nav a:hover{color:var(--text)}

.page{max-width:1400px;margin:0 auto;padding:20px 16px 80px}

/* 统计卡片 */
.stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:10px;margin-bottom:20px}
.s-card{background:var(--bg2);border:1px solid var(--border2);border-radius:10px;padding:12px 14px}
.s-label{font-size:10px;font-weight:700;letter-spacing:.5px;text-transform:uppercase;color:var(--text3);margin-bottom:4px}
.s-val{font-size:22px;font-weight:800;font-variant-numeric:tabular-nums;line-height:1}

/* 工具栏 */
.toolbar{display:flex;align-items:center;gap:10px;margin-bottom:14px;flex-wrap:wrap}
.toolbar-title{font-size:16px;font-weight:700;color:#f0f6fc;flex:1}
.btn{padding:7px 16px;border-radius:8px;border:none;cursor:pointer;font-size:13px;font-weight:600;transition:.15s}
.btn-primary{background:#1f6feb;color:#fff}.btn-primary:hover{background:#388bfd}
.btn-ghost{background:var(--bg3);border:1px solid var(--border);color:var(--text2)}.btn-ghost:hover{color:var(--text)}
.btn-sm{padding:4px 10px;font-size:11px;border-radius:6px}
.btn-green{background:var(--green-bg);border:1px solid var(--green);color:var(--green)}
.btn-red{background:var(--red-bg);border:1px solid var(--red);color:var(--red)}

/* 搜索 */
.search-box{background:var(--bg2);border:1px solid var(--border);border-radius:8px;padding:8px 12px;color:var(--text);font-size:13px;outline:none;width:200px}
.search-box:focus{border-color:var(--blue)}
.search-box::placeholder{color:var(--text3)}

/* 主表卡片 */
.mm-card{background:var(--bg2);border:1px solid var(--border2);border-radius:12px;margin-bottom:16px;overflow:hidden;transition:.2s}
.mm-card.collapsed .mm-boxes{display:none}
.mm-card.off{opacity:.6}

.mm-header{display:flex;align-items:center;gap:12px;padding:14px 16px;cursor:pointer;border-bottom:1px solid var(--border2);flex-wrap:wrap}
.mm-header:hover{background:var(--bg3)}
.mm-pid{font-size:18px;font-weight:800;color:var(--blue);min-width:50px}
.mm-symbol{font-size:15px;font-weight:700;color:#f0f6fc}
.mm-sid{font-size:11px;color:var(--text3);margin-left:2px}
.mm-tag{padding:3px 8px;border-radius:6px;font-size:11px;font-weight:600}
.mm-tag-on{background:var(--green-bg);color:var(--green)}
.mm-tag-off{background:var(--red-bg);color:var(--red)}
.mm-info{display:flex;gap:14px;flex-wrap:wrap;flex:1;justify-content:flex-end}
.mm-info-item{font-size:12px;color:var(--text2)}
.mm-info-item b{color:var(--text);margin-left:2px}
.mm-toggle{cursor:pointer;font-size:16px;color:var(--text3);padding:4px 8px;user-select:none}

/* 主表详情 */
.mm-detail{display:grid;grid-template-columns:repeat(auto-fill,minmax(160px,1fr));gap:8px 16px;padding:10px 16px 14px;background:var(--bg);border-bottom:1px solid var(--border2)}
.mm-field{font-size:12px}
.mm-field .fl{font-size:10px;color:var(--text3);text-transform:uppercase;letter-spacing:.3px;margin-bottom:1px}
.mm-field .fv{font-weight:600;font-variant-numeric:tabular-nums;color:var(--text)}
.mm-field .fv.editable{cursor:pointer;border-bottom:1px dashed var(--border);padding-bottom:1px}
.mm-field .fv.editable:hover{color:var(--blue);border-color:var(--blue)}

/* Box 子表 */
.mm-boxes{padding:0 16px 14px}
.mm-boxes-title{font-size:11px;color:var(--text3);font-weight:700;letter-spacing:.5px;text-transform:uppercase;padding:10px 0 6px;border-bottom:1px solid var(--border2);margin-bottom:0}

.box-table{width:100%;border-collapse:collapse;font-size:12px}
.box-table thead th{padding:8px 10px;text-align:left;font-size:10px;font-weight:700;letter-spacing:.4px;text-transform:uppercase;color:var(--text3);background:var(--bg);border-bottom:1px solid var(--border2);white-space:nowrap;position:sticky;top:52px;z-index:5}
.box-table tbody tr{border-bottom:1px solid var(--border2);transition:.1s}
.box-table tbody tr:hover{background:var(--bg3)}
.box-table tbody tr:last-child{border-bottom:none}
.box-table td{padding:7px 10px;font-variant-numeric:tabular-nums;white-space:nowrap}
.box-table .dir-buy{color:var(--green);font-weight:700}
.box-table .dir-sell{color:var(--red);font-weight:700}
.box-table .editable{cursor:pointer;border-bottom:1px dashed var(--border);padding-bottom:1px}
.box-table .editable:hover{color:var(--blue);border-color:var(--blue)}

/* 开关样式 */
.switch{position:relative;width:36px;height:20px;display:inline-block;vertical-align:middle;cursor:pointer}
.switch input{opacity:0;width:0;height:0}
.switch .slider{position:absolute;inset:0;background:var(--bg4);border-radius:10px;transition:.3s}
.switch .slider:before{content:'';position:absolute;width:16px;height:16px;left:2px;top:2px;background:#fff;border-radius:50%;transition:.3s}
.switch input:checked+.slider{background:var(--green)}
.switch input:checked+.slider:before{transform:translateX(16px)}

/* 编辑弹窗 */
.edit-overlay{display:none;position:fixed;inset:0;background:rgba(0,0,0,.6);z-index:500;align-items:center;justify-content:center}
.edit-overlay.open{display:flex}
.edit-panel{background:var(--bg2);border:1px solid var(--border);border-radius:14px;padding:20px;width:360px;max-width:90vw}
.edit-panel h3{font-size:15px;font-weight:700;color:#f0f6fc;margin-bottom:14px}
.edit-panel label{display:block;font-size:11px;color:var(--text3);font-weight:600;text-transform:uppercase;letter-spacing:.3px;margin-bottom:4px}
.edit-panel input,.edit-panel select{width:100%;background:var(--bg);border:1px solid var(--border);border-radius:8px;padding:8px 12px;color:var(--text);font-size:13px;margin-bottom:12px;outline:none}
.edit-panel input:focus{border-color:var(--blue)}
.edit-btns{display:flex;gap:8px;justify-content:flex-end;margin-top:4px}

/* 加载 */
.loading{display:flex;align-items:center;justify-content:center;padding:60px;gap:10px;color:var(--text3)}
.spinner{width:18px;height:18px;border:2px solid var(--border);border-top-color:var(--blue);border-radius:50%;animation:spin .8s linear infinite}
@keyframes spin{to{transform:rotate(360deg)}}

/* Toast */
.toast{position:fixed;top:64px;left:50%;transform:translateX(-50%) translateY(-20px);background:#333;color:#fff;padding:8px 18px;border-radius:20px;font-size:13px;opacity:0;transition:.25s;z-index:600;pointer-events:none}
.toast.show{opacity:1;transform:translateX(-50%) translateY(0)}

/* 空状态 */
.empty{text-align:center;padding:60px 20px;color:var(--text3);font-size:15px}

@media(max-width:600px){
  .mm-info{gap:8px}
  .mm-detail{grid-template-columns:repeat(2,1fr)}
}
</style>
</head>
<body>

<div class="tab-nav">
  <a href="index.php">📊 铺单监控</a>
  <a href="services.php">🖥 业务服务监控</a>
  <a href="tools.php">🛠 工具箱</a>
  <a href="skills.php">🔌 Skills</a>
  <a href="mysql.php">🗄️ MySQL</a>
  <a href="/golang/">🐹 Go学习</a>
  <a href="mm.php" class="active">⚙️ 现货深度铺单配置</a>
  <?php if ($aclPerm['is_root']): ?><a href="acl.php">🔐 权限管理</a><?php endif; ?>
</div>

<div class="page">
  <div class="stats" id="stats">
    <div class="loading"><div class="spinner"></div>加载中...</div>
  </div>

  <div class="toolbar">
    <span class="toolbar-title">⚙️ 现货深度铺单配置管理</span>
    <input class="search-box" id="searchInput" type="search" placeholder="🔎 搜索交易对/PID..." oninput="applyFilter()" autocomplete="off">
    <button class="btn btn-ghost" onclick="toggleAll(true)">📂 全部展开</button>
    <button class="btn btn-ghost" onclick="toggleAll(false)">📁 全部折叠</button>
    <button class="btn btn-primary" onclick="loadData()">🔄 刷新</button>
  </div>

  <div id="content">
    <div class="loading"><div class="spinner"></div>加载中...</div>
  </div>
</div>

<!-- 编辑弹窗 -->
<div class="edit-overlay" id="editOverlay" onclick="if(event.target===this)closeEdit()">
  <div class="edit-panel">
    <h3 id="editTitle">编辑字段</h3>
    <label id="editLabel"></label>
    <input id="editInput" onkeydown="if(event.key==='Enter')saveEdit()">
    <div class="edit-btns">
      <button class="btn btn-ghost" onclick="closeEdit()">取消</button>
      <button class="btn btn-primary" onclick="saveEdit()">💾 保存</button>
    </div>
  </div>
</div>

<div class="toast" id="toast"></div>

<script>
let allData = {lists:[], boxes:{}};
let expanded = {};

async function loadData() {
  const content = document.getElementById('content');
  content.innerHTML = '<div class="loading"><div class="spinner"></div>加载中...</div>';
  try {
    const fd = new FormData();
    fd.append('action', 'load');
    const r = await fetch('mm.php', {method:'POST', body:fd}).then(r=>r.json());
    if (!r.ok) throw new Error(r.error || '加载失败');
    allData = {lists: r.lists, boxes: r.boxes};
    renderStats();
    renderCards();
  } catch(e) {
    content.innerHTML = `<div class="empty">❌ ${e.message}</div>`;
  }
}

function renderStats() {
  const lists = allData.lists;
  const onCnt = lists.filter(function(l){return l.status == 1;}).length;
  const offCnt = lists.length - onCnt;
  let totalBoxes = 0;
  for (var pid in allData.boxes) totalBoxes += allData.boxes[pid].length;

  document.getElementById('stats').innerHTML = `
    <div class="s-card"><div class="s-label">做市策略总数</div><div class="s-val" style="color:var(--blue)">${lists.length}</div></div>
    <div class="s-card"><div class="s-label">已开启</div><div class="s-val" style="color:var(--green)">${onCnt}</div></div>
    <div class="s-card"><div class="s-label">已关闭</div><div class="s-val" style="color:var(--red)">${offCnt}</div></div>
    <div class="s-card"><div class="s-label">Box 层数</div><div class="s-val" style="color:var(--purple)">${totalBoxes}</div></div>
  `;
}

function renderCards() {
  const lists = allData.lists;
  const search = (document.getElementById('searchInput').value || '').toLowerCase();
  const content = document.getElementById('content');

  if (!lists.length) {
    content.innerHTML = '<div class="empty">暂无现货深度铺单配置数据</div>';
    return;
  }

  let html = '';
  lists.forEach(function(item) {
    const name = (item.name || item.symbol || '').toUpperCase();
    const pid = item.id || item.pid || '';
    const sid = item.symbol_id || '';
    if (search && name.toLowerCase().indexOf(search) === -1 && String(pid).indexOf(search) === -1) return;

    const isOn = (item.status == 1);
    const isExp = expanded[pid] !== false;
    const boxes = allData.boxes[pid] || [];

    html += '<div class="mm-card ' + (isExp ? '' : 'collapsed') + (isOn ? '' : ' off') + '" data-pid="' + pid + '">';

    // 头部
    html += '<div class="mm-header" onclick="toggleCard(' + pid + ')">';
    html += '<span class="mm-pid">#' + pid + '</span>';
    html += '<span class="mm-symbol">' + esc(name) + '</span>';
    if (sid) html += '<span class="mm-sid">(SID:' + sid + ')</span>';
    html += '<span class="mm-tag ' + (isOn ? 'mm-tag-on' : 'mm-tag-off') + '">' + (isOn ? '● 运行中' : '● 已关闭') + '</span>';
    html += '<div class="mm-info">';
    if (item.account_flag != null) html += '<span class="mm-info-item">账户<b>' + esc(item.account_flag) + '</b></span>';
    if (item.gap != null) html += '<span class="mm-info-item">Gap<b>' + item.gap + '%</b></span>';
    if (item.contract_multiple != null) html += '<span class="mm-info-item">合约系数<b>' + item.contract_multiple + '</b></span>';
    if (item.step != null) html += '<span class="mm-info-item">步长<b>' + item.step + '</b></span>';
    if (item.price_precision != null) html += '<span class="mm-info-item">价格精度<b>' + item.price_precision + '</b></span>';
    if (item.qty_precision != null) html += '<span class="mm-info-item">数量精度<b>' + item.qty_precision + '</b></span>';
    html += '</div>';
    html += '<span class="mm-toggle">' + (isExp ? '▼' : '▶') + '</span>';
    html += '</div>';

    // 详情字段
    html += '<div class="mm-detail">';
    var skipFields = {id:1, pid:1, name:1, symbol:1, symbol_id:1, status:1};
    for (var key in item) {
      if (skipFields[key]) continue;
      html += '<div class="mm-field">';
      html += '<div class="fl">' + esc(key) + '</div>';
      html += '<div class="fv editable" onclick="openEdit(\'list\','+pid+',\'' + esc(key) + '\',this)" title="点击编辑">' + fmtVal(item[key]) + '</div>';
      html += '</div>';
    }
    html += '</div>';

    // Box 子表
    html += '<div class="mm-boxes">';
    if (boxes.length) {
      html += '<div class="mm-boxes-title">📦 Box 配置层 (' + boxes.length + '层)</div>';
      // 获取所有 box 字段
      var boxKeys = [];
      var boxSkip = {id:1, pid:1};
      for (var bk in boxes[0]) {
        if (!boxSkip[bk]) boxKeys.push(bk);
      }
      html += '<div style="overflow-x:auto"><table class="box-table"><thead><tr>';
      html += '<th>ID</th>';
      boxKeys.forEach(function(k){ html += '<th>' + esc(k) + '</th>'; });
      html += '</tr></thead><tbody>';
      boxes.forEach(function(box) {
        html += '<tr>';
        html += '<td style="color:var(--text3)">' + box.id + '</td>';
        boxKeys.forEach(function(k) {
          var val = box[k];
          var cls = '';
          if (k === 'direction') {
            var dirNum = parseInt(val);
            cls = (dirNum === 1 || String(val).toLowerCase() === 'buy') ? 'dir-buy' : 'dir-sell';
            val = (dirNum === 1 || String(val).toLowerCase() === 'buy') ? '买盘' : '卖盘';
            html += '<td class="' + cls + '">' + val + '</td>';
          } else if (k === 'status') {
            var isBoxOn = (val == 1);
            html += '<td><label class="switch"><input type="checkbox" ' + (isBoxOn?'checked':'') + ' onchange="quickToggle(\'box\',' + box.id + ',\'status\',this.checked?1:0)"><span class="slider"></span></label></td>';
          } else {
            html += '<td><span class="editable" onclick="openEdit(\'box\',' + box.id + ',\'' + esc(k) + '\',this)">' + fmtVal(val) + '</span></td>';
          }
        });
        html += '</tr>';
      });
      html += '</tbody></table></div>';
    } else {
      html += '<div style="padding:16px;text-align:center;color:var(--text3);font-size:13px">暂无 Box 配置</div>';
    }
    html += '</div>';

    html += '</div>';
  });

  if (!html) html = '<div class="empty">未找到匹配的现货深度铺单配置</div>';
  content.innerHTML = html;
}

function esc(s) { var d=document.createElement('div');d.textContent=s;return d.innerHTML; }
function fmtVal(v) { return (v === null || v === undefined) ? '<span style="color:var(--text3)">NULL</span>' : esc(String(v)); }

function toggleCard(pid) {
  expanded[pid] = expanded[pid] === false ? true : (expanded[pid] ? false : false);
  renderCards();
}
function toggleAll(open) {
  allData.lists.forEach(function(l){ expanded[l.id || l.pid] = open; });
  renderCards();
}
function applyFilter() { renderCards(); }

// 编辑功能
var editState = {};
function openEdit(table, id, field, el) {
  event.stopPropagation();
  editState = {table:table, id:id, field:field};
  document.getElementById('editTitle').textContent = (table==='list'?'做市策略':'Box') + ' #' + id;
  document.getElementById('editLabel').textContent = field;
  var cur = el.textContent;
  if (cur === 'NULL') cur = '';
  document.getElementById('editInput').value = cur;
  document.getElementById('editOverlay').classList.add('open');
  setTimeout(function(){ document.getElementById('editInput').focus(); }, 100);
}
function closeEdit() {
  document.getElementById('editOverlay').classList.remove('open');
  editState = {};
}
async function saveEdit() {
  var val = document.getElementById('editInput').value;
  var fd = new FormData();
  fd.append('action', editState.table === 'list' ? 'update_list' : 'update_box');
  fd.append('id', editState.id);
  fd.append('field', editState.field);
  fd.append('value', val);
  try {
    var r = await fetch('mm.php', {method:'POST', body:fd}).then(function(r){return r.json();});
    if (!r.ok) throw new Error(r.error);
    showToast('✅ 已保存');
    closeEdit();
    loadData();
  } catch(e) {
    showToast('❌ ' + e.message);
  }
}

async function quickToggle(table, id, field, val) {
  var fd = new FormData();
  fd.append('action', table === 'list' ? 'update_list' : 'update_box');
  fd.append('id', id);
  fd.append('field', field);
  fd.append('value', val);
  try {
    var r = await fetch('mm.php', {method:'POST', body:fd}).then(function(r){return r.json();});
    if (!r.ok) throw new Error(r.error);
    showToast('✅ 开关已更新');
    loadData();
  } catch(e) {
    showToast('❌ ' + e.message);
  }
}

function showToast(msg) {
  var t = document.getElementById('toast');
  t.textContent = msg;
  t.classList.add('show');
  setTimeout(function(){ t.classList.remove('show'); }, 2000);
}

loadData();
</script>
</body>
</html>
