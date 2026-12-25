# syntax=docker/dockerfile:1
# The Angular app's image. Build context: frontend/.
#   dev:   Node and the Angular dev server, run as the host user so files in the bind mount
#          stay yours; node_modules lives in a volume (compose.yaml)
#   build: the production build (dist/frontend/browser), each file also gzipped
#   web:   nginx serving that build and passing /api to the api container (deploy/compose.prod.yaml)

# Node 24: Angular 22 needs ^22.22.3 or ^24.15.0, and package-lock.json is npm 12's, which Node
# 22's npm 10 can't read (Node 24's npm 11 can). Versions are written in the FROM lines, where
# Dependabot can read and bump them; it leaves Node's major to us.
FROM node:24-alpine AS dev

ARG UID=1000
ARG GID=1000

# The image's `node` user takes the host user's ids. node_modules is created here, owned by it,
# so the named volume mounted over it starts with that owner.
RUN apk add --no-cache shadow \
    && groupmod --non-unique --gid "${GID}" node \
    && usermod --non-unique --uid "${UID}" --gid "${GID}" node \
    && apk del shadow \
    && mkdir -p /app/node_modules /home/node/.npm \
    && chown -R node:node /app /home/node

COPY docker/entrypoint-dev.sh /usr/local/bin/app-entrypoint

ENV NG_CLI_ANALYTICS=false

USER node
WORKDIR /app
EXPOSE 4200

ENTRYPOINT ["app-entrypoint"]
CMD ["npx", "ng", "serve", "--host", "0.0.0.0", "--port", "4200"]


FROM node:24-alpine AS build

WORKDIR /app
# The dependencies first, in a layer of their own: it's rebuilt only when the lock file changes.
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY . .
# gzip_static serves the .gz copies, so nginx doesn't compress the same files on every request.
RUN npx ng build \
    && find dist/frontend/browser -type f -regex '.*\.\(js\|css\|html\|svg\|json\|txt\)$' \
        -exec gzip -9 -k {} +


FROM nginx:1.31-alpine AS web

# Where /api goes (FastCGI): the api service's PHP-FPM.
ENV API_UPSTREAM=api:9000 \
    TRUSTED_PROXIES=""

COPY docker/nginx/default.conf.template /etc/nginx/templates/default.conf.template
COPY docker/nginx/security-headers.conf /etc/nginx/snippets/security-headers.conf
COPY docker/nginx/docs-security-headers.conf /etc/nginx/snippets/docs-security-headers.conf
COPY docker/nginx/40-real-ip.sh /docker-entrypoint.d/40-real-ip.sh
COPY --from=build /app/dist/frontend/browser /usr/share/nginx/html

EXPOSE 8080
HEALTHCHECK --interval=10s --timeout=5s --start-period=10s --retries=3 \
    CMD wget -q -O /dev/null http://127.0.0.1:8080/index.html || exit 1
