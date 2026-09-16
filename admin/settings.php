<?php
require __DIR__ . '/guard.php';

$msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check()) { $msg = ['err', '校验失败']; }
    else {
        $act = $_POST['act'] ?? '';
        if ($act === 'site') {
            foreach (['site_name','site_desc','site_footer','epay_api','epay_pid','epay_key'] as $k) {
                $v = trim($_POST[$k] ?? '');
                db()->prepare('INSERT INTO settings (k,v) VALUES (?,?) ON DUPLICATE KEY UPDATE v=VALUES(v)')->execute([$k, $v]);
            }
            db()->prepare('INSERT INTO settings (k,v) VALUES (?,?) ON DUPLICATE KEY UPDATE v=VALUES(v)')
                ->execute(['epay_enabled', isset($_POST['epay_enabled']) ? '1' : '0']);
            $msg = ['ok', '站点设置已保存'];
        } elseif ($act === 'pwd') {
            $old = $_POST['old_pwd'] ?? '';
            $new = $_POST['new_pwd'] ?? '';
            $st = db()->prepare('SELECT * FROM admins WHERE id=?'); $st->execute([$_SESSION['admin_id']]); $a = $st->fetch();
            if (!$a || !password_verify($old, $a['password'])) $msg = ['err', '原密码不正确'];
            elseif (strlen($new) < 6) $msg = ['err', '新密码至少 6 位'];
            else {
                db()->prepare('UPDATE admins SET password=? WHERE id=?')->execute([password_hash($new, PASSWORD_DEFAULT), $_SESSION['admin_id']]);
                $msg = ['ok', '密码已修改'];
            }
        } elseif ($act === 'appearance') {
            // 背景与透明度
            $mode = $_POST['bg_mode'] ?? 'bing';
            if (!in_array($mode, ['bing', 'custom', 'url', 'api'], true)) $mode = 'bing';
            $url  = trim($_POST['bg_url'] ?? '');
            $api_url = trim($_POST['bg_api_url'] ?? '');
            $cardOpacity = isset($_POST['card_opacity']) ? max(0, min(1, (float)$_POST['card_opacity'])) : 0.72;
            $sideOpacity = isset($_POST['side_opacity']) ? max(0, min(1, (float)$_POST['side_opacity'])) : 0.36;
            $image = '';

            // 上传优先：有图就当 custom
            if (!empty($_FILES['bg_file']) && ($_FILES['bg_file']['error'] ?? 0) === UPLOAD_ERR_OK) {
                $up = bg_handle_upload($_FILES['bg_file']);
                if ($up === null) {
                    $msg = ['err', '图片上传失败：仅支持 jpg/png/gif/webp，且 ≤5MB'];
                } else {
                    $image = $up;
                    $mode  = 'custom';
                }
            }
            // 没上传但有选中已存在的图
            if ($image === '' && $mode === 'custom') {
                $sel = trim($_POST['bg_image'] ?? '');
                if ($sel !== '' && bg_file_exists($sel)) {
                    $image = $sel;
                } else {
                    $mode = 'bing';   // 选了自定义却没图，退回 Bing 避免空白
                }
            }

            if ($msg === '') {
                set_setting('bg_mode', $mode);
                set_setting('bg_url', $url);
                set_setting('bg_api_url', $api_url);
                set_setting('bg_image', $image);
                set_setting('card_opacity', (string)$cardOpacity);
                set_setting('side_opacity', (string)$sideOpacity);
                $msg = ['ok', '外观设置已保存'];
            }
        } elseif ($act === 'banner') {
            // 首屏 Banner：开关 + 标题 / 副标题 / 背景图 / 按钮
            set_setting('banner_enabled', isset($_POST['banner_enabled']) ? '1' : '0');
            foreach (['banner_title', 'banner_subtitle', 'banner_image', 'banner_btn_text', 'banner_btn_url'] as $k) {
                set_setting($k, trim($_POST[$k] ?? ''));
            }
            $msg = ['ok', '首屏 Banner 设置已保存'];
        } elseif ($act === 'delbg') {
            $name = trim($_POST['bg_name'] ?? '');
            if (bg_delete_image($name)) $msg = ['ok', '已删除背景图：' . $name];
            else $msg = ['err', '删除失败（可能文件不存在或已被保护）'];
        }
    }
}

