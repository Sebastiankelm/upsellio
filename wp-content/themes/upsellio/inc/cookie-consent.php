<?php

if (!defined("ABSPATH")) {
    exit;
}

function upsellio_cookie_privacy_url()
{
    $page = get_page_by_path("polityka-prywatnosci");
    if ($page instanceof WP_Post) {
        $url = get_permalink($page);
        if (is_string($url) && $url !== "") {
            return $url;
        }
    }
    return home_url("/polityka-prywatnosci/");
}

function upsellio_print_google_consent_defaults()
{
    if (is_admin()) {
        return;
    }
    if (function_exists("upsellio_should_load_public_tracking_tags") && !upsellio_should_load_public_tracking_tags()) {
        return;
    }
    ?>
<script>
window.dataLayer = window.dataLayer || [];
function gtag(){dataLayer.push(arguments);}
gtag("consent", "default", {
  ad_storage: "denied",
  ad_user_data: "denied",
  ad_personalization: "denied",
  analytics_storage: "denied",
  functionality_storage: "granted",
  personalization_storage: "denied",
  security_storage: "granted",
  wait_for_update: 500
});
gtag("set", "ads_data_redaction", true);
gtag("set", "url_passthrough", true);
</script>
    <?php
}

