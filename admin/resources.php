<?php
require __DIR__ . '/guard.php';
ensure_resource_extras();   // 旧库自动补详情页字段

$msg = '';
$analyze = null;
$cats = db()->query('SELECT * FROM categories ORDER BY sort, id')->fetchAll();

function cat_name($cats, $id) {
    foreach ($cats as $c) if ($c['id'] == $id) return $c['name'];
    return '—';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check()) { $msg = ['err', '校验失败']; }
    else {
        $act = $_POST['act'] ?? '';
        if ($act === 'analyze') {
            // 仅做分析预览，不直接入库：解析粘贴内容，展示识别结果供核对
            $raw = trim($_POST['links'] ?? '');
            $title0 = trim($_POST['title'] ?? '');
            $rows = [];
            foreach (explode("\n", $raw) as $line) {
                $info = parse_link_line($line);
                if ($info) $rows[] = $info;
            }
            $autoTitle = $title0 !== '' ? $title0 : extract_resource_name($raw);
            $wxRaw = trim($_POST['wechat_url'] ?? '');
            if ($wxRaw !== '' && !preg_match('~^https?://~i', $wxRaw)) $wxRaw = 'https://' . $wxRaw;
            $analyze = [
                'rows'   => $rows,
                'title'  => $autoTitle,
                'raw'    => $raw,
                'cat_id' => intval($_POST['cat_id'] ?? 0),
                'desc'   => trim($_POST['description'] ?? ''),
                'price'  => floatval($_POST['price'] ?? 0),
                'status' => intval($_POST['status'] ?? 1),
                'wechat' => $wxRaw,
                'size'   => trim($_POST['size'] ?? ''),
                'language' => trim($_POST['language'] ?? ''),
                'os_env' => trim($_POST['os_env'] ?? ''),
            ];
        }
        elseif ($act === 'save') {
            $id         = intval($_POST['id'] ?? 0);
            $title      = trim($_POST['title'] ?? '');
            $cat_id     = intval($_POST['cat_id'] ?? 0);
            $desc       = trim($_POST['description'] ?? '');
            $price      = floatval($_POST['price'] ?? 0);
            $status     = intval($_POST['status'] ?? 1);
            $links_text = trim($_POST['links'] ?? '');
            $wxRaw = trim($_POST['wechat_url'] ?? '');
            if ($wxRaw !== '' && !preg_match('~^https?://~i', $wxRaw)) $wxRaw = 'https://' . $wxRaw;
            $wechat = $wxRaw;
            $size   = trim($_POST['size'] ?? '');
            $lang   = trim($_POST['language'] ?? '');
            $osEnv  = trim($_POST['os_env'] ?? '');

            // 资源名称留空时，尝试从粘贴的链接文案里自动提取（如「C盘清道夫v2.0.rar」）
            if ($title === '') {
                $auto = extract_resource_name($links_text);
                if ($auto !== '') $title = $auto;
            }

            if ($title === '') { $msg = ['err', '资源名称不能为空（粘贴的链接中也未识别到名称，请手动填写）']; }
            else {
                // 同名资源拦截：已上架则提示，不允许重复添加（编辑自身除外）
                $dup = db()->prepare('SELECT id FROM resources WHERE title=? AND id<>?');
                $dup->execute([$title, $id]);
                if ($dup->fetch()) {
                    $msg = ['err', '该资源已上架，请勿重复添加：' . $title];
                } else {
                    $pdo = db();
                    $useWx = res_has_wechat();
                    $extras = [];                       // 详情页扩展字段（存在才写，旧库兼容）
                    $extraMap = ['size'=>$size, 'language'=>$lang, 'os_env'=>$osEnv];
                    foreach ($extraMap as $col => $val) if (res_has_col($col)) $extras[$col] = $val;
                    $exCols = ''; $exPlace = ''; $exVals = [];
                    foreach ($extras as $col => $val) { $exCols .= ",$col"; $exPlace .= ',?'; $exVals[] = $val; }
                    $setEx = ''; foreach ($extras as $col => $val) { $setEx .= ",$col=?"; $exVals[] = $val; }

                    if ($id > 0) {
                        $params = [$cat_id, $title, $desc, $price, $status];
                        $set = 'cat_id=?,title=?,description=?,price=?,status=?';
                        if ($useWx) { $set .= ',wechat_url=?'; $params[] = $wechat ?: null; }
                        if ($setEx !== '') { $set .= $setEx; $params = array_merge($params, array_slice($exVals, count($extras), count($extras))); }
                        $params[] = $id;
                        $pdo->prepare("UPDATE resources SET $set WHERE id=?")->execute($params);
                    } else {
                        $cols = 'cat_id,title,description,price,status'; $ph = '?,?,?,?,?';
                        $vals = [$cat_id, $title, $desc, $price, $status];
                        if ($useWx) { $cols .= ',wechat_url'; $ph .= ',?'; $vals[] = $wechat ?: null; }
                        if ($exCols !== '') { $cols .= $exCols; $ph .= $exPlace; $vals = array_merge($vals, array_slice($exVals, 0, count($extras))); }
                        $cols .= ',created_at'; $ph .= ",datetime('now')";
                        $pdo->prepare("INSERT INTO resources ($cols) VALUES ($ph)")->execute($vals);
                        $id = $pdo->lastInsertId();
                    }
                    $pdo->prepare('DELETE FROM resource_links WHERE resource_id=?')->execute([$id]);
                    $useCode = rl_has_code();
                    $ins = $useCode
                        ? $pdo->prepare('INSERT INTO resource_links (resource_id,pan_type,url,code) VALUES (?,?,?,?)')
                        : $pdo->prepare('INSERT INTO resource_links (resource_id,pan_type,url) VALUES (?,?,?)');
                    $cnt = 0;
                    foreach (explode("\n", $links_text) as $line) {
                        $info = parse_link_line($line);
                        if (!$info) continue;
                        if ($useCode) {
                            $ins->execute([$id, $info['type'], $info['url'], $info['code'] ?: null]);
                        } else {
                            $ins->execute([$id, $info['type'], $info['url']]);
                        }
                        $cnt++;
                    }
                    $msg = ['ok', "已保存，共写入 {$cnt} 个链接（自动识别网盘/网站，已清洗为直达链接）"];
                }
            }
        } elseif ($act === 'toggle') {
            db()->prepare('UPDATE resources SET status=1-status WHERE id=?')->execute([intval($_POST['id'])]);
            $msg = ['ok', '状态已切换'];
        } elseif ($act === 'del') {
            $id = intval($_POST['id']);
            db()->prepare('DELETE FROM resources WHERE id=?')->execute([$id]);
            db()->prepare('DELETE FROM resource_links WHERE resource_id=?')->execute([$id]);
            $msg = ['ok', '资源已删除'];
        }
    }
}

