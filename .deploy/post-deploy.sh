#!/usr/bin/env bash
# Run by deploy-app after the Laravel cache step, with COMPOSE_FILE and APP_SERVICE set.
# deploy-app restarts PHP-FPM, the worker, the scheduler, Reverb and the builder right after this.
set -euo pipefail

docker compose exec -T "$APP_SERVICE" php artisan migrate --force
