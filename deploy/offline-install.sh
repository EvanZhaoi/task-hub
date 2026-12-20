#!/usr/bin/env bash
set -Eeuo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")/.."

# 不拉取镜像，不操作共享 Nginx，也不自动启动定时任务。
docker image inspect php:8.5.13-fpm-trixie >/dev/null
for file in vendor/autoload.php vendor/predis/predis/composer.json public/build/manifest.json; do
    if [[ ! -s "$file" ]]; then
        printf '发布包缺少 %s，请检查开发机打包结果。\n' "$file" >&2
        exit 1
    fi
done

docker build --pull=false --network=none --target app \
    --tag "taskhub-app:${TASKHUB_VERSION:-1.0.0}" .
printf 'TaskHub 应用镜像已构建，未启动服务。\n'

