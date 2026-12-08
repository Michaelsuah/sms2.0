#!/usr/bin/env bash
# Tile container runtime checks (Prompt 14 AC2; §8.8.3, §8.8.5 "no tenant database or sensitive record is reachable
# through the tile service"; MAP-05). Starts the tile service of the TEST stack with the generated fixture release
# (no real map data) and proves on the running container what tests/Acceptance/Prompt14/Ac2 checks in the
# configuration:
#   1. healthy, and it serves the style, TileJSON (with the OpenStreetMap attribution) and a tile;
#   2. no name resolution or connection to MySQL, Redis or the application (not on their networks);
#   3. non-root, no capabilities, no privilege escalation, read-only root file system and read-only release;
#   4. the CPU, memory and process limits are applied by Docker;
#   5. resource use at idle and after a burst of tile requests (docker stats; measurements, not capacity claims).
# Output: docs/evidence/latest/maps/tiles-tests.txt
set -uo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cd "$ROOT" || exit 1
OUT=docs/evidence/latest/maps; mkdir -p "$OUT"; LOG="$OUT/tiles-tests.txt"; : > "$LOG"
PASS=0; FAIL=0
ok() { PASS=$((PASS + 1)); echo "PASS  $1" | tee -a "$LOG"; }
ko() { FAIL=$((FAIL + 1)); echo "FAIL  $1" | tee -a "$LOG"; }
check() { local n="$1"; shift; if "$@" >>"$LOG" 2>&1; then ok "$n"; else ko "$n"; fi; }
refuse() { local n="$1"; shift; if "$@" >>"$LOG" 2>&1; then ko "$n (it succeeded)"; else ok "$n"; fi; }

TEST=(docker compose -f compose.yaml -f compose.test.yaml --profile browser)
PY=python:3.12-slim

rm -rf storage/maps/e2e-fixture
docker run --rm --user "$(id -u):$(id -g)" -v "$ROOT/infra/maps:/s:ro" -v "$ROOT/storage/maps:/out" "$PY" python3 -I /s/make-fixture-release.py /out/e2e-fixture >>"$LOG" 2>&1
trap '"${TEST[@]}" rm -sf tiles >/dev/null 2>&1' EXIT
"${TEST[@]}" up -d --wait tiles >>"$LOG" 2>&1
CID="$("${TEST[@]}" ps -q tiles)"
in_tiles() { docker exec "$CID" "$@"; }
node_get() { in_tiles node -e "fetch('http://127.0.0.1:8080$1').then(async r=>{const b=await r.arrayBuffer();if(!r.ok)process.exit(1);console.log('$1: '+r.status+' '+(r.headers.get('content-type')||'')+' '+b.byteLength+' bytes')}).catch(()=>process.exit(1))"; }

# ---- 1. health and content ------------------------------------------------------------------------------------------
check "container is healthy" bash -c "[[ \$(docker inspect -f '{{.State.Health.Status}}' $CID) == healthy ]]"
check "serves the style" node_get /styles/alt-base/style.json
check "TileJSON carries the OpenStreetMap attribution" bash -c "docker exec $CID node -e \"fetch('http://127.0.0.1:8080/data/liberia.json').then(r=>r.json()).then(j=>process.exit(j.attribution.includes('OpenStreetMap contributors')?0:1)).catch(()=>process.exit(1))\""
check "serves a tile" node_get /data/liberia/0/0/0.png
refuse "the front page and HTML viewers are off (frontPage: false)" node_get /
# D14-5: the hardened image has no package manager to fetch or run code with.
refuse "no npm, npx or corepack in the image" in_tiles sh -c 'command -v npm || command -v npx || command -v corepack'

# ---- 2. no route to tenant data ------------------------------------------------------------------------------------
probe() { in_tiles node -e "const s=require('net').connect({host:'$1',port:$2,timeout:3000});s.on('connect',()=>process.exit(0));s.on('error',()=>process.exit(1));s.on('timeout',()=>process.exit(1))"; }
check "positive control: the same probe reaches the tile server itself" probe 127.0.0.1 8080
for target in mysql:3306 mysql-alt:3306 redis:6379 app:9000 queue:9000 backup:8000; do
    host="${target%%:*}"; port="${target##*:}"
    refuse "cannot reach $target" probe "$host" "$port"
