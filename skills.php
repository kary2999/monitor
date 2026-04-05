<?php
// ===================== 访问控制（纯 IP 白名单）=====================
require_once __DIR__ . '/acl_check.php';
session_start();

$aclPerm = checkIpPermission();
if (!$aclPerm['allowed'] || $aclPerm['role'] === 'guest') {
    header('Location: /monitor/welcome.html'); exit;
}

// ── AJAX ─────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json; charset=utf-8');
    $action = $_POST['action'];
    $NODE_BIN = '/root/.local/share/fnm/node-versions/v22.22.1/installation/bin';
    $env    = 'HOME=/root PATH='.$NODE_BIN.':/usr/local/sbin:/usr/local/bin:/usr/bin:/bin';

    if ($action === 'install') {
        $skill = preg_replace('/[^a-z0-9\-]/', '', strtolower($_POST['skill'] ?? ''));
        if (!$skill) { echo json_encode(['ok'=>false,'msg'=>'无效 skill 名']); exit; }
        $cmd = '/usr/local/bin/clawhub-install ' . escapeshellarg($skill) . ' 2>&1';
        $out = shell_exec('timeout 120 bash -c ' . escapeshellarg($cmd));
        echo json_encode(['ok'=>true,'output'=>$out ?? '（无输出）'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'list_local') {
        $cmd = '/usr/local/bin/openclaw-skills-list 2>&1';
        $out = shell_exec('timeout 30 bash -c ' . escapeshellarg($cmd));
        $skills = [];
        if (preg_match_all('/│\s+(✓ ready|✗ missing)\s+│\s+(.+?)\s+│\s+(.+?)\s+│/', $out ?? '', $m, PREG_SET_ORDER)) {
            foreach ($m as $row) {
                $status = strpos($row[1], '✓') !== false ? 'ready' : 'missing';
                $raw    = trim($row[2]);
                preg_match('/([a-z0-9][\w\-]*)/i', $raw, $nm);
                $skills[] = ['status'=>$status,'raw'=>$raw,'slug'=>strtolower($nm[1] ?? $raw),'desc'=>trim($row[3])];
            }
        }
        echo json_encode(['ok'=>true,'skills'=>$skills], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'search_market') {
        $q = preg_replace('/[^a-z0-9\- ]/', '', strtolower(trim($_POST['q'] ?? '')));
        if (!$q) { echo json_encode(['ok'=>true,'results'=>[]]); exit; }
        $cmd = '/usr/local/bin/clawhub-search ' . escapeshellarg($q) . ' 2>&1';
        $out = shell_exec('timeout 30 bash -c ' . escapeshellarg($cmd));
        $results = [];
        foreach (explode("\n", $out ?? '') as $line) {
            $line = trim($line);
            if (!$line) continue;
            // 跳过非结果行（进度提示、npm 日志等）
            if (preg_match('/^[-✓✗⠋⠙⠹⠸⠼⠴⠦⠧⠇⠏]|^npm|^added|^Searching|^found/i', $line)) continue;
            if (preg_match('/^([\w\-]+)\s+(.+?)\s+\([\d.]+\)$/', $line, $m)) {
                $results[] = ['slug'=>$m[1],'name'=>trim($m[2])];
            }
        }
        echo json_encode(['ok'=>true,'results'=>$results], JSON_UNESCAPED_UNICODE);
        exit;
    }

    echo json_encode(['ok'=>false,'msg'=>'未知操作']); exit;
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>🔌 Skills 管理</title>
<style>
:root{--bg:#0d1117;--bg2:#161b22;--bg3:#21262d;--bg4:#30363d;--text:#c9d1d9;--text2:#8b949e;--text3:#6e7681;--border:#30363d;--green:#3fb950;--red:#f85149;--blue:#58a6ff;--yellow:#e3b341;--purple:#bc8cff}
*{box-sizing:border-box;margin:0;padding:0}
html,body{background:var(--bg);color:var(--text);font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',system-ui,sans-serif;font-size:14px;min-height:100vh}

/* 顶栏 */
.topbar{background:var(--bg2);border-bottom:1px solid var(--border);padding:0 16px;height:48px;display:flex;align-items:center;gap:10px;position:sticky;top:0;z-index:100}
.brand{font-size:15px;font-weight:700;color:#f0f6fc;white-space:nowrap}
.nav{display:flex;gap:4px;margin-left:auto;flex-wrap:nowrap}
.nav a{padding:5px 10px;border-radius:6px;border:1px solid var(--border);color:var(--text2);font-size:12px;font-weight:600;text-decoration:none;transition:.15s;white-space:nowrap}
.nav a:hover{border-color:var(--blue);color:var(--blue)}
.nav a.active{background:var(--bg3);color:#f0f6fc}

/* 主体 */
.main{max-width:1200px;margin:0 auto;padding:20px 16px}

/* 页头 */
.page-header{display:flex;align-items:center;justify-content:space-between;margin-bottom:18px;flex-wrap:wrap;gap:10px}
.page-title{font-size:20px;font-weight:700;color:#f0f6fc}
.page-sub{font-size:12px;color:var(--text3);margin-top:3px}
.stats{display:flex;gap:6px;flex-wrap:wrap}
.stat-pill{padding:4px 11px;border-radius:10px;font-size:11px;font-weight:700;cursor:default}
.pill-ready{background:#0f2e1a;color:var(--green);border:1px solid #1a5c2a}
.pill-missing{background:#1e1e1e;color:var(--text3);border:1px solid var(--border)}
.pill-market{background:#1a1a3a;color:var(--purple);border:1px solid #3a2a6a}

/* Tab */
.tabs{display:flex;gap:0;border-bottom:1px solid var(--border);margin-bottom:18px}
.tab{padding:10px 20px;font-size:13px;font-weight:600;color:var(--text2);cursor:pointer;border-bottom:2px solid transparent;transition:.15s;white-space:nowrap}
.tab:hover{color:var(--text)}
.tab.active{color:#f0f6fc;border-bottom-color:var(--blue)}

/* 工具栏 */
.toolbar{display:flex;gap:8px;margin-bottom:14px;flex-wrap:wrap;align-items:center}
.search-box{flex:1;min-width:200px;background:var(--bg2);border:1px solid var(--border);border-radius:8px;color:#f0f6fc;padding:8px 12px;font-size:13px;outline:none}
.search-box:focus{border-color:var(--blue)}
.filter-btn{padding:6px 13px;border-radius:7px;border:1px solid var(--border);background:var(--bg2);color:var(--text2);font-size:12px;font-weight:600;cursor:pointer;transition:.15s;white-space:nowrap}
.filter-btn.active{border-color:var(--blue);color:var(--blue);background:rgba(88,166,255,.1)}
.filter-btn:hover{border-color:var(--text3);color:var(--text)}
.btn-sm{padding:6px 12px;border-radius:7px;border:none;font-size:12px;font-weight:600;cursor:pointer;transition:.15s;white-space:nowrap}
.btn-search{background:#238636;color:#fff}
.btn-search:hover{background:#2ea043}

/* 技能网格 */
.skills-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(290px,1fr));gap:10px}
.skill-card{background:var(--bg2);border:1px solid var(--border);border-radius:10px;padding:12px;display:flex;flex-direction:column;gap:7px;transition:.15s;position:relative}
.skill-card.ready {border-left:3px solid var(--green)}
.skill-card.missing{border-left:3px solid var(--border)}
.skill-card.market {border-left:3px solid var(--purple)}
.card-top{display:flex;align-items:flex-start;gap:9px}
.card-icon{font-size:20px;width:28px;text-align:center;flex-shrink:0;line-height:1.2}
.card-info{flex:1;min-width:0}
.card-name{font-size:13px;font-weight:700;color:#f0f6fc;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.card-meta{font-size:10px;margin-top:2px;display:flex;align-items:center;gap:6px;flex-wrap:wrap}
.card-desc{font-size:11px;color:var(--text2);line-height:1.5;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}
.card-actions{display:flex;gap:5px;margin-top:1px}
.btn-install{flex:1;padding:5px;border-radius:6px;border:none;background:#238636;color:#fff;font-size:11px;font-weight:700;cursor:pointer;transition:.15s}
.btn-install:hover{background:#2ea043}
.btn-install:disabled{background:var(--bg3);color:var(--text3);cursor:not-allowed}
.btn-install.installing{background:#1a5c2a;animation:pulse .8s infinite alternate}
@keyframes pulse{to{opacity:.6}}
.badge-ready{background:#0f2e1a;color:var(--green);padding:4px 10px;border-radius:6px;font-size:10px;font-weight:700;border:1px solid #1a5c2a;text-align:center}

/* 状态标签 */
.tag{padding:2px 7px;border-radius:8px;font-size:9px;font-weight:800}
.tag-ready  {background:#0f2e1a;color:var(--green)}
.tag-missing{background:#1e1e1e;color:var(--text3);border:1px solid var(--border)}
.tag-market {background:#1a1a3a;color:var(--purple)}
.tag-cat    {padding:2px 7px;border-radius:8px;font-size:9px;font-weight:700}

/* 市场搜索区 */
.market-search-bar{display:flex;gap:8px;margin-bottom:16px;flex-wrap:wrap}
.market-hints{display:flex;gap:6px;flex-wrap:wrap;margin-bottom:14px}
.hint-tag{padding:4px 10px;border-radius:16px;font-size:11px;font-weight:600;cursor:pointer;background:var(--bg3);border:1px solid var(--border);color:var(--text2);transition:.15s}
.hint-tag:hover{border-color:var(--purple);color:var(--purple)}

/* 加载/空状态 */
.state-box{text-align:center;padding:50px 20px;color:var(--text3)}
.spinner{display:inline-block;width:18px;height:18px;border:2px solid var(--border);border-top-color:var(--blue);border-radius:50%;animation:spin .8s linear infinite;margin-bottom:8px}
@keyframes spin{to{transform:rotate(360deg)}}

/* 安装弹窗 */
#installModal{display:none;position:fixed;inset:0;background:rgba(0,0,0,.7);z-index:500;align-items:center;justify-content:center;padding:16px}
#installModal.open{display:flex}
.modal-box{background:var(--bg2);border:1px solid var(--border);border-radius:14px;width:100%;max-width:560px}
.modal-header{padding:12px 16px;border-bottom:1px solid var(--border);display:flex;align-items:center;justify-content:space-between}
.modal-title{font-size:14px;font-weight:700;color:#f0f6fc}
.modal-close{background:none;border:none;color:var(--text2);font-size:18px;cursor:pointer;line-height:1}
.modal-body{padding:14px}
.install-output{background:#010409;border:1px solid var(--border);border-radius:8px;padding:10px 12px;font-family:'SF Mono',monospace;font-size:11px;line-height:1.6;color:var(--text2);white-space:pre-wrap;word-break:break-all;max-height:280px;overflow-y:auto;min-height:70px}
.install-note{font-size:11px;margin-top:8px;color:var(--text2)}
.install-note.ok{color:var(--green)}
.install-note.err{color:var(--red)}

/* Agent FAB */
#agentFab{position:fixed;bottom:18px;right:14px;width:44px;height:44px;border-radius:50%;background:#1f6feb;border:2px solid #388bfd;display:flex;align-items:center;justify-content:center;font-size:20px;cursor:pointer;z-index:150;box-shadow:0 4px 14px rgba(31,111,235,.5)}
#agentFab.busy{background:#1a5c2a;border-color:#3fb950}
#agentOverlay{display:none;position:fixed;inset:0;background:rgba(0,0,0,.55);z-index:300}
#agentPanel{display:none;position:fixed;bottom:0;left:0;right:0;max-height:55vh;background:var(--bg2);border-radius:14px 14px 0 0;border-top:1px solid var(--border);z-index:301;padding:14px 14px 20px}
#agentOverlay.open,#agentPanel.open{display:block}

@media(max-width:600px){.skills-grid{grid-template-columns:1fr}.nav a{padding:5px 7px;font-size:11px}}
</style>
</head>
<body>

<div class="topbar">
  <div class="brand">🤖 OpenClaw</div>
  <div class="nav">
    <a href="/monitor/">📊 铺单监控</a>
    <a href="/monitor/services.php">🖥 业务服务监控</a>
    <a href="/monitor/tools.php">🛠 工具箱</a>
    <a href="/monitor/skills.php" class="active">🔌 Skills</a>
    <a href="/monitor/mysql.php">🗄️ MySQL</a>
    <a href="/golang/">🐹 Go学习</a>
  <a href="token_usage.php">📊 Token消耗</a>
  </div>
</div>

<div class="main">
  <div class="page-header">
    <div>
      <div class="page-title">🔌 Skills 管理</div>
      <div class="page-sub">本地内置 Skills + ClaWHub 市场</div>
    </div>
    <div class="stats">
      <span class="stat-pill pill-ready"   id="statReady">✓ 0 就绪</span>
      <span class="stat-pill pill-missing" id="statMissing">○ 0 未装</span>
      <span class="stat-pill pill-market">🛒 市场</span>
    </div>
  </div>

  <!-- Tabs -->
  <div class="tabs">
    <div class="tab active" id="tabLocal"  onclick="switchTab('local')">📦 本地内置 (51)</div>
    <div class="tab"        id="tabMarket" onclick="switchTab('market')">🛒 ClaWHub 市场</div>
  </div>

  <!-- ── 本地 Tab ── -->
  <div id="paneLocal">
    <div class="toolbar">
      <input class="search-box" id="localSearch" placeholder="🔍 搜索名称、描述、分类..." oninput="renderLocal()">
      <button class="filter-btn active" id="fAll"     onclick="setLocalFilter('all')">全部</button>
      <button class="filter-btn"        id="fReady"   onclick="setLocalFilter('ready')">✓ 就绪</button>
      <button class="filter-btn"        id="fMissing" onclick="setLocalFilter('missing')">○ 未装</button>
      <button class="filter-btn" onclick="loadLocal()" style="margin-left:auto">↻</button>
    </div>
    <div id="localGrid" class="skills-grid">
      <div class="state-box"><div class="spinner"></div><br>加载中...</div>
    </div>
  </div>

  <!-- ── 市场 Tab ── -->
  <div id="paneMarket" style="display:none">
    <div class="market-search-bar">
      <input class="search-box" id="marketSearch" placeholder="🔍 搜索 ClaWHub 市场（输入关键词）..." onkeydown="if(event.key==='Enter')searchMarket()">
      <button class="btn-sm btn-search" onclick="searchMarket()">🔍 搜索</button>
    </div>
    <div class="market-hints" id="marketHints">
      <!-- 快捷搜索标签 -->
    </div>
    <div id="marketGrid" class="skills-grid">
      <div class="state-box" style="padding:30px">点击标签或输入关键词搜索市场 Skills</div>
    </div>
  </div>
</div>

<!-- 安装弹窗 -->
<div id="installModal">
  <div class="modal-box">
    <div class="modal-header">
      <span class="modal-title" id="modalTitle">安装 Skill</span>
      <button class="modal-close" onclick="closeModal()">✕</button>
    </div>
    <div class="modal-body">
      <div class="install-output" id="installOutput">准备安装...</div>
      <div class="install-note" id="installNote"></div>
    </div>
  </div>
</div>

<!-- AGENT FAB -->
<div id="agentFab" onclick="agentToggle()" title="Agent 状态">🤖</div>
<div id="agentOverlay" onclick="agentToggle()"></div>
<div id="agentPanel">
  <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:10px">
    <span style="font-size:14px;font-weight:700;color:#f0f6fc">🤖 Agent 状态</span>
    <button onclick="agentToggle()" style="background:none;border:none;color:var(--text2);font-size:18px;cursor:pointer">✕</button>
  </div>
  <div id="agentContent"><div style="color:var(--text3);text-align:center;padding:12px">加载中...</div></div>
</div>

<script>
// ── 市场 Skill 元数据补充（用于搜索结果显示中文描述）──────────
const MARKET_META = {
  // Binance
  'binance-pro':                   {emoji:'🟡', cat:'Binance', desc:'Binance 专业版：行情/现货/合约交易'},
  'binance-spot-trader':           {emoji:'🟡', cat:'Binance', desc:'Binance 现货自动交易'},
  'binance-hunter':                {emoji:'🟡', cat:'Binance', desc:'Binance 行情猎手 & 信号监控'},
  'binance-futures-alpha-radar':   {emoji:'🟡', cat:'Binance', desc:'Binance 合约 Alpha 雷达预警'},
  'binance-dca-test':              {emoji:'🟡', cat:'Binance', desc:'Binance 定投策略（DCA）'},
  'binance':                       {emoji:'🟡', cat:'Binance', desc:'Binance API 基础操作'},
  'binance-crypto-price':          {emoji:'🟡', cat:'Binance', desc:'Binance 实时价格查询'},
  // OKX
  'okx-exchange':                  {emoji:'⚫', cat:'OKX',     desc:'OKX CEX 交易（现货/合约）'},
  'okx-cex-trade':                 {emoji:'⚫', cat:'OKX',     desc:'OKX CEX 下单/撤单执行'},
  'okx-trading-exe':               {emoji:'⚫', cat:'OKX',     desc:'OKX 交易执行器'},
  'okx-dex':                       {emoji:'⚫', cat:'OKX',     desc:'OKX DEX 链上交换'},
  'okx-dex-swap':                  {emoji:'⚫', cat:'OKX',     desc:'OKX DEX Swap 兑换'},
  'okx-dex-market':                {emoji:'⚫', cat:'OKX',     desc:'OKX DEX 市场行情'},
  'okx-api':                       {emoji:'⚫', cat:'OKX',     desc:'OKX REST API 封装'},
  'okx-wallet-portfolio':          {emoji:'⚫', cat:'OKX',     desc:'OKX 钱包资产组合查看'},
  'okx-exchange-websocket-skill':  {emoji:'⚫', cat:'OKX',     desc:'OKX WebSocket 实时行情'},
  // Bybit
  'bybit-futures':                 {emoji:'🟠', cat:'Bybit',   desc:'Bybit 合约交易'},
  'bybit-trading':                 {emoji:'🟠', cat:'Bybit',   desc:'Bybit AI 辅助交易'},
  // Gate
  'gate-exchange-trading-copilot': {emoji:'🟢', cat:'Gate',    desc:'Gate.io 交易副驾驶'},
  'futures-trader':                {emoji:'🟢', cat:'Gate',    desc:'Gate.io 期货交易 CLI'},
  // Bitget
  'bitget-poolx-monitor':          {emoji:'🔵', cat:'Bitget',  desc:'Bitget PoolX 矿池收益监控'},
  // 量化/策略
  'quant-trading-system':          {emoji:'📈', cat:'量化',    desc:'量化交易系统框架'},
  'trading-brain':                 {emoji:'📈', cat:'量化',    desc:'Trading Brain 策略引擎'},
  'auto-trading-strategy':         {emoji:'📈', cat:'量化',    desc:'自动化交易策略生成'},
  'openmm-grid-trading':           {emoji:'📈', cat:'量化',    desc:'网格交易策略'},
  'trading-devbox':                {emoji:'📈', cat:'量化',    desc:'Trading DevBox 开发沙箱'},
  // 套利
  'arbitrage-scanner':             {emoji:'⚡', cat:'套利',    desc:'多交易所套利机会扫描'},
  'arbitrage-finder':              {emoji:'⚡', cat:'套利',    desc:'套利机会查找器'},
  'cross-chain-arbitrage':         {emoji:'⚡', cat:'套利',    desc:'Uniswap 跨链套利'},
  'kyberswap-arbitrage':           {emoji:'⚡', cat:'套利',    desc:'KyberSwap DEX 套利'},
  'crypto-arb-cn':                 {emoji:'⚡', cat:'套利',    desc:'加密货币套利监控（中文）'},
  // DeFi
  'defi-yield-scanner':            {emoji:'🌾', cat:'DeFi',    desc:'DeFi 收益率扫描器'},
  'defillama-api':                 {emoji:'🌾', cat:'DeFi',    desc:'DefiLlama TVL/协议数据 API'},
  'defi-trading-engine':           {emoji:'🌾', cat:'DeFi',    desc:'DeFi 交易引擎'},
  // DEX
  'okx-dex':                       {emoji:'🔄', cat:'DEX',     desc:'OKX DEX 链上交换'},
  'dex-aggregator':                {emoji:'🔄', cat:'DEX',     desc:'DEX 聚合器（最优路由）'},
  'uniswap':                       {emoji:'🦄', cat:'DEX',     desc:'Uniswap V2/V3 交换'},
  'uniswap-v4':                    {emoji:'🦄', cat:'DEX',     desc:'Uniswap V4 流动性管理'},
  'uniswap-pool-analysis':         {emoji:'🦄', cat:'DEX',     desc:'Uniswap 流动性池分析'},
  'dexscreener':                   {emoji:'📊', cat:'DEX',     desc:'DexScreener 链上代币行情'},
  // 价格/行情
  'crypto-market-data':            {emoji:'💹', cat:'行情',    desc:'加密货币市场数据（无需 Key）'},
  'realtime-crypto-price-api':     {emoji:'💹', cat:'行情',    desc:'实时加密货币价格 API'},
  'crypto-funding-alert':          {emoji:'💹', cat:'行情',    desc:'资金费率预警（合约必备）'},
  'crypto-trading-bot':            {emoji:'🤖', cat:'行情',    desc:'加密货币交易机器人'},
  'websocket':                     {emoji:'🔌', cat:'技术',    desc:'WebSocket 连接管理'},
  // 期货
  'bybit-futures':                 {emoji:'📉', cat:'期货',    desc:'Bybit 合约'},
  'aster-futures':                 {emoji:'📉', cat:'期货',    desc:'Aster 期货查询'},
};

// ── 本地 Skill 元数据 ──────────────────────────────────────
const LOCAL_META = {
  '1password':          {emoji:'🔐',cat:'安全',   desc:'1Password CLI 密码管理'},
  'apple-notes':        {emoji:'📝',cat:'Apple',  desc:'管理 Apple Notes（macOS）'},
  'apple-reminders':    {emoji:'⏰',cat:'Apple',  desc:'管理 Apple Reminders 提醒'},
  'bear-notes':         {emoji:'🐻',cat:'笔记',   desc:'Bear 笔记 CLI 管理'},
  'blogwatcher':        {emoji:'📰',cat:'信息',   desc:'监控 RSS/Atom 订阅源更新'},
  'blucli':             {emoji:'🫐',cat:'智能家居',desc:'BluOS 音响控制'},
  'bluebubbles':        {emoji:'🫧',cat:'通讯',   desc:'via BlueBubbles 发送 iMessage'},
  'camsnap':            {emoji:'📸',cat:'工具',   desc:'抓取 RTSP/ONVIF 摄像头帧'},
  'clawhub':            {emoji:'📦',cat:'系统',   desc:'ClawHub CLI：搜索/安装/发布 Skill'},
  'coding-agent':       {emoji:'🧩',cat:'编程',   desc:'委托 Codex/Claude Code 完成编程任务'},
  'discord':            {emoji:'🎮',cat:'通讯',   desc:'Discord 消息操作'},
  'eightctl':           {emoji:'🎛️',cat:'智能家居',desc:'Eight Sleep 床垫控制'},
  'gemini':             {emoji:'♊️',cat:'AI',     desc:'Gemini CLI 问答/摘要/生成'},
  'gh-issues':          {emoji:'📋',cat:'编程',   desc:'GitHub Issue → 自动修复 → 开 PR'},
  'gifgrep':            {emoji:'🧲',cat:'媒体',   desc:'搜索/下载 GIF'},
  'github':             {emoji:'🐙',cat:'编程',   desc:'GitHub：PR/Issue/CI/代码审查'},
  'gog':                {emoji:'📧',cat:'Google', desc:'Google Workspace：Gmail/日历/Drive'},
  'goplaces':           {emoji:'📍',cat:'工具',   desc:'Google Places API 地点搜索'},
  'healthcheck':        {emoji:'🛡️',cat:'系统',   desc:'服务器安全加固与健康检查'},
  'himalaya':           {emoji:'📧',cat:'通讯',   desc:'IMAP/SMTP 邮件 CLI'},
  'imsg':               {emoji:'💬',cat:'通讯',   desc:'iMessage/SMS CLI'},
  'mcporter':           {emoji:'🔌',cat:'系统',   desc:'MCP 服务器管理'},
  'model-usage':        {emoji:'📊',cat:'AI',     desc:'模型用量统计'},
  'nano-banana-pro':    {emoji:'🍌',cat:'AI',     desc:'Gemini 图像生成/编辑'},
  'nano-pdf':           {emoji:'📄',cat:'工具',   desc:'自然语言指令编辑 PDF'},
  'notion':             {emoji:'📝',cat:'笔记',   desc:'Notion 页面/数据库管理'},
  'obsidian':           {emoji:'💎',cat:'笔记',   desc:'Obsidian Vault Markdown 管理'},
  'openai-image-gen':   {emoji:'🖼️',cat:'AI',     desc:'OpenAI 批量图像生成'},
  'openai-whisper':     {emoji:'🎙️',cat:'AI',     desc:'本地 Whisper 语音转文字（离线）'},
  'openai-whisper-api': {emoji:'☁️',cat:'AI',     desc:'OpenAI Whisper API 转录'},
  'openhue':            {emoji:'💡',cat:'智能家居',desc:'Philips Hue 灯光控制'},
  'oracle':             {emoji:'🧿',cat:'AI',     desc:'Oracle CLI 文件/提示词管理'},
  'ordercli':           {emoji:'🛵',cat:'工具',   desc:'外卖订单查询'},
  'peekaboo':           {emoji:'👀',cat:'Apple',  desc:'macOS UI 截图与自动化'},
  'sag':                {emoji:'🗣️',cat:'AI',     desc:'ElevenLabs 语音合成 TTS'},
  'session-logs':       {emoji:'📜',cat:'系统',   desc:'搜索分析历史会话日志'},
  'sherpa-onnx-tts':    {emoji:'🗣️',cat:'AI',     desc:'本地离线 TTS（无网络）'},
  'skill-creator':      {emoji:'🛠️',cat:'系统',   desc:'创建/更新 AgentSkill 模块'},
  'slack':              {emoji:'💬',cat:'通讯',   desc:'Slack 消息/反应/置顶操作'},
  'songsee':            {emoji:'🌊',cat:'媒体',   desc:'音频频谱图可视化'},
  'sonoscli':           {emoji:'🔊',cat:'智能家居',desc:'Sonos 音响控制'},
  'spotify-player':     {emoji:'🎵',cat:'媒体',   desc:'Spotify 播放控制'},
  'summarize':          {emoji:'🧾',cat:'AI',     desc:'URL/播客/文件内容摘要'},
  'things-mac':         {emoji:'✅',cat:'Apple',  desc:'Things 3 任务管理（macOS）'},
  'tmux':               {emoji:'🧵',cat:'系统',   desc:'远程控制 tmux session 和快捷键'},
  'trello':             {emoji:'📋',cat:'工具',   desc:'Trello 看板/卡片管理'},
  'video-frames':       {emoji:'🎞️',cat:'媒体',   desc:'ffmpeg 提取视频帧/片段'},
  'voice-call':         {emoji:'📞',cat:'通讯',   desc:'OpenClaw 语音通话插件'},
  'wacli':              {emoji:'📱',cat:'通讯',   desc:'WhatsApp CLI 消息/历史搜索'},
  'weather':            {emoji:'🌤️',cat:'工具',   desc:'天气预报（wttr.in/Open-Meteo）'},
  'xurl':               {emoji:'𝕏', cat:'通讯',   desc:'X(Twitter) API：发帖/搜索/DM'},
};

// 市场快捷搜索标签（分组）
const MARKET_HINTS = [
  // 🏦 交易所专区
  {label:'🟡 Binance',    q:'binance',      group:'exchange'},
  {label:'⚫ OKX',        q:'okx',          group:'exchange'},
  {label:'🟠 Bybit',      q:'bybit',        group:'exchange'},
  {label:'🔵 Bitget',     q:'bitget',       group:'exchange'},
  {label:'🟢 Gate.io',    q:'gate exchange',group:'exchange'},
  {label:'📈 量化交易',    q:'quant trading',group:'exchange'},
  {label:'⚡ 套利',        q:'arbitrage',    group:'exchange'},
  {label:'📉 期货',        q:'futures',      group:'exchange'},
  {label:'🔄 DEX/链上',   q:'dex uniswap',  group:'exchange'},
  {label:'🌾 DeFi',       q:'defi',         group:'exchange'},
  {label:'💹 实时价格',    q:'crypto price websocket',group:'exchange'},
  {label:'💰 加密货币',    q:'crypto',       group:'exchange'},
  // 🌐 通讯社交
  {label:'🐦 飞书/Lark',  q:'feishu lark',  group:'social'},
  {label:'📱 微信',        q:'wechat',       group:'social'},
  {label:'🤖 钉钉',        q:'dingtalk',     group:'social'},
  {label:'🐙 GitHub',      q:'github',       group:'social'},
  {label:'📧 邮件',        q:'email',        group:'social'},
  {label:'📅 日历',        q:'calendar',     group:'social'},
  // 🤖 AI工具
  {label:'🤖 Claude',      q:'claude',       group:'ai'},
  {label:'♊ Gemini',       q:'gemini',       group:'ai'},
  {label:'🖼️ 图像生成',    q:'image generation',group:'ai'},
  {label:'🔍 网络搜索',    q:'web search',   group:'ai'},
  {label:'🧾 摘要/总结',   q:'summarize',    group:'ai'},
  // 📱 生产力
  {label:'📝 Notion',      q:'notion',       group:'tools'},
  {label:'📊 Google Sheet',q:'google sheet', group:'tools'},
  {label:'🗂️ 任务管理',   q:'task',         group:'tools'},
  {label:'📦 数据库',      q:'database',     group:'tools'},
  {label:'📹 视频',        q:'video',        group:'tools'},
  {label:'💡 智能家居',    q:'smart home',   group:'tools'},
];

// ── 本地 Tab ──────────────────────────────────────────────
let localSkills = [], localFilter = 'all';

async function loadLocal() {
  document.getElementById('localGrid').innerHTML =
    '<div class="state-box"><div class="spinner"></div><br>查询本地 skill 状态...</div>';
  try {
    const fd = new FormData(); fd.append('action','list_local');
    const d = await fetch('', {method:'POST',body:fd}).then(r=>r.json());
    if (!d.ok) throw new Error(d.msg);
    localSkills = Object.entries(LOCAL_META).map(([slug, meta]) => {
      const srv = d.skills.find(s => s.slug === slug);
      return { slug, ...meta, status: srv?.status ?? 'missing' };
    });
    localSkills.sort((a,b) => (a.status!==b.status ? (a.status==='ready'?-1:1) : a.slug.localeCompare(b.slug)));
    const ready   = localSkills.filter(s=>s.status==='ready').length;
    const missing = localSkills.filter(s=>s.status==='missing').length;
    document.getElementById('statReady').textContent   = `✓ ${ready} 就绪`;
    document.getElementById('statMissing').textContent = `○ ${missing} 未装`;
    renderLocal();
  } catch(e) {
    document.getElementById('localGrid').innerHTML =
      `<div class="state-box" style="color:var(--red)">加载失败：${e.message}</div>`;
  }
}

function setLocalFilter(f) {
  localFilter = f;
  ['fAll','fReady','fMissing'].forEach(id => document.getElementById(id).classList.remove('active'));
  document.getElementById(f==='all'?'fAll':f==='ready'?'fReady':'fMissing').classList.add('active');
  renderLocal();
}

function renderLocal() {
  const q = document.getElementById('localSearch').value.toLowerCase();
  const list = localSkills.filter(s => {
    if (localFilter === 'ready'   && s.status !== 'ready')   return false;
    if (localFilter === 'missing' && s.status !== 'missing')  return false;
    if (q && !s.slug.includes(q) && !s.desc.toLowerCase().includes(q) && !s.cat.toLowerCase().includes(q)) return false;
    return true;
  });
  if (!list.length) {
    document.getElementById('localGrid').innerHTML = '<div class="state-box">😕 没有匹配的 skill</div>';
    return;
  }
  document.getElementById('localGrid').innerHTML = list.map(s => cardHtml(s, 'local')).join('');
}

// ── 市场 Tab ──────────────────────────────────────────────
let currentMarketQ = '';

function initMarketHints() {
  const groups = {
    exchange: { label:'🏦 交易所', color:'#e3b341' },
    social:   { label:'💬 通讯社交', color:'#bc8cff' },
    ai:       { label:'🤖 AI 工具', color:'#58a6ff' },
    tools:    { label:'🛠️ 生产力', color:'#3fb950' },
  };
  let html = '';
  for (const [gk, gv] of Object.entries(groups)) {
    const items = MARKET_HINTS.filter(h => h.group === gk);
    html += `<div style="width:100%;margin-top:8px;margin-bottom:4px;font-size:10px;font-weight:700;color:${gv.color};text-transform:uppercase;letter-spacing:.5px">${gv.label}</div>`;
    html += items.map(h =>
      `<span class="hint-tag" onclick="marketSearch('${h.q}')" style="border-color:${gv.color}22;color:${gv.color}">${h.label}</span>`
    ).join('');
  }
  document.getElementById('marketHints').innerHTML = html;
}

function searchMarket() {
  const q = document.getElementById('marketSearch').value.trim();
  if (!q) return;
  marketSearch(q);
}

async function marketSearch(q) {
  document.getElementById('marketSearch').value = q;
  currentMarketQ = q;
  document.getElementById('marketGrid').innerHTML =
    '<div class="state-box"><div class="spinner"></div><br>搜索中...</div>';
  try {
    const fd = new FormData(); fd.append('action','search_market'); fd.append('q', q);
    const d = await fetch('', {method:'POST',body:fd}).then(r=>r.json());
    if (!d.ok || !d.results.length) {
      document.getElementById('marketGrid').innerHTML =
        '<div class="state-box">😕 没有找到相关 Skill，换个关键词试试</div>';
      return;
    }
    document.getElementById('marketGrid').innerHTML = d.results.map(r => {
      const meta = MARKET_META[r.slug] || LOCAL_META[r.slug] || { emoji:'📦', cat:'市场', desc:r.name };
      const s    = { slug:r.slug, name:r.name, ...meta, status:'market' };
      return cardHtml(s, 'market');
    }).join('');
  } catch(e) {
    document.getElementById('marketGrid').innerHTML =
      `<div class="state-box" style="color:var(--red)">搜索失败：${e.message}</div>`;
  }
}

// ── 通用卡片 ──────────────────────────────────────────────
const CAT_COLORS = {
  '系统':'#58a6ff','编程':'#3fb950','AI':'#e3b341','通讯':'#bc8cff',
  'Apple':'#888','笔记':'#f0883e','Google':'#4285f4','智能家居':'#00ACD7',
  '媒体':'#f85149','工具':'#8b949e','信息':'#8b949e','安全':'#ff7b72',
  '市场':'#bc8cff',
};

function cardHtml(s, source) {
  const catColor = CAT_COLORS[s.cat] || '#8b949e';
  const descText = s.desc || s.name || s.slug;
  const isLocal  = source === 'local';

  let action = '';
  if (s.status === 'ready') {
    action = `<div class="badge-ready">✓ 已就绪</div>`;
  } else {
    const btnLabel = s.status === 'market' ? '⬇ 安装' : '⬇ 安装';
    action = `<button class="btn-install" onclick="installSkill('${s.slug}','${(s.emoji||'📦')+' '+s.slug}',this)">${btnLabel}</button>`;
  }

  const statusTag = s.status === 'ready'
    ? `<span class="tag tag-ready">✓ 就绪</span>`
    : s.status === 'market'
    ? `<span class="tag tag-market">🛒 市场</span>`
    : `<span class="tag tag-missing">○ 未装</span>`;

  return `<div class="skill-card ${s.status}">
    <div class="card-top">
      <div class="card-icon">${s.emoji||'📦'}</div>
      <div class="card-info">
        <div class="card-name">${s.slug}</div>
        <div class="card-meta">
          ${statusTag}
          <span class="tag-cat" style="color:${catColor}">${s.cat}</span>
        </div>
      </div>
    </div>
    <div class="card-desc">${descText}</div>
    <div class="card-actions">${action}</div>
  </div>`;
}

// ── Tab 切换 ──────────────────────────────────────────────
function switchTab(tab) {
  document.getElementById('paneLocal').style.display  = tab==='local'  ? '' : 'none';
  document.getElementById('paneMarket').style.display = tab==='market' ? '' : 'none';
  document.getElementById('tabLocal').classList.toggle('active',  tab==='local');
  document.getElementById('tabMarket').classList.toggle('active', tab==='market');
}

// ── 安装 ──────────────────────────────────────────────────
async function installSkill(slug, label, btn) {
  btn.disabled = true;
  btn.classList.add('installing');
  btn.textContent = '⏳ 安装中...';
  document.getElementById('modalTitle').textContent = `安装：${label}`;
  document.getElementById('installOutput').textContent = `⏳ 正在运行：\nnpx clawhub install ${slug}\n\n（最多等待 2 分钟...）`;
  document.getElementById('installNote').textContent = '';
  document.getElementById('installModal').classList.add('open');
  try {
    const fd = new FormData(); fd.append('action','install'); fd.append('skill', slug);
    const d = await fetch('', {method:'POST',body:fd}).then(r=>r.json());
    document.getElementById('installOutput').textContent = d.output || '（无输出）';
    document.getElementById('installNote').className = 'install-note ok';
    document.getElementById('installNote').textContent = '✅ 安装命令已执行，请刷新本地 Skills 查看状态';
    // 乐观更新
    const ls = localSkills.find(x => x.slug === slug);
    if (ls) { ls.status = 'ready'; renderLocal(); }
  } catch(e) {
    document.getElementById('installOutput').textContent = '请求失败: ' + e.message;
    document.getElementById('installNote').className = 'install-note err';
    document.getElementById('installNote').textContent = '❌ 安装失败';
    btn.disabled = false;
    btn.classList.remove('installing');
    btn.textContent = '⬇ 安装';
  }
}

function closeModal() { document.getElementById('installModal').classList.remove('open'); }

// ── Agent FAB ─────────────────────────────────────────────
let _at=null;
function agentToggle(){
  const ov=document.getElementById('agentOverlay'),pn=document.getElementById('agentPanel');
  const o=!pn.classList.contains('open');
  ov.classList.toggle('open',o);pn.classList.toggle('open',o);
  if(o){_agRef();_at=setInterval(_agRef,30000);}else clearInterval(_at);
}
async function _agRef(){
  try{
    const d=await fetch('/monitor/agent_status.php?_='+Date.now()).then(r=>r.json());
    document.getElementById('agentFab').classList.toggle('busy',d.status!=='idle');
    const c=d.status==='idle'?'var(--text2)':'var(--green)';
    document.getElementById('agentContent').innerHTML=`<div style="background:var(--bg3);border-radius:10px;padding:10px 12px"><div style="font-weight:700;color:${c}">${d.status==='idle'?'💤':'⚡'} ${d.task}</div><div style="font-size:10px;color:var(--text3);margin-top:3px">${d.updated_str}</div></div>`;
  }catch(e){}
}
setInterval(async()=>{try{const d=await fetch('/monitor/agent_status.php?_='+Date.now()).then(r=>r.json());document.getElementById('agentFab').classList.toggle('busy',d.status!=='idle');}catch(e){}},120000);

// ── 初始化 ────────────────────────────────────────────────
initMarketHints();
loadLocal();
</script>
</body>
</html>
