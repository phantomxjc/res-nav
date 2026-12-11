<?php
/**
 * 字符集一键修复脚本
 * --------------------------------------------------------------------------
 * 用途：早期版本建表时 settings 表漏写了 DEFAULT CHARSET=utf8mb4，
 *       导致写入的中文被 MySQL 强制转成 "?"（满屏 ????? 的元凶）。
 *       本脚本把所有表统一转为 utf8mb4，彻底杜绝此类乱码。
 *
 * 用法：
 *   1. 把整个 res-nav 重新上传到 InfinityFree（覆盖）
 *   2. 浏览器访问  你的域名/tools/fix_charset.php
 *   3. 看到全部 [成功] 后，进后台「站点设置」重新填写中文并保存
 *   4. 删除本文件（tools/fix_charset.php）以防被他人访问
 *
 * 注意：已经变成 "?" 的旧数据无法找回，必须重新填一次；但转完字符集后
 *       新写入的数据就是正常中文了。
 */
header('Content-Type: text/html; charset=utf-8');
// config.php 缺失时不能致命（否则整页 500、且无法自愈）；
// 改为「存在才加载」，常量兜底由 includes/db.php 统一负责
if (is_file(__DIR__ . '/../config.php')) {
    require_once __DIR__ . '/../config.php';
}
require_once __DIR__ . '/../includes/db.php';

$tables = ['categories', 'resources', 'resource_links', 'orders', 'settings', 'admins'];
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<title>字符集修复工具</title>
</head>
<body style="font-family:-apple-system,'Microsoft YaHei',sans-serif;padding:40px;max-width:680px;margin:auto;color:#1e293b;">
<h2>字符集修复工具</h2>
<p>本工具把全部数据表转换为 <code>utf8mb4</code>，解决后台设置项显示 <code>??????</code> 的问题。</p>
<hr>
<?php
$allOk = true;
foreach ($tables as $t) {
    try {
        db()->exec("ALTER TABLE `$t` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        echo "<p style='color:#047857;'>[成功] 表 <b>$t</b> 已转为 utf8mb4</p>";
    } catch (Exception $e) {
        $allOk = false;
        echo "<p style='color:#dc2626;'>[失败] 表 <b>$t</b>：" . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . "</p>";
    }
}
?>
<hr>
<?php if ($allOk): ?>
<p><b>修复完成。</b></p>
<p>由于错误字符集已经把此前的中文永久转成了 <code>?</code>（写入时即损坏，无法还原），
   请前往后台「站点设置」<b>重新填写</b>站点名称、副标题等中文项并保存，
   之后即可正常显示。</p>
<p style="color:#64748b;">安全提示：修复完成后，请删除 <code>tools/fix_charset.php</code> 这个文件。</p>
<?php else: ?>
<p style="color:#dc2626;">部分表修复失败，请检查数据库账号是否有 ALTER 权限，或手动执行上述 SQL。</p>
<?php endif; ?>
</body>
</html>
