#!/bin/sh
set -e

# Chave gerada na primeira subida e guardada no volume; nunca entra na imagem.
KEY_FILE=storage/app/.app_key
mkdir -p storage/app storage/logs storage/framework/cache/data storage/framework/sessions storage/framework/views
if [ -z "$APP_KEY" ]; then
    [ -f "$KEY_FILE" ] || (umask 077; echo "base64:$(openssl rand -base64 32)" > "$KEY_FILE")
    APP_KEY=$(cat "$KEY_FILE")
    export APP_KEY
fi
# Deixa a chave disponível para "docker compose exec".
(umask 077; echo "APP_KEY=$APP_KEY" > .env)
chown -R www-data:www-data storage bootstrap/cache .env

php artisan package:discover --ansi
php artisan migrate --seed --force
[ "$DEMO_SEED" = "true" ] && php artisan db:seed --class=DemoSeeder --force
chown -R www-data:www-data storage

# Agendador do Laravel (equivalente ao cron "* * * * * php artisan schedule:run"): cada rodada termina;
# nenhum worker fica no ar. Em produção use o cron do servidor. Desligue com SCHEDULER=false.
if [ "$SCHEDULER" != "false" ]; then
    (while true; do su -s /bin/sh www-data -c "php artisan schedule:run --no-interaction" >/dev/null 2>&1; sleep 60; done) &
fi

exec "$@"
