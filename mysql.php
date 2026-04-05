<?php
/**
 * MySQL 管理工具 v2 - 类 phpMyAdmin
 * 功能：多连接管理、DDL支持、本地存储
 */

// ===================== 访问控制（纯 IP 白名单）=====================
require_once __DIR__ . '/acl_check.php';
session_start();

$aclPerm = checkIpPermission();
if (!$aclPerm['allowed'] || $aclPerm['role'] === 'guest') {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
        header('Content-Type: application/json');
        echo json_encode(['ok' => false, 'error' => '未授权']);
        exit;
    }
    header('Location: /monitor/welcome.html'); exit;
}

// ===================== API =====================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['action'])) {
    header('Content-Type: application/json; charset=utf-8');
    
    $action = $_POST['action'];
    $host = $_POST['host'] ?? '';
    $port = (int)($_POST['port'] ?? 3306);
    $user = $_POST['user'] ?? '';
    $pass = $_POST['pass'] ?? '';
    $db = $_POST['db'] ?? '';
    
    // 测试连接
    if ($action === 'test_connection') {
        try {
            $pdo = new PDO("mysql:host={$host};port={$port};charset=utf8mb4", $user, $pass, [PDO::ATTR_TIMEOUT => 5]);
            $version = $pdo->query("SELECT VERSION()")->fetchColumn();
            echo json_encode(['ok' => true, 'version' => $version]);
        } catch (PDOException $e) {
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }
    
    // 需要连接的操作
    try {
        $dsn = "mysql:host={$host};port={$port};charset=utf8mb4";
        if ($db) $dsn .= ";dbname=" . str_replace('`', '', $db);
        $pdo = new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_TIMEOUT => 30
        ]);
    } catch (PDOException $e) {
        echo json_encode(['ok' => false, 'error' => '连接失败: ' . $e->getMessage()]);
        exit;
    }
    
    // 数据库列表
    if ($action === 'databases') {
        $rows = $pdo->query("SHOW DATABASES")->fetchAll(PDO::FETCH_COLUMN);
        echo json_encode(['ok' => true, 'data' => $rows]);
        exit;
    }
    
    // 表列表
    if ($action === 'tables') {
        $tables = $pdo->query("SHOW TABLE STATUS")->fetchAll(PDO::FETCH_ASSOC);
        $result = [];
        foreach ($tables as $t) {
            $result[] = [
                'name' => $t['Name'],
                'engine' => $t['Engine'],
                'rows' => (int)$t['Rows'],
                'size' => round(($t['Data_length'] + $t['Index_length']) / 1024, 1),
                'collation' => $t['Collation'],
                'comment' => $t['Comment'] ?? '',
                'auto_increment' => $t['Auto_increment'] ?? null,
            ];
        }
        echo json_encode(['ok' => true, 'data' => $result]);
        exit;
    }
    
    // 表结构
    if ($action === 'structure') {
        $table = str_replace('`', '', $_POST['table'] ?? '');
        $cols = $pdo->query("SHOW FULL COLUMNS FROM `{$table}`")->fetchAll(PDO::FETCH_ASSOC);
        $indexes = $pdo->query("SHOW INDEX FROM `{$table}`")->fetchAll(PDO::FETCH_ASSOC);
        $create = $pdo->query("SHOW CREATE TABLE `{$table}`")->fetch(PDO::FETCH_ASSOC);
        echo json_encode(['ok' => true, 'columns' => $cols, 'indexes' => $indexes, 'create' => $create['Create Table'] ?? '']);
        exit;
    }
    
    // 浏览数据
    if ($action === 'browse') {
        $table = str_replace('`', '', $_POST['table'] ?? '');
        $page = max(1, (int)($_POST['page'] ?? 1));
        $limit = min(500, max(10, (int)($_POST['limit'] ?? 50)));
        $offset = ($page - 1) * $limit;
        $order = preg_replace('/[^a-zA-Z0-9_]/', '', $_POST['order'] ?? '');
        $dir = strtoupper($_POST['dir'] ?? 'ASC') === 'DESC' ? 'DESC' : 'ASC';
        $search = $_POST['search'] ?? '';
        $searchCol = preg_replace('/[^a-zA-Z0-9_]/', '', $_POST['searchCol'] ?? '');
        
        $pkResult = $pdo->query("SHOW KEYS FROM `{$table}` WHERE Key_name = 'PRIMARY'")->fetchAll(PDO::FETCH_ASSOC);
        $pk = $pkResult[0]['Column_name'] ?? null;
        
        $where = '';
        $params = [];
        if ($search && $searchCol) {
            $where = "WHERE `{$searchCol}` LIKE :search";
            $params[':search'] = "%{$search}%";
        } elseif ($search) {
            $cols = $pdo->query("SHOW COLUMNS FROM `{$table}`")->fetchAll(PDO::FETCH_COLUMN);
            $conds = array_map(function($c) { return "`{$c}` LIKE :search"; }, $cols);
            $where = 'WHERE ' . implode(' OR ', $conds);
            $params[':search'] = "%{$search}%";
        }
        
        $orderSql = $order ? "ORDER BY `{$order}` {$dir}" : ($pk ? "ORDER BY `{$pk}` DESC" : '');
        
        $countStmt = $pdo->prepare("SELECT COUNT(*) FROM `{$table}` {$where}");
        $countStmt->execute($params);
        $total = (int)$countStmt->fetchColumn();
        
        $dataStmt = $pdo->prepare("SELECT * FROM `{$table}` {$where} {$orderSql} LIMIT {$limit} OFFSET {$offset}");
        $dataStmt->execute($params);
        $rows = $dataStmt->fetchAll(PDO::FETCH_ASSOC);
        
        echo json_encode([
            'ok' => true,
            'rows' => $rows,
            'total' => $total,
            'page' => $page,
            'pages' => max(1, ceil($total / $limit)),
            'pk' => $pk,
            'cols' => array_keys($rows[0] ?? []),
        ]);
        exit;
    }
    
    // 执行 SQL（支持 DDL）
    if ($action === 'query') {
        $sql = trim($_POST['sql'] ?? '');
        $allowDDL = ($_POST['allowDDL'] ?? '') === '1';
        
        // 检查危险操作
        $upper = strtoupper(preg_replace('/\s+/', ' ', $sql));
        $isDDL = preg_match('/^(DROP|TRUNCATE|ALTER|CREATE|RENAME)/i', $sql);
        $isDelete = preg_match('/^DELETE\s+FROM\s+\S+\s*$/i', $upper);
        $isUpdateNoWhere = preg_match('/^UPDATE\s+\S+\s+SET\s+/i', $upper) && !preg_match('/WHERE/i', $upper);
        
        if ($isDDL && !$allowDDL) {
            echo json_encode(['ok' => false, 'error' => 'DDL操作需要确认', 'needConfirm' => true, 'type' => 'ddl']);
            exit;
        }
        if ($isDelete) {
            echo json_encode(['ok' => false, 'error' => 'DELETE 无 WHERE 条件', 'needConfirm' => true, 'type' => 'danger']);
            exit;
        }
        if ($isUpdateNoWhere && !$allowDDL) {
            echo json_encode(['ok' => false, 'error' => 'UPDATE 无 WHERE 条件', 'needConfirm' => true, 'type' => 'danger']);
            exit;
        }
        
        $t0 = microtime(true);
        try {
            $stmt = $pdo->query($sql);
            $ms = round((microtime(true) - $t0) * 1000, 2);
            
            if ($stmt->columnCount() > 0) {
                $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
                echo json_encode([
                    'ok' => true,
                    'type' => 'select',
                    'cols' => array_keys($rows[0] ?? []),
                    'rows' => $rows,
                    'count' => count($rows),
                    'ms' => $ms
                ]);
            } else {
                echo json_encode([
                    'ok' => true,
                    'type' => 'exec',
                    'affected' => $stmt->rowCount(),
                    'ms' => $ms
                ]);
            }
        } catch (PDOException $e) {
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }
    
    // 更新单元格
    if ($action === 'update_cell') {
        $table = str_replace('`', '', $_POST['table'] ?? '');
        $pk = str_replace('`', '', $_POST['pk'] ?? '');
        $pkVal = $_POST['pk_val'] ?? '';
        $col = str_replace('`', '', $_POST['col'] ?? '');
        $val = $_POST['val'];
        
        $stmt = $pdo->prepare("UPDATE `{$table}` SET `{$col}` = :val WHERE `{$pk}` = :pkval LIMIT 1");
        $stmt->execute([':val' => $val === '' ? null : $val, ':pkval' => $pkVal]);
        echo json_encode(['ok' => true, 'affected' => $stmt->rowCount()]);
        exit;
    }
    
    // 删除行
    if ($action === 'delete_row') {
        $table = str_replace('`', '', $_POST['table'] ?? '');
        $pk = str_replace('`', '', $_POST['pk'] ?? '');
        $pkVal = $_POST['pk_val'] ?? '';
        
        $stmt = $pdo->prepare("DELETE FROM `{$table}` WHERE `{$pk}` = :pkval LIMIT 1");
        $stmt->execute([':pkval' => $pkVal]);
        echo json_encode(['ok' => true, 'affected' => $stmt->rowCount()]);
        exit;
    }
    
    // 批量删除
    if ($action === 'delete_rows') {
        $table = str_replace('`', '', $_POST['table'] ?? '');
        $pk = str_replace('`', '', $_POST['pk'] ?? '');
        $ids = json_decode($_POST['ids'] ?? '[]', true);
        
        if (empty($ids)) {
            echo json_encode(['ok' => false, 'error' => '未选择记录']);
            exit;
        }
        
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $pdo->prepare("DELETE FROM `{$table}` WHERE `{$pk}` IN ({$placeholders})");
        $stmt->execute($ids);
        echo json_encode(['ok' => true, 'affected' => $stmt->rowCount()]);
        exit;
    }
    
    // 插入行
    if ($action === 'insert_row') {
        $table = str_replace('`', '', $_POST['table'] ?? '');
        $data = json_decode($_POST['data'] ?? '{}', true);
        
        if (empty($data)) {
            echo json_encode(['ok' => false, 'error' => '无数据']);
            exit;
        }
        
        $cols = array_keys($data);
        $placeholders = array_map(function($c) { return ":{$c}"; }, $cols);
        $colsSql = implode(',', array_map(function($c) { return "`{$c}`"; }, $cols));
        $valsSql = implode(',', $placeholders);
        
        $stmt = $pdo->prepare("INSERT INTO `{$table}` ({$colsSql}) VALUES ({$valsSql})");
        foreach ($data as $k => $v) {
            $stmt->bindValue(":{$k}", $v === '' ? null : $v);
        }
        $stmt->execute();
        echo json_encode(['ok' => true, 'id' => $pdo->lastInsertId()]);
        exit;
    }
    
    // 表操作
    if ($action === 'table_op') {
        $table = str_replace('`', '', $_POST['table'] ?? '');
        $op = $_POST['op'] ?? '';
        
        $allowed = ['OPTIMIZE', 'REPAIR', 'ANALYZE', 'CHECK'];
        if (!in_array(strtoupper($op), $allowed)) {
            echo json_encode(['ok' => false, 'error' => '不支持的操作']);
            exit;
        }
        
        $result = $pdo->query("{$op} TABLE `{$table}`")->fetchAll(PDO::FETCH_ASSOC);
        echo json_encode(['ok' => true, 'result' => $result]);
        exit;
    }
    
    // 清空表
    if ($action === 'truncate') {
        $table = str_replace('`', '', $_POST['table'] ?? '');
        $pdo->exec("TRUNCATE TABLE `{$table}`");
        echo json_encode(['ok' => true]);
        exit;
    }
    
    // 删除表
    if ($action === 'drop_table') {
        $table = str_replace('`', '', $_POST['table'] ?? '');
        $pdo->exec("DROP TABLE `{$table}`");
        echo json_encode(['ok' => true]);
        exit;
    }
    
    // 导出
    if ($action === 'export') {
        $table = str_replace('`', '', $_POST['table'] ?? '');
        $format = $_POST['format'] ?? 'sql';
        
        $rows = $pdo->query("SELECT * FROM `{$table}`")->fetchAll(PDO::FETCH_ASSOC);
        
        if ($format === 'csv') {
            $output = '';
            if (!empty($rows)) {
                $output .= implode(',', array_keys($rows[0])) . "\n";
                foreach ($rows as $row) {
                    $output .= implode(',', array_map(function($v) { return '"' . str_replace('"', '""', $v === null ? '' : $v) . '"'; }, $row)) . "\n";
                }
            }
            echo json_encode(['ok' => true, 'data' => $output, 'filename' => "{$table}.csv"]);
        } elseif ($format === 'json') {
            echo json_encode(['ok' => true, 'data' => json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), 'filename' => "{$table}.json"]);
        } else {
            $create = $pdo->query("SHOW CREATE TABLE `{$table}`")->fetch(PDO::FETCH_ASSOC);
            $output = "-- Table: {$table}\n-- Generated: " . date('Y-m-d H:i:s') . "\n\n";
            $output .= "DROP TABLE IF EXISTS `{$table}`;\n\n";
            $output .= $create['Create Table'] . ";\n\n";
            
            foreach ($rows as $row) {
                $vals = array_map(function($v) { return $v === null ? 'NULL' : "'" . addslashes($v) . "'"; }, $row);
                $output .= "INSERT INTO `{$table}` VALUES (" . implode(',', $vals) . ");\n";
            }
            echo json_encode(['ok' => true, 'data' => $output, 'filename' => "{$table}.sql"]);
        }
        exit;
    }
    
    // 服务器状态
    if ($action === 'status') {
        $vars = $pdo->query("SHOW GLOBAL STATUS")->fetchAll(PDO::FETCH_KEY_PAIR);
        $info = [
            'version' => $pdo->query("SELECT VERSION()")->fetchColumn(),
            'uptime' => (int)($vars['Uptime'] ?? 0),
            'queries' => (int)($vars['Queries'] ?? 0),
            'connections' => (int)($vars['Threads_connected'] ?? 0),
            'slow_queries' => (int)($vars['Slow_queries'] ?? 0),
        ];
        echo json_encode(['ok' => true, 'info' => $info]);
        exit;
    }
    
    echo json_encode(['ok' => false, 'error' => 'Unknown action']);
    exit;
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="theme-color" content="#0d1117">
<title>MySQL 管理工具</title>
<style>
:root{
  --bg:#0d1117;--bg2:#161b22;--bg3:#21262d;--bg4:#30363d;
  --text:#c9d1d9;--text2:#8b949e;--text3:#6e7681;
  --border:#30363d;--border2:#21262d;
  --green:#3fb950;--yellow:#e3b341;--red:#f85149;--blue:#58a6ff;--purple:#a371f7;
  --green-bg:#0d2a0d;--yellow-bg:#2d2200;--red-bg:#3d1c1c;--blue-bg:#0c1e36;
}
body.light{
  --bg:#f6f8fa;--bg2:#fff;--bg3:#f0f2f5;--bg4:#d0d7de;
  --text:#1f2328;--text2:#57606a;--text3:#8c959f;
  --border:#d0d7de;--border2:#e6eaef;
  --green:#1a7f37;--yellow:#9a6700;--red:#cf222e;--blue:#0969da;--purple:#8250df;
  --green-bg:#dafbe1;--yellow-bg:#fff8c5;--red-bg:#ffebe9;--blue-bg:#ddf4ff;
}
*{box-sizing:border-box;margin:0;padding:0}
html,body{height:100%;background:var(--bg);color:var(--text);font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',system-ui,sans-serif;font-size:14px}

.layout{display:flex;height:calc(100% - 44px)}
.sidebar{width:280px;flex-shrink:0;background:var(--bg2);border-right:1px solid var(--border);display:flex;flex-direction:column;overflow:hidden}
.main{flex:1;display:flex;flex-direction:column;overflow:hidden}

.tab-nav{background:var(--bg2);border-bottom:1px solid var(--border);display:flex;overflow-x:auto;height:44px}
.tab-nav a{flex-shrink:0;padding:12px 16px;font-size:13px;font-weight:600;color:var(--text2);text-decoration:none;border-bottom:2px solid transparent}
.tab-nav a:hover{color:var(--text)}
.tab-nav a.active{color:var(--blue);border-color:var(--blue)}

.sidebar-header{padding:12px;border-bottom:1px solid var(--border);display:flex;align-items:center;gap:8px}
.sidebar-header h1{font-size:15px;font-weight:700;flex:1;display:flex;align-items:center;gap:6px}
.btn-icon{width:30px;height:30px;border-radius:6px;border:1px solid var(--border);background:var(--bg3);color:var(--text2);display:flex;align-items:center;justify-content:center;cursor:pointer;font-size:14px}
.btn-icon:hover{background:var(--bg4);color:var(--text)}

.conn-select{padding:8px 12px;border-bottom:1px solid var(--border)}
.conn-select select{width:100%;padding:8px;border-radius:6px;border:1px solid var(--border);background:var(--bg);color:var(--text);font-size:13px}

.db-search{padding:8px 12px;border-bottom:1px solid var(--border)}
.db-search input{width:100%;padding:8px 10px;border-radius:6px;border:1px solid var(--border);background:var(--bg);color:var(--text);font-size:13px;outline:none}
.db-search input:focus{border-color:var(--blue)}

.db-list{flex:1;overflow-y:auto;padding:4px 0}
.db-item{padding:7px 12px;font-size:13px;color:var(--text2);cursor:pointer;display:flex;align-items:center;gap:6px;border-left:3px solid transparent}
.db-item:hover{background:var(--bg3);color:var(--text)}
.db-item.active{background:var(--blue-bg);color:var(--blue);border-left-color:var(--blue)}
.db-item .name{flex:1;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}

.table-list{padding-left:16px;max-height:0;overflow:hidden;transition:max-height .2s}
.table-list.open{max-height:2000px}
.table-item{padding:5px 12px;font-size:12px;color:var(--text3);cursor:pointer;display:flex;align-items:center;gap:5px}
.table-item:hover{color:var(--text);background:var(--bg3)}
.table-item.active{color:var(--green)}
.table-item .rows{margin-left:auto;font-size:10px}

.main-header{padding:10px 14px;background:var(--bg2);border-bottom:1px solid var(--border);display:flex;align-items:center;gap:10px;flex-wrap:wrap}
.breadcrumb{display:flex;align-items:center;gap:5px;font-size:13px;color:var(--text2)}
.breadcrumb .current{color:var(--text);font-weight:600}

.tabs{display:flex;gap:0;padding:0 14px;background:var(--bg2);border-bottom:1px solid var(--border)}
.tab{padding:10px 16px;font-size:13px;font-weight:500;color:var(--text2);cursor:pointer;border-bottom:2px solid transparent}
.tab:hover{color:var(--text)}
.tab.active{color:var(--blue);border-bottom-color:var(--blue)}

.content{flex:1;overflow:auto;padding:14px}

.btn{padding:6px 12px;border-radius:6px;font-size:12px;font-weight:600;border:1px solid var(--border);background:var(--bg3);color:var(--text);cursor:pointer;display:inline-flex;align-items:center;gap:4px}
.btn:hover{background:var(--bg4)}
.btn-sm{padding:4px 8px;font-size:11px}
.btn-primary{background:var(--blue);border-color:var(--blue);color:#fff}
.btn-success{background:var(--green);border-color:var(--green);color:#fff}
.btn-danger{background:var(--red-bg);border-color:var(--red);color:var(--red)}
.btn-warning{background:var(--yellow-bg);border-color:var(--yellow);color:var(--yellow)}

.toolbar{display:flex;gap:8px;margin-bottom:12px;flex-wrap:wrap;align-items:center}
.toolbar input,.toolbar select{padding:7px 10px;border-radius:6px;border:1px solid var(--border);background:var(--bg);color:var(--text);font-size:13px}
.toolbar input{min-width:200px}
.toolbar input:focus{border-color:var(--blue);outline:none}

.data-wrap{border:1px solid var(--border);border-radius:8px;overflow:hidden;background:var(--bg2)}
.data-table{width:100%;border-collapse:collapse;font-size:13px}
.data-table th{position:sticky;top:0;background:var(--bg3);padding:8px 10px;text-align:left;font-weight:600;border-bottom:1px solid var(--border);white-space:nowrap;cursor:pointer}
.data-table th:hover{background:var(--bg4)}
.data-table td{padding:6px 10px;border-bottom:1px solid var(--border2);max-width:250px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.data-table tr:hover td{background:var(--bg3)}
.data-table td.null{color:var(--text3);font-style:italic}
.data-table td.editable{cursor:pointer}
.data-table td.editable:hover{background:var(--blue-bg)}
.data-table .chk{width:30px;text-align:center}
.data-table .chk input{cursor:pointer}

.struct-table{width:100%;border-collapse:collapse;font-size:13px}
.struct-table th,.struct-table td{padding:8px 12px;text-align:left;border:1px solid var(--border2)}
.struct-table th{background:var(--bg3);font-weight:600}
.struct-table .type{color:var(--purple);font-family:monospace}

.sql-editor{background:var(--bg2);border:1px solid var(--border);border-radius:8px;overflow:hidden}
.sql-editor textarea{width:100%;min-height:120px;padding:12px;border:none;background:transparent;color:var(--text);font-family:monospace;font-size:13px;resize:vertical;outline:none}
.sql-actions{padding:8px 12px;background:var(--bg3);border-top:1px solid var(--border);display:flex;gap:8px;align-items:center}
.sql-hint{flex:1;font-size:11px;color:var(--text3)}

.pagination{display:flex;align-items:center;gap:6px;margin-top:12px;flex-wrap:wrap}
.pagination .info{font-size:12px;color:var(--text2);margin-right:auto}
.pagination button,.pagination select{padding:5px 10px;border-radius:5px;border:1px solid var(--border);background:var(--bg3);color:var(--text);font-size:12px;cursor:pointer}
.pagination button:disabled{opacity:.4;cursor:not-allowed}

.badge{padding:4px 10px;border-radius:12px;font-size:11px;font-weight:600}
.badge-ok{background:var(--green-bg);color:var(--green)}
.badge-info{background:var(--blue-bg);color:var(--blue)}
.badge-time{background:var(--bg3);color:var(--text2)}

.modal-bg{position:fixed;inset:0;background:rgba(0,0,0,.6);z-index:1000;display:none;align-items:center;justify-content:center}
.modal-bg.open{display:flex}
.modal{background:var(--bg2);border:1px solid var(--border);border-radius:12px;padding:20px;max-width:600px;width:90%;max-height:90vh;overflow:auto}
.modal h3{font-size:16px;margin-bottom:16px;display:flex;align-items:center;gap:8px}
.modal-actions{margin-top:16px;display:flex;gap:8px;justify-content:flex-end}

.form-group{margin-bottom:12px}
.form-group label{display:block;font-size:12px;color:var(--text2);margin-bottom:4px}
.form-group input{width:100%;padding:8px 10px;border-radius:6px;border:1px solid var(--border);background:var(--bg);color:var(--text);font-size:13px}
.form-group input:focus{border-color:var(--blue);outline:none}
.form-row{display:flex;gap:12px}
.form-row .form-group{flex:1}

.toast{position:fixed;top:60px;right:20px;padding:10px 18px;border-radius:8px;font-size:13px;z-index:9999;animation:slideIn .3s}
.toast-success{background:var(--green);color:#fff}
.toast-error{background:var(--red);color:#fff}
.toast-info{background:var(--blue);color:#fff}
@keyframes slideIn{from{transform:translateX(100%);opacity:0}to{transform:translateX(0);opacity:1}}

.loading{text-align:center;padding:30px;color:var(--text3)}
.spinner{display:inline-block;width:20px;height:20px;border:2px solid var(--border);border-top-color:var(--blue);border-radius:50%;animation:spin .8s linear infinite}
@keyframes spin{to{transform:rotate(360deg)}}

.empty{text-align:center;padding:40px;color:var(--text3)}
.empty .icon{font-size:36px;margin-bottom:8px}

.create-sql{background:var(--bg);border:1px solid var(--border);border-radius:6px;padding:12px;font-family:monospace;font-size:12px;white-space:pre-wrap;word-break:break-all;max-height:250px;overflow:auto}

.card{background:var(--bg2);border:1px solid var(--border);border-radius:8px;padding:14px;margin-bottom:12px}
.card h4{font-size:14px;margin-bottom:10px}

.dropdown{position:relative;display:inline-block}
.dropdown-menu{position:absolute;top:100%;right:0;background:var(--bg2);border:1px solid var(--border);border-radius:8px;padding:4px;min-width:150px;z-index:100;display:none}
.dropdown.open .dropdown-menu{display:block}
.dropdown-item{padding:8px 12px;font-size:13px;color:var(--text);cursor:pointer;border-radius:4px}
.dropdown-item:hover{background:var(--bg3)}
.dropdown-item.danger{color:var(--red)}
</style>
</head>
<body>

<div class="tab-nav">
  <a href="index.php">📊 铺单监控</a>
  <a href="services.php">🖥 业务服务监控</a>
  <a href="tools.php">🛠 工具箱</a>
  <a href="skills.php">🔌 Skills</a>
  <a href="mysql.php" class="active">🗄️ MySQL</a>
  <a href="/golang/">🐹 Go学习</a>
  <a href="token_usage.php">📊 Token消耗</a>
</div>

<div class="layout">
  <div class="sidebar">
    <div class="sidebar-header">
      <h1>🗄️ MySQL</h1>
      <button class="btn-icon" onclick="openConnModal()" title="管理连接">⚙️</button>
      <button class="btn-icon" onclick="toggleTheme()" id="themeBtn">🌙</button>
    </div>
    <div class="conn-select" style="display:flex;gap:6px">
      <select id="connSelect" style="flex:1"></select>
      <button class="btn btn-primary" onclick="switchConnection()" title="连接">🔌 连接</button>
    </div>
    <div class="db-search">
      <input type="text" id="dbSearch" placeholder="搜索数据库..." oninput="filterDatabases()">
    </div>
    <div class="db-list" id="dbList">
      <div class="empty"><div class="icon">🔌</div>请先配置连接</div>
    </div>
  </div>

  <div class="main">
    <div class="main-header">
      <div class="breadcrumb" id="breadcrumb"><span>🏠 首页</span></div>
      <div style="margin-left:auto;display:flex;gap:6px" id="mainActions"></div>
    </div>
    <div class="tabs" id="tabs" style="display:none">
      <div class="tab active" data-tab="browse" onclick="switchTab('browse')">📋 浏览</div>
      <div class="tab" data-tab="structure" onclick="switchTab('structure')">🔧 结构</div>
      <div class="tab" data-tab="sql" onclick="switchTab('sql')">⚡ SQL</div>
      <div class="tab" data-tab="operations" onclick="switchTab('operations')">⚙️ 操作</div>
    </div>
    <div class="content" id="content">
      <div class="empty"><div class="icon">👈</div>选择数据库开始</div>
    </div>
  </div>
</div>

<!-- 连接管理 Modal -->
<div class="modal-bg" id="connModal">
  <div class="modal" style="max-width:500px">
    <h3>⚙️ 数据库连接管理</h3>
    <div id="connList"></div>
    <hr style="border:none;border-top:1px solid var(--border);margin:16px 0">
    <h4 style="font-size:14px;margin-bottom:12px">➕ 添加新连接</h4>
    <div class="form-group"><label>连接名称</label><input type="text" id="connName" placeholder="例: 生产库"></div>
    <div class="form-row">
      <div class="form-group"><label>主机</label><input type="text" id="connHost" placeholder="127.0.0.1"></div>
      <div class="form-group" style="max-width:100px"><label>端口</label><input type="number" id="connPort" value="3306"></div>
    </div>
    <div class="form-row">
      <div class="form-group"><label>用户名</label><input type="text" id="connUser" placeholder="root"></div>
      <div class="form-group"><label>密码</label><input type="password" id="connPass"></div>
    </div>
    <div class="modal-actions">
      <button class="btn" onclick="testConnection()">🔌 测试</button>
      <button class="btn btn-primary" onclick="saveConnection()">💾 保存</button>
      <button class="btn" onclick="closeModal('connModal')">关闭</button>
    </div>
  </div>
</div>

<!-- 新增记录 Modal -->
<div class="modal-bg" id="insertModal">
  <div class="modal">
    <h3>➕ 新增记录</h3>
    <div id="insertForm"></div>
    <div class="modal-actions">
      <button class="btn btn-primary" onclick="doInsert()">💾 保存</button>
      <button class="btn" onclick="closeModal('insertModal')">取消</button>
    </div>
  </div>
</div>

<!-- 确认 Modal -->
<div class="modal-bg" id="confirmModal">
  <div class="modal" style="max-width:400px">
    <h3 id="confirmTitle">⚠️ 确认操作</h3>
    <p id="confirmMsg" style="color:var(--text2);margin-bottom:16px"></p>
    <div class="modal-actions">
      <button class="btn btn-danger" id="confirmBtn">确认执行</button>
      <button class="btn" onclick="closeModal('confirmModal')">取消</button>
    </div>
  </div>
</div>

<script>
const API = 'mysql.php';
const STORAGE_KEY = 'mysql_connections';
const STATE_KEY = 'mysql_state';

let connections = [];
let currentConn = null;
let currentDb = '';
let currentTable = '';
let currentTab = 'browse';
let databases = [];
let tableColumns = [];
let browseState = { page: 1, limit: 50, order: '', dir: 'ASC', search: '', searchCol: '' };

// ========== 连接管理 ==========
function loadConnections() {
  try {
    connections = JSON.parse(localStorage.getItem(STORAGE_KEY) || '[]');
  } catch(e) { connections = []; }
  renderConnSelect();
}

function saveConnections() {
  localStorage.setItem(STORAGE_KEY, JSON.stringify(connections));
  renderConnSelect();
}

function renderConnSelect() {
  const sel = document.getElementById('connSelect');
  if (connections.length === 0) {
    sel.innerHTML = '<option value="">-- 点击⚙️添加连接 --</option>';
    return;
  }
  let html = '<option value="">-- 选择连接 --</option>';
  html += connections.map((c, i) => 
    '<option value="' + i + '"' + (currentConn === i ? ' selected' : '') + '>' + escapeHtml(c.name) + ' (' + c.host + ')</option>'
  ).join('');
  sel.innerHTML = html;
}

function renderConnList() {
  const el = document.getElementById('connList');
  if (connections.length === 0) {
    el.innerHTML = '<div style="color:var(--text3);padding:10px 0">暂无保存的连接</div>';
    return;
  }
  el.innerHTML = connections.map((c, i) => 
    '<div style="display:flex;align-items:center;gap:8px;padding:8px;background:var(--bg3);border-radius:6px;margin-bottom:6px">' +
    '<span style="flex:1">' + escapeHtml(c.name) + ' <small style="color:var(--text3)">' + c.host + ':' + c.port + '</small></span>' +
    '<button class="btn btn-sm" onclick="editConnection(' + i + ')">✏️</button>' +
    '<button class="btn btn-sm btn-danger" onclick="deleteConnection(' + i + ')">🗑</button>' +
    '</div>'
  ).join('');
}

function openConnModal() {
  renderConnList();
  document.getElementById('connName').value = '';
  document.getElementById('connHost').value = '';
  document.getElementById('connPort').value = '3306';
  document.getElementById('connUser').value = '';
  document.getElementById('connPass').value = '';
  openModal('connModal');
}

function editConnection(i) {
  const c = connections[i];
  document.getElementById('connName').value = c.name;
  document.getElementById('connHost').value = c.host;
  document.getElementById('connPort').value = c.port;
  document.getElementById('connUser').value = c.user;
  document.getElementById('connPass').value = c.pass;
  deleteConnection(i, true);
}

function deleteConnection(i, silent) {
  if (!silent && !confirm('删除此连接？')) return;
  connections.splice(i, 1);
  saveConnections();
  renderConnList();
  if (currentConn === i) {
    currentConn = null;
    document.getElementById('dbList').innerHTML = '<div class="empty"><div class="icon">🔌</div>请选择连接</div>';
  }
}

async function testConnection() {
  const host = document.getElementById('connHost').value;
  const port = document.getElementById('connPort').value;
  const user = document.getElementById('connUser').value;
  const pass = document.getElementById('connPass').value;
  
  if (!host || !user) { toast('请填写主机和用户名', 'error'); return; }
  
  try {
    const r = await api('test_connection', { host, port, user, pass });
    toast('✅ 连接成功! MySQL ' + r.version, 'success');
  } catch(e) {
    toast('❌ ' + e.message, 'error');
  }
}

function saveConnection() {
  const name = document.getElementById('connName').value.trim() || '未命名';
  const host = document.getElementById('connHost').value.trim();
  const port = parseInt(document.getElementById('connPort').value) || 3306;
  const user = document.getElementById('connUser').value.trim();
  const pass = document.getElementById('connPass').value;
  
  if (!host || !user) { toast('请填写主机和用户名', 'error'); return; }
  
  connections.push({ name, host, port, user, pass });
  saveConnections();
  renderConnList();
  toast('✅ 已保存', 'success');
  
  document.getElementById('connName').value = '';
  document.getElementById('connHost').value = '';
  document.getElementById('connPort').value = '3306';
  document.getElementById('connUser').value = '';
  document.getElementById('connPass').value = '';
}

async function switchConnection(auto) {
  const sel = document.getElementById('connSelect');
  const i = parseInt(sel.value);
  if (isNaN(i) || !connections[i]) {
    if (!auto) toast('请先选择连接', 'error');
    return;
  }
  
  currentConn = i;
  if (!auto) {
    currentDb = '';
    currentTable = '';
  }
  saveState();
  
  document.getElementById('dbList').innerHTML = '<div class="loading"><div class="spinner"></div> 连接中...</div>';
  
  try {
    await loadDatabases();
    toast('✅ 已连接: ' + connections[i].name, 'success');
  } catch(e) {
    document.getElementById('dbList').innerHTML = '<div style="padding:16px;color:var(--red)">' + e.message + '</div>';
  }
}

// ========== 状态持久化 ==========
function saveState() {
  const state = { currentConn, currentDb, currentTable, browseState };
  localStorage.setItem(STATE_KEY, JSON.stringify(state));
}

function loadState() {
  try {
    const state = JSON.parse(localStorage.getItem(STATE_KEY) || '{}');
    if (state.currentConn !== undefined) currentConn = state.currentConn;
    if (state.currentDb) currentDb = state.currentDb;
    if (state.currentTable) currentTable = state.currentTable;
    if (state.browseState) browseState = { ...browseState, ...state.browseState };
  } catch(e) {}
}

// ========== API ==========
async function api(action, data = {}) {
  if (currentConn !== null && connections[currentConn]) {
    const c = connections[currentConn];
    data = { ...data, host: c.host, port: c.port, user: c.user, pass: c.pass };
  }
  data.action = action;
  
  const body = new URLSearchParams();
  for (const [k, v] of Object.entries(data)) {
    body.append(k, v);
  }
  
  const resp = await fetch(API, { method: 'POST', body });
  const text = await resp.text();
  let r;
  try {
    r = JSON.parse(text);
  } catch(e) {
    console.error('API error:', text.slice(0, 500));
    throw new Error('服务器返回错误');
  }
  if (!r.ok) throw new Error(r.error || '未知错误');
  return r;
}

// ========== 数据库列表 ==========
async function loadDatabases() {
  const el = document.getElementById('dbList');
  el.innerHTML = '<div class="loading"><div class="spinner"></div></div>';
  
  try {
    const r = await api('databases');
    databases = r.data;
    renderDatabases();
    
    // 恢复上次选择
    if (currentDb && databases.includes(currentDb)) {
      await selectDb(currentDb, true);
    }
  } catch(e) {
    el.innerHTML = '<div style="padding:16px;color:var(--red)">' + e.message + '</div>';
  }
}

function renderDatabases(filter = '') {
  const el = document.getElementById('dbList');
  const f = filter.toLowerCase();
  const filtered = f ? databases.filter(d => d.toLowerCase().includes(f)) : databases;
  
  el.innerHTML = filtered.map(db => 
    '<div class="db-item' + (db === currentDb ? ' active' : '') + '" onclick="selectDb(\'' + db + '\')" data-db="' + db + '">' +
    '<span>📁</span><span class="name">' + db + '</span></div>' +
    '<div class="table-list" id="tables-' + db + '"></div>'
  ).join('');
}

function filterDatabases() {
  renderDatabases(document.getElementById('dbSearch').value);
}

// ========== 选择数据库 ==========
async function selectDb(db, restore) {
  document.querySelectorAll('.db-item').forEach(el => el.classList.toggle('active', el.dataset.db === db));
  document.querySelectorAll('.table-list').forEach(el => el.classList.remove('open'));
  
  currentDb = db;
  currentTable = '';
  if (!restore) saveState();
  document.getElementById('tabs').style.display = 'none';
  updateBreadcrumb();
  
  const tableList = document.getElementById('tables-' + db);
  if (!tableList) return;
  tableList.innerHTML = '<div style="padding:6px 10px;font-size:11px;color:var(--text3)">加载中...</div>';
  tableList.classList.add('open');
  
  try {
    const r = await api('tables', { db });
    tableList.innerHTML = r.data.map(t => 
      '<div class="table-item" onclick="selectTable(\'' + db + '\',\'' + t.name + '\')" data-table="' + t.name + '">' +
      '<span>📄</span><span>' + t.name + '</span>' +
      '<span class="rows">' + formatNumber(t.rows) + '</span></div>'
    ).join('') || '<div style="padding:6px 10px;font-size:11px;color:var(--text3)">无表</div>';
    
    showDbInfo(db, r.data);
    
    // 恢复表选择
    if (restore && currentTable) {
      const hasTable = r.data.some(t => t.name === currentTable);
      if (hasTable) await selectTable(db, currentTable, true);
    }
  } catch(e) {
    tableList.innerHTML = '<div style="padding:6px 10px;color:var(--red)">' + e.message + '</div>';
  }
}

// ========== 选择表 ==========
async function selectTable(db, table, restore) {
  currentDb = db;
  currentTable = table;
  if (!restore) {
    browseState = { page: 1, limit: 50, order: '', dir: 'ASC', search: '', searchCol: '' };
  }
  saveState();
  
  document.querySelectorAll('.table-item').forEach(el => el.classList.toggle('active', el.dataset.table === table));
  document.getElementById('tabs').style.display = 'flex';
  updateBreadcrumb();
  updateMainActions();
  switchTab('browse');
}

// ========== Tabs ==========
function switchTab(tab) {
  currentTab = tab;
  document.querySelectorAll('.tab').forEach(el => el.classList.toggle('active', el.dataset.tab === tab));
  
  if (tab === 'browse') loadBrowse();
  else if (tab === 'structure') loadStructure();
  else if (tab === 'sql') showSqlEditor();
  else if (tab === 'operations') showOperations();
}

// ========== 浏览数据 ==========
async function loadBrowse() {
  const content = document.getElementById('content');
  content.innerHTML = '<div class="loading"><div class="spinner"></div></div>';
  
  try {
    const r = await api('browse', { db: currentDb, table: currentTable, ...browseState });
    tableColumns = r.cols;
    
    let html = '<div class="toolbar">' +
      '<select id="searchCol" onchange="browseState.searchCol=this.value"><option value="">全部字段</option>' +
      r.cols.map(c => '<option value="' + c + '"' + (browseState.searchCol === c ? ' selected' : '') + '>' + c + '</option>').join('') +
      '</select>' +
      '<input type="text" id="searchInput" placeholder="搜索..." value="' + escapeAttr(browseState.search) + '" onkeyup="if(event.key===\'Enter\')doSearch()">' +
      '<button class="btn" onclick="doSearch()">🔍</button>' +
      '<button class="btn" onclick="clearSearch()">✖</button>' +
      '<div style="flex:1"></div>' +
      '<button class="btn btn-success" onclick="openInsertModal()">➕ 新增</button>' +
      '<button class="btn btn-danger" onclick="deleteSelected()">🗑 删除选中</button>' +
      '</div>';
    
    html += '<div style="margin-bottom:8px;display:flex;align-items:center;gap:10px">' +
      '<span class="badge badge-info">共 ' + formatNumber(r.total) + ' 行</span>' +
      '<span class="badge badge-time">主键: ' + (r.pk || '无') + '</span>' +
      '</div>';
    
    if (r.rows.length === 0) {
      html += '<div class="empty"><div class="icon">📭</div>无数据</div>';
    } else {
      html += '<div class="data-wrap" style="max-height:calc(100vh - 320px);overflow:auto"><table class="data-table"><thead><tr>' +
        '<th class="chk"><input type="checkbox" onchange="toggleAll(this)"></th>';
      
      r.cols.forEach(c => {
        const sorted = browseState.order === c;
        const arrow = sorted ? (browseState.dir === 'ASC' ? ' ↑' : ' ↓') : '';
        html += '<th onclick="sortBy(\'' + c + '\')">' + c + arrow + '</th>';
      });
      html += '</tr></thead><tbody>';
      
      r.rows.forEach(row => {
        const pkVal = r.pk ? escapeAttr(row[r.pk]) : '';
        html += '<tr>';
        html += '<td class="chk"><input type="checkbox" data-pk="' + pkVal + '"></td>';
        r.cols.forEach(c => {
          const v = row[c];
          const isEditable = r.pk && c !== r.pk;
          const editAttr = isEditable ? ' ondblclick="editCell(this,\'' + r.pk + '\',\'' + pkVal + '\',\'' + c + '\')"' : '';
          if (v === null) {
            html += '<td class="null' + (isEditable ? ' editable' : '') + '"' + editAttr + '>NULL</td>';
          } else {
            html += '<td class="' + (isEditable ? 'editable' : '') + '" title="' + escapeAttr(String(v)) + '"' + editAttr + '>' + escapeHtml(String(v).slice(0, 80)) + '</td>';
          }
        });
        html += '</tr>';
      });
      html += '</tbody></table></div>';
      
      // 分页
      const disabledPrev = r.page <= 1 ? ' disabled' : '';
      const disabledNext = r.page >= r.pages ? ' disabled' : '';
      html += '<div class="pagination">' +
        '<span class="info">第 ' + r.page + '/' + r.pages + ' 页</span>' +
        '<button' + disabledPrev + ' onclick="goPage(1)">⏮</button>' +
        '<button' + disabledPrev + ' onclick="goPage(' + (r.page-1) + ')">◀</button>' +
        '<button' + disabledNext + ' onclick="goPage(' + (r.page+1) + ')">▶</button>' +
        '<button' + disabledNext + ' onclick="goPage(' + r.pages + ')">⏭</button>' +
        '<select onchange="changeLimit(this.value)">' +
        [25,50,100,200].map(n => '<option value="' + n + '"' + (browseState.limit === n ? ' selected' : '') + '>' + n + '</option>').join('') +
        '</select></div>';
    }
    
    content.innerHTML = html;
  } catch(e) {
    content.innerHTML = '<div style="padding:20px;color:var(--red)">' + e.message + '</div>';
  }
}

function doSearch() {
  browseState.search = document.getElementById('searchInput').value;
  browseState.searchCol = document.getElementById('searchCol').value;
  browseState.page = 1;
  saveState();
  loadBrowse();
}

function clearSearch() {
  browseState.search = '';
  browseState.searchCol = '';
  browseState.page = 1;
  saveState();
  loadBrowse();
}

function sortBy(col) {
  if (browseState.order === col) {
    browseState.dir = browseState.dir === 'ASC' ? 'DESC' : 'ASC';
  } else {
    browseState.order = col;
    browseState.dir = 'ASC';
  }
  saveState();
  loadBrowse();
}

function goPage(p) {
  browseState.page = p;
  saveState();
  loadBrowse();
}

function changeLimit(n) {
  browseState.limit = parseInt(n);
  browseState.page = 1;
  saveState();
  loadBrowse();
}

function toggleAll(cb) {
  document.querySelectorAll('.data-table tbody input[type=checkbox]').forEach(el => el.checked = cb.checked);
}

function getSelectedIds() {
  const ids = [];
  document.querySelectorAll('.data-table tbody input[type=checkbox]:checked').forEach(el => {
    ids.push(el.dataset.pk);
  });
  return ids;
}

async function deleteSelected() {
  const ids = getSelectedIds();
  if (ids.length === 0) { toast('请先选择记录', 'error'); return; }
  if (!confirm('确定删除 ' + ids.length + ' 条记录？')) return;
  
  try {
    const r = await api('delete_rows', { db: currentDb, table: currentTable, pk: tableColumns[0], ids: JSON.stringify(ids) });
    toast('🗑 已删除 ' + r.affected + ' 条', 'success');
    loadBrowse();
  } catch(e) {
    toast('❌ ' + e.message, 'error');
  }
}

// ========== 编辑单元格 ==========
function editCell(td, pk, pkVal, col) {
  if (td.querySelector('input')) return;
  const oldVal = td.classList.contains('null') ? '' : td.textContent;
  const input = document.createElement('input');
  input.type = 'text';
  input.value = oldVal;
  input.style.cssText = 'width:100%;padding:4px;border:1px solid var(--blue);border-radius:4px;background:var(--bg);color:var(--text)';
  input.onblur = () => saveCell(td, pk, pkVal, col, input.value, oldVal);
  input.onkeyup = (e) => {
    if (e.key === 'Enter') input.blur();
    if (e.key === 'Escape') { td.textContent = oldVal || 'NULL'; if (!oldVal) td.classList.add('null'); }
  };
  td.textContent = '';
  td.appendChild(input);
  input.focus();
  input.select();
}

async function saveCell(td, pk, pkVal, col, newVal, oldVal) {
  if (newVal === oldVal) {
    td.textContent = oldVal || 'NULL';
    if (!oldVal) td.classList.add('null');
    return;
  }
  
  td.innerHTML = '<div class="spinner" style="width:14px;height:14px;border-width:2px"></div>';
  
  try {
    await api('update_cell', { db: currentDb, table: currentTable, pk, pk_val: pkVal, col, val: newVal });
    toast('✅ 已保存', 'success');
    loadBrowse();
  } catch(e) {
    toast('❌ ' + e.message, 'error');
    td.textContent = oldVal || 'NULL';
    if (!oldVal) td.classList.add('null');
  }
}

// ========== 新增记录 ==========
function openInsertModal() {
  const form = document.getElementById('insertForm');
  form.innerHTML = tableColumns.map(c => 
    '<div class="form-group"><label>' + c + '</label><input type="text" data-col="' + c + '"></div>'
  ).join('');
  openModal('insertModal');
}

async function doInsert() {
  const data = {};
  document.querySelectorAll('#insertForm input').forEach(el => {
    if (el.value) data[el.dataset.col] = el.value;
  });
  
  if (Object.keys(data).length === 0) { toast('请填写数据', 'error'); return; }
  
  try {
    const r = await api('insert_row', { db: currentDb, table: currentTable, data: JSON.stringify(data) });
    toast('✅ 已新增 ID:' + r.id, 'success');
    closeModal('insertModal');
    loadBrowse();
  } catch(e) {
    toast('❌ ' + e.message, 'error');
  }
}

// ========== 表结构 ==========
async function loadStructure() {
  const content = document.getElementById('content');
  content.innerHTML = '<div class="loading"><div class="spinner"></div></div>';
  
  try {
    const r = await api('structure', { db: currentDb, table: currentTable });
    
    let html = '<div class="card"><h4>📋 字段结构</h4>' +
      '<div class="data-wrap"><table class="struct-table"><thead><tr>' +
      '<th>字段</th><th>类型</th><th>NULL</th><th>键</th><th>默认值</th><th>备注</th>' +
      '</tr></thead><tbody>';
    
    r.columns.forEach(c => {
      html += '<tr><td><strong>' + c.Field + '</strong></td>' +
        '<td class="type">' + c.Type + '</td>' +
        '<td>' + c.Null + '</td>' +
        '<td style="color:var(--yellow)">' + (c.Key || '-') + '</td>' +
        '<td>' + (c.Default ?? '<i>NULL</i>') + '</td>' +
        '<td>' + (c.Comment || '-') + '</td></tr>';
    });
    html += '</tbody></table></div></div>';
    
    // 索引
    if (r.indexes.length > 0) {
      const indexMap = {};
      r.indexes.forEach(idx => {
        if (!indexMap[idx.Key_name]) indexMap[idx.Key_name] = { cols: [], unique: !idx.Non_unique };
        indexMap[idx.Key_name].cols.push(idx.Column_name);
      });
      
      html += '<div class="card"><h4>🔑 索引</h4>' +
        '<div class="data-wrap"><table class="struct-table"><thead><tr><th>索引名</th><th>字段</th><th>唯一</th></tr></thead><tbody>';
      Object.entries(indexMap).forEach(([name, info]) => {
        html += '<tr><td><strong>' + name + '</strong></td><td>' + info.cols.join(', ') + '</td><td>' + (info.unique ? '是' : '否') + '</td></tr>';
      });
      html += '</tbody></table></div></div>';
    }
    
    // 建表语句
    html += '<div class="card"><h4>📝 建表语句</h4><pre class="create-sql">' + escapeHtml(r.create) + '</pre></div>';
    
    content.innerHTML = html;
  } catch(e) {
    content.innerHTML = '<div style="color:var(--red);padding:20px">' + e.message + '</div>';
  }
}

// ========== SQL 编辑器 ==========
function showSqlEditor() {
  const savedSql = localStorage.getItem('mysql_last_sql_' + currentDb + '_' + currentTable) || 
    'SELECT * FROM `' + currentTable + '` LIMIT 100';
  
  const content = document.getElementById('content');
  content.innerHTML = '<div class="sql-editor">' +
    '<textarea id="sqlInput" placeholder="输入 SQL...">' + escapeHtml(savedSql) + '</textarea>' +
    '<div class="sql-actions">' +
    '<span class="sql-hint">💡 Ctrl+Enter 执行 | 支持 DDL（需确认）</span>' +
    '<button class="btn btn-primary" onclick="runSql()">▶ 执行</button>' +
    '</div></div>' +
    '<div id="sqlResult" style="margin-top:14px"></div>';
  
  document.getElementById('sqlInput').addEventListener('keydown', e => {
    if (e.ctrlKey && e.key === 'Enter') runSql();
  });
}

async function runSql(allowDDL) {
  const sql = document.getElementById('sqlInput').value.trim();
  if (!sql) return;
  
  // 保存 SQL
  localStorage.setItem('mysql_last_sql_' + currentDb + '_' + currentTable, sql);
  
  const result = document.getElementById('sqlResult');
  result.innerHTML = '<div class="loading"><div class="spinner"></div></div>';
  
  try {
    const r = await api('query', { db: currentDb, sql, allowDDL: allowDDL ? '1' : '' });
    
    let html = '<div style="margin-bottom:10px">';
    if (r.type === 'select') {
      html += '<span class="badge badge-ok">✅ ' + r.count + ' 行</span> ';
      html += '<span class="badge badge-time">⏱ ' + r.ms + 'ms</span></div>';
      
      if (r.rows.length === 0) {
        html += '<div style="color:var(--text3)">无结果</div>';
      } else {
        html += '<div class="data-wrap" style="max-height:400px;overflow:auto"><table class="data-table"><thead><tr>';
        r.cols.forEach(c => html += '<th>' + c + '</th>');
        html += '</tr></thead><tbody>';
        r.rows.forEach(row => {
          html += '<tr>';
          r.cols.forEach(c => {
            const v = row[c];
            html += v === null ? '<td class="null">NULL</td>' : '<td title="' + escapeAttr(String(v)) + '">' + escapeHtml(String(v).slice(0,100)) + '</td>';
          });
          html += '</tr>';
        });
        html += '</tbody></table></div>';
      }
    } else {
      html += '<span class="badge badge-ok">✅ 影响 ' + r.affected + ' 行</span> ';
      html += '<span class="badge badge-time">⏱ ' + r.ms + 'ms</span></div>';
    }
    
    result.innerHTML = html;
  } catch(e) {
    if (e.message.includes('需要确认') || e.message.includes('needConfirm')) {
      showConfirm('⚠️ 危险操作', '此操作可能造成数据丢失，确定执行？\n\nSQL: ' + sql.slice(0, 100), () => runSql(true));
      result.innerHTML = '';
    } else {
      result.innerHTML = '<div class="badge badge-danger" style="background:var(--red-bg);color:var(--red);padding:10px 14px;border-radius:8px">❌ ' + e.message + '</div>';
    }
  }
}

// ========== 表操作 ==========
function showOperations() {
  const content = document.getElementById('content');
  content.innerHTML = '<div class="card"><h4>⚙️ 表操作</h4>' +
    '<div style="display:flex;gap:8px;flex-wrap:wrap">' +
    '<button class="btn" onclick="tableOp(\'OPTIMIZE\')">🔧 优化表</button>' +
    '<button class="btn" onclick="tableOp(\'REPAIR\')">🔨 修复表</button>' +
    '<button class="btn" onclick="tableOp(\'ANALYZE\')">📊 分析表</button>' +
    '<button class="btn" onclick="tableOp(\'CHECK\')">✅ 检查表</button>' +
    '</div></div>' +
    '<div class="card"><h4>⚠️ 危险操作</h4>' +
    '<div style="display:flex;gap:8px;flex-wrap:wrap">' +
    '<button class="btn btn-warning" onclick="truncateTable()">🗑 清空表</button>' +
    '<button class="btn btn-danger" onclick="dropTable()">💀 删除表</button>' +
    '</div></div>' +
    '<div class="card"><h4>📤 导出</h4>' +
    '<div style="display:flex;gap:8px;flex-wrap:wrap">' +
    '<button class="btn" onclick="exportTable(\'sql\')">💾 SQL</button>' +
    '<button class="btn" onclick="exportTable(\'csv\')">📊 CSV</button>' +
    '<button class="btn" onclick="exportTable(\'json\')">📋 JSON</button>' +
    '</div></div>' +
    '<div id="opResult" style="margin-top:14px"></div>';
}

async function tableOp(op) {
  try {
    const r = await api('table_op', { db: currentDb, table: currentTable, op });
    const msg = r.result.map(row => Object.values(row).join(': ')).join('\n');
    document.getElementById('opResult').innerHTML = '<pre style="background:var(--bg3);padding:12px;border-radius:6px;font-size:12px">' + escapeHtml(msg) + '</pre>';
    toast('✅ ' + op + ' 完成', 'success');
  } catch(e) {
    toast('❌ ' + e.message, 'error');
  }
}

function truncateTable() {
  showConfirm('⚠️ 清空表', '这将删除 ' + currentTable + ' 中的所有数据！\n\n确定继续？', async () => {
    try {
      await api('truncate', { db: currentDb, table: currentTable });
      toast('🗑 已清空', 'success');
      loadBrowse();
    } catch(e) {
      toast('❌ ' + e.message, 'error');
    }
  });
}

function dropTable() {
  showConfirm('💀 删除表', '这将永久删除表 ' + currentTable + '！\n\n确定继续？', async () => {
    try {
      await api('drop_table', { db: currentDb, table: currentTable });
      toast('💀 已删除', 'success');
      currentTable = '';
      await selectDb(currentDb);
    } catch(e) {
      toast('❌ ' + e.message, 'error');
    }
  });
}

async function exportTable(format) {
  try {
    const r = await api('export', { db: currentDb, table: currentTable, format });
    downloadFile(r.data, r.filename);
    toast('📤 已导出', 'success');
  } catch(e) {
    toast('❌ ' + e.message, 'error');
  }
}

function downloadFile(content, filename) {
  const blob = new Blob([content], { type: 'text/plain;charset=utf-8' });
  const url = URL.createObjectURL(blob);
  const a = document.createElement('a');
  a.href = url;
  a.download = filename;
  a.click();
  URL.revokeObjectURL(url);
}

// ========== UI ==========
function showDbInfo(db, tables) {
  const totalRows = tables.reduce((s, t) => s + t.rows, 0);
  const totalSize = tables.reduce((s, t) => s + t.size, 0);
  
  let html = '<div class="card"><h4>📁 数据库: ' + db + '</h4>' +
    '<div style="display:flex;gap:20px;flex-wrap:wrap">' +
    '<div><span style="color:var(--text3)">表数:</span> <strong>' + tables.length + '</strong></div>' +
    '<div><span style="color:var(--text3)">总行数:</span> <strong>' + formatNumber(totalRows) + '</strong></div>' +
    '<div><span style="color:var(--text3)">总大小:</span> <strong>' + formatSize(totalSize * 1024) + '</strong></div>' +
    '</div></div>';
  
  html += '<div class="card"><h4>📋 表列表</h4><div class="data-wrap"><table class="data-table">' +
    '<thead><tr><th>表名</th><th>引擎</th><th>行数</th><th>大小</th><th>备注</th></tr></thead><tbody>';
  tables.forEach(t => {
    html += '<tr style="cursor:pointer" onclick="selectTable(\'' + db + '\',\'' + t.name + '\')">' +
      '<td><strong>' + t.name + '</strong></td><td>' + (t.engine || '-') + '</td>' +
      '<td>' + formatNumber(t.rows) + '</td><td>' + formatSize(t.size * 1024) + '</td>' +
      '<td>' + (t.comment || '-') + '</td></tr>';
  });
  html += '</tbody></table></div></div>';
  
  document.getElementById('content').innerHTML = html;
}

function updateBreadcrumb() {
  let html = '<span style="cursor:pointer" onclick="showHome()">🏠</span>';
  if (currentDb) html += ' / <span style="cursor:pointer" onclick="selectDb(\'' + currentDb + '\')">' + currentDb + '</span>';
  if (currentTable) html += ' / <span class="current">' + currentTable + '</span>';
  document.getElementById('breadcrumb').innerHTML = html;
}

function updateMainActions() {
  document.getElementById('mainActions').innerHTML = 
    '<button class="btn btn-sm" onclick="quickCount()">📊 计数</button>' +
    '<button class="btn btn-sm" onclick="loadBrowse()">🔄 刷新</button>';
}

async function quickCount() {
  try {
    const r = await api('query', { db: currentDb, sql: 'SELECT COUNT(*) as cnt FROM `' + currentTable + '`' });
    if (r.rows && r.rows[0]) toast('📊 共 ' + r.rows[0].cnt + ' 条', 'info');
  } catch(e) { toast('❌ ' + e.message, 'error'); }
}

function showHome() {
  currentTable = '';
  document.getElementById('tabs').style.display = 'none';
  document.getElementById('content').innerHTML = '<div class="empty"><div class="icon">👈</div>选择数据库开始</div>';
  updateBreadcrumb();
}

function openModal(id) { document.getElementById(id).classList.add('open'); }
function closeModal(id) { document.getElementById(id).classList.remove('open'); }

function showConfirm(title, msg, onConfirm) {
  document.getElementById('confirmTitle').textContent = title;
  document.getElementById('confirmMsg').textContent = msg;
  document.getElementById('confirmBtn').onclick = () => { closeModal('confirmModal'); onConfirm(); };
  openModal('confirmModal');
}

function toast(msg, type) {
  const el = document.createElement('div');
  el.className = 'toast toast-' + type;
  el.textContent = msg;
  document.body.appendChild(el);
  setTimeout(() => el.remove(), 3000);
}

function toggleTheme() {
  document.body.classList.toggle('light');
  document.getElementById('themeBtn').textContent = document.body.classList.contains('light') ? '☀️' : '🌙';
  localStorage.setItem('mysql_theme', document.body.classList.contains('light') ? 'light' : 'dark');
}

// ========== Utils ==========
function escapeHtml(s) { return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;'); }
function escapeAttr(s) { return String(s).replace(/"/g,'&quot;').replace(/'/g,'&#39;'); }
function formatNumber(n) { return n >= 1000000 ? (n/1000000).toFixed(1)+'M' : n >= 1000 ? (n/1000).toFixed(1)+'K' : n; }
function formatSize(b) {
  if (b < 1024) return b + ' B';
  if (b < 1048576) return (b/1024).toFixed(1) + ' KB';
  if (b < 1073741824) return (b/1048576).toFixed(1) + ' MB';
  return (b/1073741824).toFixed(2) + ' GB';
}

// ========== Init ==========
if (localStorage.getItem('mysql_theme') === 'light') {
  document.body.classList.add('light');
  document.getElementById('themeBtn').textContent = '☀️';
}

loadConnections();
loadState();

if (currentConn !== null && connections[currentConn]) {
  document.getElementById('connSelect').value = currentConn;
  switchConnection(true); // 自动连接
}
</script>
</body>
</html>