$edit = null;
if (isset($_GET['edit'])) {
    $st = db()->prepare('SELECT * FROM resources WHERE id=?'); $st->execute([intval($_GET['edit'])]); $edit = $st->fetch();
    if ($edit) {
        $ls = db()->prepare('SELECT url, code FROM resource_links WHERE resource_id=? ORDER BY id');
        $ls->execute([$edit['id']]);
        $lines = [];
        foreach ($ls->fetchAll() as $row) {
            $lines[] = $row['url'] . (!empty($row['code']) ? ' #码:' . $row['code'] : '');
        }
        $edit_links = implode("\n", $lines);
        $edit_wechat = $edit['wechat_url'] ?? '';
    }
}
$list = db()->query('SELECT * FROM resources ORDER BY id DESC')->fetchAll();

$title = '资源管理';
require __DIR__ . '/head.php';
?>
<?php if ($analyze): ?>
<div class="card">
  <div class="card-header"><h4>链接分析结果（可修改后再上架）</h4></div>
  <div class="card-body">
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="act" value="save">
      <input type="hidden" name="id" value="<?= $edit ? $edit['id'] : 0 ?>">
      <input type="hidden" name="status" value="<?= $analyze['status'] ?>">
      <div class="row">
        <div class="col-md-6 mb-3">
          <label class="form-label">资源名称</label>
          <input class="form-control" name="title" value="<?= e($analyze['title']) ?>" required>
        </div>
        <div class="col-md-3 mb-3">
          <label class="form-label">所属分类</label>
          <select class="form-control" name="cat_id">
            <?php foreach ($cats as $c): ?><option value="<?= $c['id'] ?>" <?= (intval($analyze['cat_id']) === intval($c['id'])) ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-3 mb-3">
          <label class="form-label">价格（元，0=免费）</label>
          <input class="form-control" type="number" step="0.01" name="price" value="<?= e($analyze['price']) ?>">
        </div>
      </div>
      <div class="row">
        <div class="col-md-4 mb-3"><label class="form-label">大小（选填）</label><input class="form-control" name="size" value="<?= e($analyze['size'] ?? '') ?>" placeholder="如 3.1 MB"></div>
        <div class="col-md-4 mb-3"><label class="form-label">语言（选填）</label><input class="form-control" name="language" value="<?= e($analyze['language'] ?? '简体中文') ?>"></div>
        <div class="col-md-4 mb-3"><label class="form-label">运行环境（选填）</label><input class="form-control" name="os_env" value="<?= e($analyze['os_env'] ?? '') ?>" placeholder="如 Windows 7 及以上"></div>
      </div>
      <div class="mb-3">
        <label class="form-label">资源介绍</label>
        <textarea class="form-control" name="description" rows="2" placeholder="一句话介绍这个资源"><?= e($analyze['desc']) ?></textarea>
      </div>
      <div class="mb-3">
        <label class="form-label">公众号推文链接（选填，填写后卡片显示「微信推文」标签）</label>
        <input class="form-control" type="url" name="wechat_url" value="<?= e($analyze['wechat']) ?>" placeholder="https://mp.weixin.qq.com/s/xxxxx">
      </div>
      <div class="mb-3">
        <label class="form-label">网盘 / 网站链接（可直接修改；每行一个，保存时按此内容重新识别）</label>
        <textarea class="form-control" name="links" id="links" rows="4"><?= e($analyze['raw']) ?></textarea>
        <small class="form-text text-muted">下方为当前识别预览，保存时会按上面文本框里的内容重新解析。</small>
      </div>
      <?php if ($analyze['rows']): ?>
      <p class="text-muted mb-2">识别预览（共 <b><?= count($analyze['rows']) ?></b> 个有效链接）：</p>
      <div class="table-responsive mb-3">
        <table class="table table-bordered">
          <thead><tr><th style="width:120px;">类型</th><th>清洗后的直达链接</th><th style="width:120px;">提取码</th></tr></thead>
          <tbody>
          <?php foreach ($analyze['rows'] as $r): ?>
            <tr>
              <td><span class="badge" style="background:<?= $r['color'] ?>;color:#fff;"><?= e($r['label']) ?></span></td>
              <td><a href="<?= e($r['url']) ?>" target="_blank" rel="noopener"><?= e($r['url']) ?></a></td>
              <td><?= e($r['code'] ?: '—') ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php else: ?>
        <div class="alert alert-warning mb-3">未识别到任何有效链接。请确认文本框里包含以 <code>http(s)://</code> 开头的真实链接，或确实是网站地址。也可以只填公众号推文链接后直接上架。</div>
      <?php endif; ?>
      <button type="submit" class="btn btn-primary">确认并上架</button>
      <a href="resources.php<?= $edit ? '?edit=' . $edit['id'] : '' ?>" class="btn btn-default">返回完整表单</a>
    </form>
  </div>
