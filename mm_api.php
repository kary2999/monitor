<?php
/**
 * 现货深度铺单 — 纯 JSON 接口 + depth / exchangePriceList 服务端中转
 *
 * price_float 等若用 MySQL FLOAT/DOUBLE 会丢精度，建议 VARCHAR 或 DECIMAL(38,18)。
 */
// 必须早于任何 include：禁止把 Warning/Notice 打到响应体，否则前端 JSON.parse 失败（仍可按 log_errors 记日志）
if (function_exists('ini_set')) {
    @ini_set('display_errors', '0');
}
if (function_exists('ini_set')) {
    @ini_set('log_errors', '1');
}

require_once __DIR__ . '/acl_check.php';
session_start();

/**
 * 候选路径顺序：环境变量 MM_ENDPOINTS_FILE → data/mm_endpoints.json → 根目录 mm_endpoints.json
 * 避免 Web 用户对代码根目录无写权限时保存失败（优先写入可创建的 data/）。
 */
function mmEndpointsFileCandidates(): array
{
    $out = [];
    $env = getenv('MM_ENDPOINTS_FILE');
    if (is_string($env) && trim($env) !== '') {
        $out[] = trim($env);
    }
    $out[] = __DIR__ . '/data/mm_endpoints.json';
    $out[] = __DIR__ . '/mm_endpoints.json';
    return array_values(array_unique($out));
}

/** 读取：第一个已存在的可读文件 */
function mmEndpointsPathForRead(): ?string
{
    foreach (mmEndpointsFileCandidates() as $p) {
        if (is_file($p) && is_readable($p)) {
            return $p;
        }
    }
    return null;
}

/** 写入：第一个「父目录可写」的路径（必要时创建 data/） */
function mmEndpointsPathForWrite(): ?string
{
    foreach (mmEndpointsFileCandidates() as $p) {
        $dir = dirname($p);
        if (!is_dir($dir)) {
            if (!@mkdir($dir, 0775, true) && !is_dir($dir)) {
                continue;
            }
        }
        if (is_dir($dir) && is_writable($dir)) {
            return $p;
        }
    }
    return null;
}

/** @return array<string, string> */
function mmReadEndpoints(): array
{
    $p = mmEndpointsPathForRead();
    if ($p === null) {
        return [];
    }
    $j = json_decode((string) file_get_contents($p), true);
    return is_array($j) ? $j : [];
}

/**
 * @return array{ok:bool, error?:string, path?:string}
 */
function mmWriteEndpointsFile(array $cur): array
{
    if ($cur === []) {
        foreach (mmEndpointsFileCandidates() as $p) {
            if (is_file($p) && !@unlink($p)) {
                return [
                    'ok' => false,
                    'error' => '无法删除配置文件（无写权限）：' . $p,
                    'path' => $p,
                ];
            }
        }
        return ['ok' => true];
    }
    $path = mmEndpointsPathForWrite();
    if ($path === null) {
        return [
            'ok' => false,
            'error' => '没有可写目录保存中转配置。请在服务器执行：chown -R 运行PHP的用户 ' . __DIR__ . '/data 或 chmod 775 ' . __DIR__ . '/data；或设置环境变量 MM_ENDPOINTS_FILE 指向可写绝对路径。',
        ];
    }
    $json = json_encode($cur, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    if ($json === false) {
        return ['ok' => false, 'error' => 'JSON 编码失败'];
    }
    $n = @file_put_contents($path, $json, LOCK_EX);
    if ($n === false) {
        return [
            'ok' => false,
            'error' => '写入失败（Permission denied）：' . $path,
            'path' => $path,
        ];
    }
    return ['ok' => true, 'path' => $path];
}

function mmValidateHttpUrl(string $raw): ?string
{
    $s = trim($raw);
    if ($s === '') {
        return null;
    }
    $p = parse_url($s);
    if (!$p || empty($p['scheme']) || empty($p['host'])) {
        return null;
    }
    $sc = strtolower((string) $p['scheme']);
    if (!in_array($sc, ['http', 'https'], true)) {
        return null;
    }
    return $s;
}

function mmCurlGet(string $url, int $timeout = 15): string
{
    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL            => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => $timeout,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_USERAGENT      => 'Mozilla/5.0 (mm_api proxy)',
    ]);
    $body = curl_exec($ch);
    curl_close($ch);
    return is_string($body) ? $body : '';
}

/**
 * Axon depth 上游：环境变量 > mm_endpoints.json > acl.json > 默认
 */
