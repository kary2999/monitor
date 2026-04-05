<?php
// 每5分钟由 cron 调用，自动维护 agent_status.json
// 若 busy_until > now，说明 Agent 正在处理任务，只更新时间戳
// 否则写入空闲状态

$file = __DIR__ . '/agent_status.json';
$now  = time();

$cur = [];
if (file_exists($file)) {
    $raw = @file_get_contents($file);
    $cur = $raw ? (@json_decode($raw, true) ?? []) : [];
}

$busyUntil = (int)($cur['busy_until'] ?? 0);

if ($busyUntil > $now) {
    // 仍在执行任务中，仅更新时间戳表示 Agent 活跃
    $cur['updated_at']  = $now;
    $cur['updated_str'] = date('Y-m-d H:i:s');
} else {
    // 无进行中任务，写入空闲状态
    $cur = [
        'status'      => 'idle',
        'task'        => '等待父亲大人的吩咐',
        'updated_at'  => $now,
        'updated_str' => date('Y-m-d H:i:s'),
        'busy_until'  => 0,
        'note'        => '',
    ];
}

file_put_contents($file, json_encode($cur, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

echo "[" . date('Y-m-d H:i:s') . "] Agent 状态: {$cur['status']} - {$cur['task']}\n";
