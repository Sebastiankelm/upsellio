<?php

if (!defined("ABSPATH")) {
    exit;
}

function upsellio_crm_app_user_can_access()
{
    return is_user_logged_in() && (current_user_can("manage_options") || current_user_can("edit_posts"));
}

/**
 * Czy aktualne żądanie to publiczna aplikacja CRM (osobna strona, nie wp-admin).
 */
function upsellio_crm_app_is_crm_app_view(): bool
{
    if (is_page("crm-app")) {
        return true;
    }
    $stored_id = (int) get_option("upsellio_crm_app_page_id", 0);
    if ($stored_id > 0 && is_page($stored_id)) {
        return true;
    }
    $q = get_queried_object();
    if ($q instanceof WP_Post && $q->post_type === "page" && $q->post_name === "crm-app") {
        return true;
    }

    return false;
}

/**
 * Tworzy stronę „crm-app” przy pierwszym ładowaniu witryny (nie tylko z panelu admina),
 * żeby adres /crm-app/ działał od razu. Używa pierwszego konta administratora do wp_insert_post.
 */
function upsellio_crm_app_ensure_bootstrap_page(): void
{
    if (wp_doing_ajax() || wp_installing()) {
        return;
    }

    $slug = "crm-app";
    $page = get_page_by_path($slug);
    // Po restore kopii strona „crm-app” często jest szkicem / private — wtedy WordPress zwraca 404.
    if ($page instanceof WP_Post && $page->post_name === $slug) {
        if ($page->post_status !== "publish") {
            $pub = wp_update_post(
                [
                    "ID" => (int) $page->ID,
                    "post_status" => "publish",
                ],
                true
            );
            if (!is_wp_error($pub)) {
                update_option("upsellio_crm_app_page_id", (string) (int) $page->ID, false);
                flush_rewrite_rules(false);
            }

            return;
        }
        if ((int) get_option("upsellio_crm_app_page_id", 0) !== (int) $page->ID) {
            update_option("upsellio_crm_app_page_id", (string) (int) $page->ID, false);
        }

        return;
    }

    $users = get_users([
        "role" => "administrator",
        "number" => 1,
        "fields" => ["ID"],
    ]);
    $uid = isset($users[0]) ? (int) $users[0]->ID : 0;
    if ($uid <= 0) {
        return;
    }

    $prev = get_current_user_id();
    wp_set_current_user($uid);
    $pid = wp_insert_post(
        [
            "post_type" => "page",
            "post_status" => "publish",
            "post_name" => $slug,
            "post_title" => "CRM App",
            "post_content" => "",
        ],
        true
    );
    wp_set_current_user($prev);

    if (!is_wp_error($pid) && $pid > 0) {
        update_option("upsellio_crm_app_page_id", (string) (int) $pid, false);
        if (get_option("upsellio_crm_app_flush_rewrite_v1", "") === "") {
            flush_rewrite_rules(false);
            update_option("upsellio_crm_app_flush_rewrite_v1", "1", false);
        }
    }
}
add_action("init", "upsellio_crm_app_ensure_bootstrap_page", 2);

function upsellio_crm_app_register_query_var($vars)
{
    $vars[] = "upsellio_crm_app";
    return $vars;
}
add_filter("query_vars", "upsellio_crm_app_register_query_var");

function upsellio_crm_app_post_statuses_visible()
{
    return ["publish", "draft", "private", "pending"];
}

function upsellio_crm_count_posts_all_statuses($post_type)
{
    $post_type = sanitize_key((string) $post_type);
    $counts = $post_type !== "" ? wp_count_posts($post_type) : null;
    if (!is_object($counts)) {
        return 0;
    }
    return (int) $counts->publish + (int) $counts->draft + (int) $counts->pending + (int) $counts->private + (int) $counts->future;
}

function upsellio_crm_app_compute_active_mrr()
{
    if (!post_type_exists("crm_client")) {
        return 0.0;
    }
    $posts = get_posts([
        "post_type" => "crm_client",
        "post_status" => upsellio_crm_app_post_statuses_visible(),
        "posts_per_page" => 500,
        "meta_query" => [
            "relation" => "AND",
            [
                "key" => "_ups_client_is_recurring",
                "value" => "1",
            ],
            [
                "key" => "_ups_client_subscription_status",
                "value" => "active",
            ],
        ],
    ]);
    $sum = 0.0;
    foreach ($posts as $p) {
        $sum += (float) get_post_meta((int) $p->ID, "_ups_client_monthly_value", true);
    }

    return $sum;
}

function upsellio_crm_app_purge_legacy_global_activity_option()
{
    if (get_option("_upsellio_crm_purged_global_activity_log_v1", "") !== "") {
        return;
    }
    delete_option("ups_crm_activity_log");
    update_option("_upsellio_crm_purged_global_activity_log_v1", "1", false);
}
add_action("init", "upsellio_crm_app_purge_legacy_global_activity_option", 3);

/**
 * Zbiera ostatnie wpisy z meta `_ups_{entity}_activity_log` (bez wp_options).
 *
 * @return array<int, array{entity_type:string,entity_id:int,entry:array}>
 */
