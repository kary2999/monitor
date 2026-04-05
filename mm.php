<?php
/**
 * 现货深度铺单配置管理 - spot_market_making_list / spot_market_making_box
 */
require_once __DIR__ . '/acl_check.php';
session_start();
$aclPerm = checkIpPermission();

function getMMPdo(): PDO {
    $file = __DIR__ . '/acl.json';
    if (!file_exists($file)) {
        throw new RuntimeException('acl.json 不存在');
    }
    $acl = json_decode(file_get_contents($file), true);
    if (empty($acl['mysql_config']) || count($acl['mysql_config']) < 5) {
        throw new RuntimeException('acl.json 缺少 mysql_config');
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
            $lists = $pdo->query("SELECT * FROM spot_market_making_list ORDER BY pid")->fetchAll(PDO::FETCH_ASSOC);
            $boxes = $pdo->query("SELECT * FROM spot_market_making_box ORDER BY pid, direction, dom")->fetchAll(PDO::FETCH_ASSOC);
            $boxMap = [];
            foreach ($boxes as $b) {
                $boxMap[$b['pid']][] = $b;
            }
            echo json_encode(['ok' => true, 'lists' => $lists, 'boxes' => $boxMap], JSON_UNESCAPED_UNICODE);
            exit;
        }

        if ($action === 'update_list') {
            $pid = (int)$_POST['pid'];
            $field = preg_replace('/[^a-z0-9_]/i', '', $_POST['field']);
            $value = $_POST['value'];
            $stmt = $pdo->prepare("UPDATE spot_market_making_list SET `{$field}` = :val WHERE pid = :pid");
            $stmt->execute([':val' => $value, ':pid' => $pid]);
            echo json_encode(['ok' => true, 'affected' => $stmt->rowCount()]);
            exit;
        }

        if ($action === 'update_box') {
            $boxId = (int)$_POST['box_id'];
            $field = preg_replace('/[^a-z0-9_]/i', '', $_POST['field']);
            $value = $_POST['value'];
            $stmt = $pdo->prepare("UPDATE spot_market_making_box SET `{$field}` = :val WHERE box_id = :bid");
            $stmt->execute([':val' => $value, ':bid' => $boxId]);
            echo json_encode(['ok' => true, 'affected' => $stmt->rowCount()]);
            exit;
        }

        echo json_encode(['ok' => false, 'error' => '未知操作']);
    } catch (Exception $e) {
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
<title>现货深度铺单配置</title>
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

.stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:10px;margin-bottom:20px}
.s-card{background:var(--bg2);border:1px solid var(--border2);border-radius:10px;padding:12px 14px}
.s-label{font-size:10px;font-weight:700;letter-spacing:.5px;text-transform:uppercase;color:var(--text3);margin-bottom:4px}
.s-val{font-size:22px;font-weight:800;font-variant-numeric:tabular-nums;line-height:1}

