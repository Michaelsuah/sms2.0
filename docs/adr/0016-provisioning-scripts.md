# ADR 0016 — KVM 4 provisioning scripts: idempotent bash, authorization-gated

- Status: Proposed (Prompt 11). Reviews: docs/reviews/prompt-11-code-review.md, docs/reviews/prompt-11-security-review.md.
- **Type:** implementation recommendation (Prompt 11 task 7 "Scripts are idempotent shell or Ansible (choose by ADR)"). It changes no confirmed decision. It implements D-05 (Hostinger KVM 4), §9.6, §19.2.1–§19.2.3, D-54 and CLAUDE.md rule 8.
- **Date:** 2 December 2026 (Prompt 11).
- Requirements: INF-01, INF-02, SEC-02 (runbook part), OPS-06.

## Decision

**[IMPL-REC]** Idempotent **bash** scripts in `infra/kvm4/` (`provision.sh`, `lib/common.sh`, `steps/*.sh`, `files/*` templates), run on the host by an operator with sudo. Not Ansible.

| Considered | Why not chosen |
|---|---|
| Ansible | Needs a control machine and a Python/Ansible toolchain kept in step with the host; for one VPS it adds more moving parts than it removes. Can be adopted later when there are several servers (§19.2.5) |
| Cloud-init only | Runs once at creation; cannot re-apply a changed configuration idempotently |

## Properties

1. **Idempotent:** a file is written only when its content differs, packages are installed only when missing, a service restarts only when its configuration changed (`install_content`, `apt_install`, `changed`).
2. **Plan mode:** `--plan` renders every file into a scratch directory and prints every command without changing the machine. Tests use it (tests/infra/run.sh); reviewers can read the exact result.
3. **Authorization gate** (CLAUDE.md rule 8, EV-21): a real run refuses unless given a record that is committed in the deployments folder of docs/decisions, has `AUTHORIZED` in its file name, names `infra/kvm4/provision.sh` and the target host, and the machine's host name matches. The Claude Code hook also blocks remote commands. The full record format (dates, expiry, release binding) is Prompt 43's.
4. **Nothing invented:** domains, contacts, the off-server destination, the MySQL buffer pool, `max_connections` and Redis `maxmemory` are required inputs; the example file's `MEASURE-ME` markers stop a real run.
5. **D-54:** the run stops if a live media package (Jitsi, coturn, Janus, mediasoup) is installed.
6. Application deployment and migrations are not part of provisioning (Prompt 43).
7. Tested by `make infra-test`: ShellCheck, plan rendering with property checks, promtool/amtool on the rendered monitoring files, and every gate refusal executed as root in a throw-away Ubuntu 24.04 container.
