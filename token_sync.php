<?php
require_once __DIR__ . '/acl_check.php';
$aclPerm = checkIpPermission();
if (!$aclPerm['allowed'] || $aclPerm['role'] === 'guest') {
    http_response_code(403); echo 'Forbidden'; exit;
}
$out = shell_exec('python3 /root/.openclaw/workspace/scripts/sync_token_usage.py 2>&1');
header('Content-Type: text/plain; charset=utf-8');
echo $out;
