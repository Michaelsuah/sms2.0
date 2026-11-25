---
description: "Container security review (Trivy + compose hardening checks)"
disable-model-invocation: true
---
Use devops-container-engineer with docker-compose-containers. Run `trivy image sms20-app:dev`, `trivy config .`, and check compose files for: published DB/Redis ports, docker.sock mounts, root users, missing no-new-privileges, secrets in literals, unpinned tags, Jitsi services (forbidden here). Write findings to docs/security/containers-<date>.md.
