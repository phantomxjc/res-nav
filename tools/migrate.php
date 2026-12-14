<?php
/**
 * 数据库迁移工具（仅用于「已安装但未重装」的旧库）
 * --------------------------------------------------------------------
 * 作用：
 *   1. 给 resource_links 表补上 code 字段（新版本后台需要存提取码）
 *   2. 顺手把所有表统一转成 utf8mb4，杜绝中文变 ???? 的隐患
 * 用法：浏览器访问 https://你的域名/tools/migrate.php
 * 完成后务必删除本文件（防止被他人访问）。
 */
// config.php 缺失时不能致命（否则整页 500、且无法自愈）；
// 改为「存在才加载」，常量兜底由 includes/db.php 统一负责
if (is_file(__DIR__ . '/../config.php')) {
    require __DIR__ . '/../config.php';
}
require __DIR__ . '/../includes/functions.php';

header('Content-Type: text/html; charset=UTF-8');
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>数据库迁移 - 资源站</title>
<link rel="stylesheet" href="../assets/style.css">
</head>
<body>
<div class="login-box">
  <h2 style="margin-top:0;color:#2563eb;">数据库迁移工具</h2>
  <?php
  try {
      $pdo = db();

      // 1. 补 code 字段（SQLite 用 PRAGMA 探测）
      if (table_has_col('resource_links', 'code')) {
          echo '<div class="notice ok">resource_links 已含 code 字段，跳过。</div>';
      } else {
          $pdo->exec("ALTER TABLE resource_links ADD COLUMN code VARCHAR(32) NULL");
          echo '<div class="notice ok">已为 resource_links 添加 code 字段。</div>';
      }

      // 1.5 补 wechat_url 字段（公众号推文链接，新版本后台需要）
      if (table_has_col('resources', 'wechat_url')) {
          echo '<div class="notice ok">resources 已含 wechat_url 字段，跳过。</div>';
      } else {
          $pdo->exec("ALTER TABLE resources ADD COLUMN wechat_url VARCHAR(600) NULL");
          echo '<div class="notice ok">已为 resources 添加 wechat_url 字段。</div>';
      }

      // 1.6 补详情页扩展字段
      ensure_resource_extras();
      echo '<div class="notice ok">详情页扩展字段已检查/补齐。</div>';

      // 2. SQLite 天然 UTF-8，无需转字符集
      echo '<div class="notice ok">SQLite 数据库无需转换字符集（原生 UTF-8）。</div>';

      // 2.5 补齐「外观与背景」设置默认值（仅当缺失时补，绝不覆盖管理员已设的值）
      $newDefaults = [
          'site_footer'   => '© 2026 我的资源站 · 精选资源导航 · 发现好资源 · 分享好资源',
          'bg_mode'       => 'bing',
          'bg_image'      => '',
          'bg_url'        => '',
          'bg_api_url'    => 'https://loremflickr.com/1920/1080/landscape,nature,mountain,forest',
          'card_opacity'  => '0.72',
          'side_opacity'  => '0.36',
      ];
      foreach ($newDefaults as $k => $v) {
          $chk = $pdo->prepare('SELECT 1 FROM settings WHERE k=?');
          $chk->execute([$k]);
          if (!$chk->fetch()) {
              $pdo->prepare('INSERT INTO settings (k,v) VALUES (?,?)')->execute([$k, $v]);
              echo '<div class="notice ok">已补设置默认值：' . e($k) . '</div>';
          }
      }
  } catch (Throwable $e) {
      echo '<div class="notice err">迁移失败：' . e($e->getMessage()) . '</div>';
  }
  ?>
  <p style="font-size:13px;color:#64748b;line-height:1.6;">
    迁移完成。为安全起见，<b>请删除 tools/migrate.php 文件</b>（以及此前可能留下的 tools/fix_charset.php）。
  </p>
</div>
</body>
</html>
