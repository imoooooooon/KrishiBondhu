# Sourced by release.sh only on the dedicated preview host.
preview() {
    local dir=$state/$slot
    [[ -f $dir/app.env && ! -d $HOME/krishibondhu ]]
    if [[ -s $dir/current && $(cat "$dir/current") == "$sha" ]]; then return; fi
    checkout
    local ENV_FILE=$dir/app.env
    local -a dc=(sudo -n docker compose --env-file "$ENV_FILE" -p "kb-$slot" -f "$ops/preview.yaml")
    sudo -n docker build -f "$ops/preview.Dockerfile" -t "kb-preview-$slot:latest" "$tmp/source"
    tip
    "${dc[@]}" up -d --no-recreate --wait db
    "${dc[@]}" up -d --no-deps --force-recreate app
    "${dc[@]}" exec -T app sh -ec 'php artisan migrate --force && chown -R www-data:www-data storage bootstrap/cache'
    health "http://127.0.0.1:$(sed -n 's/^PORT=//p' "$ENV_FILE")"
    echo "$sha" > "$dir/current"
    echo "Preview ready for $branch ($sha)"
}
