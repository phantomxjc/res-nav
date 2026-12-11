<?php if (basename($_SERVER['PHP_SELF']) == basename(__FILE__)) { header("Location:/"); exit; } ?>
<div class="back-to" id="toolBackTop">
    <a title="返回顶部" onclick="(function(){var m=document.querySelector('.rn-main'); if(m) m.scrollTo({top:0,behavior:'smooth'}); else window.scrollTo(0,0);})();return false;" href="#top" class="back-top"></a>
</div>

<div class="mt-5 mb-3 footer text-muted text-center" style="color:#94a3b8;">
  <?php if (!empty($site_icp)): ?>
    <a class="icp" href="https://beian.miit.gov.cn/" target="_blank" rel="nofollow noopener" style="color:#94a3b8;font-size:12px;"><?= e($site_icp) ?></a>
  <?php endif; ?>
  <p style="margin-top:8px;font-size:13px;">
    <?= $site_footer !== '' ? $site_footer : '© ' . date('Y') . ' ' . e($site_name) . ' · 精选资源导航 · 发现好资源 · 分享好资源' ?>
  </p>
</div>
