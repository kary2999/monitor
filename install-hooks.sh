#!/bin/sh
# 启用后：每次 git commit 前自动执行 tools/bump_mm_version.php 递增 MM_UI_VERSION 并暂存 mm.php
# 必须使用 --local：否则会与全局 core.hooksPath（如 ~/.git-hooks）冲突，导致本仓库的 .githooks/pre-commit 根本不执行。
set -e
ROOT="$(cd "$(dirname "$0")" && pwd)"
cd "$ROOT"
git config --local core.hooksPath .githooks
chmod +x .githooks/pre-commit 2>/dev/null || true
echo "已设置本仓库 core.hooksPath=.githooks（覆盖全局）。验证：git config --show-origin --get core.hooksPath"
