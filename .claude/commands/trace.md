---
description: "Update the requirements traceability matrix from code and test evidence"
argument-hint: "[requirement-id-prefix]"
disable-model-invocation: true
---
Use the alt-requirements-traceability skill. Rebuild `docs/traceability/TRACEABILITY_MATRIX.md` rows (filter `$ARGUMENTS` if given): requirement → code refs → test refs → status → evidence. Regenerate planning artefacts with `python3 -I planning/requirements-analysis/generate.py` if the data file changed. Report counts by status.
