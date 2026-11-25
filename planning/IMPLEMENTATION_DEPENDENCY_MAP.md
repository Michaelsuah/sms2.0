# Implementation Dependency Map

Arrows mean "must be complete before". Derived from §21, §21.1, §29.D and §27.

```mermaid
flowchart TD
  P00[00 Laravel project + Docker] --> P01[01 Architecture review]
  P01 --> P02[02 Claude Code framework]
  P02 --> P03[03 Quality gates + CI]
  P03 --> P04[04 Application foundation]
  P04 --> P05[05 Multi-tenancy]
  P05 --> P06[06 Authentication + MFA]
  P06 --> P07[07 Authorization domains]
  P07 --> P08[08 Feature activation]
  P04 --> P09[09 Design system]
  P07 --> P10[10 Registries + assignments]
  P05 --> P11[11 Backup/monitoring baseline]
  P08 & P09 & P10 & P11 --> P12[12 Platform onboarding]
  P12 --> P13[13 Tenant lifecycle + export]
  P12 --> P14[14 School Network Map]
  P12 --> P15[15 Academic structure]
  P15 --> P16[16 Learner identity + students]
  P16 --> P17[17 Classes, timetable, sponsors, staff]
  P17 --> P18[18 Notification Engine + SMS ledger]
  P18 --> P19[19 Attendance]
  P17 --> P20[20 Assessment]
  P20 --> P21[21 Results + grade sheets + alerts]
  P18 --> P21
  P21 --> P22[22 Promotion + graduation]
  P17 --> P23[23 School finance]
  P23 --> P24[24 Funds/budgets/accounting + D-71]
  P17 & P23 --> P25[25 HR + Payroll]
  P16 & P18 --> P26[26 Subscription billing]
  P24 -. D-71 cross-workflow duplicate check completed in .-> P26
  P22 & P23 --> P27[27 Documents + verification + holds]
  P27 --> P28[28 Transfers]
  P27 & P28 & P18 --> P29[29 Communication + portals]
  P19 & P20 & P16 --> P30[30 PWA + offline]
  P17 & P18 --> P31[31 Online Learning 4A]
  P31 --> P32[32 Live classroom 4B]
  P14 & P27 & P28 --> P33[33 Public websites + directory]
  P10 & P22 & P19 --> P34[34 Governance + reporting]
  P23 & P25 --> P35[35 Extended ops A]
  P34 --> P36[36 Extended ops B]
  P34 --> P37[37 Reporting consolidation]
  P37 --> P38[38 Security hardening]
  P38 --> P39[39 Infra/DR/capacity]
  P39 --> P40[40 Integration readiness]
  P40 --> P41[41 System-wide testing]
  P41 --> P42[42 Security audit + pentest]
  P42 --> P43[43 Production deployment]
  P43 --> P44[44 Pilot rollout]
  P44 --> P45[45 Phase 7 by trigger]
  P44 --> P46[46 Documentation + handover]
  P45 & P46 --> P47[47 Final acceptance]
```

Note on 24 and 26: the D-71 duplicate check in Prompt 24 reads the synchronized subscription copy created in Prompt 26. Prompt 24 therefore builds the expenditure line with the duplicate check against school expenditures. Prompt 26 then extends the check to synchronized subscription payments and adds the cross-workflow test. Both prompts state this explicitly.

## Module dependency summary (§21 / §21.1)
- Everything → foundations (05–08) + base record set (15–17).
- Results chain: Grade Submission → Grading formulas → Results → Promotion → Graduation → Documents → Transfers.
- Notifications: every triggering module → Notification Engine → SMS credit ledger. Never the reverse.
- Finance chain: Fee structure → Billing → Income/Expenditure → Funds → Budgets/Procurement → Accounting; Payroll → HR + Expenditure + Currency.
- Subscription billing → Student snapshot + Learner ID. It is independent of school Finance; the only bridge is D-71.
- Governance → registries + assignments + aggregation snapshots.
- Public services → publication store and verification indexes.
- Live Classroom → Online Learning + separate media server.
- No academic module depends on Student Financial Categories or on subscription status.
