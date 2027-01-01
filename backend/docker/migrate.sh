#!/bin/sh
# Production: the one-shot `migrate` service (deploy/compose.prod.yaml), which `api` waits for.
# Applies pending migrations and writes the roles and permissions. Every step is safe to repeat
# on each deploy.
set -eu

bin/yii migrate --interactive=0
bin/yii rbac/sync