.toolbar{display:flex;align-items:center;gap:10px;margin-bottom:14px;flex-wrap:wrap}
.toolbar-title{font-size:16px;font-weight:700;color:#f0f6fc;flex:1}
.btn{padding:7px 16px;border-radius:8px;border:none;cursor:pointer;font-size:13px;font-weight:600;transition:.15s}
.btn-primary{background:#1f6feb;color:#fff}.btn-primary:hover{background:#388bfd}
.btn-ghost{background:var(--bg3);border:1px solid var(--border);color:var(--text2)}.btn-ghost:hover{color:var(--text)}
.search-box{background:var(--bg2);border:1px solid var(--border);border-radius:8px;padding:8px 12px;color:var(--text);font-size:13px;outline:none;width:200px}
.search-box:focus{border-color:var(--blue)}
.search-box::placeholder{color:var(--text3)}

/* 策略卡片 */
.mm-card{background:var(--bg2);border:1px solid var(--border2);border-radius:12px;margin-bottom:16px;overflow:hidden;transition:.2s}
.mm-card.collapsed .mm-body{display:none}
.mm-card.off{opacity:.55}

.mm-header{display:flex;align-items:center;gap:10px;padding:14px 16px;cursor:pointer;flex-wrap:wrap}
.mm-header:hover{background:rgba(255,255,255,.03)}
.mm-pid{font-size:20px;font-weight:800;color:var(--blue);min-width:60px}
.mm-symbol{font-size:16px;font-weight:700;color:#f0f6fc}
.mm-sid{font-size:11px;color:var(--text3);margin-left:4px}
.mm-tag{padding:3px 10px;border-radius:6px;font-size:11px;font-weight:700}
.mm-tag-on{background:var(--green-bg);color:var(--green)}
.mm-tag-off{background:var(--red-bg);color:var(--red)}
.mm-tag-hedge{background:var(--blue-bg);color:var(--blue)}
.mm-tag-self{background:#2d1f3d;color:var(--purple)}
.mm-spacer{flex:1}
.mm-info{display:flex;gap:10px;flex-wrap:wrap;align-items:center}
.mm-chip{padding:3px 8px;border-radius:6px;font-size:11px;background:var(--bg3);color:var(--text2)}
.mm-chip b{color:var(--text)}
.mm-toggle{font-size:14px;color:var(--text3);padding:4px 8px;user-select:none}

/* 参数详情网格 */
.mm-params{display:grid;grid-template-columns:repeat(auto-fill,minmax(180px,1fr));gap:6px 14px;padding:10px 16px 14px;background:var(--bg);border-top:1px solid var(--border2);border-bottom:1px solid var(--border2)}
.param{font-size:12px;padding:4px 0}
.param .pl{font-size:10px;color:var(--text3);letter-spacing:.3px;margin-bottom:1px}
.param .pv{font-weight:600;font-variant-numeric:tabular-nums;color:var(--text)}
.param .pv.editable{cursor:pointer;border-bottom:1px dashed var(--border);display:inline-block}
.param .pv.editable:hover{color:var(--blue);border-color:var(--blue)}

/* Box 表格 */
.mm-boxes{padding:12px 16px 14px}
.mm-boxes-title{font-size:11px;color:var(--text3);font-weight:700;letter-spacing:.5px;text-transform:uppercase;padding-bottom:8px}

.box-tbl{width:100%;border-collapse:collapse;font-size:12px}
.box-tbl thead th{padding:8px 10px;text-align:left;font-size:10px;font-weight:700;letter-spacing:.4px;text-transform:uppercase;color:var(--text3);background:var(--bg);border-bottom:1px solid var(--border2);white-space:nowrap}
.box-tbl tbody tr{border-bottom:1px solid var(--border2);transition:.1s}
.box-tbl tbody tr:hover{background:var(--bg3)}
.box-tbl tbody tr:last-child{border-bottom:none}
.box-tbl td{padding:7px 10px;font-variant-numeric:tabular-nums;white-space:nowrap}
.dir-buy{color:var(--green);font-weight:700}
.dir-sell{color:var(--red);font-weight:700}
.editable{cursor:pointer;border-bottom:1px dashed var(--border);padding-bottom:1px;display:inline-block}
.editable:hover{color:var(--blue);border-color:var(--blue)}

/* 开关 */
.sw{position:relative;width:36px;height:20px;display:inline-block;vertical-align:middle;cursor:pointer}
.sw input{opacity:0;width:0;height:0}
.sw .sl{position:absolute;inset:0;background:var(--bg4);border-radius:10px;transition:.3s}
.sw .sl:before{content:'';position:absolute;width:16px;height:16px;left:2px;top:2px;background:#fff;border-radius:50%;transition:.3s}
.sw input:checked+.sl{background:var(--green)}
.sw input:checked+.sl:before{transform:translateX(16px)}

/* 编辑弹窗 */
.edit-mask{display:none;position:fixed;inset:0;background:rgba(0,0,0,.6);z-index:500;align-items:center;justify-content:center}
.edit-mask.open{display:flex}
.edit-box{background:var(--bg2);border:1px solid var(--border);border-radius:14px;padding:20px;width:380px;max-width:90vw}
.edit-box h3{font-size:15px;font-weight:700;color:#f0f6fc;margin-bottom:14px}
.edit-box label{display:block;font-size:11px;color:var(--text3);font-weight:600;letter-spacing:.3px;margin-bottom:4px}
.edit-box input,.edit-box textarea{width:100%;background:var(--bg);border:1px solid var(--border);border-radius:8px;padding:8px 12px;color:var(--text);font-size:13px;margin-bottom:12px;outline:none;font-family:inherit}
.edit-box textarea{min-height:60px;resize:vertical}
.edit-box input:focus,.edit-box textarea:focus{border-color:var(--blue)}
.edit-btns{display:flex;gap:8px;justify-content:flex-end;margin-top:4px}

.loading{display:flex;align-items:center;justify-content:center;padding:60px;gap:10px;color:var(--text3)}
.spinner{width:18px;height:18px;border:2px solid var(--border);border-top-color:var(--blue);border-radius:50%;animation:spin .8s linear infinite}
@keyframes spin{to{transform:rotate(360deg)}}
.toast{position:fixed;top:64px;left:50%;transform:translateX(-50%) translateY(-20px);background:#333;color:#fff;padding:8px 18px;border-radius:20px;font-size:13px;opacity:0;transition:.25s;z-index:600;pointer-events:none}
.toast.show{opacity:1;transform:translateX(-50%) translateY(0)}
.empty{text-align:center;padding:60px 20px;color:var(--text3);font-size:15px}
@media(max-width:600px){.mm-params{grid-template-columns:1fr 1fr}}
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
  <div class="stats" id="stats"><div class="loading"><div class="spinner"></div>加载中...</div></div>

  <div class="toolbar">
    <span class="toolbar-title">⚙️ 现货深度铺单配置</span>
    <input class="search-box" id="searchInput" type="search" placeholder="🔎 搜索交易对/PID..." oninput="render()" autocomplete="off">
    <button class="btn btn-ghost" onclick="toggleAll(true)">📂 全部展开</button>
    <button class="btn btn-ghost" onclick="toggleAll(false)">📁 全部折叠</button>
    <button class="btn btn-primary" onclick="loadData()">🔄 刷新</button>
  </div>

  <div id="content"><div class="loading"><div class="spinner"></div>加载中...</div></div>
</div>

<div class="edit-mask" id="editMask" onclick="if(event.target===this)closeEdit()">
  <div class="edit-box">
    <h3 id="editTitle">编辑</h3>
    <label id="editLabel"></label>
    <input id="editInput" onkeydown="if(event.key==='Enter')saveEdit()">
    <div class="edit-btns">
      <button class="btn btn-ghost" onclick="closeEdit()">取消</button>
      <button class="btn btn-primary" id="editSaveBtn" onclick="saveEdit()">💾 保存</button>
    </div>
  </div>
</div>
<div class="toast" id="toast"></div>

<script>
var D = {lists:[], boxes:{}};
var expanded = {};

// 字段中文名映射
var LIST_LABELS = {
  pid:'PID', symbol_id:'交易对ID', symbol:'交易对', status:'开关',
  maker_tag:'账户标记', api_agent_host:'API代理地址',
  unilateral_limit:'敞单限额', hedge_mode:'对冲模式',
  depth_optimization:'深度优化', show_name:'展示名称',
  benchmark_exchange:'对标交易所', strategy:'策略',
  benchmark_type:'对标方式', trading_gap:'Gap%',
  contract_ratio:'合约系数', is_knock:'敲单',
  knock_data:'敲单配置', not_hedge_number:'不对冲笔数',
  paving_ratio:'铺单比', price_step:'步长',
  price_precision:'价格精度', number_precision:'数量精度',
  created_at:'创建时间', updated_at:'更新时间'
};
var BOX_LABELS = {
  box_id:'BoxID', pid:'PID', direction:'方向', dom:'层',
  trust_num:'委笔数', price_float:'价格区间',
  number_float:'固量区间', change_trust_num:'变笔数',
  change_number_float:'变量区间', change_survival_time:'过期时间',
  status:'开关', created_at:'创建时间', updated_at:'更新时间'
};
var STRATEGY_MAP = {1:'平均', 2:'递增', 3:'递减'};
var BENCH_TYPE_MAP = {0:'对标系数价', 1:'对标系数价(1)', 2:'对标价格'};

function label(map, key) { return map[key] || key; }
function esc(s) { var d=document.createElement('div');d.textContent=s;return d.innerHTML; }

async function loadData() {
  document.getElementById('content').innerHTML = '<div class="loading"><div class="spinner"></div>加载中...</div>';
  try {
    var fd = new FormData(); fd.append('action','load');
    var r = await fetch('mm.php',{method:'POST',body:fd}).then(function(r){return r.json();});
    if (!r.ok) throw new Error(r.error);
    D = {lists:r.lists, boxes:r.boxes};
    renderStats();
    render();
  } catch(e) {
    document.getElementById('content').innerHTML = '<div class="empty">❌ '+esc(e.message)+'</div>';
  }
}

function renderStats() {
  var l=D.lists, on=0, off=0, totalBox=0;
  l.forEach(function(x){x.status==1?on++:off++;});
  for(var p in D.boxes) totalBox+=D.boxes[p].length;
  document.getElementById('stats').innerHTML =
    '<div class="s-card"><div class="s-label">策略总数</div><div class="s-val" style="color:var(--blue)">'+l.length+'</div></div>'+
    '<div class="s-card"><div class="s-label">已开启</div><div class="s-val" style="color:var(--green)">'+on+'</div></div>'+
    '<div class="s-card"><div class="s-label">已关闭</div><div class="s-val" style="color:var(--red)">'+off+'</div></div>'+
    '<div class="s-card"><div class="s-label">Box 总层数</div><div class="s-val" style="color:var(--purple)">'+totalBox+'</div></div>';
}

function render() {
  var q = (document.getElementById('searchInput').value||'').toLowerCase();
  var html = '';
  D.lists.forEach(function(item) {
    var sym = (item.symbol||'').toUpperCase().replace('_','/');
    var pid = item.pid;
    if (q && sym.toLowerCase().indexOf(q)===-1 && String(pid).indexOf(q)===-1 && (item.show_name||'').toLowerCase().indexOf(q)===-1) return;
    var isOn = item.status==1;
    var isExp = expanded[pid] !== false;
    var boxes = D.boxes[pid] || [];
    var isHedge = item.hedge_mode==1;

    html += '<div class="mm-card'+(isExp?'':' collapsed')+(isOn?'':' off')+'" data-pid="'+pid+'">';

    // 头部
    html += '<div class="mm-header" onclick="toggle('+pid+')">';
    html += '<span class="mm-pid">#'+pid+'</span>';
    html += '<span class="mm-symbol">'+esc(sym)+'</span>';
    if (item.show_name) html += '<span class="mm-sid">('+esc(item.show_name)+' · SID:'+item.symbol_id+')</span>';
    html += '<span class="mm-tag '+(isOn?'mm-tag-on':'mm-tag-off')+'">'+(isOn?'● 运行中':'● 已关闭')+'</span>';
    html += '<span class="mm-tag '+(isHedge?'mm-tag-hedge':'mm-tag-self')+'">'+(isHedge?'对冲':'自主做市')+'</span>';
    html += '<span class="mm-spacer"></span>';
    html += '<div class="mm-info">';
    html += '<span class="mm-chip">对标 <b>'+esc(item.benchmark_exchange)+'</b></span>';
    html += '<span class="mm-chip">策略 <b>'+(STRATEGY_MAP[item.strategy]||item.strategy)+'</b></span>';
    html += '<span class="mm-chip">Gap <b>'+item.trading_gap+'%</b></span>';
    html += '<span class="mm-chip">合约系数 <b>'+item.contract_ratio+'</b></span>';
    html += '<span class="mm-chip">铺单比 <b>'+esc(item.paving_ratio)+'</b></span>';
    html += '</div>';
    html += '<span class="mm-toggle">'+(isExp?'▼':'▶')+'</span>';
    html += '</div>';

    // 参数网格
    html += '<div class="mm-params">';
    var paramKeys = ['maker_tag','api_agent_host','unilateral_limit','benchmark_exchange','benchmark_type','strategy','trading_gap','contract_ratio','paving_ratio','price_step','price_precision','number_precision','depth_optimization','hedge_mode','is_knock','knock_data','not_hedge_number'];
    paramKeys.forEach(function(k) {
      var v = item[k];
      var display = v;
      if (k==='strategy') display = (STRATEGY_MAP[v]||v) + ' ('+v+')';
      else if (k==='benchmark_type') display = (BENCH_TYPE_MAP[v]||v);
      else if (k==='hedge_mode') display = v==1?'✅ 对冲':'❌ 关闭';
      else if (k==='depth_optimization') display = v==1?'✅ 开启':'❌ 关闭';
      else if (k==='is_knock') display = v==1?'✅ 开启':'❌ 关闭';
      else if (k==='status') display = v==1?'✅ 运行':'❌ 停止';
      else if (v===null||v===undefined) display = '—';
      html += '<div class="param"><div class="pl">'+label(LIST_LABELS,k)+'</div>';
      html += '<div class="pv editable" onclick="event.stopPropagation();openListEdit('+pid+',\''+k+'\',this)">'+esc(String(display))+'</div></div>';
    });
    html += '<div class="param"><div class="pl">创建时间</div><div class="pv" style="color:var(--text3)">'+esc(item.created_at||'')+'</div></div>';
    html += '<div class="param"><div class="pl">更新时间</div><div class="pv" style="color:var(--text3)">'+esc(item.updated_at||'')+'</div></div>';
    html += '</div>';

    // Box 子表
    html += '<div class="mm-boxes">';
    if (boxes.length) {
      // 按方向分组
      var sellBoxes = boxes.filter(function(b){return b.direction==-1||b.direction=='-1';});
      var buyBoxes  = boxes.filter(function(b){return b.direction==1||b.direction=='1';});

      html += '<div class="mm-boxes-title">📦 Box 配置层 · 卖盘 '+sellBoxes.length+' 层 / 买盘 '+buyBoxes.length+' 层 · 共 '+boxes.length+' 层</div>';
      html += '<div style="overflow-x:auto"><table class="box-tbl"><thead><tr>';
      html += '<th>方向</th><th>层</th><th>委笔数</th><th>价格区间</th><th>固量区间</th><th>变笔数</th><th>变量区间</th><th>过期时间</th><th>开关</th><th>更新时间</th>';
      html += '</tr></thead><tbody>';

      boxes.forEach(function(box) {
        var dir = (box.direction==-1||box.direction=='-1');
        html += '<tr>';
        html += '<td class="'+(dir?'dir-sell':'dir-buy')+'">'+(dir?'卖盘':'买盘')+'</td>';
        html += '<td style="font-weight:700">'+box.dom+'</td>';
        html += '<td><span class="editable" onclick="openBoxEdit('+box.box_id+',\'trust_num\',this)">'+box.trust_num+'</span></td>';
        html += '<td><span class="editable" onclick="openBoxEdit('+box.box_id+',\'price_float\',this)">'+esc(box.price_float)+'</span></td>';
        html += '<td><span class="editable" onclick="openBoxEdit('+box.box_id+',\'number_float\',this)">'+esc(box.number_float)+'</span></td>';
        html += '<td><span class="editable" onclick="openBoxEdit('+box.box_id+',\'change_trust_num\',this)">'+box.change_trust_num+'</span></td>';
        html += '<td><span class="editable" onclick="openBoxEdit('+box.box_id+',\'change_number_float\',this)">'+esc(box.change_number_float)+'</span></td>';
        html += '<td><span class="editable" onclick="openBoxEdit('+box.box_id+',\'change_survival_time\',this)">'+esc(box.change_survival_time)+'</span></td>';
        html += '<td><label class="sw"><input type="checkbox" '+(box.status==1?'checked':'')+' onchange="quickToggle(\'box\','+box.box_id+',this.checked?1:0)"><span class="sl"></span></label></td>';
        html += '<td style="color:var(--text3);font-size:11px">'+esc(box.updated_at||'')+'</td>';
        html += '</tr>';
      });
      html += '</tbody></table></div>';
    } else {
      html += '<div style="padding:16px;text-align:center;color:var(--text3)">暂无 Box 配置</div>';
    }
    html += '</div>';
    html += '</div>';
  });

  document.getElementById('content').innerHTML = html || '<div class="empty">未找到匹配的配置</div>';
}

function toggle(pid) { expanded[pid] = expanded[pid]===false; render(); }
function toggleAll(open) { D.lists.forEach(function(l){expanded[l.pid]=open;}); render(); }

// ========== 编辑 ==========
var editCtx = {};

function openListEdit(pid, field, el) {
  editCtx = {type:'list', pid:pid, field:field};
  document.getElementById('editTitle').textContent = '编辑策略 #'+pid;
  document.getElementById('editLabel').textContent = label(LIST_LABELS,field);
  var cur = el.textContent; if (cur==='—') cur='';
  document.getElementById('editInput').value = cur;
  document.getElementById('editMask').classList.add('open');
  setTimeout(function(){document.getElementById('editInput').focus();},100);
}

function openBoxEdit(boxId, field, el) {
  editCtx = {type:'box', box_id:boxId, field:field};
  document.getElementById('editTitle').textContent = '编辑 Box #'+boxId;
  document.getElementById('editLabel').textContent = label(BOX_LABELS,field);
  document.getElementById('editInput').value = el.textContent;
  document.getElementById('editMask').classList.add('open');
  setTimeout(function(){document.getElementById('editInput').focus();},100);
}

function closeEdit() { document.getElementById('editMask').classList.remove('open'); editCtx={}; }

async function saveEdit() {
  var btn = document.getElementById('editSaveBtn');
  btn.disabled=true; btn.textContent='保存中...';
  var fd = new FormData();
  fd.append('value', document.getElementById('editInput').value);
  if (editCtx.type==='list') {
    fd.append('action','update_list');
    fd.append('pid', editCtx.pid);
    fd.append('field', editCtx.field);
  } else {
    fd.append('action','update_box');
    fd.append('box_id', editCtx.box_id);
    fd.append('field', editCtx.field);
  }
  try {
    var r = await fetch('mm.php',{method:'POST',body:fd}).then(function(r){return r.json();});
    if (!r.ok) throw new Error(r.error);
    toast('✅ 已保存');
    closeEdit();
    loadData();
  } catch(e) { toast('❌ '+e.message); }
  btn.disabled=false; btn.textContent='💾 保存';
}

async function quickToggle(type, id, val) {
  var fd = new FormData();
  fd.append('action', type==='list'?'update_list':'update_box');
  fd.append('field','status');
  fd.append('value', val);
  if (type==='list') fd.append('pid',id); else fd.append('box_id',id);
  try {
    var r = await fetch('mm.php',{method:'POST',body:fd}).then(function(r){return r.json();});
    if (!r.ok) throw new Error(r.error);
    toast('✅ 开关已切换');
    loadData();
  } catch(e) { toast('❌ '+e.message); }
}

function toast(msg) {
  var t=document.getElementById('toast');
  t.textContent=msg; t.classList.add('show');
  setTimeout(function(){t.classList.remove('show');},2000);
}

loadData();
</script>
</body>
</html>
