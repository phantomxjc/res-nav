<?php
header('Content-Type: text/html; charset=UTF-8');
/**
 * 易支付同步跳转（return_url）
 * 用户支付完成后被浏览器带回到这里；此处仅展示结果，真正入账以 notify 为准
 */
require __DIR__ . '/../includes/functions.php';
require __DIR__ . '/../includes/epay.php';

$ok = false;
if (isset($_GET['out_trade_no'])) {
    if (epay_verify($_GET) && ($_GET['trade_status'] ?? '') === 'TRADE_SUCCESS') {
        $ok = true;
    }
    $orderNo = $_GET['out_trade_no'];
} else {
    $orderNo = '';
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>支付结果</title>
<link rel="stylesheet" href="../assets/style.css">
</head>
<body>
<div class="pay-card">
    <h2><?= $ok ? '支付成功' : '订单状态确认中' ?></h2>
    <?php if ($ok): ?>
        <p style="color:#64748b;">付款已收到，点击下方获取你的网盘链接：</p>
        <a class="btn" href="mylink.php?order=<?= e($orderNo) ?>">查看已购链接</a>
    <?php else: ?>
        <p style="color:#64748b;">如已支付，请稍候刷新；若长时间未到账，请联系站长。</p>
        <?php if ($orderNo): ?><a class="btn" href="mylink.php?order=<?= e($orderNo) ?>">查看订单</a><?php endif; ?>
    <?php endif; ?>
    <p style="margin-top:16px;"><a href="../index.php" style="font-size:13px;color:#94a3b8;">← 返回首页</a></p>
</div>
</body>
</html>
