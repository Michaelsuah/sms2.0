# Governance (always loaded)

1. `docs/architecture/AfroLandTech_SMS_2.0_Requirements_Architecture_v1.4.docx` is **authoritative and read-only**. Never edit, re-save, move or "update" it. If you find a conflict, ambiguity or gap, write it to `docs/decisions/open-questions.md` and ask AfroLandTech. Never resolve it silently.
2. Do not change, remove, reinterpret or replace a confirmed decision (D-01…D-71). When you need something technically that the document doesn't specify, record it as an **implementation recommendation** in an ADR (`docs/adr/`). Never present it as a product decision.
3. Every piece of work cites requirement IDs (`planning/requirements-analysis/REQUIREMENTS_CATALOGUE.md`) and § numbers.
4. **No fake completion.** Placeholders, stubs, TODOs, mocked behaviour or skipped tests must never be reported as complete. Anything partial is reported as partial.
5. **Never invent** prices, fees, exchange rates, provider APIs or terms, legal requirements, Ministry approvals, statutory rates, national curricula or capacity figures. Use the safe interim behaviour from `planning/risk-register/RISK_AND_EXTERNAL_DEPENDENCY_REGISTER.md`.
6. A prompt is complete only when its acceptance criteria all pass and the evidence is in `docs/evidence/PROMPT_NN/`. Never delete, skip or weaken an acceptance test to make a suite pass.
7. **No production deployment** and no production data access without an authorization record in `docs/decisions/deployments/` written by AfroLandTech. Hooks enforce this.
8. Inspect existing code before changing it and preserve valid work. Don't rewrite modules that already work without a reason.
9. Critical components (tenancy, authentication/authorization, money, academic calculations, documents, public endpoints, governance privacy, infrastructure) need an independent review (code-reviewer + security-engineer/chief-architect) before merge.
10. Run commands inside Docker (`make …` or `docker compose …`). Never read or print `.env` files or secrets.
