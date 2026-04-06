<?php
/**
 * 现货深度铺单配置管理 - spot_market_making_list / spot_market_making_box
 */
require_once __DIR__ . '/acl_check.php';
session_start();
$aclPerm = checkIpPermission();

// 代理 depth 接口（避免浏览器跨域）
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

/*
 * price_float 等若用 MySQL FLOAT/DOUBLE，写入即丢精度。请使用 VARCHAR(足够长) 或 DECIMAL(38,18)。
 * 例：ALTER TABLE spot_market_making_box MODIFY price_float VARCHAR(128) NOT NULL DEFAULT '';
 */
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

// ===================== API =====================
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
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>现货深度铺单配置</title>
<style>
:root{
  --bg:#e2e8f0;--bg2:#ffffff;--bg3:#f8fafc;--bg4:#f1f5f9;
  --text:#0f172a;--text2:#475569;--text3:#64748b;
  --border:#cbd5e1;--border2:#e2e8f0;
  --blue:#2563eb;--green:#059669;--yellow:#b45309;--red:#dc2626;--purple:#7c3aed;
  --green-bg:#d1fae5;--yellow-bg:#fef3c7;--red-bg:#fee2e2;--blue-bg:#dbeafe;
  --card-shadow:0 1px 3px rgba(15,23,42,.06),0 4px 14px rgba(15,23,42,.04);
}
*{box-sizing:border-box;margin:0;padding:0}
html,body{
  background:linear-gradient(165deg,#dbeafe 0%,#e0e7ef 22%,#eef2f7 55%,#e8edf4 100%);
  color:var(--text);
  font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',system-ui,sans-serif;
  font-size:13px;
  min-height:100vh
}

/* 顶部导航 */
.tab-nav{background:rgba(255,255,255,.92);backdrop-filter:blur(10px);border-bottom:1px solid var(--border);display:flex;overflow-x:auto;scrollbar-width:none;position:sticky;top:0;z-index:100;box-shadow:0 1px 0 rgba(255,255,255,.8) inset}
.tab-nav::-webkit-scrollbar{display:none}
.tab-nav a{flex-shrink:0;padding:14px 20px;font-size:14px;font-weight:600;color:var(--text2);text-decoration:none;border-bottom:2px solid transparent;transition:.15s;white-space:nowrap}
.tab-nav a.active{color:var(--blue);border-color:var(--blue)}
.tab-nav a:hover{color:var(--text)}

.page{max-width:1400px;margin:0 auto;padding:12px 12px 48px}

/* 主布局：左侧列表 + 右侧详情 */
.main-layout{display:flex;gap:16px;min-height:calc(100vh - 120px)}

/* 左侧策略列表 */
.sidebar{width:260px;flex-shrink:0;display:flex;flex-direction:column;background:var(--bg2);border:1px solid var(--border);border-radius:14px;overflow:hidden;box-shadow:var(--card-shadow)}
.sidebar-header{padding:12px;border-bottom:1px solid var(--border2)}
.sidebar-search{width:100%;background:var(--bg3);border:1px solid var(--border);border-radius:8px;padding:8px 10px;color:var(--text);font-size:12px;outline:none}
.sidebar-search:focus{border-color:var(--blue)}
.sidebar-search::placeholder{color:var(--text3)}
.sidebar-filters{display:flex;gap:4px;margin-top:8px}
.sf-btn{flex:1;padding:5px 0;border-radius:6px;font-size:11px;font-weight:600;text-align:center;cursor:pointer;border:1px solid var(--border);background:var(--bg4);color:var(--text3);transition:.15s}
.sf-btn:hover{color:var(--text)}
.sf-btn.active{border-color:var(--blue);color:var(--blue);background:var(--blue-bg)}
.sf-btn.sf-on.active{border-color:var(--green);color:var(--green);background:var(--green-bg)}
.sf-btn.sf-off.active{border-color:var(--red);color:var(--red);background:var(--red-bg)}
.sidebar-count{font-size:10px;color:var(--text3);padding:6px 12px;border-bottom:1px solid var(--border2)}

.sidebar-list{flex:1;overflow-y:auto;scrollbar-width:thin;scrollbar-color:var(--bg4) transparent}
.sidebar-list::-webkit-scrollbar{width:4px}
.sidebar-list::-webkit-scrollbar-thumb{background:var(--bg4);border-radius:2px}

.pid-item{display:flex;align-items:center;gap:8px;padding:10px 12px;cursor:pointer;border-bottom:1px solid var(--border2);transition:.1s;font-size:12px}
.pid-item:hover{background:var(--bg4)}
.pid-item.active{background:var(--blue-bg);border-left:3px solid var(--blue)}
.pid-item.off{opacity:.5}
.pid-item .dot{width:7px;height:7px;border-radius:50%;flex-shrink:0}
.pid-item .dot.on{background:var(--green)}
.pid-item .dot.off{background:var(--red)}
.pid-item .item-info{flex:1;min-width:0}
.pid-item .item-sym{font-weight:700;color:var(--text);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.pid-item .item-meta{font-size:10px;color:var(--text3);margin-top:1px}
.pid-item .item-pid{font-size:10px;color:var(--text3);flex-shrink:0}

/* 右侧详情 */
.detail-pane{flex:1;min-width:0}

/* 工具栏 */
.toolbar{display:flex;align-items:center;gap:8px;margin-bottom:8px;flex-wrap:wrap}
.toolbar-title{font-size:14px;font-weight:700;color:var(--text);flex:1}
.btn{padding:5px 12px;border-radius:6px;border:none;cursor:pointer;font-size:12px;font-weight:600;transition:.15s}
.btn-primary{background:var(--blue);color:#fff}.btn-primary:hover{background:#1d4ed8}
.btn-ghost{background:var(--bg2);border:1px solid var(--border);color:var(--text2)}.btn-ghost:hover{color:var(--text);background:var(--bg3)}

/* 移动端：侧栏变顶部 */
@media(max-width:768px){
  .main-layout{flex-direction:column}
  .sidebar{width:100%;max-height:200px}
  .sidebar-list{max-height:120px}
}

/* 策略信息头 */
.info-bar{background:var(--bg2);border:1px solid var(--border);border-radius:10px;padding:8px 12px;margin-bottom:8px;display:flex;align-items:center;gap:8px;flex-wrap:wrap;box-shadow:var(--card-shadow)}
.info-sym{font-size:16px;font-weight:800;color:var(--text)}
.info-sid{font-size:10px;color:var(--text3)}
.info-tag{padding:2px 8px;border-radius:5px;font-size:10px;font-weight:700}
.info-tag-on{background:var(--green-bg);color:var(--green)}
.info-tag-off{background:var(--red-bg);color:var(--red)}
.info-tag-hedge{background:var(--blue-bg);color:var(--blue)}
.info-tag-self{background:#ede9fe;color:var(--purple)}
.info-spacer{flex:1}
.info-switch{display:flex;align-items:center;gap:6px;font-size:12px;color:var(--text2)}

/* 策略参数（仪表盘式：徽章 + 快切 + 统一编辑） */
.params-card{background:var(--bg2);border:1px solid var(--border);border-radius:10px;margin-bottom:8px;overflow:hidden;box-shadow:var(--card-shadow)}
.params-toolbar{display:flex;flex-wrap:wrap;align-items:flex-start;justify-content:space-between;gap:8px 12px;padding:8px 10px;border-bottom:1px solid var(--border2);background:linear-gradient(180deg,#f8fafc,var(--bg2))}
.params-brand{flex:1;min-width:200px}
.params-title{display:block;font-size:11px;font-weight:800;color:var(--text);letter-spacing:.02em;margin-bottom:5px}
.metric-row{display:flex;flex-wrap:wrap;gap:5px}
.metric-badge{display:inline-flex;align-items:center;gap:5px;background:linear-gradient(180deg,#eff6ff,#e0f2fe);border:1px solid #bae6fd;border-radius:6px;padding:3px 8px;font-size:10px;box-shadow:0 1px 2px rgba(14,165,233,.08)}
.metric-badge .mb-k{color:#0369a1;font-weight:700;font-size:8px;letter-spacing:.05em;text-transform:uppercase}
.metric-badge .mb-v{color:#0c4a6e;font-weight:700;font-variant-numeric:tabular-nums;max-width:120px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;font-size:10px}
.params-quick-actions{display:flex;flex-wrap:wrap;align-items:center;gap:8px}
.quick-tog{display:inline-flex;align-items:center;gap:5px;background:var(--bg3);padding:4px 10px;border-radius:8px;border:1px solid var(--border2)}
.quick-lbl{font-size:10px;color:var(--text2);font-weight:700;white-space:nowrap}
.btn-pill{border-radius:999px;padding:5px 12px;font-size:11px;font-weight:700}
.params-foot{font-size:9px;color:var(--text3);padding:6px 10px 8px;margin:0;line-height:1.35;background:#f8fafc;border-top:1px solid var(--border2)}

/* Box 表格：紧凑行高与字号，减少一屏内滚动 */
.box-card{background:var(--bg2);border:1px solid var(--border);border-radius:10px;overflow:hidden;box-shadow:var(--card-shadow);margin-bottom:8px}
.box-title{font-size:10px;font-weight:800;color:var(--text);letter-spacing:.03em;text-transform:uppercase;padding:5px 10px 4px;display:flex;align-items:center;gap:6px;flex-wrap:wrap;border-bottom:1px solid var(--border2);background:linear-gradient(180deg,#f8fafc,var(--bg2))}
.box-toolbar{display:flex;align-items:center;flex-wrap:wrap;gap:6px;padding:4px 10px 5px;border-bottom:1px solid var(--border2);background:var(--bg2)}
.box-toolbar-hint{font-size:9px;color:var(--text3);margin-left:auto;line-height:1.2}
.box-count{padding:1px 6px;border-radius:8px;font-size:9px;font-weight:700}
.box-count-sell{background:var(--red-bg);color:var(--red)}
.box-count-buy{background:var(--green-bg);color:var(--green)}

.box-tbl{width:100%;border-collapse:collapse;font-size:10px;line-height:1.25}
.box-tbl thead th{padding:3px 5px;text-align:left;font-size:8px;font-weight:800;letter-spacing:.02em;text-transform:uppercase;color:var(--text3);background:transparent;border-bottom:1px solid var(--border2);white-space:nowrap}
.box-tbl tbody tr{transition:background .12s}
.box-tbl tbody tr:hover{background:#f8fafc}
.box-tbl tbody td{padding:3px 5px;font-variant-numeric:tabular-nums;border-bottom:1px solid #f1f5f9;vertical-align:middle}
.box-tbl tbody tr:last-child td{border-bottom:none}
.box-tbl .sw{width:30px;height:17px}
.box-tbl .sw .sl:before{width:13px;height:13px}
.box-tbl .sw input:checked+.sl:before{transform:translateX(13px)}
.dir-buy{color:var(--green);font-weight:700;font-size:10px}
.dir-sell{color:var(--red);font-weight:700;font-size:10px}
.editable{cursor:pointer;border-bottom:1px dashed var(--border);padding-bottom:0;display:inline;font-size:10px}
.editable:hover{color:var(--blue);border-color:var(--blue)}
.box-tbl .btn-icon{padding:2px 5px;font-size:9px;border-radius:4px}

/* 开关 */
.sw{position:relative;width:36px;height:20px;display:inline-block;vertical-align:middle;cursor:pointer}
.sw input{opacity:0;width:0;height:0}
.sw .sl{position:absolute;inset:0;background:var(--border);border-radius:10px;transition:.3s}
.sw .sl:before{content:'';position:absolute;width:16px;height:16px;left:2px;top:2px;background:#fff;border-radius:50%;transition:.3s;box-shadow:0 1px 2px rgba(0,0,0,.12)}
.sw input:checked+.sl{background:var(--green)}
.sw input:checked+.sl:before{transform:translateX(16px)}

/* 编辑弹窗 */
.edit-mask{display:none;position:fixed;inset:0;background:rgba(15,23,42,.35);z-index:500;align-items:center;justify-content:center}
.edit-mask.open{display:flex}
.edit-box{background:var(--bg2);border:1px solid var(--border);border-radius:14px;padding:20px;width:380px;max-width:90vw;box-shadow:0 20px 50px rgba(15,23,42,.12)}
.edit-box h3{font-size:15px;font-weight:700;color:var(--text);margin-bottom:14px}
.edit-box label{display:block;font-size:11px;color:var(--text3);font-weight:600;letter-spacing:.3px;margin-bottom:4px}
.edit-box input,.edit-box textarea{width:100%;background:var(--bg3);border:1px solid var(--border);border-radius:8px;padding:8px 12px;color:var(--text);font-size:13px;margin-bottom:12px;outline:none;font-family:ui-monospace,monospace}
.edit-box textarea{min-height:140px;resize:vertical;display:none}
.edit-box textarea.show{display:block}
.edit-box input.hide{display:none}
.edit-box input:focus,.edit-box textarea:focus{border-color:var(--blue)}
.edit-btns{display:flex;gap:8px;justify-content:flex-end;margin-top:4px}

/* 表单弹窗（策略 / Box 整表编辑） */
.form-mask{display:none;position:fixed;inset:0;background:rgba(15,23,42,.35);z-index:520;align-items:center;justify-content:center;padding:16px;overflow-y:auto}
.form-mask.open{display:flex}
.form-panel{background:var(--bg2);border:1px solid var(--border);border-radius:14px;padding:18px 20px;width:100%;max-width:560px;max-height:90vh;overflow-y:auto;box-shadow:0 24px 64px rgba(15,23,42,.12)}
.form-panel h3{margin:0 0 14px;font-size:16px;font-weight:700;color:var(--text)}
.form-panel .form-hint{font-size:11px;color:var(--text3);margin-bottom:12px;line-height:1.5}
.form-grid{display:flex;flex-direction:column;gap:10px}
.form-row label{display:block;font-size:11px;color:var(--text3);font-weight:600;margin-bottom:3px}
.form-row input,.form-row select,.form-row textarea{width:100%;background:var(--bg3);border:1px solid var(--border);border-radius:8px;padding:7px 10px;color:var(--text);font-size:13px;outline:none;font-family:inherit}
.form-row textarea{min-height:72px;resize:vertical;font-family:ui-monospace,monospace;font-size:12px}
.form-row-range .range-pair{display:flex;align-items:center;gap:8px;width:100%}
.form-row-range .range-pair input{flex:1;min-width:0;font-variant-numeric:tabular-nums}
.form-row-range .range-sep{color:var(--text3);font-weight:800;flex-shrink:0;font-size:14px}
.form-range-foot{font-size:11px;color:var(--blue);margin:8px 0 0;font-weight:600;line-height:1.45}
.form-actions{display:flex;gap:8px;justify-content:flex-end;margin-top:16px;padding-top:12px;border-top:1px solid var(--border2)}
.card-actions{display:flex;align-items:center;gap:8px;margin-left:auto}
.btn-sm{padding:5px 12px;font-size:11px;border-radius:6px}
.btn-icon{background:transparent;border:1px solid var(--border);color:var(--text2);padding:4px 8px;border-radius:6px;cursor:pointer;font-size:12px}
.btn-icon:hover{color:var(--blue);border-color:var(--blue)}

/* 对标价 + 深度 */
.market-card{background:var(--bg2);border:1px solid var(--border);border-radius:10px;margin-bottom:8px;overflow:hidden;box-shadow:var(--card-shadow)}
.market-head{display:flex;align-items:center;gap:8px;flex-wrap:wrap;padding:6px 10px;border-bottom:1px solid var(--border2)}
.market-head h4{font-size:11px;font-weight:700;color:var(--text3);letter-spacing:.3px;text-transform:uppercase;margin:0}
.ep-table{width:100%;font-size:12px;border-collapse:collapse}
.ep-table th,.ep-table td{padding:6px 10px;text-align:left;border-bottom:1px solid var(--border2)}
.ep-table th{color:var(--text3);font-size:10px;text-transform:uppercase}
.ep-mid{font-weight:800;color:var(--blue);font-variant-numeric:tabular-nums}
.pct-hint{font-size:11px;color:var(--text3);margin-top:6px;line-height:1.5}
.ep-compact{padding:6px 10px 8px;font-size:10px}
.ep-line1{display:flex;flex-wrap:wrap;align-items:center;gap:6px 10px;margin-bottom:5px}
.ep-line1 code{font-size:9px;background:var(--bg3);padding:1px 4px;border-radius:3px}
.ep-chips{display:flex;flex-wrap:wrap;gap:4px}
.ep-chip{display:inline-flex;align-items:center;gap:3px;background:var(--bg3);border:1px solid var(--border2);border-radius:5px;padding:2px 6px;font-size:9px;font-weight:600}
.ep-chip .ep-a{color:var(--red);font-variant-numeric:tabular-nums}
.ep-chip .ep-b{color:var(--green);font-variant-numeric:tabular-nums}
.trust-ticks-cell{vertical-align:top;line-height:1.2}
.trust-ticks-cell .ticks-n{display:block;font-size:8px;color:var(--purple);font-weight:800;margin-top:1px;font-variant-numeric:tabular-nums}
.price-real-note{font-size:8px;color:var(--text3);margin-top:2px;font-weight:500;line-height:1.2}

.depth-compare{display:grid;grid-template-columns:1fr 1fr;gap:8px;padding:8px 10px 10px}
@media(max-width:900px){.depth-compare{grid-template-columns:1fr}}
.depth-panel{background:var(--bg3);border:1px solid var(--border2);border-radius:8px;padding:6px;min-height:120px}
.depth-panel h5{margin:0 0 4px;font-size:9px;color:var(--text3);text-transform:uppercase}
.depth-chart{position:relative;height:96px;display:flex;align-items:flex-end;gap:1px}
.depth-bar{flex:1;min-width:2px;border-radius:2px 2px 0 0;transition:height .2s}
.depth-bar.bid{background:linear-gradient(180deg,#34d399,var(--green))}
.depth-bar.ask{background:linear-gradient(180deg,#f87171,var(--red))}
.depth-legend{font-size:8px;color:var(--text3);margin-top:3px}
.depth-tabs-bar{display:flex;flex-wrap:wrap;gap:4px;padding:6px 10px 0;border-bottom:1px solid var(--border2);background:var(--bg2)}
.depth-tab{background:var(--bg3);border:1px solid var(--border2);color:var(--text2);font-size:10px;font-weight:600;padding:5px 10px;border-radius:6px 6px 0 0;cursor:pointer;margin-bottom:-1px}
.depth-tab:hover{color:var(--text);border-color:var(--border)}
.depth-tab.active{background:var(--bg2);color:var(--blue);border-bottom-color:var(--bg2);z-index:1;position:relative}
.depth-tab-body{min-height:140px}
.depth-tab-pane{display:none;padding:0}
.depth-tab-pane.active{display:block}
.depth-coverage-hint{font-size:9px;color:var(--text3);padding:8px 10px 4px;line-height:1.45}
.depth-coverage-list{padding:4px 10px 10px;display:flex;flex-direction:column;gap:6px}
.cov-row{display:grid;grid-template-columns:44px 1fr auto auto;align-items:center;gap:8px;padding:8px 10px;background:var(--bg3);border:1px solid var(--border2);border-radius:8px;box-shadow:0 1px 2px rgba(15,23,42,.04)}
.cov-row.cov-row-active{outline:1px solid var(--blue);outline-offset:0}
.cov-lab{font-size:12px;font-weight:800;color:var(--text)}
.cov-bar-wrap{position:relative;height:22px;background:linear-gradient(180deg,#fef3c7,#fde68a);border-radius:6px;overflow:hidden;border:1px solid rgba(180,83,9,.15)}
.cov-bar-fill{position:absolute;left:0;top:0;bottom:0;background:linear-gradient(180deg,#fdba74,#fb923c);border-radius:0 4px 4px 0;min-width:2px;transition:width .25s}
.cov-bar-marker{position:absolute;top:-2px;bottom:-2px;width:2px;background:rgba(30,64,175,.85);transform:translateX(-1px);pointer-events:none;z-index:2;box-shadow:0 0 4px rgba(30,64,175,.4)}
.cov-pct-main{font-size:13px;font-weight:800;color:var(--red);font-variant-numeric:tabular-nums;min-width:48px;text-align:right}
.cov-bs{font-size:10px;color:var(--text2);font-variant-numeric:tabular-nums;white-space:nowrap}
.cov-badge-row{display:flex;flex-wrap:wrap;gap:4px;justify-content:flex-end}
.cov-badge{font-size:9px;font-weight:700;background:rgba(59,130,246,.15);color:var(--blue);padding:2px 8px;border-radius:999px;border:1px solid rgba(59,130,246,.25)}
.depth-our-chart-wrap{padding:8px 10px;background:var(--bg3);border-top:1px solid var(--border2)}
#depthOurCanvas{display:block;width:100%;max-width:100%;height:auto;border-radius:8px;background:var(--bg2);border:1px solid var(--border2)}
.depth-our-foot{display:flex;flex-wrap:wrap;gap:10px 14px;padding:6px 10px 8px;font-size:10px;font-variant-numeric:tabular-nums;border-top:1px solid var(--border2);background:var(--bg4)}
.depth-our-foot .dof-ap{color:var(--red);font-weight:700}
.depth-our-foot .dof-bp{color:var(--green);font-weight:700}
.depth-our-foot .dof-mp{color:var(--blue);font-weight:700}
.depth-our-tooltip{position:fixed;z-index:800;display:none;pointer-events:none;background:#fef9c3;border:1px solid #ca8a04;color:#422006;padding:6px 10px;border-radius:6px;font-size:10px;line-height:1.5;box-shadow:0 8px 24px rgba(0,0,0,.12);max-width:280px}
.ratio-row{display:flex;align-items:center;gap:8px;flex-wrap:wrap;padding:5px 10px;background:var(--bg4);border-top:1px solid var(--border2);font-size:10px}
.ratio-row label{font-size:12px;color:var(--text2)}
.ratio-row input[type=range]{width:160px;accent-color:var(--blue)}
.ratio-val{font-weight:800;font-variant-numeric:tabular-nums;color:var(--yellow)}
.ws-dot{display:inline-block;width:8px;height:8px;border-radius:50%;background:var(--text3);margin-left:6px;vertical-align:middle}
.ws-dot.on{background:var(--green);box-shadow:0 0 6px var(--green)}
.ws-dot.err{background:var(--red)}

.knock-json{font-size:10px;font-family:ui-monospace,monospace;background:var(--bg3);padding:6px 8px;border-radius:6px;max-height:72px;overflow:auto;white-space:pre-wrap;word-break:break-all;cursor:pointer;border:1px dashed var(--border)}
.price-float-cell{vertical-align:top;max-width:118px;white-space:normal!important;font-size:10px;line-height:1.2}
.price-usd-cell{vertical-align:top;font-size:10px;line-height:1.2;max-width:160px}
.price-usd-range{color:var(--blue);font-weight:800;font-variant-numeric:tabular-nums;font-size:10px}
.th-help{cursor:help;border-bottom:1px dotted var(--text3)}
.knock-json:hover{border-color:var(--blue)}

.loading{display:flex;align-items:center;justify-content:center;padding:60px;gap:10px;color:var(--text3)}
.spinner{width:18px;height:18px;border:2px solid var(--border);border-top-color:var(--blue);border-radius:50%;animation:spin .8s linear infinite}
@keyframes spin{to{transform:rotate(360deg)}}
.toast{position:fixed;top:64px;left:50%;transform:translateX(-50%) translateY(-20px);background:#1e293b;color:#f8fafc;padding:8px 18px;border-radius:20px;font-size:13px;opacity:0;transition:.25s;z-index:600;pointer-events:none;box-shadow:0 8px 24px rgba(15,23,42,.2)}
.toast.show{opacity:1;transform:translateX(-50%) translateY(0)}
.empty{text-align:center;padding:60px 20px;color:var(--text3);font-size:15px}
@media(max-width:700px){.box-toolbar-hint{width:100%;margin-left:0;margin-top:4px}}
</style>
</head>
<body>

<div class="tab-nav">
  <a href="index.php">📊 铺单监控</a>
  <a href="services.php">🖥 业务服务监控</a>
  <a href="tools.php">🛠 工具箱</a>
  <a href="skills.php">🔌 Skills</a>
  <a href="mysql.php">🗄️ MySQL</a>
  <a href="/golang/">🐹 Go学习</a>
  <a href="mm.php" class="active">⚙️ 现货深度铺单配置</a>
  <?php if ($aclPerm['is_root']): ?><a href="acl.php">🔐 权限管理</a><?php endif; ?>
</div>

<div class="page">
  <div class="toolbar">
    <span class="toolbar-title">⚙️ 现货深度铺单配置</span>
    <button class="btn btn-primary" onclick="loadData()">🔄 刷新数据</button>
  </div>

  <div class="main-layout">
    <!-- 左侧策略列表 -->
    <div class="sidebar">
      <div class="sidebar-header">
        <input class="sidebar-search" id="searchInput" type="search" placeholder="🔎 搜索交易对 / PID..." oninput="renderList()" autocomplete="off">
        <div class="sidebar-filters">
          <div class="sf-btn active" id="sfAll" onclick="setFilter('all')">全部</div>
          <div class="sf-btn sf-on" id="sfOn" onclick="setFilter('on')">运行中</div>
          <div class="sf-btn sf-off" id="sfOff" onclick="setFilter('off')">已关闭</div>
        </div>
      </div>
      <div class="sidebar-count" id="sidebarCount">加载中...</div>
      <div class="sidebar-list" id="sidebarList">
        <div class="loading"><div class="spinner"></div></div>
      </div>
    </div>

    <!-- 右侧详情 -->
    <div class="detail-pane" id="detail">
      <div class="loading"><div class="spinner"></div>加载中...</div>
    </div>
  </div>
</div>

<div class="edit-mask" id="editMask" onclick="if(event.target===this)closeEdit()">
  <div class="edit-box" style="max-width:520px">
    <h3 id="editTitle">编辑</h3>
    <label id="editLabel"></label>
    <input id="editInput" onkeydown="if(event.key==='Enter'&&!document.getElementById('editTextarea').classList.contains('show'))saveEdit()">
    <textarea id="editTextarea" class="edit-textarea"></textarea>
    <div class="edit-btns">
      <button class="btn btn-ghost" onclick="closeEdit()">取消</button>
      <button class="btn btn-primary" id="editSaveBtn" onclick="saveEdit()">💾 保存</button>
    </div>
  </div>
</div>
<div class="form-mask" id="strategyFormMask" onclick="if(event.target===this)closeStrategyForm()">
  <div class="form-panel" onclick="event.stopPropagation()">
    <h3 id="sfTitle">编辑策略参数</h3>
    <p class="form-hint">以下为数据库原始值；策略/对标类型等请填数字代码（与列表展示文案可能不同）。</p>
    <div class="form-grid" id="strategyFormGrid"></div>
    <div class="form-actions">
      <button type="button" class="btn btn-ghost" onclick="closeStrategyForm()">取消</button>
      <button type="button" class="btn btn-primary" id="strategyFormSave" onclick="saveStrategyForm()">💾 保存全部</button>
    </div>
  </div>
</div>

<div class="form-mask" id="boxFormMask" onclick="if(event.target===this)closeBoxForm()">
  <div class="form-panel" onclick="event.stopPropagation()">
    <h3 id="bfTitle">编辑 Box</h3>
    <div class="form-grid" id="boxFormGrid"></div>
    <div class="form-actions">
      <button type="button" class="btn btn-ghost" onclick="closeBoxForm()">取消</button>
      <button type="button" class="btn btn-primary" id="boxFormSave" onclick="saveBoxForm()">💾 保存</button>
    </div>
  </div>
</div>

<div class="toast" id="toast"></div>

<script>
var D = {lists:[], boxes:{}};
var curPid = null;
var curFilter = 'all';
var epListCache = null;
var depthPollTimer = null;
var bnWs = null;
var bnWsDebounce = null;

var EXCHANGE_PRICE_LIST = 'https://app.nn88zl.com/spot/read/debug/exchangePriceList';
var DEPTH_OUR = 'mm.php?proxy=depth&symbol_id=';
var BN_PROXY = 'index.php?proxy=bn_depth&symbol=';

var LIST_LABELS = {
  pid:'PID', symbol_id:'交易对ID', symbol:'交易对代码', show_name:'展示名称', status:'开关(0关1开)',
  maker_tag:'账户标记', api_agent_host:'API代理地址',
  unilateral_limit:'敞单限额', hedge_mode:'对冲模式',
  depth_optimization:'深度优化', show_name:'展示名称',
  benchmark_exchange:'对标交易所', strategy:'策略',
  benchmark_type:'对标方式', trading_gap:'Gap%',
  contract_ratio:'合约系数', is_knock:'敲单',
  knock_data:'敲单配置', not_hedge_number:'不对冲笔数',
  paving_ratio:'铺单比', price_step:'步长',
  price_precision:'价格精度', number_precision:'数量精度'
};
var BOX_LABELS = {
  box_id:'BoxID', pid:'PID', direction:'方向', dom:'层',
  trust_num:'委笔数', price_float:'价格区间',
  number_float:'固量区间', change_trust_num:'变笔数',
  change_number_float:'变量区间', change_survival_time:'过期时间',
  status:'开关'
};
var STRATEGY_MAP = {1:'平均', 2:'递增', 3:'递减'};
var BENCH_TYPE_MAP = {0:'对标系数价', 1:'对标系数价(1)', 2:'对标价格'};

function label(map, key) { return map[key] || key; }
function esc(s) { var d=document.createElement('div');d.textContent=s;return d.innerHTML; }
function escAttr(s) {
  return String(s === undefined || s === null ? '' : s).replace(/&/g,'&amp;').replace(/"/g,'&quot;').replace(/</g,'&lt;');
}

var STRATEGY_FORM_FIELDS = [
  ['symbol_id','交易对ID symbol_id','number'],
  ['symbol','交易对代码 symbol','text'],
  ['show_name','展示名称','text'],
  ['status','开关 status（0关 1开）','number'],
  ['maker_tag','账户标记 maker_tag','text'],
  ['api_agent_host','API 代理地址','text'],
  ['unilateral_limit','敞单限额','text'],
  ['hedge_mode','对冲 hedge_mode（0/1）','number'],
  ['depth_optimization','深度优化（0/1）','number'],
  ['benchmark_exchange','对标交易所','text'],
  ['strategy','策略 strategy（数字）','number'],
  ['benchmark_type','对标方式（数字）','number'],
  ['trading_gap','Gap% trading_gap','number'],
  ['contract_ratio','合约系数','number'],
  ['is_knock','敲单 is_knock（0/1）','number'],
  ['not_hedge_number','不对冲笔数','number'],
  ['paving_ratio','铺单比','text'],
  ['price_step','步长','text'],
  ['price_precision','价格精度','number'],
  ['number_precision','数量精度','number'],
];

function getBoxById(boxId) {
  var boxes = D.boxes[curPid] || [];
  for (var i = 0; i < boxes.length; i++) {
    if (String(boxes[i].box_id) === String(boxId)) return boxes[i];
  }
  return null;
}

async function loadData() {
  stopDepthLive();
  try {
    try { await fetchExchangePriceList(); } catch(x) { epListCache = null; }
    var fd = new FormData(); fd.append('action','load');
    var r = await fetch('mm.php',{method:'POST',body:fd}).then(function(r){return r.json();});
    if (!r.ok) throw new Error(r.error);
    D = {lists:r.lists, boxes:r.boxes};
    if (!curPid && D.lists.length) curPid = D.lists[0].pid;
    renderList();
    renderDetail();
  } catch(e) {
    document.getElementById('detail').innerHTML = '<div class="empty">❌ '+esc(e.message)+'</div>';
  }
}

function getFiltered() {
  var q = (document.getElementById('searchInput').value||'').toLowerCase();
  return D.lists.filter(function(item) {
    if (curFilter === 'on' && item.status != 1) return false;
    if (curFilter === 'off' && item.status == 1) return false;
    if (!q) return true;
    var sym = (item.symbol||'').toLowerCase();
    var name = (item.show_name||'').toLowerCase();
    var tag = (item.maker_tag||'').toLowerCase();
    return sym.indexOf(q) !== -1 || name.indexOf(q) !== -1 || tag.indexOf(q) !== -1 || String(item.pid).indexOf(q) !== -1 || String(item.symbol_id).indexOf(q) !== -1;
  });
}

function renderList() {
  var items = getFiltered();
  var onCnt = D.lists.filter(function(x){return x.status==1;}).length;
  var offCnt = D.lists.length - onCnt;
  document.getElementById('sidebarCount').textContent = '显示 '+items.length+' / '+D.lists.length+' 个策略 · 运行 '+onCnt+' · 关闭 '+offCnt;

  var html = '';
  items.forEach(function(item) {
    var sym = (item.symbol||'').toUpperCase().replace('_','/');
    var isOn = item.status == 1;
    var isActive = item.pid == curPid;
    var name = item.show_name || sym;
    var boxCnt = (D.boxes[item.pid] || []).length;
    html += '<div class="pid-item'+(isActive?' active':'')+(isOn?'':' off')+'" onclick="selectPid('+item.pid+')">';
    html += '<span class="dot '+(isOn?'on':'off')+'"></span>';
    html += '<div class="item-info"><div class="item-sym">'+esc(name)+'</div>';
    html += '<div class="item-meta">'+esc(sym)+' · '+boxCnt+'层 · '+(item.hedge_mode==1?'对冲':'自主')+'</div></div>';
    html += '<span class="item-pid">#'+item.pid+'</span>';
    html += '</div>';
  });
  document.getElementById('sidebarList').innerHTML = html || '<div style="padding:20px;text-align:center;color:var(--text3)">无匹配结果</div>';
}

function setFilter(f) {
  curFilter = f;
  document.querySelectorAll('.sf-btn').forEach(function(el){el.classList.remove('active');});
  document.getElementById(f==='on'?'sfOn':f==='off'?'sfOff':'sfAll').classList.add('active');
  renderList();
}

function selectPid(pid) {
  stopDepthLive();
  curPid = pid;
  renderList();
  renderDetail();
  if (window.innerWidth <= 768) document.getElementById('detail').scrollIntoView({behavior:'smooth'});
}

function stopDepthLive() {
  if (depthPollTimer) { clearInterval(depthPollTimer); depthPollTimer = null; }
  if (bnWsDebounce) { clearTimeout(bnWsDebounce); bnWsDebounce = null; }
  if (bnWs) { try { bnWs.close(); } catch(e) {} bnWs = null; }
  var d = document.getElementById('wsStatus');
  if (d) { d.className = 'ws-dot'; d.title = ''; }
}

function getItem(pid) {
  for (var i=0; i<D.lists.length; i++) { if (D.lists[i].pid == pid) return D.lists[i]; }
  return null;
}

function fmtDisplay(k, v) {
  if (k==='strategy') return (STRATEGY_MAP[v]||v) + ' ('+v+')';
  if (k==='benchmark_type') return BENCH_TYPE_MAP[v] || v;
  if (k==='hedge_mode') return v==1?'✅ 对冲':'❌ 关闭';
  if (k==='depth_optimization') return v==1?'✅ 开启':'❌ 关闭';
  if (k==='is_knock') return v==1?'✅ 开启':'❌ 关闭';
  if (v===null||v===undefined) return '—';
  return String(v);
}

function tickSize(prec) {
  var p = parseInt(prec, 10);
  if (isNaN(p) || p < 0) p = 2;
  p = Math.min(p, 18);
  return Math.pow(10, -p);
}

function tickDecimalStr(prec) {
  var p = parseInt(prec, 10);
  if (isNaN(p) || p < 0) p = 2;
  p = Math.min(p, 18);
  if (p === 0) return '1';
  return '0.' + new Array(p).join('0') + '1';
}

var DEC_SCALE = 18;

function decBigIntReady() {
  return typeof BigInt !== 'undefined';
}

function sanitizeUnsignedDecStr(s) {
  s = String(s == null ? '' : s).trim();
  if (!s) return null;
  if (!/^\d+\.?\d*$|^\d*\.\d+$/.test(s)) return null;
  return s;
}

function decStrToBI(s) {
  s = sanitizeUnsignedDecStr(s);
  if (s == null) return null;
  var p = s.split('.');
  var i = (p[0] || '0').replace(/^0+(?=\d)/, '') || '0';
  var fracRaw = ((p[1] || '').replace(/[^0-9]/g, '')).slice(0, DEC_SCALE);
  var frac = (fracRaw + '000000000000000000').slice(0, DEC_SCALE);
  try {
    return BigInt(i) * (BigInt(10) ** BigInt(DEC_SCALE)) + BigInt(frac || '0');
  } catch (e) { return null; }
}

function biToDecStr(bi) {
  if (bi == null) return '';
  var neg = bi < 0n;
  if (neg) bi = -bi;
  var s = bi.toString().padStart(DEC_SCALE + 1, '0');
  var intp = s.slice(0, -DEC_SCALE).replace(/^0+(?=\d)/, '') || '0';
  var frac = s.slice(-DEC_SCALE).replace(/0+$/, '');
  return (neg ? '-' : '') + (frac ? intp + '.' + frac : intp);
}

function midTimesPercentOver100(midStr, pctStr) {
  if (!decBigIntReady()) return null;
  var M = decStrToBI(midStr), P = decStrToBI(pctStr);
  if (M == null || P == null) return null;
  var denom = (BigInt(10) ** BigInt(DEC_SCALE)) * 100n;
  return biToDecStr((M * P) / denom);
}

function decStrAvg2(askStr, bidStr) {
  if (!decBigIntReady()) return null;
  var A = decStrToBI(askStr), B = decStrToBI(bidStr);
  if (A == null || B == null) return null;
  return biToDecStr((A + B) / 2n);
}

function countGridStepsDec(loStr, hiStr, pricePrec) {
  if (!decBigIntReady()) return null;
  var p = parseInt(pricePrec, 10);
  if (isNaN(p) || p < 0) p = 8;
  p = Math.min(p, DEC_SCALE);
  var loBI = decStrToBI(loStr), hiBI = decStrToBI(hiStr);
  if (loBI == null || hiBI == null) return null;
  if (hiBI < loBI) return null;
  var tickBI = BigInt(10) ** BigInt(DEC_SCALE - p);
  if (tickBI <= 0n) return null;
  var i0 = (loBI + tickBI - 1n) / tickBI;
  var i1 = hiBI / tickBI;
  if (i1 < i0) return null;
  var n = i1 - i0 + 1n;
  if (n > BigInt(Number.MAX_SAFE_INTEGER)) return null;
  return Number(n);
}

/** 仅用于界面展示：截断到 maxFrac 位后去掉小数尾部多余 0（0.0001200 → 0.00012；1.200 → 1.2） */
function trimDecStrFixed(s, maxFrac) {
  maxFrac = Math.min(18, Math.max(0, parseInt(maxFrac, 10) || 8));
  s = String(s || '').trim();
  if (!s) return '';
  var parts = s.split('.');
  var ip = (parts[0] || '0').replace(/^0+(?=\d)/, '') || '0';
  var fr = ((parts[1] || '').replace(/[^0-9]/g, '')).slice(0, maxFrac).replace(/0+$/, '');
  return fr ? ip + '.' + fr : ip;
}

/** 入库：只限制最多 maxFrac 位小数，保留中间与末尾的 0（不在此处做展示用去尾零） */
function capDecimalStrForStorage(s, maxFrac) {
  maxFrac = Math.min(18, Math.max(0, parseInt(maxFrac, 10) || 18));
  s = String(s || '').trim();
  if (!s) return '';
  var parts = s.split('.');
  var ip = (parts[0] || '0').replace(/^0+(?=\d)/, '') || '0';
  var fr = (parts[1] || '').replace(/[^0-9]/g, '').slice(0, maxFrac);
  return fr.length > 0 ? ip + '.' + fr : ip;
}

/**
 * 入库合并区间：两端各最多 18 位小数。
 * 策略的 price_precision 只用于界面展示与档位步长，不得在上传前按它截断用户输入。
 */
function joinRangeForStorage(field, loStr, hiStr, pricePrecision) {
  void field;
  void pricePrecision;
  var useP = 18;
  return capDecimalStrForStorage(loStr, useP) + '-' + capDecimalStrForStorage(hiStr, useP);
}

function usePercentPriceFloat(loNum, hiNum, midNum) {
  if (!(midNum > 0)) return false;
  var mx = Math.max(loNum, hiNum);
  if (!(mx > 0)) return false;
  return mx < midNum * 0.22 && mx < midNum;
}

function splitRangePartsLoHi(s) {
  s = String(s == null ? '' : s).trim();
  if (!s) return { lo: '', hi: '' };
  var i = s.indexOf('-');
  if (i < 0) return { lo: s, hi: '' };
  return { lo: s.slice(0, i).trim(), hi: s.slice(i + 1).trim() };
}

function cmpDecimalStrings(a, b) {
  a = String(a).trim();
  b = String(b).trim();
  if (a === b) return 0;
  var da = a.split('.'), db = b.split('.');
  var ia = (da[0] || '0').replace(/^0+/, '');
  if (ia === '') ia = '0';
  var ib = (db[0] || '0').replace(/^0+/, '');
  if (ib === '') ib = '0';
  if (ia.length !== ib.length) return ia.length < ib.length ? -1 : 1;
  if (ia !== ib) return ia < ib ? -1 : 1;
  var fa = da[1] || '', fb = db[1] || '';
  var n = Math.max(fa.length, fb.length);
  fa = fa.padEnd(n, '0');
  fb = fb.padEnd(n, '0');
  if (fa < fb) return -1;
  if (fa > fb) return 1;
  return 0;
}

function realAbsoluteSpreadFromPriceFloat(priceFloatRaw, benchMidStr) {
  var raw = String(priceFloatRaw == null ? '' : priceFloatRaw).replace(/\s/g, '');
  var ps = splitRangePartsLoHi(raw);
  if (!ps.lo || !ps.hi) return null;
  var loN = parseFloat(ps.lo), hiN = parseFloat(ps.hi);
  var midN = parseFloat(benchMidStr);
  if (!isFinite(loN) || !isFinite(hiN)) return null;
  if (benchMidStr && sanitizeUnsignedDecStr(benchMidStr) && isFinite(midN) && midN > 0 && usePercentPriceFloat(loN, hiN, midN)) {
    var a = decBigIntReady() ? midTimesPercentOver100(benchMidStr, ps.lo) : null;
    var b = decBigIntReady() ? midTimesPercentOver100(benchMidStr, ps.hi) : null;
    if (a == null || b == null) {
      a = String((midN * loN) / 100);
      b = String((midN * hiN) / 100);
    }
    var loAbs = cmpDecimalStrings(a, b) <= 0 ? a : b;
    var hiAbs = cmpDecimalStrings(a, b) > 0 ? a : b;
    return { loAbs: loAbs, hiAbs: hiAbs, mode: 'pct' };
  }
  var loAbs = cmpDecimalStrings(ps.lo, ps.hi) <= 0 ? ps.lo : ps.hi;
  var hiAbs = cmpDecimalStrings(ps.lo, ps.hi) > 0 ? ps.lo : ps.hi;
  return { loAbs: loAbs, hiAbs: hiAbs, mode: 'abs' };
}

function countPriceGridStepsForBox(rangeStr, pricePrecision, benchMidStr) {
  var sp = realAbsoluteSpreadFromPriceFloat(rangeStr, benchMidStr || '');
  if (sp && sp.loAbs && sp.hiAbs) {
    var n = countGridStepsDec(sp.loAbs, sp.hiAbs, pricePrecision);
    if (n != null) return n;
  }
  var r = parseTwoPartRange(rangeStr);
  if (!r) return null;
  var p = parseInt(pricePrecision, 10);
  if (isNaN(p) || p < 0) p = 3;
  p = Math.min(p, 18);
  var tick = Math.pow(10, -p);
  if (!(tick > 0)) return null;
  var i0 = Math.ceil(r.lo / tick - 1e-12);
  var i1 = Math.floor(r.hi / tick + 1e-12);
  if (i1 < i0) return null;
  return i1 - i0 + 1;
}

function parseTwoPartRange(str) {
  var t = String(str == null ? '' : str).replace(/\s/g, '');
  var m = t.match(/([\d.]+)\s*-\s*([\d.]+)/);
  if (!m) return null;
  var a = parseFloat(m[1]), b = parseFloat(m[2]);
  if (!isFinite(a) || !isFinite(b)) return null;
  return { lo: Math.min(a, b), hi: Math.max(a, b) };
}

function formatPriceNum(n, prec) {
  if (typeof n === 'string' && n !== '') return trimDecStrFixed(n, prec);
  var p = Math.min(18, Math.max(0, parseInt(prec, 10) || 8));
  if (typeof n !== 'number' || !isFinite(n)) return String(n);
  var s = n.toFixed(p);
  if (s.indexOf('.') >= 0) s = s.replace(/0+$/, '').replace(/\.$/, '');
  return s;
}

function formatRangeDisplay(str, prec) {
  var ps = splitRangePartsLoHi(String(str == null ? '' : str).replace(/\s/g, ''));
  if (!ps.lo || !ps.hi) return String(str == null ? '' : str);
  var a = ps.lo, b = ps.hi;
  if (cmpDecimalStrings(a, b) > 0) { var t = a; a = b; b = t; }
  return trimDecStrFixed(a, prec) + ' – ' + trimDecStrFixed(b, prec);
}

function normalizeRangeFieldValue(field, val, pricePrecision) {
  var raw = String(val == null ? '' : val).replace(/\s/g, '');
  var ps = splitRangePartsLoHi(raw);
  if (!ps.lo || !ps.hi) return String(val == null ? '' : val).trim();
  var lo = ps.lo, hi = ps.hi;
  if (cmpDecimalStrings(lo, hi) > 0) { var t2 = lo; lo = hi; hi = t2; }
  return joinRangeForStorage(field, lo, hi, pricePrecision);
}

/** Box 弹窗：需左右拆分的区间字段（direction / dom / status 不拆） */
var BOX_RANGE_SPLIT_FIELDS = { price_float: 1, number_float: 1, change_number_float: 1, change_survival_time: 1 };

/**
 * 合并左右端：高精度比较后保证左≤右，再 normalize 写入库。
 * 左大于右时自动对调；相等允许（如 100-100）。
 */
function mergeBoxRangeField(loStr, hiStr, field, pricePrecision) {
  var lo = String(loStr).trim(), hi = String(hiStr).trim();
  if (lo === '' && hi === '') return '';
  if (lo === '' || hi === '') {
    toast('请填写区间左右两端');
    return null;
  }
  if (!/^[\d.]+$/.test(lo) || !/^[\d.]+$/.test(hi)) {
    toast('区间两端须为非负数字（可含小数点）');
    return null;
  }
  if (cmpDecimalStrings(lo, hi) > 0) {
    var t = lo;
    lo = hi;
    hi = t;
  }
  return normalizeRangeFieldValue(field, lo + '-' + hi, pricePrecision);
}

function setupBoxFormPriceRealRow(pricePrecision, benchMidStr) {
  var row = document.querySelector('#boxFormGrid .form-row-range[data-range-field="price_float"]');
  var realEl = document.getElementById('boxFormPriceReal');
  if (!row || !realEl) return;
  var p = parseInt(pricePrecision, 10);
  if (isNaN(p) || p < 0) p = 8;
  p = Math.min(18, p);
  function upd() {
    var loInp = row.querySelector('input[data-range-part="lo"]');
    var hiInp = row.querySelector('input[data-range-part="hi"]');
    var lo = loInp ? loInp.value.trim() : '';
    var hi = hiInp ? hiInp.value.trim() : '';
    if (!lo || !hi || !/^[\d.]+$/.test(lo) || !/^[\d.]+$/.test(hi)) {
      realEl.textContent = benchMidStr
        ? '填写完整后显示真实波动价（按对标 Mid×配置%÷100 换算）'
        : '填写完整价格区间后显示（绝对价模式）';
      return;
    }
    var tmp = lo + '-' + hi;
    var sp = realAbsoluteSpreadFromPriceFloat(tmp, benchMidStr || '');
    if (!sp) {
      realEl.textContent = '';
      return;
    }
    var showLo = trimDecStrFixed(sp.loAbs, p);
    var showHi = trimDecStrFixed(sp.hiAbs, p);
    realEl.textContent = '真实价格波动 ≈ '+showLo+' – '+showHi+(sp.mode === 'pct' ? '（Mid×配置÷100）' : '（配置为绝对价）');
  }
  row.querySelectorAll('input[data-range-part]').forEach(function(inp) {
    inp.addEventListener('input', upd);
    inp.addEventListener('change', upd);
  });
  upd();
}

function pctBandFromPrices(lo, hi, mid) {
  if (!(mid > 0) || !(lo > 0) || !(hi > 0)) return '';
  return ((lo / mid * 100).toFixed(2)) + '% – ' + ((hi / mid * 100).toFixed(2)) + '%';
}

/** 真实绝对价相对对标 Mid 的百分比带 */
function pctBandFromAbsSpread(absLoStr, absHiStr, midStr) {
  var l = parseFloat(absLoStr), h = parseFloat(absHiStr), m = parseFloat(midStr);
  if (!(m > 0) || !isFinite(l) || !isFinite(h)) return '';
  return ((l / m * 100).toFixed(2)) + '% – ' + ((h / m * 100).toFixed(2)) + '%';
}

function parseKnockPretty(raw) {
  if (!raw) return '（空）';
  try {
    var o = typeof raw === 'string' ? JSON.parse(raw) : raw;
    return JSON.stringify(o, null, 2);
  } catch(e) { return String(raw); }
}

async function fetchExchangePriceList() {
  var r = await fetch(EXCHANGE_PRICE_LIST);
  var j = await r.json();
  var data = j.data != null ? j.data : j;
  epListCache = data;
  return data;
}

function getEpEntry(symbolId) {
  if (!epListCache) return null;
  var k = String(symbolId);
  if (epListCache[k]) return epListCache[k];
  return epListCache[symbolId] || null;
}

function pickBenchMidStr(entry, preferEx) {
  if (!entry || !entry.price) return '';
  var prices = entry.price;
  var ex = preferEx && prices[preferEx] ? preferEx : Object.keys(prices)[0];
  if (!ex) return '';
  var p = prices[ex];
  var ask = p && p.ask != null ? String(p.ask).trim() : '';
  var bid = p && p.bid != null ? String(p.bid).trim() : '';
  if (/^\d/.test(ask) && /^\d/.test(bid)) {
    var v = decStrAvg2(ask, bid);
    if (v) return trimDecStrFixed(v, 18);
  }
  if (/^\d/.test(ask)) return trimDecStrFixed(ask, 18);
  if (/^\d/.test(bid)) return trimDecStrFixed(bid, 18);
  return '';
}

function pickBenchMid(entry, preferEx) {
  var s = pickBenchMidStr(entry, preferEx);
  if (!s) return null;
  var n = parseFloat(s);
  return isFinite(n) && n > 0 ? n : null;
}

function calcBnDepth1Pct(bids, asks, mid) {
  return calcDepthBandUSDT(bids, asks, mid, 0.01);
}

/** 中间价 ±frac（小数，如 0.01=1%）带宽内累计 USDT 深度 */
function calcDepthBandUSDT(bids, asks, mid, frac) {
  if (!(mid > 0) || !(frac >= 0)) return {bid:0, ask:0};
  var low = mid * (1 - frac), high = mid * (1 + frac);
  var bidU = 0, askU = 0, i, p;
  for (i = 0; i < bids.length; i++) {
    p = parseFloat(bids[i][0]);
    if (p >= low) bidU += p * parseFloat(bids[i][1]);
  }
  for (i = 0; i < asks.length; i++) {
    p = parseFloat(asks[i][0]);
    if (p <= high) askU += p * parseFloat(asks[i][1]);
  }
  return {bid: bidU, ask: askU};
}

/** 展示用缩写 K/M */
function formatDepthCompact(n) {
  if (!(n >= 0) || !isFinite(n)) return '—';
  if (n >= 1e6) return (n / 1e6).toFixed(2) + 'M';
  if (n >= 1e3) return (n / 1e3).toFixed(2) + 'K';
  return n.toFixed(2);
}

function formatDepthPriceTip(p) {
  if (!isFinite(p)) return '—';
  var a = Math.abs(p);
  if (a >= 1000) return p.toFixed(2);
  if (a >= 1) return String(+p.toFixed(6));
  return String(+p.toFixed(8));
}

function formatBandPctForTip(frac) {
  var x = frac * 100;
  var s = x < 0.1 ? x.toFixed(3) : (x < 1 ? x.toFixed(2) : x.toFixed(1));
  return s.replace(/\.?0+$/, '') + '%';
}

function refreshDepthCoverageFromUI() {
  var m = window._depthLastMid;
  if (!(m > 0)) return;
  renderDepthCoverageRows(m, window._depthLastOurBids || [], window._depthLastOurAsks || [], window._depthLastBnBids || [], window._depthLastBnAsks || []);
}

/** 多档位覆盖：与 UI 万1/万5/千1… 对应的小数带宽 */
var DEPTH_COVERAGE_TIERS = [
  { label: '万1', frac: 0.0001, badges: ['L1'] },
  { label: '万5', frac: 0.0005, badges: ['L1'] },
  { label: '千1', frac: 0.001, badges: ['L1', 'L2'] },
  { label: '千5', frac: 0.005, badges: ['L2', 'L3'] },
  { label: '百1', frac: 0.01, badges: ['L3', 'L4'] },
  { label: '百5', frac: 0.05, badges: ['L4', 'L5', 'L6'] }
];

function renderDepthCoverageRows(mid, ourBids, ourAsks, bnBids, bnAsks) {
  var host = document.getElementById('depthCoverageRows');
  if (!host) return;
  if (!(mid > 0)) {
    host.innerHTML = '<div class="depth-coverage-hint">暂无中间价，请先刷新深度或对标。</div>';
    return;
  }
  var tgtEl = document.getElementById('depthTargetPct');
  var tgtPct = tgtEl ? parseFloat(tgtEl.value) : 30;
  if (!isFinite(tgtPct)) tgtPct = 30;
  tgtPct = Math.max(0, Math.min(100, tgtPct));
  var html = '';
  DEPTH_COVERAGE_TIERS.forEach(function(tier, idx) {
    var o = calcDepthBandUSDT(ourBids, ourAsks, mid, tier.frac);
    var b = calcDepthBandUSDT(bnBids, bnAsks, mid, tier.frac);
    var rB = b.bid > 0 ? o.bid / b.bid * 100 : null;
    var rA = b.ask > 0 ? o.ask / b.ask * 100 : null;
    var rMain = rB != null && rA != null ? Math.min(rB, rA) : (rB != null ? rB : rA);
    var pctStr = rMain != null ? rMain.toFixed(1) + '%' : '—';
    var bsStr = (rB != null && rA != null) ? 'B ' + rB.toFixed(1) + '% / S ' + rA.toFixed(1) + '%' : '—';
    var barW = rMain != null ? Math.min(100, Math.max(0, rMain)) : 0;
    var badges = tier.badges.map(function(bn) { return '<span class="cov-badge">' + esc(bn) + '</span>'; }).join('');
    html += '<div class="cov-row' + (idx === 0 ? ' cov-row-active' : '') + '">';
    html += '<span class="cov-lab">' + esc(tier.label) + '</span>';
    html += '<div class="cov-bar-wrap" title="铺单相对币安深度占比，条长上限 100%">';
    html += '<div class="cov-bar-fill" style="width:' + barW + '%"></div>';
    html += '<div class="cov-bar-marker" style="left:' + tgtPct + '%"></div>';
    html += '</div>';
    html += '<span class="cov-pct-main">' + esc(pctStr) + '</span>';
    html += '<div><div class="cov-bs">' + esc(bsStr) + '</div><div class="cov-badge-row">' + badges + '</div></div>';
    html += '</div>';
  });
  host.innerHTML = html;
}

function renderAutonomousDepthChart(mid, bids, asks) {
  var cv = document.getElementById('depthOurCanvas');
  var foot = document.getElementById('depthOurFoot');
  if (!cv) return;
  var dpr = typeof window.devicePixelRatio === 'number' ? window.devicePixelRatio : 1;
  var cssW = cv.clientWidth || 720;
  if (cssW < 200) cssW = 720;
  var cssH = 220;
  cv.width = Math.floor(cssW * dpr);
  cv.height = Math.floor(cssH * dpr);
  cv.style.height = cssH + 'px';
  var ctx = cv.getContext('2d');
  if (!ctx) return;
  ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
  ctx.clearRect(0, 0, cssW, cssH);
  var padL = 44, padR = 52, padT = 14, padB = 28;
  var W = cssW - padL - padR, H = cssH - padT - padB;
  if (!bids.length || !asks.length) {
    ctx.fillStyle = '#94a3b8';
    ctx.font = '12px system-ui,sans-serif';
    ctx.fillText('暂无铺单深度数据', padL, padT + 40);
    if (foot) foot.innerHTML = '';
    return;
  }
  var bestBid = parseFloat(bids[0][0]), bestAsk = parseFloat(asks[0][0]);
  if (!(mid > 0)) mid = (bestBid + bestAsk) / 2;
  var bidsAsc = bids.slice().sort(function(a, b) { return parseFloat(a[0]) - parseFloat(b[0]); });
  var asksAsc = asks.slice().sort(function(a, b) { return parseFloat(a[0]) - parseFloat(b[0]); });
  var i, cum, ptsB = [], ptsA = [];
  cum = 0;
  for (i = bidsAsc.length - 1; i >= 0; i--) {
    cum += parseFloat(bidsAsc[i][0]) * parseFloat(bidsAsc[i][1]);
    ptsB.push({ p: parseFloat(bidsAsc[i][0]), c: cum });
  }
  ptsB.reverse();
  cum = 0;
  for (i = 0; i < asksAsc.length; i++) {
    cum += parseFloat(asksAsc[i][0]) * parseFloat(asksAsc[i][1]);
    ptsA.push({ p: parseFloat(asksAsc[i][0]), c: cum });
  }
  var pMin = ptsB.length ? ptsB[0].p : bestBid;
  var pMax = ptsA.length ? ptsA[ptsA.length - 1].p : bestAsk;
  if (!(pMax > pMin)) pMax = pMin * 1.001;
  var maxC = Math.max(ptsB.length ? ptsB[ptsB.length - 1].c : 0, ptsA.length ? ptsA[ptsA.length - 1].c : 0, 1);
  function xOf(price) {
    return padL + (price - pMin) / (pMax - pMin) * W;
  }
  function yOf(cumV) {
    return padT + H - (cumV / maxC) * H;
  }
  var xMid = xOf(mid);
  ctx.strokeStyle = 'rgba(148,163,184,.35)';
  ctx.lineWidth = 1;
  ctx.beginPath();
  ctx.moveTo(xMid, padT);
  ctx.lineTo(xMid, padT + H);
  ctx.stroke();
  var j;
  ctx.fillStyle = 'rgba(16,185,129,.35)';
  ctx.beginPath();
  if (ptsB.length) {
    ctx.moveTo(xOf(ptsB[0].p), padT + H);
    for (j = 0; j < ptsB.length; j++) {
      ctx.lineTo(xOf(ptsB[j].p), yOf(ptsB[j].c));
    }
    ctx.lineTo(xMid, padT + H);
    ctx.closePath();
    ctx.fill();
  }
  ctx.fillStyle = 'rgba(239,68,68,.35)';
  ctx.beginPath();
  if (ptsA.length) {
    ctx.moveTo(xMid, padT + H);
    for (j = 0; j < ptsA.length; j++) {
      ctx.lineTo(xOf(ptsA[j].p), yOf(ptsA[j].c));
    }
    ctx.lineTo(xOf(ptsA[ptsA.length - 1].p), padT + H);
    ctx.closePath();
    ctx.fill();
  }
  ctx.strokeStyle = 'rgba(16,185,129,.9)';
  ctx.lineWidth = 1.2;
  ctx.beginPath();
  for (j = 0; j < ptsB.length; j++) {
    if (j === 0) ctx.moveTo(xOf(ptsB[j].p), yOf(ptsB[j].c));
    else ctx.lineTo(xOf(ptsB[j].p), yOf(ptsB[j].c));
  }
  ctx.stroke();
  ctx.strokeStyle = 'rgba(239,68,68,.9)';
  ctx.beginPath();
  for (j = 0; j < ptsA.length; j++) {
    if (j === 0) ctx.moveTo(xOf(ptsA[j].p), yOf(ptsA[j].c));
    else ctx.lineTo(xOf(ptsA[j].p), yOf(ptsA[j].c));
  }
  ctx.stroke();
  ctx.fillStyle = '#64748b';
  ctx.font = '9px system-ui,sans-serif';
  ctx.textAlign = 'center';
  ctx.fillText('价格', cssW / 2, cssH - 6);
  ctx.save();
  ctx.translate(12, padT + H / 2);
  ctx.rotate(-Math.PI / 2);
  ctx.textAlign = 'center';
  ctx.fillText('累计 USDT', 0, 0);
  ctx.restore();
  ctx.textAlign = 'left';
  ctx.fillText(formatDepthCompact(maxC), padL, padT - 2);
  ctx.fillText('0', padL, padT + H + 12);
  ctx.textAlign = 'right';
  ctx.fillText(String(+pMin.toFixed(8)), padL, padT + H + 12);
  ctx.textAlign = 'right';
  ctx.fillText(String(+pMax.toFixed(8)), padL + W, padT + H + 12);
  if (foot) {
    foot.innerHTML = '<span class="dof-ap">AP ' + esc(String(bestAsk)) + '</span>' +
      '<span class="dof-bp">BP ' + esc(String(bestBid)) + '</span>' +
      '<span class="dof-mp">MP ' + esc(String(+mid.toFixed(12)).replace(/(\.\d*?[1-9])0+$/, '$1').replace(/\.0+$/, '')) + '</span>';
  }
  if (cv.dataset.depthBound !== '1') {
    cv.dataset.depthBound = '1';
    cv.addEventListener('mousemove', onDepthOurCanvasMove);
    cv.addEventListener('mouseleave', onDepthOurCanvasLeave);
  }
  window._depthOurChartMeta = { ptsB: ptsB, ptsA: ptsA, pMin: pMin, pMax: pMax, maxC: maxC, mid: mid, padL: padL, padR: padR, padT: padT, padB: padB, W: W, H: H, cssW: cssW, cssH: cssH };
}

function onDepthOurCanvasLeave() {
  var tip = document.getElementById('depthOurTooltip');
  if (tip) tip.style.display = 'none';
}

function onDepthOurCanvasMove(ev) {
  var meta = window._depthOurChartMeta;
  var tip = document.getElementById('depthOurTooltip');
  var cv = document.getElementById('depthOurCanvas');
  if (!meta || !tip || !cv) return;
  var rect = cv.getBoundingClientRect();
  var mx = ev.clientX - rect.left;
  var my = ev.clientY - rect.top;
  var price = meta.pMin + (mx - meta.padL) / meta.W * (meta.pMax - meta.pMin);
  if (price < meta.pMin || price > meta.pMax || mx < meta.padL || mx > meta.padL + meta.W) {
    tip.style.display = 'none';
    return;
  }
  var lines = [];
  lines.push('<b>' + formatDepthPriceTip(price) + '</b>（价）');
  DEPTH_COVERAGE_TIERS.forEach(function(tier) {
    var o = calcDepthBandUSDT(window._depthLastOurBids || [], window._depthLastOurAsks || [], meta.mid, tier.frac);
    lines.push(formatBandPctForTip(tier.frac) + ' : ' + formatDepthCompact(o.bid) + ' / ' + formatDepthCompact(o.ask));
  });
  tip.innerHTML = lines.join('<br>');
  tip.style.display = 'block';
  tip.style.left = (ev.clientX + 12) + 'px';
  tip.style.top = (ev.clientY + 12) + 'px';
}

function switchDepthTab(name) {
  document.querySelectorAll('.depth-tab').forEach(function(b) {
    b.classList.toggle('active', b.getAttribute('data-depth-tab') === name);
  });
  document.querySelectorAll('.depth-tab-pane').forEach(function(p) {
    p.classList.toggle('active', p.getAttribute('data-depth-pane') === name);
  });
  if (name === 'ourdepth' && window._depthLastOurBids) {
    var cv = document.getElementById('depthOurCanvas');
    if (cv && cv.clientWidth) renderAutonomousDepthChart(window._depthLastMid, window._depthLastOurBids, window._depthLastOurAsks);
  }
}

function normDepthRows(arr, limit) {
  limit = limit || 200;
  return (arr || []).slice(0, limit).map(function(r) {
    if (Array.isArray(r)) return [parseFloat(r[0]), parseFloat(r[1])];
    return [parseFloat(r.price || 0), parseFloat(r.over_qty || r.qty || 0)];
  }).filter(function(r) { return r[0] > 0 && r[1] > 0; });
}

function extractOurBook(d) {
  if (!d || d.status !== 200 || !d.data) return {bids:[], asks:[], mid:0};
  var data = d.data;
  var stats = data.stats || {};
  var mid = parseFloat(stats.mark_price || 0);
  var rawAsk = (data.depth && data.depth.ask && data.depth.ask.length) ? data.depth.ask : (data.asks || []);
  var rawBid = (data.depth && data.depth.bid && data.depth.bid.length) ? data.depth.bid : (data.bids || []);
  var asks = normDepthRows(rawAsk).sort(function(a,b){ return a[0]-b[0]; });
  var bids = normDepthRows(rawBid).sort(function(a,b){ return b[0]-a[0]; });
  if (!(mid > 0) && bids.length && asks.length) {
    mid = (bids[0][0] + asks[0][0]) / 2;
  }
  return {bids: bids, asks: asks, mid: mid};
}

function renderDepthBars(containerId, bids, asks, n) {
  var el = document.getElementById(containerId);
  if (!el) return;
  n = n || 24;
  var maxB = 0, maxA = 0, i, cum, bars = [];
  cum = 0;
  for (i = 0; i < Math.min(n, bids.length); i++) {
    cum += parseFloat(bids[i][1]) * parseFloat(bids[i][0]);
    maxB = Math.max(maxB, cum);
  }
  cum = 0;
  for (i = 0; i < Math.min(n, asks.length); i++) {
    cum += parseFloat(asks[i][1]) * parseFloat(asks[i][0]);
    maxA = Math.max(maxA, cum);
  }
  var maxV = Math.max(maxB, maxA, 1);
  var html = '<div class="depth-chart">';
  for (i = Math.min(n, bids.length) - 1; i >= 0; i--) {
    var hb = (parseFloat(bids[i][1]) * parseFloat(bids[i][0]) / maxV) * 100;
    html += '<div class="depth-bar bid" style="height:'+Math.max(4,hb)+'%" title="买 '+bids[i][0]+'"></div>';
  }
  for (i = 0; i < Math.min(n, asks.length); i++) {
    var ha = (parseFloat(asks[i][1]) * parseFloat(asks[i][0]) / maxV) * 100;
    html += '<div class="depth-bar ask" style="height:'+Math.max(4,ha)+'%" title="卖 '+asks[i][0]+'"></div>';
  }
  html += '</div><div class="depth-legend">左绿=买盘累积USDT · 右红=卖盘累积USDT（示意）</div>';
  el.innerHTML = html;
}

function renderDetail() {
  var item = getItem(curPid);
  if (!item) { document.getElementById('detail').innerHTML = '<div class="empty">请选择一个策略</div>'; return; }

  var sym = (item.symbol||'').toUpperCase().replace('_','/');
  var isOn = item.status==1;
  var isHedge = item.hedge_mode==1;
  var boxes = D.boxes[item.pid] || [];
  var sellBoxes = boxes.filter(function(b){return b.direction==-1||b.direction=='-1';});
  var buyBoxes  = boxes.filter(function(b){return b.direction==1||b.direction=='1';});
  var tickStr = tickDecimalStr(item.price_precision);
  var ep = getEpEntry(item.symbol_id);
  var benchMidStr = ep ? pickBenchMidStr(ep, item.benchmark_exchange) : '';
  var benchMid = benchMidStr ? parseFloat(benchMidStr) : null;

  var html = '';

  html += '<div class="info-bar">';
  html += '<span class="info-sym">'+esc(sym)+'</span>';
  html += '<span class="info-sid">SID:'+item.symbol_id+' · PID:'+item.pid+'</span>';
  html += '<span class="info-tag '+(isOn?'info-tag-on':'info-tag-off')+'">'+(isOn?'● 运行中':'● 已关闭')+'</span>';
  html += '<span class="info-tag '+(isHedge?'info-tag-hedge':'info-tag-self')+'">'+(isHedge?'对冲模式':'自主做市')+'</span>';
  html += '<span class="info-tag" style="background:'+(item.is_knock==1?'var(--green-bg)':'var(--bg4)')+';color:'+(item.is_knock==1?'var(--green)':'var(--text3)')+'">'+(item.is_knock==1?'● 敲单开':'○ 敲单关')+'</span>';
  html += '</div>';

  // 对标价（exchangePriceList）
  html += '<div class="market-card" id="epCard">';
  html += '<div class="market-head"><h4>🏦 对标价格 · exchangePriceList</h4>';
  html += '<button class="btn btn-ghost" style="font-size:11px;padding:4px 10px" onclick="refreshEpBlock()">🔄 刷新对标</button></div>';
  html += '<div id="epBlockInner">';
  if (ep && ep.price) {
    var chips = '';
    Object.keys(ep.price).forEach(function(ex) {
      var p = ep.price[ex];
      chips += '<span class="ep-chip">'+esc(ex)+' <span class="ep-a">'+esc(String(p.ask||'—'))+'</span>/<span class="ep-b">'+esc(String(p.bid||'—'))+'</span></span>';
    });
    html += '<div class="ep-compact">';
    html += '<div class="ep-line1"><b>'+esc(ep.symbol||sym)+'</b>';
    if (benchMidStr) html += ' · Mid <span class="ep-mid">'+esc(trimDecStrFixed(benchMidStr, item.price_precision))+'</span>';
    html += ' · 步长 <code>'+esc(tickStr)+'</code> · price_precision <b>'+esc(String(item.price_precision))+'</b></div>';
    html += '<div class="ep-chips">'+chips+'</div>';
    html += '</div>';
  } else {
    html += '<div class="pct-hint" style="padding:10px 14px">暂无对标，点击「刷新对标」拉取 exchangePriceList。</div>';
  }
  html += '</div></div>';

  // 深度对比（选项卡：柱状 / 多档覆盖 / 自主深度曲线）
  html += '<div class="market-card">';
  html += '<div class="market-head"><h4>📊 深度对比（±1% USDT）· 铺单 vs Binance</h4>';
  html += '<span id="wsStatus" class="ws-dot" title="WS 未连接"></span>';
  html += '<button class="btn btn-ghost" style="font-size:11px;padding:4px 10px;margin-left:auto" onclick="refreshDepthNow()">🔄 刷新深度</button></div>';
  html += '<div class="depth-tabs-bar">';
  html += '<button type="button" class="depth-tab active" data-depth-tab="compare" onclick="switchDepthTab(\'compare\')">柱状对比</button>';
  html += '<button type="button" class="depth-tab" data-depth-tab="coverage" onclick="switchDepthTab(\'coverage\')">API / Binance 覆盖</button>';
  html += '<button type="button" class="depth-tab" data-depth-tab="ourdepth" onclick="switchDepthTab(\'ourdepth\')">自主深度</button>';
  html += '</div>';
  html += '<div class="depth-tab-body">';
  html += '<div class="depth-tab-pane active" data-depth-pane="compare">';
  html += '<div class="depth-compare">';
  html += '<div class="depth-panel"><h5>铺单 depth API</h5><div id="depthOurBars"></div></div>';
  html += '<div class="depth-panel"><h5>Binance depth</h5><div id="depthBnBars"></div></div>';
  html += '</div>';
  html += '<div class="ratio-row">';
  html += '<span>±1% 深度占比（铺单/币安，取买卖较小值）：<span class="ratio-val" id="depthRatioVal">—</span></span>';
  html += '<label>目标参考 <input type="range" id="depthTargetPct" min="10" max="100" value="30" oninput="document.getElementById(\'depthTargetLbl\').textContent=this.value+\'%\';refreshDepthCoverageFromUI()"> <span id="depthTargetLbl">30%</span></label>';
  html += '<span style="font-size:11px;color:var(--text3)">（竖线为覆盖条上的目标刻度；本页占比与数据库无关）</span>';
  html += '</div></div>';
  html += '<div class="depth-tab-pane" data-depth-pane="coverage">';
  html += '<div class="depth-coverage-hint">各档为距中间价对称带宽内累计 USDT 深度；红字为 min(买占比,卖占比)；B/S 为铺单相对币安单侧占比；万1=0.01%、万5=0.05%、千1=0.1%…</div>';
  html += '<div id="depthCoverageRows" class="depth-coverage-list"></div></div>';
  html += '<div class="depth-tab-pane" data-depth-pane="ourdepth">';
  html += '<div class="depth-our-chart-wrap"><canvas id="depthOurCanvas" width="720" height="220"></canvas></div>';
  html += '<div class="depth-our-foot" id="depthOurFoot"></div>';
  html += '<p class="depth-legend" style="padding:4px 10px 10px;margin:0">左绿=买盘累计 USDT · 右红=卖盘累计 USDT · 悬停显示各带宽铺单深度（铺单 API）</p>';
  html += '</div></div>';
  html += '<div id="depthOurTooltip" class="depth-our-tooltip"></div></div>';

  var knockOn = item.is_knock == 1;
  var stratTxt = (STRATEGY_MAP[item.strategy] || '') + (item.strategy != null ? ' ('+item.strategy+')' : '');
  html += '<div class="params-card">';
  html += '<div class="params-toolbar">';
  html += '<div class="params-brand">';
  html += '<span class="params-title">📋 策略参数</span>';
  html += '<div class="metric-row">';
  html += '<span class="metric-badge"><span class="mb-k">PID</span><span class="mb-v">'+item.pid+'</span></span>';
  html += '<span class="metric-badge"><span class="mb-k">SID</span><span class="mb-v">'+esc(String(item.symbol_id))+'</span></span>';
  html += '<span class="metric-badge"><span class="mb-k">精度</span><span class="mb-v">'+esc(String(item.price_precision))+'</span></span>';
  html += '<span class="metric-badge"><span class="mb-k">账户</span><span class="mb-v">'+esc(String(item.maker_tag||'—'))+'</span></span>';
  html += '<span class="metric-badge"><span class="mb-k">对标</span><span class="mb-v">'+esc(String(item.benchmark_exchange||'—'))+'</span></span>';
  html += '<span class="metric-badge"><span class="mb-k">策略</span><span class="mb-v">'+esc(stratTxt||'—')+'</span></span>';
  html += '</div></div>';
  html += '<div class="params-quick-actions">';
  html += '<div class="quick-tog"><span class="quick-lbl">运行开关</span><label class="sw"><input type="checkbox" '+(isOn?'checked':'')+' onchange="quickToggle(\'list\','+item.pid+',this.checked?1:0,\'status\')"><span class="sl"></span></label></div>';
  html += '<div class="quick-tog"><span class="quick-lbl">敲单</span><label class="sw"><input type="checkbox" '+(knockOn?'checked':'')+' onchange="quickToggle(\'list\','+item.pid+',this.checked?1:0,\'is_knock\')"><span class="sl"></span></label></div>';
  html += '<button type="button" class="btn btn-primary btn-pill" onclick="openStrategyForm('+item.pid+')">⚙️ 统一修改参数</button>';
  html += '</div></div>';
  html += '<p class="params-foot">所有字段（含 knock_data JSON）在弹窗中一次性编辑保存；上方仅保留运行与敲单快捷开关。</p>';
  html += '</div>';

  html += '<div class="box-card">';
  html += '<div class="box-title">📦 Box 配置层';
  html += '<span class="box-count box-count-sell">Sell '+sellBoxes.length+'</span>';
  html += '<span class="box-count box-count-buy">Buy '+buyBoxes.length+'</span>';
  html += '</div>';
  html += '<div class="box-toolbar">';
  html += '<button type="button" class="btn btn-ghost btn-pill" onclick="loadData()">🔄 刷新</button>';
  html += '<span class="box-toolbar-hint">点击单元格编辑 · 「整行」打开完整表单</span>';
  html += '</div>';

  if (boxes.length) {
    html += '<div style="overflow-x:auto"><table class="box-tbl"><thead><tr>';
    html += '<th>方向</th><th>层</th><th>委笔数 / 档位数</th><th>价格区间</th><th>真实波动价</th><th>相对 Mid%</th><th>固量区间</th><th>变笔数</th><th>变量区间</th><th>过期</th><th>开关</th><th>操作</th>';
    html += '</tr></thead><tbody>';
    boxes.forEach(function(box) {
      var isSell = (box.direction==-1||box.direction=='-1');
      var spread = realAbsoluteSpreadFromPriceFloat(box.price_float, benchMidStr);
      var ticks = countPriceGridStepsForBox(box.price_float, item.price_precision, benchMidStr);
      var pctTxt = '';
      if (benchMidStr && spread && spread.loAbs && spread.hiAbs) {
        pctTxt = pctBandFromAbsSpread(spread.loAbs, spread.hiAbs, benchMidStr);
      }
      var priceLine = formatRangeDisplay(box.price_float, item.price_precision);
      html += '<tr>';
      html += '<td class="'+(isSell?'dir-sell':'dir-buy')+'">'+(isSell?'Sell':'Buy')+'</td>';
      html += '<td style="font-weight:700"><span class="editable" data-raw="'+escAttr(String(box.dom))+'" onclick="openBoxEdit('+box.box_id+',\'dom\',this)">'+box.dom+'</span></td>';
      html += '<td class="trust-ticks-cell"><span class="editable" data-raw="'+escAttr(String(box.trust_num))+'" onclick="openBoxEdit('+box.box_id+',\'trust_num\',this)">'+box.trust_num+'</span>';
      html += '<span class="ticks-n" title="步长 '+esc(tickStr)+'">'+(ticks!=null?ticks+' 档':'—')+'</span></td>';
      html += '<td class="price-float-cell"><span class="editable" data-raw="'+escAttr(String(box.price_float||''))+'" onclick="openBoxEdit('+box.box_id+',\'price_float\',this)">'+esc(priceLine)+'</span></td>';
      html += '<td class="price-usd-cell" style="white-space:normal;max-width:200px">';
      if (spread && spread.loAbs && spread.hiAbs) {
        html += '<span class="price-usd-range">'+esc(trimDecStrFixed(spread.loAbs, item.price_precision))+' – '+esc(trimDecStrFixed(spread.hiAbs, item.price_precision))+'</span>';
        html += '<div class="price-real-note">'+(spread.mode === 'pct' ? 'Mid×(配置÷100)' : '配置为绝对价')+'</div>';
      } else html += '<span style="color:var(--text3)">—</span>';
      html += '</td>';
      html += '<td style="font-size:11px;color:var(--text2)">'+esc(pctTxt||'—')+'</td>';
      html += '<td><span class="editable" data-raw="'+escAttr(String(box.number_float||''))+'" onclick="openBoxEdit('+box.box_id+',\'number_float\',this)">'+esc(box.number_float)+'</span></td>';
      html += '<td><span class="editable" data-raw="'+escAttr(String(box.change_trust_num))+'" onclick="openBoxEdit('+box.box_id+',\'change_trust_num\',this)">'+box.change_trust_num+'</span></td>';
      html += '<td><span class="editable" data-raw="'+escAttr(String(box.change_number_float||''))+'" onclick="openBoxEdit('+box.box_id+',\'change_number_float\',this)">'+esc(box.change_number_float)+'</span></td>';
      html += '<td><span class="editable" data-raw="'+escAttr(String(box.change_survival_time||''))+'" onclick="openBoxEdit('+box.box_id+',\'change_survival_time\',this)">'+esc(box.change_survival_time)+'</span></td>';
      html += '<td><label class="sw"><input type="checkbox" '+(box.status==1?'checked':'')+' onchange="quickToggle(\'box\','+box.box_id+',this.checked?1:0)"><span class="sl"></span></label></td>';
      html += '<td><button type="button" class="btn-icon" onclick="event.stopPropagation();openBoxForm('+box.box_id+')">✏️ 整行</button></td>';
      html += '</tr>';
    });
    html += '</tbody></table></div>';
  } else {
    html += '<div style="padding:20px;text-align:center;color:var(--text3)">暂无 Box 配置</div>';
  }
  html += '</div>';

  document.getElementById('detail').innerHTML = html;
  initDepthPanel(item, benchMid);
}

async function refreshEpBlock() {
  var el = document.getElementById('epBlockInner');
  if (el) el.innerHTML = '<span class="pct-hint">加载中...</span>';
  try {
    await fetchExchangePriceList();
    renderDetail();
  } catch(e) {
    if (el) el.innerHTML = '<span style="color:var(--red)">'+esc(e.message)+'</span>';
  }
}

var _lastOurDepth = null;
var _lastBnDepth = null;

async function refreshDepthNow() {
  var item = getItem(curPid);
  if (!item) return;
  var sid = item.symbol_id;
  var bnSym = String(item.symbol||'').replace(/_/g,'').toUpperCase();
  var bnBids = [], bnAsks = [];
  try {
    var ourJ = await fetch(DEPTH_OUR + sid).then(function(r){return r.json();});
    _lastOurDepth = ourJ;
    var our = extractOurBook(ourJ);
    var mid = our.mid || 0;
    if (!(mid > 0) && _lastBnDepth && _lastBnDepth.bids && _lastBnDepth.bids.length && _lastBnDepth.asks && _lastBnDepth.asks.length) {
      mid = (parseFloat(_lastBnDepth.bids[0][0]) + parseFloat(_lastBnDepth.asks[0][0])) / 2;
    }
    renderDepthBars('depthOurBars', our.bids, our.asks, 28);

    var bnJ = await fetch(BN_PROXY + encodeURIComponent(bnSym)).then(function(r){return r.json();});
    var bmid = mid;
    var rv = document.getElementById('depthRatioVal');
    if (bnJ && bnJ.bids && bnJ.asks) {
      _lastBnDepth = bnJ;
      bnBids = bnJ.bids;
      bnAsks = bnJ.asks;
      if (!bmid && bnBids.length && bnAsks.length) {
        bmid = (parseFloat(bnBids[0][0]) + parseFloat(bnAsks[0][0])) / 2;
      }
      renderDepthBars('depthBnBars', bnBids, bnAsks, 28);
      var o1 = calcBnDepth1Pct(our.bids, our.asks, bmid);
      var b1 = calcBnDepth1Pct(bnBids, bnAsks, bmid);
      var rBid = b1.bid > 0 ? o1.bid / b1.bid * 100 : null;
      var rAsk = b1.ask > 0 ? o1.ask / b1.ask * 100 : null;
      var rMin = (rBid != null && rAsk != null) ? Math.min(rBid, rAsk) : (rBid != null ? rBid : rAsk);
      if (rv) rv.textContent = rMin != null ? rMin.toFixed(1) + '%' : '—（缺数据）';
    } else {
      var elBn = document.getElementById('depthBnBars');
      if (elBn) elBn.innerHTML = '<div class="depth-legend">Binance 无此交易对或请求失败</div>';
      if (rv) rv.textContent = '—（缺币安深度）';
      if (_lastBnDepth && _lastBnDepth.bids && _lastBnDepth.asks) {
        bnBids = _lastBnDepth.bids;
        bnAsks = _lastBnDepth.asks;
      }
    }
    window._depthLastMid = bmid;
    window._depthLastOurBids = our.bids;
    window._depthLastOurAsks = our.asks;
    window._depthLastBnBids = bnBids;
    window._depthLastBnAsks = bnAsks;
    renderDepthCoverageRows(bmid, our.bids, our.asks, bnBids, bnAsks);
    renderAutonomousDepthChart(bmid, our.bids, our.asks);
  } catch(e) {
    toast('深度加载失败: '+e.message);
  }
}

function initBinanceWs(symLower) {
  if (bnWs) { try { bnWs.close(); } catch(x) {} bnWs = null; }
  var url = 'wss://stream.binance.com:9443/ws/' + symLower + '@depth@100ms';
  try {
    bnWs = new WebSocket(url);
    bnWs.onopen = function() {
      var d = document.getElementById('wsStatus');
      if (d) { d.className = 'ws-dot on'; d.title = 'Binance depth WS 已连接'; }
    };
    bnWs.onerror = bnWs.onclose = function() {
      var d = document.getElementById('wsStatus');
      if (d) { d.className = 'ws-dot err'; d.title = 'WS 断开'; }
    };
    bnWs.onmessage = function() {
      if (bnWsDebounce) return;
      bnWsDebounce = setTimeout(function() {
        bnWsDebounce = null;
        refreshDepthNow();
      }, 800);
    };
  } catch(e) {
    var d = document.getElementById('wsStatus');
    if (d) { d.className = 'ws-dot err'; d.title = 'WS 不可用'; }
  }
}

function initDepthPanel(item, benchMid) {
  stopDepthLive();
  refreshDepthNow();
  depthPollTimer = setInterval(refreshDepthNow, 4000);
  var symL = String(item.symbol||'').replace(/_/g,'').toLowerCase();
  if (symL) initBinanceWs(symL);
}

// ========== 编辑 ==========
var editCtx = {};
var strategyFormCtx = {};
var boxFormCtx = {};

function openListEdit(pid, field, el) {
  editCtx = {type:'list', pid:pid, field:field};
  document.getElementById('editTitle').textContent = '策略 #'+pid+' · '+label(LIST_LABELS,field);
  document.getElementById('editLabel').textContent = label(LIST_LABELS,field);
  var inp = document.getElementById('editInput');
  var ta = document.getElementById('editTextarea');
  var isJson = (field === 'knock_data');
  if (isJson) {
    inp.classList.add('hide');
    ta.classList.add('show');
    var row = getItem(pid);
    ta.value = row && row.knock_data != null ? String(row.knock_data) : '';
    setTimeout(function(){ ta.focus(); }, 100);
  } else {
    inp.classList.remove('hide');
    ta.classList.remove('show');
    var raw = el && el.getAttribute ? el.getAttribute('data-raw') : null;
    var cur = raw !== null ? raw : String(el.textContent||'');
    if (cur==='—') cur='';
    inp.value = cur;
    setTimeout(function(){ inp.focus(); }, 100);
  }
  document.getElementById('editMask').classList.add('open');
}

function openBoxEdit(boxId, field, el) {
  editCtx = {type:'box', box_id:boxId, field:field};
  document.getElementById('editTitle').textContent = 'Box #'+boxId+' · '+label(BOX_LABELS,field);
  document.getElementById('editLabel').textContent = label(BOX_LABELS,field);
  document.getElementById('editInput').classList.remove('hide');
  document.getElementById('editTextarea').classList.remove('show');
  var raw = el && el.getAttribute ? el.getAttribute('data-raw') : null;
  var cur = raw !== null ? raw : String(el.textContent||'').trim();
  if (field === 'price_float' || field === 'number_float' || field === 'change_number_float' || field === 'change_survival_time') {
    var bx = getBoxById(boxId);
    var st = bx ? getItem(bx.pid) : getItem(curPid);
    var prec = st && st.price_precision != null ? st.price_precision : 8;
    if (parseTwoPartRange(cur)) cur = normalizeRangeFieldValue(field, cur, prec);
  }
  document.getElementById('editInput').value = cur;
  document.getElementById('editMask').classList.add('open');
  setTimeout(function(){document.getElementById('editInput').focus();},100);
}

function closeEdit() {
  document.getElementById('editMask').classList.remove('open');
  document.getElementById('editInput').classList.remove('hide');
  document.getElementById('editTextarea').classList.remove('show');
  editCtx={};
}

async function saveEdit() {
  var btn = document.getElementById('editSaveBtn');
  btn.disabled=true; btn.textContent='保存中...';
  var val = document.getElementById('editTextarea').classList.contains('show')
    ? document.getElementById('editTextarea').value.trim()
    : document.getElementById('editInput').value;
  if (editCtx.type === 'box' && (editCtx.field === 'price_float' || editCtx.field === 'number_float' || editCtx.field === 'change_number_float' || editCtx.field === 'change_survival_time')) {
    var bx = getBoxById(editCtx.box_id);
    var st = bx ? getItem(bx.pid) : getItem(curPid);
    var prec = st && st.price_precision != null ? st.price_precision : 8;
    val = normalizeRangeFieldValue(editCtx.field, val, prec);
  }
  if (editCtx.field === 'knock_data' && val) {
    try { JSON.parse(val); } catch(e) {
      toast('❌ JSON 格式错误: '+e.message);
      btn.disabled=false; btn.textContent='💾 保存';
      return;
    }
  }
  var fd = new FormData();
  fd.append('value', val);
  if (editCtx.type==='list') {
    fd.append('action','update_list');
    fd.append('pid', editCtx.pid);
    fd.append('field', editCtx.field);
  } else {
    fd.append('action','update_box');
    fd.append('box_id', editCtx.box_id);
    fd.append('field', editCtx.field);
  }
  try {
    var r = await fetch('mm.php',{method:'POST',body:fd}).then(function(r){return r.json();});
    if (!r.ok) throw new Error(r.error);
    toast('✅ 已保存');
    closeEdit();
    loadData();
  } catch(e) { toast('❌ '+e.message); }
  btn.disabled=false; btn.textContent='💾 保存';
}

async function quickToggle(type, id, val, field) {
  field = field || 'status';
  var fd = new FormData();
  fd.append('action', type==='list'?'update_list':'update_box');
  fd.append('field', field);
  fd.append('value', val);
  if (type==='list') fd.append('pid',id); else fd.append('box_id',id);
  try {
    var r = await fetch('mm.php',{method:'POST',body:fd}).then(function(r){return r.json();});
    if (!r.ok) throw new Error(r.error);
    toast('✅ 已更新');
    loadData();
  } catch(e) { toast('❌ '+e.message); }
}

var BOX_FORM_FIELDS = [
  ['direction','方向 direction（1=bid / -1=ask）','number'],
  ['dom','层 dom','number'],
  ['trust_num','委笔数 trust_num','number'],
  ['price_float','价格区间 price_float','text'],
  ['number_float','固量区间 number_float','text'],
  ['change_trust_num','变笔数 change_trust_num','number'],
  ['change_number_float','变量区间 change_number_float','text'],
  ['change_survival_time','过期时间 change_survival_time','text'],
  ['status','开关 status（0关 1开）','number'],
];

function openStrategyForm(pid) {
  var item = getItem(pid);
  if (!item) return;
  strategyFormCtx = { pid: pid };
  document.getElementById('sfTitle').textContent = '编辑策略参数 · PID '+pid;
  var g = document.getElementById('strategyFormGrid');
  var html = '';
  STRATEGY_FORM_FIELDS.forEach(function(row) {
    var k = row[0], lbl = row[1], typ = row[2];
    var v = item[k];
    if (v === undefined || v === null) v = '';
    var extra = (k === 'price_precision') ? ' min="0" max="18"' : '';
    html += '<div class="form-row"><label>'+esc(lbl)+'</label><input type="'+(typ==='number'?'number':'text')+'" data-field="'+escAttr(k)+'" value="'+escAttr(String(v))+'"'+extra+'></div>';
  });
  g.innerHTML = html;
  var taRow = document.createElement('div');
  taRow.className = 'form-row';
  var lab = document.createElement('label');
  lab.textContent = 'knock_data（JSON）';
  var ta = document.createElement('textarea');
  ta.setAttribute('data-field', 'knock_data');
  ta.rows = 10;
  ta.value = item.knock_data != null ? String(item.knock_data) : '';
  taRow.appendChild(lab);
  taRow.appendChild(ta);
  g.appendChild(taRow);
  document.getElementById('strategyFormMask').classList.add('open');
}

function closeStrategyForm() {
  document.getElementById('strategyFormMask').classList.remove('open');
  strategyFormCtx = {};
}

async function saveStrategyForm() {
  var pid = strategyFormCtx.pid;
  if (!pid) return;
  var btn = document.getElementById('strategyFormSave');
  btn.disabled = true;
  btn.textContent = '保存中...';
  var g = document.getElementById('strategyFormGrid');
  var fields = {};
  g.querySelectorAll('[data-field]').forEach(function(inp) {
    var k = inp.getAttribute('data-field');
    if (!k) return;
    fields[k] = inp.value;
  });
  if (fields.knock_data !== undefined && String(fields.knock_data).trim()) {
    try { JSON.parse(fields.knock_data); } catch(e) {
      toast('❌ knock_data JSON 无效: '+e.message);
      btn.disabled = false;
      btn.textContent = '💾 保存全部';
      return;
    }
  }
  var fd = new FormData();
  fd.append('action', 'update_list_row');
  fd.append('pid', pid);
  fd.append('fields', JSON.stringify(fields));
  try {
    var r = await fetch('mm.php', { method: 'POST', body: fd }).then(function(r){ return r.json(); });
    if (!r.ok) throw new Error(r.error);
    toast('✅ 策略参数已保存');
    closeStrategyForm();
    loadData();
  } catch(e) { toast('❌ '+e.message); }
  btn.disabled = false;
  btn.textContent = '💾 保存全部';
}

function openBoxForm(boxId) {
  var box = getBoxById(boxId);
  if (!box) { toast('未找到 Box'); return; }
  boxFormCtx = { box_id: boxId };
  document.getElementById('bfTitle').textContent = '编辑 Box #'+boxId+' · PID '+String(box.pid);
  var g = document.getElementById('boxFormGrid');
  var html = '';
  var st = getItem(box.pid);
  var prec = st && st.price_precision != null ? st.price_precision : 8;
  BOX_FORM_FIELDS.forEach(function(row) {
    var k = row[0], lbl = row[1], typ = row[2];
    var v = box[k];
    if (v === undefined || v === null) v = '';
    if (BOX_RANGE_SPLIT_FIELDS[k]) {
      var norm = String(v);
      if (parseTwoPartRange(norm.replace(/\s/g, ''))) {
        norm = normalizeRangeFieldValue(k, norm, prec);
      }
      var parts = splitRangePartsLoHi(norm);
      html += '<div class="form-row form-row-range" data-range-field="'+escAttr(k)+'">';
      html += '<label>'+esc(lbl)+'</label>';
      html += '<div class="range-pair">';
      html += '<input type="text" inputmode="decimal" autocomplete="off" data-range-part="lo" placeholder="左端（小）" value="'+escAttr(parts.lo)+'">';
      html += '<span class="range-sep">—</span>';
      html += '<input type="text" inputmode="decimal" autocomplete="off" data-range-part="hi" placeholder="右端（大）" value="'+escAttr(parts.hi)+'">';
      html += '</div>';
      if (k === 'price_float') {
        html += '<p class="form-range-foot" id="boxFormPriceReal"></p>';
      }
      html += '</div>';
    } else {
      html += '<div class="form-row"><label>'+esc(lbl)+'</label><input type="'+(typ==='number'?'number':'text')+'" data-field="'+escAttr(k)+'" value="'+escAttr(String(v))+'"></div>';
    }
  });
  g.innerHTML = html;
  var ep = st ? getEpEntry(st.symbol_id) : null;
  var bmStr = st && ep ? pickBenchMidStr(ep, st.benchmark_exchange) : '';
  setupBoxFormPriceRealRow(prec, bmStr);
  document.getElementById('boxFormMask').classList.add('open');
}

function closeBoxForm() {
  document.getElementById('boxFormMask').classList.remove('open');
  boxFormCtx = {};
}

async function saveBoxForm() {
  var bid = boxFormCtx.box_id;
  if (!bid) return;
  var btn = document.getElementById('boxFormSave');
  btn.disabled = true;
  btn.textContent = '保存中...';
  var g = document.getElementById('boxFormGrid');
  var fields = {};
  var bx = getBoxById(bid);
  var st = bx ? getItem(bx.pid) : getItem(curPid);
  var prec = st && st.price_precision != null ? st.price_precision : 8;

  var rangeRows = g.querySelectorAll('.form-row-range[data-range-field]');
  for (var ri = 0; ri < rangeRows.length; ri++) {
    var row = rangeRows[ri];
    var fk = row.getAttribute('data-range-field');
    var loInp = row.querySelector('input[data-range-part="lo"]');
    var hiInp = row.querySelector('input[data-range-part="hi"]');
    if (!loInp || !hiInp) continue;
    var merged = mergeBoxRangeField(loInp.value, hiInp.value, fk, prec);
    if (merged === null) {
      btn.disabled = false;
      btn.textContent = '💾 保存';
      return;
    }
    fields[fk] = merged;
  }

  g.querySelectorAll('input[data-field],textarea[data-field]').forEach(function(inp) {
    var k = inp.getAttribute('data-field');
    if (!k) return;
    fields[k] = inp.value;
  });

  ['price_float', 'number_float', 'change_number_float', 'change_survival_time'].forEach(function(k) {
    if (Object.prototype.hasOwnProperty.call(fields, k) && fields[k] != null) fields[k] = String(fields[k]);
  });

  var fd = new FormData();
  fd.append('action', 'update_box_row');
  fd.append('box_id', bid);
  fd.append('fields', JSON.stringify(fields));
  try {
    var r = await fetch('mm.php', { method: 'POST', body: fd }).then(function(r){ return r.json(); });
    if (!r.ok) throw new Error(r.error);
    toast('✅ Box 已保存');
    closeBoxForm();
    loadData();
  } catch(e) { toast('❌ '+e.message); }
  btn.disabled = false;
  btn.textContent = '💾 保存';
}

function toast(msg) {
  var t=document.getElementById('toast');
  t.textContent=msg; t.classList.add('show');
  setTimeout(function(){t.classList.remove('show');},2000);
}

loadData();
</script>
</body>
</html>
