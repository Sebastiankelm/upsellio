<?php
/**
 * Plugin Name: Upsellio Website Enquiries
 * Description: Separate website enquiries from legacy CRM interactions and protect conversion dispatch.
 * Version: 1.0.0
 */
defined('ABSPATH') || exit;
if (defined('UPSELLIO_ENQUIRIES_LOADED')) return;
define('UPSELLIO_ENQUIRIES_LOADED', true);

final class Upsellio_Website_Enquiries {
    private static function called($function) {
        foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 24) as $frame) {
            if (($frame['function'] ?? '') === $function) return true;
        }
        return false;
    }

    public static function boot() {
        if (get_template() !== 'upsellio') return;
        // Keep the journal, public forms, blog and transactional email independent of the old UI.
        remove_action('init', 'upsellio_crm_app_ensure_bootstrap_page', 2);
        remove_action('init', 'upsellio_crm_app_migrate_access_capability', 1);
        remove_action('admin_init', 'upsellio_crm_app_admin_redirect_to_frontend_early', 0);
        remove_action('admin_menu', 'upsellio_crm_app_admin_entry_menu', 9);
        remove_action('template_redirect', 'upsellio_crm_app_template_redirect', 0);
        remove_action('upsellio_crm_contact_lead_created','upsellio_crm_maybe_schedule_wp_lead_ai_classification',10);
        add_action('template_redirect', [self::class,'retired'], -100);
        add_action('admin_menu', [self::class,'menu'], 1100);
        foreach (['wp_ajax_', 'wp_ajax_nopriv_'] as $prefix) {
            add_action($prefix.'upsellio_track_contact_click', [self::class,'interaction'], -100);
        }
        add_filter('posts_pre_query', [self::class,'separate'], 100, 2);
        add_action('upsellio_crm_contact_lead_created', [self::class,'record'], 1);
        add_filter('pre_http_request', [self::class,'protect'], 1, 3);
        add_action('wp_mail_failed', [self::class,'mailFailure']);
        add_action('admin_notices', [self::class,'notice']);
        add_filter('wp_sitemaps_posts_query_args', [self::class,'sitemap'], 10, 2);
        add_filter('rank_math/sitemap/entry', [self::class,'entry'], 10, 3);
    }

    public static function retired() {
        if (!is_page('crm-app') && !get_query_var('upsellio_crm_app')) return;
        nocache_headers();
        if (!headers_sent()) header('X-Robots-Tag: noindex, nofollow');
        wp_die('Panel CRM został wycofany.', 'Upsellio', ['response'=>410]);
    }

    public static function sitemap($args,$type) {
        if ($type === 'page') {
            $page = get_page_by_path('crm-app');
            if ($page) $args['post__not_in'][] = $page->ID;
        }
        return $args;
    }

    public static function entry($url,$type,$object) {
        return $object instanceof WP_Post && $object->post_type === 'page' && $object->post_name === 'crm-app' ? false : $url;
    }

    public static function menu() {
        if (post_type_exists('lead') && current_user_can('manage_options')) {
            add_menu_page('Zgłoszenia', 'Zgłoszenia', 'manage_options', 'edit.php?post_type=lead', '', 'dashicons-email-alt', 27);
        }
    }

    public static function interaction() {
        check_ajax_referer('upsellio_contact_click','nonce');
        wp_send_json_success(['interaction_only'=>true]);
    }

    // Compatibility for previous theme versions. Only the exact lead lookup in the website writer is skipped.
    public static function separate($posts,$query) {
        if ($query->get('post_type') === 'lead' && $query->get('fields') === 'ids'
            && self::called('upsellio_crm_find_existing_wp_lead_by_email') && self::called('upsellio_crm_create_lead')) return [];
        return $posts;
    }

    public static function allowed($category) {
        if (!in_array($category,['statistics','marketing'],true)) return false;
        $cookie = $_COOKIE['CookieConsent'] ?? '';
        if (!is_string($cookie) || strlen($cookie)>4096) return false;
        $raw = rawurldecode(wp_unslash($cookie));
        $parsed = json_decode($raw,true);
        if (is_array($parsed)) return ($parsed[$category] ?? null) === true;
        return preg_match('/(?:^|[,{])\s*'.$category.'\s*:\s*true\s*(?=[,}])/i',$raw) === 1
            && !preg_match('/(?:^|[,{])\s*'.$category.'\s*:\s*false/i',$raw);
    }

    public static function record($id) {
        if (get_post_type($id) !== 'lead') return;
        if (self::allowed('statistics') && is_string($_COOKIE['_ga'] ?? null)
            && preg_match('/^GA\d+\.\d+\.(\d+\.\d+)$/D',$_COOKIE['_ga'],$m)) {
            update_post_meta($id,'_ups_web_ga_client',$m[1]);
        }
        if (self::allowed('marketing')) update_post_meta($id,'_ups_web_marketing','1');
    }

    public static function protect($pre,$args,$url) {
        if ($pre !== false) return $pre;
        $host = strtolower((string)wp_parse_url($url, PHP_URL_HOST));
        $ga = in_array($host,['www.google-analytics.com','region1.google-analytics.com'],true);
        if (!$ga && $host !== 'graph.facebook.com') return $pre;
        if (self::called('upsellio_server_send_closed_won_conversion') && !defined('UPSELLIO_VERIFIED_SALES')) {
            return new WP_Error('ups_sale_unverified','Unverified legacy sale');
        }
        if (self::called('upsellio_server_send_lead_conversion')
            && (!self::allowed($ga?'statistics':'marketing') ||
                ($ga && (!is_string($_COOKIE['_ga'] ?? null) || !preg_match('/^GA\d+\.\d+\.\d+\.\d+$/D',$_COOKIE['_ga']))))) {
            return new WP_Error('ups_no_consent','Consent or original visitor identifier unavailable');
        }
        return $pre;
    }

    public static function mailFailure() {
        if (self::called('upsellio_crm_send_emails')) update_option('ups_web_last_mail_failure',time(),false);
    }

    public static function notice() {
        if (!current_user_can('manage_options')) return;
        $at = (int)get_option('ups_web_last_mail_failure',0);
        if ($at > time()-DAY_IN_SECONDS) {
            echo '<div class="notice notice-warning"><p>Upsellio — nieudana próba wysłania poczty z formularza. Sprawdź zgłoszenia i transport poczty. '.esc_html(wp_date('Y-m-d H:i',$at)).'</p></div>';
        }
    }
}
add_action('after_setup_theme',['Upsellio_Website_Enquiries','boot'], 100);
