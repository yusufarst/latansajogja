#!/usr/bin/env bash
# Runs at every start: serves the app on port 8000 and repeats the synthetic sign-in details.
set -euo pipefail

nohup php artisan serve --host=0.0.0.0 --port=8000 > storage/logs/serve.log 2>&1 &
echo
echo "Aplikasi siap di port 8000 (tab PORTS). Data di Codespace ini sintetis."
if [ -f storage/logs/demo-akun.txt ]; then
    cat storage/logs/demo-akun.txt
fi
