#!/bin/sh
# 启用后：每次 git commit 前自动执行 tools/bump_mm_version.php 递增 MM_UI_VERSION 并暂存 mm.php
set -e
ROOT="$(cd "$(dirname "$0")" && pwd)"
cd "$ROOT"
git config core.hooksPath .githooks
chmod +x .githooks/pre-commit 2>/dev/null || true
echo "已设置 core.hooksPath=.githooks；之后每次提交将自动递增 mm.php 中的 MM_UI_VERSION。"
