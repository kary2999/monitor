<?php
// ===================== 访问控制（纯 IP 白名单）=====================
require_once __DIR__ . '/acl_check.php';
session_start();

$aclPerm = checkIpPermission();
if (!$aclPerm['allowed'] || $aclPerm['role'] === 'guest') {
    header('Location: /monitor/welcome.html'); exit;
}

// ===================== 拉接口 =====================
define('SVC_API', 'https://app.nn88zl.com/spot/read/debug/showCmdList');
$t0   = microtime(true);
$body = @file_get_contents(SVC_API, false, stream_context_create(['http'=>['timeout'=>8]]));
$resp = $body ? @json_decode($body, true) : null;
$now  = time();

// data[0] = 失败，data[1] = 运行中
$failed  = $resp['data'][0] ?? [];
$running = $resp['data'][1] ?? [];

// ===================== 解析进程 =====================
function parseProc(string $key, string $val): array {
    $name = preg_replace('/^ZScript:process_lock:/', '', $key);

    // 格式: "[ ✅ ] - hostname(ip) ; PID: X ; ping: Xs ; 耗时 : X分； XM"
    $parts = explode(' ; ', $val);   // 4 段

    // 状态（用 strpos 避免 emoji 正则编码问题）
    $p0     = $parts[0] ?? '';
    $status = strpos($p0, '✅') !== false ? '✅' : (strpos($p0, '❌') !== false ? '❌' : '?');

    // 主机名 + IP
    preg_match('/-\s*([\w-]+)\(([\d.]+)\)/', $parts[0] ?? '', $hm);
    $hostname = $hm[1] ?? '?';
    $ip       = $hm[2] ?? '?';

    // PID
    $pid = (int)trim(str_replace('PID:', '', $parts[1] ?? ''));

    // ping 秒数
    preg_match('/(\d+)s/', $parts[2] ?? '', $pm);
    $ping = (int)($pm[1] ?? 0);

    // 耗时 + 内存  —— parts[3]: "耗时 : 35.05分； 14M"
    preg_match('/([\d.]+)分/u',  $parts[3] ?? '', $dm);
    preg_match('/([\d.]+)M/',    $parts[3] ?? '', $mm);
    $duration = (float)($dm[1] ?? 0);
    $mem      = (float)($mm[1] ?? 0);

    // 进程类型（去掉 -symbol_id_X / -s_X / -mode_X / -channel_id_X 后缀）
    $type = preg_replace('/[-_](symbol_id|s|mode|channel_id)_\d+$/i', '', $name);
    preg_match('/[-_](?:symbol_id|s|mode|channel_id)_(\d+)$/i', $name, $iid);
    $instanceId = $iid[1] ?? null;

    return compact('name','type','instanceId','status','hostname','ip','pid','ping','duration','mem');
}

$procs = [];
foreach ($running as $k => $v) $procs[] = parseProc($k, $v);

// 按内存降序（高内存置顶），同内存按类型+名字
usort($procs, function($a, $b) {
    if ($b['mem'] !== $a['mem']) return $b['mem'] <=> $a['mem'];
    if ($a['type'] !== $b['type']) return strcmp($a['type'], $b['type']);
    return strcmp($a['name'], $b['name']);
});

// 统计
$memWarn  = array_filter($procs, function($p) { return $p['mem'] >= 50 && $p['mem'] < 100; });
$memErr   = array_filter($procs, function($p) { return $p['mem'] >= 100; });
$totalRun = count($procs);
$totalFail= count($failed);

// 每台服务器内存汇总
$srvMemStats = [];
foreach ($procs as $p) {
    $hn = $p['hostname'];
    if (!isset($srvMemStats[$hn])) {
        $srvMemStats[$hn] = ['ip'=>$p['ip'], 'total'=>0, 'cnt'=>0, 'max'=>0, 'warn'=>0, 'err'=>0];
    }
    $srvMemStats[$hn]['total'] += $p['mem'];
    $srvMemStats[$hn]['cnt']   += 1;
    if ($p['mem'] > $srvMemStats[$hn]['max']) $srvMemStats[$hn]['max'] = $p['mem'];
    if ($p['mem'] >= 100) $srvMemStats[$hn]['err']++;
    elseif ($p['mem'] >= 50) $srvMemStats[$hn]['warn']++;
}
ksort($srvMemStats);

