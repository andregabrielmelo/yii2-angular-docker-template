#!/bin/sh
# Runs once, on an empty data volume (docker-entrypoint-initdb.d). Creates the database the
# Codeception suites use, and the extensions in both databases: unaccent lets searches ignore
# accents. The migrations create the extensions too, with IF NOT EXISTS, for servers that
# don't run this script.
set -eu

psql -v ON_ERROR_STOP=1 --username "$POSTGRES_USER" --dbname "$POSTGRES_DB" <<SQL
CREATE EXTENSION IF NOT EXISTS unaccent;
CREATE DATABASE "${POSTGRES_DB}_test" OWNER "$POSTGRES_USER";
SQL

psql -v ON_ERROR_STOP=1 --username "$POSTGRES_USER" --dbname "${POSTGRES_DB}_test" <<SQL
CREATE EXTENSION IF NOT EXISTS unaccent;
SQL
