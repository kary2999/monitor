<?php
/**
 * IP 权限管理系统
 * 仅 root IP 可访问
 */
session_start();
header('Content-Type: text/html; charset=utf-8');

require_once __DIR__ . '/acl_check.php';
require_once __DIR__ . '/panel_tabs.php';
$aclPerm = checkIpPermission();

$ACL_FILE = __DIR__ . '/acl.json';

function getClientIp(): string {
    foreach (['HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'REMOTE_ADDR'] as $k) {
        if (!empty($_SERVER[$k])) return trim(explode(',', $_SERVER[$k])[0]);
    }
    return '';
}

function loadAcl(): array {
    global $ACL_FILE;
    if (!file_exists($ACL_FILE)) return ['root_ips' => [], 'permissions' => [], 'roles' => []];
    return json_decode(file_get_contents($ACL_FILE), true) ?: [];
}

function saveAcl(array $acl): bool {
    global $ACL_FILE;
    return file_put_contents($ACL_FILE, json_encode($acl, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) !== false;
}

$clientIp = getClientIp();
$acl = loadAcl();
$requireIpAcl = !empty($acl['require_ip_acl']);
$isRoot = !$requireIpAcl || in_array($clientIp, $acl['root_ips'] ?? [], true);

if ($requireIpAcl && !$isRoot) {
    http_response_code(403);
    die('<!DOCTYPE html><html><head><meta charset="utf-8"><title>403</title></head><body style="background:#0d1117;color:#f85149;font-family:system-ui;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0"><div style="text-align:center"><h1>🚫 403 Forbidden</h1><p>您的 IP ('.$clientIp.') 无权访问此页面</p><p style="color:#8b949e;font-size:13px">若需恢复 IP 白名单，在 acl.json 设置 <code>&quot;require_ip_acl&quot;:true</code></p><a href="/monitor/" style="color:#58a6ff">返回首页</a></div></body></html>');
}

$msg = '';
$msgType = '';

// 处理 AJAX 请求
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'add' || $action === 'edit') {
        $ip = trim($_POST['ip'] ?? '');
        $role = $_POST['role'] ?? 'guest';
        $name = trim($_POST['name'] ?? '');
        $tools = array_filter(array_map('trim', explode(',', $_POST['tools'] ?? '')));
        
        if (!filter_var($ip, FILTER_VALIDATE_IP)) {
            $msg = 'IP 地址格式无效'; $msgType = 'error';
        } else {
            $acl['permissions'][$ip] = [
                'role' => $role,
                'name' => $name ?: $ip,
                'tools' => $role === 'limited' ? $tools : ['*'],
                'created' => $acl['permissions'][$ip]['created'] ?? date('Y-m-d'),
                'updated' => date('Y-m-d H:i:s'),
            ];
            if (saveAcl($acl)) {
                $msg = $action === 'add' ? "IP {$ip} 已添加" : "IP {$ip} 已更新";
                $msgType = 'success';
            } else {
                $msg = '保存失败'; $msgType = 'error';
            }
        }
    }
    
    if ($action === 'delete') {
        $ip = $_POST['ip'] ?? '';
        if (in_array($ip, $acl['root_ips'] ?? [])) {
            $msg = '无法删除 root IP'; $msgType = 'error';
        } elseif (isset($acl['permissions'][$ip])) {
            unset($acl['permissions'][$ip]);
            saveAcl($acl);
            $msg = "IP {$ip} 已删除"; $msgType = 'success';
        }
    }
    
    // Reload after changes
    $acl = loadAcl();
}

