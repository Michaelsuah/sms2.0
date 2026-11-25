# Decision Register Trace (Section 32 → prompts)

Every confirmed decision D-01..D-71 (D-13..D-19 and D-48 intentionally unused per Section 32) mapped to the prompt(s) that implement or verify it. Prompt 47 re-verifies all.

| Decision | Summary | Implementing prompt(s) |
|---|---|---|
| D-01 | Independent ecosystem; no EMIS/Ministry dependency | 01, 40 |
| D-02 | Governance hierarchy Principal→DEO→County Officer→Ministry | 10, 34 |
| D-03 | Governance and platform administration are separate authorization domains | 07 |
| D-04 | All modules core; central activation; deactivation never deletes | 08 |
| D-05 | Hostinger KVM 4 production baseline | 11, 39, 43 |
| D-06 | Blade + Livewire + Tailwind + bundled Alpine; no Bootstrap/jQuery defaults | 00, 09 |
| D-07 | Self-hosted School Network Map | 14 |
| D-08 | Learner ID and School-specific Student ID formats | 16 |
| D-09 | Per-student subscription billing separate from school finance | 26 |
| D-10 | Online Learning two modes | 31, 32 |
| D-11 | Database-per-school tenancy | 05 |
| D-12 | All v1.2 confirmed decisions preserved | 01, 47 |
| D-20 | Offboarding 30+90, warning inside, 120 days | 13 |
| D-21 | Two-person tenant deletion approval | 13 |
| D-22 | Cancelled school website offline; directory Inactive | 13, 33 |
| D-23 | Reactivation until scheduled deletion timestamp | 13 |
| D-24 | Offboarding stage notices; parent template | 13 |
| D-25 | Non-default retention only by written agreement | 13 |
| D-26 | Verification continues after offboarding via central index | 27 |
| D-27 | Unexpired transfer codes verifiable while suspended; no new codes | 28 |
| D-28 | Orange single SMS provider; second adapter by trigger | 18, 45 |
| D-29 | SMS credits never expire | 18 |
| D-30 | SMS refund policy per failure type | 18, 40 |
| D-31 | 500-credit emergency allowance per term with recovery | 18 |
| D-32 | SMS top-up prices are configuration | 18 |
| D-33 | Mobile Money from signed agreements; manual verification | 26, 40 |
| D-34 | Subscription price configured by management | 26 |
| D-35 | USD default subscription currency; USD/LRD payments | 26 |
| D-36 | RPO 1h, RTO 4h/8h targets | 11, 39 |
| D-37 | 99.5% internal availability target | 39, 43 |
| D-38 | Descriptive early-grade assessment | 20, 21 |
| D-39 | Redistricting with permanent codes | 10 |
| D-40 | Financial holds disabled in production until legal confirmation | 27 |
| D-41 | Device records 12 months then anonymized | 30 |
| D-42 | Device block/revoke notifications | 30 |
| D-43 | Portal credential delivery rules | 27 |
| D-44 | No AfroLandTech fee for access slips | 27 |
| D-45 | Two-person manual tenant exports | 13 |
| D-46 | School notified of manual exports within 1 business day | 13 |
| D-47 | Raw export only at offboarding under contract | 13 |
| D-49 | Base school record set always active | 08 |
| D-50 | Assessment Components feed period grade | 20 |
| D-51 | Central verification index with hashes + minimal metadata | 27 |
| D-52 | Learner ID sequence; Student ID derivation; 99-district limit | 10, 16 |
| D-53 | Jitsi Meet starting engine; pilot required | 32 |
| D-54 | Live media always on separate server | 32, 43 |
| D-55 | Recordings off by default; legal/consent prerequisite | 32 |
| D-56 | Practical school accounting; GL deferred | 24 |
| D-57 | Public transfer status shows status only | 28 |
| D-58 | Aggregated-only governance data; expiring named-record grants | 34 |
| D-59 | Small-count suppression 1–4 with complementary suppression | 34, 37 |
| D-60 | Maker-checker list | 38 (verification across 13, 16, 24, 26, 27, 14, 34, 15) |
| D-61 | Mandatory server-enforced MFA for privileged roles | 06 |
| D-62 | Map tiles prepared off-server as versioned releases | 14 |
| D-63 | Per-school storage quotas; learning content never only on VPS | 31, 39 |
| D-64 | Lucide icons; AfroLandTech component library; Flux free only if licence fits | 09 |
| D-65 | Online Learning records in tenant DB; central holds allocation only | 31 |
| D-66 | Feature states with impact preview | 08 |
| D-67 | Billing eligibility Active on snapshot date | 26 |
| D-68 | Selection-order bulk allocation; unallocated excess | 26 |
| D-69 | Report definitions versioned; no invented Ministry forms | 34 |
| D-70 | Ministry accounts only on written authorization | 34 |
| D-71 | School-side manual subscription payment expenditure line | 24 |
