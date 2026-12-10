# A "new release" for the deployment checks of T-DP-04: the image under test plus one additive migration (a new table and a
# nullable column) and its own version. CI only; never published.
ARG BASE
FROM ${BASE}
ARG NEXT_VERSION=smoke-next
ENV APP_VERSION=${NEXT_VERSION}
COPY --chown=www-data:www-data additive-migration.php /var/www/html/database/migrations/2099_01_01_000000_smoke_additive.php
