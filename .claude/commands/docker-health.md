---
description: "Check the Docker development/test stack health"
disable-model-invocation: true
---
Run `docker compose -f compose.yaml -f compose.dev.yaml ps`, check every health status, `docker compose ... config -q`, app `php artisan about`, DB connectivity to central + tenant DBs, Redis ping, queue worker running, scheduler running, Mailpit reachable, Vite reachable. Report a table and fix guidance.
