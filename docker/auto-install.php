<?php
/**
 * Docker 自动安装脚本（仅由 entrypoint 在容器启动时以 CLI 调用，不在 Web 暴露）。
 * 职责：建 SQLite 库 → 建表 → 写入站点默认设置 → 创建管理员 → 生成 config.php。
 * 与 install.php 的建表/默认设置逻辑保持一致。
 */
$configFile = '/var/www/html/config.php';
if (is_file($configFile)) {
    echo "config.php 已存在，跳过自动安装。\n";
    exit(0);
}

$adminUser = getenv('ADMIN_USER') ?: 'admin';
$adminPass = getenv('ADMIN_PASS') ?: 'admin123';
$siteName  = getenv('SITE_NAME')  ?: '我的资源站';
// SQLite 库文件路径：可用 SQLITE_PATH 环境变量覆盖（应为容器内绝对路径）
$dbFile    = getenv('SQLITE_PATH') ?: '/var/www/html/data/resnav.db';

$dir = dirname($dbFile);
if (!is_dir($dir)) @mkdir($dir, 0775, true);
try {
    $db = new PDO('sqlite:' . $dbFile, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $db->exec('PRAGMA journal_mode=WAL');
    $db->exec('PRAGMA busy_timeout=10000');
} catch (Exception $e) {
    fwrite(STDERR, "错误：无法创建 SQLite 数据库： " . $e->getMessage() . "\n");
    exit(1);
}

// 建表（与 install.php 一致）
$schema = [
    "CREATE TABLE IF NOT EXISTS categories (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name VARCHAR(50) NOT NULL,
        icon VARCHAR(50) DEFAULT 'mdi-folder-outline',
        sort INT DEFAULT 0,
        status TINYINT DEFAULT 1
    )",
    "CREATE TABLE IF NOT EXISTS resources (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        cat_id INT NOT NULL DEFAULT 1,
        title VARCHAR(200) NOT NULL,
        description VARCHAR(1000) DEFAULT '',
        price DECIMAL(10,2) NOT NULL DEFAULT 0,
        status TINYINT DEFAULT 1,
        wechat_url VARCHAR(600) NULL,
        created_at DATETIME,
        size VARCHAR(60) DEFAULT '',
        language VARCHAR(60) DEFAULT '',
        os_env VARCHAR(120) DEFAULT '',
        views INT DEFAULT 0,
        downloads INT DEFAULT 0,
        updated_at VARCHAR(40) DEFAULT ''
    )",
    "CREATE TABLE IF NOT EXISTS resource_links (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        resource_id INT NOT NULL,
        pan_type VARCHAR(20),
        url VARCHAR(600) NOT NULL,
        code VARCHAR(32) NULL
    )",
    "CREATE INDEX IF NOT EXISTS idx_res ON resource_links(resource_id)",
    "CREATE TABLE IF NOT EXISTS orders (
        id VARCHAR(32) PRIMARY KEY,
        resource_id INT NOT NULL,
        amount DECIMAL(10,2),
        status VARCHAR(10) DEFAULT 'unpaid',
        contact VARCHAR(100) DEFAULT '',
        trade_no VARCHAR(64) DEFAULT '',
        created_at DATETIME,
        paid_at DATETIME NULL
    )",
    "CREATE TABLE IF NOT EXISTS settings (
        k VARCHAR(50) PRIMARY KEY,
        v TEXT
    )",
    "CREATE TABLE IF NOT EXISTS admins (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        username VARCHAR(50) UNIQUE,
        password VARCHAR(255),
        created_at DATETIME
    )",
    "CREATE TABLE IF NOT EXISTS friend_links (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name VARCHAR(60) NOT NULL,
        url VARCHAR(600) NOT NULL,
        description VARCHAR(300) DEFAULT '',
        status VARCHAR(12) DEFAULT 'pending',
        ip VARCHAR(45) DEFAULT '',
        created_at DATETIME,
        approved_at DATETIME NULL
    )",
];
foreach ($schema as $s) {
    $db->exec($s);
}

// 默认站点设置
$defaults = [
    'installed'     => '1',
    'site_name'     => $siteName,
    'site_desc'     => '精选资源 · 一键直达',
    'site_footer'   => '© 2026 ' . $siteName . ' · 精选资源导航',
    'epay_api'      => '',
    'epay_pid'      => '',
    'epay_key'      => '',
    'epay_enabled'  => '0',
    'bg_mode'       => 'bing',
    'bg_image'      => '',
    'bg_url'        => '',
    'bg_api_url'    => 'https://loremflickr.com/1920/1080/landscape,nature,mountain,forest',
    'card_opacity'  => '0.72',
    'side_opacity'  => '0.36',
];
$ins = $db->prepare('INSERT OR REPLACE INTO settings (k,v) VALUES (?,?)');
foreach ($defaults as $k => $v) {
    $ins->execute([$k, $v]);
}

// 管理员（已存在则重置为环境变量中的账号）
$db->exec('DELETE FROM admins');
$db->prepare("INSERT INTO admins (username,password,created_at) VALUES (?,?,datetime('now'))")
   ->execute([$adminUser, password_hash($adminPass, PASSWORD_DEFAULT)]);

// 生成 config.php
$content = "<?php\n"
    . "/**\n * 数据库配置（由 Docker 自动安装生成，SQLite 单文件）\n */\n"
    . "define('DB_FILE', " . var_export($dbFile, true) . ");\n\n"
    . "/** 调试模式：上线运行后请改为 false */\n"
    . "define('APP_DEBUG', false);\n";
if (file_put_contents($configFile, $content) === false) {
    fwrite(STDERR, "错误：无法写入 config.php（请检查目录权限）。\n");
    exit(1);
}
@chmod($configFile, 0644);

echo "自动安装完成：SQLite 数据库已建表，管理员账号为 " . $adminUser . "。\n";
