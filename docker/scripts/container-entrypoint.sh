#!/bin/sh

set -eu

# 新卷继承镜像中的目录权限，旧卷在首次切换前由管理员一次性修正。
mkdir -p \
    storage/app/private \
    storage/app/public \
    storage/framework/cache/data \
    storage/framework/sessions \
    storage/framework/views \
    storage/logs \
    bootstrap/cache

# 配置缓存基于容器启动时注入的 .env.production 生成，不把生产密钥写入镜像。
php artisan config:cache --no-interaction
php artisan view:cache --no-interaction

exec "$@"
