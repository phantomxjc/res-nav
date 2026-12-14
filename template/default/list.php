<?php
/** @var array $categories */
/** @var array $list */
/** @var array $linksByRes */
/** @var array $countByCat */
/** @var int $catId */
/** @var string $q */
/** @var string $viewMode */

$colors = ['#2C73D2','#D65DB1','#00C9A7','#009EFA','#FFA400','#EA5455','#7367F0','#0FBBB6','#F5365C','#28C76F'];
// 网盘/网站显示名直接使用 pan_detect() 返回的 label（含「网站链接」「百度网盘」等），不再用缩写映射

function first_glyph($title) {
    $t = trim((string)$title);
    if ($t === '') return '*';
    $first = mb_substr($t, 0, 1, 'UTF-8');
    return $first;
}

function renderMylist($groupId, $groupName, $resources, $linksByRes, $color, $count = null) {
    ?>
    <ul class="mylist row lyr-grid" id="<?= e($groupId) ?>">
      <li class="title" style="border-left-color:<?= $color ?>;">
        <span class="lyr-title-dot" style="background:<?= $color ?>;"></span>
        <?= e($groupName) ?>
        <span class="lyr-title-count"><?= $count !== null ? intval($count) : count($resources) ?> 个资源</span>
      </li>
      <?php if (!$resources): ?>
        <li style="grid-column:1/-1;text-align:center;color:#94a3b8;padding:30px;font-size:14px;">该分类暂无资源</li>
      <?php else: foreach ($resources as $r):
          $links = $linksByRes[$r['id']] ?? [];
          $paid  = floatval($r['price']) > 0;
          $wechat = !empty($r['wechat_url']);
          $glyph = first_glyph($r['title']);
      ?>
        <li class="lyr-card">
          <div class="lyr-inner" style="border-left-color:<?= $color ?>;">
            <div class="lyr-head">
              <span class="lyr-glyph" style="background:<?= $color ?>;"><?= e($glyph) ?></span>
              <div class="lyr-title"><a href="detail.php?id=<?= intval($r['id']) ?>" title="查看详情"><?= e($r['title']) ?></a></div>
              <?php if ($paid): ?>
                <span class="lyr-price">¥<?= e($r['price']) ?></span>
              <?php else: ?>
                <span class="lyr-free">FREE</span>
              <?php endif; ?>
            </div>
            <?php if (!empty($r['description'])): ?>
              <?php
                $d = strip_tags($r['description']);
                $dShort = mb_substr($d, 0, 70, 'UTF-8');
                $dMore  = mb_strlen($d, 'UTF-8') > 70;
              ?>
              <div class="lyr-desc"><?= e($dShort) ?><?= $dMore ? '...' : '' ?></div>
            <?php endif; ?>
            <div class="lyr-pans">
              <?php if ($paid): ?>
                <a class="lyr-pan lyr-locked" href="buy.php?rid=<?= $r['id'] ?>">
                  <span class="mdi mdi-lock-outline"></span>购买后获取
                </a>
              <?php elseif ($links): ?>
                <?php foreach ($links as $l):
                    $p = pan_detect($l['url']);
                    $code = $l['code'] ?? '';
                ?>
                  <?php // 提取码不再显示在卡片上：改挂 data-code，点击链接时自动复制到剪贴板 ?>
                  <a class="lyr-pan" style="background:<?= $p['color'] ?>;" href="<?= e($l['url']) ?>" target="_blank" rel="noopener noreferrer"<?php if ($code !== ''): ?> data-code="<?= e($code) ?>"<?php endif; ?>>
                    <?= e($p['label']) ?>
                  </a>
                <?php endforeach; ?>
              <?php elseif (!$wechat): ?>
                <span class="lyr-pan lyr-empty"><span class="mdi mdi-link-off"></span>暂无链接</span>
              <?php endif; ?>
              <?php if ($wechat): ?>
                <a class="lyr-pan lyr-wechat" style="background:#07c160;" href="<?= e($r['wechat_url']) ?>" target="_blank" rel="noopener noreferrer">
                  <span class="mdi mdi-wechat"></span>微信推文
                </a>
              <?php endif; ?>
            </div>
          </div>
        </li>
      <?php endforeach; endif; ?>
    </ul>
    <?php
}

// ===== 渲染逻辑 =====
if ($q !== '') {
    // 搜索模式：单一段落包含全部命中结果
    if ($list) {
        renderMylist('search', '搜索 "'.e($q).'" · 共 '.count($list).' 个结果', $list, $linksByRes, '#4e6ef2', count($list));
    } else {
        echo '<div class="rn-empty">没有匹配 "<b>'.e($q).'</b>" 的资源，<a href="index.php">看看全部</a></div>';
    }
} elseif ($viewMode === 'single' && $catId > 0) {
    // 单分类视图（从 URL ?cat=ID 服务器端过滤好了）
    if ($list) {
        // 当前分类信息（从 list 第一条即可）
        $catName = $list[0]['cat_name'] ?? '';
        renderMylist('group_'.$catId, $catName ?: '该分类', $list, $linksByRes, $colors[$catId % count($colors)], count($list));
    } else {
        echo '<div class="rn-empty">该分类暂无资源，<a href="index.php">看看全部</a></div>';
    }
} else {
    // 全部分组视图（首页）
    if (!$categories) {
        echo '<div class="rn-empty">暂无分类，去 <a href="admin/login.php">后台</a> 添加分类和资源吧~</div>';
    } else {
        $byCat = [];
        foreach ($list as $r) $byCat[intval($r['cat_id'])][] = $r;
        $gi = 0;
        foreach ($categories as $c) {
            $gi++;
            $color = $colors[($gi - 1) % count($colors)];
            $resources = $byCat[intval($c['id'])] ?? [];
            $count = $countByCat[intval($c['id'])] ?? 0;
            renderMylist('group_'.$c['id'], $c['name'], $resources, $linksByRes, $color, $count);
        }
    }
}
