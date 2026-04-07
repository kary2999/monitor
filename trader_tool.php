<?php
/**
 * Maker 挂单工具 — 页面壳；数据走 trader_tool_api.php；界面在 assets/trader_tool.*
 */
require_once __DIR__ . '/acl_check.php';
require_once __DIR__ . '/panel_tabs.php';
session_start();
$aclPerm = checkIpPermission();

$boot = [
    'apiUrl'       => 'trader_tool_api.php',
    'operatorName' => $aclPerm['name'] ?? '',
    'operatorRole' => $aclPerm['role'] ?? '',
    'clientIp'     => getClientIpForAcl(),
    'aclAllowed'   => (bool)($aclPerm['allowed'] ?? false),
];
?><!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Maker order tool</title>
<link rel="stylesheet" href="assets/trader_tool.css">
</head>
<body>
<?php render_panel_tabs('trader_tool', $aclPerm); ?>
<div id="trader-tool-root"></div>
<script>
window.TRADER_TOOL_BOOT = <?php echo json_encode($boot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
</script>
<script src="assets/trader_tool.js" defer></script>
</body>
</html>