// 进程类型列表
$types = array_unique(array_column($procs, 'type'));
sort($types);

// 服务器列表
$servers = array_unique(array_map(function($p) { return $p['hostname'].'('.$p['ip'].')'; }, $procs));
sort($servers);

$elapsed = round((microtime(true) - $t0) * 1000);
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1,maximum-scale=1,user-scalable=no">
<meta name="theme-color" content="#0d1117">
<title>业务服务监控</title>
<style>
:root{
  --bg:#0d1117;--bg2:#161b22;--bg3:#21262d;
  --border:#30363d;--border2:#21262d;
  --text:#c9d1d9;--text2:#8b949e;--text3:#6e7681;
  --green:#3fb950;--yellow:#e3b341;--red:#f85149;--blue:#58a6ff;
  --green-bg:#0d2a0d;--yellow-bg:#2d2200;--red-bg:#3d1c1c;--blue-bg:#0c1e36;
}
*{box-sizing:border-box;margin:0;padding:0;-webkit-tap-highlight-color:transparent}
html,body{min-height:100%;background:var(--bg);color:var(--text);font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',system-ui,sans-serif;font-size:14px}

/* TAB NAV — sticky 置顶，z-index 最高 */
.tab-nav{position:sticky;top:0;z-index:200;background:var(--bg2);border-bottom:1px solid var(--border);display:flex;overflow-x:auto;scrollbar-width:none}
.tab-nav::-webkit-scrollbar{display:none}
.tab-nav a{flex-shrink:0;padding:13px 20px;font-size:14px;font-weight:600;color:var(--text2);text-decoration:none;border-bottom:2px solid transparent;transition:.15s;white-space:nowrap}
.tab-nav a.active{color:var(--blue);border-color:var(--blue)}
.tab-nav a:hover{color:var(--text)}

/* TOP BAR — 紧贴 tab-nav 下方 */
.topbar{position:sticky;top:49px;z-index:100;background:var(--bg2);border-bottom:1px solid var(--border);padding:0 16px;height:52px;display:flex;align-items:center;gap:12px}
.topbar-title{font-size:16px;font-weight:700;color:#f0f6fc;flex:1}
.topbar-time{font-size:11px;color:var(--text3)}
.btn-refresh{width:36px;height:36px;border-radius:50%;border:1px solid var(--border);background:var(--bg3);color:var(--text);display:flex;align-items:center;justify-content:center;cursor:pointer;font-size:16px;transition:.2s}
.btn-refresh:active{background:var(--border);transform:scale(.92)}
.btn-refresh.spinning svg{animation:spin .8s linear infinite}
@keyframes spin{to{transform:rotate(360deg)}}

/* STATS */
.stats{display:grid;grid-template-columns:repeat(4,1fr);gap:10px;padding:14px 16px}
.stat-card{background:var(--bg2);border-radius:12px;padding:10px;text-align:center;border:1px solid var(--border2)}
.stat-card .num{font-size:24px;font-weight:700;line-height:1}
.stat-card .lbl{font-size:10px;color:var(--text2);margin-top:3px}
.stat-run  .num{color:var(--green)}
.stat-fail .num{color:var(--text3)}
.stat-warn .num{color:var(--yellow)}
.stat-err  .num{color:var(--red)}

/* THRESHOLD BAR */
.thresh-bar{display:flex;gap:12px;padding:0 16px 12px;flex-wrap:wrap}
.thresh-item{flex:1;min-width:140px;background:var(--bg2);border:1px solid var(--border2);border-radius:10px;padding:10px 12px}
.thresh-head{display:flex;justify-content:space-between;align-items:center;margin-bottom:6px}
.thresh-lbl{font-size:11px;color:var(--text3)}
.thresh-val{font-size:13px;font-weight:700;font-variant-numeric:tabular-nums}
.thresh-item.warn .thresh-val{color:var(--yellow)}
.thresh-item.err  .thresh-val{color:var(--red)}
input[type=range]{width:100%;accent-color:var(--blue);height:4px;cursor:pointer}

/* SERVER MEM SUMMARY */
.srv-summary{display:grid;grid-template-columns:repeat(auto-fill,minmax(160px,1fr));gap:10px;padding:0 16px 14px}
.srv-card{background:var(--bg2);border:1px solid var(--border2);border-radius:12px;padding:12px 14px}
.srv-card.has-err {border-color:var(--red);background:var(--red-bg)}
.srv-card.has-warn{border-color:var(--yellow);background:var(--yellow-bg)}
.srv-card-name{font-size:13px;font-weight:700;color:#f0f6fc;margin-bottom:2px}
.srv-card-ip  {font-size:10px;color:var(--text3);margin-bottom:8px}
.srv-card-row {display:flex;justify-content:space-between;font-size:11px;margin-top:3px}
.srv-card-row .lbl{color:var(--text3)}
.srv-card-row .val{font-weight:600;font-variant-numeric:tabular-nums}
.val-ok  {color:var(--green)}
.val-warn{color:var(--yellow)}
.val-err {color:var(--red)}

/* SEARCH + FILTERS */
.search-wrap{padding:0 16px 8px}
.search-input{width:100%;background:var(--bg2);border:1px solid var(--border);border-radius:10px;color:var(--text);font-size:14px;padding:10px 14px;outline:none}
.search-input:focus{border-color:var(--blue)}
.search-input::placeholder{color:var(--text3)}
.filter-row{padding:0 16px 8px;display:flex;gap:6px;overflow-x:auto;scrollbar-width:none;flex-wrap:nowrap}
.filter-row::-webkit-scrollbar{display:none}
.fchip{flex-shrink:0;padding:5px 12px;border-radius:20px;font-size:12px;font-weight:500;border:1px solid var(--border);background:var(--bg2);color:var(--text2);cursor:pointer;white-space:nowrap;transition:.15s}
.fchip.active{background:var(--blue-bg);border-color:var(--blue);color:var(--blue)}
.fchip-warn.active{background:var(--yellow-bg);border-color:var(--yellow);color:var(--yellow)}
.fchip-fail.active{background:var(--red-bg);border-color:var(--red);color:var(--red)}

/* SEARCH + FILTER sticky */
.search-wrap{position:sticky;top:101px;z-index:60;background:var(--bg);padding-bottom:8px}
.filter-row{position:sticky;top:149px;z-index:59;background:var(--bg);padding-bottom:8px}

/* TABLE */
.table-wrap{padding:0 16px 80px;overflow-x:auto}
table{width:100%;border-collapse:collapse;font-size:12px;min-width:600px}
thead th{padding:8px 10px;text-align:left;font-size:10px;color:var(--text3);text-transform:uppercase;letter-spacing:.5px;border-bottom:2px solid var(--border);background:var(--bg2);cursor:pointer;user-select:none;white-space:nowrap}
thead th:hover{color:var(--blue)}
thead th.sort-asc::after{content:' ▲';color:var(--blue)}
thead th.sort-desc::after{content:' ▼';color:var(--blue)}
tbody tr{border-bottom:1px solid var(--border2);transition:.1s;cursor:default}
tbody tr:hover{background:var(--bg2)}
tbody tr.hidden{display:none}
tbody td{padding:7px 10px;vertical-align:middle}
.td-name{font-weight:600;color:var(--text);word-break:break-all;line-height:1.4}
.td-type{font-size:10px;color:var(--text3);margin-top:2px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-width:240px}
.td-host{color:var(--text2);white-space:nowrap}
.td-host b{color:var(--blue)}
.td-pid{font-variant-numeric:tabular-nums;color:var(--text3)}
.td-ping{font-variant-numeric:tabular-nums;color:var(--text2)}
.td-dur{font-variant-numeric:tabular-nums;color:var(--text2)}
.mem-ok   {color:var(--green);font-weight:700}
.mem-warn {color:var(--yellow);font-weight:700}
.mem-err  {color:var(--red);font-weight:700}
tr.row-warn{background:rgba(227,179,65,.04)}
tr.row-err {background:rgba(248,81,73,.06)}

/* FOOTER */
.footer{position:fixed;bottom:0;left:0;right:0;background:var(--bg2);border-top:1px solid var(--border);padding:10px 16px;display:flex;align-items:center;gap:10px;z-index:50}
.footer-info{flex:1;font-size:11px;color:var(--text3)}
.btn-auto{padding:8px 16px;border-radius:8px;font-size:13px;font-weight:600;border:1px solid var(--border);background:var(--bg3);color:var(--text2);cursor:pointer}
.btn-auto.on{background:var(--blue-bg);border-color:var(--blue);color:var(--blue)}

/* EMPTY */
.empty{text-align:center;padding:60px 16px;color:var(--text2)}

/* AGENT FAB */
#agentFab{
  position:fixed;bottom:72px;right:16px;
  width:52px;height:52px;border-radius:50%;
  background:#1f6feb;border:2px solid #388bfd;
  display:flex;align-items:center;justify-content:center;
  font-size:24px;cursor:pointer;z-index:150;
  box-shadow:0 4px 16px rgba(31,111,235,.5);
  transition:.2s;user-select:none;-webkit-tap-highlight-color:transparent;
}
#agentFab:active{transform:scale(.88)}
#agentFab.busy{background:#1a5c2a;border-color:#3fb950;box-shadow:0 4px 16px rgba(63,185,80,.5);animation:agentPulse 2s ease-in-out infinite}
@keyframes agentPulse{0%,100%{box-shadow:0 4px 16px rgba(63,185,80,.5)}50%{box-shadow:0 4px 24px rgba(63,185,80,.9)}}
#agentOverlay{display:none;position:fixed;inset:0;background:rgba(0,0,0,.55);z-index:300}
#agentPanel{
  display:none;position:fixed;bottom:0;left:0;right:0;
  max-height:68vh;background:var(--bg2);
  border-radius:18px 18px 0 0;border-top:1px solid var(--border);
  z-index:301;padding:18px 16px 28px;overflow-y:auto;
}
#agentOverlay.open{display:block}
#agentPanel.open{display:block}
</style>
</head>
<body>

<!-- TAB NAV -->
<div class="tab-nav">
  <a href="index.php">📊 铺单监控</a>
  <a href="services.php" class="active">🖥 业务服务监控</a>
  <a href="tools.php">🛠 工具箱</a>
  <a href="skills.php">🔌 Skills</a>
  <a href="mysql.php">🗄️ MySQL</a>
  <a href="/golang/">🐹 Go学习</a>
  <a href="token_usage.php">📊 Token消耗</a>
</div>

<!-- TOP BAR -->
<div class="topbar">
  <span class="topbar-title">🖥 业务服务监控</span>
  <span class="topbar-time" id="clock"><?= date('H:i:s') ?></span>
  <button class="btn-refresh" id="btnRefresh" onclick="location.reload()" title="刷新">
    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
      <path d="M23 4v6h-6"/><path d="M1 20v-6h6"/>
      <path d="M3.51 9a9 9 0 0114.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0020.49 15"/>
    </svg>
  </button>
</div>

<!-- STATS -->
<div class="stats">
  <div class="stat-card stat-run">
    <div class="num"><?= $totalRun ?></div>
    <div class="lbl">运行中</div>
  </div>
  <div class="stat-card stat-fail">
    <div class="num"><?= $totalFail ?></div>
    <div class="lbl">失败（已隐藏）</div>
  </div>
  <div class="stat-card stat-warn">
    <div class="num" id="statWarnNum"><?= count($memWarn) ?></div>
    <div class="lbl" id="statWarnLbl">内存 ≥50M</div>
  </div>
  <div class="stat-card stat-err">
    <div class="num" id="statErrNum"><?= count($memErr) ?></div>
    <div class="lbl" id="statErrLbl">内存 ≥100M</div>
  </div>
</div>

<!-- THRESHOLD SLIDERS -->
<div class="thresh-bar">
  <div class="thresh-item warn">
    <div class="thresh-head">
      <span class="thresh-lbl">⚠️ 黄色警告阈值</span>
      <span class="thresh-val" id="valWarn">50M</span>
    </div>
    <input type="range" id="sliderWarn" min="1" max="300" value="50" oninput="setThresh('warn',this.value)">
  </div>
  <div class="thresh-item err">
    <div class="thresh-head">
      <span class="thresh-lbl">🔴 红色告警阈值</span>
      <span class="thresh-val" id="valErr">100M</span>
    </div>
    <input type="range" id="sliderErr" min="1" max="500" value="100" oninput="setThresh('err',this.value)">
  </div>
</div>

<!-- SERVER MEM SUMMARY -->
<div class="srv-summary">
<?php foreach ($srvMemStats as $hn => $s):
  $cardClass = $s['err'] > 0 ? 'has-err' : ($s['warn'] > 0 ? 'has-warn' : '');
  $totalM    = round($s['total'], 1);
  $maxM      = round($s['max'], 1);
  $avgM      = $s['cnt'] > 0 ? round($s['total'] / $s['cnt'], 1) : 0;
  $totalClass= $totalM >= 5000 ? 'val-err' : ($totalM >= 2000 ? 'val-warn' : 'val-ok');
  $maxClass  = $maxM >= 100 ? 'val-err' : ($maxM >= 50 ? 'val-warn' : 'val-ok');
?>
<div class="srv-card <?= $cardClass ?>" data-hn="<?= htmlspecialchars($hn, ENT_QUOTES) ?>" data-maxmem="<?= $maxM ?>">
  <div class="srv-card-name"><?= htmlspecialchars($hn) ?></div>
  <div class="srv-card-ip"><?= htmlspecialchars($s['ip']) ?> · <?= $s['cnt'] ?>进程</div>
  <div class="srv-card-row"><span class="lbl">内存合计</span><span class="val <?= $totalClass ?>"><?= $totalM ?>M</span></div>
  <div class="srv-card-row"><span class="lbl">平均</span><span class="val val-ok"><?= $avgM ?>M</span></div>
  <div class="srv-card-row"><span class="lbl">最高单进程</span><span class="val srv-max-val <?= $maxClass ?>" data-val="<?= $maxM ?>"><?= $maxM ?>M</span></div>
  <div class="srv-card-row srv-thresh-row" style="display:none"><span class="lbl thresh-err-lbl">≥100M</span><span class="val val-err thresh-err-cnt">0个</span></div>
  <div class="srv-card-row srv-thresh-row" style="display:none"><span class="lbl thresh-warn-lbl">≥50M</span><span class="val val-warn thresh-warn-cnt">0个</span></div>
</div>
<?php endforeach; ?>
</div>

<!-- SEARCH -->
<div class="search-wrap">
  <input class="search-input" id="searchInput" type="search" placeholder="🔎  搜索进程名 / IP / PID..." oninput="applyFilter()" autocomplete="off" spellcheck="false">
</div>

<!-- TYPE FILTER -->
<div class="filter-row" id="typeFilter">
  <span class="fchip active" data-type="all" onclick="setType('all')">全部 <b><?= $totalRun ?></b></span>
  <?php
  $typeCounts = array_count_values(array_column($procs, 'type'));
  arsort($typeCounts);
  foreach ($typeCounts as $t => $c):
    $shortT = strlen($t)>30 ? substr($t,0,28).'…' : $t;
  ?>
  <span class="fchip" data-type="<?= htmlspecialchars($t, ENT_QUOTES) ?>" onclick="setType('<?= htmlspecialchars($t, ENT_QUOTES) ?>')"><?= htmlspecialchars($shortT) ?> <b><?= $c ?></b></span>
  <?php endforeach; ?>
</div>

<!-- SERVER FILTER -->
<div class="filter-row" id="srvFilter">
  <span class="fchip active" data-srv="all" onclick="setSrv('all')">所有服务器 <b><?= $totalRun ?></b></span>
  <?php
  // 按 hostname 统计各服务器进程数
  $srvCounts = [];
  foreach ($procs as $p) $srvCounts[$p['hostname']] = ($srvCounts[$p['hostname']] ?? 0) + 1;
  ksort($srvCounts);
  foreach ($srvCounts as $hn => $cnt):
  ?>
  <span class="fchip" data-srv="<?= htmlspecialchars($hn) ?>" onclick="setSrv('<?= htmlspecialchars($hn, ENT_QUOTES) ?>')"><?= htmlspecialchars($hn) ?> <b><?= $cnt ?></b></span>
  <?php endforeach; ?>
</div>

<!-- TABLE -->
<div class="table-wrap">
<table id="procTable">
  <thead>
    <tr>
      <th data-col="host" onclick="sortBy('host')">服务器</th>
      <th data-col="name" onclick="sortBy('name')">进程名称</th>
      <th data-col="pid"  onclick="sortBy('pid')">PID</th>
      <th data-col="ping" onclick="sortBy('ping')">Ping</th>
      <th data-col="dur"  onclick="sortBy('dur')">耗时</th>
      <th data-col="mem"  onclick="sortBy('mem')" class="sort-desc">内存</th>
    </tr>
  </thead>
  <tbody>
  <?php foreach ($procs as $p):
    $memClass = $p['mem'] >= 100 ? 'mem-err' : ($p['mem'] >= 50 ? 'mem-warn' : 'mem-ok');
    $rowClass = $p['mem'] >= 100 ? 'row-err' : ($p['mem'] >= 50 ? 'row-warn' : '');
    $durStr   = $p['duration'] >= 60 ? number_format($p['duration']/60, 1).'h' : number_format($p['duration'], 1).'分';
    $pingStr  = $p['ping'] >= 3600 ? round($p['ping']/3600).'h' : ($p['ping'] >= 60 ? round($p['ping']/60).'min' : $p['ping'].'s');
    $instPart = $p['instanceId'] !== null ? '<span style="color:var(--text3);font-size:10px"> #'.$p['instanceId'].'</span>' : '';
  ?>
  <tr class="proc-row <?= $rowClass ?>"
      data-type="<?= htmlspecialchars($p['type']) ?>"
      data-srv="<?= htmlspecialchars($p['hostname']) ?>"
      data-search="<?= strtolower(htmlspecialchars($p['name'].' '.$p['hostname'].' '.$p['ip'].' '.$p['pid'])) ?>"
      data-name="<?= htmlspecialchars($p['name']) ?>"
      data-host="<?= htmlspecialchars($p['hostname']) ?>"
      data-pid="<?= $p['pid'] ?>"
      data-ping="<?= $p['ping'] ?>"
      data-dur="<?= $p['duration'] ?>"
      data-mem="<?= $p['mem'] ?>">
    <td class="td-host"><b><?= htmlspecialchars($p['hostname']) ?></b><br><span style="font-size:10px;color:var(--text3)"><?= htmlspecialchars($p['ip']) ?></span></td>
    <td>
      <div class="td-name" title="<?= htmlspecialchars($p['name']) ?>"><?= htmlspecialchars($p['name']) ?></div>
    </td>
    <td class="td-pid"><?= $p['pid'] ?></td>
    <td class="td-ping"><?= $pingStr ?></td>
    <td class="td-dur"><?= $durStr ?></td>
    <td class="<?= $memClass ?>"><?= $p['mem'] ?>M</td>
  </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<div class="empty" id="emptyState" style="display:none">🎉 无匹配进程</div>
</div>

<!-- FOOTER -->
<div class="footer">
  <div class="footer-info">运行中 <?= $totalRun ?> · 失败 <?= $totalFail ?> · <?= $elapsed ?>ms · <?= date('m-d H:i') ?></div>
  <button class="btn-auto" id="btnAuto" onclick="toggleAuto()">自动刷新</button>
</div>

<!-- AGENT FAB -->
<div id="agentFab" onclick="agentToggle()" title="Agent 状态">🤖</div>
<div id="agentOverlay" onclick="agentToggle()"></div>
<div id="agentPanel">
  <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:16px">
    <span style="font-size:16px;font-weight:700;color:#f0f6fc">🤖 Agent 实时状态</span>
    <button onclick="agentToggle()" style="background:none;border:none;color:var(--text2);font-size:20px;cursor:pointer;padding:4px;line-height:1">✕</button>
  </div>
  <div id="agentContent">
    <div style="color:var(--text3);text-align:center;padding:24px 0">加载中...</div>
  </div>
  <div style="margin-top:14px;text-align:center">
    <button onclick="agentRefresh()" style="background:var(--bg3);border:1px solid var(--border);color:var(--text2);border-radius:8px;padding:7px 18px;font-size:12px;cursor:pointer">🔄 刷新</button>
  </div>
</div>

<script>
let curType='all', curSrv='all', curSearch='', autoOn=false, autoTimer=null;
let curSort='mem', curDir=-1;

// ── 阈值（从 localStorage 读取，默认 50/100）──
let threshWarn = parseInt(localStorage.getItem('threshWarn') || '50');
let threshErr  = parseInt(localStorage.getItem('threshErr')  || '100');

function setThresh(type, raw) {
  let v = parseInt(raw);
  if (type === 'warn') {
    threshWarn = Math.min(v, threshErr - 1);
    localStorage.setItem('threshWarn', threshWarn);
  } else {
    threshErr = Math.max(v, threshWarn + 1);
    localStorage.setItem('threshErr', threshErr);
  }
  applyThresholds();
}

function applyThresholds() {
  // 更新 slider 显示
  document.getElementById('sliderWarn').value = threshWarn;
  document.getElementById('sliderErr').value  = threshErr;
  document.getElementById('valWarn').textContent = threshWarn + 'M';
  document.getElementById('valErr').textContent  = threshErr  + 'M';

  // 更新 stats 标签
  document.getElementById('statWarnLbl').textContent = '内存 ≥' + threshWarn + 'M';
  document.getElementById('statErrLbl').textContent  = '内存 ≥' + threshErr  + 'M';

  // 逐行重算
  const srvStats = {};
  let warnCnt = 0, errCnt = 0;
  document.querySelectorAll('.proc-row').forEach(r => {
    const mem = parseFloat(r.dataset.mem || 0);
    const hn  = r.dataset.srv;
    const memTd = r.querySelector('td:last-child');
    r.classList.remove('row-warn','row-err');
    memTd.className = '';
    if (mem >= threshErr) {
      memTd.className = 'mem-err'; r.classList.add('row-err'); errCnt++;
      if (!srvStats[hn]) srvStats[hn] = {err:0,warn:0};
      srvStats[hn].err++;
    } else if (mem >= threshWarn) {
      memTd.className = 'mem-warn'; r.classList.add('row-warn'); warnCnt++;
      if (!srvStats[hn]) srvStats[hn] = {err:0,warn:0};
      srvStats[hn].warn++;
    } else {
      memTd.className = 'mem-ok';
    }
  });

  // 更新 stats 计数
  document.getElementById('statWarnNum').textContent = warnCnt;
  document.getElementById('statErrNum').textContent  = errCnt;

  // 更新服务器卡
  document.querySelectorAll('.srv-card').forEach(card => {
    const hn   = card.dataset.hn;
    const s    = srvStats[hn] || {err:0, warn:0};
    const maxM = parseFloat(card.dataset.maxmem || 0);
    card.classList.remove('has-err','has-warn');
    if (s.err > 0)       card.classList.add('has-err');
    else if (s.warn > 0) card.classList.add('has-warn');

    // max 颜色
    const maxEl = card.querySelector('.srv-max-val');
    if (maxEl) maxEl.className = 'val srv-max-val ' + (maxM >= threshErr ? 'val-err' : (maxM >= threshWarn ? 'val-warn' : 'val-ok'));

    // 阈值计数行
    const errRow  = card.querySelector('.srv-thresh-row:nth-of-type(1)');
    const warnRow = card.querySelector('.srv-thresh-row:nth-of-type(2)');
    if (s.err > 0) {
      errRow.style.display = '';
      errRow.querySelector('.thresh-err-lbl').textContent = '≥' + threshErr + 'M';
      errRow.querySelector('.thresh-err-cnt').textContent = s.err + '个';
    } else { errRow.style.display = 'none'; }
    if (s.warn > 0) {
      warnRow.style.display = '';
      warnRow.querySelector('.thresh-warn-lbl').textContent = '≥' + threshWarn + 'M';
      warnRow.querySelector('.thresh-warn-cnt').textContent = s.warn + '个';
    } else { warnRow.style.display = 'none'; }
  });
}

// 页面加载时应用一次
document.addEventListener('DOMContentLoaded', applyThresholds);

function sortBy(col) {
  if (curSort === col) { curDir *= -1; }
  else { curSort = col; curDir = col==='name'||col==='host' ? 1 : -1; }
  // 更新 th 样式
  document.querySelectorAll('thead th').forEach(th => {
    th.classList.remove('sort-asc','sort-desc');
    if (th.dataset.col === curSort)
      th.classList.add(curDir===1 ? 'sort-asc' : 'sort-desc');
  });
  const tbody = document.querySelector('#procTable tbody');
  const rows  = Array.from(tbody.querySelectorAll('tr.proc-row'));
  const isNum = ['pid','ping','dur','mem'].includes(curSort);
  rows.sort((a, b) => {
    const av = isNum ? parseFloat(a.dataset[curSort]||0) : (a.dataset[curSort]||'');
    const bv = isNum ? parseFloat(b.dataset[curSort]||0) : (b.dataset[curSort]||'');
    return isNum ? (av - bv) * curDir : av.localeCompare(bv) * curDir;
  });
  rows.forEach(r => tbody.appendChild(r));
}

function setType(t) {
  curType=t;
  document.querySelectorAll('#typeFilter .fchip').forEach(c=>{
    c.classList.toggle('active', c.dataset.type===t);
  });
  applyFilter();
}
function setSrv(s) {
  curSrv=s;
  document.querySelectorAll('#srvFilter .fchip').forEach(c=>{
    c.classList.toggle('active', c.dataset.srv===s);
  });
  applyFilter();
}
function applyFilter() {
  curSearch=document.getElementById('searchInput').value.toLowerCase();
  let vis=0;
  document.querySelectorAll('.proc-row').forEach(r=>{
    const typeOk = curType==='all'||r.dataset.type===curType;
    const srvOk  = curSrv==='all'||r.dataset.srv===curSrv;
    const srchOk = !curSearch||r.dataset.search.includes(curSearch);
    const show   = typeOk&&srvOk&&srchOk;
    r.classList.toggle('hidden',!show);
    if(show) vis++;
  });
  document.getElementById('emptyState').style.display=vis===0?'':'none';
}

function toggleAuto() {
  autoOn=!autoOn;
  const btn=document.getElementById('btnAuto');
  if(autoOn){ btn.classList.add('on'); btn.textContent='⏱ 30s 刷新'; startTimer(30); }
  else       { btn.classList.remove('on'); btn.textContent='自动刷新'; clearTimeout(autoTimer); }
}
function startTimer(s) {
  const btn=document.getElementById('btnAuto');
  const tick=()=>{
    if(!autoOn) return;
    s--; btn.textContent=`⏱ ${s}s 刷新`;
    if(s<=0){location.reload();return;}
    autoTimer=setTimeout(tick,1000);
  };
  autoTimer=setTimeout(tick,1000);
}
setInterval(()=>{
  document.getElementById('clock').textContent=new Date().toTimeString().slice(0,8);
},1000);

// ========== AGENT FAB ==========
let _agentTimer = null;

function agentToggle() {
  const ov = document.getElementById('agentOverlay');
  const pn = document.getElementById('agentPanel');
  const open = !pn.classList.contains('open');
  ov.classList.toggle('open', open);
  pn.classList.toggle('open', open);
  if (open) {
    agentRefresh();
    _agentTimer = setInterval(agentRefresh, 30000);
  } else {
    clearInterval(_agentTimer);
  }
}

async function agentRefresh() {
  const el = document.getElementById('agentContent');
  try {
    const d = await fetch('agent_status.php?_=' + Date.now()).then(r => r.json());
    const isIdle = d.status === 'idle';
    document.getElementById('agentFab').classList.toggle('busy', !isIdle);
    const tc  = isIdle ? 'var(--text2)' : 'var(--green)';
    const ico = isIdle ? '💤' : '⚡';
    const busyBar = (!isIdle && d.busy_until > 0)
      ? `<div style="margin-top:8px;font-size:11px;color:var(--text3)">预计任务结束：${new Date(d.busy_until*1000).toLocaleTimeString('zh-CN')}</div>`
      : '';
    const noteHtml = d.note
      ? `<div style="margin-top:10px;background:var(--bg3);border-radius:8px;padding:10px 12px;font-size:12px;color:var(--text2);line-height:1.6">${d.note}</div>`
      : '';
    el.innerHTML = `
      <div style="background:var(--bg3);border-radius:12px;padding:14px 16px;border-left:3px solid ${isIdle?'var(--border)':'var(--green)'}">
        <div style="font-size:17px;font-weight:700;color:${tc}">${ico} ${d.task||'未知'}</div>
        <div style="margin-top:6px;font-size:11px;color:var(--text3)">最后更新：${d.updated_str||'—'}</div>
        ${busyBar}
      </div>
      ${noteHtml}
    `;
  } catch(e) {
    document.getElementById('agentContent').innerHTML =
      `<div style="color:var(--red);font-size:13px;text-align:center">⚠️ 加载失败：${e.message}</div>`;
  }
}

// 后台每2分钟悄悄同步 FAB 颜色
setInterval(async () => {
  try {
    const d = await fetch('agent_status.php?_=' + Date.now()).then(r => r.json());
    document.getElementById('agentFab').classList.toggle('busy', d.status !== 'idle');
  } catch(e) {}
}, 120000);

</script>
</body>
</html>
