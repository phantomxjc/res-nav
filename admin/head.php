<?php
header('Content-Type: text/html; charset=utf-8');
$current_page = basename($_SERVER['PHP_SELF']);
$title = $title ?? '后台管理';
$admin = admin_user();

// 顶部统计（菜单高亮与仪表盘共用）
try {
    $stats = [
        'resources'   => db()->query('SELECT COUNT(*) FROM resources')->fetchColumn(),
        'categories'  => db()->query('SELECT COUNT(*) FROM categories')->fetchColumn(),
        'paid'        => db()->query("SELECT COUNT(*) FROM resources WHERE price>0")->fetchColumn(),
        'orders'      => db()->query('SELECT COUNT(*) FROM orders')->fetchColumn(),
    ];
} catch (Exception $e) { $stats = ['resources'=>0,'categories'=>0,'paid'=>0,'orders'=>0]; }

$menu = [
    ['file' => 'index.php',        'icon' => 'mdi-home',                      'label' => '控制台'],
    ['file' => 'resources.php',    'icon' => 'mdi-package-variant-closed',   'label' => '资源管理'],
    ['file' => 'categories.php',   'icon' => 'mdi-folder',                    'label' => '分类管理'],
    ['file' => 'orders.php',       'icon' => 'mdi-receipt',                   'label' => '订单管理'],
    ['file' => 'settings.php',     'icon' => 'mdi-cog',                       'label' => '站点设置'],
    ['file' => 'friendlinks.php',  'icon' => 'mdi-link-variant',              'label' => '友链管理'],
];
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no" />
  <title><?= e($title) ?> - 资源站后台</title>
  <link href="../assets/admin/css/bootstrap.min.css" rel="stylesheet">
  <link href="../assets/admin/css/materialdesignicons.min.css" rel="stylesheet">
  <link href="../assets/admin/css/style.min.css" rel="stylesheet">
</head>
<body data-theme="default">
<div class="lyear-layout-web">
  <div class="lyear-layout-container">
    <!-- 左侧导航 -->
    <aside class="lyear-layout-sidebar">
      <div id="logo" class="sidebar-header">
        <a href="../index.php" title="返回前台"><span class="mdi mdi-cube-outline" style="font-size:22px;color:#4e6ef2;vertical-align:middle;"></span> <b style="vertical-align:middle;">资源站</b></a>
      </div>
      <div class="lyear-layout-sidebar-scroll">
        <nav class="sidebar-main">
          <ul class="nav nav-drawer">
            <?php foreach ($menu as $m): ?>
            <li class="nav-item<?= $current_page === $m['file'] ? ' active' : '' ?>">
              <a href="./<?= $m['file'] ?>"><i class="mdi <?= $m['icon'] ?>"></i><?= $m['label'] ?></a>
            </li>
            <?php endforeach; ?>
            <li class="nav-item"><a href="logout.php"><i class="mdi mdi-logout-variant"></i>退出登录</a></li>
          </ul>
        </nav>
        <div class="sidebar-footer">
          <p class="copyright">资源站管理系统<br>© <?= date('Y') ?></p>
        </div>
      </div>
    </aside>
    <!-- 头部 -->
    <header class="lyear-layout-header">
      <nav class="navbar">
        <div class="topbar w-100">
          <div class="topbar-left">
            <div class="lyear-aside-toggler">
              <span class="lyear-toggler-bar"></span>
              <span class="lyear-toggler-bar"></span>
              <span class="lyear-toggler-bar"></span>
            </div>
            <span class="navbar-page-title"><?= e($title) ?></span>
          </div>
          <ul class="topbar-right">
            <li class="dropdown dropdown-profile">
              <a href="javascript:void(0)" data-bs-toggle="dropdown" aria-expanded="false">
                <span><?= e($admin) ?> <i class="mdi mdi-menu-down"></i></span>
              </a>
              <ul class="dropdown-menu dropdown-menu-end">
                <li><a class="dropdown-item" href="settings.php"><i class="mdi mdi-lock-outline"></i> 修改密码</a></li>
                <li><hr class="dropdown-divider"></li>
                <li><a class="dropdown-item" href="logout.php"><i class="mdi mdi-logout-variant"></i> 退出登录</a></li>
              </ul>
            </li>
          </ul>
        </div>
      </nav>
    </header>
    <!-- 页面主要内容 -->
    <main class="lyear-layout-content">
      <div class="container-fluid">
