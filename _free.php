<?php
/* 免费资源：直接展示网盘链接（被 buy.php include） */
$site_name = setting('site_name', '我的资源站');
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<title><?= e($res['title']) ?></title>
<link rel="stylesheet" href="assets/style.css">
</head>
<body>
<div class="pay-card">
    <h2 style="margin:0 0 6px;"><?= e($res['title']) ?></h2>
    <p style="color:#64748b;font-size:14px;"><?= e($res['description']) ?></p>
    <div style="display:flex;flex-direction:column;gap:12px;margin-top:18px;">
        <?php foreach ($links as $l):
            $p = pan_detect($l['url']);
        ?>
            <a class="btn" style="background:<?= $p['color'] ?>;" href="<?= e($l['url']) ?>" target="_blank" rel="noopener">
                <?= e($p['label']) ?> 打开
            </a>
        <?php endforeach; ?>
        <?php if (!$links): ?><div class="notice err">该资源尚未配置网盘链接。</div><?php endif; ?>
    </div>
    <p style="margin-top:18px;"><a href="index.php" style="font-size:13px;color:#94a3b8;">← 返回首页</a></p>
</div>
</body>
</html>
