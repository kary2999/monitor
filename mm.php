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

/* 顶部导航 */
.tab-nav{background:var(--bg2);border-bottom:1px solid var(--border);display:flex;overflow-x:auto;scrollbar-width:none;position:sticky;top:0;z-index:100}
.tab-nav::-webkit-scrollbar{display:none}
.tab-nav a{flex-shrink:0;padding:14px 20px;font-size:14px;font-weight:600;color:var(--text2);text-decoration:none;border-bottom:2px solid transparent;transition:.15s;white-space:nowrap}
.tab-nav a.active{color:var(--blue);border-color:var(--blue)}
.tab-nav a:hover{color:var(--text)}

.page{max-width:1400px;margin:0 auto;padding:20px 16px 80px}

/* 主布局：左侧列表 + 右侧详情 */
.main-layout{display:flex;gap:16px;min-height:calc(100vh - 120px)}

/* 左侧策略列表 */
.sidebar{width:260px;flex-shrink:0;display:flex;flex-direction:column;background:var(--bg2);border:1px solid var(--border2);border-radius:12px;overflow:hidden}
.sidebar-header{padding:12px;border-bottom:1px solid var(--border2)}
.sidebar-search{width:100%;background:var(--bg);border:1px solid var(--border);border-radius:8px;padding:8px 10px;color:var(--text);font-size:12px;outline:none}
.sidebar-search:focus{border-color:var(--blue)}
.sidebar-search::placeholder{color:var(--text3)}
.sidebar-filters{display:flex;gap:4px;margin-top:8px}
.sf-btn{flex:1;padding:5px 0;border-radius:6px;font-size:11px;font-weight:600;text-align:center;cursor:pointer;border:1px solid var(--border);background:var(--bg3);color:var(--text3);transition:.15s}
.sf-btn:hover{color:var(--text)}
.sf-btn.active{border-color:var(--blue);color:var(--blue);background:var(--blue-bg)}
.sf-btn.sf-on.active{border-color:var(--green);color:var(--green);background:var(--green-bg)}
.sf-btn.sf-off.active{border-color:var(--red);color:var(--red);background:var(--red-bg)}
.sidebar-count{font-size:10px;color:var(--text3);padding:6px 12px;border-bottom:1px solid var(--border2)}

.sidebar-list{flex:1;overflow-y:auto;scrollbar-width:thin;scrollbar-color:var(--bg4) transparent}
.sidebar-list::-webkit-scrollbar{width:4px}
.sidebar-list::-webkit-scrollbar-thumb{background:var(--bg4);border-radius:2px}

