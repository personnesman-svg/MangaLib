# Двухэтапная сборка frontend: Node создаёт статические файлы Vite, Nginx раздаёт их и проксирует API в отдельном конфиге.
# AUDIT: INF-06 — используется npm install вместо npm ci, хотя package-lock.json присутствует.
FROM node:22-alpine AS frontend-build
WORKDIR /app
COPY frontend/package*.json ./
# Здесь зависимости ставятся из package.json; для воспроизводимой сборки должен применяться lock-файл (см. INF-06).
RUN npm install
COPY frontend/ ./
RUN npm run build

FROM nginx:1.27-alpine
COPY deploy/nginx.conf /etc/nginx/conf.d/default.conf
COPY --from=frontend-build /app/dist /usr/share/nginx/html