</div>
<?php endif; ?>
<div class="card">
  <div class="card-header"><h4><?= $edit ? '编辑资源' : '上架新资源' ?></h4></div>
  <div class="card-body">
    <form method="post">
      <?= csrf_field() ?>
      <?php if ($edit): ?><input type="hidden" name="id" value="<?= $edit['id'] ?>"><?php endif; ?>
      <div class="row">
        <div class="col-md-6 mb-3">
          <label class="form-label">资源名称</label>
          <input class="form-control" id="title" name="title" value="<?= e($edit['title'] ?? '') ?>" required>
        </div>
        <div class="col-md-3 mb-3">
          <label class="form-label">所属分类</label>
          <select class="form-control" name="cat_id">
            <?php foreach ($cats as $c): ?><option value="<?= $c['id'] ?>" <?= ($edit && $edit['cat_id']==$c['id'])?'selected':'' ?>><?= e($c['name']) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-3 mb-3">
          <label class="form-label">价格（元，0=免费）</label>
          <input class="form-control" type="number" step="0.01" name="price" value="<?= e($edit['price'] ?? 0) ?>">
        </div>
      </div>
      <div class="row">
        <div class="col-md-4 mb-3"><label class="form-label">大小（选填）</label><input class="form-control" name="size" value="<?= e($edit['size'] ?? '') ?>" placeholder="如 3.1 MB"></div>
        <div class="col-md-4 mb-3"><label class="form-label">语言（选填）</label><input class="form-control" name="language" value="<?= e($edit['language'] ?? '') ?>"></div>
        <div class="col-md-4 mb-3"><label class="form-label">运行环境（选填）</label><input class="form-control" name="os_env" value="<?= e($edit['os_env'] ?? '') ?>" placeholder="如 Windows 7 及以上"></div>
      </div>
      <div class="row">
        <div class="col-md-9 mb-3">
          <label class="form-label">资源介绍</label>
          <textarea class="form-control" name="description" rows="2" placeholder="一句话介绍这个资源"><?= e($edit['description'] ?? '') ?></textarea>
        </div>
        <div class="col-md-3 mb-3">
          <label class="form-label">状态</label>
          <select class="form-control" name="status">
            <option value="1" <?= ($edit && $edit['status']==1)?'selected':'' ?>>上架</option>
            <option value="0" <?= ($edit && $edit['status']==0)?'selected':'' ?>>下架</option>
          </select>
        </div>
      </div>
      <div class="mb-3">
        <label class="form-label">网盘 / 网站链接（可直接粘贴整段分享文案，自动识别类型、清洗为直达链接、提取资源名）</label>
        <textarea class="form-control" name="links" id="links" rows="4" placeholder="例：我用夸克网盘给你分享了「C盘清道夫v2.0.rar」…链接：https://pan.quark.cn/s/f04b9f38caed"><?= e($edit_links ?? '') ?></textarea>
        <small class="form-text text-muted">每行一个链接；资源名称留空时会自动从文案提取（书名号 / 文件名）。整段文案里的提取码会自动识别并保存。</small>
      </div>
      <div class="mb-3">
        <label class="form-label">公众号推文链接（选填，填写后卡片会显示「微信推文」标签，点击直达你的文章）</label>
        <input class="form-control" type="url" name="wechat_url" id="wechat_url" value="<?= e($edit_wechat ?? '') ?>" placeholder="https://mp.weixin.qq.com/s/xxxxxxxx">
        <small class="form-text text-muted">留空则不显示该标签。建议填你推荐这款软件时的公众号文章地址。</small>
      </div>
      <button type="submit" name="act" value="analyze" class="btn btn-info">分析链接</button>
      <button type="submit" name="act" value="save" class="btn btn-primary"><?= $edit ? '保存修改' : '上架资源' ?></button>
      <?php if ($edit): ?><a class="btn btn-default" href="resources.php">取消</a><?php endif; ?>
    </form>
  </div>
