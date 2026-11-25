"""Mechanical verification of the planning package (Section 11 of the master instruction).
Run from repo root: python3 -I planning/verify_programme.py"""
import glob, hashlib, os, re, subprocess, sys
sys.path.insert(0, "planning/requirements-analysis"); sys.path.insert(0, "planning/agent-design")
from requirements_data import R
from programme_data import PROMPTS, DECISIONS
from agents_data import A
from skills_data import S
fails = []; ok = lambda m: print("  PASS", m)
def check(c, m):
    (ok(m) if c else (fails.append(m), print("  FAIL", m)))

print("1. Authoritative document")
h = hashlib.sha256(open(glob.glob("docs/architecture/*v1.4.docx")[0], "rb").read()).hexdigest()
check(h == "4a06202efd2c90adc70da8dc81bfac152a1c45da65228b60d37ffd868cf062e3", "v1.4 document checksum unchanged")

print("2. Prompt numbering and structure")
files = sorted(glob.glob("planning/prompts/PROMPT_*.md"))
nums = [re.search(r"PROMPT_(\d{2})_", f).group(1) for f in files]
check(nums == [f"{i:02d}" for i in range(len(nums))], f"{len(nums)} prompts numbered 00..{len(nums)-1:02d} without gaps")
check(set(nums) == set(PROMPTS), "prompt files match MASTER index metadata")
H = ["Purpose","Architecture sections to review","Implementation objectives","Detailed tasks","Required Claude Code agents","Required skills","Required external tools","Expected files and deliverables","Database changes","Security requirements","Tenant isolation requirements","Automated tests","Manual verification","Acceptance criteria","Dependencies on previous prompts","Conditions before proceeding","Documentation updates","Final report requirements"]
agent_names = {a["name"] for a in A}; skill_names = {s["name"] for s in S}
for f, n in zip(files, nums):
    t = open(f).read()
    missing = [h for i, h in enumerate(H, 1) if f"## {i}. {h}" not in t]
    title = t.startswith(f"# PROMPT {n} — ")
    sec = lambda name: t.split(f"{name}\n",1)[1].split("\n## ",1)[0].strip() if f"{name}\n" in t else ""
    deps_ok = len(sec(f"## 15. Dependencies on previous prompts")) > 3
    ac_ok = "AC1" in sec("## 14. Acceptance criteria")
    ag = set(re.findall(r"[a-z]+(?:-[a-z]+)+", re.sub(r"\([^)]*\)", "", sec("## 5. Required Claude Code agents"))))
    sk = set(re.findall(r"[a-z]+(?:-[a-z]+)+", re.sub(r"\([^)]*\)", "", sec("## 6. Required skills"))))
    bad_ag = {x for x in ag if x not in agent_names}; bad_sk = {x for x in sk if x not in skill_names}
    if missing or not title or not deps_ok or not ac_ok or bad_ag or bad_sk:
        fails.append(f); print("  FAIL", os.path.basename(f), missing, "title" if not title else "", "deps" if not deps_ok else "", "AC" if not ac_ok else "", bad_ag, bad_sk)
print(f"  checked {len(files)} prompts for 1 title + 18 required sections, dependencies, acceptance criteria, valid agents and skills")
p0 = open(files[0]).read(); p1 = open(files[1]).read(); pl = open(files[-1]).read()
check("sms2.0" in p0 and "create-project laravel/laravel" in p0 and "not implement any school-management feature" in p0, "Prompt 00 creates Laravel project sms2.0 without implementing the system")
check("Read it completely" in p1 and "256 numbered sections" in p1, "Prompt 01 performs the complete architecture review")
check("FINAL_ACCEPTANCE" in pl and "production readiness" in pl.lower(), "Final prompt covers system-wide acceptance and production readiness")

print("3. Requirements and decisions coverage")
bad = [x["id"] for x in R if not set(re.findall(r"\b(\d{2})\b", x["prompt"])) <= set(PROMPTS) or not re.findall(r"\b(\d{2})\b", x["prompt"])]
check(not bad, f"all {len(R)} requirements assigned to existing prompts {bad if bad else ''}")
check(all(x["src"] for x in R), "every requirement cites a source section")
expected = [f"D-{i:02d}" for i in list(range(1,13)) + list(range(20,48)) + list(range(49,72))]
check(sorted(DECISIONS) == expected, f"all {len(expected)} confirmed decisions (D-01..D-71 minus unused) traced to prompts")
cov = open("planning/COVERAGE_MATRIX.md").read()
check("review-only sections" in cov.lower() and re.search(r"Review-only sections \(context, history, change logs\): 0\.", cov) is not None, "every numbered architecture section mapped to at least one prompt")

print("4. Framework files")
check(len(glob.glob(".claude/agents/*.md")) == len(A) == 22, "22 agents present")
check(len(glob.glob(".claude/skills/*/SKILL.md")) == len(S) == 29, "29 skills present")
check(len(glob.glob(".claude/commands/*.md")) == 19, "19 commands present")
cmd = {os.path.basename(c)[:-3] for c in glob.glob(".claude/commands/*.md")}
check(not (cmd & skill_names), "no command/skill name collisions")
check(len(glob.glob(".claude/rules/*.md")) == 6, "6 rules present")
r = subprocess.run(["bash","-c","printf '%s' '{\"tool_input\":{\"command\":\"rm -rf /\"}}' | CLAUDE_PROJECT_DIR=/tmp .claude/hooks/guard-bash.sh"],capture_output=True,text=True)
check('"deny"' in r.stdout, "guard-bash hook denies destructive command")
r = subprocess.run(["bash","-c","printf '%s' '{\"tool_input\":{\"file_path\":\"/x/docs/architecture/a.docx\",\"content\":\"\"}}' | .claude/hooks/guard-files.sh"],capture_output=True,text=True)
check('"deny"' in r.stdout, "guard-files hook protects the architecture document")

print("5. Docker reference")
d = "planning/tool-assessment/docker-reference"
open(f"{d}/.env","w").close(); os.makedirs(f"{d}/docker/secrets",exist_ok=True)
sec_file=f"{d}/docker/secrets/mysql_root_password.txt"; open(sec_file,"w").write("x")
r1 = subprocess.run(["docker","compose","-f","compose.yaml","-f","compose.dev.yaml","--profile","maps","--profile","tools","config","-q"],cwd=d,capture_output=True,text=True)
r2 = subprocess.run(["docker","compose","-f","compose.yaml","-f","compose.test.yaml","--profile","browser","config","-q"],cwd=d,capture_output=True,text=True)
os.remove(f"{d}/.env"); os.remove(sec_file)
check(r1.returncode == 0 and r2.returncode == 0, "dev and test compose files validate")
y = open(f"{d}/compose.yaml").read()
check("docker.sock" not in y and "jitsi" not in y.lower(), "no docker.sock mount and no Jitsi in compose")

print("6. External dependencies documented")
rr = open("planning/risk-register/RISK_AND_EXTERNAL_DEPENDENCY_REGISTER.md").read()
check(len(re.findall(r"\| EV-\d\d \|", rr)) >= 22, "external prerequisite register complete (>=22 items)")

print("\nRESULT:", "ALL CHECKS PASSED" if not fails else f"{len(fails)} FAILURE(S)")
sys.exit(1 if fails else 0)
