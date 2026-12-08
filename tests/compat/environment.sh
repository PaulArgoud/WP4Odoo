#!/usr/bin/env bash
# Prints the versions under test and the memory headroom, so a run that breaks because the
# environment changed (new WordPress, WP-CLI or WooCommerce release) is diagnosed at a glance.
# Runs INSIDE the wp-env tests-cli container:
#   npx wp-env run tests-cli bash wp-content/plugins/wp4odoo/tests/compat/environment.sh
# Never fails: problems are reported by the checks that follow.
set -uo pipefail
cd /var/www/html

echo "WordPress  $(wp --skip-plugins --skip-themes core version 2>/dev/null || echo '?')"
echo "WP-CLI     $(wp --version 2>/dev/null | sed 's/^WP-CLI //' || echo '?')"
echo "PHP        $(php -r 'echo PHP_VERSION, " (php.ini memory_limit ", ini_get("memory_limit"), ")";')"

loaded=$(wp --context=cli eval '
	printf( "WooCommerce %s\n", defined( "WC_VERSION" ) ? WC_VERSION : "not active" );
	printf( "WP4Odoo    %s\n", defined( "WP4ODOO_VERSION" ) ? WP4ODOO_VERSION : "not active" );
	printf( "Memory     peak %.1f MB of %s after loading WordPress with the active plugins\n", memory_get_peak_usage( true ) / 1048576, ini_get( "memory_limit" ) );
' 2>&1)
if grep -q '^Memory' <<<"$loaded"; then
	echo "$loaded"
else
	echo "WordPress does not load with the active plugins: $(grep -m1 -E 'Fatal|Error' <<<"$loaded" || tail -1 <<<"$loaded")"
fi
exit 0
