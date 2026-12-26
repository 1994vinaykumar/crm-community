#!/bin/sh
set -eu
cd "$(dirname "$0")/.."
export CRM_DEMO=1
exec php -S "127.0.0.1:${PORT:-8088}" -t public
