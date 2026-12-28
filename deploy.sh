#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")"
set -a; source ./.env; set +a
for f in *.php inc/*.php; do
  if [ -f "$f" ]; then php -l "$f"; fi
done
# Termux checkouts can have owner-only permissions. Keep those off the server
# and repair public files even when mirror skips an unchanged upload.
lftp -c "set cmd:fail-exit true; set ftp:ssl-force true; set ftp:ssl-protect-data true;
open --user '$FTP_USER' --env-password '$FTP_HOST';
mirror -R --no-perms -x '^\.' -x '^deploy\.sh$' ./ ./;
chmod 755 assets assets/css assets/fonts;
glob chmod 644 assets/css/*.css assets/*.js assets/fonts/*.woff2"
curl -fsS -o /dev/null "$SITE_URL/?check=$(date +%s)" || { echo "SITE IS BROKEN, check the error log"; exit 1; }
for asset in css/03-header.css account.js fonts/Vazirmatn.woff2; do
  url="${SITE_URL%/}/wp-content/plugins/lab-core/assets/$asset?check=$(date +%s)"
  if ! curl -fsS "$url" | php -r 'exit(stream_get_contents(STDIN) === file_get_contents($argv[1]) ? 0 : 1);' "assets/$asset"; then
    echo "Public asset missing or changed: $asset" >&2
    exit 1
  fi
done
echo "Deployed"
