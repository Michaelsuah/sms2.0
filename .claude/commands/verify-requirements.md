---
description: "Verify that a prompt's or module's requirements are fully implemented, tested and evidenced"
argument-hint: "<prompt-number|module>"
disable-model-invocation: true
---
Use the requirements-traceability-analyst agent.
1. Load rows for `$ARGUMENTS` from `planning/requirements-analysis/requirements_data.py`.
2. For each: find code, find tests, run tests in Docker, check for TODO/placeholder/NotImplemented.
3. Mark each row Done / Partial / Not started / Gated-EV with evidence path.
4. Output a table and list blocking gaps. A prompt cannot be closed while any in-scope row is Partial or Not started.
