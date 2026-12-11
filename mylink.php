<?php
header('Content-Type: text/html; charset=UTF-8');
require __DIR__ . '/includes/functions.php';

try { db()->query('SELECT 1 FROM orders LIMIT 1'); }
catch (Exception $e) { header('Location: install.php'); exit; }

$orderNo = trim($_GET['order'] ?? '');
$order = null;
if ($orderNo !== '') {
    $st = db()->prepare('SELECT * FROM orders WHERE id=?');
    $st->execute([$orderNo]);
    $order = $st->fetch();
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $q = trim($_POST['order'] ?? '');
    if ($q === '') { $error = '请输入订单号'; }
    else { header('Location: mylink.php?order=' . rawurlencode($q)); exit; }
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>我的已购链接</title>
<link rel="stylesheet" href="assets/style.css">
</head>
<body>
<div class="pay-card">
    <h2>已购资源链接</h2>
    <?php if ($order): ?>
        <?php if ($order['status'] === 'paid'): ?>
            <?php
                $res = db()->prepare('SELECT * FROM resources WHERE id=?'); $res->execute([$order['resource_id']]); $res = $res->fetch();
                $ls  = db()->prepare('SELECT * FROM resource_links WHERE resource_id=? ORDER BY id'); $ls->execute([$order['resource_id']]); $ls = $ls->fetchAll();
            ?>
            <p style="color:#047857;font-weight:600;">订单 <?= e($order['id']) ?> 已支付</p>
            <p style="color:#64748b;"><?= e($res['title'] ?? '') ?></p>
            <div style="display:flex;flex-direction:column;gap:12px;margin-top:14px;">
                <?php foreach ($ls as $l): $p = pan_detect($l['url']); ?>
                    <a class="btn" style="background:<?= $p['color'] ?>" href="<?= e($l['url']) ?>" target="_blank" rel="noopener"><?= e($p['label']) ?> 打开</a>
                <?php endforeach; ?>
                <?php if (!$ls): ?><div class="notice err">该资源暂无网盘链接，请联系站长。</div><?php endif; ?>
            </div>
        <?php else: ?>
            <div class="notice err">该订单尚未支付，请完成支付后再来查看。</div>
        <?php endif; ?>
    <?php else: ?>
        <p style="color:#64748b;">输入下单时生成的订单号，查看已购网盘链接。</p>
        <?php if ($error): ?><div class="notice err"><?= e($error) ?></div><?php endif; ?>
        <form method="post" style="max-width:320px;margin:14px auto 0;">
            <div class="form-row">
                <input name="order" placeholder="订单号" value="<?= e($orderNo) ?>">
            </div>
            <button class="btn" style="width:100%;">查询</button>
        </form>
    <?php endif; ?>
    <p style="margin-top:16px;"><a href="index.php" style="font-size:13px;color:#94a3b8;">← 返回首页</a></p>
</div>
</body>
</html>
