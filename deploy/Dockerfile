# Двухэтапная сборка frontend: Node создаёт статические файлы Vite, Nginx раздаёт их и проксирует API в отдельном конфиге.
# FIXED: INF-06 (частично) — npm ci использует package-lock.json; плавающие теги базовых Docker-образов ещё требуют фиксации.
FROM node:22-alpine AS frontend-build
WORKDIR /app
COPY frontend/package*.json ./
# npm ci устанавливает зависимости строго по frontend/package-lock.json; версии базового Node/Nginx image пока не закреплены по digest.
RUN npm ci
COPY frontend/ ./
RUN npm run build

FROM nginx:1.27-alpine
COPY deploy/nginx.conf /etc/nginx/conf.d/default.conf
COPY deploy/fastcgi-api.conf /etc/nginx/snippets/fastcgi-api.conf
COPY --from=frontend-build /app/dist /usr/share/nginx/html