$site_name    = setting('site_name', '');
$site_desc    = setting('site_desc', '');
$epay_api     = setting('epay_api', '');
$epay_pid     = setting('epay_pid', '');
$epay_key     = setting('epay_key', '');
$epay_enabled = setting('epay_enabled', '0');
$site_footer  = setting('site_footer', '');

// 外观与背景
$bg_mode       = setting('bg_mode', 'bing');
$bg_image      = setting('bg_image', '');
$bg_url        = setting('bg_url', '');
$bg_api_url    = setting('bg_api_url', 'https://loremflickr.com/1920/1080/landscape,nature,mountain,forest');
$card_opacity  = is_numeric(setting('card_opacity')) ? max(0, min(1, (float)setting('card_opacity'))) : 0.72;
$side_opacity  = is_numeric(setting('side_opacity')) ? max(0, min(1, (float)setting('side_opacity'))) : 0.36;
$bgImgs        = bg_list_images();

// 首屏 Banner 设置
$banner_enabled  = setting('banner_enabled', '0') === '1';
$banner_title    = setting('banner_title', '');
$banner_subtitle = setting('banner_subtitle', '');
$banner_image    = setting('banner_image', '');
$banner_btn_text = setting('banner_btn_text', '');
$banner_btn_url  = setting('banner_btn_url', '');

$title = '站点设置';
require __DIR__ . '/head.php';
?>
<?php if ($msg): ?><div class="alert alert-<?= $msg[0]==='ok'?'success':'danger' ?>"><?= e($msg[1]) ?></div><?php endif; ?>

<div class="card">
  <div class="card-header"><h4>基础设置</h4></div>
  <div class="card-body">
    <form method="post">
      <?= csrf_field() ?><input type="hidden" name="act" value="site">
      <div class="row">
        <div class="col-md-6 mb-3">
          <label class="form-label">站点名称</label>
          <input class="form-control" name="site_name" value="<?= e($site_name) ?>">
        </div>
        <div class="col-md-6 mb-3">
          <label class="form-label">站点副标题 / 标语</label>
          <input class="form-control" name="site_desc" value="<?= e($site_desc) ?>">
        </div>
      </div>
      <div class="mb-3">
        <label class="form-label">页脚文案（前台最底部显示，可自由编辑）</label>
        <textarea class="form-control" name="site_footer" rows="2" placeholder="© 2026 我的资源站 · 精选资源导航 · 发现好资源 · 分享好资源"><?= e($site_footer) ?></textarea>
        <small class="form-text text-muted">留空则使用默认文案。支持纯文本，也可写 HTML（如加链接、换行）。</small>
      </div>
      <hr>
      <h5 class="mb-3">易支付（EPay）配置</h5>
      <div class="row">
        <div class="col-md-3 mb-3">
          <label class="form-label">支付接口开关</label>
          <select class="form-control" name="epay_enabled">
            <option value="1" <?= $epay_enabled==='1'?'selected':'' ?>>开启</option>
            <option value="0" <?= $epay_enabled==='0'?'selected':'' ?>>关闭</option>
          </select>
        </div>
        <div class="col-md-9 mb-3">
          <label class="form-label">支付网关地址（形如 https://pay.example.com）</label>
          <input class="form-control" name="epay_api" value="<?= e($epay_api) ?>" placeholder="不填则关闭在线支付">
        </div>
      </div>
      <div class="row">
        <div class="col-md-6 mb-3">
          <label class="form-label">商户 PID</label>
          <input class="form-control" name="epay_pid" value="<?= e($epay_pid) ?>">
        </div>
        <div class="col-md-6 mb-3">
          <label class="form-label">商户密钥 KEY</label>
          <input class="form-control" name="epay_key" value="<?= e($epay_key) ?>">
        </div>
      </div>
      <button class="btn btn-primary">保存设置</button>
    </form>
  </div>
</div>

