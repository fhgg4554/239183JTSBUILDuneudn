# JTS Build 平台（仅 Web 平台；Worker 由 GitHub Actions 运行，见 .github/workflows/worker.yml）
#
# 适用于以 Dockerfile 构建的容器型云托管（Zeabur / Railway / Render / Sealos 等）。
# 重要：请把 /app/web/data 挂载为持久卷，否则重新部署后用户、积分、任务、机器人凭据会丢失。
#
# v1.1.0：额外安装 PHP gd 扩展（含 FreeType），否则 Gregwar/Captcha 图形验证码不可用；
# 官方镜像已内置 openssl 扩展（SMTP SSL/TLS 发信）与 mbstring 可选的兜底实现。
FROM php:8.3-cli

RUN apt-get update \
    && apt-get install -y --no-install-recommends libfreetype6-dev libpng-dev libjpeg62-turbo-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" gd \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /app

COPY web/ /app/web/

# 内置服务器支持多进程（Linux 下有效），避免 Worker 轮询与用户请求互相阻塞
ENV PHP_CLI_SERVER_WORKERS=4
ENV PORT=8080

EXPOSE 8080
VOLUME ["/app/web/data"]

CMD ["sh", "-c", "php -S 0.0.0.0:${PORT:-8080} -t web web/router.php"]
