# qLm kurulum paketi: tek Dockerfile, üç hedef.
#   app  → API, göç ve başlangıç verisi betikleri (node + ffprobe)
#   web  → Next.js (tek başına çıktı)
#   ops  → yedek ve geri yükleme (Ubuntu 24.04: pg_dump 16, age, rclone)
# Kılavuz: docs/canliya-cikis.md "Kurulum paketi".

ARG NODE_IMAGE=node:22-bookworm-slim
ARG OPS_IMAGE=ubuntu:24.04

FROM ${NODE_IMAGE} AS base
ENV PNPM_HOME=/pnpm PATH=/pnpm:$PATH NEXT_TELEMETRY_DISABLED=1 CI=1
RUN corepack enable && corepack prepare pnpm@10.28.0 --activate
WORKDIR /src

# ---------------------------------------------------------------- derleme
FROM base AS kaynak
COPY . .
RUN --mount=type=cache,id=pnpm,target=/pnpm/store pnpm install --frozen-lockfile

FROM kaynak AS build
RUN pnpm turbo run build --filter=@qlm/api... --filter=@qlm/db

FROM kaynak AS build-web
# Next yönlendirmeleri (/oidc/*) derleme anında API adresiyle yazılır: compose ağındaki API adı.
ARG API_URL=http://api:4000
ENV API_URL=${API_URL} NEXT_STANDALONE=1 NODE_ENV=production
RUN pnpm turbo run build --filter=@qlm/web...

# Yalnızca çalışma bağımlılıkları (API ve db betikleri)
FROM base AS prod-deps
COPY --from=build /src/package.json /src/pnpm-lock.yaml /src/pnpm-workspace.yaml ./
COPY --from=build /src/apps/api/package.json apps/api/
COPY --from=build /src/apps/web/package.json apps/web/
COPY --from=build /src/packages/contracts/package.json packages/contracts/
COPY --from=build /src/packages/db/package.json packages/db/
COPY --from=build /src/packages/tokens/package.json packages/tokens/
COPY --from=build /src/packages/ui/package.json packages/ui/
RUN --mount=type=cache,id=pnpm,target=/pnpm/store \
    pnpm install --prod --frozen-lockfile --filter @qlm/api... --filter @qlm/db...

# ---------------------------------------------------------------- app (API + betikler)
FROM ${NODE_IMAGE} AS app
# ffprobe (medya çözümlemesi, G2). Yalnızca yerel provada boş verilebilir: SISTEM_PAKETLERI=""
ARG SISTEM_PAKETLERI="ffmpeg"
RUN if [ -n "$SISTEM_PAKETLERI" ]; then apt-get update && apt-get install -y --no-install-recommends $SISTEM_PAKETLERI \
    && rm -rf /var/lib/apt/lists/*; fi
ENV NODE_ENV=production
WORKDIR /app
COPY --from=prod-deps /src/node_modules ./node_modules
COPY --from=prod-deps /src/apps/api/node_modules ./apps/api/node_modules
COPY --from=prod-deps /src/packages/db/node_modules ./packages/db/node_modules
COPY --from=prod-deps /src/packages/contracts/node_modules ./packages/contracts/node_modules
COPY --from=build /src/package.json ./
COPY --from=build /src/apps/api/package.json ./apps/api/
COPY --from=build /src/apps/api/dist ./apps/api/dist
COPY --from=build /src/packages/contracts/package.json ./packages/contracts/
COPY --from=build /src/packages/contracts/dist ./packages/contracts/dist
COPY --from=build /src/packages/db/package.json ./packages/db/
COPY --from=build /src/packages/db/dist ./packages/db/dist
COPY --from=build /src/packages/db/migrations ./packages/db/migrations
COPY --from=build /src/packages/db/scripts/migrate.mjs /src/packages/db/scripts/bootstrap.mjs ./packages/db/scripts/
COPY --from=build /src/packages/db/bootstrap ./packages/db/bootstrap
RUN mkdir -p /data/media && chown -R node:node /data
USER node
ENV MEDIA_DIR=/data/media API_PORT=4000
EXPOSE 4000
WORKDIR /app/apps/api
# Sinyal iletimi için compose'ta init: true
CMD ["node", "dist/main.js"]

# ---------------------------------------------------------------- web
FROM ${NODE_IMAGE} AS web
ENV NODE_ENV=production NEXT_TELEMETRY_DISABLED=1 PORT=3000 HOSTNAME=0.0.0.0
WORKDIR /app
COPY --from=build-web --chown=node:node /src/apps/web/.next/standalone ./
COPY --from=build-web --chown=node:node /src/apps/web/.next/static ./apps/web/.next/static
USER node
EXPOSE 3000
CMD ["node", "apps/web/server.js"]

# ---------------------------------------------------------------- ops (yedek)
FROM ${OPS_IMAGE} AS ops
RUN apt-get update && DEBIAN_FRONTEND=noninteractive apt-get install -y --no-install-recommends \
      postgresql-client-16 age rclone ca-certificates tzdata \
 && rm -rf /var/lib/apt/lists/*
COPY deploy/yedek/ /usr/local/bin/
RUN chmod +x /usr/local/bin/*.sh
WORKDIR /yedek
ENTRYPOINT []
CMD ["yedek-al.sh"]
