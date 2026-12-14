<?php
/**
 * 字符集修复工具（SQLite 版）
 * --------------------------------------------------------------------------
 * 本站已改用 SQLite 单文件数据库，SQLite 原生 UTF-8，不存在 MySQL 的
 * "中文变 ?????" 字符集问题，因此本工具无需执行任何操作。
 * 保留此文件仅为兼容旧链接，访问会给出提示；用完可直接删除。
 */
header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head><meta charset="utf-8"><title>字符集检查</title></head>
<body style="font-family:-apple-system,'Microsoft YaHei',sans-serif;padding:40px;max-width:680px;margin:auto;color:#1e293b;">
<h2>字符集检查</h2>
<p>本站现已使用 <b>SQLite</b> 数据库，原生 UTF-8 编码，不存在 MySQL 的中文乱码问题，<b>无需执行字符集转换</b>。</p>
<p style="color:#047857;">✔ 无需操作。为确保安全，可删除本文件 <code>tools/fix_charset.php</code>。</p>
<p><a href="../index.php" style="color:#4e6ef2;">返回首页</a></p>
</body>
</html>