$roles = $acl['roles'] ?? [];
$permissions = $acl['permissions'] ?? [];
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>权限管理 - 铺单监控</title>
<style>
:root{--bg:#0d1117;--bg2:#161b22;--bg3:#21262d;--text:#c9d1d9;--text2:#8b949e;--border:#30363d;--blue:#58a6ff;--green:#3fb950;--red:#f85149;--yellow:#e3b341}
*{box-sizing:border-box;margin:0;padding:0}
body{background:var(--bg);color:var(--text);font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',system-ui,sans-serif;font-size:14px;min-height:100vh}
.header{background:var(--bg2);border-bottom:1px solid var(--border);padding:16px 24px;display:flex;align-items:center;justify-content:space-between}
.header h1{font-size:18px;display:flex;align-items:center;gap:10px}
.header a{color:var(--text2);text-decoration:none;font-size:13px}
.header a:hover{color:var(--blue)}
.container{max-width:1200px;margin:0 auto;padding:24px}
.card{background:var(--bg2);border:1px solid var(--border);border-radius:12px;padding:20px;margin-bottom:20px}
.card-title{font-size:15px;font-weight:600;margin-bottom:16px;display:flex;align-items:center;gap:8px}
.msg{padding:12px 16px;border-radius:8px;margin-bottom:16px;font-size:13px}
.msg.success{background:rgba(63,185,80,0.15);color:var(--green);border:1px solid rgba(63,185,80,0.3)}
.msg.error{background:rgba(248,81,73,0.15);color:var(--red);border:1px solid rgba(248,81,73,0.3)}
.form-row{display:flex;gap:12px;flex-wrap:wrap;align-items:flex-end}
.form-group{flex:1;min-width:150px}
.form-group label{display:block;font-size:12px;color:var(--text2);margin-bottom:6px}
.form-group input,.form-group select{width:100%;background:var(--bg3);border:1px solid var(--border);border-radius:8px;padding:10px 12px;color:var(--text);font-size:14px}
.form-group input:focus,.form-group select:focus{outline:none;border-color:var(--blue)}
.btn{padding:10px 20px;border:none;border-radius:8px;font-size:14px;font-weight:500;cursor:pointer;transition:all .2s}
.btn-primary{background:var(--blue);color:#fff}
.btn-primary:hover{opacity:.9}
.btn-danger{background:transparent;color:var(--red);border:1px solid var(--red)}
.btn-danger:hover{background:var(--red);color:#fff}
.btn-sm{padding:6px 12px;font-size:12px}
table{width:100%;border-collapse:collapse}
th,td{padding:12px;text-align:left;border-bottom:1px solid var(--border)}
th{font-size:12px;color:var(--text2);font-weight:500;text-transform:uppercase}
tr:hover td{background:var(--bg3)}
.role-badge{display:inline-block;padding:4px 10px;border-radius:12px;font-size:11px;font-weight:600}
.ip-current{background:var(--blue);color:#fff;padding:2px 8px;border-radius:4px;font-size:11px;margin-left:8px}
.tools-list{font-size:12px;color:var(--text2);max-width:200px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.empty{text-align:center;padding:40px;color:var(--text2)}
.stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:16px;margin-bottom:20px}
.stat-card{background:var(--bg3);border-radius:10px;padding:16px;text-align:center}
.stat-num{font-size:28px;font-weight:700;color:var(--blue)}
.stat-label{font-size:12px;color:var(--text2);margin-top:4px}
.tab-nav{background:var(--bg2);border-bottom:1px solid var(--border);display:flex;overflow-x:auto;scrollbar-width:none;position:sticky;top:0;z-index:150}
.tab-nav::-webkit-scrollbar{display:none}
.tab-nav a{flex-shrink:0;padding:12px 18px;font-size:13px;font-weight:600;color:var(--text2);text-decoration:none;border-bottom:2px solid transparent;transition:.15s;white-space:nowrap}
.tab-nav a.active{color:var(--blue);border-color:var(--blue)}
.tab-nav a:hover{color:var(--text)}
</style>
</head>
<body>

<?php render_panel_tabs('acl', $aclPerm); ?>

<div class="header">
  <h1>🔐 IP 权限管理</h1>
  <a href="/monitor/">← 返回监控首页</a>
</div>

<div class="container">
  
  <?php if ($msg): ?>
  <div class="msg <?= $msgType ?>"><?= htmlspecialchars($msg) ?></div>
  <?php endif; ?>

  <!-- 统计 -->
  <div class="stats">
    <div class="stat-card">
      <div class="stat-num"><?= count($permissions) ?></div>
      <div class="stat-label">已授权 IP</div>
    </div>
    <div class="stat-card">
      <div class="stat-num"><?= count(array_filter($permissions, function($p) { return ($p['role'] ?? '') === 'root'; })) ?></div>
      <div class="stat-label">管理员</div>
    </div>
    <div class="stat-card">
      <div class="stat-num"><?= count(array_filter($permissions, function($p) { return ($p['role'] ?? '') === 'full'; })) ?></div>
      <div class="stat-label">完全访问</div>
    </div>
    <div class="stat-card">
      <div class="stat-num"><?= count(array_filter($permissions, function($p) { return in_array($p['role'] ?? '', ['limited', 'guest']); })) ?></div>
      <div class="stat-label">受限/访客</div>
    </div>
  </div>

  <!-- 添加 IP -->
  <div class="card">
    <div class="card-title">➕ 添加/编辑 IP 权限</div>
    <form method="POST">
      <input type="hidden" name="action" value="add">
      <div class="form-row">
        <div class="form-group" style="min-width:180px">
          <label>IP 地址</label>
          <input type="text" name="ip" placeholder="192.168.1.100" required>
        </div>
        <div class="form-group" style="min-width:120px">
          <label>角色</label>
          <select name="role" id="roleSelect" onchange="toggleTools()">
            <?php foreach ($roles as $key => $r): ?>
            <?php if ($key !== 'root'): ?>
            <option value="<?= $key ?>"><?= htmlspecialchars($r['label']) ?></option>
            <?php endif; ?>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label>备注名称</label>
          <input type="text" name="name" placeholder="如：办公室电脑">
        </div>
        <div class="form-group" id="toolsGroup" style="display:none">
          <label>允许的工具 (逗号分隔)</label>
          <input type="text" name="tools" placeholder="debug,price,depth">
        </div>
        <div class="form-group" style="flex:0">
          <label>&nbsp;</label>
          <button type="submit" class="btn btn-primary">添加</button>
        </div>
      </div>
    </form>
  </div>

  <!-- IP 列表 -->
  <div class="card">
    <div class="card-title">📋 已授权 IP 列表</div>
    <?php if (empty($permissions)): ?>
    <div class="empty">暂无授权 IP</div>
    <?php else: ?>
    <table>
      <thead>
        <tr>
          <th>IP 地址</th>
          <th>角色</th>
          <th>名称</th>
          <th>允许工具</th>
          <th>创建时间</th>
          <th>操作</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($permissions as $ip => $perm): 
          $role = $perm['role'] ?? 'guest';
          $roleInfo = $roles[$role] ?? ['label' => $role, 'color' => '#6b7280'];
        ?>
        <tr>
          <td>
            <code><?= htmlspecialchars($ip) ?></code>
            <?php if ($ip === $clientIp): ?><span class="ip-current">当前</span><?php endif; ?>
          </td>
          <td>
            <span class="role-badge" style="background:<?= $roleInfo['color'] ?>20;color:<?= $roleInfo['color'] ?>">
              <?= htmlspecialchars($roleInfo['label']) ?>
            </span>
          </td>
          <td><?= htmlspecialchars($perm['name'] ?? '-') ?></td>
          <td class="tools-list" title="<?= htmlspecialchars(implode(', ', $perm['tools'] ?? [])) ?>">
            <?= ($perm['tools'] ?? ['*']) === ['*'] ? '全部' : htmlspecialchars(implode(', ', $perm['tools'] ?? [])) ?>
          </td>
          <td style="color:var(--text2);font-size:12px"><?= htmlspecialchars($perm['created'] ?? '-') ?></td>
          <td>
            <?php if (!in_array($ip, $acl['root_ips'] ?? [])): ?>
            <form method="POST" style="display:inline" onsubmit="return confirm('确定删除 <?= $ip ?> ?')">
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="ip" value="<?= htmlspecialchars($ip) ?>">
              <button type="submit" class="btn btn-danger btn-sm">删除</button>
            </form>
            <?php else: ?>
            <span style="color:var(--text2);font-size:12px">-</span>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    <?php endif; ?>
  </div>

  <!-- 角色说明 -->
  <div class="card">
    <div class="card-title">📖 角色说明</div>
    <table>
      <thead>
        <tr><th>角色</th><th>说明</th></tr>
      </thead>
      <tbody>
        <?php foreach ($roles as $key => $r): ?>
        <tr>
          <td><span class="role-badge" style="background:<?= $r['color'] ?>20;color:<?= $r['color'] ?>"><?= htmlspecialchars($r['label']) ?></span></td>
          <td style="color:var(--text2)"><?= htmlspecialchars($r['desc']) ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>

</div>

<script>
function toggleTools() {
  const role = document.getElementById('roleSelect').value;
  document.getElementById('toolsGroup').style.display = role === 'limited' ? 'block' : 'none';
}
</script>
</body>
</html>
