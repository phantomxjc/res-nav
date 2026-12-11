/* ----------------------------------------------------------------------------
 * Bing 背景「跨日自动换图」小脚本（v3 - 直出代理版）
 * ----------------------------------------------------------------------------
 * 背景图已直接指向 assets/bing.php（该文件向 Bing 取图并直出，自带 HTTP 缓存：
 * 次日 10:00 前浏览器不重复下载）。本脚本只负责一件事：
 *   - 页面长时间开着、本地日期跨天后，自动把背景重新指到新的 ?d=YYYY-M-D，
 *     让浏览器去 bing.php 取当日新图（带淡入，不闪）。
 * 不再轮询、不再 parse JSON、不再写本地文件。
 * ---------------------------------------------------------------------------- */
(function () {
    if (window.__rnBgReady) return;
    window.__rnBgReady = true;

    var bgEl   = document.getElementById('rnBg');
    var fadeEl = document.getElementById('rnBgFade');
    if (!bgEl) return;

    function dayKey() {
        var d = new Date();
        return d.getFullYear() + '-' + (d.getMonth() + 1) + '-' + d.getDate();
    }
    function dailyUrl() {
        return 'assets/bing.php?d=' + dayKey();
    }

    var current = dayKey();

    function applyBg(url) {
        if (!url) return;
        if (fadeEl) fadeEl.style.opacity = '1';        // 先盖蒙版
        var img = new Image();
        img.onload = function () {
            bgEl.style.backgroundImage = 'url("' + url + '")';
            if (fadeEl) fadeEl.style.opacity = '0.55';  // 图片就绪再揭幕（淡入，不闪）
        };
        img.onerror = function () {
            if (fadeEl) fadeEl.style.opacity = '1';     // 失败保留渐变兜底
        };
        img.src = url;
    }

    function check() {
        var k = dayKey();
        if (k !== current) {       // 跨日 → 换新图
            current = k;
            applyBg(dailyUrl());
        }
    }

    // 每分钟检查一次日期是否跨天（几乎零开销，仅在跨日那一刻才会真正请求）
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () { setInterval(check, 60 * 1000); });
    } else {
        setInterval(check, 60 * 1000);
    }
})();
