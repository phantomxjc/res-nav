<?php
if (session_status() === PHP_SESSION_NONE) session_start();
// config.php 由安装程序生成，缺失时**绝不能致命**（否则全站 500 且连 install.php 都进不去，无法自愈）
// 这里改为：存在才加载 + 常量兜底，让 db() 抛出可捕获的异常，由调用方优雅处理
$__cfgFile = __DIR__ . '/../config.php';
if (is_file($__cfgFile)) {
    require_once $__cfgFile;
}
foreach (['DB_HOST' => '', 'DB_NAME' => '', 'DB_USER' => '', 'DB_PASS' => ''] as $__k => $__d) {
    if (!defined($__k)) define($__k, $__d);
}
if (!defined('APP_DEBUG')) define('APP_DEBUG', false);
unset($__cfgFile, $__k, $__d);

function db() {
    static $pdo = null;
    if ($pdo === null) {
        if (DB_HOST === '' || DB_NAME === '') {
            // 未配置数据库：抛可捕获异常，交给调用方（如 install.php）引导安装
            throw new RuntimeException('尚未配置数据库（config.php 为空），请先运行 install.php 完成安装。');
        }
        try {
            $pdo = new PDO(
                'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
                DB_USER,
                DB_PASS,
                [
                    PDO::ATTR_ERRMODE          => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                ]
            );
        } catch (PDOException $e) {
            // 改为抛异常，让 is_installed() 等调用方能优雅捕获，而不是整页白屏
            throw new PDOException('数据库连接失败：' . $e->getMessage());
        }
    }
    return $pdo;
}

function setting($key, $default = '') {
    try {
        $st = db()->prepare('SELECT v FROM settings WHERE k = ?');
        $st->execute([$key]);
        $row = $st->fetch();
        return $row ? $row['v'] : $default;
    } catch (Exception $e) {
        return $default;
    }
}

function is_installed() {
    try {
        return setting('installed') === '1';
    } catch (Exception $e) {
        return false;
    }
}