<div class="card">
  <div class="card-header"><h4>外观与背景</h4></div>
  <div class="card-body">
    <form method="post" enctype="multipart/form-data">
      <?= csrf_field() ?><input type="hidden" name="act" value="appearance">

      <div class="mb-3">
        <label class="form-label">背景图模式</label>
        <select class="form-control" name="bg_mode" id="bgMode">
          <option value="bing" <?= $bg_mode === 'bing' ? 'selected' : '' ?>>每日 Bing 壁纸（自动更换）</option>
          <option value="custom" <?= $bg_mode === 'custom' ? 'selected' : '' ?>>使用我上传的自定义图片</option>
          <option value="url" <?= $bg_mode === 'url' ? 'selected' : '' ?>>使用网络图片 URL</option>
          <option value="api" <?= $bg_mode === 'api' ? 'selected' : '' ?>>随机风景 API（自动拉取风景图）</option>
        </select>
      </div>

      <div class="mb-3" id="customWrap" style="display:<?= $bg_mode === 'custom' ? 'block' : 'none' ?>;">
        <label class="form-label">上传自定义背景图（jpg / png / gif / webp，≤5MB）</label>
        <input type="file" class="form-control" name="bg_file" accept="image/*">
        <small class="form-text text-muted">上传后自动设为当前背景；Bing 每日图不会被覆盖或删除。</small>

        <label class="form-label mt-3">已上传图片（点选一个作为当前背景）</label>
        <div class="bg-thumbs">
          <?php if ($bgImgs): foreach ($bgImgs as $img): ?>
            <div class="bg-thumb">
              <label>
                <input type="radio" name="bg_image" value="<?= e($img['name']) ?>" <?= $bg_image === $img['name'] ? 'checked' : '' ?>>
                <img src="../assets/bg/<?= e($img['name']) ?>" alt="">
                <span class="bg-name"><?= e($img['name']) ?></span>
              </label>
            </div>
          <?php endforeach; else: ?>
            <p class="text-muted">还没有上传任何背景图。</p>
          <?php endif; ?>
        </div>
      </div>

      <div class="mb-3" id="urlWrap" style="display:<?= $bg_mode === 'url' ? 'block' : 'none' ?>;">
        <label class="form-label">网络图片 URL</label>
        <input class="form-control" name="bg_url" value="<?= e($bg_url) ?>" placeholder="https://...">
      </div>

      <div class="mb-3" id="apiWrap" style="display:<?= $bg_mode === 'api' ? 'block' : 'none' ?>;">
        <label class="form-label">风景 API 接口地址（需直接返回图片）</label>
        <input class="form-control" name="bg_api_url" value="<?= e($bg_api_url) ?>" placeholder="https://loremflickr.com/1920/1080/landscape,nature,mountain,forest">
        <small class="form-text text-muted">
          推荐（均无需密钥）：①真实风景照 <code>https://loremflickr.com/1920/1080/landscape,nature,mountain,forest</code>；②随机高清图（国内相对稳）<code>https://picsum.photos/1920/1080</code>；③必应每日风景（国内可访问，直出图片）<code>https://bing.biturl.top/?resolution=1920&amp;format=image</code>。背景图每天自动换新，无需手动上传。
        </small>
      </div>

      <div class="mb-3">
        <label class="form-label">卡片透明度：<b id="cardVal"><?= round($card_opacity * 100) ?>%</b></label>
        <input type="range" class="form-range" name="card_opacity" min="0" max="1" step="0.05" value="<?= $card_opacity ?>"
               oninput="document.getElementById('cardVal').textContent = Math.round(this.value * 100) + '%'">
        <small class="form-text text-muted">数值越小越透明，背景透得越多；0 表示完全透明。</small>
      </div>
      <div class="mb-3">
        <label class="form-label">导航栏透明度：<b id="sideVal"><?= round($side_opacity * 100) ?>%</b></label>
        <input type="range" class="form-range" name="side_opacity" min="0" max="1" step="0.05" value="<?= $side_opacity ?>"
               oninput="document.getElementById('sideVal').textContent = Math.round(this.value * 100) + '%'">
        <small class="form-text text-muted">数值越小越透明，背景透得越多；0 表示完全透明。</small>
      </div>

      <button class="btn btn-primary">保存外观</button>
    </form>
  </div>
</div>

