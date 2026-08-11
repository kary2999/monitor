#!/bin/sh
# 抓取各模块界面截图 → docs/screenshots/
# 前置：php -S localhost:8080 -t . （或设置 MONITOR_BASE_URL）
set -e
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
OUT="$ROOT/docs/screenshots"
BASE="${MONITOR_BASE_URL:-http://localhost:8080}"
mkdir -p "$OUT"

shot() {
  file="$1"
  path="$2"
  wait_ms="$3"
  echo "→ $file"
  npx playwright screenshot --full-page --wait-for-timeout "$wait_ms" "${BASE}${path}" "$OUT/$file"
}

shot welcome.png      /welcome.html      1500
shot index.png        /index.php         12000
shot services.png     /services.php      5000
shot tools.png        /tools.php         3000
shot mm.png           /mm.php            5000
shot mm_pro.png       /mm_pro.php        5000
shot trader_tool.png  /trader_tool.php   3000

echo "完成：$OUT"
