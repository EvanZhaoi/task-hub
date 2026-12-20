# TaskHub 离线部署：复用共享 Nginx

服务器项目目录为 `/docker/taskhub`。已有 nginx:1.30.8-alpine3.24 负责 18080:18080，
加入了 client-net，挂载 /docker/nginx/html 到 /etc/nginx/html。
TaskHub 只构建 PHP 镜像，app 和 scheduler 共用，宿主机无需开放 PHP 的 9000 端口。
只允许受信任的容器加入能访问 PHP-FPM 的网络。

## 1. Mac 打包

在项目根目录操作。联网环境先对实际发布版本执行 `composer audit --locked --no-dev`，
评估并处理安全公告。离线开发机需要已有对应版本的 vendor 和 node_modules 或本地缓存。
Predis 是 Composer 生产依赖，不需要 redis.tgz。不要删除离线依赖目录。

```bash
php artisan config:clear
composer install --no-dev --optimize-autoloader
npm run typecheck
npm run build
# 只在上面全部成功后打包。真实配置、缓存及开发机的 Vite 地址不随包发布。
mkdir -p dist
COPYFILE_DISABLE=1 tar --no-xattrs -czf dist/taskhub-1.0.0.tar.gz \
  --exclude='bootstrap/cache/*.php' --exclude='public/hot' --exclude='public/storage' \
  --exclude='.DS_Store' app bootstrap config public resources/views routes vendor artisan \
  composer.json composer.lock Dockerfile compose.yaml .dockerignore docker deploy/offline-install.sh
```

## 2. 服务器准备与构建

首次将压缩包上传到 /docker/taskhub，在该目录解压。后续版本使用干净目录解压，避免残留旧文件。
已有部署不要覆盖真实 .env.production。首次可单独上传填好的生产配置，或根据仓库 .env.production.example 创建。
设置 APP_KEY、APP_URL=http://服务器IP:18080、REDIS_CLIENT=predis、数据库、Redis、邮件和外部接口。
确保 SSO 已注册对应 /sso/callback。已有数据库禁止重跑 database/schema.sql，它会删表。

```bash
cd /docker/taskhub
tar -xzf taskhub-1.0.0.tar.gz
chmod 600 .env.production
docker compose config --quiet
bash deploy/offline-install.sh
# 先启动 PHP，确认配置和数据库正确后再启动可能发送邮件的调度器。
docker compose up -d --no-build --pull never app
docker compose exec app php artisan about --only=environment
```

## 3. 共享 Nginx

```bash
# 仅公开静态资源，不复制 PHP、环境变量或整个项目。
mkdir -p /docker/nginx/html/taskhub/build
cp -R public/build/. /docker/nginx/html/taskhub/build/
chmod -R a+rX /docker/nginx/html/taskhub
docker exec nginx ls /etc/nginx/html/taskhub/build/assets
```

首次备份 /docker/nginx/conf/nginx.conf，将 docker/nginx/default.conf 的 server 段追加到
原 http 块内，不能覆盖其他项目，也不要重复添加监听。单文件挂载时需原位写入，避免编辑器替换 inode。
确认容器实际读到新配置且测试通过，才重载：

```bash
docker exec nginx nginx -T 2>&1 | grep 'listen 18080'
docker exec nginx nginx -t && docker exec nginx nginx -s reload
curl -i http://127.0.0.1:18080/up
```

确认返回 200，并从浏览器验证登录、前端资源和其他站点。再启动调度器：

```bash
docker compose up -d --no-build --pull never scheduler
docker compose ps
docker compose logs --tail=100 app scheduler
```

后续改版本时，构建及启动前在同一终端执行 `export TASKHUB_VERSION=新版本号`，同步对应静态资源。
共享 Nginx 配置未变时无需重载。
