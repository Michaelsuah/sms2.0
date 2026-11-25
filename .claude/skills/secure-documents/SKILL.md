---
name: secure-documents
description: "Generate, register, store and verify official documents and uploads: templates, numbering, immutable PDFs with SHA-256, verification codes, central hash index, signed downloads."
---

# secure-documents

Covers: Secure document management. Applies to AfroLandTech SMS 2.0 (architecture v1.4, `docs/architecture/`).

## Workflow
1. Render from versioned template with finalized data only; record template version.
2. Assign number server-side from per-type counter; never offline.
3. Store PDF in file storage; compute SHA-256; registry row immutable; reissue supersedes.
4. Generate ≥16-char verification code from unambiguous alphabet; store hash; print code + QR.
5. Register in central index: hash(code), hash(number), type, date, school, status, masked name — nothing else.
6. Downloads via short-lived signed URLs after permission/hold checks; log every download.

## Checklist
- [ ] Signature/seal images only usable inside rendering
- [ ] Never regenerate issued PDFs from live data
- [ ] Grade change after issue flags 'affected by later change'

## Quality bar
Tamper test (modified PDF) detected by checksum comparison.

## Always
- Inspect existing code first; preserve valid work.
- Cite requirement IDs and § numbers.
- Never present placeholders as complete; never invent prices, agreements, legal answers or approvals.