function mmResolveDepthUpstreamBase(): string
{
    $env = getenv('MM_DEPTH_UPSTREAM');
    if (is_string($env) && trim($env) !== '') {
        return rtrim(trim($env), '?&');
    }
    $end = mmReadEndpoints();
    if (!empty($end['depth_upstream']) && is_string($end['depth_upstream'])) {
        $v = mmValidateHttpUrl($end['depth_upstream']);
        if ($v !== null) {
            return rtrim($v, '?&');
        }
    }
    $file = __DIR__ . '/acl.json';
    if (is_file($file)) {
        $acl = json_decode((string) file_get_contents($file), true);
        if (!empty($acl['depth_upstream']) && is_string($acl['depth_upstream'])) {
            $v = mmValidateHttpUrl($acl['depth_upstream']);
            if ($v !== null) {
                return rtrim($v, '?&');
            }
        }
    }
    return 'https://app.nn88zl.com/spot/read/debug/depth';
}

/** exchangePriceList 完整 URL：环境变量 > mm_endpoints.json > acl > 默认 */
function mmResolveExchangePriceListUrl(): string
{
    $env = getenv('MM_EXCHANGE_PRICE_LIST');
    if (is_string($env) && trim($env) !== '') {
        $v = mmValidateHttpUrl($env);
        if ($v !== null) {
            return $v;
        }
    }
    $end = mmReadEndpoints();
    if (!empty($end['exchange_price_list']) && is_string($end['exchange_price_list'])) {
        $v = mmValidateHttpUrl($end['exchange_price_list']);
        if ($v !== null) {
            return $v;
        }
    }
    $file = __DIR__ . '/acl.json';
    if (is_file($file)) {
        $acl = json_decode((string) file_get_contents($file), true);
        foreach (['exchange_price_list', 'exchangePriceList'] as $k) {
            if (!empty($acl[$k]) && is_string($acl[$k])) {
                $v = mmValidateHttpUrl($acl[$k]);
                if ($v !== null) {
                    return $v;
                }
            }
        }
    }
    return 'https://app.nn88zl.com/spot/read/debug/exchangePriceList';
}

