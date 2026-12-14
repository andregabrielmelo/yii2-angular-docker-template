#!/bin/sh
# Production: the one-shot `migrate` service (deploy/compose.prod.yaml), which `api` waits for.
# Applies pending migrations, writes the roles and permissions, and creates the first admin when
# ADMIN_EMAIL is set and no such user exists. Every step is safe to repeat on each deploy.
set -eu

./yii migrate --interactive=0
./yii rbac/sync
./yii seed/admin
