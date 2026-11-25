---
description: "Security review of the branch or module (code, config, dependencies, secrets)"
argument-hint: "[module]"
disable-model-invocation: true
---
Use security-engineer with laravel-security and data-privacy. Run Gitleaks, composer audit, npm audit, Trivy fs/config. Threat-model `$ARGUMENTS`; check checklist items; verify rate limits, hashed codes, signed URLs, encrypted casts, sensitive-read audit, maker-checker where D-60 applies. Write `docs/security/reviews/<date>-<scope>.md` with severity and fix guidance. Do not modify code.
