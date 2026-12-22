#!/bin/sh
# Import card translations from a checkout of https://github.com/zzorba/marvelsdb-json-data
# Usage: ./trans.sh path/to/marvelsdb-json-data
#   or set JSON_DATA=/path/to/marvelsdb-json-data (e.g. in your shell profile) and leave the argument out.
# Locales must match supported_locales in app/config/config.yml (English is the base data).
# PHP: uses ./php.sh if present (a local wrapper), else `php`; or set PHP=...
set -e
cd "$(dirname "$0")"
[ -n "$PHP" ] || { [ -x ./php.sh ] && PHP=./php.sh || PHP=php; }
DATA=${1:-$JSON_DATA}
[ -n "$DATA" ] || { echo "Usage: $0 path/to/marvelsdb-json-data (or set JSON_DATA)" >&2; exit 1; }
for locale in de it es fr ko; do
    $PHP bin/console app:import:trans -l "$locale" "$DATA"
done

# Regenerating the site's own UI translation files (.xlf) is left off: it can
# overwrite hand-made translations. Run by hand when needed:
#$PHP bin/console translation:update en --dump-messages --force AppBundle --output-format=xlf
#$PHP bin/console translation:update de --dump-messages --force AppBundle --output-format=xlf
#$PHP bin/console translation:update it --dump-messages --force AppBundle --output-format=xlf
#$PHP bin/console translation:update es --dump-messages --force AppBundle --output-format=xlf
#$PHP bin/console translation:update fr --dump-messages --force AppBundle --output-format=xlf
