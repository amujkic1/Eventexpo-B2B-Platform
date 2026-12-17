#!/bin/sh
# The legacy suites assert English; run localization behavior separately without this helper.
set -eu
cd "$(dirname "$0")/.."
test ! -e local/mu-plugins/eventexpo-english-regressions.php
cp tests/english-regressions.php local/mu-plugins/eventexpo-english-regressions.php
trap 'rm -f local/mu-plugins/eventexpo-english-regressions.php' EXIT HUP INT TERM
docker --context desktop-linux compose --env-file .env.local -f compose.local.yaml exec -T wordpress php /var/www/html/wp-content/plugins/eventexpo-b2b-core/tools/i18n-audit.php
python3 tools/check-translations.py
for suite in removed-notifications admin-event-workspace registration-email company-registration-setup company-signup mvp-workflows event-details company-registration company-participation b2b-meetings administration-portal company-approval; do
    ./local/wp.sh eval-file - < "tests/$suite.php"
done
for suite in event-management company-signup event-visibility company-registration company-participation b2b-meetings landing administration-portal company-approval events-home; do
    DOCKER_CONTEXT=desktop-linux python3 "tests/$suite-http.py"
done
python3 tests/administration-portal-performance.py
