# School Network Map tile server (Prompt 14, MAP-02, §8.8.3, §18.8; decision D14-5, ADR 0019 §6).
#
# The upstream image, pinned by version AND digest, with its HIGH/CRITICAL findings removed so that the tile container
# passes the Trivy gate (Prompt 14 AC2) like the other first-party images:
#   - Ubuntu packages upgraded (apt);
#   - body-parser 2.3.0 -> 2.4.0 (with qs 6.16.1), the only patched runtime package; Express loads it, but it only
#     parses request bodies, which never reach the server (Nginx allows GET and HEAD only);
#   - removed, never used at runtime: npm and corepack (and their bundled tar and undici), the application's build-time
#     tar and node-gyp (used only to build or download native modules at install time).
# Nothing else changes: same entrypoint, same non-root "node" user (999). Rebuild when the upstream image or a patched
# package changes; `make scan` scans the result.
FROM maptiler/tileserver-gl-light:v5.7.0@sha256:c5be4f6c297a2b231299881c7dac859355313a69e674b85276669dd7fd3910e7

USER root
WORKDIR /opt/patch
RUN set -eux; \
    apt-get update; \
    apt-get upgrade -y --no-install-recommends; \
    rm -rf /var/lib/apt/lists; \
    npm pack --silent body-parser@2.4.0 qs@6.16.1; \
    mkdir bp qs; \
    tar -xzf body-parser-2.4.0.tgz -C bp; \
    tar -xzf qs-6.16.1.tgz -C qs; \
    app=/usr/src/app/node_modules; \
    if [ -d "$app/body-parser/node_modules" ]; then mv "$app/body-parser/node_modules" bp/package/; fi; \
    mkdir -p bp/package/node_modules; \
    mv qs/package bp/package/node_modules/qs; \
    rm -rf "$app/body-parser"; \
    mv bp/package "$app/body-parser"; \
    rm -rf "$app/tar" "$app/node-gyp" /usr/lib/node_modules/npm /usr/lib/node_modules/corepack /usr/bin/npm /usr/bin/npx /usr/bin/corepack /root/.npm; \
    node -e "require('/usr/src/app/node_modules/body-parser'); if (require('/usr/src/app/node_modules/body-parser/package.json').version !== '2.4.0') process.exit(1)"
WORKDIR /usr/src/app
RUN rm -rf /opt/patch
USER node
