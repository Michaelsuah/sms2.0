# Open questions for AfroLandTech

Conflicts, ambiguities and gaps are recorded here and never resolved silently (governance rule 1).

| # | Raised | Question | Interim behaviour | Status |
|---|---|---|---|---|
| Q-001 | Prompt 00, 25 Nov 2026 | Prompt 00 task 5 has the agent create `docker/secrets/*.txt`, but `guard-files.sh` says secret files are never created by the agent. Which rule stands for later prompts? | AfroLandTech authorised the agent to run `make init` for Prompt 00 only. | Open for later prompts |
| Q-002 | Prompt 00, 25 Nov 2026 | `guard-bash.sh` blocks the word `rsync` even for local copies, but Prompt 00 task 4 uses it. Should the hook allow local use? | Used a local no-overwrite copy instead. Hook unchanged. | Open |
| Q-003 | Prompt 00, 25 Nov 2026 | Prompt 00 §16 requires Ubuntu 24.04; the machine runs 26.04.1. | AfroLandTech approved continuing (ADR 0001). Should the prompt text be updated? | Open (text only) |
| Q-004 | Prompt 00, 25 Nov 2026 | Node 22 reaches end of life on 30 April 2027. Approve moving to a newer LTS in Prompt 03 or 09? | Node 22.23.5, as Prompt 00 names. | Open |
