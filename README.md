# Monitor 监控工具箱

加密货币现货做市监控工具集。

**在线文档：** https://kary2999.github.io/monitor/

## 目录

- [界面预览](#界面预览)
- [快速开始](#快速开始)
- [使用说明](#使用说明)
- [权限配置（ACL）](#权限配置acl)
- [Chrome 扩展](#chrome-扩展)
- [项目结构](#项目结构)
- [生产部署](#生产部署)
- [开发规则](#开发规则)
- [维护](#维护)

---

## 界面预览

> 截图存放于 `docs/screenshots/`，由 `tools/capture_screenshots.sh` 自动生成。

| 模块 | 预览 | 说明 |
|------|------|------|
| 铺单监控 | ![铺单监控](docs/screenshots/index.png) | 现货问题检测、价格偏差、盘口差、深度占比、委托超时 |
| 业务服务监控 | ![业务服务监控](docs/screenshots/services.png) | 后台 ZScript 进程状态（✅ 运行中 / ❌ 失败） |
| 工具箱 | ![工具箱](docs/screenshots/tools.png) | 价格面板、深度观察、WebSocket、翻译、开发者工具 |
| 铺单配置 | ![铺单配置](docs/screenshots/mm.png) | 管理铺单策略：深度档位、价格源、K 值 |
| MM Pro 看板 | ![MM Pro](docs/screenshots/mm_pro.png) | 深色主题实验版，适合大屏监控 |
| Maker 挂单 | ![Maker 挂单工具](docs/screenshots/trader_tool.png) | Maker 侧挂单操作 |
| 未授权引导 | ![欢迎页](docs/screenshots/welcome.png) | IP 未在白名单时显示，可复制 IP 申请权限 |

---

## 快速开始

### 环境要求

- PHP 8.3+（本地开发可用较低版本，生产建议 8.3）
- 服务器需能访问 Binance API 及业务接口

### 本地启动

```bash
# 1. 克隆
git clone https://github.com/kary2999/monitor.git
cd monitor

# 2. 初始化
cp acl.json.example acl.json
echo '{"status":"idle"}' > agent_status.json
echo '{}' > token_usage.json
./install-hooks.sh          # 可选：启用 commit 前自动 bump 版本号

# 3. 启动
php -S localhost:8080 -t .

# 4. 访问
open http://localhost:8080/index.php
```

本地默认**不校验 IP**（`acl.json` 未设置 `"require_ip_acl": true` 时，全员 root 权限）。

### 本地入口

| 页面 | 地址 |
|------|------|
| 铺单监控 | http://localhost:8080/index.php |
| 业务服务监控 | http://localhost:8080/services.php |
| 工具箱 | http://localhost:8080/tools.php |
| 铺单配置 | http://localhost:8080/mm.php |
| MM Pro 看板 | http://localhost:8080/mm_pro.php |
| Maker 挂单 | http://localhost:8080/trader_tool.php |
| MySQL 管理 | http://localhost:8080/mysql.php |
| 权限管理 | http://localhost:8080/acl.php |
| API 文档 | http://localhost:8080/api-docs.html |

---

## 使用说明

### 顶部导航

各页面顶部 Tab 由 `panel_tabs.php` 统一渲染：

| Tab | 路径 | 说明 |
|-----|------|------|
| 📊 铺单监控 | `index.php` | 主监控面板，现货健康度检测 |
| 🖥 业务服务监控 | `services.php` | 后台进程 PID / ping / 内存 |
| 🛠 工具箱 | `tools.php` | 价格 / 深度 / WS / 翻译等子工具 |
| 🔌 Skills | `skills.php` | OpenClaw Skills 管理（需服务器 CLI） |
| 🗄️ MySQL | `mysql.php` | 类 phpMyAdmin 的 Web 数据库管理 |
| ⚙️ 铺单配置 | `mm.php` | 现货深度铺单策略配置 |
| 🚀 MM Pro | `mm_pro.php` | 深色深度看板（与 mm.php 并行） |
| 📈 Maker 挂单 | `trader_tool.php` | Maker 挂单操作 |
| 🔐 权限管理 | `acl.php` | IP 白名单管理（仅 root IP 可见） |

### 铺单监控（index.php）

**常用操作：**

| 操作 | 说明 |
|------|------|
| 自动刷新 | 顶部设置 30s / 1min 等间隔 |
| 搜索 / 筛选 | 按交易对名、标签（异常 / 警告 / 正常 / 自主做市）过滤 |
| 排序 | 点击「评分排序」，可切换升 / 降序 |
| 主题 | 🌙 切换深 / 浅色 |
| Agent | 右下角 🤖 浮标，查看 / 切换 Agent 忙闲状态 |
| 卡片详情 | 点击卡片查看评分详情、交易所对比 |

**状态颜色：** 🟢 正常 · 🟡 警告 · 🔴 异常

**数据来源：** 业务接口 `app.nn88zl.com/spot/read`；Binance 深度走 PHP 服务端代理（`?proxy=bn_depth&symbol=BTCUSDT`），避免浏览器 CORS。

### 业务服务监控（services.php）

- 拉取 `showCmdList` 接口，展示 ZScript 进程列表
- 显示：主机名、IP、PID、ping 秒数、运行时长、内存占用
- ✅ 运行中 / ❌ 失败，按进程类型、主机分组统计

### 工具箱（tools.php）

左侧菜单切换子工具，iframe 懒加载（show / hide，不重复 reload）：

| 子工具 | 路径 | 说明 |
|--------|------|------|
| 现货查问题 | `tools/debug.php` | 输入 `channel_user_id` / `channel_id` 查用户；`user_id` 对账 |
| 价格面板 | `tools/price.php` | 多交易所实时价格对比 |
| 深度观察 | `tools/depth.php` | 本平台 vs 外部交易所深度叠加 |
| WebSocket | `tools/ws.php` | WS 连接测试 |
| 多语言翻译 | `tools/translate.php` | lang_tag 翻译 |
| 开发者工具 | `tools/devtools.php` | 精度计算、编码转换等 |
| 金融卡 SKU | `sku-export.html` | SKU 导出 |

### 铺单配置（mm.php）/ MM Pro（mm_pro.php）

- **mm.php**：左侧策略列表 + 右侧详情，管理深度档位、价格源、K 值
- **mm_pro.php**：复用 `mm_app.js` 业务逻辑，深色 HUD + 阶梯深度布局
- 数据接口：`mm_api.php`；前端逻辑：`mm_app.js`

### Maker 挂单工具（trader_tool.php）

- 页面壳 + `assets/trader_tool.js`
- 数据接口：`trader_tool_api.php`
- 需 ACL 授权后使用

### MySQL 管理（mysql.php）

- 多连接管理（连接信息存浏览器 localStorage）
- 表浏览、CRUD、SQL 执行
- 安全限制：禁止 DROP / TRUNCATE；DELETE / UPDATE 必须带 WHERE

### Skills 管理（skills.php）

- 查看本地 Skills 状态、搜索市场并安装
- 依赖服务器已安装 `clawhub-install`、`openclaw-skills-list` 等 CLI
- **仅生产服务器可用**，本地一般无对应命令

---

## 权限配置（ACL）

### 开启白名单

生产环境编辑 `acl.json`：

```json
{
    "require_ip_acl": true,
    "root_ips": ["管理员IP"],
    "permissions": {
        "127.0.0.1": {
            "role": "root",
            "name": "admin",
            "tools": ["*"]
        }
    }
}
```

### 字段说明

| 字段 | 说明 |
|------|------|
| `require_ip_acl` | `true` 时启用 IP 白名单；不设或为 `false` 时全员开放 |
| `root_ips` | 管理员 IP 列表，可访问「权限管理」页 |
| `permissions` | 各 IP 的角色和可访问工具 |
| `role` | `root` / `full` / `limited` / `guest` |
| `tools` | `["*"]` 表示全部工具；也可限定如 `["price","depth"]` |

未授权 IP 访问时跳转 `welcome.html`，页面显示当前 IP 供复制申请。

也可通过 Web 界面 `acl.php`（需 root IP）添加 / 删除白名单。

---

## Chrome 扩展

1. Chrome → 扩展程序 → 开发者模式 → **加载已解压的扩展程序**
2. 选择项目内 `extension/` 目录
3. 点击扩展图标快速跳转：铺单监控、服务状态、工具箱、深度观察、价格面板

> 扩展内 URL 默认指向生产服务器（`34.84.1.127`），本地使用需修改 `extension/popup.html` / `popup.js`。

也可直接使用根目录 `monitor-extension.zip` 打包安装。

---

## 项目结构

```
monitor/
├── index.php              # 铺单监控（主面板）
├── services.php           # 业务服务监控
├── tools.php              # 工具箱入口
├── skills.php             # Skills 管理
├── mysql.php              # MySQL 管理
├── mm.php                 # 现货深度铺单配置
├── mm_pro.php             # MM Pro 深度看板
├── mm_api.php             # 铺单配置 API
├── mm_app.js              # 铺单配置前端逻辑
├── trader_tool.php        # Maker 挂单工具
├── trader_tool_api.php    # Maker 挂单 API
├── acl.php                # 权限管理 Web 界面
├── acl_check.php          # 权限校验模块
├── acl.json.example       # ACL 配置模板
├── panel_tabs.php         # 顶部导航（单一来源）
├── cron_update_status.php # Agent 状态定时重置
├── api-docs.html          # API 文档
├── welcome.html           # 未授权引导页
├── docs/screenshots/      # README 界面截图
├── tools/                 # 工具子模块
│   ├── debug.php          # 现货查问题
│   ├── price.php          # 价格查询
│   ├── depth.php          # 深度查询
│   ├── ws.php             # WebSocket 测试
│   ├── translate.php      # 翻译工具
│   ├── devtools.php       # 开发者工具
│   ├── common.php         # 公共函数
│   └── capture_screenshots.sh  # 截图脚本
├── assets/                # JS / CSS 库（本地化，禁 CDN）
│   ├── chart.min.js
│   ├── pako.min.js
│   └── trader_tool.js
├── extension/             # Chrome 扩展
└── install-hooks.sh       # Git pre-commit hook 安装
```

---

## 生产部署

### 启动步骤

```bash
git clone https://github.com/kary2999/monitor.git /var/www/html/monitor

chown -R www-data:www-data /var/www/html/monitor
chmod 755 /var/www/html/monitor

cp acl.json.example acl.json
# 编辑 acl.json，设置 require_ip_acl 和 permissions

echo '{"status":"idle"}' > agent_status.json
echo '{}' > token_usage.json
chown www-data:www-data agent_status.json token_usage.json

# 访问 http://your-server/monitor/
```

### Apache

```apache
<Directory /var/www/html/monitor>
    AllowOverride All
    Require all granted
</Directory>
```

### Nginx

```nginx
server {
    listen 80;
    server_name your-server.com;
    root /var/www/html;
    index index.php index.html;

    location /monitor {
        try_files $uri $uri/ /monitor/index.php?$query_string;
    }

    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/var/run/php/php8.3-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        include fastcgi_params;
    }

    # 禁止访问敏感文件
    location ~ /monitor/(acl\.json|token_usage\.json|agent_status\.json)$ {
        deny all;
        return 404;
    }

    location ~ /\.ht {
        deny all;
    }
}
```

```bash
nginx -t && systemctl reload nginx
```

---

## 开发规则

- JS 库本地化到 `assets/`，禁止 CDN 引用
- 多 iframe 用 show / hide 切换，禁止反复 reload
- Binance API 走 PHP 服务端代理，避免 CORS
- PHP 8.3 语法
- 敏感配置（`acl.json`）和业务运行时文件不入 Git

---

## 维护

### Cron（可选）

```bash
# Agent 状态超时自动重置（每 5 分钟）
*/5 * * * * php /var/www/html/monitor/cron_update_status.php
```

### Git Hooks

```bash
./install-hooks.sh
```

启用后，每次 `git commit` 前自动执行 `tools/bump_mm_version.php`，递增 `mm.php` 中的 `MM_UI_VERSION` 并暂存。

### 更新 README 截图

```bash
# 首次安装 Playwright 浏览器
npx playwright install chromium

# 启动 PHP 服务后执行
php -S localhost:8080 -t . &
./tools/capture_screenshots.sh
```

截图输出到 `docs/screenshots/`，README 界面预览章节自动引用。
