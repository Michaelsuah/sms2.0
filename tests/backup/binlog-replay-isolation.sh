#!/usr/bin/env bash
# Binlog replay isolation (Prompt 11; security review S11-5, code review C11-S6). Runs INSIDE the backup container
# (piped to `bash -s`). The restore account has REPLICATION_APPLIER so that it can replay binary logs. This proves it
# still cannot write a live school through a BINLOG row event:
#   1. as alt_restore, a row is written into an alt_restore_* copy of the live school's `users` table (binlogged);
#   2. that row event is rewritten to the LIVE school and replayed as alt_restore: it must be refused, nothing written;
#   3. control: the same event rewritten to a second alt_restore_* database the account owns IS applied, so the refusal
#      in step 2 comes from the privilege boundary, not from the replay mechanics.
# MySQL reports the refused BINLOG statement as ERROR 1105; what counts is that the live table is unchanged.
set -uo pipefail
# shellcheck source=/dev/null
source /opt/alt-backup/lib/common.sh
init_credentials
set +e
LIVE="${1:-alt_tenant_drill_b}"
SRC=alt_restore_0000000000000000000000000v
OWN=alt_restore_0000000000000000000000000w
R() { mysql --defaults-extra-file="$RESTORE_CNF" -N -B "$@"; }
B() { mysql --defaults-extra-file="$BACKUP_CNF" -N -B "$@"; }
create="$(B -e "SHOW CREATE TABLE $LIVE.users" | cut -f2-)"
create="${create//\\n/ }"
for d in "$SRC" "$OWN"; do R -e "DROP DATABASE IF EXISTS $d; CREATE DATABASE $d"; R "$d" -e "$create"; done
B -e "FLUSH BINARY LOGS"
file="$(B -e "SHOW BINARY LOGS" | tail -n 1 | cut -f1)"
# INSERT, UPDATE and DELETE row events (security re-review R-3); a second row stays, so the end state is visible.
R "$SRC" -e "INSERT INTO users (id, user_type, name, password, opaque_ref) VALUES ('01kprobe000000000000000000', 'staff', 'Replay probe', 'x', '01kprobe000000000000000000'),
    ('01kprobe000000000000000001', 'staff', 'Replay probe gone', 'x', '01kprobe000000000000000001');
  UPDATE users SET status = 'suspended' WHERE id = '01kprobe000000000000000000';
  DELETE FROM users WHERE id = '01kprobe000000000000000001';"
B -e "FLUSH BINARY LOGS"
mysqlbinlog --defaults-extra-file="$BACKUP_CNF" --read-from-remote-server "$file" --rewrite-db="$SRC->$LIVE" --database="$LIVE" > /tmp/live.sql 2>/dev/null
mysqlbinlog --defaults-extra-file="$BACKUP_CNF" --read-from-remote-server "$file" --rewrite-db="$SRC->$OWN" --database="$OWN" > /tmp/own.sql 2>/dev/null
events="$(grep -c '^BINLOG' /tmp/live.sql)"
own_events="$(grep -c '^BINLOG' /tmp/own.sql)"
R < /tmp/live.sql 2>/tmp/live.err; live_rc=$?
R < /tmp/own.sql 2>/tmp/own.err; own_rc=$?
live_rows="$(B -e "SELECT COUNT(*) FROM $LIVE.users WHERE name='Replay probe'")"
own_rows="$(R -e "SELECT COUNT(*) FROM $OWN.users WHERE name='Replay probe' AND status='suspended'")"
R -e "DROP DATABASE IF EXISTS $SRC; DROP DATABASE IF EXISTS $OWN"
rm -f /tmp/live.sql /tmp/own.sql
echo "row events aimed at $LIVE: $events; replay exit $live_rc ($(head -c 120 /tmp/live.err | tr '\n' ' ')); rows written to $LIVE: $live_rows"
echo "control: $own_events row events replayed into an owned copy, exit $own_rc; end state reached there: $own_rows"
if ((events >= 3 && own_events >= 3 && live_rc != 0 && live_rows == 0 && own_rc == 0 && own_rows == 1)); then echo "REPLAY ISOLATION OK"; else echo "REPLAY ISOLATION FAILED"; exit 1; fi
