<?php
/**
 * 现货深度铺单 — 纯 JSON 接口 + depth 代理（与 mm.php 页面分离，改 UI 不动本文件）
 *
 * price_float 等若用 MySQL FLOAT/DOUBLE 会丢精度，建议 VARCHAR 或 DECIMAL(38,18)。
 */
require_once __DIR__ . '/acl_check.php';
session_start();
$aclPerm = checkIpPermission();

if (!$aclPerm['allowed']) {
    if (isset($_GET['proxy']) || ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['action']))) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => '无访问权限'], JSON_UNESCAPED_UNICODE);
        exit;
    }
}

if (isset($_GET['proxy']) && $_GET['proxy'] === 'depth' && isset($_GET['symbol_id'])) {
    $sid = preg_replace('/[^0-9]/', '', $_GET['symbol_id']);
    $url = 'https://app.nn88zl.com/spot/read/debug/depth?symbol_id=' . $sid;
    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL            => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_USERAGENT      => 'Mozilla/5.0',
    ]);
    $body = curl_exec($ch);
    curl_close($ch);
    header('Content-Type: application/json; charset=utf-8');
    echo $body ?: '{"status":-1,"msg":"fetch failed"}';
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
echo 'mm_api: use POST action=... or GET proxy=depth&symbol_id=...';
