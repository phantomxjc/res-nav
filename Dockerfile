# res-nav —— PHP 资源导航站 一键部署镜像
# 基于官方 php:8.2-apache，内置 pdo_sqlite / curl / mbstring（SQLite 单文件库，无需 MySQL）
FROM php:8.2-apache

# 编译 pdo_sqlite / curl / mbstring 扩展所需的系统开发库
# libsqlite3-dev 必须装：docker-php-ext-install pdo_sqlite 编译时要 pkg-config 的 sqlite3 包
RUN apt-get update \
 && apt-get install -y --no-install-recommends libcurl4-openssl-dev libonig-dev libsqlite3-dev \
 && rm -rf /var/lib/apt/lists/*

# PHP 扩展（应用用 PDO SQLite 单文件库；背景图用 curl 拉 Bing 每日一图）
RUN docker-php-ext-install pdo pdo_sqlite \
 && docker-php-ext-install curl mbstring

# 允许 .htaccess（如后续需要重写规则）
RUN a2enmod rewrite || true

# docker/ 下只放容器启动用的 CLI 脚本，禁止通过 HTTP 访问
RUN printf '<Directory /var/www/html/docker>\n  Require all denied\n</Directory>\n' \
    > /etc/apache2/conf-available/docker-deny.conf \
 && a2enconf docker-deny

WORKDIR /var/www/html

# 复制整个项目
COPY . /var/www/html

# 运行权限
RUN chown -R www-data:www-data /var/www/html \
 && chmod -R 755 /var/www/html

# 入口脚本：按需自动安装（建表 + 写 config.php），再启动 Apache
COPY docker/entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh

ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
CMD ["apache2-foreground"]
