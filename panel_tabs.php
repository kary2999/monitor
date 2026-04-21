<?php
declare(strict_types=1);

/**
 * 面板顶部选项卡 — 单一来源，各业务页 require 后调用 render_panel_tabs()
 *
 * @param string $active 当前高亮项 id：index|services|tools|skills|mysql|go|mm|trader_tool|acl
 * @param array  $aclPerm checkIpPermission() 返回值，用于 root 显示「权限管理」
 * @param string $wrapperClass 外层 div 的 class：tab-nav（index/mm/services/mysql）、tab-nav-top（tools）、nav（skills）
 */
function panel_tabs_items(): array
{
    return [
        ['id' => 'index', 'href' => 'index.php', 'label' => '📊 铺单监控'],
        ['id' => 'services', 'href' => 'services.php', 'label' => '🖥 业务服务监控'],
        ['id' => 'tools', 'href' => 'tools.php', 'label' => '🛠 工具箱'],
        ['id' => 'skills', 'href' => 'skills.php', 'label' => '🔌 Skills'],
        ['id' => 'mysql', 'href' => 'mysql.php', 'label' => '🗄️ MySQL'],
        ['id' => 'go', 'href' => '/golang/', 'label' => '🐹 Go学习'],
        ['id' => 'mm', 'href' => 'mm.php', 'label' => '⚙️ 现货深度铺单配置'],
        ['id' => 'mm_pro', 'href' => 'mm_pro.php', 'label' => '🚀 MM Pro 深度看板'],
        ['id' => 'trader_tool', 'href' => 'trader_tool.php', 'label' => '📈 Maker 挂单工具'],
        ['id' => 'acl', 'href' => 'acl.php', 'label' => '🔐 权限管理', 'root_only' => true],
    ];
}

function render_panel_tabs(string $active, array $aclPerm, string $wrapperClass = 'tab-nav'): void
{
    $isRoot = !empty($aclPerm['is_root']);
    $wc = preg_replace('/[^a-zA-Z0-9_\- ]/', '', $wrapperClass);
    if ($wc === '') {
        $wc = 'tab-nav';
    }
    echo '<div class="' . htmlspecialchars($wc, ENT_QUOTES, 'UTF-8') . '">';
    foreach (panel_tabs_items() as $item) {
        if (!empty($item['root_only']) && !$isRoot) {
            continue;
        }
        $isItemActive = ($item['id'] === $active);
        $cls = $isItemActive ? ' class="active"' : '';
        $href = htmlspecialchars($item['href'], ENT_QUOTES, 'UTF-8');
        $label = htmlspecialchars($item['label'], ENT_QUOTES, 'UTF-8');
        echo '<a href="' . $href . '"' . $cls . '>' . $label . '</a>';
    }
    echo '</div>';
}
