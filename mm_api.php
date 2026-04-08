<?php
/**
 * 现货深度铺单 — 纯 JSON 接口 + depth / exchangePriceList 服务端中转
 *
 * price_float 等若用 MySQL FLOAT/DOUBLE 会丢精度，建议 VARCHAR 或 DECIMAL(38,18)。
 */
require_once __DIR__ . '/acl_check.php';
session_start();

function mmEndpointsPath(): string
{
    return __DIR__ . '/mm_endpoints.json';
}

/** @return array<string, string> */
function mmReadEndpoints(): array
{
    $p = mmEndpointsPath();
    if (!is_file($p)) {
        return [];
    }
    $j = json_decode((string) file_get_contents($p), true);
    return is_array($j) ? $j : [];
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
    echo json_encode(['ok' => true, 'endpoints' => mmReadEndpoints()], JSON_UNESCAPED_UNICODE);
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
        if ($cur === []) {
            if (is_file(mmEndpointsPath())) {
                unlink(mmEndpointsPath());
            }
        } else {
            file_put_contents(
                mmEndpointsPath(),
                json_encode($cur, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
            );
        }
        echo json_encode(['ok' => true], JSON_UNESCAPED_UNICODE);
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
