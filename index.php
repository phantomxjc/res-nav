<?php
// 强制 UTF-8 响应头，防乱码
header('Content-Type: text/html; charset=UTF-8');

require __DIR__ . '/includes/functions.php';

if (session_status() === PHP_SESSION_NONE) session_start();
// 友链申请表单一次性 token（防重复提交 / 基础 CSRF）
$fl_token = bin2hex(random_bytes(16));
$_SESSION['fl_token'] = $fl_token;

try {
    db()->query('SELECT 1 FROM categories LIMIT 1');
} catch (Exception $e) {
    header('Location: install.php');
    exit;
}

$site_name     = setting('site_name', '资源导航');
$site_desc     = setting('site_desc', '精选实用资源分享，免费 / 付费一站直达');
$site_keywords = setting('site_keywords', '资源导航,资源分享,网盘,百度网盘,夸克网盘');
$site_icp      = setting('site_icp', '');
$site_footer   = setting('site_footer', '');   // 页脚文案（后台可编辑，留空用默认）

// 首屏 Banner 设置（后台「首屏 Banner」卡片控制；仅首页显示）
$banner_enabled  = setting('banner_enabled', '0') === '1';
$banner_title    = setting('banner_title', '');
$banner_subtitle = setting('banner_subtitle', '');
$banner_image    = setting('banner_image', '');
$banner_btn_text = setting('banner_btn_text', '');
$banner_btn_url  = setting('banner_btn_url', '');
$banner_show     = $banner_enabled && $catId === 0 && $q === '';   // 仅首页（全部资源 + 无搜索）
// 背景图 URL 仅剥离可破坏 CSS 字符串的字符，避免注入
$bannerImgCss    = $banner_image !== '' ? str_replace(["'", '"', '\\', '(', ')'], '', $banner_image) : '';

// 外观设置（背景模式 + 透明度），均带默认值兜底
$bg_mode       = setting('bg_mode', 'bing');
$bg_image      = setting('bg_image', '');
$bg_url        = setting('bg_url', '');
$bg_api_url    = setting('bg_api_url', 'https://loremflickr.com/1920/1080/landscape,nature,mountain,forest');
$card_opacity  = is_numeric(setting('card_opacity')) ? max(0, min(1, (float)setting('card_opacity'))) : 0.72;
$side_opacity  = is_numeric(setting('side_opacity')) ? max(0, min(1, (float)setting('side_opacity'))) : 0.36;

// 计算背景图 inline 样式（首屏直接内联，点击分类不会整页重载，故不会闪）
$useBgScript = ($bg_mode === 'bing');
$bgInline    = '';
$bgFadeInline = '';
if ($bg_mode === 'custom' && $bg_image !== '') {
    // 用文件修改时间做缓存版本号：文件没变就走浏览器缓存，不再每次强制重下
    $bgFile = __DIR__ . '/assets/bg/' . $bg_image;
    $bgVer  = file_exists($bgFile) ? filemtime($bgFile) : time();
    $bgInline     = "background-image:url('assets/bg/" . e($bg_image) . "?t=" . $bgVer . "')";
    $bgFadeInline = 'opacity:0.35';          // 自定义图少压一层蒙版，让图更清楚
} elseif ($bg_mode === 'url' && $bg_url !== '') {
    $bgInline     = "background-image:url('" . e($bg_url) . "')";
    $bgFadeInline = 'opacity:0.35';
} elseif ($bg_mode === 'api' && $bg_api_url !== '') {
    // 风景 API 模式：直接把接口地址当背景图加载（接口需直接返回图片），每天自动换一张
    $sep = strpos($bg_api_url, '?') !== false ? '&' : '?';
    $safeApi = str_replace(["'", '"', '\\'], '', $bg_api_url); // 仅剥离可破坏 CSS 字符串的引号/反斜杠，& 原样保留
    $bgInline     = "background-image:url('" . $safeApi . $sep . "_=" . date('Ymd') . "')";
    $bgFadeInline = 'opacity:0.35';
} elseif ($bg_mode === 'bing') {
    // Bing 模式：直接引用代理文件 assets/bing.php（它向 Bing 官方取图并直出，
    // 自带 HTTP 缓存，次日 10:00 前浏览器不重复下载；带日级缓存串 ?d=YYYYMMDD 保证跨日换新）
    $bgInline     = "background-image:url('assets/bing.php?d=" . date('Ymd') . "')";
    $bgFadeInline = 'opacity:0.35';
}

