<?php
// Manual diagnostics must never execute from a web request.
if (PHP_SAPI !== 'cli' || !defined('WP_CLI') || !WP_CLI) {
    if (PHP_SAPI !== 'cli') { http_response_code(404); }
    exit(1);
}

$url = "https://upsellio.pl/crm-app/?view=ca-accounts&ups_audit_connect=1&include_ads=1&label=wtapes-google-ads";
echo "validate: " . var_export(wp_validate_redirect($url, home_url("/crm-app/")), true) . PHP_EOL;
$enc = "https%3A%2F%2Fupsellio.pl%2Fcrm-app%2F%3Fview%3Dca-accounts%26ups_audit_connect%3D1%26include_ads%3D1%26label%3Dwtapes-google-ads";
echo "encoded literal connect: " . (strpos($enc, "ups_audit_connect=1") !== false ? "yes" : "no") . PHP_EOL;
echo "decoded connect: " . (strpos(rawurldecode($enc), "ups_audit_connect=1") !== false ? "yes" : "no") . PHP_EOL;
