#!/bin/sh
# Test PHP senza database. I test *-mysql.php richiedono MySQL 8 (vedi workflow CI).
set -eu
cd "$(dirname "$0")/.."
for f in scripts/leadhunter/*.php backend/*.php backend/commerce/*.php backend/shop/*.php backend/social/*.php backend/leadhunter/src/*.php; do php -l "$f" >/dev/null; done
for t in tests/*.php; do
  case "$t" in *mysql*) continue;; esac
  php "$t"
done
