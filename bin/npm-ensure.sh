#!/bin/sh
# Installs npm packages only when package-lock.json changed since the last install (runs in the node container).
set -eu
if ! cmp -s package-lock.json node_modules/.sms20-installed-lock; then
    npm ci --no-fund
    cp package-lock.json node_modules/.sms20-installed-lock
fi
