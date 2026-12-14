#!/bin/sh
# Runs as the container starts (the nginx image's /docker-entrypoint.d). Behind a TLS proxy every
# request comes from the proxy's address; TRUSTED_PROXIES (comma-separated addresses or CIDRs)
# lets nginx take the client's address from X-Forwarded-For instead, but only from those peers,
# so a client can't set it. PHP gets it as REMOTE_ADDR (logs, rate limits). Empty: trust nobody.
set -eu

conf=/etc/nginx/conf.d/real-ip.conf
: > "$conf"
for proxy in $(echo "${TRUSTED_PROXIES:-}" | tr ',' ' '); do
    echo "set_real_ip_from $proxy;" >> "$conf"
done
if [ -s "$conf" ]; then
    {
        echo "real_ip_header X-Forwarded-For;"
        echo "real_ip_recursive on;"
    } >> "$conf"
fi
