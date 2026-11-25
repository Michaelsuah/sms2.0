import os, sys, json
HERE=os.path.dirname(os.path.abspath(__file__)); sys.path.insert(0,HERE)
from skills_data import S
from agents_data import A
ROOT=os.path.dirname(os.path.dirname(HERE))
users={s['name']:[a['name'] for a in A if s['name'] in a['skills']] for s in S}
for s in S:
    d=os.path.join(ROOT,".claude","skills",s['name']); os.makedirs(d,exist_ok=True)
    b=["---",f"name: {s['name']}","description: "+json.dumps(s['desc']),"---","",f"# {s['name']}","",
       f"Covers: {s['covers']}. Applies to AfroLandTech SMS 2.0 (architecture v1.4, `docs/architecture/`).","",
       "## Workflow"]+[f"{i}. {w}" for i,w in enumerate(s['workflow'],1)]+["","## Checklist"]+[f"- [ ] {c}" for c in s['check']]+[
       "","## Quality bar",s['quality'],"","## Always","- Inspect existing code first; preserve valid work.","- Cite requirement IDs and § numbers.","- Never present placeholders as complete; never invent prices, agreements, legal answers or approvals.",""]
    open(os.path.join(d,"SKILL.md"),"w").write("\n".join(b))
e=lambda x:str(x).replace("|","\\|")
L=["# Skill Register","",f"{len(S)} project skills in `.claude/skills/<name>/SKILL.md` (generated from `planning/agent-design/skills_data.py`). Skills load automatically when their description matches the task, or explicitly via `/<name>`; agents preload the skills listed in their frontmatter.","",
   "Consolidation of the 36 requested skill areas: Docker + container security → `docker-compose-containers`; multi-tenancy + tenant isolation testing → `tenancy-isolation`; auth + MFA + permission testing → `auth-mfa-authorization`; requirements extraction + traceability → `alt-requirements-traceability`; PWA + offline sync → `pwa-offline-sync`; database design + migrations → `mysql-schema-migrations`; UI/UX review + accessibility → `ux-accessibility`.","",
   "| Skill | Covers | When to use | Workflow steps | Checklist items | Quality bar | Used by agents |","|---|---|---|---|---|---|---|"]
for s in S: L.append(f"| `{s['name']}` | {e(s['covers'])} | {e(s['desc'])} | {len(s['workflow'])} | {len(s['check'])} | {e(s['quality'])} | {', '.join(users[s['name']]) or 'any (invoked by commands)'} |")
open(os.path.join(ROOT,"planning","SKILL_REGISTER.md"),"w").write("\n".join(L)+"\n")
missing=[sk for a in A for sk in a['skills'] if sk not in users]
print(len(S),"skills; missing refs:",missing)
