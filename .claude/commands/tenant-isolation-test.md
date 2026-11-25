---
description: "Run and extend the cross-tenant isolation suite"
argument-hint: "[module]"
disable-model-invocation: true
---
Use multi-tenancy-specialist with tenancy-isolation.
1. Enumerate routes, Livewire actions, jobs, file paths, exports, map endpoints added since last run (filter `$ARGUMENTS`).
2. Ensure each has an A-vs-B isolation test; add missing ones.
3. Run `docker compose -f compose.yaml -f compose.test.yaml run --rm app php artisan test --group=isolation`.
4. Report coverage (endpoints with/without tests) and results. Any failure is blocking.
