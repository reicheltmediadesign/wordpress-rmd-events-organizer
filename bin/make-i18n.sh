#!/usr/bin/env bash
# Regenerates the POT file, updates the German PO (and derives the formal
# German PO from it) and compiles MO/PHP/JSON
# files. Requires WP-CLI (wp) with the i18n command; run after `npm run build`
# because JS strings are extracted from build/ so the JSON file names match
# the script paths WordPress looks up.
set -euo pipefail

cd "$(dirname "$0")/.."

wp_bin="${WP_CLI:-$(command -v wp || command -v wp.bat)}"   # Git Bash on Windows only finds wp.bat.
domain="rmd-events-organizer"

"$wp_bin" i18n make-pot . "languages/$domain.pot" \
	--slug="$domain" \
	--domain="$domain" \
	--exclude="src,node_modules,vendor,tests,dist,bin,.github" \
	--headers='{"Report-Msgid-Bugs-To":"https://github.com/reicheltmediadesign/wordpress-rmd-events-organizer/issues"}' \
	--package-name="RMD Events Organizer"

if [ -f "languages/$domain-de_DE.po" ]; then
	"$wp_bin" i18n update-po "languages/$domain.pot" "languages/$domain-de_DE.po"

	# The German translation already uses the formal "Sie", so "Deutsch (Sie)"
	# (de_DE_formal) is derived from it instead of being maintained separately.
	sed 's/^"Language: de_DE/&_formal/' \
		"languages/$domain-de_DE.po" > "languages/$domain-de_DE_formal.po"
fi

"$wp_bin" i18n make-mo languages
"$wp_bin" i18n make-php languages
# Older WP-CLI removes the script strings from the PO unless told not to; current WP-CLI keeps them and
# rejects the option, so it is only passed where it still exists.
make_json_help="$("$wp_bin" help i18n make-json 2>&1 || true)"
if [[ "$make_json_help" == *purge* ]]; then
	"$wp_bin" i18n make-json languages --no-purge --pretty-print
else
	"$wp_bin" i18n make-json languages --pretty-print
fi

echo "Translation files updated."
ls -1 languages
