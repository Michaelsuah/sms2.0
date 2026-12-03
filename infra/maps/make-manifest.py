"""Write RELEASE.json for a map release directory (D-62): every file with its SHA-256 and size, plus provenance.

    python3 -I infra/maps/make-manifest.py <release-dir> --environment development --source "..." --source-date 2026-12-01 \
        --tool "..." --attribution "..." --licence-notes "..." --backup "..."

Read-only for everything except RELEASE.json. The application verifies the manifest again on registration and
activation (php artisan maps:release).
"""
import argparse
import hashlib
import json
import os
import sys


def sha256(path):
    h = hashlib.sha256()
    with open(path, "rb") as f:
        for chunk in iter(lambda: f.read(1 << 20), b""):
            h.update(chunk)
    return h.hexdigest()


def main():
    p = argparse.ArgumentParser()
    p.add_argument("release_dir")
    for name in ("environment", "source", "source-date", "tool", "attribution", "licence-notes", "backup"):
        p.add_argument("--" + name, required=True)
    a = p.parse_args()
    root = os.path.abspath(a.release_dir)
    if a.environment not in ("development", "production"):
        sys.exit("environment must be development or production")
    files = {}
    for dirpath, _, names in os.walk(root):
        for n in sorted(names):
            full = os.path.join(dirpath, n)
            rel = os.path.relpath(full, root).replace(os.sep, "/")
            if rel == "RELEASE.json":
                continue
            files[rel] = {"sha256": sha256(full), "size": os.path.getsize(full)}
    manifest = {
        "version": os.path.basename(root),
        "environment": a.environment,
        "source": a.source,
        "source_date": a.source_date,
        "tool": a.tool,
        "attribution": a.attribution,
        "licence_notes": a.licence_notes,
        "backup_requirement": a.backup,
        "files": dict(sorted(files.items())),
    }
    with open(os.path.join(root, "RELEASE.json"), "w") as f:
        json.dump(manifest, f, indent=1, ensure_ascii=False)
        f.write("\n")
    total = sum(v["size"] for v in files.values())
    print(f"{manifest['version']}: {len(files)} files, {total} bytes")


if __name__ == "__main__":
    main()
