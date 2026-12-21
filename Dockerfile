# 服务器使用已有的 PHP 镜像；OPcache 已内置，Redis 由 vendor 中的 Predis 连接。
FROM php:8.5.13-fpm-trixie AS app

RUN docker-php-ext-install -j2 pdo_mysql

COPY docker/php/taskhub.ini /usr/local/etc/php/conf.d/zz-taskhub.ini
COPY docker/php/taskhub-fpm.conf /usr/local/etc/php-fpm.d/zz-taskhub.conf
COPY docker/scripts/container-entrypoint.sh /usr/local/bin/taskhub-entrypoint

WORKDIR /var/www/html

# 只复制运行文件，不把生产密钥、开发缓存或解压目录里的其他文件带进镜像。
COPY app ./app
COPY bootstrap ./bootstrap
COPY config ./config
COPY public ./public
COPY resources/views ./resources/views
COPY routes ./routes
COPY vendor ./vendor
COPY artisan composer.json composer.lock ./

# 上传自 Mac 的目录可能仅属主可读。仅运行目录允许 PHP 写入。
RUN chmod 755 /usr/local/bin/taskhub-entrypoint \
    && chmod -R a+rX /var/www/html \
    && test -s public/build/manifest.json \
    && php -r 'require "vendor/autoload.php"; exit(class_exists(\Predis\Client::class) && extension_loaded("pdo_mysql") ? 0 : 1);' \
    && mkdir -p storage/app/private storage/app/public storage/framework/cache/data \
        storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache

# PHP-FPM、调度器和 docker compose exec 默认使用同一账号，避免生成 root 属主的日志。
# Tinker 在可写的临时目录创建用户配置，不需要开放项目目录的写权限。
ENV HOME=/tmp
# 发布包可能保留 Mac 上的 0600 权限，配置由 root 持有、运行账号只读。
RUN chmod 0644 /usr/local/etc/php/conf.d/zz-taskhub.ini /usr/local/etc/php-fpm.d/zz-taskhub.conf
USER www-data
RUN test -r /usr/local/etc/php/conf.d/zz-taskhub.ini && php-fpm -t

ENTRYPOINT ["taskhub-entrypoint"]
CMD ["php-fpm", "-F"]
