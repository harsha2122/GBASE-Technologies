#!/usr/bin/env bash
set -euo pipefail
umask 077

app=/var/www/backup-edudag-1/current/cms
repo=$(git -C "$(dirname "$0")" rev-parse --show-toplevel)
baseline=2f170a9dbcd004288f90d1772017449a670164a6

files=(
    app/Filament/Resources/PageResource/Pages/EditPageSections.php
    app/Http/Controllers/ArticleController.php
    app/Http/Controllers/ContentPageController.php
    app/Http/Controllers/HomeController.php
    app/Http/Controllers/VideoController.php
    database/seeders/EquipmentPagesSeeder.php
    database/seeders/HomePageSeeder.php
    database/seeders/SimplePagesSeeder.php
    routes/web.php
)

test -f "$app/artisan"
test -f "$app/vendor/autoload.php"
command -v php8.4 >/dev/null
sudo -n true
exec 9>"$HOME/.gbase-cms-page-sync.lock"
flock -n 9

backup=$(mktemp -d "$HOME/gbase-cms-page-sync-backup.XXXXXX")
for file in "${files[@]}"; do
    php8.4 -l "$repo/cms/$file"
    if sudo -n cmp -s "$app/$file" "$repo/cms/$file"; then
        continue
    fi
    git -C "$repo" show "$baseline:cms/$file" > "$backup/baseline"
    if ! sudo -n cmp -s "$app/$file" "$backup/baseline"; then
        printf 'STOP: live %s differs from the expected baseline. No application files changed.\n' "$file" >&2
        exit 1
    fi
done

sudo -n tar -czf "$backup/source.tgz" -C "$app" "${files[@]}"
printf 'Backup: %s/source.tgz\n' "$backup"
for file in "${files[@]}"; do
    if ! sudo -n cmp -s "$app/$file" "$repo/cms/$file"; then
        sudo -n cp "$repo/cms/$file" "$app/$file"
    fi
done

cd "$app"
sudo -n -u www-data php8.4 artisan route:clear --no-interaction
sudo -n -u www-data php8.4 artisan route:list --name=equipment.detail --no-interaction
printf 'GBASE CMS page sync deployed from %s\n' "$(git -C "$repo" rev-parse --short HEAD)"