try { ensure_category_icon(); } catch (Exception $e) {}
$categories = db()->query('SELECT * FROM categories WHERE status=1 ORDER BY sort, id')->fetchAll();
$countByCat = [];
foreach (db()->query('SELECT cat_id, COUNT(*) c FROM resources WHERE status=1 GROUP BY cat_id')->fetchAll() as $r) {
    $countByCat[intval($r['cat_id'])] = intval($r['c']);
}
$totalRes = array_sum($countByCat);

// 友链下拉：仅展示已通过审核的友链（pending / rejected 不对外显示）
$friendLinks = [];
try {
    ensure_friendlinks();
    $friendLinks = db()->query("SELECT id,name,url,description FROM friend_links WHERE status='approved' ORDER BY id DESC")->fetchAll();
} catch (Exception $e) {
    $friendLinks = [];
}

$catId   = intval($_GET['cat'] ?? 0);
$q       = trim($_GET['q'] ?? '');
$view    = $_GET['view'] ?? '';
$friendView = ($view === 'friends');
$curName = '';
$activeCat = null;
if ($catId > 0) {
    foreach ($categories as $c) {
        if (intval($c['id']) === $catId) { $curName = $c['name']; $activeCat = $c; break; }
    }
}

// 当前分类下的资源（按服务器端过滤；纯 URL 切换零 JS 也能正确显示）
$sql = 'SELECT r.*, c.name AS cat_name FROM resources r LEFT JOIN categories c ON c.id=r.cat_id WHERE r.status=1';
$args = [];
if ($q !== '') {
    $sql .= ' AND (r.title LIKE ? OR r.description LIKE ?)';
    $args[] = "%$q%"; $args[] = "%$q%";
}
if ($catId > 0) {
    $sql .= ' AND r.cat_id = ?';
    $args[] = $catId;
}
$sql .= ' ORDER BY r.id DESC';
$st = db()->prepare($sql);
$st->execute($args);
$list = $st->fetchAll();

// 批量取网盘链接
$linksByRes = [];
if ($list) {
    $rids = array_column($list, 'id');
    $in = implode(',', array_fill(0, count($rids), '?'));
    $ls = db()->prepare("SELECT * FROM resource_links WHERE resource_id IN ($in) ORDER BY id");
    $ls->execute($rids);
    foreach ($ls->fetchAll() as $l) $linksByRes[$l['resource_id']][] = $l;
}

// 当 cat=0 且 q=0 时，传给 list 一个 viewMode 标记
$viewMode = ($catId > 0) ? 'single' : 'all';

$templatepath = 'template/default';
$ver = '20260904v20';
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta http-equiv="X-UA-Compatible" content="IE=edge">
<meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
<title><?= e($site_name) ?><?= $curName ? ' - '.e($curName) : '' ?> - <?= e($site_desc) ?></title>
<meta name="keywords" content="<?= e($site_keywords) ?>">
<meta name="description" content="<?= e($site_desc) ?>">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-touch-fullscreen" content="yes">
<meta name="theme-color" content="#4e6ef2">
<link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='%234e6ef2'%3E%3Cpath d='M19 2H8c-1.1 0-2 .9-2 2v16c0 .55.45 1 1 1h12c.55 0 1-.45 1-1V4c0-1.1-.9-2-2-2zm0 17H8.5c-.27 0-.5-.22-.5-.5V5c0-.27.22-.5.5-.5H19v14.5zM10 6h8v1.5h-8V6zm0 3h8v1.5h-8V9zm0 3h5v1.5h-5V12z'/%3E%3C/svg%3E">
<script src="assets/admin/js/jquery.min.js"></script>
<link href="assets/admin/css/bootstrap.min.css" rel="stylesheet">
<link href="assets/admin/css/materialdesignicons.min.css" rel="stylesheet">
<link rel="stylesheet" href="<?= $templatepath ?>/css/style.css?v=<?= $ver ?>">
<link rel="stylesheet" href="<?= $templatepath ?>/css/font.css">
<link rel="stylesheet" href="assets/site.css?v=<?= $ver ?>">
<link rel="stylesheet" href="assets/bright.css?v=<?= $ver ?>">
<style>
  /* 前台透明度：后台「外观与背景」里调出来的卡片 / 导航栏透明度 */
  :root { --card-alpha: <?= $card_opacity ?>; --side-alpha: <?= $side_opacity ?>; }
