#!/usr/bin/env php
<?php
/**
 * 递增 mm.php 中的 MM_UI_VERSION（语义化 x.y.z）。
 *
 * 用法：
 *   php tools/bump_mm_version.php          # 修订号 +1（1.5.0 → 1.5.1）
 *   php tools/bump_mm_version.php minor    # 次版本 +1，修订归零
 *   php tools/bump_mm_version.php major    # 主版本 +1，其余归零
 *
 * 每次提交都要动版本时，在本仓库执行一次 ./install-hooks.sh（或 git config --local core.hooksPath .githooks）。
 * 若全局已设 core.hooksPath=~/.git-hooks，必须用 --local 指向本仓库 .githooks，否则自动升版不会执行。
 */
declare(strict_types=1);

$root = dirname(__DIR__);
$mm = $root . '/mm.php';
if (!is_readable($mm)) {
    fwrite(STDERR, "找不到可读文件: {$mm}\n");
    exit(1);
}

$raw = file_get_contents($mm);
if ($raw === false) {
    fwrite(STDERR, "读取 mm.php 失败\n");
    exit(1);
}

if (!preg_match("/define\\s*\\(\\s*'MM_UI_VERSION'\\s*,\\s*'([0-9]+\\.[0-9]+\\.[0-9]+)'\\s*\\)/", $raw, $m)) {
    fwrite(STDERR, "在 mm.php 中未找到 define('MM_UI_VERSION', 'x.y.z')\n");
    exit(1);
}

$old = $m[1];
$parts = array_map('intval', explode('.', $old));
$major = $parts[0] ?? 0;
$minor = $parts[1] ?? 0;
$patch = $parts[2] ?? 0;

$mode = $argv[1] ?? 'patch';
if ($mode === 'major') {
    $major++;
    $minor = 0;
    $patch = 0;
} elseif ($mode === 'minor') {
    $minor++;
    $patch = 0;
} elseif ($mode === 'patch') {
    $patch++;
} else {
    fwrite(STDERR, "未知模式: {$mode}（可用 patch|minor|major）\n");
    exit(1);
}

$new = "{$major}.{$minor}.{$patch}";
$raw2 = preg_replace(
    "/define\\s*\\(\\s*'MM_UI_VERSION'\\s*,\\s*'[0-9]+\\.[0-9]+\\.[0-9]+'\\s*\\)/",
    "define('MM_UI_VERSION', '{$new}')",
    $raw,
    1
);

if ($raw2 === null || $raw2 === $raw) {
    fwrite(STDERR, "替换 MM_UI_VERSION 失败\n");
    exit(1);
}

if (file_put_contents($mm, $raw2) === false) {
    fwrite(STDERR, "写入 mm.php 失败\n");
    exit(1);
}

echo "MM_UI_VERSION: {$old} → {$new}\n";