<style>
  .bg-thumbs { display:flex; flex-wrap:wrap; gap:12px; }
  .bg-thumb { width:130px; border:1px solid #e2e8f0; border-radius:8px; padding:6px; text-align:center; background:#fff; }
  .bg-thumb label { display:block; cursor:pointer; }
  .bg-thumb img { width:100%; height:72px; object-fit:cover; border-radius:4px; display:block; }
  .bg-thumb .bg-name { display:block; font-size:11px; color:#64748b; margin:5px 0; word-break:break-all; }
</style>
<script>
  (function () {
    var sel = document.getElementById('bgMode');
    if (!sel) return;
    sel.addEventListener('change', function () {
      var m = this.value;
      document.getElementById('customWrap').style.display = (m === 'custom') ? 'block' : 'none';
      document.getElementById('urlWrap').style.display    = (m === 'url')    ? 'block' : 'none';
      document.getElementById('apiWrap').style.display    = (m === 'api')    ? 'block' : 'none';
    });
  })();
</script>

<?php if ($bgImgs): ?>
<div class="card">
  <div class="card-header"><h4>已上传背景图管理</h4></div>
  <div class="card-body">
    <div class="bg-thumbs">
      <?php foreach ($bgImgs as $img): ?>
        <div class="bg-thumb">
          <img src="../assets/bg/<?= e($img['name']) ?>" alt="">
          <span class="bg-name"><?= e($img['name']) ?></span>
          <form method="post" onsubmit="return confirm('确定删除这张背景图？删除后若它正被使用，背景会自动退回 Bing。');">
            <?= csrf_field() ?><input type="hidden" name="act" value="delbg">
            <input type="hidden" name="bg_name" value="<?= e($img['name']) ?>">
            <button type="submit" class="btn btn-sm btn-danger" style="margin-top:4px;">删除</button>
          </form>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</div>
<?php endif; ?>

<div class="card">
  <div class="card-header"><h4>首屏 Banner</h4></div>
  <div class="card-body">
    <form method="post">
      <?= csrf_field() ?><input type="hidden" name="act" value="banner">
      <div class="mb-3">
        <label class="form-label d-block">启用首屏 Banner</label>
        <div class="form-check form-switch">
          <input class="form-check-input" type="checkbox" id="bannerEnabled" name="banner_enabled" value="1" <?= $banner_enabled ? 'checked' : '' ?>>
          <label class="form-check-label" for="bannerEnabled">在首页顶部显示一张大图 Banner（仅首页，切分类后自动隐藏）</label>
        </div>
      </div>
      <div class="mb-3">
        <label class="form-label">Banner 主标题</label>
        <input class="form-control" name="banner_title" value="<?= e($banner_title) ?>" placeholder="如：发现好资源，分享好资源">
      </div>
      <div class="mb-3">
        <label class="form-label">Banner 副标题 / 描述</label>
        <input class="form-control" name="banner_subtitle" value="<?= e($banner_subtitle) ?>" placeholder="如：精选网盘资源，一站直达">
      </div>
      <div class="mb-3">
        <label class="form-label">Banner 背景图 URL（选填）</label>
        <input class="form-control" name="banner_image" value="<?= e($banner_image) ?>" placeholder="https://... 留空则复用站点背景图">
        <small class="form-text text-muted">建议 1920×600 以上的横幅大图；留空时 Banner 会透明叠加在站点背景（含 Bing 风景照）之上。</small>
      </div>
      <div class="row">
        <div class="col-md-6 mb-3">
          <label class="form-label">按钮文字（选填）</label>
          <input class="form-control" name="banner_btn_text" value="<?= e($banner_btn_text) ?>" placeholder="如：立即前往">
        </div>
        <div class="col-md-6 mb-3">
          <label class="form-label">按钮链接（选填）</label>
          <input class="form-control" name="banner_btn_url" value="<?= e($banner_btn_url) ?>" placeholder="https://... 点击按钮跳转">
        </div>
      </div>
      <button class="btn btn-primary">保存 Banner</button>
    </form>
  </div>
</div>

<div class="card">
  <div class="card-header"><h4>修改管理员密码</h4></div>
  <div class="card-body">
    <form method="post">
      <?= csrf_field() ?><input type="hidden" name="act" value="pwd">
      <div class="row">
        <div class="col-md-6 mb-3">
          <label class="form-label">原密码</label>
          <input type="password" class="form-control" name="old_pwd">
        </div>
        <div class="col-md-6 mb-3">
          <label class="form-label">新密码（≥6 位）</label>
          <input type="password" class="form-control" name="new_pwd">
        </div>
      </div>
      <button class="btn btn-default">修改密码</button>
    </form>
  </div>
</div>
<?php require __DIR__ . '/footer.php'; ?>
