#!/bin/sh
set -eu

# Vercel containers have ephemeral writable space. Never put resident evidence here.
mkdir -p /tmp/linis-views

# Refuse unsafe production defaults instead of appearing to work while losing data.
if [ "${VERCEL:-}" = "1" ] || [ "${LINIS_STRICT_SERVERLESS:-}" = "1" ]; then
  if [ "${SESSION_DRIVER:-file}" != "mongodb" ] ||
     [ "${CACHE_STORE:-file}" != "mongodb" ] ||
     [ "${PRIVATE_STORAGE_DRIVER:-local}" != "s3" ]; then
    echo "LINIS deployment blocked: configure SESSION_DRIVER=mongodb, CACHE_STORE=mongodb, PRIVATE_STORAGE_DRIVER=s3." >&2
    exit 1
  fi
  if [ -z "${MONGODB_URI:-}" ] ||
     [ -z "${MONGODB_DATABASE:-}" ] ||
     [ -z "${APP_KEY:-}" ] ||
     [ -z "${AWS_BUCKET:-}" ] ||
     [ -z "${AWS_ACCESS_KEY_ID:-}" ] ||
     [ -z "${AWS_SECRET_ACCESS_KEY:-}" ]; then
    echo "LINIS deployment blocked: missing database, application key, or private object-storage settings." >&2
    exit 1
  fi
  if [ "${APP_DEBUG:-false}" != "false" ] || [ "${SWM_DEMO_SEED:-false}" != "false" ]; then
    echo "LINIS deployment blocked: APP_DEBUG and SWM_DEMO_SEED must be false." >&2
    exit 1
  fi
fi

exec frankenphp run --config /etc/caddy/Caddyfile