</style>
</head>
<body>

<!-- ========== 顶部导航条（明亮目录风格） ========== -->
<header class="br-topbar">
  <div class="br-avatar">👩🏻</div>
  <a class="br-brand" href="index.php"><?= e($site_name) ?></a>
  <span class="br-tag">资源站</span>
  <div class="br-spacer"></div>
  <a class="br-link hot" href="buy.php">会员服务</a>
  <a class="br-link" href="index.php?view=friends">帮助中心</a>
  <form class="br-search" action="index.php" method="get" style="width:auto">
    <i class="mdi mdi-magnify"></i>
    <input type="text" name="q" placeholder="搜索资源" value="<?= e($q) ?>" autocomplete="off">
    <button class="br-search-btn" type="submit" style="border-radius:0 9px 9px 0">搜索</button>
  </form>
</header>

<!-- ========== 自动换风景背景（按 YYYYMMDD 哈希选一张 local）+ 渐变蒙版 ========== -->
<div class="rn-bg" id="rnBg"<?= $bgInline !== '' ? ' style="' . $bgInline . '"' : '' ?>>
  <div class="rn-bg-fade" id="rnBgFade"<?= $bgFadeInline !== '' ? ' style="' . $bgFadeInline . '"' : '' ?>></div>
  <div class="rn-bg-cover"></div>
</div>

<!-- 移动端菜单按钮（仅小屏显示，点开/收起左侧分类抽屉） -->
<button class="rn-menu-btn" id="rnMenuBtn" aria-label="菜单"><i class="mdi mdi-menu"></i></button>

<!-- 移动端遮罩 -->
<div class="rn-overlay" id="rnOverlay"></div>

