<?php
/**
 * ACL 权限检查模块
 * 在 index.php / tools.php 等页面引入
 */

$ACL_FILE = __DIR__ . '/acl.json';

function loadAclConfig(): array {
    global $ACL_FILE;
    if (!file_exists($ACL_FILE)) return ['root_ips' => [], 'permissions' => [], 'roles' => []];
    $data = json_decode(file_get_contents($ACL_FILE), true);
    if (!$data) return ['root_ips' => [], 'permissions' => [], 'roles' => []];

    // 兼容旧格式 allowed_ips：自动升级为 permissions
    if (isset($data['allowed_ips']) && !isset($data['permissions'])) {
        $perms = [];
        foreach ($data['allowed_ips'] as $ip) {
            $perms[$ip] = ['role' => 'root', 'name' => $ip, 'tools' => ['*']];
        }
        $data['root_ips'] = $data['allowed_ips'];
        $data['permissions'] = $perms;
    }

    return $data;
}

function getClientIpForAcl(): string {
    foreach (['HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'REMOTE_ADDR'] as $k) {
        if (!empty($_SERVER[$k])) return trim(explode(',', $_SERVER[$k])[0]);
    }
    return '';
}

/**
 * 检查 IP 权限
 * @return array ['allowed' => bool, 'role' => string, 'tools' => array, 'name' => string]
 */
function checkIpPermission(?string $ip = null): array {
    $acl = loadAclConfig();
    // 默认不校验 IP；若需在 acl.json 中开启白名单，设置 "require_ip_acl": true
    if (empty($acl['require_ip_acl'])) {
        return [
            'allowed' => true,
            'role' => 'root',
            'tools' => ['*'],
            'name' => 'open',
            'is_root' => true,
        ];
    }

    $ip = $ip ?? getClientIpForAcl();

    // 检查是否在权限列表中
    if (isset($acl['permissions'][$ip])) {
        $perm = $acl['permissions'][$ip];
        return [
            'allowed' => true,
            'role' => $perm['role'] ?? 'guest',
            'tools' => $perm['tools'] ?? [],
            'name' => $perm['name'] ?? $ip,
            'is_root' => in_array($ip, $acl['root_ips'] ?? []),
        ];
    }
    
    // 未授权
    return [
        'allowed' => false,
        'role' => 'unauthorized',
        'tools' => [],
        'name' => '',
        'is_root' => false,
    ];
}

/**
 * 检查是否可以访问指定工具
 */
function canAccessTool(string $tool, ?string $ip = null): bool {
    $perm = checkIpPermission($ip);
    if (!$perm['allowed']) return false;
    if ($perm['role'] === 'guest') return false;
    if (in_array('*', $perm['tools'])) return true;
    return in_array($tool, $perm['tools']);
}

/**
 * 检查是否是 root
 */
function isRootIp(?string $ip = null): bool {
    $acl = loadAclConfig();
    $ip = $ip ?? getClientIpForAcl();
    return in_array($ip, $acl['root_ips'] ?? []);
}

/**
 * 重定向未授权用户到引导页
 * @param bool $checkPassword 是否同时检查密码登录（兼容旧系统）
 */
function enforceAcl(bool $checkPassword = true, string $sessionKey = 'monitor_auth_v1', string $password = ''): void {
    $ip = getClientIpForAcl();
    $perm = checkIpPermission($ip);
    
    // 已授权且非访客
    if ($perm['allowed'] && $perm['role'] !== 'guest') {
        return; // 允许访问
    }
    
    // 检查 session 密码登录（兼容旧系统）
    if ($checkPassword && !empty($_SESSION[$sessionKey])) {
        return; // 已通过密码登录
    }
    
    // 访客角色 -> 引导页
    if ($perm['allowed'] && $perm['role'] === 'guest') {
        $acl = loadAclConfig();
        $redirect = $acl['guest_redirect'] ?? '/monitor/welcome.html';
        header('Location: ' . $redirect);
        exit;
    }
    
    // 未授权 -> 如果启用密码检查，显示登录页；否则引导页
    if (!$checkPassword) {
        header('Location: /monitor/welcome.html');
        exit;
    }
    
    // 返回 false 让原有登录逻辑处理
}

/**
 * 获取当前用户可访问的工具列表
 */
function getAllowedTools(): array {
    $perm = checkIpPermission();
    if (!$perm['allowed'] || $perm['role'] === 'guest') return [];
    
    // 完全访问
    if (in_array('*', $perm['tools'])) {
        return ['*']; // 特殊标记表示全部
    }
    
    return $perm['tools'];
}
