# syntax=docker/dockerfile:1.7
# AfroLandTech SMS 2.0 — backup agent image (Prompt 11, ADR 0014). Data plane only: dumps, binlog shipping, restic,
# restores into isolated databases. It contains no PHP and no application code; the Laravel side only reads and
# writes the central backup_runs / export_jobs / restore_drills records.
#
# Base: the same MySQL image and version as the database server, so mysqldump (8.4.13, from the image) matches the
# server exactly. MariaDB tools cannot read MySQL 8.4 binary logs, and the Alpine app image cannot run Oracle's glibc
# builds. The server-minimal image has no mysqlbinlog; MySQL's el9 repository publishes client packages only up to
# 8.4.8, and installing that package would conflict with the 8.4.13 server files. So only the mysqlbinlog binary is
# extracted from the signed 8.4.8 client RPM (same 8.4 LTS series; the binary log format is stable within an LTS).
# The RPM is pinned by SHA-256 AND its MySQL GPG signature is checked against the pinned 2023 release key.
# MySQL Shell (bundled Python and Go runtimes) and gosu (the server entrypoint's user switcher) are unused by the agent and
# removed: smaller attack surface, no stale CVEs (Trivy, Prompt 11).
# restic is a static Go binary copied from its official image. Both base images are pinned by tag and digest.
FROM restic/restic:0.20.0@sha256:93999df80d4ac6cb148e82d2ef1fe6a81996f17ff535e772723538211b31555a AS restic

FROM mysql:8.4.13@sha256:8c233bad33d520a7aae1c1e619c3a9775f4a1ba2d463d692fada04ec7f40be00
ARG UID=1000
ARG GID=1000
ARG MYSQLBINLOG_RPM=mysql-community-client-8.4.8-1.el9.x86_64.rpm
ARG MYSQLBINLOG_RPM_SHA256=cabb6e02882315f12713a8d92752819f12d44e996372b31fa82bc876395a9dad
ARG MYSQL_SIGNER_DIGEST=d11149d51dfc5ad854be7b0b510ed1489cdfd24dc630543b9ffec717435e2025
# Date of the last OS security refresh (same convention as docker/php/Dockerfile).
# 2026-12-10: zstd/libzstd 1.5.5-1.el9_9.1, CVE-2026-124851.
ARG OS_SECURITY_REFRESH=2026-12-10
RUN set -eux; \
    echo "OS security refresh ${OS_SECURITY_REFRESH}"; \
    microdnf -y update; \
    microdnf -y install util-linux jq procps-ng cpio; \
    cd /tmp; \
    curl -fsSL -o mysql.key https://repo.mysql.com/RPM-GPG-KEY-mysql-2023; \
    echo "${MYSQL_SIGNER_DIGEST}  mysql.key" | sha256sum -c -; \
    rpm --import mysql.key; \
    curl -fsSL -o client.rpm "https://repo.mysql.com/yum/mysql-8.4-community/el/9/x86_64/${MYSQLBINLOG_RPM}"; \
    echo "${MYSQLBINLOG_RPM_SHA256}  client.rpm" | sha256sum -c -; \
    rpm -K client.rpm | grep -q 'digests signatures OK'; \
    rpm2cpio client.rpm | cpio -idm ./usr/bin/mysqlbinlog; \
    install -m 0755 ./usr/bin/mysqlbinlog /usr/local/bin/mysqlbinlog; \
    rm -rf /tmp/client.rpm /tmp/mysql.key /tmp/usr; \
    microdnf -y remove cpio; \
    rpm -e --nodeps mysql-shell; \
    rm -f /usr/local/bin/gosu; \
    microdnf clean all; \
    rm -rf /var/cache/yum /var/cache/dnf; \
    mysqlbinlog --version; mysqldump --version
COPY --from=restic /usr/bin/restic /usr/local/bin/restic
# The agent runs as the same UID as the app containers, so it can read storage/app (read-only mount) and share the
# metrics textfile volume. It never runs as root and needs no capabilities.
RUN set -eux; \
    group="$(getent group "${GID}" | cut -d: -f1 || true)"; \
    if [ -z "$group" ]; then groupadd -g "${GID}" altbackup; group=altbackup; fi; \
    useradd -u "${UID}" -g "$group" -M -d /var/lib/alt-backup -s /bin/bash altbackup; \
    mkdir -p /var/lib/alt-backup /var/lib/alt-metrics /opt/alt-backup; \
    chown "${UID}:${GID}" /var/lib/alt-backup /var/lib/alt-metrics; \
    restic version
COPY --chmod=0555 infra/backup/bin/alt-backup /opt/alt-backup/bin/alt-backup
COPY --chmod=0555 infra/backup/lib/ /opt/alt-backup/lib/
ENV PATH=/opt/alt-backup/bin:$PATH TZ=UTC HOME=/var/lib/alt-backup
USER ${UID}:${GID}
WORKDIR /var/lib/alt-backup
# The MySQL image's entrypoint starts a server; this image never does.
ENTRYPOINT []
CMD ["alt-backup", "daemon"]
HEALTHCHECK --interval=30s --timeout=5s --retries=3 CMD ["alt-backup", "health"]
