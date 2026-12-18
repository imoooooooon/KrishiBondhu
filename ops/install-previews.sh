#!/usr/bin/env bash
# Run ONCE on a fresh, separate Ubuntu host with Docker Compose v2.
set -euo pipefail
umask 077
cd "$(dirname "$0")"
ip=${1:?Pass the preview server public IPv4 address}
[[ $ip =~ ^[0-9]{1,3}(\.[0-9]{1,3}){3}$ && $ip != 3.27.71.206 ]]
[[ $HOME == /home/ubuntu && ! -d $HOME/krishibondhu ]]
for tool in jq openssl git curl flock; do command -v "$tool" >/dev/null; done
sudo -n docker compose version
state=$HOME/kb-release
mkdir "$state"
mkdir "$state/bin"
cp release.sh preview.sh preview.yaml preview.Dockerfile "$state/bin/"
sudo install -m 0644 kb-release@.service kb-release@.timer /etc/systemd/system/
sudo systemctl daemon-reload
port=8080
for slot in emon jarif mehrab sajedul; do
    port=$((port + 1))
    dir=$state/$slot
    mkdir "$dir"
    host=$slot.${ip//./-}.sslip.io
    printf %s "$(openssl rand -hex 20)" > "$dir/password"
    hash=$(sudo -n docker run --rm -i caddy:2 caddy hash-password < "$dir/password")
    [[ $hash == '$2'* ]]
    cat >> "$state/Caddyfile" <<SITE
https://$host {
    basic_auth {
        $slot $hash
    }
    reverse_proxy 127.0.0.1:$port {
        header_up -Authorization
    }
}
SITE
    cat > "$dir/app.env" <<ENV
APP_ENV_FILE=$dir/app.env
SLOT=$slot
PORT=$port
APP_NAME="Krishi Bondhu"
APP_ENV=preview
APP_DEBUG=false
APP_KEY=base64:$(openssl rand -base64 32)
APP_URL=https://$host
DB_CONNECTION=mysql
DB_HOST=db
DB_DATABASE=preview
DB_USERNAME=preview
DB_PASSWORD=$(openssl rand -hex 24)
SESSION_DRIVER=file
SESSION_SECURE_COOKIE=true
SESSION_COOKIE=kb_${slot}_session
CACHE_STORE=file
QUEUE_CONNECTION=sync
MAIL_MAILER=log
ENV
    sudo -n docker compose --env-file "$dir/app.env" -p "kb-$slot" -f "$state/bin/preview.yaml" config -q
    echo "$slot https://$host (credentials in $dir/password)"
done
sudo -n docker run -d --name kb-proxy --restart unless-stopped --network host \
    -v "$state/Caddyfile:/etc/caddy/Caddyfile:ro" -v kb-caddy:/data caddy:2
sudo systemctl enable --now kb-release@{emon,jarif,mehrab,sajedul}.timer
