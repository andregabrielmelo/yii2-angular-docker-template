# syntax=docker/dockerfile:1
# The Angular app's image. Build context: frontend/.
#   dev: Node and the Angular dev server, run as the host user so files in the bind mount stay
#        yours; node_modules lives in a volume (compose.yaml)
# The production target (the built app in the nginx `web` image) arrives with the deploy phase
# (PLAN.md, phase 7).

# 24: Angular 22 needs ^22.22.3 or ^24.15.0, and package-lock.json is npm 12's, which Node 22's
# npm 10 can't read (Node 24's npm 11 can).
ARG NODE_VERSION=24

FROM node:${NODE_VERSION}-alpine AS dev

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