<!-- ========== 应用主体 ========== -->
<div class="rn-app">

  <!-- 左侧常驻透明导航栏：资源分类模块 -->
  <aside class="rn-side" id="rnSide">
    <!-- 品牌标签：单击回首页，双击进入管理后台（隐藏入口，前台不暴露后台按钮） -->
    <a class="rn-brand" href="index.php" id="rnBrand" title="单击回首页 · 双击进入管理后台">
      <span class="rn-logo" aria-hidden="true">
        <svg viewBox="0 0 24 24" width="26" height="26" fill="none" xmlns="http://www.w3.org/2000/svg">
          <path d="M4 4.5A2.5 2.5 0 016.5 2H20v18H6.5A2.5 2.5 0 014 17.5v-13z" fill="#4e6ef2" opacity=".9"/>
          <path d="M8 6h9v1.5H8V6zm0 3h9v1.5H8V9zm0 3h6v1.5H8V12z" fill="#fff" opacity=".9"/>
          <circle cx="18" cy="12.5" r="1.3" fill="#fbbf24"/>
        </svg>
      </span>
      <span class="rn-brand-name"><?= e($site_name) ?></span>
    </a>

    <form class="rn-search" action="index.php" method="get">
      <i class="mdi mdi-magnify"></i>
      <input type="text" name="q" placeholder="搜索资源…" value="<?= e($q) ?>" autocomplete="off">
      <?php if ($catId > 0): ?>
        <input type="hidden" name="cat" value="<?= $catId ?>">
      <?php endif; ?>
    </form>

    <div class="rn-nav-label">资源分类</div>
    <nav class="rn-nav">
      <a class="rn-cat <?= $catId === 0 && $q === '' && !$friendView ? 'active' : '' ?>" href="index.php">
        <span class="rn-cat-name"><i class="mdi mdi-grid"></i> 全部资源</span>
        <span class="rn-cat-count"><?= $totalRes ?></span>
      </a>
      <?php foreach ($categories as $c):
          $cn = $countByCat[$c['id']] ?? 0;
          $isActive = ($catId === intval($c['id']));
      ?>
        <a class="rn-cat <?= $isActive ? 'active' : '' ?>" href="index.php?cat=<?= $c['id'] ?>">
          <span class="rn-cat-name"><i class="mdi <?= e($c['icon'] ?? 'mdi-folder-outline') ?>"></i> <?= e($c['name']) ?></span>
          <span class="rn-cat-count"><?= $cn ?></span>
        </a>
      <?php endforeach; ?>
      <!-- 友情链接：作为左侧导航的一个分类项，默认排最下面 -->
      <a class="rn-cat rn-cat-friends <?= $friendView ? 'active' : '' ?>" href="index.php?view=friends">
        <span class="rn-cat-name"><i class="mdi mdi-link-variant"></i> 友情链接</span>
        <span class="rn-cat-count"><?= count($friendLinks) ?></span>
      </a>
    </nav>

    <div class="rn-side-foot">
      <?php if ($site_icp): ?><div class="rn-icp"><?= e($site_icp) ?></div><?php endif; ?>
    </div>
  </aside>

  <!-- 右侧内容区 -->
  <main class="rn-main">
    <header class="rn-topbar">
      <h1 class="rn-page-title" id="rnTitle">
        <?= $q ? '搜索结果' : ($curName ? e($curName) : '全部资源') ?>
      </h1>
      <p class="rn-sub">
        <?= e($site_desc) ?>
        <?php if ($catId === 0 && $q === ''): ?>
          · 共 <b><?= $totalRes ?></b> 个资源 / <b><?= count($categories) ?></b> 个分类
        <?php endif; ?>
      </p>
    </header>
    <div class="rn-content">
      <?php if ($friendView): ?>
      <!-- 友情链接视图：作为左侧导航的一个分类 -->
      <div class="rn-friends-view">
        <div class="rn-friends-head">
          <h2 class="rn-friends-title"><i class="mdi mdi-link-variant"></i> 友情链接</h2>
          <button type="button" class="rn-friends-apply" id="rnApplyBtn">+ 申请友链</button>
        </div>
        <?php if (empty($friendLinks)): ?>
          <div class="rn-friends-empty">暂无友链，点击下方「申请友链」提交你的站点，审核通过后即可展示在这里。</div>
        <?php else: ?>
          <div class="rn-friends-grid">
            <?php foreach ($friendLinks as $fl): ?>
              <a class="rn-friend-card" href="<?= e($fl['url']) ?>" target="_blank" rel="noopener noreferrer" title="<?= e($fl['description']) ?>">
                <i class="mdi mdi-link-variant"></i>
                <span class="rn-friend-card-name"><?= e($fl['name']) ?></span>
                <span class="rn-friend-card-desc"><?= e($fl['description']) ?></span>
                <span class="rn-friend-card-go">访问 <i class="mdi mdi-open-in-new"></i></span>
              </a>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
      <?php else: ?>
        <?php if ($banner_show): ?>
        <section class="rn-banner"<?= $bannerImgCss !== '' ? ' style="background-image:url(\'' . $bannerImgCss . '\')"' : '' ?>>
          <div class="rn-banner-mask"></div>
          <div class="rn-banner-inner">
            <?php if ($banner_title !== ''): ?><h2 class="rn-banner-title"><?= e($banner_title) ?></h2><?php endif; ?>
            <?php if ($banner_subtitle !== ''): ?><p class="rn-banner-sub"><?= e($banner_subtitle) ?></p><?php endif; ?>
            <?php if ($banner_btn_text !== '' && $banner_btn_url !== ''): ?>
              <a class="rn-banner-btn" href="<?= e($banner_btn_url) ?>" target="_blank" rel="noopener noreferrer"><?= e($banner_btn_text) ?></a>
            <?php endif; ?>
          </div>
        </section>
        <?php endif; ?>
        <?php include __DIR__ . '/template/default/list.php'; ?>
      <?php endif; ?>
    </div>
    <?php include __DIR__ . '/template/default/footer.php'; ?>
  </main>

</div><!-- /.rn-app -->