.pid-item{display:flex;align-items:center;gap:8px;padding:10px 12px;cursor:pointer;border-bottom:1px solid var(--border2);transition:.1s;font-size:12px}
.pid-item:hover{background:var(--bg3)}
.pid-item.active{background:var(--blue-bg);border-left:3px solid var(--blue)}
.pid-item.off{opacity:.5}
.pid-item .dot{width:7px;height:7px;border-radius:50%;flex-shrink:0}
.pid-item .dot.on{background:var(--green)}
.pid-item .dot.off{background:var(--red)}
.pid-item .item-info{flex:1;min-width:0}
.pid-item .item-sym{font-weight:700;color:var(--text);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.pid-item .item-meta{font-size:10px;color:var(--text3);margin-top:1px}
.pid-item .item-pid{font-size:10px;color:var(--text3);flex-shrink:0}

/* 右侧详情 */
.detail-pane{flex:1;min-width:0}

/* 工具栏 */
.toolbar{display:flex;align-items:center;gap:10px;margin-bottom:14px;flex-wrap:wrap}
.toolbar-title{font-size:16px;font-weight:700;color:#f0f6fc;flex:1}
.btn{padding:7px 16px;border-radius:8px;border:none;cursor:pointer;font-size:13px;font-weight:600;transition:.15s}
.btn-primary{background:#1f6feb;color:#fff}.btn-primary:hover{background:#388bfd}
.btn-ghost{background:var(--bg3);border:1px solid var(--border);color:var(--text2)}.btn-ghost:hover{color:var(--text)}

/* 移动端：侧栏变顶部 */
@media(max-width:768px){
  .main-layout{flex-direction:column}
  .sidebar{width:100%;max-height:200px}
  .sidebar-list{max-height:120px}
}

/* 策略信息头 */
.info-bar{background:var(--bg2);border:1px solid var(--border2);border-radius:12px;padding:16px 20px;margin-bottom:16px;display:flex;align-items:center;gap:14px;flex-wrap:wrap}
.info-sym{font-size:22px;font-weight:800;color:#f0f6fc}
.info-sid{font-size:12px;color:var(--text3)}
.info-tag{padding:4px 12px;border-radius:6px;font-size:12px;font-weight:700}
.info-tag-on{background:var(--green-bg);color:var(--green)}
.info-tag-off{background:var(--red-bg);color:var(--red)}
.info-tag-hedge{background:var(--blue-bg);color:var(--blue)}
.info-tag-self{background:#2d1f3d;color:var(--purple)}
.info-spacer{flex:1}
.info-switch{display:flex;align-items:center;gap:6px;font-size:12px;color:var(--text2)}

/* 参数表格 */
.params-card{background:var(--bg2);border:1px solid var(--border2);border-radius:12px;margin-bottom:16px;overflow:hidden}
.params-title{font-size:12px;font-weight:700;color:var(--text3);letter-spacing:.5px;text-transform:uppercase;padding:12px 20px 8px}
.params-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:0;padding:0 6px 10px}
.param{padding:8px 14px;font-size:12px}
.param .pl{font-size:10px;color:var(--text3);letter-spacing:.3px;margin-bottom:2px}
.param .pv{font-weight:600;font-variant-numeric:tabular-nums;color:var(--text)}
.param .pv.editable{cursor:pointer;border-bottom:1px dashed var(--border);display:inline-block}
.param .pv.editable:hover{color:var(--blue);border-color:var(--blue)}

/* Box 表格 */
.box-card{background:var(--bg2);border:1px solid var(--border2);border-radius:12px;overflow:hidden}
.box-title{font-size:12px;font-weight:700;color:var(--text3);letter-spacing:.5px;text-transform:uppercase;padding:12px 20px 8px;display:flex;align-items:center;gap:10px}
.box-count{padding:2px 8px;border-radius:10px;font-size:11px;font-weight:700}
.box-count-sell{background:var(--red-bg);color:var(--red)}
.box-count-buy{background:var(--green-bg);color:var(--green)}

.box-tbl{width:100%;border-collapse:collapse;font-size:12px}
.box-tbl thead th{padding:9px 12px;text-align:left;font-size:10px;font-weight:700;letter-spacing:.4px;text-transform:uppercase;color:var(--text3);background:var(--bg);border-bottom:1px solid var(--border2);white-space:nowrap}
.box-tbl tbody tr{border-bottom:1px solid var(--border2);transition:.1s}
.box-tbl tbody tr:hover{background:var(--bg3)}
.box-tbl tbody tr:last-child{border-bottom:none}
.box-tbl td{padding:8px 12px;font-variant-numeric:tabular-nums;white-space:nowrap}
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
.edit-box input{width:100%;background:var(--bg);border:1px solid var(--border);border-radius:8px;padding:8px 12px;color:var(--text);font-size:13px;margin-bottom:12px;outline:none}
.edit-box input:focus{border-color:var(--blue)}
.edit-btns{display:flex;gap:8px;justify-content:flex-end;margin-top:4px}

.loading{display:flex;align-items:center;justify-content:center;padding:60px;gap:10px;color:var(--text3)}
.spinner{width:18px;height:18px;border:2px solid var(--border);border-top-color:var(--blue);border-radius:50%;animation:spin .8s linear infinite}
@keyframes spin{to{transform:rotate(360deg)}}
.toast{position:fixed;top:64px;left:50%;transform:translateX(-50%) translateY(-20px);background:#333;color:#fff;padding:8px 18px;border-radius:20px;font-size:13px;opacity:0;transition:.25s;z-index:600;pointer-events:none}
.toast.show{opacity:1;transform:translateX(-50%) translateY(0)}
.empty{text-align:center;padding:60px 20px;color:var(--text3);font-size:15px}
@media(max-width:600px){.params-grid{grid-template-columns:1fr 1fr}}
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
  <div class="toolbar">
    <span class="toolbar-title">⚙️ 现货深度铺单配置</span>
    <button class="btn btn-primary" onclick="loadData()">🔄 刷新数据</button>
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
      </div>
      <div class="sidebar-count" id="sidebarCount">加载中...</div>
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
var curPid = null;
var curFilter = 'all';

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
  try {
    var fd = new FormData(); fd.append('action','load');
    var r = await fetch('mm.php',{method:'POST',body:fd}).then(function(r){return r.json();});
    if (!r.ok) throw new Error(r.error);
    D = {lists:r.lists, boxes:r.boxes};
    if (!curPid && D.lists.length) curPid = D.lists[0].pid;
    renderList();
    renderDetail();
  } catch(e) {
    document.getElementById('detail').innerHTML = '<div class="empty">❌ '+esc(e.message)+'</div>';
  }
}

function getFiltered() {
  var q = (document.getElementById('searchInput').value||'').toLowerCase();
  return D.lists.filter(function(item) {
    if (curFilter === 'on' && item.status != 1) return false;
    if (curFilter === 'off' && item.status == 1) return false;
    if (!q) return true;
    var sym = (item.symbol||'').toLowerCase();
    var name = (item.show_name||'').toLowerCase();
    var tag = (item.maker_tag||'').toLowerCase();
    return sym.indexOf(q) !== -1 || name.indexOf(q) !== -1 || tag.indexOf(q) !== -1 || String(item.pid).indexOf(q) !== -1 || String(item.symbol_id).indexOf(q) !== -1;
  });
}

function renderList() {
  var items = getFiltered();
  var onCnt = D.lists.filter(function(x){return x.status==1;}).length;
  var offCnt = D.lists.length - onCnt;
  document.getElementById('sidebarCount').textContent = '显示 '+items.length+' / '+D.lists.length+' 个策略 · 运行 '+onCnt+' · 关闭 '+offCnt;

  var html = '';
  items.forEach(function(item) {
    var sym = (item.symbol||'').toUpperCase().replace('_','/');
    var isOn = item.status == 1;
    var isActive = item.pid == curPid;
    var name = item.show_name || sym;
    var boxCnt = (D.boxes[item.pid] || []).length;
    html += '<div class="pid-item'+(isActive?' active':'')+(isOn?'':' off')+'" onclick="selectPid('+item.pid+')">';
    html += '<span class="dot '+(isOn?'on':'off')+'"></span>';
    html += '<div class="item-info"><div class="item-sym">'+esc(name)+'</div>';
    html += '<div class="item-meta">'+esc(sym)+' · '+boxCnt+'层 · '+(item.hedge_mode==1?'对冲':'自主')+'</div></div>';
    html += '<span class="item-pid">#'+item.pid+'</span>';
    html += '</div>';
  });
  document.getElementById('sidebarList').innerHTML = html || '<div style="padding:20px;text-align:center;color:var(--text3)">无匹配结果</div>';
}

function setFilter(f) {
  curFilter = f;
  document.querySelectorAll('.sf-btn').forEach(function(el){el.classList.remove('active');});
  document.getElementById(f==='on'?'sfOn':f==='off'?'sfOff':'sfAll').classList.add('active');
  renderList();
}

function selectPid(pid) {
  curPid = pid;
  renderList();
  renderDetail();
  // 移动端滚动到详情
  if (window.innerWidth <= 768) document.getElementById('detail').scrollIntoView({behavior:'smooth'});
}

function getItem(pid) {
  for (var i=0; i<D.lists.length; i++) { if (D.lists[i].pid == pid) return D.lists[i]; }
  return null;
}

function fmtDisplay(k, v) {
  if (k==='strategy') return (STRATEGY_MAP[v]||v) + ' ('+v+')';
  if (k==='benchmark_type') return BENCH_TYPE_MAP[v] || v;
  if (k==='hedge_mode') return v==1?'✅ 对冲':'❌ 关闭';
  if (k==='depth_optimization') return v==1?'✅ 开启':'❌ 关闭';
  if (k==='is_knock') return v==1?'✅ 开启':'❌ 关闭';
  if (v===null||v===undefined) return '—';
  return String(v);
}

function renderDetail() {
  var item = getItem(curPid);
  if (!item) { document.getElementById('detail').innerHTML = '<div class="empty">请选择一个策略</div>'; return; }

  var sym = (item.symbol||'').toUpperCase().replace('_','/');
  var isOn = item.status==1;
  var isHedge = item.hedge_mode==1;
  var boxes = D.boxes[item.pid] || [];
  var sellBoxes = boxes.filter(function(b){return b.direction==-1||b.direction=='-1';});
  var buyBoxes  = boxes.filter(function(b){return b.direction==1||b.direction=='1';});

  var html = '';

  // 信息头
  html += '<div class="info-bar">';
  html += '<span class="info-sym">'+esc(sym)+'</span>';
  html += '<span class="info-sid">SID:'+item.symbol_id+' · PID:'+item.pid+'</span>';
  html += '<span class="info-tag '+(isOn?'info-tag-on':'info-tag-off')+'">'+(isOn?'● 运行中':'● 已关闭')+'</span>';
  html += '<span class="info-tag '+(isHedge?'info-tag-hedge':'info-tag-self')+'">'+(isHedge?'对冲模式':'自主做市')+'</span>';
  html += '<span class="info-spacer"></span>';
  html += '<span class="info-switch">总开关 <label class="sw"><input type="checkbox" '+(isOn?'checked':'')+' onchange="quickToggle(\'list\','+item.pid+',this.checked?1:0)"><span class="sl"></span></label></span>';
  html += '</div>';

  // 参数卡片
  html += '<div class="params-card">';
  html += '<div class="params-title">📋 策略参数</div>';
  html += '<div class="params-grid">';
  var paramKeys = ['maker_tag','api_agent_host','unilateral_limit','benchmark_exchange','benchmark_type','strategy','trading_gap','contract_ratio','paving_ratio','price_step','price_precision','number_precision','depth_optimization','hedge_mode','is_knock','knock_data','not_hedge_number','created_at','updated_at'];
  paramKeys.forEach(function(k) {
    var v = item[k];
    var display = fmtDisplay(k, v);
    var isTime = (k==='created_at'||k==='updated_at');
    if (isTime) {
      html += '<div class="param"><div class="pl">'+label(LIST_LABELS,k)+'</div><div class="pv" style="color:var(--text3)">'+esc(display)+'</div></div>';
    } else {
      html += '<div class="param"><div class="pl">'+label(LIST_LABELS,k)+'</div>';
      html += '<div class="pv editable" onclick="openListEdit('+item.pid+',\''+k+'\',this)">'+esc(display)+'</div></div>';
    }
  });
  html += '</div></div>';

  // Box 卡片
  html += '<div class="box-card">';
  html += '<div class="box-title">📦 Box 配置层';
  html += '<span class="box-count box-count-sell">卖 '+sellBoxes.length+' 层</span>';
  html += '<span class="box-count box-count-buy">买 '+buyBoxes.length+' 层</span>';
  html += '</div>';

  if (boxes.length) {
    html += '<div style="overflow-x:auto"><table class="box-tbl"><thead><tr>';
    html += '<th>方向</th><th>层</th><th>委笔数</th><th>价格区间</th><th>固量区间</th><th>变笔数</th><th>变量区间</th><th>过期时间</th><th>开关</th><th>更新时间</th>';
    html += '</tr></thead><tbody>';
    boxes.forEach(function(box) {
      var isSell = (box.direction==-1||box.direction=='-1');
      html += '<tr>';
      html += '<td class="'+(isSell?'dir-sell':'dir-buy')+'">'+(isSell?'卖盘':'买盘')+'</td>';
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
    html += '<div style="padding:20px;text-align:center;color:var(--text3)">暂无 Box 配置</div>';
  }
  html += '</div>';

  document.getElementById('detail').innerHTML = html;
}

// ========== 编辑 ==========
var editCtx = {};

function openListEdit(pid, field, el) {
  editCtx = {type:'list', pid:pid, field:field};
  document.getElementById('editTitle').textContent = '策略 #'+pid+' · '+label(LIST_LABELS,field);
  document.getElementById('editLabel').textContent = label(LIST_LABELS,field);
  var cur = el.textContent; if (cur==='—') cur='';
  document.getElementById('editInput').value = cur;
  document.getElementById('editMask').classList.add('open');
  setTimeout(function(){document.getElementById('editInput').focus();},100);
}

function openBoxEdit(boxId, field, el) {
  editCtx = {type:'box', box_id:boxId, field:field};
  document.getElementById('editTitle').textContent = 'Box #'+boxId+' · '+label(BOX_LABELS,field);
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
    toast('✅ 已更新');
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
