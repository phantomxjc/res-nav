#!/bin/sh
# res-nav 容器入口：AUTO_INSTALL=1 且尚未生成 config.php 时，自动建表并写入配置，
# 之后无条件启动 Apache。需要走网页安装向导时，把 AUTO_INSTALL 设为 0 即可。
set -e

if [ "${AUTO_INSTALL:-1}" = "1" ] && [ ! -f /var/www/html/config.php ]; then
  echo "[res-nav] 未检测到 config.php，执行自动安装…"
  php /var/www/html/docker/auto-install.php
fi

exec apache2-foreground
