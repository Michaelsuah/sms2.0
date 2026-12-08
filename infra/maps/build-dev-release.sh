#!/usr/bin/env bash
# Builds a DEVELOPMENT base-map release from the Geofabrik Liberia OpenStreetMap extract (D-62, D14-2, §8.8.3).
#
#   infra/maps/build-dev-release.sh 261201          # Geofabrik extract date (yymmdd)
#
# Runs on a WORKSTATION only, never on the production VPS (§8.8.3 "tiles are never generated on the production VPS";
# §19.2.2 "Heavy ... tile generation: off-server"). It refuses to run where the KVM 4 provisioning left
# /etc/alt-backup. Output: storage/maps/dev-<yyyymmdd>-liberia/ with the MBTiles, our style, self-hosted glyphs, the
# TileServer GL config and a checksummed RELEASE.json. Then: php artisan maps:release <version> --activate.
#
# DEVELOPMENT ONLY: EV-12 (dataset completeness and licence, style/font/sprite licences) is open, so this release is
# never used for a public map. Layers that need extra datasets (ocean polygons, Natural Earth urban areas) are left out,
# so the sea is not filled.
set -euo pipefail

DATE="${1:?usage: build-dev-release.sh <geofabrik yymmdd>}"
[[ "$DATE" =~ ^[0-9]{6}$ ]] || { echo "the date is yymmdd, for example 261201" >&2; exit 2; }
if [[ -e /etc/alt-backup || -n "${ALT_PRODUCTION_HOST:-}" ]]; then
    echo "Refused: tiles are never built on the production server (§8.8.3). Build on a workstation and copy the release." >&2
    exit 1
fi

ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
WORK="$ROOT/storage/maps/_build"
VERSION="dev-20${DATE}-liberia"
OUT="$ROOT/storage/maps/$VERSION"
PBF="liberia-${DATE}.osm.pbf"
URL="https://download.geofabrik.de/africa/liberia/${PBF}"
# Pinned tools. tilemaker publishes no version tags for its image: pinned by digest (reported version 3.2.0).
TILEMAKER="ghcr.io/systemed/tilemaker@sha256:71f65be841445a69bae9bbb1fd30cd2809686d705d3f47682508f8a33851d51c"
TILESERVER="maptiler/tileserver-gl-light:v5.7.0@sha256:c5be4f6c297a2b231299881c7dac859355313a69e674b85276669dd7fd3910e7"

[[ -e "$OUT" ]] && { echo "$OUT exists; remove it first" >&2; exit 1; }
mkdir -p "$WORK"
cd "$WORK"

if [[ ! -s "$PBF" ]]; then
    curl -fsSL -o "$PBF" "$URL"
fi
curl -fsSL -o "$PBF.md5" "$URL.md5"
md5sum -c "$PBF.md5"

# The OpenMapTiles-schema config of tilemaker, without the layers that read shapefiles we do not download.
docker run --rm --entrypoint cat "$TILEMAKER" /usr/src/app/resources/config-openmaptiles.json > config-full.json
docker run --rm -v "$WORK":/w:ro python:3.12-slim python3 -I -c '
import json
cfg = json.load(open("/w/config-full.json"))
cfg["layers"] = {k: v for k, v in cfg["layers"].items() if "source" not in v}
s = cfg["settings"]
s["name"] = "AfroLandTech development tiles (Liberia, OpenStreetMap)"
s["description"] = "DEVELOPMENT ONLY - EV-12 open"
s["bounding_box"] = [-11.6, 4.2, -7.3, 8.7]
s.setdefault("metadata", {})["attribution"] = "© OpenStreetMap contributors"
print(json.dumps(cfg, indent=1))
' > config-dev.json

rm -f liberia.mbtiles
docker run --rm --user "$(id -u):$(id -g)" -v "$WORK":/w -w /w --entrypoint /usr/src/app/tilemaker "$TILEMAKER" \
    --input "$PBF" --output liberia.mbtiles --config config-dev.json --process /usr/src/app/resources/process-openmaptiles.lua >build.log 2>&1

mkdir -p "$OUT/styles" "$OUT/fonts"
cp liberia.mbtiles "$OUT/liberia.mbtiles"
cp "$ROOT/infra/maps/style/alt-base.json" "$OUT/styles/alt-base.json"
cp "$ROOT/infra/maps/config.json" "$OUT/config.json"
# Glyphs: Noto Sans Regular as packaged in tileserver-gl-styles 2.0.0 inside the pinned image (licence to verify, EV-12).
cid="$(docker create "$TILESERVER")"
docker cp "$cid:/usr/src/app/node_modules/tileserver-gl-styles/fonts/Noto Sans Regular" "$OUT/fonts/"
docker rm "$cid" >/dev/null

docker run --rm --user "$(id -u):$(id -g)" -v "$ROOT":/w -w /w python:3.12-slim python3 -I infra/maps/make-manifest.py "storage/maps/$VERSION" \
    --environment development \
    --source "OpenStreetMap Liberia extract, Geofabrik ($URL), md5 $(cut -d' ' -f1 "$PBF.md5")" \
    --source-date "20${DATE:0:2}-${DATE:2:2}-${DATE:4:2}" \
    --tool "tilemaker 3.2.0 ($TILEMAKER), config-openmaptiles without shapefile layers; glyphs from $TILESERVER" \
    --attribution "© OpenStreetMap contributors" \
    --licence-notes "As stated, NOT yet verified (EV-12): data ODbL 1.0 (OpenStreetMap); tile schema OpenMapTiles (CC-BY 4.0) via tilemaker (FTWPL); glyphs Noto Sans (SIL OFL 1.1) from tileserver-gl-styles 2.0.0. Style: AfroLandTech, no sprites. DEVELOPMENT ONLY until EV-12 is closed (docs/licences/maps.md)." \
    --backup "Rebuildable from this script and the pinned source; keep the release directory until the next release is active (rollback target). Not part of the database backups."
echo "Built $OUT. Next: php artisan maps:release $VERSION --activate"
