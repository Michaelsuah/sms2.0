# AC1: document location, version and checksum (26 November 2026)

$ sha256sum (all copies found)
4a06202efd2c90adc70da8dc81bfac152a1c45da65228b60d37ffd868cf062e3  docs/architecture/AfroLandTech_SMS_2.0_Requirements_Architecture_v1.4.docx
4a06202efd2c90adc70da8dc81bfac152a1c45da65228b60d37ffd868cf062e3  <user home>/Downloads/AfroLandTech_SMS_2.0_Requirements_Architecture_v1.4.docx
4a06202efd2c90adc70da8dc81bfac152a1c45da65228b60d37ffd868cf062e3  <user home>/Downloads/sms2.0-planning/sms2.0/docs/architecture/AfroLandTech_SMS_2.0_Requirements_Architecture_v1.4.docx
b722b229f76f8b436f614bc102b7f54bbc5e7768e21d4979352c536db8425358  <user home>/OneDrive/Desktop/AfroLandTech/AfroLandTech_SMS_2.0_Requirements_Architecture.docx

Recorded value (CLAUDE.md): 4a06202efd2c90adc70da8dc81bfac152a1c45da65228b60d37ffd868cf062e3

- Repository copy and both Downloads copies: identical, equal to the recorded value.
- Desktop file: a different document. Its own text says 'Version 1.2 ... supersedes Version 1.0' (core title 'NGTech School Management System 2.0', created 15 Nov 2026). It is an older version, not a competing copy of v1.4, so the stop rule for differing copies does not apply. Not used.
- No afrolandtech/sms204 or frolandtech/sms204 folder exists on this machine.

Title, version and date read from the document text:
    AfroLandTech School Management System 2.0
    Requirements, Product Scope & High-Level Architecture Document
    Prepared for AfroLandTech Liberia
    Version 1.4 — Updated Architecture and AfroLandTech-Confirmed Decisions
    Status: Version 1.4 — Updated Architecture and AfroLandTech-Confirmed Decisions (supersedes Version 1.3)
    Version date | 24 November 2026

Extraction (scripts/planning/extract_docx.py, python-docx 1.2.0 in python:3.12-slim, document mounted read-only):
    
    sha256 before: 4a06202efd2c90adc70da8dc81bfac152a1c45da65228b60d37ffd868cf062e3
    sha256 after:  4a06202efd2c90adc70da8dc81bfac152a1c45da65228b60d37ffd868cf062e3
    paragraphs=1577 tables=154 figures=18 numbered_sections=255 unique_numbered_sections=255 words=70289
    paragraphs missing from the output: 0
    (second run after a regex fix for the section '11.9–11.17':)
    paragraphs=1577 tables=154 figures=18 numbered_sections=256 unique_numbered_sections=256 words=70289
    paragraphs missing from the output: 0

Checksum after all Prompt 01 work: 4a06202efd2c90adc70da8dc81bfac152a1c45da65228b60d37ffd868cf062e3
