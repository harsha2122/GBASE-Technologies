#!/usr/bin/env bash
set -euo pipefail
umask 077

app=/var/www/backup-edudag-1/current/cms
repo=$(git -C "$(dirname "$0")" rev-parse --show-toplevel)
baseline=2f170a9dbcd004288f90d1772017449a670164a6
job=app/Jobs/CaptureLeadSquaredInquiry.php
files=(app/Http/Controllers/InquiryController.php config/services.php)

test -f "$app/artisan"
test -f "$app/vendor/autoload.php"
command -v php8.4 >/dev/null
sudo -v
exec 9>"$HOME/.gbase-leadsquared-deploy.lock"
flock -n 9

backup=$(mktemp -d "$HOME/gbase-leadsquared-backup.XXXXXX")
for file in "${files[@]}" "$job"; do
    php8.4 -l "$repo/cms/$file"
    if sudo cmp -s "$app/$file" "$repo/cms/$file"; then
        continue
    fi
    if [[ "$file" == "$job" ]] && ! sudo test -e "$app/$file"; then
        continue
    fi
    if ! git -C "$repo" show "$baseline:cms/$file" > "$backup/baseline" 2>/dev/null ||
        ! sudo cmp -s "$app/$file" "$backup/baseline"; then
        printf 'STOP: live %s differs from the expected baseline. No application files changed.\n' "$file" >&2
        exit 1
    fi
done

sudo tar -czf "$backup/source.tgz" -C "$app" "${files[@]}"
printf 'Backup: %s/source.tgz\n' "$backup"
sudo mkdir -p "$app/app/Jobs"
sudo install -m 0644 "$repo/cms/$job" "$app/$job"
for file in config/services.php app/Http/Controllers/InquiryController.php; do
    if ! sudo cmp -s "$app/$file" "$repo/cms/$file"; then
        sudo cp "$repo/cms/$file" "$app/$file"
    fi
done

cd "$app"
sudo -u www-data php8.4 artisan config:cache --no-interaction
printf 'LeadSquared code deployed from %s\n' "$(git -C "$repo" rev-parse --short HEAD)"