function upsellio_crm_app_collect_recent_activity_entries($limit = 40, $inbox_only = false)
{
    $limit = max(5, min(200, (int) $limit));
    $st = upsellio_crm_app_post_statuses_visible();
    $batches = [
        ["pt" => "crm_offer", "et" => "offer", "count" => 35],
        ["pt" => "crm_client", "et" => "client", "count" => 25],
        ["pt" => "lead_task", "et" => "task", "count" => 25],
        ["pt" => "crm_contract", "et" => "contract", "count" => 18],
        ["pt" => "crm_lead", "et" => "lead", "count" => 15],
        ["pt" => "crm_prospect", "et" => "prospect", "count" => 15],
        ["pt" => "crm_contact", "et" => "contact", "count" => 12],
        ["pt" => "crm_service", "et" => "service", "count" => 10],
        ["pt" => "ups_followup_template", "et" => "followup", "count" => 8],
        ["pt" => "crm_offer_layout", "et" => "offer_layout", "count" => 6],
        ["pt" => "crm_contract_layout", "et" => "contract_layout", "count" => 6],
    ];
    $rows = [];
    foreach ($batches as $b) {
        $pt = (string) ($b["pt"] ?? "");
        $et = (string) ($b["et"] ?? "");
        $count = (int) ($b["count"] ?? 20);
        if ($pt === "" || $et === "" || !post_type_exists($pt)) {
            continue;
        }
        $ids = get_posts([
            "post_type" => $pt,
            "post_status" => $st,
            "posts_per_page" => max(1, $count),
            "orderby" => "modified",
            "order" => "DESC",
            "fields" => "ids",
        ]);
        $meta_key = "_ups_" . $et . "_activity_log";
        foreach ($ids as $pid) {
            $pid = (int) $pid;
            $log = get_post_meta($pid, $meta_key, true);
            if (!is_array($log)) {
                continue;
            }
            foreach ($log as $entry) {
                if (!is_array($entry)) {
                    continue;
                }
                $ts_raw = (string) ($entry["ts"] ?? "");
                $ts_u = $ts_raw !== "" ? strtotime($ts_raw) : false;
                $rows[] = [
                    "entity_type" => $et,
                    "entity_id" => $pid,
                    "entry" => $entry,
                    "_ts_sort" => $ts_u !== false ? (int) $ts_u : 0,
                ];
            }
        }
    }
    usort($rows, static function ($a, $b) {
        return ($b["_ts_sort"] ?? 0) <=> ($a["_ts_sort"] ?? 0);
    });
    if ($inbox_only) {
        $rows = array_values(array_filter($rows, static function ($r) {
            $ev = strtolower((string) (($r["entry"] ?? [])["event"] ?? ""));
            return (strpos($ev, "followup") !== false)
                || (strpos($ev, "inbound") !== false)
                || (strpos($ev, "email") !== false);
        }));
    }
    $rows = array_slice($rows, 0, $limit);
    foreach ($rows as &$r) {
        unset($r["_ts_sort"]);
    }
    unset($r);

    return $rows;
}

function upsellio_crm_app_get_tasks_query_args($posts_per_page = 500)
{
    $args = [
        "post_type" => "lead_task",
        "post_status" => upsellio_crm_app_post_statuses_visible(),
        "posts_per_page" => max(1, (int) $posts_per_page),
        "orderby" => "date",
        "order" => "DESC",
    ];
    if (!current_user_can("manage_options")) {
        $args["author"] = get_current_user_id();
    }

    return $args;
}

function upsellio_crm_app_sort_tasks_by_priority(array $tasks)
{
    if ($tasks === []) {
        return $tasks;
    }
    usort($tasks, static function ($a, $b) {
        $pa = (int) get_post_meta((int) $a->ID, "_upsellio_task_priority_score", true);
        $pb = (int) get_post_meta((int) $b->ID, "_upsellio_task_priority_score", true);
        if ($pa === $pb) {
            return (int) $b->ID <=> (int) $a->ID;
        }

        return $pb <=> $pa;
    });

    return $tasks;
}

/**
 * Prefetch meta dla list — redukcja N+1 przy wielu get_post_meta w renderze.
 *
 * @param array<int, WP_Post|int> $posts
 */
function upsellio_crm_app_prime_post_meta_cache(array $posts): void
{
    if ($posts === []) {
        return;
    }
    $ids = [];
    foreach ($posts as $p) {
        if ($p instanceof WP_Post) {
            $ids[] = (int) $p->ID;
        } elseif (is_int($p) || (is_string($p) && ctype_digit($p))) {
            $ids[] = (int) $p;
        }
    }
    $ids = array_values(array_unique(array_filter($ids)));
    if ($ids !== []) {
        update_meta_cache("post", $ids);
    }
}