</div>

<div class="card">
  <div class="card-header"><h4>资源列表（共 <?= count($list) ?> 个）</h4></div>
  <div class="card-body">
    <?php if ($msg): ?><div class="alert alert-<?= $msg[0]==='ok'?'success':'danger' ?>"><?= e($msg[1]) ?></div><?php endif; ?>
    <div class="table-responsive">
      <table class="table table-hover">
        <thead><tr><th>ID</th><th>名称</th><th>分类</th><th>价格</th><th>状态</th><th>推文</th><th>操作</th></tr></thead>
        <tbody>
        <?php foreach ($list as $r): ?>
          <tr>
            <td><?= $r['id'] ?></td>
            <td><?= e(cut($r['title'], 24)) ?></td>
            <td><?= e(cat_name($cats, $r['cat_id'])) ?></td>
            <td><?= $r['price'] > 0 ? '¥' . $r['price'] : '免费' ?></td>
            <td><?= $r['status'] ? '<span class="badge bg-success">上架</span>' : '<span class="badge bg-secondary">下架</span>' ?></td>
            <td><?= (!empty($r['wechat_url'])) ? '<a class="btn btn-sm btn-default" href="'.e($r['wechat_url']).'" target="_blank" rel="noopener" title="查看推文"><span class="mdi mdi-wechat"></span></a>' : '—' ?></td>
            <td>
              <a href="resources.php?edit=<?= $r['id'] ?>" class="btn btn-sm btn-default">编辑</a>
              <form method="post" style="display:inline;"><?= csrf_field() ?><input type="hidden" name="act" value="toggle"><input type="hidden" name="id" value="<?= $r['id'] ?>"><button class="btn btn-sm btn-warning"><?= $r['status']?'下架':'上架' ?></button></form>
              <form method="post" style="display:inline;" onsubmit="return confirm('确认删除该资源及其链接？');"><?= csrf_field() ?><input type="hidden" name="act" value="del"><input type="hidden" name="id" value="<?= $r['id'] ?>"><button class="btn btn-sm btn-danger">删除</button></form>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
<script>
(function () {
  var title = document.getElementById('title');
  var links = document.getElementById('links');
  if (!title || !links) return;
  // 粘贴整段分享文案后，若标题仍为空，自动从文案提取资源名填入（保存前即可见）
  function autoFill() {
    if (title.value.trim() !== '') return;          // 用户已手动填则不覆盖
    var text = links.value;
    if (!text.trim()) return;
    var m;
    if ((m = text.match(/[「【“]([^」】”]{1,60})[」】”]/))) { title.value = m[1].trim(); return; }
    if ((m = text.match(/([\p{L}\p{N}_\-.]+\.(?:rar|zip|7z|tar|gz|tgz|bz2|exe|apk|ipa|pdf|mp4|mkv|avi|mov|docx?|xlsx?|pptx?|txt|iso|dmg|deb|rpm|msi|img|torrent|epub|mobi))/iu))) { title.value = m[1].trim(); return; }
    if ((m = text.match(/["']([^"']{2,60})["']/))) { title.value = m[1].trim(); return; }
  }
  links.addEventListener('blur', autoFill);
})();
</script>
<?php require __DIR__ . '/footer.php'; ?>