<!-- ========== 申请友链 模态框 ========== -->
<div class="rn-modal-mask" id="rnModalMask" aria-hidden="true">
  <div class="rn-modal" role="dialog" aria-modal="true" aria-label="申请友链">
    <div class="rn-modal-head">
      <span>申请友链</span>
      <button type="button" class="rn-modal-x" id="rnModalX" aria-label="关闭">&times;</button>
    </div>
    <div class="rn-modal-body">
      <form id="rnApplyForm" autocomplete="off">
        <input type="hidden" name="_token" value="<?= e($fl_token) ?>">
        <div class="rn-field">
          <label>站点名称 <i>*</i></label>
          <input type="text" name="name" maxlength="40" placeholder="如：我的博客" required>
        </div>
        <div class="rn-field">
          <label>站点链接 <i>*</i></label>
          <input type="url" name="url" placeholder="https://..." required>
        </div>
        <div class="rn-field">
          <label>站点描述（选填）</label>
          <input type="text" name="description" maxlength="120" placeholder="一句话介绍你的站点">
        </div>
        <div class="rn-modal-err" id="rnApplyErr"></div>
        <button type="submit" class="rn-modal-submit" id="rnApplySubmit">提交申请</button>
        <p class="rn-modal-tip">提交后将在后台等待站长审核，通过后即可在「友链」下拉中看到。</p>
      </form>
    </div>
  </div>
</div>

<script src="assets/admin/js/bootstrap.min.js"></script>
<?php if ($useBgScript): ?><script src="assets/bg-loader.js?v=<?= $ver ?>"></script><?php endif; ?>
<script>
// ============ 全局轻提示（提取码复制 / 友链申请共用） ============
function toast(msg) {
  var tip = document.getElementById('rnToast');
  if (!tip) {
    tip = document.createElement('div');
    tip.id = 'rnToast';
    tip.className = 'rn-toast';
    document.body.appendChild(tip);
  }
  tip.textContent = msg;
  tip.classList.add('show');
  clearTimeout(tip._t);
  tip._t = setTimeout(function () { tip.classList.remove('show'); }, 2400);
}

// ============ 顶部导航：滚动浮起 + 进度条 + 抽屉 + 无刷新切换 ============
(function () {
  var side    = document.getElementById('rnSide');
  var overlay = document.getElementById('rnOverlay');
  var btn     = document.getElementById('rnMenuBtn');
  function closeDrawer() { if (side) side.classList.remove('open'); if (overlay) overlay.classList.remove('show'); }
  if (btn)     btn.addEventListener('click', function () { side.classList.toggle('open'); overlay.classList.toggle('show'); });
  if (overlay) overlay.addEventListener('click', closeDrawer);

  var content = document.querySelector('.rn-content');
  var titleEl = document.getElementById('rnTitle');
  var subEl   = document.querySelector('.rn-sub');
  var main    = document.querySelector('.rn-main');

  function catFromUrl(u) {
    var m = (u || '').match(/[?&]cat=(\d+)/);
    return m ? parseInt(m[1], 10) : 0;
  }
  function hasQ(u) { return /[?&]q=/.test(u || ''); }
  function updateActive(catId, url) {
    var isFriends = /[?&]view=friends\b/.test(url || '');
    document.querySelectorAll('.rn-cat').forEach(function (a) {
      if (a.classList.contains('rn-cat-friends')) {
        a.classList.toggle('active', isFriends);          // 友链项：仅友链视图高亮
        return;
      }
      var aCat = catFromUrl(a.getAttribute('href'));
      a.classList.toggle('active', !isFriends && ((catId === 0 && aCat === 0) || (catId > 0 && aCat === catId)));
    });
  }
  function loadView(url, push) {
    fetch(url, { headers: { 'X-Requested-With': 'fetch' } })
      .then(function (r) { return r.text(); })
      .then(function (html) {
        var doc = new DOMParser().parseFromString(html, 'text/html');
        var nc = doc.querySelector('.rn-content');
        var nt = doc.getElementById('rnTitle');
        var ns = doc.querySelector('.rn-sub');
        if (nc && content) content.innerHTML = nc.innerHTML;   // 仅替换内容区，背景 #rnBg 完全不动
        if (nt && titleEl) titleEl.innerHTML = nt.innerHTML;
        if (ns && subEl)   subEl.innerHTML   = ns.innerHTML;
        updateActive(catFromUrl(url), url);
        if (push !== false) history.pushState({ url: url }, '', url);
        if (main) main.scrollTo(0, 0);
      })
      .catch(function () { window.location.href = url; });     // 失败回退整页跳转
  }

  // 拦截分类 / 全部资源 / 侧栏品牌（单击回首页）
  document.querySelectorAll('a.rn-cat, a.rn-brand').forEach(function (a) {
    a.addEventListener('click', function (e) {
      e.preventDefault();
      if (window.matchMedia('(max-width:900px)').matches) closeDrawer();
      loadView(a.getAttribute('href'), true);
    });
  });

  // 拦截搜索框提交
  var sf = document.querySelector('.rn-search');
  if (sf) sf.addEventListener('submit', function (e) {
    e.preventDefault();
    var q   = sf.querySelector('input[name=q]').value.trim();
    var hid = sf.querySelector('input[name=cat]');
    var url = 'index.php?q=' + encodeURIComponent(q) + (hid ? '&cat=' + hid.value : '');
    loadView(url, true);
  });

  // 浏览器前进 / 后退
  window.addEventListener('popstate', function () { loadView(location.href, false); });
})();

