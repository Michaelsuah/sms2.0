# Test output copied by scripts/evidence.sh
Commit: d02d4c9843cdca8e5e2a9fdca049bc12b32398df (with uncommitted changes)
Copied: 2026-12-11T10:39:36Z

| File | Modified (UTC) | SHA-256 |
|---|---|---|
| pest/junit.xml | 2026-12-11T10:09:14Z | 842185c94d8e4c9c87c6f70f24a99e1e5287face6b57a6cc1947296a5efef82e |
| pest/isolation-junit.xml | 2026-12-11T10:26:30Z | 85aed574bbac7fa83139336aa7157b0fd4dc409339b2b05dd485f0d859403064 |
| coverage/summary.txt | 2026-12-11T10:09:14Z | c4fde894c7cbc02100fb8ef23c0e31e2cc560a8e61220f3147a45492c38bbe7b |
| playwright/junit.xml | 2026-12-11T10:38:18Z | 1430dff7e08ccf2b9be9cac0b78fa25555d4571dbbf3c5de4f3c9663c2623575 |
| playwright/summary.txt | 2026-12-11T10:38:19Z | fbf9377951569d3017012542b3bfe2e76cedc51b99f1964cdd78a5eea8e58a59 |
| security/gitleaks.json | 2026-12-11T10:38:42Z | 37517e5f3dc66819f61f5a7bb8ace1921282415f10551d2defa5c3eb0985b570 |
| security/trivy-fs.txt | 2026-12-11T10:38:44Z | e5dafb6dd004185b26dff5006764d2adfe8e25e745d78afd2580c5c8b2d130fe |
| security/trivy-config.txt | 2026-12-11T10:38:46Z | c48470d13922305f991c7948d94a348c891199e4ed91de48ed86284727440cb6 |
| security/trivy-image.txt | 2026-12-11T10:38:51Z | b8531173df5fd537495f9807906436cc20a963968d7b95f7220f21743f34a2f9 |
| security/trivy-image-backup.txt | 2026-12-11T10:39:05Z | 3b0d9e4b75946558fbeae06918fa2f755d0de35e955e1542d12ccf704eda3e9a |
| security/trivy-image-tiles.txt | 2026-12-11T10:39:17Z | 66328dd911914bac09c99e73bff66192216e0c534571ead54e35d6de35e1b51b |
| security/composer-audit.txt | 2026-12-11T10:39:20Z | a18dce695a62060ad2429213c15badc08f94f2dc6799dc896a27ea15f7a0323c |
| security/npm-audit.txt | 2026-12-11T10:39:23Z | 7640681f208d1c7297b4ee95143223261d715b2bd59f5df36636e58771850f9a |
| backup/results.txt | 2026-12-08T09:41:20Z | 92a0cf00541ef96be665c1ec67fde8b0b8770cad931010be505cf6bad96fba16 |
| backup/restore-pit.json | 2026-12-08T09:37:59Z | 853e9593185e479914f17da2ec2fc69cb6b5b478bdfdd295f87754110bd0bfed |
| backup/restore-latest.json | 2026-12-08T09:38:28Z | db0675009da3aecb7510df7d6602ba8d3aa93db0047ef04f989cce5a5deaf751 |
| backup/expected-drill-a.json | 2026-12-08T09:37:35Z | f7a66824e5c764ec3591e6c6d1b21fe6d86b6f46e64399c9b95ec7ba5c5c5efe |
| backup/backup_runs.tsv | 2026-12-08T09:41:20Z | 438db088c63b712f32eca971318d4442675c03d504ada0fddba0c0948f4950f9 |
| backup/restore_drills.tsv | 2026-12-08T09:41:20Z | 4244ca5cdefb5d3b443cbea638a696ea1a2ea0002ab9862f5fea32392e698091 |
| backup/key-rotation-drill.txt | 2026-12-08T09:41:19Z | da59220e44743149a36b443e6c418704e3876cde5c2ffeb52dbdb8d8dcfb600e |
| monitoring/alert-tests.txt | 2026-12-08T09:35:31Z | 852baa0211662367aefa4e00807b9f5bf8c10868f9714c6d7cff7956fa77fd54 |
| monitoring/alert-drill.txt | 2026-12-02T13:19:33Z | ff863a22c56bfc49a5c6e37fec6c6512d8c7fa73f1bc304d1b007b8a563c0ae4 |
| infra/infra-tests.txt | 2026-12-08T12:43:25Z | 61c238c8f1cf645826214120190ee2a26e94e7450d0a785990259ec10ea0b746 |
| maps/tiles-tests.txt | 2026-12-08T09:31:39Z | 4c0372c5bd72f876d3156c855045b7abebf30308bde348c1323e29516995b3d7 |
| maps/tiles-dev-measurements.txt | 2026-12-03T15:56:21Z | e978cfe93601c79912a53874d740b01d841b7658ff91a22949cd81946af5cc85 |
| concurrency-bulk-sends.txt (from prompt18/, Ac3ConcurrencyTest) | 2026-12-11T10:04:09Z | 187b4aee346c448f812687db256d1bf207be227fb40b86845d4040286052055e |
| ledger-invariants.txt (from prompt18/, Ac3ConcurrencyTest) | 2026-12-11T10:04:09Z | 35cf23214a2a52f44de9c138e051af8f6fba1dd3767a525bf2bdbf8e434a2baf |

Not present in this copy (not run, or no output): security/trivy-other-images.txt

The two `prompt18/` files were added by hand after the script ran, as Prompts 16 and 17 did for their concurrency files. Their hashes are of the source files in `docs/evidence/latest/prompt18/`. The `backup/`, `monitoring/`, `infra/` and `maps/` files are the latest outputs of the earlier Prompt 11 and 14 suites; Prompt 18 did not run those suites again.
