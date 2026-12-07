#!/usr/bin/env bash
PHP=/usr/local/php84/bin/php
{
  for p in /usr/local/php*/bin/php /opt/alt/php*/usr/bin/php; do
    [ -x "$p" ] && echo "== $p" && "$p" -v | head -n 1
  done
  "$PHP" -r 'foreach (["proc_open","symlink"] as $f) { echo $f, ": ", function_exists($f) ? "ok" : "OFF", PHP_EOL; }'
  "$PHP" -m
  command -v flock mysqldump mariadb-dump openssl
  curl -sS -o /dev/null --connect-timeout 10 \
    -w 'ippanel http=%{http_code} time=%{time_total}\n' https://edge.ippanel.com/v1
} > /home/USER/check.txt 2>&1