# shellcheck shell=bash
# Prometheus textfile metrics for backups and per-school database size (§19.2.4; Prompt 11, ADR 0015).
# Read by node-exporter's textfile collector. No HTTP endpoint is opened by the agent.
#
# All or nothing (code re-review S2): every query result is captured first. If one fails, the previous file stays in
# place (its heartbeat ages, so BackupAgentDown fires) and the error metric is written (BackupAgentError), never a
# half-empty file that would silence BackupFailed and BackupMissing.

metrics_runs() {   # kind, database ('-' for none), ok, last success, size, duration — newest scheduled run per database
    q "SELECT r.kind, COALESCE(r.database_name, '-'), r.status = 'succeeded',
              COALESCE((SELECT UNIX_TIMESTAMP(MAX(s.finished_at)) FROM backup_runs s WHERE s.kind = r.kind AND s.\`trigger\` = 'scheduled'
                        AND s.status IN ('succeeded','expired') AND s.tenant_id <=> r.tenant_id AND s.database_name <=> r.database_name), 0),
              COALESCE(r.size_bytes, 0), COALESCE(r.duration_ms, 0) / 1000
       FROM backup_runs r
       JOIN (SELECT kind, database_name, tenant_id, MAX(started_at) AS m FROM backup_runs
             WHERE status IN ('succeeded','failed') AND \`trigger\` = 'scheduled' GROUP BY kind, database_name, tenant_id) x
         ON x.kind = r.kind AND x.database_name <=> r.database_name AND x.tenant_id <=> r.tenant_id AND x.m = r.started_at
       WHERE r.\`trigger\` = 'scheduled'"
}

metrics_sizes() {
    q "SELECT r.database_name, r.db_size_bytes FROM backup_runs r
       JOIN (SELECT database_name, MAX(started_at) m FROM backup_runs WHERE kind IN ('central','tenant') AND status IN ('succeeded','expired')
             AND db_size_bytes IS NOT NULL GROUP BY database_name) x
         ON x.database_name = r.database_name AND x.m = r.started_at"
}

write_metrics() {
    local tmp="$ALT_BACKUP_METRICS_DIR/.alt_backup.prom.$$" runs binlog sizes restored kind db ok last size dur
    mkdir -p "$ALT_BACKUP_METRICS_DIR"
    runs="$(metrics_runs)" || { write_agent_error_metric; return 1; }
    binlog="$(q "SELECT COALESCE(UNIX_TIMESTAMP(MAX(last_event_at)), 0) FROM backup_runs WHERE kind='binlog' AND status='succeeded'")" \
        || { write_agent_error_metric; return 1; }
    sizes="$(metrics_sizes)" || { write_agent_error_metric; return 1; }
    restored="$(q "SELECT COALESCE(UNIX_TIMESTAMP(MAX(verified_at)), 0) FROM restore_drills WHERE status IN ('verified','cleaned')")" \
        || { write_agent_error_metric; return 1; }
    {
        echo '# HELP alt_backup_last_run_success 1 if the newest finished run of this kind/database succeeded.'
        echo '# TYPE alt_backup_last_run_success gauge'
        echo '# HELP alt_backup_last_success_timestamp_seconds Finish time of the newest successful run.'
        echo '# TYPE alt_backup_last_success_timestamp_seconds gauge'
        echo '# HELP alt_backup_last_size_bytes Plain size of the newest successful artefact.'
        echo '# TYPE alt_backup_last_size_bytes gauge'
        echo '# HELP alt_backup_last_duration_seconds Duration of the newest successful run.'
        echo '# TYPE alt_backup_last_duration_seconds gauge'
        # bash read merges adjacent tabs, so an empty value would shift the columns: '-' stands for "no database".
        while IFS=$'\t' read -r kind db ok last size dur; do
            [[ -n "$kind" ]] || continue
            if [[ "$db" == - ]]; then db=''; fi
            echo "alt_backup_last_run_success{kind=\"$kind\",database=\"$db\"} $ok"
            echo "alt_backup_last_success_timestamp_seconds{kind=\"$kind\",database=\"$db\"} ${last%.*}"
            echo "alt_backup_last_size_bytes{kind=\"$kind\",database=\"$db\"} $size"
            echo "alt_backup_last_duration_seconds{kind=\"$kind\",database=\"$db\"} $dur"
        done <<<"$runs"
        echo '# HELP alt_backup_binlog_last_event_timestamp_seconds Newest binlog event shipped off-server (RPO).'
        echo '# TYPE alt_backup_binlog_last_event_timestamp_seconds gauge'
        echo "alt_backup_binlog_last_event_timestamp_seconds ${binlog%.*}"
        echo '# HELP alt_database_size_bytes Size of each database at its newest backup (per-school capacity, §19.2.4).'
        echo '# TYPE alt_database_size_bytes gauge'
        while IFS=$'\t' read -r db size; do
            if [[ -n "$db" ]]; then echo "alt_database_size_bytes{database=\"$db\"} $size"; fi
        done <<<"$sizes"
        echo '# HELP alt_restore_last_verified_timestamp_seconds Newest verified restore drill.'
        echo '# TYPE alt_restore_last_verified_timestamp_seconds gauge'
        echo "alt_restore_last_verified_timestamp_seconds ${restored%.*}"
        echo '# HELP alt_backup_agent_heartbeat_timestamp_seconds Last time the agent wrote these metrics.'
        echo '# TYPE alt_backup_agent_heartbeat_timestamp_seconds gauge'
        echo "alt_backup_agent_heartbeat_timestamp_seconds $(date +%s)"
    } > "$tmp"
    # Metrics are not secret, and node-exporter runs as another user: readable by all (the agent's umask is 077).
    chmod 0644 "$tmp"
    mv -f "$tmp" "$ALT_BACKUP_METRICS_DIR/alt_backup.prom"
}

# When the database cannot be reached or a query fails, the agent still says so: node-exporter serves this file.
write_agent_error_metric() {
    local tmp="$ALT_BACKUP_METRICS_DIR/.alt_backup_error.prom.$$"
    mkdir -p "$ALT_BACKUP_METRICS_DIR"
    printf '# HELP alt_backup_agent_error_timestamp_seconds Last agent cycle that failed before it could record.\n# TYPE alt_backup_agent_error_timestamp_seconds gauge\nalt_backup_agent_error_timestamp_seconds %s\n' \
        "$(date +%s)" > "$tmp" && chmod 0644 "$tmp" && mv -f "$tmp" "$ALT_BACKUP_METRICS_DIR/alt_backup_error.prom"
}
