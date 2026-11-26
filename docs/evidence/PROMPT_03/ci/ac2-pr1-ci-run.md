# AC2 — PR #1 CI run (all jobs green)
PR: https://github.com/Michaelsuah/sms2.0/pull/1
Run: https://github.com/Michaelsuah/sms2.0/actions/runs/45879049565
Head commit: ade5d87898bac45c152b6fb9ad071476032f438d

```
Build app image	pass	4m19s	https://github.com/Michaelsuah/sms2.0/actions/runs/45879049565/job/140113404782	
Claude Code hook tests	pass	30s	https://github.com/Michaelsuah/sms2.0/actions/runs/45879049565/job/140113405304	
Docs integrity	pass	32s	https://github.com/Michaelsuah/sms2.0/actions/runs/45879049565/job/140115281331	
E2E (Playwright + axe)	pass	2m1s	https://github.com/Michaelsuah/sms2.0/actions/runs/45879049565/job/140115281273	
Frontend build and dependency policy	pass	34s	https://github.com/Michaelsuah/sms2.0/actions/runs/45879049565/job/140115281279	
Lint (Pint)	pass	33s	https://github.com/Michaelsuah/sms2.0/actions/runs/45879049565/job/140115281310	
Security scanners	pass	1m43s	https://github.com/Michaelsuah/sms2.0/actions/runs/45879049565/job/140115281294	
Static analysis (PHPStan)	pass	35s	https://github.com/Michaelsuah/sms2.0/actions/runs/45879049565/job/140115281214	
Tests (Pest)	pass	1m15s	https://github.com/Michaelsuah/sms2.0/actions/runs/45879049565/job/140115281342	

```

## Key result lines from the job logs
```
Claude Code hook tests | All fixtures: 152 passed, 0 failed
Docs integrity |   Tests:    6 passed (7 assertions)
E2E (Playwright + axe) |   10 passed (11.5s)
Frontend build and dependency policy |   Tests:    55 passed (55 assertions)
Lint (Pint) |     PASS   .......................................................... 50 files  
Security scanners | 6:56PM INF no leaks found
Security scanners | Scanners: clean
Security scanners | detected, as expected
Security scanners | │ /src/.cache/sms20-app.tar (alpine 3.24.4) │ alpine │        0        │
Static analysis (PHPStan) |  [OK] No errors                                                                 
Tests (Pest) |   Tests:    1 todo (0 assertions)
Tests (Pest) |   Tests:    194 passed (320 assertions)
Tests (Pest) |   all of app/    42.9% of 7 statements (informational)
Tests (Pest) |   app/Modules    n/a  (no executable code yet; minimum 60% applies once code exists)
Tests (Pest) |   app/Support    n/a  (no executable code yet; minimum 60% applies once code exists)
Tests (Pest) | Coverage gate (phase 0 thresholds, statement coverage)
Tests (Pest) | Coverage gate: passed
```