function upsellio_crm_app_load_render_collections($view, $template_studio_tab, $inbox_ctx = null)
{
    $st = upsellio_crm_app_post_statuses_visible();
    $empty = [
        "clients" => [],
        "offers" => [],
        "followups" => [],
        "prospects" => [],
        "leads" => [],
        "contacts" => [],
        "services" => [],
        "tasks" => [],
        "contracts" => [],
        "offer_layout_templates" => [],
        "contract_layout_templates" => [],
        "contract_template_html" => "",
        "contract_template_css" => "",
        "inbox_offers" => [],
        "inbox_list_total" => 0,
        "inbox_list_page" => 1,
        "inbox_list_per_page" => 30,
    ];

    $qlist = static function ($post_type, $n, $orderby = "modified", $order = "DESC") use ($st) {
        if (!post_type_exists($post_type)) {
            return [];
        }

        return get_posts([
            "post_type" => $post_type,
            "post_status" => $st,
            "posts_per_page" => max(1, (int) $n),
            "orderby" => $orderby,
            "order" => $order,
        ]);
    };

    switch ($view) {
        case "dashboard":
            $empty["clients"] = $qlist("crm_client", 12);
            $empty["contracts"] = $qlist("crm_contract", 8);
            if (post_type_exists("crm_lead")) {
                $empty["leads"] = $qlist("crm_lead", 500);
            }
            $empty["offers"] = $qlist("crm_offer", 500);
            if (post_type_exists("lead_task")) {
                $ta = upsellio_crm_app_get_tasks_query_args(150);
                $empty["tasks"] = upsellio_crm_app_sort_tasks_by_priority(get_posts($ta));
            }

            upsellio_crm_app_prime_post_meta_cache(array_merge(
                $empty["leads"],
                $empty["offers"],
                $empty["clients"],
                $empty["contracts"],
                $empty["tasks"]
            ));

            return $empty;

        case "leads":
            $empty["leads"] = $qlist("crm_lead", 300);
            upsellio_crm_app_prime_post_meta_cache($empty["leads"]);

            return $empty;

        case "account-360":
        case "clients":
        case "research":
            $empty["clients"] = $qlist("crm_client", 300);
            upsellio_crm_app_prime_post_meta_cache($empty["clients"]);

            return $empty;

        case "client-edit":
            return $empty;

        case "contacts":
            $empty["clients"] = $qlist("crm_client", 300);
            $empty["contacts"] = $qlist("crm_contact", 300);
            upsellio_crm_app_prime_post_meta_cache(array_merge($empty["clients"], $empty["contacts"]));

            return $empty;

        case "services":
            $empty["clients"] = $qlist("crm_client", 300);
            $empty["services"] = $qlist("crm_service", 300);
            upsellio_crm_app_prime_post_meta_cache(array_merge($empty["clients"], $empty["services"]));

            return $empty;

        case "offers":
            $empty["clients"] = $qlist("crm_client", 300);
            $empty["offers"] = $qlist("crm_offer", 300);
            $empty["followups"] = $qlist("ups_followup_template", 300);
            $empty["offer_layout_templates"] = $qlist("crm_offer_layout", 200, "title", "ASC");
            upsellio_crm_app_prime_post_meta_cache(array_merge($empty["clients"], $empty["offers"]));

            return $empty;

        case "template-studio":
            if ($template_studio_tab === "contract") {
                $empty["contract_layout_templates"] = $qlist("crm_contract_layout", 200, "title", "ASC");
            } else {
                $empty["offer_layout_templates"] = $qlist("crm_offer_layout", 200, "title", "ASC");
            }

            return $empty;

        case "pipeline":
            $empty["clients"] = $qlist("crm_client", 300);
            $empty["offers"] = $qlist("crm_offer", 300);
            upsellio_crm_app_prime_post_meta_cache(array_merge($empty["clients"], $empty["offers"]));

            return $empty;

        case "contracts":
            $empty["clients"] = $qlist("crm_client", 300);
            $empty["offers"] = $qlist("crm_offer", 300);
            $empty["contracts"] = $qlist("crm_contract", 300);
            $empty["contract_layout_templates"] = $qlist("crm_contract_layout", 200, "title", "ASC");
            upsellio_crm_app_prime_post_meta_cache(array_merge($empty["clients"], $empty["offers"], $empty["contracts"]));

            return $empty;

        case "contract-detail":
            $empty["clients"] = $qlist("crm_client", 300);
            $empty["offers"] = $qlist("crm_offer", 300);
            upsellio_crm_app_prime_post_meta_cache(array_merge($empty["clients"], $empty["offers"]));

            return $empty;

        case "followups":
            $empty["followups"] = $qlist("ups_followup_template", 300);

            return $empty;

        case "tasks":
        case "calendar":
            if (post_type_exists("lead_task")) {
                $empty["tasks"] = upsellio_crm_app_sort_tasks_by_priority(get_posts(upsellio_crm_app_get_tasks_query_args(500)));
            }
            $empty["offers"] = $qlist("crm_offer", 300);
            upsellio_crm_app_prime_post_meta_cache(array_merge($empty["tasks"], $empty["offers"]));

            return $empty;

        case "prospecting":
            $empty["prospects"] = $qlist("crm_prospect", 300);
            upsellio_crm_app_prime_post_meta_cache($empty["prospects"]);

            return $empty;

        case "inbox":
            if (post_type_exists("crm_offer")) {
                if (is_array($inbox_ctx) && function_exists("upsellio_inbox_query_list")) {
                    $inbox_result = upsellio_inbox_query_list([
                        "folder" => (string) ($inbox_ctx["folder"] ?? "fld_inbox"),
                        "flag" => (string) ($inbox_ctx["flag"] ?? ""),
                        "bucket" => (string) ($inbox_ctx["bucket"] ?? "all"),
                        "segment" => (string) ($inbox_ctx["segment"] ?? ""),
                        "search" => (string) ($inbox_ctx["search"] ?? ""),
                        "page" => (int) ($inbox_ctx["page"] ?? 1),
                        "post_statuses" => $st,
                    ]);
                    $empty["inbox_offers"] = $inbox_result["posts"];
                    $empty["inbox_list_total"] = $inbox_result["total"];
                    $empty["inbox_list_page"] = $inbox_result["page"];
                    $empty["inbox_list_per_page"] = $inbox_result["per_page"];
                } else {
                    $empty["inbox_offers"] = get_posts([
                        "post_type" => "crm_offer",
                        "post_status" => $st,
                        "posts_per_page" => 80,
                        "meta_query" => [[
                            "key" => "_ups_offer_inbox_thread",
                            "compare" => "EXISTS",
                        ]],
                        "orderby" => "modified",
                        "order" => "DESC",
                        "update_post_meta_cache" => false,
                        "update_post_term_cache" => false,
                    ]);
                    $empty["inbox_list_total"] = count($empty["inbox_offers"]);
                    $empty["inbox_list_page"] = 1;
                    $empty["inbox_list_per_page"] = max(1, count($empty["inbox_offers"]));
                }
                $empty["offers"] = $qlist("crm_offer", 250);
            }

            upsellio_crm_app_prime_post_meta_cache(array_merge($empty["inbox_offers"], $empty["offers"]));

            return $empty;

        case "engine":
            return $empty;

        case "alerts":
            $empty["offers"] = $qlist("crm_offer", 300);
            if (post_type_exists("lead_task")) {
                $ta = upsellio_crm_app_get_tasks_query_args(300);
                $empty["tasks"] = upsellio_crm_app_sort_tasks_by_priority(get_posts($ta));
            }
            upsellio_crm_app_prime_post_meta_cache(array_merge($empty["offers"], $empty["tasks"]));

            return $empty;

        case "analytics":
            $empty["offers"] = $qlist("crm_offer", 300);
            $empty["contracts"] = $qlist("crm_contract", 300);
            upsellio_crm_app_prime_post_meta_cache(array_merge($empty["offers"], $empty["contracts"]));

            return $empty;

        case "suggestions":
            return $empty;

        case "deals":
            $empty["clients"] = $qlist("crm_client", 300);
            $empty["offers"] = $qlist("crm_offer", 300);
            $empty["followups"] = $qlist("ups_followup_template", 300);
            $empty["offer_layout_templates"] = $qlist("crm_offer_layout", 200, "title", "ASC");
            upsellio_crm_app_prime_post_meta_cache(array_merge($empty["clients"], $empty["offers"]));

            return $empty;

        case "contact-queue":
            $empty["clients"] = $qlist("crm_client", 300);
            $empty["offers"] = $qlist("crm_offer", 300);
            if (post_type_exists("lead_task")) {
                $ta = upsellio_crm_app_get_tasks_query_args(500);
                $empty["tasks"] = upsellio_crm_app_sort_tasks_by_priority(get_posts($ta));
            }
            upsellio_crm_app_prime_post_meta_cache(array_merge($empty["clients"], $empty["offers"], $empty["tasks"]));

            return $empty;

        case "search":
            $sq = isset($_GET["crm_q"]) ? sanitize_text_field(wp_unslash($_GET["crm_q"])) : "";
            $sq = trim((string) $sq);
            if ($sq !== "") {
                if (post_type_exists("crm_client")) {
                    $empty["clients"] = get_posts([
                        "post_type" => "crm_client",
                        "post_status" => $st,
                        "s" => $sq,
                        "posts_per_page" => 60,
                    ]);
                }
                if (post_type_exists("crm_offer")) {
                    $empty["offers"] = get_posts([
                        "post_type" => "crm_offer",
                        "post_status" => $st,
                        "s" => $sq,
                        "posts_per_page" => 60,
                    ]);
                }
                if (post_type_exists("lead_task")) {
                    $empty["tasks"] = get_posts([
                        "post_type" => "lead_task",
                        "post_status" => $st,
                        "s" => $sq,
                        "posts_per_page" => 60,
                    ]);
                }
            }

            upsellio_crm_app_prime_post_meta_cache(array_merge($empty["clients"], $empty["offers"], $empty["tasks"]));

            return $empty;

        case "settings":
            $empty["contract_template_html"] = function_exists("upsellio_contracts_get_default_template_html") ? (string) upsellio_contracts_get_default_template_html() : "";
            $empty["contract_template_css"] = function_exists("upsellio_contracts_get_default_template_css") ? (string) upsellio_contracts_get_default_template_css() : "";

            return $empty;

        default:
            return $empty;
    }
}

