# PHP + Nginx image with the extensions/runtime maintained by webdevops.
FROM webdevops/php-nginx:8.3

ENV WEB_DOCUMENT_ROOT=/app \
    PHP_DATE_TIMEZONE=Asia/Jakarta \
    PHP_DISPLAY_ERRORS=0 \
    APP_DEBUG=0

WORKDIR /app
COPY --chown=application:application . /app
COPY docker/install-and-start.sh /usr/local/bin/lisna-install-and-start
COPY docker/nginx-security.conf /opt/docker/etc/nginx/vhost.common.d/10-lisna-security.conf
RUN chmod 0755 /usr/local/bin/lisna-install-and-start \
    && mkdir -p /app/uploads /var/lib/lisna \
    && chown -R application:application /app/uploads /var/lib/lisna

EXPOSE 80
CMD ["/usr/local/bin/lisna-install-and-start"]
