# The ops resource `latansajogja-ops` of Coolify builds this file (base directory /deploy/ops): the same image as the web
# resource, without the web server. It runs the schedule, backups, recovery and `app:migrate` (docs/10-DATA-PROTECTION.md
# §2) and holds OPS_CONTAINER=true in Coolify. release.yml's release pull request rewrites the pin on the FROM line,
# never a person; the all-zero digest means "nothing released yet".
FROM ghcr.io/yusufarst/latansajogja@sha256:0000000000000000000000000000000000000000000000000000000000000000
STOPSIGNAL SIGTERM
# ops:work touches storage/framework/ops-heartbeat every second; the container is healthy while it is fresh.
HEALTHCHECK --interval=30s --timeout=5s --start-period=60s --retries=3 \
    CMD test "$(( $(date +%s) - $(stat -c %Y /var/www/html/storage/framework/ops-heartbeat 2>/dev/null || echo 0) ))" -lt 120 || exit 1
CMD ["php", "artisan", "ops:work"]