/**
 * Długie opcje (prompty, konteksty AI) — zachowuje dosłowny znak mniejszości (np. porównania budżetu w ICP), bez przycinania jak {@see sanitize_textarea_field()}.
 */
function upsellio_crm_app_sanitize_large_text_option($value)
{
    $value = wp_unslash((string) $value);
    $value = wp_check_invalid_utf8($value, true);
    $max = (int) apply_filters("upsellio_crm_app_max_option_text_length", 500000);
    if ($max > 0 && strlen($value) > $max) {
        $value = substr($value, 0, $max);
    }

    return $value;
}

/**
 * Zapis ustawień CRM App — zsynchronizowany z {@see upsellio_crm_app_user_can_access()} (nie wymaga wyłącznie manage_options).
 */
function upsellio_crm_app_user_can_save_quick_settings()
{
    return current_user_can("manage_options") || current_user_can("edit_posts");
}


/**
 * Website enquiries: a private, per-submission attribution journal.
 * The existing lead CPT remains the single contact record. Do not copy PII
 * into the journal or invent earlier submissions from overwritten metadata.
 */
function upsellio_web_enquiry_register(): void
{
    register_post_type("ups_web_enquiry", [
        "labels" => ["name" => "Zgłoszenia WWW", "singular_name" => "Zgłoszenie WWW"],
        "public" => false, "show_ui" => false, "show_in_rest" => false,
        "publicly_queryable" => false, "exclude_from_search" => true,
        "rewrite" => false, "query_var" => false, "supports" => ["title"],
    ]);
}
add_action("init", "upsellio_web_enquiry_register", 30);

