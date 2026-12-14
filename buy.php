<?php
require __DIR__ . '/includes/functions.php';

try { db()->query('SELECT 1 FROM resources LIMIT 1'); }
catch (Exception $e) { header('Location: install.php'); exit; }

$rid = intval($_GET['rid'] ?? 0);
$st = db()->prepare('SELECT * FROM resources WHERE id=? AND status=1');
$st->execute([$rid]);
$res = $st->fetch();
if (!$res) { header('HTTP/1.0 404'); die('资源不存在或已下架'); }

$links = db()->prepare('SELECT * FROM resource_links WHERE resource_id=? ORDER BY id');
$links->execute([$rid]);
$links = $links->fetchAll();

$paid = $res['price'] > 0;
$epayOn = setting('epay_enabled') === '1' && setting('epay_api') && setting('epay_pid') && setting('epay_key');

// 免费资源：直接展示网盘链接
if (!$paid) { include __DIR__ . '/_free.php'; exit; }

// 付费资源：处理下单
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check()) { $error = '表单校验失败'; }
    else {
        require_once __DIR__ . '/includes/epay.php';
        $contact = trim($_POST['contact'] ?? '');
        $oid = date('YmdHis') . mt_rand(1000, 9999);
        db()->prepare("INSERT INTO orders (id,resource_id,amount,contact,status,created_at) VALUES (?,?,?,?,?,datetime('now'))")
            ->execute([$oid, $rid, $res['price'], $contact, 'unpaid']);
        // 自动跳转易支付
        $form = epay_build_form($oid, $res['price'], '资源：' . $res['title']);
        echo $form;
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>购买 - <?= e($res['title']) ?></title>
<link rel="stylesheet" href="assets/style.css">
</head>
<body>
<div class="pay-card">
    <h2 style="margin:0 0 4px;">购买：<?= e($res['title']) ?></h2>
    <p style="color:#64748b;font-size:14px;margin:0 0 6px;">该资源为付费资源，购买后解锁网盘链接</p>
    <div class="pay-price">¥<?= e($res['price']) ?></div>

    <?php if (!$epayOn): ?>
        <div class="notice err">站长尚未配置支付接口，暂时无法在线购买。请联系站长获取。</div>
    <?php elseif ($error): ?>
        <div class="notice err"><?= e($error) ?></div>
    <?php endif; ?>

    <?php if ($epayOn): ?>
    <form method="post" style="text-align:left;max-width:340px;margin:18px auto 0;">
        <?= csrf_field() ?>
        <div class="form-row">
            <label>联系/备注（选填，便于站长核对）</label>
            <input name="contact" placeholder="邮箱 / QQ / 备注" value="<?= e($_POST['contact'] ?? '') ?>">
        </div>
        <button class="btn" style="width:100%;">立即支付 ¥<?= e($res['price']) ?></button>
    </form>
    <?php endif; ?>

    <p style="margin-top:18px;font-size:13px;color:#94a3b8;">
        已有订单号？<a href="mylink.php" style="color:#2563eb;">点此查看已购链接</a>
    </p>
    <p style="margin-top:8px;"><a href="index.php" style="font-size:13px;color:#94a3b8;">← 返回首页</a></p>
</div>
</body>
</html>
