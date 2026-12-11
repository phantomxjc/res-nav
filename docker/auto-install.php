<?php
/**
 * Docker 自动安装脚本（仅由 entrypoint 在容器启动时以 CLI 调用，不在 Web 暴露）。
 * 职责：等待数据库就绪 → 建库建表 → 写入站点默认设置 → 创建管理员 → 生成 config.php。
 * 与 install.php 的建表/默认设置逻辑保持一致。
 */
$configFile = '/var/www/html/config.php';
if (is_file($configFile)) {
    echo "config.php 已存在，跳过自动安装。\n";
    exit(0);
}

$host      = getenv('DB_HOST')   ?: 'db';
$name      = getenv('DB_NAME')   ?: 'resnav';
$user      = getenv('DB_USER')   ?: 'resnav';
$pass      = getenv('DB_PASS')   ?: 'resnav123';
$adminUser = getenv('ADMIN_USER') ?: 'admin';
$adminPass = getenv('ADMIN_PASS') ?: 'admin123';
$siteName  = getenv('SITE_NAME')  ?: '我的资源站';

// 1) 等待数据库可用（最多 ~60s）
$db = null;
for ($i = 0; $i < 30; $i++) {
    try {
        $db = new PDO(
            'mysql:host=' . $host . ';charset=utf8mb4',
            $user, $pass,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
        );
        break;
    } catch (Exception $e) {
        echo "  等待数据库… (" . ($i + 1) . "/30)\n";
        sleep(2);
    }
}
if (!$db) {
    fwrite(STDERR, "错误：无法连接数据库，请检查 DB 服务与账号密码。\n");
    exit(1);
}

// 2) 建库
$db->exec("CREATE DATABASE IF NOT EXISTS `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$db = new PDO(
    'mysql:host=' . $host . ';dbname=' . $name . ';charset=utf8mb4',
    $user, $pass,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
);

// 3) 建表（与 install.php 一致）
$schema = [
    "CREATE TABLE IF NOT EXISTS categories (
        id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(50) NOT NULL,
        icon VARCHAR(50) DEFAULT 'mdi-folder-outline',
        sort INT DEFAULT 0,
        status TINYINT DEFAULT 1
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    "CREATE TABLE IF NOT EXISTS resources (
        id INT AUTO_INCREMENT PRIMARY KEY,
        cat_id INT NOT NULL DEFAULT 1,
        title VARCHAR(200) NOT NULL,
        description VARCHAR(1000) DEFAULT '',
        price DECIMAL(10,2) NOT NULL DEFAULT 0,
        status TINYINT DEFAULT 1,
        wechat_url VARCHAR(600) NULL,
        created_at DATETIME
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    "CREATE TABLE IF NOT EXISTS resource_links (
        id INT AUTO_INCREMENT PRIMARY KEY,
        resource_id INT NOT NULL,
        pan_type VARCHAR(20),
        url VARCHAR(600) NOT NULL,
        code VARCHAR(32) NULL,
        KEY idx_res (resource_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    "CREATE TABLE IF NOT EXISTS orders (
        id VARCHAR(32) PRIMARY KEY,
        resource_id INT NOT NULL,
        amount DECIMAL(10,2),
        status VARCHAR(10) DEFAULT 'unpaid',
        contact VARCHAR(100) DEFAULT '',
        trade_no VARCHAR(64) DEFAULT '',
        created_at DATETIME,
        paid_at DATETIME NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    "CREATE TABLE IF NOT EXISTS settings (
        k VARCHAR(50) PRIMARY KEY,
        v TEXT
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    "CREATE TABLE IF NOT EXISTS admins (
        id INT AUTO_INCREMENT PRIMARY KEY,
        username VARCHAR(50) UNIQUE,
        password VARCHAR(255),
        created_at DATETIME
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    "CREATE TABLE IF NOT EXISTS friend_links (
        id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(60) NOT NULL,
        url VARCHAR(600) NOT NULL,
        description VARCHAR(300) DEFAULT '',
        status VARCHAR(12) DEFAULT 'pending',
        ip VARCHAR(45) DEFAULT '',
        created_at DATETIME,
        approved_at DATETIME NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
];
foreach ($schema as $s) {
    $db->exec($s);
}

// 4) 默认站点设置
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
$ins = $db->prepare('INSERT INTO settings (k,v) VALUES (?,?) ON DUPLICATE KEY UPDATE v=VALUES(v)');
foreach ($defaults as $k => $v) {
    $ins->execute([$k, $v]);
}

// 5) 管理员（已存在则重置为环境变量中的账号）
$db->exec('DELETE FROM admins');
$db->prepare('INSERT INTO admins (username,password,created_at) VALUES (?,?,NOW())')
   ->execute([$adminUser, password_hash($adminPass, PASSWORD_DEFAULT)]);

// 6) 生成 config.php
$content = "<?php\n"
    . "/**\n * 数据库配置（由 Docker 自动安装生成，也可手动修改）\n */\n"
    . "define('DB_HOST', " . var_export($host, true) . ");\n"
    . "define('DB_NAME', " . var_export($name, true) . ");\n"
    . "define('DB_USER', " . var_export($user, true) . ");\n"
    . "define('DB_PASS', " . var_export($pass, true) . ");\n\n"
    . "/** 调试模式：上线运行后请改为 false */\n"
    . "define('APP_DEBUG', false);\n";
if (file_put_contents($configFile, $content) === false) {
    fwrite(STDERR, "错误：无法写入 config.php（请检查目录权限）。\n");
    exit(1);
}
@chmod($configFile, 0644);

echo "自动安装完成：数据库已建表，管理员账号为 " . $adminUser . "。\n";