function upsellio_web_enquiry_page_path(string $url, bool $same_site = true): string
{
    if ($url === "") return "";
    $host = strtolower((string) wp_parse_url($url, PHP_URL_HOST));
    $home = strtolower((string) wp_parse_url(home_url("/"), PHP_URL_HOST));
    if ($same_site && ($host === "" || $host !== $home)) return "";
    $path = (string) wp_parse_url($url, PHP_URL_PATH);
    return substr(sanitize_text_field($path ?: "/"), 0, 250);
}

function upsellio_web_enquiry_snapshot($check, $lead_id, $meta_key, $meta_value, $prev_value)
{
    // update_post_meta runs this filter even if the value is unchanged. The
    // canonical CRM writer sets this marker after all attribution fields.
    if ($check !== null || $meta_key !== "_upsellio_lead_consent_ua" ||
        get_post_type($lead_id) !== "lead" || !post_type_exists("ups_web_enquiry")) {
        return $check;
    }
    $from_writer = false;
    foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 16) as $frame) {
        if (($frame["function"] ?? "") === "upsellio_crm_create_lead") {
            $from_writer = true;
            break;
        }
    }
    if (!$from_writer) return $check;
    $read = static function ($key) use ($lead_id) {
        return substr(sanitize_text_field((string) get_post_meta($lead_id, "_upsellio_lead_" . $key, true)), 0, 250);
    };
    $event = $read("event_id");
    $event_key = $event !== "" ? hash("sha256", $event) : "";
    if ($event_key !== "") {
        $duplicates = get_posts([
            "post_type" => "ups_web_enquiry", "post_status" => "private",
            "fields" => "ids", "posts_per_page" => 1,
            "meta_key" => "_ups_web_event", "meta_value" => $event_key,
            "no_found_rows" => true,
        ]);
        if ($duplicates) return $check;
    }
    $ua = is_string($meta_value) ? $meta_value : "";
    $device = $ua === "" ? "Nieznane" : (preg_match("/iPad|Tablet|Android(?!.*Mobile)/i", $ua) ? "Tablet" :
        (preg_match("/Mobile|iPhone|Android/i", $ua) ? "Telefon" : "Desktop"));
    $ref = (string) get_post_meta($lead_id, "_upsellio_lead_referrer", true);
    $landing = (string) get_post_meta($lead_id, "_upsellio_lead_landing_url", true);
    $form_page = isset($_SERVER["HTTP_REFERER"]) && is_string($_SERVER["HTTP_REFERER"])
        ? upsellio_web_enquiry_page_path(wp_unslash($_SERVER["HTTP_REFERER"])) : "";
    $data = [
        "_ups_web_lead" => (int) $lead_id,
        "_ups_web_event" => $event_key,
        "_ups_web_form" => $read("form_origin"),
        "_ups_web_page" => $form_page,
        "_ups_web_landing" => upsellio_web_enquiry_page_path($landing),
        "_ups_web_referrer" => substr(sanitize_text_field((string) wp_parse_url($ref, PHP_URL_HOST)), 0, 250),
        "_ups_web_service" => $read("service"),
        "_ups_web_goal" => $read("goal"),
        "_ups_web_budget" => $read("budget"),
        "_ups_web_utm_source" => $read("utm_source"),
        "_ups_web_utm_medium" => $read("utm_medium"),
        "_ups_web_utm_campaign" => $read("utm_campaign"),
        "_ups_web_utm_term" => $read("utm_term"),
        "_ups_web_utm_content" => $read("utm_content"),
        "_ups_web_google_click" => $read("gclid") !== "" ? "1" : "0",
        "_ups_web_meta_click" => $read("fbclid") !== "" ? "1" : "0",
        "_ups_web_bing_click" => $read("msclkid") !== "" ? "1" : "0",
        "_ups_web_device" => $device,
        "_ups_web_score" => $read("score"),
    ];
    // The writer temporarily runs as the assigned owner. Mark test traffic
    // later from the canonical lead flag rather than trusting that identity.
    $id = wp_insert_post([
        "post_type" => "ups_web_enquiry", "post_status" => "private",
        "post_title" => "Zgłoszenie WWW #" . (int) $lead_id,
        "post_author" => (int) get_post_field("post_author", $lead_id),
        "meta_input" => $data,
    ], true);
    if (is_wp_error($id) || !$id) {
        // A journal error must never interrupt the established lead save.
        error_log("Upsellio: website enquiry journal write failed.");
    }
    return $check;
}
add_filter("update_post_metadata", "upsellio_web_enquiry_snapshot", 20, 5);

