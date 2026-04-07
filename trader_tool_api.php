<?php
/**
 * Maker 挂单工具 — 纯 JSON 代理（与 trader_tool.php / assets 分离）
 */
require_once __DIR__ . '/acl_check.php';
session_start();

header('Content-Type: application/json; charset=utf-8');

$aclPerm = checkIpPermission();
if (!$aclPerm['allowed'] || ($aclPerm['role'] ?? '') === 'guest') {
    echo json_encode(['ok' => false, 'error' => '无访问权限'], JSON_UNESCAPED_UNICODE);
    exit;
}

$action = $_GET['action'] ?? '';

if ($action === 'boot') {
    echo json_encode([
        'ok' => true,
        'operator' => [
            'name' => $aclPerm['name'] ?? '',
            'role' => $aclPerm['role'] ?? '',
            'ip'   => getClientIpForAcl(),
        ],
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

function tt_fetch_url(string $url): string {
    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL            => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 20,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_USERAGENT      => 'Mozilla/5.0 TraderTool/1.0',
    ]);
    $body = curl_exec($ch);
    curl_close($ch);
    return $body === false ? '' : $body;
}

if ($action === 'depth') {
    $sid = preg_replace('/[^0-9]/', '', $_GET['symbol_id'] ?? '');
    if ($sid === '') {
        echo json_encode(['status' => -1, 'msg' => 'symbol_id required'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $url = 'https://app.bullxcow.com/spot/read/debug/depth?symbol_id=' . $sid;
    $body = tt_fetch_url($url);
    if ($body === '') {
        echo json_encode(['status' => -1, 'msg' => 'fetch failed'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    echo $body;
    exit;
}

if ($action === 'symbols') {
    $url = 'https://app.nn88zl.com/spot/write/debug/symbol';
    $body = tt_fetch_url($url);
    if ($body === '') {
        echo json_encode(['status' => -1, 'msg' => 'fetch failed'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    echo $body;
    exit;
}

http_response_code(400);
echo json_encode(['ok' => false, 'error' => 'unknown action; use boot|depth|symbols'], JSON_UNESCAPED_UNICODE);
