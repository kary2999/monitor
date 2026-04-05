# Monitor 监控工具箱

加密货币现货做市监控工具集。

## 部署

### 环境要求
- PHP 8.3+
- Apache/Nginx（需启用 mod_rewrite）
- 服务器需能访问 Binance API

### 启动步骤

1. **克隆项目**
```bash
git clone https://github.com/kary2999/monitor.git /var/www/html/monitor
```

2. **配置权限**
```bash
chown -R www-data:www-data /var/www/html/monitor
chmod 755 /var/www/html/monitor
```

3. **创建配置文件**
```bash
# ACL 配置（访问控制）
cp acl.json.example acl.json
# 编辑 acl.json 添加允许的 IP/用户

# Agent 状态文件
echo '{"status":"idle"}' > agent_status.json
chown www-data:www-data agent_status.json
```

4. **Apache 配置**
确保 `.htaccess` 生效，或在 vhost 中配置：
```apache
<Directory /var/www/html/monitor>
    AllowOverride All
    Require all granted
</Directory>
```

5. **访问**
```
http://your-server/monitor/
```

## 功能模块

| 工具 | 说明 |
|------|------|
| index.php | 主面板/现货问题检测 |
| tools.php | 工具集（价格/深度/WS/翻译） |
| skills.php | 技能管理 |
| services.php | 服务状态 |
| mysql.php | 数据库管理 |
| token_usage.php | Token 用量统计 |

## 规则
- JS 库本地化到 `assets/`
- 多 iframe 用 show/hide 切换
- Binance API 走服务端代理（避免 CORS）

## Cron 任务（可选）
```bash
# Agent 状态自动维护
*/5 * * * * php /var/www/html/monitor/cron_update_status.php
```