// Keep the journal in sync when a contact is deleted permanently.
add_action("before_delete_post", static function ($id) {
    if (get_post_type($id) !== "lead") return;
    do {
        $records = get_posts([
            "post_type" => "ups_web_enquiry", "post_status" => "any",
            "fields" => "ids", "posts_per_page" => 100,
            "meta_key" => "_ups_web_lead", "meta_value" => (string) $id,
            "no_found_rows" => true,
        ]);
        foreach ($records as $record) {
            if (!wp_delete_post((int) $record, true)) return;
        }
    } while (count($records) === 100);
});

function upsellio_web_enquiry_admin_menu(): void
{
    add_menu_page("Leady ze strony", "Leady WWW", "manage_options",
        "upsellio-web-leads", "upsellio_web_enquiry_admin_screen", "dashicons-chart-area", 26);
}
add_action("admin_menu", "upsellio_web_enquiry_admin_menu", 30);

add_action("admin_bar_menu", static function ($bar) {
    if (!current_user_can("manage_options")) return;
    $bar->add_node([
        "id" => "upsellio-web-leads",
        "title" => "Leady WWW",
        "href" => admin_url("admin.php?page=upsellio-web-leads"),
    ]);
}, 90);

function upsellio_web_enquiry_admin_screen(): void
{
    if (!current_user_can("manage_options")) wp_die("Brak uprawnień.");
    $param = static function ($key) {
        return isset($_GET[$key]) && is_string($_GET[$key]) ? sanitize_text_field(wp_unslash($_GET[$key])) : "";
    };
    $days = (int) $param("days");
    if (!in_array($days, [7, 30, 90, 365], true)) $days = 30;
    $mode = $param("mode") === "contacts" ? "contacts" : "enquiries";
    $test = $param("tests") === "1";
    $page = max(1, (int) $param("pg"));
    $filters = ["source" => $param("source"), "form" => $param("form"), "service" => $param("service"), "status" => $param("status")];
    $from = (new DateTimeImmutable("today", wp_timezone()))->modify("-" . ($days - 1) . " days")->format("Y-m-d");
    $query = new WP_Query([
        "post_type" => $mode === "contacts" ? "lead" : "ups_web_enquiry",
        "post_status" => $mode === "contacts" ? ["publish", "private"] : "private",
        "date_query" => [["after" => $from, "inclusive" => true]],
        "posts_per_page" => 5000, "orderby" => ["date" => "DESC", "ID" => "DESC"],
        "update_post_meta_cache" => true, "update_post_term_cache" => false,
    ]);
    $ids = [];
    foreach ($query->posts as $post) {
        $ids[] = $mode === "contacts" ? (int) $post->ID : (int) get_post_meta($post->ID, "_ups_web_lead", true);
    }
    if ($ids) update_meta_cache("post", array_unique($ids));
    $terms = $ids ? wp_get_object_terms(array_unique($ids), "lead_status", ["fields" => "all_with_object_id"]) : [];
    $status_by_id = [];
    if (!is_wp_error($terms)) {
        foreach ($terms as $term) $status_by_id[(int) $term->object_id] = $term->name;
    }
    $records = []; $options = []; $totals = []; $trend = []; $unique = []; $skipped = 0;
    foreach ($query->posts as $post) {
        $id = (int) $post->ID;
        $lead_id = $mode === "contacts" ? $id : (int) get_post_meta($id, "_ups_web_lead", true);
        if (!$lead_id) continue;
        $is_test = get_post_meta($lead_id, "_upsellio_lead_internal_tester", true) === "1";
        if (!$test && $is_test) { $skipped++; continue; }
        $get = static function ($key, $legacy = "") use ($id, $mode) {
            return (string) get_post_meta($id, $mode === "contacts" ? "_upsellio_lead_" . ($legacy ?: $key) : "_ups_web_" . $key, true);
        };
        $source = $get("utm_source");
        if ($source === "") $source = $get("google_click", "gclid") !== "" && $get("google_click", "gclid") !== "0" ? "Google (identyfikator kliknięcia)" :
            ($get("meta_click", "fbclid") !== "" && $get("meta_click", "fbclid") !== "0" ? "Meta (identyfikator kliknięcia)" : "Nieustalone");
        $form = $get("form", "form_origin") ?: "Nieustalony";
        $service = $get("service") ?: "Nieustalona";
        $status = $status_by_id[$lead_id] ?? "Bez statusu";
        $values = ["source" => $source, "form" => $form, "service" => $service, "status" => $status];
        foreach ($values as $key => $value) $options[$key][$value] = $value;
        $matches = true;
        foreach ($filters as $key => $value) if ($value !== "" && $values[$key] !== $value) $matches = false;
        if (!$matches) continue;
        $landing = $mode === "contacts" ? upsellio_web_enquiry_page_path($get("landing", "landing_url")) : $get("landing");
        $date = substr($post->post_date, 0, 10);
        $row = $values + [
            "lead_id" => $lead_id, "date" => $post->post_date,
            "page" => $mode === "contacts" ? "" : $get("page"),
            "landing" => $landing, "medium" => $get("utm_medium"),
            "campaign" => $get("utm_campaign"), "content" => $get("utm_content"),
            "term" => $get("utm_term"), "device" => $mode === "contacts" ? "" : $get("device"),
            "goal" => $get("goal"), "budget" => $get("budget"), "score" => $get("score"),
            "test" => $is_test,
        ];
        $records[] = $row; $unique[$lead_id] = true;
        $trend[$date] = ($trend[$date] ?? 0) + 1;
        foreach (["source", "form", "service", "status", "page", "landing", "campaign", "device"] as $key) {
            $value = $row[$key] ?: "Nieustalone";
            $totals[$key][$value] = ($totals[$key][$value] ?? 0) + 1;
        }
    }
    $count = count($records);
    $pages = max(1, (int) ceil($count / 50));
    $page = min($pages, $page);
    $url = admin_url("admin.php");
    $names = ["source" => "Źródło", "form" => "Formularz", "service" => "Usługa", "status" => "Status kontaktu",
        "page" => "Podstrona formularza", "landing" => "Strona wejścia", "campaign" => "Kampania UTM", "device" => "Urządzenie"];
    ?>
    <div class="wrap">
      <h1>Leady WWW – centrum zapytań</h1>
      <p>Jedna baza kontaktów CRM. Zgłoszenia są osobnym dziennikiem atrybucji, bez kopiowania danych kontaktowych.</p>
      <p><a class="button" href="<?php echo esc_url(admin_url("edit.php?post_type=lead")); ?>">Baza kontaktów</a>
      <a class="button" href="<?php echo esc_url(home_url("/crm-app/?view=leads")); ?>">Leady w CRM</a>
      <a class="button" href="<?php echo esc_url(home_url("/crm-app/?view=analytics&atab=marketing")); ?>">Raporty GA4 / GSC / Ads</a></p>
      <form method="get" action="<?php echo esc_url($url); ?>" style="display:flex;flex-wrap:wrap;gap:12px;align-items:end;margin:16px 0">
        <input type="hidden" name="page" value="upsellio-web-leads">
        <label>Widok<br><select name="mode"><option value="enquiries" <?php selected($mode, "enquiries"); ?>>Pojedyncze zgłoszenia</option><option value="contacts" <?php selected($mode, "contacts"); ?>>Kontakty historyczne</option></select></label>
        <label>Okres<br><select name="days"><?php foreach ([7,30,90,365] as $n): ?><option value="<?php echo $n; ?>" <?php selected($days,$n); ?>><?php echo $n; ?> dni</option><?php endforeach; ?></select></label>
        <?php foreach ($filters as $key => $selected): ?>
          <label><?php echo esc_html($names[$key]); ?><br><select name="<?php echo esc_attr($key); ?>"><option value="">Wszystkie</option>
          <?php $values = $options[$key] ?? []; if ($selected !== "") $values[$selected] = $selected; natcasesort($values);
          foreach ($values as $value): ?><option value="<?php echo esc_attr($value); ?>" <?php selected($selected,$value); ?>><?php echo esc_html($value); ?></option><?php endforeach; ?>
          </select></label>
        <?php endforeach; ?>
        <label><input type="checkbox" name="tests" value="1" <?php checked($test); ?>> Pokaż testy</label>
        <button class="button button-primary">Filtruj</button>
      </form>
      <?php if ($query->found_posts > 5000): ?><div class="notice notice-warning inline"><p>Zakres zawiera ponad 5000 rekordów. Zestawienie obejmuje ostatnie 5000; skróć okres, aby uzyskać pełną analizę.</p></div><?php endif; ?>
      <?php if ($mode === "contacts"): ?><p>Kontakty liczone według daty utworzenia. Starsze dane pokazują ostatnią zapisaną atrybucję, a nie historię zgłoszeń.</p>
      <?php else: ?><p>Historia pojedynczych zgłoszeń rozpoczyna się od wdrożenia dziennika. Kliknięcia tel: i mailto: nie są potwierdzonymi zapytaniami.</p><?php endif; ?>
      <div style="display:flex;gap:16px;flex-wrap:wrap;margin:20px 0">
      <?php foreach ([[$mode === "contacts" ? "Kontakty" : "Zgłoszenia", $count],["Unikalne kontakty", count($unique)],["Wykluczone rekordy testowe", $skipped]] as $k): ?>
        <div class="card" style="min-width:190px;margin:0;padding:16px"><div><?php echo esc_html($k[0]); ?></div><strong style="font-size:28px"><?php echo esc_html(number_format_i18n($k[1])); ?></strong></div>
      <?php endforeach; ?></div>
      <h2>Trend dzienny</h2>
      <div style="display:flex;align-items:end;gap:4px;overflow:auto;min-height:90px;padding:12px;background:white;border:1px solid #dcdcde">
      <?php ksort($trend); $max = max(1, ...array_values($trend ?: [0]));
      foreach ($trend as $day => $n): ?>
        <div title="<?php echo esc_attr($day . ": " . $n); ?>" style="min-width:22px;text-align:center"><small><?php echo (int) $n; ?></small><div style="height:<?php echo max(2, (int) (70*$n/$max)); ?>px;background:#06745f"></div><small><?php echo esc_html(substr($day,5)); ?></small></div>
      <?php endforeach; if (!$trend) echo "<p>Brak danych w wybranym okresie.</p>"; ?>
      </div>
      <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:14px;margin:16px 0">
        <?php foreach ($names as $key => $label): $group = $totals[$key] ?? []; arsort($group); ?>
          <section class="card" style="max-width:none;margin:0"><h2><?php echo esc_html($label); ?></h2>
          <table class="widefat striped"><tbody><?php foreach (array_slice($group,0,10,true) as $value => $n): ?><tr><td style="overflow-wrap:anywhere"><?php echo esc_html($value); ?></td><td style="text-align:right"><?php echo (int) $n; ?></td></tr><?php endforeach; if (!$group): ?><tr><td>Brak danych</td></tr><?php endif; ?></tbody></table>
          </section>
        <?php endforeach; ?>
      </div>
      <h2>Rejestr <?php echo $mode === "contacts" ? "kontaktów" : "zgłoszeń"; ?></h2>
      <div style="overflow:auto"><table class="widefat striped" style="min-width:1250px">
      <thead><tr><?php foreach (["Data","Kontakt CRM","Usługa / cel","Status","Źródło / medium","Kampania / treść / fraza","Formularz / podstrona / wejście","Urządzenie","Budżet / scoring"] as $h): ?><th><?php echo esc_html($h); ?></th><?php endforeach; ?></tr></thead>
      <tbody><?php foreach (array_slice($records,($page-1)*50,50) as $r): $lead = $r["lead_id"]; ?>
        <tr><td><?php echo esc_html($r["date"]); ?></td>
        <td><a href="<?php echo esc_url(get_edit_post_link($lead, "raw") ?: admin_url("edit.php?post_type=lead")); ?>">#<?php echo (int) $lead; ?> <?php echo esc_html(get_the_title($lead)); ?></a><?php if ($r["test"]) echo " (test)"; ?><br><?php echo esc_html((string) get_post_meta($lead,"_upsellio_lead_email",true)); ?><br><?php echo esc_html((string) get_post_meta($lead,"_upsellio_lead_phone",true)); ?></td>
        <?php foreach ([["service","goal"],["status"],["source","medium"],["campaign","content","term"],["form","page","landing"],["device"],["budget","score"]] as $keys): ?><td><?php echo implode("<br>", array_map(static function ($key) use ($r) { return esc_html($r[$key] !== "" ? $r[$key] : "–"); },$keys)); ?></td><?php endforeach; ?></tr>
      <?php endforeach; if (!$records): ?><tr><td colspan="9">Brak rekordów spełniających filtry.</td></tr><?php endif; ?></tbody></table></div>
      <p>Strona <?php echo (int) $page; ?> z <?php echo (int) $pages; ?>.
      <?php foreach (["Poprzednia" => $page-1, "Następna" => $page+1] as $label => $n): if ($n >= 1 && $n <= $pages): ?>
        <a class="button" href="<?php echo esc_url(add_query_arg(array_merge($filters,["page"=>"upsellio-web-leads","mode"=>$mode,"days"=>$days,"tests"=>$test?"1":"0","pg"=>$n]),$url)); ?>"><?php echo esc_html($label); ?></a>
      <?php endif; endforeach; ?></p>
      <p>Wskaźniki CPL, CR i ROAS wymagają zgodnego okresu wydatków, sesji i potwierdzonych konwersji; dostępne źródła sprawdzisz w raportach marketingowych.</p>
    </div>
    <?php
}