if (isset($_GET['mm_meta']) && $_GET['mm_meta'] === 'endpoints') {
    header('Content-Type: application/json; charset=utf-8');
    $readPath = mmEndpointsPathForRead();
    echo json_encode([
        'ok' => true,
        'endpoints' => mmReadEndpoints(),
        'stored_path' => $readPath,
        'write_path_hint' => mmEndpointsPathForWrite(),
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

if (isset($_GET['proxy']) && $_GET['proxy'] === 'depth' && isset($_GET['symbol_id'])) {
    $sid = preg_replace('/[^0-9]/', '', $_GET['symbol_id']);
    $url = mmResolveDepthUpstreamBase() . '?symbol_id=' . rawurlencode($sid);
    $body = mmCurlGet($url);
    header('Content-Type: application/json; charset=utf-8');
    echo $body !== '' ? $body : '{"status":-1,"msg":"fetch failed"}';
    exit;
}

if (isset($_GET['proxy']) && $_GET['proxy'] === 'exchange_price_list') {
    $url = mmResolveExchangePriceListUrl();
    $body = mmCurlGet($url, 20);
    header('Content-Type: application/json; charset=utf-8');
    echo $body !== '' ? $body : '{"status":-1,"msg":"fetch failed"}';
    exit;
}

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

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['action'])) {
    header('Content-Type: application/json; charset=utf-8');
    $action = $_POST['action'];

    if ($action === 'save_mm_endpoints') {
        $cur = mmReadEndpoints();
        $rawD = trim((string) ($_POST['depth_upstream'] ?? ''));
        $rawE = trim((string) ($_POST['exchange_price_list'] ?? ''));
        if ($rawD !== '') {
            $d = mmValidateHttpUrl($rawD);
            if ($d === null) {
                echo json_encode(['ok' => false, 'error' => 'Axon depth 上游 URL 无效'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            $cur['depth_upstream'] = rtrim($d, '?&');
        } else {
            unset($cur['depth_upstream']);
        }
        if ($rawE !== '') {
            $e = mmValidateHttpUrl($rawE);
            if ($e === null) {
                echo json_encode(['ok' => false, 'error' => 'exchangePriceList URL 无效'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            $cur['exchange_price_list'] = $e;
        } else {
            unset($cur['exchange_price_list']);
        }
        $wr = mmWriteEndpointsFile($cur);
        if (!$wr['ok']) {
            echo json_encode([
                'ok' => false,
                'error' => $wr['error'] ?? '保存失败',
                'path' => $wr['path'] ?? null,
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }
        echo json_encode([
            'ok' => true,
            'stored_path' => $wr['path'] ?? null,
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'proxy_exchange_price_list') {
        $u = mmValidateHttpUrl((string) ($_POST['exchange_price_list'] ?? ''));
        if ($u === null) {
            echo json_encode(['ok' => false, 'error' => '无效的 exchange_price_list URL'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $body = mmCurlGet($u, 20);
        echo $body !== '' ? $body : json_encode(['status' => -1, 'msg' => 'upstream empty'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    try {
        $pdo = getMMPdo();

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
            $stmt->bindValue(':val', is_scalar($value) ? (string)$value : '', PDO::PARAM_STR);
            $stmt->bindValue(':pid', $pid, PDO::PARAM_INT);
            $stmt->execute();
            echo json_encode(['ok' => true, 'affected' => $stmt->rowCount()]);
            exit;
        }

        if ($action === 'update_list_row') {
            $pid = (int)$_POST['pid'];
            $allowed = [
                'symbol_id', 'symbol', 'show_name', 'status', 'maker_tag', 'api_agent_host', 'unilateral_limit',
                'hedge_mode', 'depth_optimization', 'benchmark_exchange', 'strategy', 'benchmark_type',
                'trading_gap', 'contract_ratio', 'is_knock', 'knock_data', 'not_hedge_number',
                'paving_ratio', 'price_step', 'price_precision', 'number_precision',
            ];
            $fields = json_decode($_POST['fields'] ?? '{}', true, 512, JSON_BIGINT_AS_STRING);
            if (!is_array($fields)) {
                echo json_encode(['ok' => false, 'error' => 'fields 须为 JSON 对象']);
                exit;
            }
            foreach ($fields as $k => $val) {
                $k = preg_replace('/[^a-z0-9_]/i', '', $k);
                if (!in_array($k, $allowed, true)) {
                    continue;
                }
                $stmt = $pdo->prepare("UPDATE spot_market_making_list SET `{$k}` = :val WHERE pid = :pid");
                $stmt->bindValue(':val', is_scalar($val) ? (string)$val : '', PDO::PARAM_STR);
                $stmt->bindValue(':pid', $pid, PDO::PARAM_INT);
                $stmt->execute();
            }
            echo json_encode(['ok' => true]);
            exit;
        }

        if ($action === 'update_box') {
            $boxId = (int)$_POST['box_id'];
            $field = preg_replace('/[^a-z0-9_]/i', '', $_POST['field']);
            $value = $_POST['value'];
            $stmt = $pdo->prepare("UPDATE spot_market_making_box SET `{$field}` = :val WHERE box_id = :bid");
            $stmt->bindValue(':val', is_scalar($value) ? (string)$value : '', PDO::PARAM_STR);
            $stmt->bindValue(':bid', $boxId, PDO::PARAM_INT);
            $stmt->execute();
            echo json_encode(['ok' => true, 'affected' => $stmt->rowCount()]);
            exit;
        }

        if ($action === 'update_box_row') {
            $boxId = (int)$_POST['box_id'];
            $allowed = ['direction', 'dom', 'trust_num', 'price_float', 'number_float', 'change_trust_num', 'change_number_float', 'change_survival_time', 'status'];
            $fields = json_decode($_POST['fields'] ?? '{}', true, 512, JSON_BIGINT_AS_STRING);
            if (!is_array($fields)) {
                echo json_encode(['ok' => false, 'error' => 'fields 须为 JSON 对象']);
                exit;
            }
            foreach ($fields as $k => $val) {
                $k = preg_replace('/[^a-z0-9_]/i', '', $k);
                if (!in_array($k, $allowed, true)) {
                    continue;
                }
                $stmt = $pdo->prepare("UPDATE spot_market_making_box SET `{$k}` = :val WHERE box_id = :bid");
                $stmt->bindValue(':val', is_scalar($val) ? (string)$val : '', PDO::PARAM_STR);
                $stmt->bindValue(':bid', $boxId, PDO::PARAM_INT);
                $stmt->execute();
            }
            echo json_encode(['ok' => true]);
            exit;
        }

        echo json_encode(['ok' => false, 'error' => '未知操作']);
    } catch (Exception $e) {
        echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

header('HTTP/1.1 400 Bad Request');
header('Content-Type: text/plain; charset=utf-8');
echo 'mm_api: POST action=... | GET proxy=depth&symbol_id= | GET proxy=exchange_price_list | GET mm_meta=endpoints';
