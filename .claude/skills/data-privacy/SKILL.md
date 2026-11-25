---
name: data-privacy
description: "Privacy-by-design checks for minors' data, data minimization, purpose-limited governance access, retention and consent across AfroLandTech SMS 2.0."
---

# data-privacy

Covers: Data privacy. Applies to AfroLandTech SMS 2.0 (architecture v1.4, `docs/architecture/`).

## Workflow
1. List personal data fields touched and their purpose.
2. Minimize: only fields the feature needs; mask in public/verification outputs.
3. Classify for retention (Category 1/2/3, §9.10.4).
4. Check consent requirements (alumni contact, achievements publication, recordings, transfers).
5. Audit sensitive reads (welfare, discipline, clinic, payroll, HR disciplinary, exports).
6. Record in docs/privacy/<module>.md.

## Checklist
- [ ] No PII in URLs/logs
- [ ] Device registry minimal (no IMEI/phone/location)
- [ ] Health/welfare never in portals, packets, analytics
- [ ] Financial category never on academic docs/portals

## Quality bar
Privacy note exists per module; sensitive-read audit tests pass.

## Always
- Inspect existing code first; preserve valid work.
- Cite requirement IDs and § numbers.
- Never present placeholders as complete; never invent prices, agreements, legal answers or approvals.
