<?php
// Agent 状态读取 API（只读，无鉴权）
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-cache, no-store, must-revalidate');
header('Access-Control-Allow-Origin: *');

$file = __DIR__ . '/agent_status.json';

if (file_exists($file)) {
    echo file_get_contents($file);
} else {
    echo json_encode([
        'status'      => 'idle',
        'task'        => '等待父亲大人的吩咐',
        'updated_at'  => time(),
        'updated_str' => date('Y-m-d H:i:s'),
        'busy_until'  => 0,
        'note'        => '',
    ], JSON_UNESCAPED_UNICODE);
}
