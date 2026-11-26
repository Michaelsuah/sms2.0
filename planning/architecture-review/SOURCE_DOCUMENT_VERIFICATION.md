# Source Document Verification

| Item | Value |
|---|---|
| Title | AfroLandTech School Management System 2.0 — Requirements, Product Scope & High-Level Architecture |
| Version | 1.4 — Updated Architecture and AfroLandTech-Confirmed Decisions |
| Supersedes | Version 1.3 |
| Version date | 24 November 2026 |
| Repository copy | `docs/architecture/AfroLandTech_SMS_2.0_Requirements_Architecture_v1.4.docx` |
| SHA-256 | `4a06202efd2c90adc70da8dc81bfac152a1c45da65228b60d37ffd868cf062e3` |
| Size / content | ~73,000 words; 33 top-level sections; 256 numbered sections and subsections; 18 embedded figures; decision register D-01–D-71 (D-13–D-19 and D-48 intentionally unused) |
| Status in this repository | **Authoritative. Read-only.** Protected by a `PreToolUse` hook (`.claude/hooks/guard-files.sh`) and by rule `.claude/rules/00-governance.md`. |

## Location note
The master instruction said the document would be in `frolandtech/sms204/`. That folder name looks like a typo for `afrolandtech/sms204/`. During planning, the document was supplied as an upload and copied byte-for-byte into `docs/architecture/`. The checksum above was taken from both the upload and the copy, and they match. **Prompt 01 must re-verify the checksum** before relying on the document. If the user's workspace holds a different copy under `afrolandtech/sms204/`, Prompt 01 compares the checksums and stops if they differ.

## How the review was performed
1. The `.docx` was converted to text with python-docx, keeping the order of paragraphs and tables. Tables were flattened one row per line, and merged cells were collapsed.
2. Every section from the Document Control block through Section 33.7 was read in full, including all decision records (26.0), the external validation register (26.2), the roadmap (27), the module inventory (29), the change logs (31), the decision register (32) and the handoff notes (33).
3. Figures 1 and 3 were checked visually. They restate the surrounding text and contain no requirement that is missing from the text. Figure captions are cross-referenced in `ARCHITECTURE_REFERENCE.md`.
   **Prompt 01 (26 November 2026)** viewed all 18 figures. Most restate the text. Nine details go beyond it or differ from it; they are listed as F1–F9 in `docs/evidence/PROMPT_01/review-notes.md` and, where they need an answer, in `docs/decisions/open-questions.md`.
4. Requirements were extracted to `planning/requirements-analysis/requirements_data.py`, which produces 179 catalogue rows. Every numbered section is mapped in the appendix of `planning/COVERAGE_MATRIX.md`, with zero unmapped sections.

## Prompt 01 re-verification
Checksum re-verified on 26 November 2026 (`docs/evidence/PROMPT_01/checksum.md`). Two other v1.4 copies on the machine are byte-identical. A Version 1.2 document on the Desktop is an older version and is not used. The integrity test `tests/Unit/Planning/ArchitectureDocumentIntegrityTest.php` now fails if the document changes.

## Reproducing the text extraction (read-only)
```bash
docker run --rm -v "$PWD":/w:ro -w /w python:3.12-slim sh -c \
  "pip install -q python-docx==1.2.0 && python3 -I scripts/planning/extract_docx.py docs/architecture/AfroLandTech_SMS_2.0_Requirements_Architecture_v1.4.docx" \
  > storage/app/private/arch.txt
```
The script reports on stderr the checksum before and after, the counts (1577 paragraphs, 154 tables, 18 figures, 256 numbered sections) and any paragraph missing from the output (0). The output is git-ignored.
Never save the `.docx` from Word or LibreOffice inside the repository. Doing so changes the checksum.
