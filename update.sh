#!/usr/bin/env bash
# Обновление в один шаг:   bash update.sh
# Делает: git pull → composer → миграции → роли/права → кэши. Сайт на время работы в режиме обслуживания.
# Демо-сайт:               bash update.sh --demo      (обновит код и пересоздаст demo-данные)
# Первая установка:        bash update.sh --install   (спросит название центра, email и пароль админа)
set -euo pipefail
cd "$(dirname "$0")"

# найти PHP 8.2+ (Beget: /usr/local/bin/php8.3); можно задать вручную: PHP=/path/to/php bash update.sh
if [ -z "${PHP:-}" ]; then
    for c in php8.3 php8.4 php8.2 php; do command -v "$c" >/dev/null 2>&1 && { PHP="$(command -v "$c")"; break; }; done
fi
export PHP
if [ -z "${COMPOSER:-}" ]; then
    if command -v composer >/dev/null 2>&1; then COMPOSER="composer"
    elif [ -f composer.phar ]; then COMPOSER="$PHP composer.phar"
    else echo "Composer не найден: положите composer.phar рядом или задайте COMPOSER=..."; exit 1; fi
fi
export COMPOSER

if [ ! -f .env ]; then
    cp .env.example .env
    echo ">>> Создан .env из шаблона. Откройте его (nano .env), заполните APP_URL, DB_DATABASE, DB_USERNAME, DB_PASSWORD и запустите update.sh снова."
    exit 1
fi

[ -d .git ] && git pull --ff-only || echo "(без git: код уже загружен вручную)"

DEMO=0; ARGS=()
for a in "$@"; do [ "$a" = "--demo" ] && DEMO=1 || ARGS+=("$a"); done
bash bin/deploy.sh "${ARGS[@]+"${ARGS[@]}"}"
# демо-сайт (DEMO_MODE=true): после обновления сбросить базу к свежим demo-данным
if [ "$DEMO" = "1" ]; then $PHP artisan demo:reset --no-interaction; $PHP artisan config:cache; fi
$PHP artisan about --only=environment >/dev/null 2>&1 || true
echo "✔ Обновление завершено."
