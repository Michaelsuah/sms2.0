---
description: "Run the full or filtered test suite in Docker"
argument-hint: "[filter|group]"
disable-model-invocation: true
---
Run in the test stack:
```
docker compose -f compose.yaml -f compose.test.yaml run --rm app sh -c 'vendor/bin/pint --test && vendor/bin/phpstan analyse --memory-limit=1G && php artisan test --parallel $ARGUMENTS'
```
Then, unless a filter was given, run the browser profile E2E. Summarise pass/fail counts, failures with file:line, and save junit output to docs/evidence/latest/. Never skip or delete failing tests to get green.
