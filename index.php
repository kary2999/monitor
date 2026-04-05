<?php
// ===================== 访问控制（纯 IP 白名单）=====================
require_once __DIR__ . '/acl_check.php';
session_start();

// ACL 权限检查
$aclPerm = checkIpPermission();

// ===================== 代理：Binance depth（绕过客户端网络限制）=====================
if (isset($_GET['proxy']) && $_GET['proxy'] === 'bn_depth' && !empty($_GET['symbol'])) {
    $sym = preg_replace('/[^A-Z0-9]/', '', strtoupper($_GET['symbol']));
    $ch  = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL            => "https://api.binance.com/api/v3/depth?symbol={$sym}&limit=500",
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 10,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_USERAGENT      => 'Mozilla/5.0',
    ]);
    $body = curl_exec($ch);
    curl_close($ch);
    header('Content-Type: application/json');
    echo $body ?: '{"error":"fetch failed"}';
    exit;
}

function getClientIp(): string {
    foreach (['HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'REMOTE_ADDR'] as $k) {
        if (!empty($_SERVER[$k])) {
            return trim(explode(',', $_SERVER[$k])[0]);
        }
    }
    return '';
}

$clientIp = getClientIp();

// 未授权或访客 -> 重定向到引导页
if (!$aclPerm['allowed'] || $aclPerm['role'] === 'guest') {
    header('Location: /monitor/welcome.html');
    exit;
}

// ===================== CONFIG =====================
define('APP_ID',          'AwyOTFRlsfQ5mRkqwCNaEd5T');
define('BASE_URL',        'https://app.nn88zl.com/spot/read');
define('PRICE_WARN_PCT',  0.3);
define('PRICE_ERR_PCT',   1.0);
define('SPREAD_WARN_PCT', 0.3);
define('SPREAD_ERR_PCT',  1.0);
define('STALE_WARN_SEC',  30);
define('STALE_ERR_SEC',   60);
define('LAT_WARN_MS',     1000);
define('LAT_ERR_MS',      2000);
define('DEPTH_STALE_MIN', 30);
define('DEPTH_MIN_ORDERS',5);

// ===================== 深度分析工具 =====================
define('DEPTH_BN_RATIO_WARN', 20.0);  // 低于 Binance 20% 警告
define('DEPTH_BN_RATIO_ERR',   5.0);  // 低于 Binance 5% 错误

// 解析 depth_analyze 字符串 → ['1'=>['bid'=>USDT,'ask'=>USDT], '0.5'=>...]
function parseDepthAnalyze(string $s): array {
    $out = [];
    preg_match_all('/([\d.]+)%\s*:\s*([\d.]+K?)\s*\/\s*([\d.]+K?)/u',
        strip_tags($s), $m, PREG_SET_ORDER);
    foreach ($m as $row) {
        $out[(string)(float)$row[1]] = [
            'bid' => parseKNum($row[2]),
            'ask' => parseKNum($row[3]),
        ];
    }
    return $out;
}
function parseKNum(string $s): float {
    $s = trim($s);
    return substr($s, -1) === 'K' ? (float)substr($s,0,-1)*1000 : (float)$s;
}

// 基于价格档位动态计算盘口差阈值（不同量级市场特征不同）
function getSpreadThresholds(float $price): array {
    if ($price <= 0)     return ['warn' => 0.3,  'err' => 1.0];
    if ($price >= 10000) return ['warn' => 0.05, 'err' => 0.15];  // BTC 类
    if ($price >= 1000)  return ['warn' => 0.08, 'err' => 0.25];  // ETH 类
    if ($price >= 100)   return ['warn' => 0.1,  'err' => 0.3];
    if ($price >= 10)    return ['warn' => 0.15, 'err' => 0.5];
    if ($price >= 1)     return ['warn' => 0.2,  'err' => 0.8];
    if ($price >= 0.1)   return ['warn' => 0.3,  'err' => 1.0];
    if ($price >= 0.01)  return ['warn' => 0.5,  'err' => 1.5];
    if ($price >= 0.001) return ['warn' => 1.0,  'err' => 3.0];
    return ['warn' => 2.0, 'err' => 5.0];  // SHIB 类
}

// 从 Binance depth 计算 1% 范围内的 USDT 深度
function calcBnDepth1Pct(array $bids, array $asks, float $mid): array {
    $low  = $mid * 0.99;
    $high = $mid * 1.01;
    $bidU = 0.0;
    foreach ($bids as $b) {
        $p = (float)$b[0];
        if ($p >= $low) $bidU += $p * (float)$b[1];
    }
    $askU = 0.0;
    foreach ($asks as $a) {
        $p = (float)$a[0];
        if ($p <= $high) $askU += $p * (float)$a[1];
    }
    return ['bid' => $bidU, 'ask' => $askU];
}

// 主深度分析（不含 Binance 对比，Binance 在 depth_all 里合并）
function analyzeDepth(array $data, ?array $bnDepth = null): array {
    $d      = $data['data'];
    $stats  = $d['stats'] ?? [];
    $asks   = $d['asks'] ?? [];
    $bids   = $d['bids'] ?? [];
    $orders = array_merge($d['depth']['ask'] ?? [], $d['depth']['bid'] ?? []);

    // 最新挂单时间
    $minAge = PHP_INT_MAX;
    foreach ($orders as $o) {
        $p = explode(':', $o['intval_time'] ?? '999:0:0');
        $m = (int)$p[0]*60 + (int)($p[1]??0);
        if ($m < $minAge) $minAge = $m;
    }
    if ($minAge === PHP_INT_MAX) $minAge = -1;

    $askCnt    = count($asks);
    $bidCnt    = count($bids);
    $diffRate  = (float)($stats['diff_rate'] ?? 0);
    $markPrice = (float)($stats['mark_price'] ?? 0);

    // 解析 depth_analyze 得到我们的 1% USDT 深度
    $daLevels = parseDepthAnalyze($d['depth_analyze'] ?? '');
    $our1pct  = $daLevels['1'] ?? $daLevels['1.0'] ?? null;

    $issues = []; $sev = 'ok';

    // 1. 挂单数
    if ($askCnt===0 || $bidCnt===0) {
        $issues[]=['l'=>'e','t'=>($askCnt===0?'无卖单':'').($bidCnt===0?' 无买单':'')];
        $sev='error';
    } elseif ($askCnt < DEPTH_MIN_ORDERS || $bidCnt < DEPTH_MIN_ORDERS) {
        $issues[]=['l'=>'w','t'=>"挂单少 ask{$askCnt}/bid{$bidCnt}"];
        $sev='warn';
    }

    // 2. 挂单新鲜度
    if ($minAge >= DEPTH_STALE_MIN) {
        $issues[]=['l'=>'e','t'=>"最新单{$minAge}min前"];
        $sev='error';
    }

    // 3. 深度价差
    if ($diffRate >= SPREAD_ERR_PCT) {
        $issues[]=['l'=>'e','t'=>sprintf('深度价差%.3f%%',$diffRate)];
        $sev='error';
    } elseif ($diffRate >= SPREAD_WARN_PCT) {
        $issues[]=['l'=>'w','t'=>sprintf('深度价差%.3f%%',$diffRate)];
        if ($sev==='ok') $sev='warn';
    }

    // 4. 对比 Binance 深度
    $bnRatioBid = null;
    $bnRatioAsk = null;
    $bnBid1pct  = null;
    $bnAsk1pct  = null;

    if ($bnDepth && $our1pct && $markPrice > 0) {
        $bn = calcBnDepth1Pct($bnDepth['bids'] ?? [], $bnDepth['asks'] ?? [], $markPrice);
        $bnBid1pct = $bn['bid'];
        $bnAsk1pct = $bn['ask'];
        if ($bnBid1pct > 0) $bnRatioBid = $our1pct['bid'] / $bnBid1pct * 100;
        if ($bnAsk1pct > 0) $bnRatioAsk = $our1pct['ask'] / $bnAsk1pct * 100;
        $minRatio = min($bnRatioBid ?? PHP_INT_MAX, $bnRatioAsk ?? PHP_INT_MAX);
        if ($minRatio < DEPTH_BN_RATIO_ERR) {
            $issues[]=['l'=>'e','t'=>sprintf('仅Binance %.2f%%',$minRatio)];
            $sev='error';
        } elseif ($minRatio < DEPTH_BN_RATIO_WARN) {
            $issues[]=['l'=>'w','t'=>sprintf('仅Binance %.2f%%',$minRatio)];
            if ($sev==='ok') $sev='warn';
        }
    } elseif ($bnDepth === null) {
        // Binance 无此交易对
        $issues[]=['l'=>'w','t'=>'Binance无对应交易对'];
        if ($sev==='ok') $sev='warn';
    }

    return [
        'sev'         => $sev,
        'issues'      => $issues,
        'ask'         => $askCnt,
        'bid'         => $bidCnt,
        'order_num'   => (int)($stats['order_num']??0),
        'diff_rate'   => $diffRate,
        'fresh_min'   => $minAge,
        'mark_price'  => $markPrice,
        'our_bid_1pct'=> $our1pct['bid'] ?? null,
        'our_ask_1pct'=> $our1pct['ask'] ?? null,
        'bn_bid_1pct' => $bnBid1pct,
        'bn_ask_1pct' => $bnAsk1pct,
        'bn_ratio_bid'=> $bnRatioBid,
        'bn_ratio_ask'=> $bnRatioAsk,
    ];
}

// 深度检测已全部迁移到客户端 JS（CORS 已开放，直接 fetch）

// ===================== HELPERS =====================
// ===================== 评分函数 =====================
// 价格偏差得分 0-30
function calcPriceScore(?float $dev): int {
    if ($dev === null) return 0;
    if ($dev <= 0) return 30;
    $warn = PRICE_WARN_PCT; $err = PRICE_ERR_PCT;
    if ($dev >= $err) return 0;
    if ($dev >= $warn) return (int)round(20 * ($err - $dev) / ($err - $warn));
    return (int)round(20 + 10 * ($warn - $dev) / $warn);
}
// 盘口差得分 0-20
function calcSpreadScore(float $spread, float $warn, float $err): int {
    if ($spread <= 0) return 20;
    if ($spread >= $err) return 0;
    if ($spread >= $warn) return (int)round(15 * ($err - $spread) / ($err - $warn));
    return (int)round(15 + 5 * ($warn - $spread) / $warn);
}

function fetchMulti(array $urls, int $to=10): array {
    $mh=curl_multi_init(); $hs=[];
    foreach($urls as $k=>$u){
        $ch=curl_init();
        curl_setopt_array($ch,[CURLOPT_URL=>$u,CURLOPT_RETURNTRANSFER=>true,
            CURLOPT_TIMEOUT=>$to,CURLOPT_SSL_VERIFYPEER=>false,CURLOPT_USERAGENT=>'Mozilla/5.0']);
        curl_multi_add_handle($mh,$ch); $hs[$k]=$ch;
    }
    $r=null; do{curl_multi_exec($mh,$r);curl_multi_select($mh,0.5);}while($r>0);
    $res=[];
    foreach($hs as $k=>$ch){
        $b=curl_multi_getcontent($ch);
        $res[$k]=$b?@json_decode($b,true):null;
        curl_multi_remove_handle($mh,$ch);
    }
    curl_multi_close($mh); return $res;
}
function sScore(string $s):int{return['error'=>2,'warn'=>1,'ok'=>0][$s]??0;}
function maxSev(string $a,string $b):string{return sScore($a)>=sScore($b)?$a:$b;}
function fp(float $v):string{
    if($v==0)return '—';
    if($v<0.00001)return number_format($v,10);
    if($v<0.0001)return number_format($v,8);
    if($v<0.01)return number_format($v,7);
    if($v<1)return number_format($v,5);
    if($v<100)return number_format($v,4);
    return number_format($v,2);
}
function parseEP(string $s):?array{
    if(!preg_match('/卖:\s*([\d.]+);\s*买:\s*([\d.]+);\s*时差:\s*(\d+)/u',$s,$m))return null;
    return['ask'=>(float)$m[1],'bid'=>(float)$m[2],'lat'=>(int)$m[3]];
}

// ===================== FETCH DATA =====================
// 基准对标优先级：币安 > Gate > Bybit > 最低延迟兜底
define('BENCH_PRIORITY', ['binance', 'gate', 'bybit']);

$t0 = microtime(true);
$raw = fetchMulti([
    'ticker'  => BASE_URL.'/pub/tickerPrice?app_id='.APP_ID,
    'info'    => BASE_URL.'/pub/exchangeInfo?app_id='.APP_ID,
    'exPrice' => BASE_URL.'/debug/exchangePrice',
    'kline'   => BASE_URL.'/pub/lastKlineAll',
    'symbol'  => 'https://app.nn88zl.com/spot/write/debug/symbol', // 自主做市检测
]);

// 解析自主做市交易对 (is_hedge=0)
$selfMmSymbols = [];
$allSymbolsFromApi = [];
foreach (($raw['symbol']['data'] ?? []) as $s) {
    if (($s['status'] ?? 0) == 1) {
        $allSymbolsFromApi[$s['symbol_id']] = $s;
        if (($s['is_hedge'] ?? 1) == 0) {
            $selfMmSymbols[$s['symbol_id']] = $s['name'];
        }
    }
}
$now       = time();
$fetchTime = date('H:i:s');
$tickers   = $raw['ticker']['data'] ?? [];
$symMap    = [];
foreach(($raw['info']['data']['symbols']??[]) as $s) $symMap[$s['symbol_id']]=$s;

// 构建 K 线映射 sid => {o,c,h,l,t}
$klineMap = [];
foreach(($raw['kline']['data']['kline'] ?? []) as $k) {
    $klineMap[(int)$k['symbol_id']] = [
        'o'=>(float)$k['o'],'c'=>(float)$k['c'],
        'h'=>(float)$k['h'],'l'=>(float)$k['l'],
        't'=>(int)$k['t'],
    ];
}

// parse exchangePrice，基准按优先级选取
$epMap = [];
foreach(($raw['exPrice']['data']??[]) as $sid=>$sd){
    $srcs=[]; $lowestLatMid=null; $lowestLat=PHP_INT_MAX; $lowestSrc=null;
    foreach(($sd['price']??[]) as $ex=>$str){
        $p=parseEP($str); if(!$p) continue;
        $mid=($p['ask']+$p['bid'])/2;
        $srcs[]=array_merge($p,['name'=>$ex,'mid'=>$mid]);
        if($p['lat']<$lowestLat&&$mid>0){$lowestLat=$p['lat'];$lowestLatMid=$mid;$lowestSrc=$ex;}
    }
    // 优先级选基准：binance > gate > bybit > 最低延迟
    $srcsIdx   = array_column($srcs, null, 'name');
    $bestMid=null; $bestLat=PHP_INT_MAX; $bestSrc=null;
    foreach(BENCH_PRIORITY as $pref){
        if(isset($srcsIdx[$pref]) && $srcsIdx[$pref]['mid']>0){
            $s=$srcsIdx[$pref]; $bestMid=$s['mid']; $bestLat=$s['lat']; $bestSrc=$pref; break;
        }
    }
    if(!$bestMid){ $bestMid=$lowestLatMid; $bestLat=$lowestLat; $bestSrc=$lowestSrc; }
    $maxLat = empty($srcs)?-1:max(array_column($srcs,'lat'));
    $epMap[(int)$sid]=['best_mid'=>$bestMid,'best_src'=>$bestSrc,
        'best_lat'=>$bestLat===PHP_INT_MAX?-1:$bestLat,
        'max_lat'=>$maxLat,'src_count'=>count($srcs),'srcs'=>$srcs,'srcs_idx'=>$srcsIdx];
}

// build rows
$rows=[];
foreach($tickers as $sid=>$tk){
    $info=$symMap[$sid]??null;
    if(!$info||($info['status']??0)!=1) continue;
    $name    = strtoupper(str_replace('_','/',$info['name']));
    $ourBid  = (float)$tk['bid'];
    $ourAsk  = (float)$tk['ask'];
    $ourLast = (float)$tk['last'];
    $ourMid  = ($ourBid+$ourAsk)/2;
    $stale   = $now-(int)$tk['time'];
    $spread  = $ourMid>0?abs($ourAsk-$ourBid)/$ourMid*100:0;
    $ep        = $epMap[(int)$sid]??null;
    $refMid    = $ep['best_mid']??null;
    $refSrc    = $ep['best_src']??null;
    $maxLat    = $ep['max_lat']??-1;
    $bestLat   = $ep['best_lat']??-1;
    $srcCnt    = $ep['src_count']??0;
    $srcsIdx   = $ep['srcs_idx']??[];
    $dev       = ($refMid&&$ourMid>0)?abs($ourMid-$refMid)/$refMid*100:null;
    $devSign   = ($refMid&&$ourMid>0)?($ourMid-$refMid)/$refMid*100:null; // 带符号
    $spreadThr = getSpreadThresholds($ourLast);

    // 逐交易所偏差（带符号）
    $exDevs = [];
    foreach(($ep['srcs']??[]) as $s){
        if($s['mid']>0 && $ourMid>0){
            $exDevs[$s['name']]=['mid'=>$s['mid'],'lat'=>$s['lat'],'dev'=>($ourMid-$s['mid'])/$s['mid']*100];
        }
    }

    // K 线检测（最近1分钟，±0.8% 容差内才检查）
    $kline    = $klineMap[(int)$sid]??null;
    $klineAge = $kline ? ($now - $kline['t']) : -1;
    $klineOk  = true; $klineIssue = null;
    if($kline && $klineAge < 120 && $ourLast > 0){
        $klineDevH = ($ourLast - $kline['h']) / $kline['h'] * 100;
        $klineDevL = ($kline['l'] - $ourLast) / $kline['l'] * 100;
        if($klineDevH > 0.5){
            $klineOk=false; $klineIssue=sprintf('超K高%.3f%%',$klineDevH);
        } elseif($klineDevL > 0.5){
            $klineOk=false; $klineIssue=sprintf('低K低%.3f%%',$klineDevL);
        }
    }

    $issues=[]; $sev='ok';
    if($stale>=STALE_ERR_SEC){$issues[]=['l'=>'e','t'=>"牌价过期{$stale}s"];$sev='error';}
    elseif($stale>=STALE_WARN_SEC){$issues[]=['l'=>'w','t'=>"牌价偏旧{$stale}s"];$sev=maxSev($sev,'warn');}
    if($ourBid<=0||$ourAsk<=0){$issues[]=['l'=>'e','t'=>'无买卖价'];$sev='error';}
    if($spread>=$spreadThr['err']){$issues[]=['l'=>'e','t'=>sprintf('价差%.3f%%',$spread)];$sev='error';}
    elseif($spread>=$spreadThr['warn']){$issues[]=['l'=>'w','t'=>sprintf('价差%.3f%%',$spread)];$sev=maxSev($sev,'warn');}
    if($dev!==null){
        if($dev>=PRICE_ERR_PCT){$issues[]=['l'=>'e','t'=>sprintf('偏离%s %.3f%%',$refSrc,$dev)];$sev='error';}
        elseif($dev>=PRICE_WARN_PCT){$issues[]=['l'=>'w','t'=>sprintf('偏离%s %.3f%%',$refSrc,$dev)];$sev=maxSev($sev,'warn');}
    } elseif(!$refMid){$issues[]=['l'=>'w','t'=>'无基准价'];$sev=maxSev($sev,'warn');}
    if($maxLat>=LAT_ERR_MS){$issues[]=['l'=>'e','t'=>"源延迟{$maxLat}ms"];$sev='error';}
    elseif($maxLat>=LAT_WARN_MS){$issues[]=['l'=>'w','t'=>"源延迟{$maxLat}ms"];$sev=maxSev($sev,'warn');}
    if($srcCnt===1){$issues[]=['l'=>'w','t'=>'仅1个价格源'];$sev=maxSev($sev,'warn');}
    if(!$klineOk && $klineIssue){$issues[]=['l'=>'w','t'=>'K线:'.$klineIssue];$sev=maxSev($sev,'warn');}

    $rows[]=[
        'sid'=>(int)$sid,'name'=>$name,
        'bid'=>$ourBid,'ask'=>$ourAsk,'last'=>$ourLast,'mid'=>$ourMid,
        'spread'=>$spread,'ref_mid'=>$refMid,'ref_src'=>$refSrc,
        'max_lat'=>$maxLat,'best_lat'=>$bestLat,'src_cnt'=>$srcCnt,
        'dev'=>$dev,'dev_sign'=>$devSign,'stale'=>$stale,
        'issues'=>$issues,'sev'=>$sev,
        'spread_warn'=>$spreadThr['warn'],'spread_err'=>$spreadThr['err'],
        'srcs'=>array_map(function($s){return ['n'=>$s['name'],'lat'=>$s['lat']];}, $ep['srcs']??[]),
        'ex_devs'=>$exDevs,
        'kline'=>$kline,'kline_age'=>$klineAge,'kline_ok'=>$klineOk,
        'base_score' => calcPriceScore($dev) + calcSpreadScore($spread, $spreadThr['warn'], $spreadThr['err']),
        'is_self_mm' => isset($selfMmSymbols[(int)$sid]), // 自主做市标记
    ];
}
usort($rows, function($a,$b){
    $d = sScore($b['sev'])-sScore($a['sev']);
    if ($d !== 0) return $d;
    return ($b['dev']??0) <=> ($a['dev']??0);
});

$total  = count($rows);
$errCnt = count(array_filter($rows, function($r){return $r['sev']==='error';}));
$wrnCnt = count(array_filter($rows, function($r){return $r['sev']==='warn';}));
$okCnt  = count(array_filter($rows, function($r){return $r['sev']==='ok';}));
$elapsed= round((microtime(true)-$t0)*1000);

// 自主做市对比检测
$panelSids = array_column($rows, 'sid');
$selfMmInPanel = array_filter($selfMmSymbols, function($name, $sid) use ($panelSids) { return in_array($sid, $panelSids); }, ARRAY_FILTER_USE_BOTH);
$selfMmMissing = array_filter($selfMmSymbols, function($name, $sid) use ($panelSids) { return !in_array($sid, $panelSids); }, ARRAY_FILTER_USE_BOTH);
$selfMmCount = count($selfMmSymbols);
$selfMmInPanelCount = count($selfMmInPanel);
$selfMmMissingCount = count($selfMmMissing);
$allSids = array_column($rows,'sid');
// sid => 原始名称（供 depth_one 接口用）
$allSyms = [];
foreach ($rows as $r) {
    $info = $symMap[$r['sid']] ?? null;
    if ($info) $allSyms[$r['sid']] = $info['name'];
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1,maximum-scale=1,user-scalable=no">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="theme-color" content="#0d1117">
<title>铺单监控</title>
<style>
:root{
  --bg:#0d1117;--bg2:#161b22;--bg3:#21262d;
  --border:#30363d;--border2:#21262d;
  --text:#c9d1d9;--text2:#8b949e;--text3:#6e7681;
  --green:#3fb950;--yellow:#e3b341;--red:#f85149;--blue:#58a6ff;
  --green-bg:#0d2a0d;--yellow-bg:#2d2200;--red-bg:#3d1c1c;--blue-bg:#0c1e36;
}
body.light{
  --bg:#f6f8fa;--bg2:#ffffff;--bg3:#f0f2f5;
  --border:#d0d7de;--border2:#e8eaed;
  --text:#1f2328;--text2:#636c76;--text3:#9198a1;
  --green:#1a7f37;--yellow:#9a6700;--red:#cf222e;--blue:#0969da;
  --green-bg:#dafbe1;--yellow-bg:#fff8c5;--red-bg:#ffebe9;--blue-bg:#ddf4ff;
}
*{box-sizing:border-box;margin:0;padding:0;-webkit-tap-highlight-color:transparent}
html,body{height:100%;background:var(--bg);color:var(--text);font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',system-ui,sans-serif;font-size:14px;overscroll-behavior:none}

/* TOP BAR */
.topbar{position:sticky;top:0;z-index:100;background:var(--bg2);border-bottom:1px solid var(--border);padding:0 16px;height:52px;display:flex;align-items:center;gap:12px}
.topbar-title{font-size:16px;font-weight:700;color:#f0f6fc;flex:1}
.topbar-time{font-size:11px;color:var(--text3)}

/* 自动刷新 */
.auto-refresh-wrap{display:flex;align-items:center;gap:8px;padding:4px 10px;background:var(--bg3);border-radius:8px;border:1px solid var(--border)}
.auto-refresh-toggle{position:relative;width:36px;height:20px;cursor:pointer}
.auto-refresh-toggle input{opacity:0;width:0;height:0}
.toggle-slider{position:absolute;inset:0;background:var(--border);border-radius:10px;transition:.3s}
.toggle-slider:before{content:'';position:absolute;width:16px;height:16px;left:2px;top:2px;background:#fff;border-radius:50%;transition:.3s}
.auto-refresh-toggle input:checked+.toggle-slider{background:var(--green)}
.auto-refresh-toggle input:checked+.toggle-slider:before{transform:translateX(16px)}
.auto-refresh-select{background:transparent;border:none;color:var(--text);font-size:12px;cursor:pointer;outline:none}
.auto-refresh-select option{background:var(--bg2);color:var(--text)}
.countdown-text{font-size:11px;color:var(--text3);min-width:30px}
.btn-refresh{width:36px;height:36px;border-radius:50%;border:1px solid var(--border);background:var(--bg3);color:var(--text);display:flex;align-items:center;justify-content:center;cursor:pointer;font-size:16px;transition:.2s}
.btn-refresh:active{background:var(--border);transform:scale(.92)}
.btn-refresh.spinning svg{animation:spin .8s linear infinite}
@keyframes spin{to{transform:rotate(360deg)}}

/* STATS CARDS */
.stats{display:grid;grid-template-columns:repeat(3,1fr);gap:10px;padding:14px 16px}
.stat-card{background:var(--bg2);border-radius:12px;padding:12px;text-align:center;border:1px solid var(--border2)}
.stat-card .num{font-size:28px;font-weight:700;line-height:1}
.stat-card .lbl{font-size:11px;color:var(--text2);margin-top:4px}
.stat-error .num{color:var(--red)}
.stat-warn  .num{color:var(--yellow)}
.stat-ok    .num{color:var(--green)}

/* PROGRESS BAR */
.progress-bar{height:4px;background:var(--bg3);border-radius:2px;margin:0 16px 14px;overflow:hidden}
.progress-fill{height:100%;border-radius:2px;background:linear-gradient(90deg,var(--red),var(--yellow));transition:width .3s}

/* SEARCH + FILTER */
.search-wrap{padding:0 16px 10px}
.search-input{width:100%;background:var(--bg2);border:1px solid var(--border);border-radius:10px;color:var(--text);font-size:14px;padding:10px 14px;outline:none}
.search-input::placeholder{color:var(--text3)}
.search-input:focus{border-color:var(--blue)}

.tabs{display:flex;gap:6px;padding:0 16px 12px;overflow-x:auto;-webkit-overflow-scrolling:touch;scrollbar-width:none}
.tabs::-webkit-scrollbar{display:none}
.tab{flex-shrink:0;padding:6px 14px;border-radius:20px;font-size:13px;font-weight:500;border:1px solid var(--border);background:var(--bg2);color:var(--text2);cursor:pointer;transition:.15s}
.tab.active{color:#fff;border-color:transparent}
.tab-all.active   {background:#1f6feb;color:#fff}
.tab-error.active {background:var(--red-bg);color:var(--red);border-color:var(--red)}
.tab-warn.active  {background:var(--yellow-bg);color:var(--yellow);border-color:var(--yellow)}
.tab-ok.active    {background:var(--green-bg);color:var(--green);border-color:var(--green)}
.tab-selfmm.active{background:#2d1f3d;color:#a855f7;border-color:#a855f7}

/* 排序按钮组 */
.sort-group{display:flex;gap:4px;margin-left:auto}
.btn-sort{padding:6px 14px;border-radius:8px;background:var(--bg3);border:1px solid var(--border);color:var(--text2);font-size:13px;font-weight:500;cursor:pointer}
.btn-sort.active{background:var(--blue-bg);color:var(--blue);border-color:var(--blue)}
.btn-sort-dir{padding:6px 10px;border-radius:8px;background:var(--bg3);border:1px solid var(--border);color:var(--text2);font-size:14px;font-weight:700;cursor:pointer;min-width:32px}
.btn-sort-dir.asc{color:var(--green)}
.btn-sort-dir.desc{color:var(--red)}

/* 自主做市检测状态栏 */
.selfmm-bar{margin:0 16px 12px;padding:10px 14px;border-radius:10px;font-size:13px;display:flex;flex-wrap:wrap;gap:8px;align-items:center}
.selfmm-bar.selfmm-ok{background:var(--green-bg);border:1px solid var(--green);color:var(--green)}
.selfmm-bar.selfmm-warn{background:var(--yellow-bg);border:1px solid var(--yellow);color:var(--yellow)}
.selfmm-missing{font-size:12px;display:flex;flex-wrap:wrap;gap:4px}
.selfmm-chip{background:var(--red-bg);color:var(--red);padding:2px 8px;border-radius:12px;font-size:11px;font-weight:600}

/* 自主做市标记 */
.selfmm-badge{display:inline-block;padding:2px 6px;border-radius:4px;font-size:9px;font-weight:700;background:#2d1f3d;color:#a855f7;margin-left:6px;vertical-align:middle}

/* DEPTH BAR */
.depth-bar{margin:0 16px 12px;background:var(--bg2);border-radius:10px;padding:10px 14px;display:flex;align-items:center;gap:10px;border:1px solid var(--border2)}
.depth-bar-text{flex:1;font-size:13px;color:var(--text2)}
.depth-bar-progress{font-size:12px;color:var(--blue);font-weight:600}
.btn-depth{padding:7px 14px;border-radius:8px;background:var(--blue-bg);border:1px solid var(--blue);color:var(--blue);font-size:13px;font-weight:600;cursor:pointer;white-space:nowrap}
.btn-depth:active{opacity:.7}

/* TRUST COUNTER BAR */
.trust-bar{margin:0 16px 12px;background:var(--bg2);border-radius:10px;padding:10px 14px;display:flex;align-items:center;gap:10px;border:1px solid var(--border2)}
.trust-bar-text{flex:1;font-size:13px;color:var(--text2)}
.btn-trust{padding:7px 14px;border-radius:8px;background:#1a2a1a;border:1px solid var(--green);color:var(--green);font-size:13px;font-weight:600;cursor:pointer;white-space:nowrap}
.btn-trust:active{opacity:.7}

/* CARD TRUST COUNTER */
.card-trust{margin:0 14px 12px;border-radius:8px;padding:7px 10px;font-size:12px;line-height:1.6;border-left:3px solid var(--border)}
.card-trust.trust-ok {border-left-color:var(--green);background:#0d1f0d}
.card-trust.trust-warn{border-left-color:var(--yellow);background:var(--yellow-bg)}
.card-trust.trust-err {border-left-color:var(--red);background:var(--red-bg)}

/* SCORE BADGE */
.score-badge{display:flex;flex-direction:column;align-items:center;justify-content:center;min-width:52px;padding:4px 8px;border-radius:10px;border:1px solid var(--border);background:var(--bg3)}
.score-badge .score-num{font-size:20px;font-weight:800;line-height:1;font-variant-numeric:tabular-nums}
.score-badge .score-lbl{font-size:9px;color:var(--text3);margin-top:1px;letter-spacing:.3px}
.score-hi .score-num{color:var(--green)}
.score-md .score-num{color:var(--yellow)}
.score-lo .score-num{color:var(--red)}

/* SORT BUTTON */
.btn-sort{flex-shrink:0;padding:6px 14px;border-radius:20px;font-size:13px;font-weight:600;border:1px solid var(--border);background:var(--bg2);color:var(--text2);cursor:pointer;transition:.15s}
.btn-sort.active{background:var(--blue-bg);border-color:var(--blue);color:var(--blue)}

/* CARDS */
.cards{padding:0 16px;display:flex;flex-direction:column;gap:10px;padding-bottom:80px}

/* 翻转卡片容器 */
.card-flip-container{perspective:1000px;margin-bottom:0}
.card-flip{position:relative;transition:transform 0.6s;transform-style:preserve-3d}
.card-flip.flipped{transform:rotateY(180deg)}
.card-flip{user-select:none;-webkit-user-select:none;cursor:pointer}
.card-front,.card-back{backface-visibility:hidden;-webkit-backface-visibility:hidden}
.card-front{position:relative;z-index:2}
.card-back{position:absolute;top:0;left:0;right:0;transform:rotateY(180deg);z-index:1}

.card{background:var(--bg2);border-radius:14px;overflow:hidden;border:1px solid var(--border2);transition:.2s}
.card:active{opacity:.85}

/* 评分详情（卡片背面）*/
.score-detail{background:var(--bg2);border-radius:14px;border:1px solid var(--border2);padding:14px}
.score-detail-header{display:flex;align-items:center;justify-content:space-between;margin-bottom:12px;padding-bottom:10px;border-bottom:1px solid var(--border)}
.score-detail-title{font-size:14px;font-weight:700;color:var(--text)}
.score-detail-total{font-size:24px;font-weight:800}
.score-detail-list{display:flex;flex-direction:column;gap:8px}
.score-item{display:flex;justify-content:space-between;align-items:center;font-size:12px}
.score-item-label{color:var(--text2)}
.score-item-value{font-weight:700;font-family:monospace}
.score-item-value.positive{color:var(--green)}
.score-item-value.negative{color:var(--red)}
.score-item-value.neutral{color:var(--text3)}
.flip-hint{font-size:10px;color:var(--text3);text-align:center;margin-top:10px;cursor:pointer}
.flip-hint:hover{color:var(--blue)}
.card-header{display:flex;align-items:center;padding:12px 14px 8px;gap:8px}
.card-sym{font-size:16px;font-weight:700;color:#f0f6fc;flex:1}
.card-sid{font-size:10px;color:var(--text3)}
.sev-badge{padding:4px 10px;border-radius:20px;font-size:11px;font-weight:700;white-space:nowrap}
.sev-error{background:var(--red-bg);color:var(--red)}
.sev-warn {background:var(--yellow-bg);color:var(--yellow)}
.sev-ok   {background:var(--green-bg);color:var(--green)}

.card-body{padding:0 14px 12px;display:grid;grid-template-columns:1fr 1fr;gap:8px 12px}
.card-field{}
.card-field .fl{font-size:10px;color:var(--text3);margin-bottom:2px;text-transform:uppercase;letter-spacing:.4px}
.card-field .fv{font-size:13px;font-weight:600;font-variant-numeric:tabular-nums}
.fv-price{color:var(--blue)}
.fv-ok  {color:var(--green)}
.fv-warn{color:var(--yellow)}
.fv-err {color:var(--red)}
.fv-grey{color:var(--text2)}

.bid-ask{display:flex;gap:4px;align-items:center}
.bid-ask .bid{color:var(--green)}
.bid-ask .ask{color:var(--red)}
.bid-ask .sep{color:var(--text3)}

.card-sources{padding:0 14px 10px;display:flex;flex-wrap:wrap;gap:4px}
.src-chip{padding:2px 7px;border-radius:4px;font-size:10px;font-weight:600;background:var(--bg3)}
.src-ok  {color:var(--green)}
.src-warn{color:var(--yellow)}
.src-err {color:var(--red)}

.card-issues{padding:0 14px 12px;display:flex;flex-wrap:wrap;gap:4px}
.issue-chip{padding:3px 9px;border-radius:6px;font-size:11px;font-weight:500}
.ic-e{background:var(--red-bg);color:var(--red)}
.ic-w{background:var(--yellow-bg);color:var(--yellow)}

.card-depth{margin:0 14px 12px;background:var(--bg3);border-radius:8px;padding:8px 10px;font-size:12px;color:var(--text2);min-height:30px;line-height:1.6}
.card-depth.d-ok  {border-left:3px solid var(--green)}
.card-depth.d-warn{border-left:3px solid var(--yellow)}
.card-depth.d-err {border-left:3px solid var(--red)}
.depth-tag{display:inline-block;padding:1px 6px;border-radius:4px;font-size:11px;margin:1px}
.dt-e{background:var(--red-bg);color:var(--red)}
.dt-w{background:var(--yellow-bg);color:var(--yellow)}

/* EMPTY */
.empty-state{text-align:center;padding:60px 30px;color:var(--text2)}
.empty-state .ico{font-size:48px;margin-bottom:12px}
.empty-state .msg{font-size:15px}

/* FOOTER */
.footer{position:fixed;bottom:0;left:0;right:0;background:var(--bg2);border-top:1px solid var(--border);padding:10px 16px;display:flex;align-items:center;gap:10px;z-index:50}
.footer-info{flex:1;font-size:11px;color:var(--text3)}
.btn-auto{padding:8px 16px;border-radius:8px;font-size:13px;font-weight:600;border:1px solid var(--border);background:var(--bg3);color:var(--text2);cursor:pointer}
.btn-auto.on{background:var(--blue-bg);border-color:var(--blue);color:var(--blue)}

/* SKELETON */
@keyframes shimmer{0%{opacity:.4}50%{opacity:.8}100%{opacity:.4}}
.shimmer{animation:shimmer 1.4s ease-in-out infinite;background:var(--bg3);border-radius:4px}

/* TOAST */
.toast{position:fixed;top:64px;left:50%;transform:translateX(-50%) translateY(-20px);background:#333;color:#fff;padding:8px 18px;border-radius:20px;font-size:13px;opacity:0;transition:.25s;z-index:200;pointer-events:none;white-space:nowrap}
.toast.show{opacity:1;transform:translateX(-50%) translateY(0)}

/* EX BENCH TABLE */
.ex-bench{margin:0 14px 12px;background:var(--bg3);border-radius:8px;overflow:hidden}
.ex-bench-title{font-size:10px;color:var(--text3);padding:6px 10px 4px;text-transform:uppercase;letter-spacing:.5px;border-bottom:1px solid var(--border2)}
.ex-row{display:flex;align-items:center;gap:6px;padding:5px 10px;border-bottom:1px solid var(--border2);font-size:12px}
.ex-row:last-child{border-bottom:none}
.ex-name{width:70px;color:var(--text2);font-weight:500;flex-shrink:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.ex-name.ex-bench-active{color:var(--blue);font-weight:700}
.ex-price{flex:1;font-variant-numeric:tabular-nums;color:var(--text)}
.ex-dev{width:72px;text-align:right;font-weight:600;font-variant-numeric:tabular-nums;flex-shrink:0}

/* RESPONSIVE */
@media(min-width:600px){
  .cards{display:grid;grid-template-columns:repeat(2,1fr)}
}
@media(min-width:960px){
  .cards{grid-template-columns:repeat(3,1fr)}
  .stats{grid-template-columns:repeat(4,1fr)}
}
/* TAB NAV */
.tab-nav{background:var(--bg2);border-bottom:1px solid var(--border);display:flex;overflow-x:auto;scrollbar-width:none}
.tab-nav::-webkit-scrollbar{display:none}
.tab-nav a{flex-shrink:0;padding:14px 20px;font-size:14px;font-weight:600;color:var(--text2);text-decoration:none;border-bottom:2px solid transparent;transition:.15s;white-space:nowrap}
.tab-nav a.active{color:var(--blue);border-color:var(--blue)}
.tab-nav a:hover{color:var(--text)}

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
  transition:transform .25s ease;
}
#agentOverlay.open{display:block}
#agentPanel.open{display:block}
</style>
</head>
<body>

<!-- TAB NAV -->
<div class="tab-nav">
  <a href="index.php" class="active">📊 铺单监控</a>
  <a href="services.php">🖥 业务服务监控</a>
  <a href="tools.php">🛠 工具箱</a>
  <a href="skills.php">🔌 Skills</a>
  <a href="mysql.php">🗄️ MySQL</a>
  <a href="/golang/">🐹 Go学习</a>
  <a href="token_usage.php">📊 Token消耗</a>
  <?php if ($aclPerm['is_root']): ?><a href="acl.php">🔐 权限管理</a><?php endif; ?>
</div>

<!-- TOP BAR -->
<div class="topbar">
  <span class="topbar-title">🔍 铺单监控</span>
  <span class="topbar-time" id="clock"><?= $fetchTime ?></span>
  
  <!-- 自动刷新 -->
  <div class="auto-refresh-wrap">
    <label class="auto-refresh-toggle">
      <input type="checkbox" id="autoRefreshToggle" onchange="toggleAutoRefresh()">
      <span class="toggle-slider"></span>
    </label>
    <select id="autoRefreshInterval" class="auto-refresh-select" onchange="updateAutoRefreshInterval()">
      <option value="30">30秒</option>
      <option value="60" selected>1分钟</option>
      <option value="120">2分钟</option>
      <option value="300">5分钟</option>
    </select>
    <span id="autoRefreshCountdown" class="countdown-text"></span>
  </div>
  
  <button class="btn-refresh" id="btnTheme" onclick="toggleTheme()" title="切换主题" style="font-size:18px">🌙</button>
  <button class="btn-refresh" id="btnRefresh" onclick="refreshPage()" title="刷新">
    <svg id="refreshIcon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
      <path d="M23 4v6h-6"/><path d="M1 20v-6h6"/>
      <path d="M3.51 9a9 9 0 0114.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0020.49 15"/>
    </svg>
  </button>
</div>

<!-- STATS -->
<div class="stats">
  <div class="stat-card stat-error">
    <div class="num" id="numErr"><?= $errCnt ?></div>
    <div class="lbl">异常</div>
  </div>
  <div class="stat-card stat-warn">
    <div class="num" id="numWarn"><?= $wrnCnt ?></div>
    <div class="lbl">警告</div>
  </div>
  <div class="stat-card stat-ok">
    <div class="num" id="numOk"><?= $okCnt ?></div>
    <div class="lbl">正常</div>
  </div>
</div>

<!-- PROGRESS BAR -->
<?php if ($total > 0): ?>
<div class="progress-bar">
  <div class="progress-fill" style="width:<?= round(($errCnt+$wrnCnt)/$total*100) ?>%"></div>
</div>
<?php endif; ?>

<!-- SEARCH -->
<div class="search-wrap">
  <input class="search-input" type="search" id="searchInput" placeholder="🔎  搜索交易对..." oninput="applyFilter()" autocomplete="off" autocorrect="off" spellcheck="false">
</div>

<!-- TABS -->
<div class="tabs">
  <div class="tab tab-all active" onclick="setTab('all')">全部 <b><?= $total ?></b></div>
  <div class="tab tab-error" onclick="setTab('error')">❌ 异常 <b><?= $errCnt ?></b></div>
  <div class="tab tab-warn"  onclick="setTab('warn')">⚠️ 警告 <b><?= $wrnCnt ?></b></div>
  <div class="tab tab-ok"   onclick="setTab('ok')">✅ 正常 <b><?= $okCnt ?></b></div>
  <div class="tab tab-selfmm" onclick="setTab('selfmm')">🏠 自主做市 <b><?= $selfMmInPanelCount ?></b></div>
  <div class="sort-group">
    <button class="btn-sort" id="btnSort" onclick="toggleSortByScore()">📊 评分排序</button>
    <button class="btn-sort-dir" id="btnSortDir" onclick="toggleSortDirection()" title="排序方向">↓</button>
  </div>
</div>

<!-- 自主做市检测状态 -->
<?php if ($selfMmMissingCount > 0): ?>
<div class="selfmm-bar selfmm-warn">
  <span>⚠️ 自主做市检测：<b><?= $selfMmCount ?></b> 个自主做市交易对，面板已覆盖 <b><?= $selfMmInPanelCount ?></b> 个，<span style="color:var(--red)">缺少 <?= $selfMmMissingCount ?> 个</span></span>
  <span class="selfmm-missing">缺少: <?php foreach($selfMmMissing as $sid => $name): ?><span class="selfmm-chip">#<?= $sid ?> <?= strtoupper($name) ?></span><?php endforeach; ?></span>
</div>
<?php else: ?>
<div class="selfmm-bar selfmm-ok">
  <span>✅ 自主做市检测：<b><?= $selfMmCount ?></b> 个自主做市交易对，面板已全部覆盖</span>
</div>
<?php endif; ?>

<!-- TRUST COUNTER BAR -->
<div class="trust-bar">
  <span class="trust-bar-text">⚙️ 分钟委托次数监控 <span id="trustBarText" style="color:var(--text3);font-size:12px">加载中...</span></span>
  <button class="btn-trust" id="btnTrust" onclick="fetchTrustCounter()">🔄 刷新</button>
</div>

<!-- DEPTH BAR -->
<div class="depth-bar">
  <span class="depth-bar-text">深度检测（挂单数 / 价差 / 新鲜度）</span>
  <span class="depth-bar-progress" id="depthPct" style="display:none"></span>
  <button class="btn-depth" id="btnDepth" onclick="checkAllDepth()">📊 检测</button>
</div>

<!-- CARDS -->
<div class="cards" id="cardList">
<?php foreach ($rows as $r):
  $sc = $r['sev'];
  // 盘口差：动态阈值（按价格档位）
  $spreadClass = $r['spread']>=$r['spread_err']?'fv-err':($r['spread']>=$r['spread_warn']?'fv-warn':'fv-ok');
  $devClass    = ($r['dev']??0)>=PRICE_ERR_PCT?'fv-err':(($r['dev']??0)>=PRICE_WARN_PCT?'fv-warn':'fv-ok');
  // 牌价延迟：≥2s 红，≥1s 黄（展示用，issue badge 仍用30s/60s）
  $staleClass  = $r['stale'] >= 2 ? 'fv-err' : ($r['stale'] >= 1 ? 'fv-warn' : 'fv-ok');
  $latClass    = $r['max_lat']>=LAT_ERR_MS?'fv-err':($r['max_lat']>=LAT_WARN_MS?'fv-warn':'fv-ok');
  // 对标价格：按 best_lat 着色（≥2000ms 红，≥1000ms 黄，无数据置灰）
  $bLat = $r['best_lat'];
  $refPriceClass = !$r['ref_mid'] ? 'fv-grey' : ($bLat >= 2000 ? 'fv-err' : ($bLat >= 1000 ? 'fv-warn' : 'fv-price'));
  // 铺单盘口价：按 stale 着色（≥2s 红，≥1s 黄，无数据置灰）
  $hasBidAsk   = $r['bid'] > 0 || $r['ask'] > 0;
  $bidAskClass = !$hasBidAsk ? 'fv-grey' : ($r['stale'] >= 2 ? 'fv-err' : ($r['stale'] >= 1 ? 'fv-warn' : ''));
  $sevLabel    = ['error'=>'❌ 异常','warn'=>'⚠️ 警告','ok'=>'✅ 正常'][$sc];
?>
<?php
  $bs = $r['base_score'];
  $scoreCls = $bs >= 40 ? 'score-hi' : ($bs >= 25 ? 'score-md' : 'score-lo');
?>
<div class="card-flip-container">
<div class="card-flip" data-sid="<?= $r['sid'] ?>">
<div class="card-front">
<div class="card" data-sev="<?= $sc ?>" data-name="<?= strtolower($r['name']) ?>" data-sid="<?= $r['sid'] ?>" data-base-score="<?= $bs ?>"
  data-price-score="<?= calcPriceScore($r['dev']) ?>" data-spread-score="<?= calcSpreadScore($r['spread'], $r['spread_warn'], $r['spread_err']) ?>"
  data-selfmm="<?= $r['is_self_mm'] ? '1' : '0' ?>">
  <div class="card-header">
    <div style="flex:1;min-width:0">
      <div class="card-sym"><?= htmlspecialchars($r['name']) ?><?php if($r['is_self_mm']): ?><span class="selfmm-badge">自主做市</span><?php endif; ?></div>
      <div class="card-sid">#<?= $r['sid'] ?></div>
    </div>
    <span class="sev-badge sev-<?= $sc ?>"><?= $sevLabel ?></span>
    <div class="score-badge <?= $scoreCls ?>" id="scorebadge-<?= $r['sid'] ?>">
      <div class="score-num"><?= $bs ?>+</div>
      <div class="score-lbl">综合评分</div>
    </div>
  </div>

  <div class="card-body">
    <div class="card-field">
      <div class="fl">最新价（<?= $r['stale'] ?>s 前）</div>
      <div class="fv <?= $staleClass ?>"><?= fp($r['last']) ?></div>
    </div>
    <div class="card-field">
      <div class="fl">盘口差 (≥<?= $r['spread_warn'] ?>% ⚠)</div>
      <div class="fv <?= $spreadClass ?>"><?= number_format($r['spread'],3) ?>%</div>
    </div>
    <div class="card-field" style="grid-column:span 2">
      <div class="fl">铺单盘口（买一 / 卖一）</div>
      <div class="fv bid-ask">
        <?php if (!$hasBidAsk): ?>
          <span class="fv-grey">—</span>
        <?php elseif ($bidAskClass): ?>
          <span class="<?= $bidAskClass ?>"><?= fp($r['bid']) ?></span>
          <span class="sep">/</span>
          <span class="<?= $bidAskClass ?>"><?= fp($r['ask']) ?></span>
        <?php else: ?>
          <span class="bid"><?= fp($r['bid']) ?></span>
          <span class="sep">/</span>
          <span class="ask"><?= fp($r['ask']) ?></span>
        <?php endif; ?>
      </div>
    </div>
    <div class="card-field">
      <div class="fl">对标价<?= $r['ref_src']?" <b style='color:var(--blue)'>{$r['ref_src']}</b>":''; ?><?= $bLat>=0?" <span style='font-weight:400'>{$bLat}ms</span>":''; ?></div>
      <div class="fv <?= $refPriceClass ?>"><?= $r['ref_mid']?fp($r['ref_mid']):'<span class="fv-grey">—</span>' ?></div>
    </div>
    <div class="card-field">
      <div class="fl">偏差（我 vs 基准）</div>
      <?php
        $dSign = $r['dev_sign'];
        $dStr  = $dSign!==null ? sprintf('%+.3f%%', $dSign) : '—';
      ?>
      <div class="fv <?= $devClass ?>"><?= $r['dev']!==null ? $dStr : '<span class="fv-grey">—</span>' ?></div>
    </div>
    <div class="card-field">
      <div class="fl">最大延迟</div>
      <div class="fv <?= $r['max_lat']>=0?$latClass:'fv-grey' ?>"><?= $r['max_lat']>=0?$r['max_lat'].'ms':'—' ?></div>
    </div>
    <?php if($r['kline']): $kl=$r['kline']; $kaStr=$r['kline_age']>=0?$r['kline_age'].'s前':'?'; ?>
    <div class="card-field" style="grid-column:span 2">
      <div class="fl">K线（<?= $kaStr ?>） H:<?= fp($kl['h']) ?> / L:<?= fp($kl['l']) ?></div>
      <?php $klineMsg = '✓ 价格在区间内';
        if(!$r['kline_ok']){ foreach(array_reverse($r['issues']) as $iss){ if(substr($iss['t'],0,strlen('K线:'))==='K线:'){ $klineMsg='⚠ '.substr($iss['t'],strlen('K线:')); break; } } }
      ?>
      <div class="fv <?= $r['kline_ok']?'fv-ok':'fv-warn' ?>"><?= $klineMsg ?></div>
    </div>
    <?php endif; ?>
  </div>

  <?php if (!empty($r['ex_devs'])): ?>
  <div class="ex-bench">
    <div class="ex-bench-title">交易所对比</div>
    <?php
    // 按 bench_priority 排序展示：binance、gate、bybit 优先
    $orderedKeys = array_unique(array_merge(BENCH_PRIORITY, array_keys($r['ex_devs'])));
    foreach($orderedKeys as $exn):
      if(!isset($r['ex_devs'][$exn])) continue;
      $ed = $r['ex_devs'][$exn];
      $isBench = ($exn === $r['ref_src']);
      $dc = abs($ed['dev'])>=PRICE_ERR_PCT?'fv-err':(abs($ed['dev'])>=PRICE_WARN_PCT?'fv-warn':'fv-ok');
      $lc = $ed['lat']>=LAT_ERR_MS?'src-err':($ed['lat']>=LAT_WARN_MS?'src-warn':'src-ok');
    ?>
    <div class="ex-row">
      <span class="ex-name <?= $isBench?'ex-bench-active':'' ?>"><?= $isBench?'★ ':'' ?><?= htmlspecialchars($exn) ?></span>
      <span class="ex-price"><?= fp($ed['mid']) ?></span>
      <span class="ex-dev <?= $dc ?>"><?= sprintf('%+.3f%%',$ed['dev']) ?></span>
      <span class="src-chip <?= $lc ?>" style="margin:0"><?= $ed['lat'] ?>ms</span>
    </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <?php if (!empty($r['issues'])): ?>
  <div class="card-issues">
    <?php foreach($r['issues'] as $i): ?>
    <span class="issue-chip ic-<?= $i['l'] ?>"><?= htmlspecialchars($i['t']) ?></span>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <div class="card-depth" id="depth-<?= $r['sid'] ?>">
    <span style="color:var(--text3)">— 深度未检测</span>
  </div>
  <div class="card-trust" id="trust-<?= $r['sid'] ?>">
    <span style="color:var(--text3)">— 分钟委托次数加载中</span>
  </div>
</div>
</div><!-- /card-front -->

<!-- 卡片背面：评分详情 -->
<div class="card-back">
<div class="score-detail" data-sid="<?= $r['sid'] ?>">
  <div class="score-detail-header">
    <div>
      <div class="score-detail-title"><?= htmlspecialchars($r['name']) ?> 评分详情</div>
      <div style="font-size:11px;color:var(--text3)">#<?= $r['sid'] ?></div>
    </div>
    <div class="score-detail-total <?= $scoreCls ?>" id="total-score-<?= $r['sid'] ?>"><?= $bs ?>+</div>
  </div>
  <div class="score-detail-list">
    <div class="score-item">
      <span class="score-item-label">📈 价格偏差得分</span>
      <span class="score-item-value <?= calcPriceScore($r['dev']) >= 20 ? 'positive' : (calcPriceScore($r['dev']) >= 10 ? 'neutral' : 'negative') ?>" id="price-score-<?= $r['sid'] ?>"><?= calcPriceScore($r['dev']) ?>/30</span>
    </div>
    <div class="score-item">
      <span class="score-item-label">📊 盘口差得分</span>
      <span class="score-item-value <?= calcSpreadScore($r['spread'], $r['spread_warn'], $r['spread_err']) >= 15 ? 'positive' : (calcSpreadScore($r['spread'], $r['spread_warn'], $r['spread_err']) >= 8 ? 'neutral' : 'negative') ?>" id="spread-score-<?= $r['sid'] ?>"><?= calcSpreadScore($r['spread'], $r['spread_warn'], $r['spread_err']) ?>/20</span>
    </div>
    <div class="score-item">
      <span class="score-item-label">📚 深度挂单数</span>
      <span class="score-item-value neutral" id="depth-cnt-score-<?= $r['sid'] ?>">—/15</span>
    </div>
    <div class="score-item">
      <span class="score-item-label">⏱️ 深度新鲜度</span>
      <span class="score-item-value neutral" id="depth-age-score-<?= $r['sid'] ?>">—/20</span>
    </div>
    <div class="score-item">
      <span class="score-item-label">🔗 vs Binance覆盖</span>
      <span class="score-item-value neutral" id="depth-bn-score-<?= $r['sid'] ?>">—/20</span>
    </div>
    <div class="score-item">
      <span class="score-item-label">💹 盘口价差</span>
      <span class="score-item-value neutral" id="depth-spread-score-<?= $r['sid'] ?>">—/10</span>
    </div>
  </div>
  <div style="margin-top:12px;padding-top:10px;border-top:1px solid var(--border);text-align:center">
    <span style="font-size:11px;color:var(--text3)">满分：30+20+50=100 · 双击翻转</span>
  </div>
</div>
</div><!-- /card-back -->

</div><!-- /card-flip -->
</div><!-- /card-flip-container -->
<?php endforeach; ?>
</div>

<!-- EMPTY STATE (hidden by JS) -->
<div class="empty-state" id="emptyState" style="display:none">
  <div class="ico">🎉</div>
  <div class="msg">该筛选条件下无数据</div>
</div>

<!-- FOOTER -->
<div class="footer">
  <div class="footer-info" id="footerInfo">
    共 <?= $total ?> 对 · <?= $elapsed ?>ms · <?= date('m-d H:i') ?>
  </div>
  <button class="btn-auto" id="btnAuto" onclick="toggleAuto()">自动刷新</button>
</div>

<!-- TOAST -->
<div class="toast" id="toast"></div>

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
const ALL_SIDS = <?= json_encode($allSids) ?>;
const ALL_SYMS = <?= json_encode($allSyms) ?>;

// ========== TRUST COUNTER ==========
const TRUST_API = 'https://app.nn88zl.com/spot/read/debug/spotTrustCounter';
const TRUST_MIN = 50, TRUST_MAX = 300;
let trustTimer = null;

async function fetchTrustCounter() {
  const btn = document.getElementById('btnTrust');
  const bar = document.getElementById('trustBarText');
  if (btn) { btn.disabled = true; btn.textContent = '检测中...'; }
  if (bar) bar.textContent = '加载中...';
  try {
    const json = await fetch(TRUST_API).then(r => r.json());
    const stats = json?.data?.stats || {};
    const date  = (json?.data?.date || '').trim();
    let redCnt = 0, warnCnt = 0, okCnt = 0;
    ALL_SIDS.forEach(sid => {
      const sym   = (ALL_SYMS[sid] || '').toLowerCase();
      const count = stats[sym];
      const cell  = document.getElementById('trust-' + sid);
      if (!cell) return;
      let html, cls;
      if (count === undefined || count === 0) {
        cls = 'trust-err';
        html = `<span style="color:var(--red);font-weight:700">❌ 分钟委托次数：无变化（0笔）</span>`;
        redCnt++;
      } else if (count > TRUST_MAX) {
        cls = 'trust-err';
        html = `<span style="color:var(--red);font-weight:700">❌ 分钟委托次数：${count}笔</span>`
             + `<span style="color:var(--text3);font-size:11px;margin-left:6px">超出${count-TRUST_MAX}笔</span>`;
        redCnt++;
      } else if (count < TRUST_MIN) {
        cls = 'trust-warn';
        html = `<span style="color:var(--yellow);font-weight:600">⚠️ 分钟委托次数：${count}笔</span>`
             + `<span style="color:var(--text3);font-size:11px;margin-left:6px">偏低（正常${TRUST_MIN}~${TRUST_MAX}）</span>`;
        warnCnt++;
      } else {
        cls = 'trust-ok';
        html = `<span style="color:var(--green)">✅ 分钟委托次数：${count}笔</span>`
             + `<span style="color:var(--text3);font-size:11px;margin-left:6px">正常</span>`;
        okCnt++;
      }
      cell.className = 'card-trust ' + cls;
      cell.innerHTML = html;
    });
    if (bar) bar.innerHTML = `统计时间: ${date} &nbsp;·&nbsp;`
      + `<span style="color:var(--red)">${redCnt}异常</span> `
      + `<span style="color:var(--yellow)">${warnCnt}警告</span> `
      + `<span style="color:var(--green)">${okCnt}正常</span>`;
    clearTimeout(trustTimer);
    trustTimer = setTimeout(fetchTrustCounter, 60000);
  } catch(e) {
    if (bar) bar.textContent = '加载失败: ' + (e.message || '超时');
  } finally {
    if (btn) { btn.disabled = false; btn.textContent = '🔄 刷新'; }
  }
}

// ========== FLIP CARD ==========
function flipCard(sid) {
  const flip = document.querySelector(`.card-flip[data-sid="${sid}"]`);
  if (flip) flip.classList.toggle('flipped');
}

// 双击翻转卡片
document.addEventListener('DOMContentLoaded', () => {
  document.querySelectorAll('.card-flip').forEach(flip => {
    flip.addEventListener('dblclick', (e) => {
      // 避免选中文字
      e.preventDefault();
      flip.classList.toggle('flipped');
    });
  });
});

// ========== SCORING ==========
function calcDepthScore(r) {
  let score = 50;
  let cntScore = 15, ageScore = 20, bnScore = 15, spreadScore = 10;
  
  // 挂单数评分 (满分15)
  if      (r.askCnt === 0 || r.bidCnt === 0)  { score -= 25; cntScore = 0; }
  else if (r.askCnt < 10  || r.bidCnt < 10)   { score -= 15; cntScore = 5; }
  else if (r.askCnt < 30  || r.bidCnt < 30)   { score -= 8;  cntScore = 10; }
  
  // 新鲜度评分 (满分20)
  if      (r.minAge >= D_STALE) { score -= 20; ageScore = 0; }
  else if (r.minAge >= 10)      { score -= 10; ageScore = 10; }
  else if (r.minAge >= 5)       { score -= 5;  ageScore = 15; }
  
  // Binance 覆盖率评分 (满分15)
  if (r.bnOk) {
    const minR = Math.min(r.bnRB1 ?? 999, r.bnRA1 ?? 999);
    if      (minR < 5)  { score -= 20; bnScore = 0; }
    else if (minR < 15) { score -= 12; bnScore = 5; }
    else if (minR < 30) { score -= 6;  bnScore = 10; }
  } else { score -= 5; bnScore = 10; }
  
  // 盘口价差评分 (满分10)
  if      (r.spread >= SP_ERR)  { score -= 10; spreadScore = 0; }
  else if (r.spread >= SP_WARN) { score -= 5;  spreadScore = 5; }
  
  // 更新评分详情显示
  updateScoreDetail(r.sid, { cntScore, ageScore, bnScore, spreadScore });
  
  return Math.max(0, score);
}

// 更新评分详情
function updateScoreDetail(sid, scores) {
  const setScore = (id, val, max) => {
    const el = document.getElementById(id + '-' + sid);
    if (!el) return;
    el.textContent = `${val}/${max}`;
    el.className = 'score-item-value ' + (val >= max * 0.7 ? 'positive' : (val >= max * 0.4 ? 'neutral' : 'negative'));
  };
  setScore('depth-cnt-score', scores.cntScore, 15);
  setScore('depth-age-score', scores.ageScore, 20);
  setScore('depth-bn-score', scores.bnScore, 15);
  setScore('depth-spread-score', scores.spreadScore, 10);
}

function updateScoreBadge(sid, totalScore) {
  const card  = document.querySelector(`.card[data-sid="${sid}"]`);
  const badge = document.getElementById('scorebadge-' + sid);
  if (!card || !badge) return;
  card.dataset.totalScore = totalScore;
  const cls = totalScore >= 80 ? 'score-hi' : totalScore >= 60 ? 'score-md' : 'score-lo';
  badge.className = 'score-badge ' + cls;
  badge.querySelector('.score-num').textContent = totalScore;
  badge.querySelector('.score-lbl').textContent = '综合评分';
  
  // 同时更新背面总分
  const backTotal = document.getElementById('total-score-' + sid);
  if (backTotal) {
    backTotal.textContent = totalScore;
    backTotal.className = 'score-detail-total ' + cls;
  }
  
  if (sortByScore) applySortByScore();
}

// ========== SORT ==========
let sortByScore = false;
let sortDirection = 'desc'; // 'desc' = 高分在前, 'asc' = 低分在前

function toggleSortByScore() {
  sortByScore = !sortByScore;
  const btn = document.getElementById('btnSort');
  btn.classList.toggle('active', sortByScore);
  btn.textContent = sortByScore ? '📊 评分排序 ✓' : '📊 评分排序';
  if (sortByScore) {
    applySortByScore();
  } else {
    const list = document.getElementById('cardList');
    const sevOrder = {error:0, warn:1, ok:2};
    [...list.querySelectorAll('.card-flip-container')]
      .sort((a,b) => {
        const cardA = a.querySelector('.card');
        const cardB = b.querySelector('.card');
        return (sevOrder[cardA?.dataset.sev]||2) - (sevOrder[cardB?.dataset.sev]||2);
      })
      .forEach(c => list.appendChild(c));
  }
}

function toggleSortDirection() {
  sortDirection = sortDirection === 'desc' ? 'asc' : 'desc';
  const btn = document.getElementById('btnSortDir');
  btn.textContent = sortDirection === 'desc' ? '↓' : '↑';
  btn.className = 'btn-sort-dir ' + sortDirection;
  if (sortByScore) applySortByScore();
}

function applySortByScore() {
  const list = document.getElementById('cardList');
  const multiplier = sortDirection === 'desc' ? 1 : -1;
  [...list.querySelectorAll('.card-flip-container')]
    .sort((a,b) => {
      const cardA = a.querySelector('.card');
      const cardB = b.querySelector('.card');
      const scoreA = parseInt(cardA?.dataset.totalScore || cardA?.dataset.baseScore || 0);
      const scoreB = parseInt(cardB?.dataset.totalScore || cardB?.dataset.baseScore || 0);
      return multiplier * (scoreB - scoreA);
    })
    .forEach(c => list.appendChild(c));
}

// ========== FILTER ==========
let curTab = 'all', curSearch = '', autoTimer = null, autoOn = false;
function setTab(t) {
  curTab = t;
  document.querySelectorAll('.tab').forEach(el => el.classList.remove('active'));
  document.querySelector('.tab-' + t).classList.add('active');
  applyFilter();
}
function applyFilter() {
  curSearch = document.getElementById('searchInput').value.toLowerCase();
  let visible = 0;
  document.querySelectorAll('.card-flip-container').forEach(container => {
    const card = container.querySelector('.card');
    if (!card) return;
    let show = true;
    // 标签筛选
    if (curTab === 'selfmm') {
      show = card.dataset.selfmm === '1';
    } else if (curTab !== 'all') {
      show = curTab === card.dataset.sev;
    }
    // 搜索筛选
    if (show && curSearch) {
      show = card.dataset.name.includes(curSearch);
    }
    container.style.display = show ? '' : 'none';
    if (show) visible++;
  });
  document.getElementById('emptyState').style.display = visible===0 ? '' : 'none';
}

// ========== DEPTH ==========
const DEPTH_API = 'https://app.nn88zl.com/spot/read/debug/depth';
const BN_WARN   = <?= DEPTH_BN_RATIO_WARN ?>;
const BN_ERR    = <?= DEPTH_BN_RATIO_ERR ?>;
const SP_WARN   = <?= SPREAD_WARN_PCT ?>;
const SP_ERR    = <?= SPREAD_ERR_PCT ?>;
const D_STALE   = <?= DEPTH_STALE_MIN ?>;
const D_MIN_ORD = <?= DEPTH_MIN_ORDERS ?>;
const BN_TARGET = 30;

function fmtUsdt(v) {
  if (v == null || isNaN(v)) return '—';
  if (v >= 1e6) return (v/1e6).toFixed(2)+'M';
  if (v >= 1e3) return (v/1e3).toFixed(1)+'K';
  return v.toFixed(0);
}
function ratioColor(r) {
  if (r == null) return 'var(--text3)';
  if (r >= BN_TARGET) return 'var(--green)';
  if (r >= 15)        return 'var(--yellow)';
  return 'var(--red)';
}
function parseKNumJS(s) {
  s = String(s||'').trim();
  return s.endsWith('K') ? parseFloat(s)*1000 : parseFloat(s)||0;
}
function parseDepthAnalyze(str) {
  const out = {};
  const re = /([\d.]+)%\s*:\s*([\d.]+K?)\s*\/\s*([\d.]+K?)/g;
  let m;
  while ((m = re.exec(str)) !== null)
    out[parseFloat(m[1])] = { bid: parseKNumJS(m[2]), ask: parseKNumJS(m[3]) };
  return out;
}
function parseIntvalMin(s) {
  if (!s) return 9999;
  const p = s.split(':');
  return parseInt(p[0]||0)*60 + parseInt(p[1]||0);
}
function calcBnDepth(bids, asks, mid, pct) {
  const lo = mid*(1-pct/100), hi = mid*(1+pct/100);
  let b=0, a=0;
  for (const x of bids) { const p=parseFloat(x[0]); if(p>=lo) b+=p*parseFloat(x[1]); }
  for (const x of asks) { const p=parseFloat(x[0]); if(p<=hi) a+=p*parseFloat(x[1]); }
  return {bid:b, ask:a};
}

function analyzeDepthClient(ourData, bnData) {
  const d       = ourData.data;
  const stats   = d.stats || {};
  const askOrd  = d.depth?.ask || [];
  const bidOrd  = d.depth?.bid || [];
  const askCnt  = askOrd.length, bidCnt = bidOrd.length;
  const spread    = parseFloat(stats.diff_rate||0);
  const markPrice = parseFloat(stats.mark_price||0);
  const bidQty    = parseFloat(stats.bid_qty||0);
  const askQty    = parseFloat(stats.ask_qty||0);

  let minAge=9999, maxAge=0, staleCount=0;
  for (const o of [...askOrd,...bidOrd]) {
    const m = parseIntvalMin(o.intval_time||'9999:0:0');
    if(m<minAge) minAge=m; if(m>maxAge) maxAge=m;
    if(m>5) staleCount++;
  }
  const totalOrd = askOrd.length + bidOrd.length;
  const levels   = parseDepthAnalyze(d.depth_analyze||'');
  const our1pct  = levels[1]   ?? levels[1.0] ?? null;
  const our05pct = levels[0.5] ?? null;

  let bnBid1=null,bnAsk1=null,bnRB1=null,bnRA1=null;
  let bnBid05=null,bnAsk05=null,bnRB05=null,bnRA05=null;
  let bnOk = false;
  if (bnData?.bids && markPrice>0) {
    bnOk = true;
    if (our1pct) {
      const bn1 = calcBnDepth(bnData.bids, bnData.asks, markPrice, 1);
      bnBid1=bn1.bid; bnAsk1=bn1.ask;
      if(bnBid1>0) bnRB1=our1pct.bid/bnBid1*100;
      if(bnAsk1>0) bnRA1=our1pct.ask/bnAsk1*100;
    }
    if (our05pct) {
      const bn05 = calcBnDepth(bnData.bids, bnData.asks, markPrice, 0.5);
      bnBid05=bn05.bid; bnAsk05=bn05.ask;
      if(bnBid05>0) bnRB05=our05pct.bid/bnBid05*100;
      if(bnAsk05>0) bnRA05=our05pct.ask/bnAsk05*100;
    }
  }
  const minBnR = Math.min(bnRB1??999, bnRA1??999);

  const issues=[], hints=[];
  let sev='ok';
  const setSev = s => { if(s==='error'||(s==='warn'&&sev==='ok')) sev=s; };

  if(askCnt===0||bidCnt===0){ issues.push({l:'e',t:(askCnt===0?'无卖单':'')+(bidCnt===0?' 无买单':'')}); setSev('error'); }
  else if(askCnt<D_MIN_ORD||bidCnt<D_MIN_ORD){ issues.push({l:'w',t:`挂单少 卖${askCnt}/买${bidCnt}`}); setSev('warn'); }
  if(minAge>=D_STALE){ issues.push({l:'e',t:`最新单${minAge}min前`}); setSev('error'); }
  if(spread>=SP_ERR){ issues.push({l:'e',t:`价差${spread.toFixed(3)}%`}); setSev('error'); }
  else if(spread>=SP_WARN){ issues.push({l:'w',t:`价差${spread.toFixed(3)}%`}); setSev('warn'); }
  if(bnOk){
    if(minBnR<BN_ERR){ issues.push({l:'e',t:`仅Binance ${minBnR.toFixed(1)}%`}); setSev('error'); }
    else if(minBnR<BN_WARN){ issues.push({l:'w',t:`仅Binance ${minBnR.toFixed(1)}%`}); setSev('warn'); }
  } else { issues.push({l:'w',t:'Binance无此对'}); setSev('warn'); }

  if(askCnt<20||bidCnt<20)      hints.push({l:'e',t:'挂单严重不足，立即补单'});
  else if(askCnt<50||bidCnt<50) hints.push({l:'w',t:`挂单偏少(卖${askCnt}/买${bidCnt})，建议补单`});
  if(totalOrd>0&&staleCount/totalOrd>0.5&&maxAge>10)
    hints.push({l:'w',t:`${Math.round(staleCount/totalOrd*100)}%委托超5min，建议刷新铺单`});
  if(spread>0.5)      hints.push({l:'e',t:`价差${spread.toFixed(3)}%偏大，收紧报价`});
  else if(spread>0.2) hints.push({l:'w',t:`价差${spread.toFixed(3)}%，可适当收紧`});
  if(bnOk&&minBnR<5)       hints.push({l:'e',t:`深度仅Binance ${minBnR.toFixed(1)}%，急需加厚`});
  else if(bnOk&&minBnR<30) hints.push({l:'w',t:`深度Binance ${minBnR.toFixed(1)}%（目标≥30%），建议加厚`});
  if(bidQty>0&&askQty>0){
    const rt=bidQty/askQty;
    if(rt>2.5||rt<0.4) hints.push({l:'w',t:`买卖量失衡(买${fmtUsdt(bidQty)}/卖${fmtUsdt(askQty)})，注意风险`});
  }
  if(hints.length===0) hints.push({l:'ok',t:'无优化建议 ✓'});

  return { sev, issues, hints,
    askCnt, bidCnt, bidQty, askQty,
    spread, markPrice, minAge, maxAge, staleCount, totalOrd,
    levels, our1pct, our05pct,
    bnOk, bnBid1, bnAsk1, bnRB1, bnRA1,
    bnBid05, bnAsk05, bnRB05, bnRA05 };
}

function renderBnRow(label, ourBid, ourAsk, bnBid, bnAsk, ratB, ratA) {
  if (!ourBid && !ourAsk) return '';
  const fmt = (rat) => {
    if (rat == null) return {txt:'—', col:'var(--text3)', diff:''};
    const col  = ratioColor(rat);
    const dev  = rat - BN_TARGET;
    const sign = dev >= 0 ? '+' : '';
    const diff = `<span style="color:${dev>=0?'var(--green)':'var(--red)'};font-size:10px">(${sign}${dev.toFixed(1)}%)</span>`;
    return {txt: rat.toFixed(1)+'%', col, diff};
  };
  const b = fmt(ratB), a = fmt(ratA);
  return `<div style="display:flex;align-items:center;gap:6px;font-size:11px;margin-top:3px">`
    + `<span style="color:var(--text3);width:32px;flex-shrink:0;font-weight:600">${label}</span>`
    + `<span style="color:var(--text2)">买<b style="margin:0 2px">${fmtUsdt(ourBid)}</b></span>`
    + `<span style="color:${b.col};font-weight:700">${b.txt}</span>${b.diff}`
    + `<span style="color:var(--border);margin:0 2px">│</span>`
    + `<span style="color:var(--text2)">卖<b style="margin:0 2px">${fmtUsdt(ourAsk)}</b></span>`
    + `<span style="color:${a.col};font-weight:700">${a.txt}</span>${a.diff}`
    + `</div>`;
}

function renderDepthCell(sid, r) {
  const cell = document.getElementById('depth-' + sid);
  if (!cell) return;
  if (!r?.sev) { cell.innerHTML = '<span style="color:var(--text3)">分析失败</span>'; return; }

  cell.className = 'card-depth ' + ({ok:'d-ok',warn:'d-warn',error:'d-err'}[r.sev]||'');
  const c   = r.sev==='ok'?'var(--green)':r.sev==='warn'?'var(--yellow)':'var(--red)';
  const lbl = r.sev==='ok'?'✅ 深度正常':r.sev==='warn'?'⚠️ 深度警告':'❌ 深度异常';

  let html = `<div style="display:flex;flex-wrap:wrap;align-items:center;gap:8px">`;
  html += `<span style="font-weight:700;color:${c}">${lbl}</span>`;
  html += `<span style="color:var(--text3);font-size:11px">卖<b style="color:var(--red)">${r.askCnt}</b> 买<b style="color:var(--green)">${r.bidCnt}</b></span>`;
  if(r.spread>0){
    const sc=r.spread>=SP_ERR?'var(--red)':r.spread>=SP_WARN?'var(--yellow)':'var(--text2)';
    html+=`<span style="color:${sc}">价差<b>${r.spread.toFixed(3)}%</b></span>`;
  }
  if(r.minAge<9999){
    const fc=r.minAge>=D_STALE?'var(--red)':r.minAge>2?'var(--yellow)':'var(--green)';
    html+=`<span style="color:${fc}">最新<b>${r.minAge}</b>min前</span>`;
  }
  html += '</div>';

  if(r.bidQty>0||r.askQty>0){
    const sym=(document.querySelector(`.card[data-sid="${sid}"] .card-sym`)?.textContent||'').split('/')[0];
    html+=`<div style="font-size:11px;color:var(--text2);margin-top:3px">`;
    html+=`买量<b>${fmtUsdt(r.bidQty)}</b>${sym} &nbsp;·&nbsp; 卖量<b>${fmtUsdt(r.askQty)}</b>${sym}`;
    if(r.staleCount>0) html+=` &nbsp;·&nbsp;<span style="color:var(--yellow)">${r.staleCount}笔&gt;5min</span>`;
    html+='</div>';
  }

  // Binance 深度对比（目标 ≥30%）
  if (r.bnOk) {
    html += `<div style="margin-top:6px;padding:6px 8px;background:var(--bg3);border-radius:6px">`;
    html += `<div style="font-size:10px;color:var(--text3);margin-bottom:3px;font-weight:600">📊 vs Binance 深度 &nbsp;<span style="color:var(--green)">目标 ≥${BN_TARGET}%</span></div>`;
    if (r.our1pct)  html += renderBnRow('±1%',   r.our1pct.bid,  r.our1pct.ask,  r.bnBid1,  r.bnAsk1,  r.bnRB1,  r.bnRA1);
    if (r.our05pct) html += renderBnRow('±0.5%', r.our05pct.bid, r.our05pct.ask, r.bnBid05, r.bnAsk05, r.bnRB05, r.bnRA05);
    if (!r.our1pct && !r.our05pct)
      html += `<span style="font-size:11px;color:var(--text3)">深度分析数据不足</span>`;
    html += '</div>';
  } else {
    html += `<div style="font-size:11px;color:var(--text3);margin-top:4px">Binance 无对应交易对</div>`;
  }

  if(r.issues?.length){
    html+='<div style="margin-top:4px">';
    r.issues.forEach(i=>{ html+=`<span class="depth-tag dt-${i.l}">${i.t}</span>`; });
    html+='</div>';
  }

  html+=`<div style="margin-top:5px;padding-top:4px;border-top:1px solid var(--border2)">`;
  html+=`<span style="font-size:10px;color:var(--text3);margin-right:4px">⚡ 优化建议</span>`;
  r.hints.forEach(h=>{
    const hc=h.l==='ok'?'var(--green)':h.l==='e'?'var(--red)':'var(--yellow)';
    html+=`<span style="font-size:11px;color:${hc};margin-right:6px">${h.t}</span>`;
  });
  html+='</div>';

  cell.innerHTML = html;

  const card = document.querySelector(`.card[data-sid="${sid}"]`);
  const base  = parseInt(card?.dataset.baseScore ?? 0);
  r.sid = sid; // 传入 sid 供评分详情更新
  updateScoreBadge(sid, base + calcDepthScore(r));
}

async function fetchDepthClient(sid, sym) {
  const bnSym    = sym.replaceAll('_','').toUpperCase();
  const proxyUrl = `${location.pathname}?proxy=bn_depth&symbol=${bnSym}`;
  const [ourR, bnR] = await Promise.allSettled([
    fetch(`${DEPTH_API}?symbol_id=${sid}`).then(r=>r.json()),
    fetch(proxyUrl).then(r=>r.json()),
  ]);
  const ourData = ourR.status==='fulfilled' ? ourR.value : null;
  const bnData  = bnR.status==='fulfilled' && bnR.value?.bids ? bnR.value : null;
  if(!ourData||ourData.status!==200) throw new Error('depth API failed');
  return analyzeDepthClient(ourData, bnData);
}

async function checkAllDepth() {
  const btn=document.getElementById('btnDepth'), pct=document.getElementById('depthPct');
  btn.disabled=true; btn.textContent='检测中...';
  pct.style.display='inline'; pct.textContent=`0/${ALL_SIDS.length}`;
  ALL_SIDS.forEach(sid=>{
    const c=document.getElementById('depth-'+sid);
    if(c) c.innerHTML='<span style="color:var(--text3);font-size:11px">⏳ 检测中...</span>';
  });
  let done=0;
  await Promise.allSettled(ALL_SIDS.map(sid =>
    fetchDepthClient(sid, ALL_SYMS[sid]||'')
      .then(r => renderDepthCell(sid, r))
      .catch(e => {
        const c=document.getElementById('depth-'+sid);
        if(c) c.innerHTML=`<span style="color:var(--red)">失败: ${e.message||'超时'}</span>`;
      })
      .finally(() => { done++; pct.textContent=`${done}/${ALL_SIDS.length}`; })
  ));
  pct.style.display='none'; btn.disabled=false; btn.textContent='📊 重测';
  showToast('深度检测完成 ✅');
}

// ========== REFRESH ==========
function refreshPage() {
  document.getElementById('btnRefresh').classList.add('spinning');
  setTimeout(() => { window.location.href = window.location.pathname; }, 200);
}

// 顶部自动刷新
let autoRefreshTimer = null;
let autoRefreshCountdown = 0;
let autoRefreshInterval = 60;

function toggleAutoRefresh() {
  const toggle = document.getElementById('autoRefreshToggle');
  if (toggle.checked) {
    autoRefreshInterval = parseInt(document.getElementById('autoRefreshInterval').value);
    startAutoRefresh();
  } else {
    stopAutoRefresh();
  }
}

function updateAutoRefreshInterval() {
  autoRefreshInterval = parseInt(document.getElementById('autoRefreshInterval').value);
  if (document.getElementById('autoRefreshToggle').checked) {
    startAutoRefresh();
  }
}

function startAutoRefresh() {
  stopAutoRefresh();
  autoRefreshCountdown = autoRefreshInterval;
  updateCountdownDisplay();
  autoRefreshTimer = setInterval(() => {
    autoRefreshCountdown--;
    updateCountdownDisplay();
    if (autoRefreshCountdown <= 0) {
      window.location.reload();
    }
  }, 1000);
}

function stopAutoRefresh() {
  if (autoRefreshTimer) {
    clearInterval(autoRefreshTimer);
    autoRefreshTimer = null;
  }
  document.getElementById('autoRefreshCountdown').textContent = '';
}

function updateCountdownDisplay() {
  const el = document.getElementById('autoRefreshCountdown');
  if (autoRefreshCountdown > 0) {
    el.textContent = autoRefreshCountdown + 's';
  }
}

// 底部自动刷新（保留兼容）
function toggleAuto() {
  autoOn = !autoOn;
  const btn = document.getElementById('btnAuto');
  if (autoOn) {
    btn.classList.add('on'); btn.textContent = '⏱ 30s 刷新';
    startAutoTimer(30);
  } else {
    btn.classList.remove('on'); btn.textContent = '自动刷新';
    clearTimeout(autoTimer);
  }
}
function startAutoTimer(sec) {
  let s = sec;
  const btn = document.getElementById('btnAuto');
  const tick = () => {
    if (!autoOn) return;
    s--;
    btn.textContent = `⏱ ${s}s 刷新`;
    if (s <= 0) { window.location.reload(); return; }
    autoTimer = setTimeout(tick, 1000);
  };
  autoTimer = setTimeout(tick, 1000);
}

// ========== THEME ==========
function applyTheme(mode) {
  document.body.classList.toggle('light', mode==='light');
  document.getElementById('btnTheme').textContent = mode==='light' ? '☀️' : '🌙';
  localStorage.setItem('monitor_theme', mode);
}
function toggleTheme() {
  applyTheme(document.body.classList.contains('light') ? 'dark' : 'light');
}
applyTheme(localStorage.getItem('monitor_theme') || 'dark');

// ========== CLOCK ==========
setInterval(() => {
  document.getElementById('clock').textContent = new Date().toTimeString().slice(0,8);
}, 1000);

// ========== PULL TO REFRESH ==========
let ptStartY = 0, ptPulling = false;
document.addEventListener('touchstart', e => {
  if (window.scrollY===0) { ptStartY=e.touches[0].clientY; ptPulling=true; }
}, {passive:true});
document.addEventListener('touchend', e => {
  if (ptPulling && e.changedTouches[0].clientY-ptStartY > 80) {
    showToast('正在刷新...');
    setTimeout(() => window.location.reload(), 300);
  }
  ptPulling = false;
}, {passive:true});

// ========== TOAST ==========
function showToast(msg, dur=2000) {
  const t = document.getElementById('toast');
  t.textContent = msg;
  t.classList.add('show');
  setTimeout(() => t.classList.remove('show'), dur);
}

// ========== INIT ==========
fetchTrustCounter();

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
