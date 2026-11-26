"""Generate planning artefacts from requirements_data.py and programme_data.py.
Run from repo root:  python3 -I planning/requirements-analysis/generate.py
"""
import csv, os, re, sys
HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, HERE)
from requirements_data import R
from programme_data import PROMPTS, DECISIONS
PLAN = os.path.dirname(HERE)

def esc(s): return str(s).replace("|", "\\|").replace("\n", " ")

def prompt_nums(p):
    return sorted(set(re.findall(r"\b(\d{2})\b", p)))

# 1. CSV
with open(os.path.join(HERE, "requirements.csv"), "w", newline="") as f:
    w = csv.DictWriter(f, fieldnames=list(R[0].keys())); w.writeheader(); w.writerows(R)

# 2. Catalogue
cols = ["id","src","req","owner","deps","db","roles","sec","tests","done","phase","prompt","kind"]
hdr = ["ID","Source §","Requirement (what must be implemented)","Owner","Depends on","DB","Roles / permissions","Security & privacy","Required tests","Completion criteria","Phase","Prompt","Kind"]
L = ["# Requirements Catalogue — AfroLandTech SMS 2.0 (from Architecture v1.4)", "",
     "Generated from `requirements_data.py`. Do not edit by hand; edit the data file and regenerate.", "",
     "**Kinds:** `REQ` = requirement stated in the v1.4 document; `IMPL-REC` = implementation recommendation needed to realise a confirmed decision (not a product decision); `REMOVED` = row withdrawn, kept with its reason (never deleted). "
     "**DB:** CDB = central platform DB, SDB = school DB, FS = file storage. **EV** = external validation required (Section 26.2).", "",
     f"Total rows: {len(R)} ({sum(1 for x in R if x['kind']=='REQ')} REQ, {sum(1 for x in R if x['kind']=='IMPL-REC')} IMPL-REC, {sum(1 for x in R if x['kind']=='REMOVED')} REMOVED).", "",
     "## Product requirements (REQ)", "", "| " + " | ".join(hdr) + " |", "|" + "---|"*len(hdr)]
for x in R:
    if x["kind"] == "REQ": L.append("| " + " | ".join(esc(x[c]) for c in cols) + " |")
L += ["", "## Implementation recommendations (IMPL-REC) — not product decisions", "", "| " + " | ".join(hdr) + " |", "|" + "---|"*len(hdr)]
for x in R:
    if x["kind"] == "IMPL-REC": L.append("| " + " | ".join(esc(x[c]) for c in cols) + " |")
L += ["", "## Removed rows (kept for history)", "", "| " + " | ".join(hdr) + " |", "|" + "---|"*len(hdr)]
for x in R:
    if x["kind"] == "REMOVED": L.append("| " + " | ".join(esc(x[c]) for c in cols) + " |")
open(os.path.join(HERE, "REQUIREMENTS_CATALOGUE.md"), "w").write("\n".join(L) + "\n")

# 3. Decision trace
L = ["# Decision Register Trace (Section 32 → prompts)", "", "Every confirmed decision D-01..D-71 (D-13..D-19 and D-48 intentionally unused per Section 32) mapped to the prompt(s) that implement or verify it. Prompt 47 re-verifies all.", "",
     "| Decision | Summary | Implementing prompt(s) |", "|---|---|---|"]
for k, (s, p) in DECISIONS.items(): L.append(f"| {k} | {esc(s)} | {p} |")
open(os.path.join(HERE, "DECISION_TRACE.md"), "w").write("\n".join(L) + "\n")

# 4. Coverage matrix
L = ["# Coverage Matrix", "", "Architecture section → requirement/module → assigned prompt → responsible agent → tools → acceptance test → status.",
     "Status values: `Planned` (prompt written, not executed). Claude Code updates the status column in `IMPLEMENTATION_PROMPT_EXECUTION_REGISTER.md` and `planning/requirements-analysis/traceability/` as prompts execute.", "",
     "| Architecture § | Requirement / module | Prompt | Responsible agent | Required tools | Acceptance test | Status |", "|---|---|---|---|---|---|---|"]
LIVE = [x for x in R if x["kind"] != "REMOVED"]
for x in LIVE:
    nums = prompt_nums(x["prompt"]) or ["—"]
    first = nums[0]
    agent = PROMPTS[first][3].split(",")[0].strip() if first in PROMPTS else "—"
    tools = PROMPTS[first][4] if first in PROMPTS else "—"
    L.append(f"| {esc(x['src'])} | {x['id']}: {esc(x['owner'])} — {esc(x['req'][:110])}{'…' if len(x['req'])>110 else ''} | {', '.join(nums)} | {agent} | {esc(tools)} | {esc(x['tests'])} | Planned |")
# section coverage appendix
secs = [l.strip() for l in open(os.path.join(PLAN, "architecture-review", "section_list.txt")) if l.strip()]
corpus = " ".join(x["src"] for x in LIVE) + " " + " ".join(v[5] for v in PROMPTS.values())
L += ["", "## Appendix — every numbered architecture section and where it is addressed", "",
      "Matching is by section number appearing in a requirement source or a prompt's review list; parent sections inherit from children. `All` prompts (01, 47) review every section.", "",
      "| Section | Addressed by | Prompts |", "|---|---|---|"]
