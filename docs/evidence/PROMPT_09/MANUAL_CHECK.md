# Prompt 09: manual verification (§13), for a person

**Status: not yet done.** Claude Code cannot hold a phone. The automated equivalent (a 360×640 viewport with Fast 3G throttling, axe and keyboard tests) passes. This check is recorded as follow-up **P09-F6**.

## Steps

1. Start the development stack (`make up`) and open `http://<host>:8080/dev/components` on a **real low-end Android phone** on the same network (for example 2 GB RAM, Android Go, Chrome). Alternatively, use Chrome DevTools device emulation with "Low-end mobile" CPU throttling and "Slow 3G".
2. Scroll through every section. Note anything that is hard to read, too small to tap, or slow.
3. Open the menu, a dropdown, the modal and the filter drawer, and close each one. Try the searchable County field and the "Sort by" select.
4. Tap "Delete class" and check that the dialog says exactly what will happen. Tap "Show success toast" and "Show error toast".
5. Sign in as a School Administrator (`make demo-accounts`, if available) and look at the dashboard and the guided setup.
6. Take screenshots and save them here as `manual-<step>.png`, with one line per step below.

## Result (to be filled in by the reviewer)

| Step | Device / browser | OK? | Notes |
|---|---|---|---|
| 1 | | | |
