#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")"
set -a; source ./.env; set +a
for f in *.php inc/*.php; do
  if [ -f "$f" ]; then php -l "$f"; fi
done
lftp -c "set cmd:fail-exit true; set ftp:ssl-force true; set ftp:ssl-protect-data true;
open --user '$FTP_USER' --env-password '$FTP_HOST';
mirror -R -x '^\.git' -x '^\.env' -x '^deploy\.sh$' ./ ./"
echo "Deployed"