unmapped = []
for s in secs:
    num = s.split(" ")[0].rstrip(".")
    hits = [n for n, v in PROMPTS.items() if re.search(r"(?<![\d.])" + re.escape(num) + r"(?![\d])", v[5])]
    hits += [n for x in R if re.search(r"(?<![\d.])" + re.escape(num) + r"(?![\d])", x["src"]) for n in prompt_nums(x["prompt"]) if x["kind"] != "REMOVED"]
    hits = sorted(set(hits))
    # range support e.g. 10.4.1–10.4.3, 11.9–11.17, 8.2–8.5, 9.1–9.9
    if not hits:
        for n, v in PROMPTS.items():
            for a, b in re.findall(r"(\d+(?:\.\d+)*)[–-](\d+(?:\.\d+)*)", v[5] + " " ):
                pa, pb, pn = a.split("."), b.split("."), num.split(".")
                if len(pa)==len(pb)==len(pn) and pa[:-1]==pn[:-1]==pb[:-1] and int(pa[-1])<=int(pn[-1])<=int(pb[-1]): hits.append(n)
        for x in R:
            for a, b in re.findall(r"(\d+(?:\.\d+)*)[–-](\d+(?:\.\d+)*)", x["src"]):
                pa, pb, pn = a.split("."), b.split("."), num.split(".")
                if len(pa)==len(pb)==len(pn) and pa[:-1]==pn[:-1]==pb[:-1] and int(pa[-1])<=int(pn[-1])<=int(pb[-1]): hits += prompt_nums(x["prompt"])
        hits = sorted(set(hits))
    if not hits:
        # child sections
        kids = set()
        for x in R:
            if re.search(r"(?<![\d.])" + re.escape(num) + r"\.\d", x["src"]): kids.update(prompt_nums(x["prompt"]))
        for n, v in PROMPTS.items():
            if re.search(r"(?<![\d.])" + re.escape(num) + r"\.\d", v[5]): kids.add(n)
        hits = sorted(kids)
    how = "direct" if hits else "review only (01, 47)"
    if not hits: unmapped.append(s)
    L.append(f"| {esc(s)} | {how} | {', '.join(hits) if hits else '01, 47'} |")
L += ["", f"Sections addressed by implementation prompts: {len(secs)-len(unmapped)} of {len(secs)}. Review-only sections (context, history, change logs): {len(unmapped)}."]
open(os.path.join(PLAN, "COVERAGE_MATRIX.md"), "w").write("\n".join(L) + "\n")

# 4b. Traceability matrix skeleton (never overwrites a status already recorded)
TM = os.path.join(os.path.dirname(PLAN), "docs", "traceability", "TRACEABILITY_MATRIX.md")
prev = {}
if os.path.exists(TM):
    for line in open(TM):
        cells = [c.strip() for c in line.strip().strip("|").split("|")]
        if not re.fullmatch(r"[A-Z0-9]+-\d+", cells[0]): continue
        if len(cells) >= 8: prev[cells[0]] = cells[4:8]
        elif len(cells) == 6: prev[cells[0]] = cells[2:6]  # layout before Prompt 01
L = ["# Traceability matrix", "",
     "Requirement → code → test → evidence. Generated by `planning/requirements-analysis/generate.py` from the catalogue; "
     "status, code, test and evidence cells already recorded are kept on regeneration. "
     "Statuses: Not started, Partial, Done (only with a passing test reference), Gated-EV (safe interim behaviour built; production input missing). "
     "IMPL-REC rows are implementation recommendations, not product decisions. Removed rows are not traced.", "",
     "| ID | § | Kind | Prompt | Status | Code refs | Test refs | Evidence |", "|---|---|---|---|---|---|---|---|"]
for x in LIVE:
    p = prev.get(x["id"])
    st, code, tst, ev = p if p else ("Not started", "", "", "")
    L.append(f"| {x['id']} | {esc(x['src'])} | {x['kind']} | {esc(x['prompt'])} | {st} | {code} | {tst} | {ev} |")
open(TM, "w").write("\n".join(L) + "\n")

# 5. Index + execution register
L = ["# Master Implementation Prompt Index", "", "Execute strictly in order. Each prompt lists its own entry conditions; do not start a prompt until the previous prompt's acceptance criteria are recorded as passed in `IMPLEMENTATION_PROMPT_EXECUTION_REGISTER.md`.", "",
     "| # | File | Title | Phase (§27) | Primary agents | Architecture sections |", "|---|---|---|---|---|---|"]
for n, v in PROMPTS.items():
    L.append(f"| {n} | `prompts/PROMPT_{n}_{v[0]}.md` | {esc(v[1])} | {v[2]} | {v[3]} | {esc(v[5])} |")
open(os.path.join(PLAN, "MASTER_IMPLEMENTATION_PROMPT_INDEX.md"), "w").write("\n".join(L) + "\n")
L = ["# Implementation Prompt Execution Register", "",
     "Claude Code updates one row at the end of every prompt (status, dates, commit, evidence path). Allowed statuses: `Not started`, `In progress`, `Blocked (reason)`, `Passed`, `Passed with recorded deferrals`.",
     "A prompt may be marked `Passed` only when every acceptance criterion has evidence under `docs/evidence/PROMPT_NN/`.", "",
     "| # | Title | Status | Started | Completed | Commit / tag | Evidence | Open deferrals / external blockers |", "|---|---|---|---|---|---|---|---|"]
for n, v in PROMPTS.items(): L.append(f"| {n} | {esc(v[1])} | Not started | | | | docs/evidence/PROMPT_{n}/ | |")
REG = os.path.join(PLAN, "IMPLEMENTATION_PROMPT_EXECUTION_REGISTER.md")
if not os.path.exists(REG):  # never overwrite live execution status
    open(REG, "w").write("\n".join(L) + "\n")
print(f"rows={len(R)} live={len(LIVE)} prompts={len(PROMPTS)} sections={len(secs)} review_only={len(unmapped)}")
for s in unmapped: print("  review-only:", s)
