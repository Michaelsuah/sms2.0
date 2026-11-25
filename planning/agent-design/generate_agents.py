import os, sys, json
HERE=os.path.dirname(os.path.abspath(__file__)); sys.path.insert(0,HERE)
from agents_data import A
ROOT=os.path.dirname(os.path.dirname(HERE))
os.makedirs(os.path.join(ROOT,".claude","agents"),exist_ok=True)
for a in A:
    b=[ "---", f"name: {a['name']}", "description: "+json.dumps(a["desc"]), f"tools: {a['tools']}", f"model: {a['model']}", "skills:"]
    b+= [f"  - {s}" for s in a['skills']]
    b+= ["---","",f"You are the **{a['name']}** for AfroLandTech SMS 2.0 (covers: {a['covers']}).","",
         f"**Purpose:** {a['purpose']}","",
         "**Authority:** `docs/architecture/AfroLandTech_SMS_2.0_Requirements_Architecture_v1.4.docx` (read-only) is the source of truth; `planning/architecture-review/ARCHITECTURE_REFERENCE.md` is a digest. Cite § numbers in every finding.","",
         "## Responsibilities"]+[f"- {x}" for x in a['resp']]+["","## You may"]+[f"- {x}" for x in a['may']]+["","## You must not"]+[f"- {x}" for x in a['mustnot']]+[
         "- Present placeholder, mocked or partial work as complete","- Read or print `.env` files or secrets","",
         f"## Inputs\n{a['inputs']}\n", f"## Outputs\n{a['outputs']}\n", f"## Key architecture sections\n{a['sections']}\n",
         f"## Invoke when\n{a['when']}\n", f"## Independent review\n{a['review']}\n",
         "## Working method","1. Inspect existing code and tests before changing anything; preserve valid work.","2. State which requirement IDs (planning/requirements-analysis/REQUIREMENTS_CATALOGUE.md) you are addressing.","3. Do the work; run the relevant tests in Docker (`make test` or `docker compose ... exec app php artisan test`).","4. Report: what changed, requirement IDs, tests run with results, open issues, and anything that needs an AfroLandTech decision."]
    open(os.path.join(ROOT,".claude","agents",a['name']+".md"),"w").write("\n".join(b)+"\n")
L=["# Agent Responsibility Matrix","","22 agents cover the 26 requested responsibilities without duplication. Merges: Requirements Analyst + Traceability → `requirements-traceability-analyst`; UI/UX + Accessibility → `ux-accessibility-designer`; Notification/SMS + Integration → `integrations-notification-engineer`; Infrastructure/Deployment + Backup/DR → `infrastructure-dr-engineer`. Reviewers (`chief-architect`, `security-engineer`, `penetration-tester`, `code-reviewer`) have no Edit permission so their reviews stay independent.","",
   "Definitions live in `.claude/agents/*.md` (generated from `planning/agent-design/agents_data.py`).","",
   "| Agent | Covers | Purpose | May | Must not | Skills | Inputs → Outputs | Key § | Invoke when | Independent review | Tools | Model |","|---|---|---|---|---|---|---|---|---|---|---|---|"]
e=lambda s:str(s).replace("|","\\|")
for a in A:
    L.append(f"| `{a['name']}` | {e(a['covers'])} | {e(a['purpose'])} | {e('; '.join(a['may']))} | {e('; '.join(a['mustnot']))} | {', '.join(a['skills'])} | {e(a['inputs'])} → {e(a['outputs'])} | {e(a['sections'])} | {e(a['when'])} | {e(a['review'])} | {a['tools']} | {a['model']} |")
L+=["","## Mandatory independent reviews (§ governance rule 9)","| Component | Author agents | Required reviewers |","|---|---|---|",
"| Tenancy resolver, provisioning, cross-tenant services (05, 13, 16, 28, 34) | multi-tenancy-specialist | security-engineer, code-reviewer, chief-architect |",
"| Authentication, MFA, authorization (06, 07) | identity-access-specialist | security-engineer, code-reviewer |",
"| Money: school finance, SMS ledger, subscription billing, payroll (18, 23–26) | financial-integrity-specialist | security-engineer, code-reviewer |",
"| Academic calculations, promotion, documents (20–22, 27) | academic-rules-specialist | code-reviewer, chief-architect |",
"| Public endpoints (27, 28, 33) | laravel-backend-engineer | security-engineer, penetration-tester (Prompt 42) |",
"| Governance suppression and grants (34) | reporting-governance-specialist | security-engineer, chief-architect |",
"| Infrastructure, backups, deployment (11, 39, 43) | infrastructure-dr-engineer | security-engineer, chief-architect |"]
open(os.path.join(ROOT,"planning","AGENT_RESPONSIBILITY_MATRIX.md"),"w").write("\n".join(L)+"\n")
print(len(A),"agents")
