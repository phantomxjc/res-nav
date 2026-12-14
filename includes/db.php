<?php
if (session_status() === PHP_SESSION_NONE) session_start();
// config.php 由安装程序生成，缺失时**绝不能致命**（否则全站 500 且连 install.php 都进不去，无法自愈）
// 这里改为：存在才加载 + 常量兜底，让 db() 抛出可捕获的异常，由调用方优雅处理
$__cfgFile = __DIR__ . '/../config.php';
if (is_file($__cfgFile)) {
    require_once $__cfgFile;
}
// SQLite：默认库文件放项目 data/ 目录（可用 config.php 的 DB_FILE 覆盖）
if (!defined('DB_FILE')) define('DB_FILE', __DIR__ . '/../data/resnav.db');
if (!defined('APP_DEBUG')) define('APP_DEBUG', false);
unset($__cfgFile);

function db() {
    static $pdo = null;
    if ($pdo === null) {
        $file = DB_FILE;
        $dir  = dirname($file);
        if (!is_dir($dir)) { @mkdir($dir, 0775, true); }   // 目录不存在则尝试创建（需站点可写）
        try {
            $pdo = new PDO('sqlite:' . $file, null, null, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
            // WAL + 忙等待：高并发读不阻塞，写串行排队不报错（1000 次级并发足够）
            $pdo->exec('PRAGMA journal_mode=WAL');
            $pdo->exec('PRAGMA synchronous=NORMAL');
            $pdo->exec('PRAGMA busy_timeout=10000');
            $pdo->exec('PRAGMA foreign_keys=OFF');
        } catch (PDOException $e) {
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