done
check "joins only the tiles network" bash -c "[[ \$(docker inspect -f '{{range \$k, \$v := .NetworkSettings.Networks}}{{\$k}} {{end}}' $CID | xargs) == *_tiles ]] && [[ \$(docker inspect -f '{{len .NetworkSettings.Networks}}' $CID) == 1 ]]"
check "the tiles network is internal (no route out)" bash -c "[[ \$(docker network inspect -f '{{.Internal}}' \$(docker inspect -f '{{range \$k, \$v := .NetworkSettings.Networks}}{{\$k}}{{end}}' $CID)) == true ]]"
check "no database or secret settings in its environment" bash -c "! docker inspect -f '{{range .Config.Env}}{{println .}}{{end}}' $CID | grep -Eiq '^(DB_|MYSQL|REDIS|APP_KEY|.*PASSWORD)'"
check "no secrets or Docker socket mounted" bash -c "! docker inspect -f '{{range .Mounts}}{{.Source}} {{.Destination}}{{println}}{{end}}' $CID | grep -Eq 'docker.sock|/run/secrets'"

# ---- 3. privileges and file systems ---------------------------------------------------------------------------------
check "runs as uid 999, not root" bash -c "[[ \$(docker exec $CID id -u) == 999 ]]"
check "no effective capabilities" bash -c "docker exec $CID grep -q '^CapEff:\s*0000000000000000' /proc/self/status"
check "no privilege escalation (NoNewPrivs)" bash -c "docker exec $CID grep -q '^NoNewPrivs:\s*1' /proc/self/status"
refuse "root file system is read-only" in_tiles sh -c 'touch /usr/src/app/x'
refuse "the release is mounted read-only" in_tiles sh -c 'touch /data/x'
check "only /tmp is writable (tmpfs)" in_tiles sh -c 'touch /tmp/x && rm /tmp/x'

# ---- 4. limits --------------------------------------------------------------------------------------------------------
check "memory limit 512 MiB" bash -c "[[ \$(docker inspect -f '{{.HostConfig.Memory}}' $CID) == 536870912 ]]"
check "CPU limit 0.5" bash -c "[[ \$(docker inspect -f '{{.HostConfig.NanoCpus}}' $CID) == 500000000 ]]"
check "process limit 128" bash -c "[[ \$(docker inspect -f '{{.HostConfig.PidsLimit}}' $CID) == 128 ]]"
check "read-only root file system flag" bash -c "[[ \$(docker inspect -f '{{.HostConfig.ReadonlyRootfs}}' $CID) == true ]]"

# ---- 5. measurements -------------------------------------------------------------------------------------------------
{
    echo; echo "== resource use (docker stats; this workstation, fixture release; not a capacity figure) =="
    echo "idle:";  docker stats --no-stream --format '{{.Name}} cpu={{.CPUPerc}} mem={{.MemUsage}} pids={{.PIDs}}' "$CID"
    in_tiles node -e "
      const urls=[];for(let z=0;z<=3;z++)for(let x=0;x<2**z;x++)for(let y=0;y<2**z;y++)urls.push('/data/liberia/'+z+'/'+x+'/'+y+'.png');
      const t0=Date.now();let n=0;
      (async()=>{for(let round=0;round<20;round++){await Promise.all(urls.map(u=>fetch('http://127.0.0.1:8080'+u).then(r=>r.arrayBuffer()).then(()=>n++)));}
       console.log('burst: '+n+' tile requests in '+(Date.now()-t0)+' ms (20 rounds of '+urls.length+' parallel requests, from inside the container)');})();"
    echo "after the burst:"; docker stats --no-stream --format '{{.Name}} cpu={{.CPUPerc}} mem={{.MemUsage}} pids={{.PIDs}}' "$CID"
} >>"$LOG" 2>&1 && ok "resource measurements recorded"

echo "---- $PASS passed, $FAIL failed" | tee -a "$LOG"
[[ $FAIL -eq 0 ]]
