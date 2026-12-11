#!/bin/sh
set -eu

# Compiled Blade templates are temporary on Vercel.
mkdir -p /tmp/linis-views

# For explicitly declared fictional demos only, media is temporary and may
# vanish between requests, deployments, instance replacements or restarts.
DEMO_EPHEMERAL=false
if [ "${LINIS_DEMO_HOSTING:-false}" = "true" ] &&
   [ "${PRIVATE_STORAGE_DRIVER:-local}" = "ephemeral" ]; then
  DEMO_EPHEMERAL=true
  mkdir -p /tmp/linis-demo-private
  echo "LINIS DEMO: ephemeral evidence storage is enabled. Never use real resident or payment data." >&2
fi

# On Vercel, persistent sessions and cache locks must remain shared.
if [ "${VERCEL:-}" = "1" ] || [ "${LINIS_STRICT_SERVERLESS:-}" = "1" ]; then
  if [ "${SESSION_DRIVER:-file}" != "mongodb" ] ||
     [ "${CACHE_STORE:-file}" != "mongodb" ]; then
    echo "LINIS deployment blocked: set SESSION_DRIVER=mongodb and CACHE_STORE=mongodb." >&2
    exit 1
  fi
  if [ "${PRIVATE_STORAGE_DRIVER:-local}" != "s3" ] &&
     [ "$DEMO_EPHEMERAL" != "true" ]; then
    echo "LINIS deployment blocked: configure private S3 storage, or explicitly enable FICTIONAL demo-only ephemeral mode." >&2
    exit 1
  fi
  if [ -z "${MONGODB_URI:-}" ] ||
     [ -z "${MONGODB_DATABASE:-}" ] ||
     [ -z "${APP_KEY:-}" ]; then
    echo "LINIS deployment blocked: missing database or APP_KEY settings." >&2
    exit 1
  fi
  if [ "${PRIVATE_STORAGE_DRIVER:-local}" = "s3" ] &&
     { [ -z "${AWS_BUCKET:-}" ] || [ -z "${AWS_ACCESS_KEY_ID:-}" ] ||
       [ -z "${AWS_SECRET_ACCESS_KEY:-}" ]; }; then
    echo "LINIS deployment blocked: private S3 bucket credentials missing." >&2
    exit 1
  fi
  if [ "${APP_DEBUG:-false}" != "false" ] ||
     [ "${SWM_DEMO_SEED:-false}" != "false" ]; then
    echo "LINIS deployment blocked: APP_DEBUG and SWM_DEMO_SEED must be false on publicly accessible Vercel hosting." >&2
    exit 1
  fi
fi

exec frankenphp run --config /etc/caddy/Caddyfile
