#!/usr/bin/env bash
set -euo pipefail
umask 077

app=/var/www/backup-edudag-1/current/cms
repo=$(git -C "$(dirname "$0")" rev-parse --show-toplevel)
baseline=5c74a2ae207dabd85bd7876aa9cc147ace81cc76
job=app/Jobs/CaptureLeadSquaredInquiry.php
php_files=(app/Http/Controllers/InquiryController.php config/services.php)
views=(
    resources/views/pages/article-show.blade.php
    resources/views/pages/knowledge-articles.blade.php
    resources/views/pages/knowledge-videos.blade.php
    resources/views/partials/footer.blade.php
)
files=("${php_files[@]}" "${views[@]}")

test -f "$app/artisan"
test -f "$app/vendor/autoload.php"
command -v php8.4 >/dev/null
exec 9>"$HOME/.gbase-leadsquared-deploy.lock"
flock -n 9

backup=$(mktemp -d "$HOME/gbase-leadsquared-backup.XXXXXX")
for file in "${files[@]}" "$job"; do
    if [[ "$file" != *.blade.php ]]; then
        php8.4 -l "$repo/cms/$file"
    fi
    if sudo -n cmp -s "$app/$file" "$repo/cms/$file"; then
        continue
    fi
    if [[ "$file" == "$job" ]] && ! sudo -n test -e "$app/$file"; then
        continue
    fi
    if ! git -C "$repo" show "$baseline:cms/$file" > "$backup/baseline" 2>/dev/null ||
        ! sudo -n cmp -s "$app/$file" "$backup/baseline"; then
        printf 'STOP: live %s differs from the expected baseline. No application files changed.\n' "$file" >&2
        exit 1
    fi
done

sudo -n tar -czf "$backup/source.tgz" -C "$app" "${files[@]}"
printf 'Backup: %s/source.tgz\n' "$backup"
sudo -n mkdir -p "$app/app/Jobs"
sudo -n install -m 0644 "$repo/cms/$job" "$app/$job"
for file in config/services.php app/Http/Controllers/InquiryController.php "${views[@]}"; do
    if ! sudo -n cmp -s "$app/$file" "$repo/cms/$file"; then
        sudo -n cp "$repo/cms/$file" "$app/$file"
    fi
done

cd "$app"
sudo -n -u www-data php8.4 artisan config:cache --no-interaction
sudo -n -u www-data php8.4 artisan view:clear --no-interaction
printf 'LeadSquared code deployed from %s\n' "$(git -C "$repo" rev-parse --short HEAD)"
