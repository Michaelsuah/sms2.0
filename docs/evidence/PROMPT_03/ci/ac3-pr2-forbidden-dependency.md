# AC3 — PR #2 adds jquery: CI fails (D-06)
PR: https://github.com/Michaelsuah/sms2.0/pull/2 (closed without merging; branch deleted)
Run: https://github.com/Michaelsuah/sms2.0/actions/runs/45880036059
Merge state reported by GitHub with protection applied: BLOCKED

```
Frontend build and dependency policy	fail	28s	https://github.com/Michaelsuah/sms2.0/actions/runs/45880036059/job/140118316689	
Tests (Pest)	fail	1m0s	https://github.com/Michaelsuah/sms2.0/actions/runs/45880036059/job/140118316558	
Build app image	pass	3m34s	https://github.com/Michaelsuah/sms2.0/actions/runs/45880036059/job/140116776752	
Claude Code hook tests	pass	26s	https://github.com/Michaelsuah/sms2.0/actions/runs/45880036059/job/140116776354	
Docs integrity	pass	33s	https://github.com/Michaelsuah/sms2.0/actions/runs/45880036059/job/140118316538	
E2E (Playwright + axe)	pass	2m9s	https://github.com/Michaelsuah/sms2.0/actions/runs/45880036059/job/140118316559	
Lint (Pint)	pass	32s	https://github.com/Michaelsuah/sms2.0/actions/runs/45880036059/job/140118316669	
Security scanners	pass	1m15s	https://github.com/Michaelsuah/sms2.0/actions/runs/45880036059/job/140118316550	
Static analysis (PHPStan)	pass	31s	https://github.com/Michaelsuah/sms2.0/actions/runs/45880036059/job/140118316565	

```

## Failure lines
```
Frontend build and dependency policy |    FAILED  Tests\Unit\Engineering\ForbiddenFrontendDependenciesTest > packag…   
Frontend build and dependency policy |   +    0 => 'dependencies: jquery',
Frontend build and dependency policy |   Tests:    2 failed, 53 passed (55 assertions)
Frontend build and dependency policy | make: *** [Makefile:118: deps-policy] Error 1
Tests (Pest) |    FAILED  Tests\Acceptance\Prompt00\Ac4FrontendStackTest > AC4: no standalo…   
Tests (Pest) |    FAILED  Tests\Unit\Engineering\ForbiddenFrontendDependenciesTest > packag…   
Tests (Pest) |   +    0 => 'dependencies: jquery',
Tests (Pest) |   +    59 => 'jquery',
Tests (Pest) |   Tests:    3 failed, 191 passed (320 assertions)
Tests (Pest) | make: *** [Makefile:105: pest] Error 1
```
