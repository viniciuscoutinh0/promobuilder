---
paths:
    - "**"
---

# Docker (MANDATORY)

This project runs inside Docker. **Always** execute project commands inside the app container — never on the host.

- `<app_service>` is the `<prefix>_php` service in `compose.yaml` (`app_php` in the boilerplate), workdir `/var/www/html`.
- Prefix every command: `docker compose exec -T <app_service> <command>`.

Examples:

```bash
docker compose exec -T <app_service> php artisan route:list
docker compose exec -T <app_service> php artisan test --compact
docker compose exec -T <app_service> composer show --direct
docker compose exec -T <app_service> vendor/bin/pint --format agent app routes tests database
docker compose exec -T <app_service> npm run build
```

Notes:

- Services follow the `deploy-app` convention: `<prefix>_php`, `<prefix>_http`, `<prefix>_redis`, `<prefix>_worker`. `<prefix>` is the server folder name with `-` replaced by `_`. `bin/rename-app <folder>` (also run by `init.sh`) rewrites it in the compose files, the nginx `fastcgi_pass`, `.env.example`, `.env`, `.mcp.json` and `README.md`. `compose.yaml` is the source of truth.
- Dev = `compose.yaml` + `compose.override.yaml` (loaded automatically, code mounted as a volume). Production = `compose.yaml` + `compose.prod.yaml` (code baked into the image); never add a code volume to `compose.prod.yaml`.
- If container is down: `docker compose up -d` first.
- Host-only exceptions: `docker`/`docker compose` itself and git.
