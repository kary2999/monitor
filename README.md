# Monitor 监控工具箱

加密货币现货做市监控工具集。

## 项目结构

```
monitor/
├── index.php           # 铺单监控（主面板）
├── services.php        # 业务服务监控
├── tools.php           # 工具箱入口
├── skills.php          # Skills 管理
├── mysql.php           # MySQL 管理
├── token_usage.php     # Token 消耗统计
├── acl.php             # 权限管理
├── acl_check.php       # 权限校验
├── tools/              # 工具子模块
│   ├── price.php       # 价格查询
│   ├── depth.php       # 深度查询
│   ├── ws.php          # WebSocket 测试
│   ├── translate.php   # 翻译工具
│   ├── mysql.php       # MySQL 工具
│   └── common.php      # 公共函数
├── assets/             # JS 库（本地化）
│   ├── chart.min.js
│   └── pako.min.js
├── extension/          # Chrome 扩展
└── scripts/            # 脚本
```

## 部署

### 环境要求
- PHP 8.3+
- Apache 或 Nginx
- 服务器需能访问 Binance API

### 启动步骤

```bash
# 1. 克隆
git clone https://github.com/kary2999/monitor.git /var/www/html/monitor

# 2. 权限
chown -R www-data:www-data /var/www/html/monitor
chmod 755 /var/www/html/monitor

# 3. 配置 ACL
cp acl.json.example acl.json
# 编辑 acl.json 添加允许的 IP

# 4. 创建运行时文件
echo '{"status":"idle"}' > agent_status.json
echo '{}' > token_usage.json
chown www-data:www-data agent_status.json token_usage.json

# 5. 访问
# http://your-server/monitor/
```

### Apache 配置
```apache
<Directory /var/www/html/monitor>
    AllowOverride All
    Require all granted
</Directory>
```

### Nginx 配置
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

重载配置：
```bash
nginx -t && systemctl reload nginx
```

## 功能说明

| 模块 | 路径 | 说明 |
|------|------|------|
| 铺单监控 | index.php | 现货问题检测、订单监控 |
| 服务监控 | services.php | 业务服务状态 |
| 工具箱 | tools.php | 价格/深度/WS/翻译 |
| Skills | skills.php | 技能配置管理 |
| MySQL | mysql.php | 数据库操作 |
| Token | token_usage.php | API Token 用量 |
| 权限 | acl.php | IP/用户访问控制 |

## 开发规则
- JS 库本地化到 `assets/`
- 多 iframe 用 show/hide 切换
- Binance API 走服务端代理（避免 CORS）
- PHP 8.3 语法

## Cron（可选）
```bash
# Agent 状态自动重置
*/5 * * * * php /var/www/html/monitor/cron_update_status.php
```
