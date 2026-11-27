# Runbook — tenancy database accounts (Prompt 05, ADR 0008)

Audience: AfroLandTech platform operators and developers. Production steps are **not** executed by Claude Code; they
need an authorization record in `docs/decisions/deployments/` (rule 8) and are finalized in Prompt 43.

## Accounts

| Account | Rights | Used by |
|---|---|---|
| `alt_app` | `ALL` on `alt_central` only. **No rights on any `alt_tenant_*` schema** | Web, queue and scheduler at run time (connection `central`) |
| `alt_provisioner` | Global `CREATE USER`; `ALL … WITH GRANT OPTION` on `` `alt\_tenant\_%` ``. No rights on `alt_central` | `TenantProvisioner` only (connection `provisioner`) |
| `alt_t_<tenant ulid>` (one per school) | `ALL` on its own schema only (underscores escaped) | The `tenant` connection, set by the resolver from the registry |

## Local development

- New volume: `docker/mysql/05-provisioner-user.sh` runs automatically on first start.
- Existing volume (created before Prompt 05): `make init` (creates `docker/secrets/mysql_provisioner_password.txt` and adds
  `DB_PROVISIONER_*` to your local environment file), then `make tenancy-accounts`, then `make up`.
- Demo schools: `make artisan cmd="db:seed --class=DemoTenantSeeder"` registers and provisions `demo1`–`demo3`
  (`alt_tenant_demo1`–`3`). `make artisan cmd="tenants:provision demo4"` provisions another one.
- Inspect: `make artisan cmd="tenants:list"`.

## Production equivalent (for Prompt 43; do not run without authorization)

1. Create `alt_provisioner` with a long random password held in the secrets store, `GRANT CREATE USER ON *.*` and
   `` GRANT ALL PRIVILEGES ON `alt\_tenant\_%`.* … WITH GRANT OPTION ``. Restrict its host part to the application
   server. Do not give it `SYSTEM_USER`.
2. Make sure `alt_app` has no `alt\_tenant\_%` grant (`SHOW GRANTS FOR 'alt_app'@'…'`).
3. Give the provisioner password only to the process that provisions (queue worker / CLI), not to PHP-FPM, where
   the hosting layout allows it.
4. Set `TENANT_DB_USER_HOST` to the application server's address so each school user cannot log in from elsewhere.
5. Keep `log_bin_trust_function_creators` as decided in P04-F4 (Prompts 38/39): school migrations create triggers.
6. `tenants:migrate` in production needs `--authorization=docs/decisions/deployments/<record>.md`, a record written by
   AfroLandTech that names `tenants:migrate`.

## Moving a school database to another server (TEN-10)

1. Copy the school database to the new server, create the school user there with the same password (from the
   registry, read by an authorized operator only) and the same single-schema grant.
2. Update `tenant_databases.host` / `port` for that school. No code change. The next request resolves to the new host.
3. Provisioning of new schools on the new server needs a provisioning account there (Prompt 39).