// ============ 申请友链 模态框 + 提交 ============
(function () {
  var mask   = document.getElementById('rnModalMask');
  var openBtn= document.getElementById('rnApplyBtn');
  var closeX = document.getElementById('rnModalX');
  var form   = document.getElementById('rnApplyForm');
  var errEl  = document.getElementById('rnApplyErr');
  var submit = document.getElementById('rnApplySubmit');
  if (!mask || !form) return;
  function show() { mask.classList.add('open'); mask.setAttribute('aria-hidden', 'false'); var i = form.querySelector('input[name=name]'); if (i) i.focus(); }
  function hide() { mask.classList.remove('open'); mask.setAttribute('aria-hidden', 'true'); }
  if (openBtn) openBtn.addEventListener('click', function (e) { e.stopPropagation(); show(); });
  if (closeX)   closeX.addEventListener('click', hide);
  mask.addEventListener('click', function (e) { if (e.target === mask) hide(); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && mask.classList.contains('open')) hide(); });

  form.addEventListener('submit', function (e) {
    e.preventDefault();
    errEl.textContent = '';
    var fd = new FormData(form);
    submit.disabled = true; submit.textContent = '提交中…';
    fetch('friendlink.php', { method: 'POST', body: fd, headers: { 'X-Requested-With': 'fetch' } })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        submit.disabled = false; submit.textContent = '提交申请';
        if (res.ok) { hide(); toast(res.msg || '申请已提交，等待审核'); form.reset(); }
        else { errEl.textContent = res.msg || '提交失败，请重试'; }
      })
      .catch(function () {
        submit.disabled = false; submit.textContent = '提交申请';
        errEl.textContent = '网络错误，请稍后重试';
      });
  });
})();

// ============ 提取码自动复制（卡片已不显示码，点击网盘链接时自动复制到剪贴板） ============
(function () {
  document.addEventListener('click', function (e) {
    var a = e.target.closest ? e.target.closest('a.lyr-pan[data-code]') : null;
    if (!a) return;
    var code = a.getAttribute('data-code');
    if (!code) return;
    function copyText(text) {
      if (navigator.clipboard && navigator.clipboard.writeText) return navigator.clipboard.writeText(text);
      return new Promise(function (resolve, reject) {
        var ta = document.createElement('textarea');
        ta.value = text; ta.setAttribute('readonly', '');
        ta.style.position = 'fixed'; ta.style.top = '-1000px'; ta.style.opacity = '0';
        document.body.appendChild(ta); ta.select();
        var ok = false; try { ok = document.execCommand('copy'); } catch (err) { ok = false; }
        document.body.removeChild(ta);
        ok ? resolve() : reject();
      });
    }
    copyText(code).then(function () { toast('提取码已复制：' + code); })
      ['catch'](function () { toast('提取码：' + code + '（请手动复制）'); });
  }, false);
})();

// 侧栏品牌「我的资源站」：双击进入管理后台（隐藏入口，单击在上方已处理回首页）
(function () {
  var brand = document.getElementById('rnBrand');
  if (!brand) return;
  brand.addEventListener('dblclick', function () {
    window.location.href = 'admin/login.php';
  });
})();
</script>

</body>
</html>
