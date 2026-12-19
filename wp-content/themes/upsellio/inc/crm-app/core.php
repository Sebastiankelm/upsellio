<?php

if (!defined("ABSPATH")) {
    exit;
}

/** Global configuration and account credentials are administrator-only. */
function upsellio_crm_app_user_can_view(string $view): bool
{
    return upsellio_crm_app_user_can_access() && (!in_array($view, ["settings", "ca-library", "ca-accounts", "ca-meta-accounts"], true) || current_user_can("manage_options"));
}

/** Audit profile access follows the underlying client record permissions. */
function upsellio_crm_app_can_access_audit_client(int $id): bool
{
    return $id > 0 && get_post_type($id) === "crm_client" && current_user_can("read_post", $id) && current_user_can("edit_post", $id);
}

function upsellio_crm_app_user_can_access()
{
    return is_user_logged_in() && (current_user_can("manage_options") || current_user_can("upsellio_access_crm"));
}

/**
 * One-time capability migration: administrators retain access, editors are
 * explicitly opted in. WordPress authors no longer inherit CRM access.
 */
function upsellio_crm_app_migrate_access_capability(): void
{
    if ((string) get_option("ups_crm_access_cap_version", "") === "1") {
        return;
    }
    $editor = get_role("editor");
    if ($editor) {
        $editor->add_cap("upsellio_access_crm");
    }
    update_option("ups_crm_access_cap_version", "1", false);
}
add_action("init", "upsellio_crm_app_migrate_access_capability", 1);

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

/**
 * Collect complete metric input in stable batches; the result is still held in memory.
 */
function upsellio_crm_app_collect_metric_posts(string $post_type, array $extra = []): array
{
    if (!post_type_exists($post_type)) {
        return [];
    }
    $posts = [];
    $page = 1;
    do {
        $batch = get_posts(array_merge([
            "post_type" => $post_type,
            "post_status" => upsellio_crm_app_post_statuses_visible(),
        ], $extra, [
            "posts_per_page" => 250,
            "paged" => $page++,
            "orderby" => "ID",
            "order" => "ASC",
            "no_found_rows" => true,
        ]));
        foreach ($batch as $post) {
            if (current_user_can("edit_post", $post->ID)) {
                $posts[] = $post;
            }
        }
    } while (count($batch) === 250);
    return $posts;
}

/** Primary list pagination, separate from relationship selects and metrics. */
function upsellio_crm_app_list_page(string $post_type, array $extra = []): array
{
    $type = get_post_type_object($post_type);
    if (!$type) {
        return ["posts" => [], "page" => 1, "pages" => 0, "total" => 0];
    }
    $page = isset($_GET["crm_page"]) ? max(1, (int) wp_unslash($_GET["crm_page"])) : 1;
    $args = array_merge([
        "post_type" => $post_type,
        "post_status" => upsellio_crm_app_post_statuses_visible(),
        "perm" => "readable",
        "posts_per_page" => 50,
        "orderby" => ["modified" => "DESC", "ID" => "DESC"],
        "no_found_rows" => false,
    ], $extra);
    if (!current_user_can($type->cap->edit_others_posts)) {
        $args["author"] = get_current_user_id();
    }
    $query = new WP_Query(array_merge($args, ["paged" => $page]));
    $pages = (int) $query->max_num_pages;
    if ($page > max(1, $pages)) {
        $page = max(1, $pages);
        $query = new WP_Query(array_merge($args, ["paged" => $page]));
        $pages = (int) $query->max_num_pages;
    }
    return [
        "posts" => array_values(array_filter($query->posts, static function ($post) {
            return current_user_can("edit_post", $post->ID);
        })),
        "page" => $page,
        "pages" => $pages,
        "total" => (int) $query->found_posts,
    ];
}

/** Paginate already filtered, priority-sorted records (tasks and calendar share data). */
/** One canonical column for each deal; terminal status takes precedence. */
/** Parse a calendar wall-clock value in the site's timezone, without silent normalization. */
function upsellio_crm_app_parse_local_datetime(string $raw)
{
    $raw = str_replace("T", " ", trim($raw));
    if (!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}(?::\d{2})?$/D', $raw)) {
        return false;
    }
    $format = strlen($raw) === 16 ? "Y-m-d H:i" : "Y-m-d H:i:s";
    $date = DateTimeImmutable::createFromFormat("!" . $format, $raw, wp_timezone());
    if (!$date || $date->format($format) !== $raw) {
        return false;
    }
    return $date->getTimestamp();
}

/** Shared business-hour grid. The end is exclusive: 15:00–16:00 is the final slot. */
function upsellio_crm_app_calendar_work_hours(): array
{
    return ["start" => 8, "end" => 16];
}

/** Retain appointments outside the grid, limited to the selected local week. */
function upsellio_crm_app_calendar_outside_hours(array $by_day, DateTimeImmutable $week_start): array
{
    $hours = upsellio_crm_app_calendar_work_hours();
    $first = $week_start->format("Y-m-d");
    $last = $week_start->modify("+7 days")->format("Y-m-d");
    $outside = [];
    foreach ($by_day as $day => $items) {
        if ($day < $first || $day >= $last) {
            continue;
        }
        foreach ($items as $item) {
            $hour = (int) ($item["hour"] ?? -1);
            if ($hour < $hours["start"] || $hour >= $hours["end"]) {
                $item["date"] = $day;
                $outside[] = $item;
            }
        }
    }
    usort($outside, static function ($a, $b) {
        return strcmp($a["date"] . " " . ($a["time"] ?? ""), $b["date"] . " " . ($b["time"] ?? ""));
    });
    return $outside;
}

function upsellio_crm_app_calendar_week(int $offset): DateTimeImmutable
{
    $offset = max(-260, min(260, $offset));
    return (new DateTimeImmutable("today", wp_timezone()))->modify("monday this week")->modify(sprintf("%+d weeks", $offset));
}

function upsellio_crm_app_pipeline_bucket(string $status, string $stage): string
{
    if (in_array($status, ["won", "lost"], true)) {
        return $status;
    }
    if ($status === "sent") {
        return "offer_sent";
    }
    return in_array($stage, ["awareness", "consideration", "decision"], true) ? $stage : "awareness";
}

function upsellio_crm_app_slice_list_page(array $posts, int $requested_page, int $per_page = 50): array
{
    $per_page = max(1, $per_page);
    $total = count($posts);
    $pages = (int) ceil($total / $per_page);
    $page = max(1, min($requested_page, max(1, $pages)));
    return [
        "posts" => array_slice($posts, ($page - 1) * $per_page, $per_page),
        "page" => $page,
        "pages" => $pages,
        "total" => $total,
    ];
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
        "list_page" => null,
        "lead_metric_posts" => [],
        "client_metric_posts" => [],
        "offer_metric_posts" => [],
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
                $empty["leads"] = upsellio_crm_app_collect_metric_posts("crm_lead");
            }
            $empty["offers"] = upsellio_crm_app_collect_metric_posts("crm_offer");
            if (post_type_exists("lead_task")) {
                $ta = upsellio_crm_app_get_tasks_query_args(150);
                $empty["tasks"] = upsellio_crm_app_sort_tasks_by_priority(upsellio_crm_app_collect_metric_posts("lead_task", $ta));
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
            $empty["lead_metric_posts"] = upsellio_crm_app_collect_metric_posts("crm_lead");
            $tab = isset($_GET["lead_tab"]) ? sanitize_key(wp_unslash($_GET["lead_tab"])) : "all";
            $filters = [];
            if (in_array($tab, ["new", "contact"], true)) {
                $values = $tab === "new" ? ["new", ""] : ["new", "", "nurturing"];
                $filters["meta_query"] = [
                    "relation" => "OR",
                    ["key" => "_ups_lead_qualification_status", "compare" => "NOT EXISTS"],
                    ["key" => "_ups_lead_qualification_status", "value" => $values, "compare" => "IN"],
                ];
            } elseif (in_array($tab, ["qualified", "rejected", "converted"], true)) {
                $filters["meta_query"] = [["key" => "_ups_lead_qualification_status", "value" => $tab]];
            }
            $search = sanitize_text_field(wp_unslash($_GET["lead_q"] ?? ""));
            $source = sanitize_text_field(wp_unslash($_GET["lead_source_filter"] ?? ""));
            if ($search !== "") {
                $filters["s"] = $search;
            }
            if ($source !== "") {
                $status_query = $filters["meta_query"] ?? [];
                $filters["meta_query"] = ["relation" => "AND", ["key" => "_ups_lead_source", "value" => $source]];
                if ($status_query) {
                    $filters["meta_query"][] = $status_query;
                }
            }
            $empty["list_page"] = upsellio_crm_app_list_page("crm_lead", $filters);
            $empty["leads"] = $empty["list_page"]["posts"];
            if (isset($_GET["lead_id"])) {
                $empty["list_page"] = null;
                $target_id = (int) wp_unslash($_GET["lead_id"]);
                $target = $target_id > 0 ? get_post($target_id) : null;
                $empty["leads"] = $target instanceof WP_Post && $target->post_type === "crm_lead" && in_array($target->post_status, $st, true) && current_user_can("read_post", $target_id) && current_user_can("edit_post", $target_id) ? [$target] : [];
            }
            upsellio_crm_app_prime_post_meta_cache($empty["leads"]);

            return $empty;

        case "clients":
            $empty["client_metric_posts"] = upsellio_crm_app_collect_metric_posts("crm_client");
            $empty["list_page"] = upsellio_crm_app_list_page("crm_client");
            $empty["clients"] = $empty["list_page"]["posts"];
            return $empty;

        case "account-360":
        case "research":
            $empty["clients"] = $qlist("crm_client", 300);
            upsellio_crm_app_prime_post_meta_cache($empty["clients"]);

            return $empty;

        case "client-edit":
            return $empty;

        case "contacts":
            $empty["clients"] = $qlist("crm_client", 300);
            $empty["list_page"] = upsellio_crm_app_list_page("crm_contact");
            $empty["contacts"] = $empty["list_page"]["posts"];
            if (isset($_GET["contact_id"])) {
                $empty["list_page"] = null;
                $target_id = (int) wp_unslash($_GET["contact_id"]);
                $target = $target_id > 0 ? get_post($target_id) : null;
                $empty["contacts"] = $target instanceof WP_Post && $target->post_type === "crm_contact" && in_array($target->post_status, $st, true) && current_user_can("read_post", $target_id) && current_user_can("edit_post", $target_id) ? [$target] : [];
            }
            upsellio_crm_app_prime_post_meta_cache(array_merge($empty["clients"], $empty["contacts"]));

            return $empty;

        case "services":
            $empty["clients"] = $qlist("crm_client", 300);
            $empty["services"] = $qlist("crm_service", 300);
            upsellio_crm_app_prime_post_meta_cache(array_merge($empty["clients"], $empty["services"]));

            return $empty;

        case "offers":
            $empty["clients"] = $qlist("crm_client", 300);
            $empty["offer_metric_posts"] = upsellio_crm_app_collect_metric_posts("crm_offer");
            $offer_status = sanitize_key(wp_unslash($_GET["offer_status_filter"] ?? ""));
            $offer_filters = [];
            if (in_array($offer_status, ["open", "sent", "won", "lost"], true)) {
                $offer_filters["meta_query"] = [["key" => "_ups_offer_status", "value" => $offer_status]];
            }
            $empty["list_page"] = upsellio_crm_app_list_page("crm_offer", $offer_filters);
            $empty["offers"] = $empty["list_page"]["posts"];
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
            $empty["offers"] = upsellio_crm_app_collect_metric_posts("crm_offer");
            upsellio_crm_app_prime_post_meta_cache(array_merge($empty["clients"], $empty["offers"]));

            return $empty;

        case "contracts":
            $empty["clients"] = $qlist("crm_client", 300);
            $empty["offers"] = $qlist("crm_offer", 300);
            $empty["list_page"] = upsellio_crm_app_list_page("crm_contract");
            $empty["contracts"] = $empty["list_page"]["posts"];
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
                $empty["tasks"] = upsellio_crm_app_sort_tasks_by_priority(upsellio_crm_app_collect_metric_posts("lead_task", upsellio_crm_app_get_tasks_query_args(500)));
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
            $empty["list_page"] = upsellio_crm_app_list_page("crm_offer");
            $empty["offers"] = $empty["list_page"]["posts"];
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
            $sq = isset($_GET["crm_q"]) ? trim(sanitize_text_field(wp_unslash($_GET["crm_q"]))) : "";
            if ($sq !== "") {
                $types = [
                    "clients" => "crm_client",
                    "offers" => "crm_offer",
                    "tasks" => "lead_task",
                    "leads" => "crm_lead",
                    "contacts" => "crm_contact",
                    "contracts" => "crm_contract",
                ];
                foreach ($types as $collection => $post_type) {
                    if (!post_type_exists($post_type)) {
                        continue;
                    }
                    $matches = get_posts([
                        "post_type" => $post_type,
                        "post_status" => $st,
                        "s" => $sq,
                        "posts_per_page" => 60,
                    ]);
                    $empty[$collection] = array_values(array_filter($matches, static function ($post) {
                        return $post instanceof WP_Post && current_user_can("read_post", $post->ID) && current_user_can("edit_post", $post->ID);
                    }));
                }
            }
            upsellio_crm_app_prime_post_meta_cache(array_merge($empty["clients"], $empty["offers"], $empty["tasks"], $empty["leads"], $empty["contacts"], $empty["contracts"]));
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
 * Global CRM settings affect all staff and automation; restrict them to administrators.
 */
function upsellio_crm_app_user_can_save_quick_settings()
{
    return current_user_can("manage_options");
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
add_action("init", static function () {
    $GLOBALS["upsellio_web_enquiry_internal"] = function_exists("upsellio_is_internal_tracking_user") && upsellio_is_internal_tracking_user();
}, 40);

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
    $device = $ua === "" ? "Nieznane" : ((preg_match("/iPad|Tablet/i", $ua) || (preg_match("/Android/i", $ua) && !preg_match("/Mobile/i", $ua))) ? "Tablet" :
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
        "_ups_web_test" => !empty($GLOBALS["upsellio_web_enquiry_internal"]) ? "1" : "0",
    ];
    // The writer temporarily runs as the assigned owner. Mark test traffic
    // later from the canonical lead flag rather than trusting that identity.
    $id = wp_insert_post([
        "post_type" => "ups_web_enquiry", "post_status" => "private",
        "post_title" => "Zgłoszenie WWW #" . (int) $lead_id,
        "post_author" => (int) get_post_field("post_author", $lead_id),
        "meta_input" => $data,
    ], true);
    if (!is_wp_error($id) && $id) $GLOBALS["ups_ad_journal"]=(int)$id;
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
    if ($param("days") === "" || !in_array($days, [0, 7, 30, 90, 365], true)) $days = 30;
    $mode = $param("mode") === "enquiries" ? "enquiries" : "contacts";
    $test = $param("tests") === "1";
    $page = max(1, (int) $param("pg"));
    $filters = ["source" => $param("source"), "form" => $param("form"), "service" => $param("service"), "status" => $param("status")];
    $from = (new DateTimeImmutable("today", wp_timezone()))->modify("-" . ($days - 1) . " days")->format("Y-m-d");
    $query = new WP_Query([
        "post_type" => $mode === "contacts" ? "lead" : "ups_web_enquiry",
        "post_status" => $mode === "contacts" ? ["publish", "private"] : "private",
        "date_query" => $days > 0 ? [["after" => $from, "inclusive" => true]] : [],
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
    $records = []; $options = []; $totals = []; $trend = []; $unique = []; $qualified = []; $won = []; $skipped = 0;
    foreach ($query->posts as $post) {
        $id = (int) $post->ID;
        $lead_id = $mode === "contacts" ? $id : (int) get_post_meta($id, "_ups_web_lead", true);
        if (!$lead_id) continue;
        $is_test = $mode === "contacts" ? get_post_meta($lead_id, "_upsellio_lead_internal_tester", true) === "1" : get_post_meta($id, "_ups_web_test", true) === "1";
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
        $crm_id = (int) get_post_meta($lead_id, "_upsellio_synced_crm_lead_id", true);
        $crm_status = $crm_id > 0 ? (string) get_post_meta($crm_id, "_ups_lead_qualification_status", true) : "";
        if ($crm_status !== "" && !in_array($status, ["Wygrany","Przegrany"],true)) {
            $status = ["new"=>"Nowy","contact"=>"Do kontaktu","qualified"=>"Zakwalifikowany","nurturing"=>"Nurturing","converted"=>"Skonwertowany","rejected"=>"Odrzucony"][$crm_status] ?? $status;
        }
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
        if (in_array($status, ["Zakwalifikowany","Oferta","Wygrany","Skonwertowany"],true)) $qualified[$lead_id] = true;
        if ($status === "Wygrany") $won[$lead_id] = true;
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
        <label>Okres<br><select name="days"><?php foreach ([0,7,30,90,365] as $n): ?><option value="<?php echo $n; ?>" <?php selected($days,$n); ?>><?php echo $n === 0 ? "Wszystkie" : $n . " dni"; ?></option><?php endforeach; ?></select></label>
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
      <?php foreach ([[$mode === "contacts" ? "Kontakty" : "Zgłoszenia", $count],["Unikalne kontakty", count($unique)],["Zakwalifikowane obecnie", count($qualified)],["Wygrane obecnie", count($won)],["Wykluczone rekordy testowe", $skipped]] as $k): ?>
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


/** Email-first diagnosis from the public, single-input CTA components. */
function upsellio_web_microform_handle(): void
{
    if (($_SERVER["REQUEST_METHOD"] ?? "") !== "POST") wp_send_json_error(["message"=>"Niedozwolona metoda."],405);
    $field = static function ($key, $limit = 250) {
        return isset($_POST[$key]) && is_string($_POST[$key]) ? substr(sanitize_text_field(wp_unslash($_POST[$key])),0,$limit) : "";
    };
    if (!function_exists("upsellio_crm_create_lead") || !function_exists("upsellio_crm_is_endpoint_rate_limited")) {
        wp_send_json_error(["message"=>"Formularz chwilowo niedostępny. Skorzystaj ze strony Kontakt."],503);
    }
    if (upsellio_crm_is_endpoint_rate_limited()) wp_send_json_error(["message"=>"Za dużo prób. Spróbuj później."],429);
    if (!wp_verify_nonce($field("nonce"),"upsellio_unified_lead_form")) wp_send_json_error(["message"=>"Sesja wygasła. Spróbuj ponownie."],403);
    if ($field("lead_website") !== "") wp_send_json_error(["message"=>"Nie udało się zweryfikować formularza."],400);
    $origin = $field("origin");
    $types = [
        "v3-hero-url"=>["Bezpłatna diagnoza","url"],
        "v3-website-audit"=>["Strony i sklepy","url"],
        "v3-google-audit"=>["Google Ads","keyword"],
        "v3-meta-audit"=>["Meta Ads","url"],
    ];
    if (!isset($types[$origin])) wp_send_json_error(["message"=>"Nieprawidłowy formularz."],400);
    [$service,$kind] = $types[$origin];
    $subject = $field("subject");
    $raw_email = $field("email",254);
    $email = sanitize_email($raw_email);
    $raw_phone = $field("phone",40);
    $phone = $raw_phone !== "" ? ups_ad_phone($raw_phone) : "";
    if (!is_email($raw_email) || $email === "" || ($raw_phone !== "" && $phone === "") || $field("consent") !== "1" || $subject === "") {
        wp_send_json_error(["message"=>"Sprawdź adres e-mail, opcjonalny telefon i zgodę na kontakt."],400);
    }
    if ($kind === "url") {
        $subject = preg_match("~^https?://~i",$subject) ? $subject : "https://" . $subject;
        $host = (string) wp_parse_url($subject,PHP_URL_HOST);
        if (!filter_var($subject,FILTER_VALIDATE_URL) || strpos($host,".") === false ||
            wp_parse_url($subject,PHP_URL_USER) !== null || wp_parse_url($subject,PHP_URL_PASS) !== null) {
            wp_send_json_error(["message"=>"Wpisz poprawny adres strony lub profilu."],400);
        }
        $subject = esc_url_raw($subject,["http","https"]);
        if ($subject === "") wp_send_json_error(["message"=>"Nieprawidłowy adres."],400);
    }
    if (upsellio_crm_is_rate_limited($email)) wp_send_json_error(["message"=>"Za dużo zgłoszeń. Spróbuj później."],429);
    $is_internal = !empty($GLOBALS["upsellio_web_enquiry_internal"]);
    $event = wp_generate_uuid4();
    $existing = function_exists("upsellio_crm_find_existing_wp_lead_by_email") ? (int) upsellio_crm_find_existing_wp_lead_by_email($email) : 0;
    $name = $existing ? get_the_title($existing) : "";
    $company = $kind === "url" ? $subject : ($existing ? (string)get_post_meta($existing,"_upsellio_lead_company",true) : "");
    $message = "Prośba o bezpłatną diagnozę. " . ($kind === "url" ? "Adres strony lub profilu: " : "Fraza do audytu: ") . $subject;
    $page_url = isset($_SERVER["HTTP_REFERER"]) && is_string($_SERVER["HTTP_REFERER"])
        ? wp_unslash($_SERVER["HTTP_REFERER"]) : "";
    $page_path = upsellio_web_enquiry_page_path($page_url);
    $landing_path = upsellio_web_enquiry_page_path($field("landing_url",1000));
    $payload = [
        "name"=>$name, "email"=>$email, "phone"=>$phone !== "" ? $phone : ($existing ? (string)get_post_meta($existing,"_upsellio_lead_phone",true) : ""),
        "company"=>$company, "message"=>$message, "service"=>$service,
        "goal"=>$kind === "keyword" ? "Audyt frazy" : "Ocena strony lub profilu",
        "form_origin"=>$origin, "source"=>$origin, "event_id"=>$event,
        "landing_url"=>$landing_path !== "" ? home_url($landing_path) : ($page_path !== "" ? home_url($page_path) : ""),
        "referrer"=>esc_url_raw($field("referrer",500)),
        "consent_timestamp"=>current_time("mysql"), "consent_form"=>$origin,
        "consent_version"=>sanitize_text_field((string)get_option("ups_consent_policy_version","v1.0")),
        "consent_ua"=>isset($_SERVER["HTTP_USER_AGENT"]) ? sanitize_text_field(wp_unslash($_SERVER["HTTP_USER_AGENT"])) : "",
        "consent_ip"=>isset($_SERVER["REMOTE_ADDR"]) ? sanitize_text_field(wp_unslash($_SERVER["REMOTE_ADDR"])) : "",
    ];
    foreach (["utm_source","utm_medium","utm_campaign","utm_content","utm_term"] as $key) $payload[$key] = $field($key);
    // No browser advertising identifiers are added by this endpoint unless a
    // future verified server-side consent integration authorizes that path.
    $lead_id = (int) upsellio_crm_create_lead($payload);
    if ($lead_id <= 0) wp_send_json_error(["message"=>"Nie udało się zapisać zgłoszenia. Spróbuj ponownie."],500);
    if ($is_internal) {
        update_post_meta($lead_id,"_upsellio_lead_internal_tester","1");
        $crm_id = (int)get_post_meta($lead_id,"_upsellio_synced_crm_lead_id",true);
        if ($crm_id) update_post_meta($crm_id,"_upsellio_lead_internal_tester","1");
    }
    if (function_exists("upsellio_crm_send_emails")) upsellio_crm_send_emails($lead_id,$name ?: "Zgłoszenie WWW",$email,$message);
    if (function_exists("upsellio_crm_schedule_followup")) upsellio_crm_schedule_followup($lead_id);
    // No unconsented server-side analytics or advertising API calls.
    wp_send_json_success(["event_id"=>$event,"track"=>!$is_internal,"message"=>"Dziękuję za zgłoszenie. Odpowiem w ciągu 24 godzin roboczych."]);
}
add_action("wp_ajax_upsellio_web_microform","upsellio_web_microform_handle");
add_action("wp_ajax_nopriv_upsellio_web_microform","upsellio_web_microform_handle");


/** Progressive enhancement only for recognisable public v3 short CTAs. */
function upsellio_web_microform_script(): string
{
    $config = wp_json_encode(["ajax"=>admin_url("admin-ajax.php"),"privacy"=>home_url("/polityka-prywatnosci/")], JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT);
    $web = "window.upsellioWebFormConfig=" . $config . ";\n" . <<<'UPSELLIO_WEB_FORMS_JS'
(function () {
    "use strict";
    const config = window.upsellioWebFormConfig;
    if (!config || !config.ajax) return;
    const clean = s => String(s || "").replace(/\s+/g," ").trim().toLowerCase();
    const text = el => clean(el && el.textContent);
    const path = location.pathname;
    const isContact = /^\/kontakt\/?$/.test(path);
    const profile = {
        home: {origin:"v3-hero-url",form:"hero_url",service:"unknown",type:"home"},
        google: {origin:"v3-google-audit",form:"audyt_frazy",service:"google_ads",type:"service_google"},
        meta: {origin:"v3-meta-audit",form:"ocena_profilu",service:"meta_ads",type:"service_meta"},
        www: {origin:"v3-website-audit",form:"ocena_strony",service:"www",type:"service_www"}
    };
    function consent() {
        try {
            if (window.Cookiebot && Cookiebot.consent) return !!(Cookiebot.consent.statistics || Cookiebot.consent.marketing);
            if (window.upsellioCookie) return !!(window.upsellioCookie.statistics || window.upsellioCookie.marketing);
            const raw = document.cookie.split("; ").find(s=>s.startsWith("upsellio_consent="));
            if (raw) {
                const c = JSON.parse(decodeURIComponent(raw.slice(raw.indexOf("=")+1)));
                return c.analytics === true || c.statistics === true || c.marketing === true;
            }
        } catch (_) {}
        return false;
    }
    const utms = ["utm_source","utm_medium","utm_campaign","utm_content","utm_term"];
    function attribution() {
        const out = {landing_url:location.origin+location.pathname,referrer:""};
        // Do not access optional browser storage without consent.
        if (!consent()) return out;
        try {
            const ref = document.referrer && new URL(document.referrer);
            if (ref && ref.origin !== location.origin) out.referrer=ref.origin+"/";
            const key = "upsellioWebFormAttributionV1";
            const saved = JSON.parse(sessionStorage.getItem(key) || "null");
            if (saved && typeof saved==="object") {
                if (typeof saved.landing_url==="string") out.landing_url=saved.landing_url;
                if (typeof saved.referrer==="string") out.referrer=saved.referrer;
                utms.forEach(k=>{if(typeof saved[k]==="string") out[k]=saved[k]});
            }
            const params = new URLSearchParams(location.search);
            utms.forEach(k=>{if(params.has(k))out[k]=params.get(k).slice(0,250)});
            sessionStorage.setItem(key,JSON.stringify(out));
        } catch (_) {}
        return out;
    }
    function track(event,p,extra={}) {
        if (!consent()) return;
        const signal={form_start:"start",form_error:"error",generate_lead:"success"}[event];
        if(signal)document.dispatchEvent(new CustomEvent("ups-insight",{detail:signal}));
        try {
            (window.dataLayer=window.dataLayer||[]).push(Object.assign({
                event, page_type:p.type, service:p.service, form_name:p.form,
                form_origin:p.origin, section_id:p.form, cta_location:p===profile.home?"hero":"section",
                layout:matchMedia("(max-width:767px)").matches?"mobile":"desktop"
            },extra));
        } catch (_) {}
    }
    function kind(input) {
        const label = input.id ? Array.from(document.querySelectorAll("label")).find(l=>l.htmlFor===input.id) : null;
        const hint = clean([input.id,input.placeholder,input.getAttribute("aria-label"),label && label.textContent].join(" "));
        if (/ma-q|fraza|fraz[ęy]|słow[oó] kluczow|świece sojowe/.test(hint) && /google-ads/.test(path)) return profile.google;
        if (!/mh-url|mw-url|adres (twojej |twojego )?(strony|sklepu|profilu)|wpisz (link|adres)|twojsklep\.pl|twojafirma\.pl|link do (profilu|instagram|facebook)|adres www/.test(hint)) return null;
        if (/meta-ads/.test(path)) return profile.meta;
        if (/tworzenie-stron|strony-internetowe|sklep/.test(path)) return profile.www;
        if (path==="/") return profile.home;
        // A URL audit on a different public page retains its own source path.
        return profile.www;
    }
    const cta = el => /^(sprawdź za darmo|sprawdzę ją za darmo|oceń moją stronę|sprawdź (mój|moją|twój|twoją) (profil|stronę|sklep)|sprawdź profil|sprawdź moją stronę)(\s*[→›»])?$/.test(text(el));
    function findShell(input) {
        const form=input.closest("form");
        if(form && Array.from(form.querySelectorAll("input:not([type=hidden]),textarea,select")).some(x=>x!==input && !["lead_website","lead_company_url"].includes(x.name)))return null;
        let root=input.parentElement;
        for(let i=0;root && i<5;i++,root=root.parentElement) {
            if(root.matches("body,main,html,section") || root.closest("header,nav,footer,#wpadminbar"))break;
            if(Array.from(root.querySelectorAll("input:not([type=hidden]),textarea,select")).some(x=>x!==input&&!["lead_website","lead_company_url"].includes(x.name)))break;
            const actions=Array.from(root.querySelectorAll("button,a")).filter(cta);
            if(actions.length===1)return {root,button:actions[0],form};
        }
        return null;
    }
    let serial=0;
    function enhance(input) {
        if(input.dataset.upsWebEnhanced)return;
        const p=kind(input),shell=p && findShell(input);
        if(!shell)return;
        input.dataset.upsWebEnhanced="1";
        const id="ups-web-"+(++serial);
        const box=document.createElement("div");
        box.className="ups-web-extra";box.hidden=true;
        const field=(label,type,name,placeholder,required)=>{
            const wrap=document.createElement("label");
            wrap.className="ups-web-label";wrap.textContent=label;
            const el=document.createElement("input");
            el.id=id+"-"+name;el.type=type;el.name=name;el.placeholder=placeholder;el.required=required;
            el.autocomplete=type==="email"?"email":"tel";
            el.maxLength=type==="email"?254:40;
            wrap.append(el);box.append(wrap);return el;
        };
        const email=field("Adres e-mail *","email","email","twoj@email.pl",true);
        const phone=field("Telefon (opcjonalnie)","tel","phone","+48 600 000 000",false);
        const label=document.createElement("label");label.className="ups-web-consent";
        const agreed=document.createElement("input");agreed.type="checkbox";agreed.required=true;
        const copy=document.createElement("span");copy.append("Zgadzam się na kontakt w sprawie diagnozy. ");
        const privacy=document.createElement("a");privacy.href=config.privacy;privacy.textContent="Polityka prywatności";
        copy.append(privacy);label.append(agreed,copy);box.append(label);
        const trap=document.createElement("input");trap.type="text";trap.name="lead_website";
        trap.tabIndex=-1;trap.autocomplete="off";trap.setAttribute("aria-hidden","true");trap.className="ups-web-trap";box.append(trap);
        const message=document.createElement("p");message.className="ups-web-message";message.setAttribute("role","status");message.setAttribute("aria-live","polite");message.hidden=true;box.append(message);
        // Keep the existing desktop pill or mobile button intact visually. The
        // new fields occupy the row below a pill, or precede a separate CTA.
        const old=shell.button;
        const separate=old.parentElement===shell.root && input.parentElement!==shell.root && !input.parentElement.contains(old);
        if(separate)old.before(box);
        else if(shell.form && shell.root===shell.form) shell.root.append(box);
        else shell.root.after(box);
        const button=document.createElement("button");
        Array.from(old.attributes).forEach(a=>{if(!/^(href|type|target|rel|on.*|formaction|name|value)$/i.test(a.name))button.setAttribute(a.name,a.value)});
        button.type="button";button.innerHTML=old.innerHTML;old.replaceWith(button);
        let started=false,busy=false,completed=false;
        function reveal() {
            if(completed)return;
            box.hidden=input.value.trim()==="";
            if(!box.hidden && !started){started=true;track("form_start",p);track("form_step",p,{form_step:2})}
        }
        input.addEventListener("input",reveal);
        input.addEventListener("change",reveal);
        const fail=(msg,code)=>{
            message.hidden=false;message.textContent=msg;message.dataset.error="1";
            track("form_error",p,{error:code});
        };
        async function send() {
            if(busy||completed)return;
            reveal();
            if(box.hidden){input.focus();return}
            const subject=input.value.trim();
            if(p!==profile.google){
                try {const u=new URL(/^https?:\/\//i.test(subject)?subject:"https://"+subject);
                    if(!["https:","http:"].includes(u.protocol)||!u.hostname.includes(".")||u.username||u.password)throw Error();
                } catch (_){fail("Wpisz poprawny adres strony lub profilu.","url");input.focus();return}
            }
            if(!email.reportValidity()){track("form_error",p,{error:"email"});return}
            if(phone.value.trim() && !/^\+?[0-9 ()-]{9,24}$/.test(phone.value.trim())){fail("Sprawdź numer telefonu lub pozostaw pole puste.","phone");phone.focus();return}
            if(!agreed.reportValidity()){track("form_error",p,{error:"consent"});return}
            document.dispatchEvent(new CustomEvent("ups-insight",{detail:"attempt"}));
            busy=true;button.disabled=true;button.setAttribute("aria-busy","true");message.hidden=false;message.textContent="Wysyłanie zgłoszenia…";delete message.dataset.error;
            const post=async data=>{
                const response=await fetch(config.ajax,{method:"POST",credentials:"same-origin",headers:{"Content-Type":"application/x-www-form-urlencoded;charset=UTF-8"},body:new URLSearchParams(data)});
                const json=await response.json();
                if(!response.ok||!json.success)throw Error(json.data && json.data.message || "Nie udało się wysłać zgłoszenia. Spróbuj ponownie.");
                return json.data;
            };
            try{
                const nonce=await post({action:"upsellio_refresh_lead_form_nonce"});
                if(!nonce.nonce)throw Error("Nie udało się potwierdzić sesji.");
                const result=await post(Object.assign(attribution(),{action:"upsellio_web_microform",nonce:nonce.nonce,origin:p.origin,subject,email:email.value.trim(),phone:phone.value.trim(),consent:"1",lead_website:trap.value}));
                completed=true;message.textContent=result.message || "Dziękuję za zgłoszenie.";delete message.dataset.error;
                [input,email,phone,agreed].forEach(el=>el.disabled=true);
                if(result.track && result.event_id)track("generate_lead",p,{lead_type:"form",lead_id:result.event_id,event_id:result.event_id,currency:"PLN"});
            }catch(err){fail(err.message||"Nie udało się wysłać zgłoszenia.","submit")}
            finally{busy=false;button.disabled=completed;button.removeAttribute("aria-busy")}
        }
        button.addEventListener("click",e=>{e.preventDefault();e.stopImmediatePropagation();send()},true);
        [input,email,phone].forEach(el=>el.addEventListener("keydown",e=>{if(e.key==="Enter"){e.preventDefault();e.stopImmediatePropagation();send()}},true));
        if(shell.form)shell.form.addEventListener("submit",e=>{e.preventDefault();e.stopImmediatePropagation();send()},true);
        reveal();
    }
    const groups={
        google:{goals:["Pozyskiwanie zapytań i telefonów","Sprzedaż w sklepie internetowym","Uruchomienie Google Ads","Optymalizacja istniejącej kampanii","Audyt konta i pomiar konwersji"],budget:["Do 2 000 zł/mies.","2 000–5 000 zł/mies.","5 000–10 000 zł/mies.","10 000–20 000 zł/mies.","Powyżej 20 000 zł/mies.","Potrzebuję rekomendacji"]},
        meta:{goals:["Sprzedaż w sklepie internetowym","Pozyskiwanie zapytań","Sprzedaż przez Facebook i Instagram","Uruchomienie Meta Ads","Optymalizacja kampanii i remarketing"],budget:["Do 2 000 zł/mies.","2 000–5 000 zł/mies.","5 000–10 000 zł/mies.","10 000–20 000 zł/mies.","Powyżej 20 000 zł/mies.","Potrzebuję rekomendacji"]},
        www:{goals:["Nowa strona firmowa","Landing page","Przebudowa istniejącej strony","Poprawa konwersji i UX","Audyt obecnej strony"],budget:["Do 2 500 zł","2 500–5 000 zł","5 000–10 000 zł","Powyżej 10 000 zł","Potrzebuję wyceny"]},
        shop:{goals:["Nowy sklep WooCommerce","Przebudowa istniejącego sklepu","Migracja sklepu","Integracje i automatyzacja","Poprawa sprzedaży i konwersji"],budget:["Do 5 000 zł","5 000–10 000 zł","10 000–20 000 zł","Powyżej 20 000 zł","Potrzebuję wyceny"]},
        combined:{goals:["Nowa strona firmowa","Landing page","Nowy sklep WooCommerce","Przebudowa strony lub sklepu","Poprawa konwersji"],budget:["Do 2 500 zł","2 500–5 000 zł","5 000–10 000 zł","Powyżej 10 000 zł","Potrzebuję wyceny"]},
        unknown:{goals:["Więcej klientów","Więcej zamówień","Niższy koszt pozyskania","Kompleksowa diagnoza"],budget:["Nie wiem – doradź","Budżet do ustalenia"]}
    };
    function serviceKey(v) {
        v=clean(v).replace(/[_-]/g," ");
        if(/google ads|googleads/.test(v))return "google";
        if(/meta ads|metaads|facebook|instagram/.test(v))return "meta";
        if(/stron[ay] (i|lub) sklep/.test(v))return "combined";
        if(/sklep internetowy|sklep www|woocommerce|^sklep$/.test(v))return "shop";
        if(/strona internetowa|strona www|strony www|^www$|^strona$/.test(v))return "www";
        if(/nie wiem|doradź|unknown/.test(v))return "unknown";
        return "";
    }
    function contactOptions() {
        if(!isContact)return;
        const root=document.querySelector("#formularz") || Array.from(document.forms).find(f=>f.querySelector('[name="lead_service"],[name="topic"],[name="service"]'));
        if(!root)return;
        let chosen="";
        const previous=new WeakMap();
        function detect() {
            const els=root.querySelectorAll('input[type="radio"]:checked,select[name="lead_service"],select[name="topic"],select[name="service"],[aria-pressed="true"],[aria-selected="true"]');
            for(const el of els){
                const k=serviceKey(el.tagName==="SELECT"?el.options[el.selectedIndex]?.text:el.value||el.textContent);
                if(k)return k;
            }
            return chosen;
        }
        function apply() {
            const key=detect();
            if(!key||!groups[key])return;
            root.querySelectorAll('select[name="lead_goal"],select[name="goal"],select[name="objective"],select[name="lead_budget"],select[name="budget"],select[name="monthly_budget"]').forEach(select=>{
                if(previous.get(select)===key)return;
                const form=select.closest("form");
                const canonical=form && form.querySelector('input[name="action"][value="upsellio_submit_lead"]');
                const budget=/budget/.test(select.name),labels=groups[key][budget?"budget":"goals"];
                // Only write new values for the known canonical CRM fields. A
                // third-party form's option contract is not assumed.
                if(!canonical&&!/^lead_(goal|budget)$/.test(select.name))return;
                const old=select.value;
                const originals=Array.from(select.options);
                select.replaceChildren(new Option(budget?"Wybierz budżet":"Wybierz cel",""));
                labels.forEach(label=>{
                    const same=originals.find(o=>clean(o.text)===clean(label));
                    select.add(new Option(label,same?same.value:label));
                });
                select.value=Array.from(select.options).some(o=>o.value===old)&&!previous.has(select)?old:"";
                previous.set(select,key);
            });
        }
        root.addEventListener("click",e=>{
            const el=e.target.closest("button,label,[role=radio],[role=button]");
            const k=el&&serviceKey(el.value||el.textContent);
            if(k){chosen=k;queueMicrotask(apply)}
        });
        root.addEventListener("change",e=>{const k=serviceKey(e.target.value||"");if(k)chosen=k;apply()});
        new MutationObserver(apply).observe(root,{childList:true,subtree:true});
        apply();
    }
    function init(){
        attribution();
        if(!isContact)document.querySelectorAll('input[type="url"],input[type="text"],input[type="search"],input:not([type])').forEach(enhance);
        contactOptions();
    }
    if(document.readyState==="loading")document.addEventListener("DOMContentLoaded",init,{once:true});else init();
})();
UPSELLIO_WEB_FORMS_JS;
    return $web . (function_exists("wp_create_nonce") ? "\n".ups_ad_browser() : "");
}

/** Daily aggregate counters only. No raw IP, cookie ID, message or form values. */
function ups_ad_routes() {
    return ["/","/kontakt/","/blog/","/marketing-google-ads/","/marketing-meta-ads/","/tworzenie-stron-internetowych/","/realizacje/","/miasta/","/definicje/","/polityka-prywatnosci/"];
}
function ups_ad_clean($v) {
    return is_string($v) && preg_match('/^[\p{L}\d _+.~:-]{1,80}$/uD',$v) && !preg_match('/\d{9,}/',$v) ? trim($v) : "";
}
function ups_ad_table(){
    global $wpdb;
    return $wpdb->prefix."ups_ad_daily";
}
function ups_ad_setup(){
    global $wpdb;
    if(get_option("ups_ad_db_v1"))return true;
    $table=ups_ad_table();
    $ok=$wpdb->query("CREATE TABLE IF NOT EXISTS $table (
        day date NOT NULL, bucket char(64) NOT NULL, attrs text NOT NULL,
        event varchar(16) NOT NULL, hits bigint unsigned NOT NULL DEFAULT 0,
        PRIMARY KEY(day,bucket,event)) ".$wpdb->get_charset_collate());
    if($ok===false)return false;
    add_option("ups_ad_db_v1",1,"",false);
    return true;
}
add_action("wp_scheduled_delete",static function(){
    global $wpdb;
    if(get_option("ups_ad_db_v1"))$wpdb->query($wpdb->prepare("DELETE FROM ".ups_ad_table()." WHERE day < %s",current_datetime()->modify("-92 days")->format("Y-m-d")));
});
function ups_ad_collect(){
    global $wpdb;
    if(($_SERVER["REQUEST_METHOD"]??"")!=="POST" || !is_string($_POST["guard"]??null) || !check_ajax_referer("ups_ad_hits","guard",false) ||
       !is_string($_POST["events"]??null) || strlen($_POST["events"])>200 ||
       is_user_logged_in() || !empty($GLOBALS["upsellio_web_enquiry_internal"]))wp_die("", "", ["response"=>403]);
    $events=array_intersect(["entry","view","engaged","deep","cta","start","details","date","attempt","success","error","tel","email"],explode(",",$_POST["events"]));
    $a=[];
    foreach(["page","landing"] as $k){
        $v=$_POST[$k]??"";
        if(!in_array($v,ups_ad_routes(),true))wp_die("", "", ["response"=>400]);
        $a[$k]=$v;
    }
    foreach(["device","source","medium","campaign","creative","term"] as $k)$a[$k]=ups_ad_clean($_POST[$k]??"");
    if(!$events || !in_array($a["device"],["desktop","mobile"],true) || !ups_ad_setup())wp_die("", "", ["response"=>400]);
    $day=current_time("Y-m-d");$t=ups_ad_table();
    $attrs=wp_json_encode($a);$hash=hash("sha256",$attrs);
    if((int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $t WHERE day=%s",$day))>=20000)wp_die("","",["response"=>429]);
    $values=[];
    foreach($events as $ev)$values[]=$wpdb->prepare("(%s,%s,%s,%s,1)",$day,$hash,$attrs,$ev);
    $ok=$wpdb->query("INSERT INTO $t (day,bucket,attrs,event,hits) VALUES ".implode(",",$values)." ON DUPLICATE KEY UPDATE hits=hits+1");
    if($ok===false)wp_send_json_error(null,500);
    wp_send_json_success(null);
}
add_action("wp_ajax_nopriv_ups_ads_stats","ups_ad_collect");
function ups_ad_browser(){
    $page=(string)parse_url($_SERVER["REQUEST_URI"]??"/",PHP_URL_PATH);
    if(!in_array($page,ups_ad_routes(),true)||is_user_logged_in()||!empty($GLOBALS["upsellio_web_enquiry_internal"]))return "";
    $cfg=wp_json_encode(["page"=>$page,"ajax"=>admin_url("admin-ajax.php"),"guard"=>wp_create_nonce("ups_ad_hits")],JSON_HEX_TAG|JSON_HEX_AMP);
    return "(function(cfg){\n".<<<'UPS_AD_JS'
(()=>{
'use strict';
const key='ups_insights_v1', clean=v=>/^[\p{L}\d _+.~:-]{1,80}$/u.test(v||'')&&!/\d{9,}/.test(v)?v:'';
let state=null,started=false,timer,queue=[];
const allowed=()=>window.Cookiebot?.consent?.statistics===true;
function flush(){
 clearTimeout(timer);
 if(!allowed()||!state||!queue.length)return;
 const payload=new URLSearchParams({action:'ups_ads_stats',guard:cfg.guard,events:queue.splice(0,20).join(','),page:cfg.page,landing:state.landing,source:state.source,medium:state.medium,campaign:state.campaign,creative:state.creative,term:state.term,device:matchMedia('(max-width:767px)').matches?'mobile':'desktop'});
 fetch(cfg.ajax,{method:'POST',body:payload,credentials:'same-origin',keepalive:true,referrerPolicy:'origin'}).catch(()=>{});
}
function log(ev){
 if(!allowed()||!state)return;
 const code=cfg.page+'|'+ev;
 if(state.seen.includes(code))return;
 state.seen.push(code);state.ts=Date.now();
 try{sessionStorage.setItem(key,JSON.stringify(state))}catch{}
 queue.push(ev);clearTimeout(timer);timer=setTimeout(flush,1500);
}
function begin(){
 if(!allowed()){queue=[];state=null;started=false;try{sessionStorage.removeItem(key)}catch{}return}
 if(started)return;
 started=true;
 const q=new URLSearchParams(location.search),utm=k=>clean(q.get('utm_'+k)),source=utm('source'),campaign=utm('campaign');
 let prev;
 try{prev=JSON.parse(sessionStorage.getItem(key))}catch{}
 const paid=q.has('gclid')||q.has('wbraid')||q.has('gbraid')?'google':q.has('msclkid')?'bing':'';
 let ref='';
 try{const u=new URL(document.referrer);if(u.origin!==location.origin)ref=clean(u.hostname.replace(/^www\./,''))}catch{}
 if(prev&&Array.isArray(prev.seen)&&Date.now()-prev.ts<1800000&&(!source||source===prev.source)&&(!campaign||campaign===prev.campaign)&&(!paid||paid===prev.source))state=prev;
 else{
  state={landing:cfg.page,source:source||paid||(q.has('fbclid')?'facebook':ref||'direct'),medium:utm('medium')||(paid?'cpc':ref?'referral':''),campaign,creative:utm('content'),term:utm('term'),seen:[]};
  log('entry');
 }
 log('view');
 setTimeout(()=>{if(!document.hidden)log('engaged')},15000);
}
for(const ev of ['CookiebotOnAccept','CookiebotOnDecline','CookiebotOnConsentReady'])window.addEventListener(ev,begin);
if(allowed())begin();
function bindContact(){
 const v=window.upsV3;
 if(!v||typeof v.submit!=='function'||cfg.page!=='/kontakt/')return;
 const original=v.submit;
 v.submit=async function(...args){
  log('attempt');
  try{const result=await original.apply(this,args);if(result===true)log('success');else if(result===false)log('error');return result}
  catch(e){log('error');throw e}
 };
}
if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',bindContact,{once:true});else bindContact();
window.addEventListener('pagehide',flush);
document.addEventListener('visibilitychange',()=>{if(document.hidden)flush()});
document.addEventListener('scroll',()=>{if(scrollY+innerHeight>=document.documentElement.scrollHeight*.75)log('deep')},{passive:true});
document.addEventListener('input',e=>{if(e.target.closest('#formularz,.ups-web-extra,input[id^=cap-]'))log('start')},true);
document.addEventListener('click',e=>{
 const a=e.target.closest('a,button');
 if(!a)return;
 if(a.protocol==='tel:')log('tel');
 if(a.protocol==='mailto:')log('email');
 if(a.pathname==='/kontakt/'||a.hash==='#formularz')log('cta');
 if(a.closest('#formularz')&&a.tagName==='BUTTON'){
  log('start');
  if(/Wyślij/.test(a.textContent))log('attempt');
  setTimeout(()=>{if(document.querySelector('#k-name'))log('details');if(document.querySelector('#formularz input[type=checkbox]'))log('date')},200);
 }
},true);
document.addEventListener('invalid',e=>{if(e.target.closest('#formularz,.ups-web-extra'))log('error')},true);
document.addEventListener('ups-insight',e=>{if(['start','attempt','error','success'].includes(e.detail))log(e.detail)});
})();
UPS_AD_JS
    ."\n})(".$cfg.");";
}

function ups_ad_report($days,$by,$device="",$filter=""){
    global $wpdb;
    $since=current_datetime()->modify("-".($days-1)." days")->format("Y-m-d");
    $rows=[];$all=[];$tests=0;$linked=0;$errors=0;$last=0;$probe=0;
    $group=static function($a)use($by,$device,$filter){
        if($device!==""&&$a["device"]!==$device)return null;
        if($filter!==""&&stripos($a["campaign"],$filter)===false)return null;
        if($by==="campaign")return ($a["source"]?:"?")." / ".($a["medium"]?:"?")." / ".($a["campaign"]?:"bez UTM");
        return ($a[$by]??"")?: "brak danych";
    };
    $ready=ups_ad_setup();
    if($ready){
        $q=$wpdb->prepare("SELECT day,attrs,event,hits FROM ".ups_ad_table()." WHERE day >= %s ORDER BY day DESC LIMIT 30001",$since);
        $data=$wpdb->get_results($q,ARRAY_A);
        foreach($data as $r){
            $a=json_decode($r["attrs"],true);$a["day"]=$r["day"];
            if(in_array($by,["form","service"],true)) continue;
            $k=$group($a);if($k===null)continue;
            $e=$r["event"];
            $rows[$k][$e]=($rows[$k][$e]??0)+(int)$r["hits"];
            $all[$e]=($all[$e]??0)+(int)$r["hits"];
        }
    }
    $ids=get_posts(["post_type"=>"ups_web_enquiry","post_status"=>"private","fields"=>"ids","posts_per_page"=>3001,"date_query"=>[["after"=>$since." 00:00:00","inclusive"=>true]],"orderby"=>"date","order"=>"DESC"]);
    if($ids)update_meta_cache("post",$ids);
    $seen=[];
    foreach($ids as $id){
        $v=static function($k)use($id){return (string)get_post_meta($id,"_ups_web_".$k,true);};
        $lead=(int)$v("lead");
        if(!$lead||get_post_type($lead)!=="lead"||get_post_status($lead)==="trash")continue;
        if($v("test")==="1"||get_post_meta($lead,"_upsellio_lead_internal_tester",true)==="1"){
            $tests++;if(get_post_meta($id,"_ups_delivery_probe",true))$probe=$id;
            continue;
        }
        $a=["day"=>get_the_date("Y-m-d",$id),"source"=>$v("utm_source")?:($v("google_click")?"google":($v("meta_click")?"facebook":($v("bing_click")?"bing":$v("referrer")))),
          "medium"=>$v("utm_medium"),"campaign"=>$v("utm_campaign"),"creative"=>$v("utm_content"),"term"=>$v("utm_term"),"page"=>$v("page"),"landing"=>$v("landing"),
          "device"=>["Telefon"=>"mobile","Tablet"=>"mobile","Desktop"=>"desktop"][$v("device")]??"unknown","form"=>$v("form"),"service"=>$v("service")];
        $k=$group($a);if($k===null)continue;
        $last=max($last,$id);
        $rows[$k]["leads"]=($rows[$k]["leads"]??0)+1;
        $all["leads"]=($all["leads"]??0)+1;
        $crm=(int)get_post_meta($lead,"_upsellio_synced_crm_lead_id",true);
        if($crm&&get_post_status($crm)&&get_post_status($crm)!=="trash")$linked++;
        if(get_post_meta($id,"_ups_ad_mail",true)==="ok")$all["ok"]=($all["ok"]??0)+1;
        if(get_post_meta($id,"_ups_ad_mail",true)==="failed")$errors++;
        if(isset($seen[$lead]))continue;
        $seen[$lead]=1;
        $terms=wp_get_object_terms($lead,"lead_status",["fields"=>"slugs"]);
        $status=is_array($terms)?($terms[0]??""):"";
        $qual=$crm?get_post_meta($crm,"_ups_lead_qualification_status",true):"";
        $won=$status==="won";
        $lost=$status==="lost"||(!$won&&$qual==="rejected");
        $values=["unique"=>1,"qualified"=>(int)($won||(!$lost&&(in_array($status,["qualified","proposal"],true)||in_array($qual,["qualified","converted"],true)))),"won"=>(int)$won,"lost"=>(int)$lost,"value"=>$won?(float)get_post_meta($lead,"_upsellio_lead_close_value",true):0];
        foreach($values as $e=>$n){$rows[$k][$e]=($rows[$k][$e]??0)+$n;$all[$e]=($all[$e]??0)+$n;}
    }
    uasort($rows,static function($x,$y){return [($y["qualified"]??0),($y["leads"]??0),($y["view"]??0)]<=>[($x["qualified"]??0),($x["leads"]??0),($x["view"]??0)];});
    $cut=count($ids)>3000||count($data??[])>30000;
    return compact("since","ready","rows","all","tests","linked","errors","last","probe","cut");
}

add_action("admin_menu",static function(){
    add_submenu_page("upsellio-web-leads","Analityka reklam","Analityka reklam","manage_options","ups-ad-results","ups_ad_panel");
},90);
function ups_ad_panel(){
    if(!current_user_can("manage_options"))wp_die("Brak dostępu","",["response"=>403]);
    $get=static function($k){return is_string($_GET[$k]??null)?sanitize_text_field(wp_unslash($_GET[$k])):"";};
    $groups=["campaign"=>"Źródło / medium / kampania","creative"=>"Kreacja · utm_content","term"=>"Fraza · utm_term","device"=>"Urządzenie","landing"=>"Strona wejścia","page"=>"Strona zdarzenia","day"=>"Dzień","form"=>"Formularz CRM","service"=>"Usługa CRM"];
    $by=isset($groups[$get("by")])?$get("by"):"campaign";
    $days=in_array((int)$get("days"),[1,7,14,30,90],true)?(int)$get("days"):30;
    $device=in_array($get("device"),["desktop","mobile"],true)?$get("device"):"";
    $filter=substr($get("campaign"),0,80);
    $d=ups_ad_report($days,$by,$device,$filter);$a=$d["all"];
    $rate=static function($n,$base){return $base?number_format_i18n($n*100/$base,1)."%":"–";};
    $cols=["entry"=>"Wejścia","view"=>"Strony","engaged"=>"15 s","deep"=>"75%","cta"=>"Do kontaktu","tel"=>"Tel.","email"=>"E-mail","start"=>"Start","details"=>"Dane","date"=>"Termin","attempt"=>"Wyślij","error"=>"Błąd","success"=>"Sukces WWW","leads"=>"CRM","unique"=>"Osoby","qualified"=>"Kwalif.","won"=>"Wygrane","lost"=>"Utracone","value"=>"Wartość zł"];
    $opts=static function($list,$v){foreach($list as $id=>$name)echo '<option value="'.esc_attr($id).'" '.selected($v,$id,false).'>'.esc_html($name).'</option>';};
    ?>
    <div class="wrap" id="ups-ads">
    <style>#ups-ads{--ink:#123b32;color:var(--ink)}#ups-ads section{background:white;border:1px solid #d5dfdc;border-radius:12px;padding:18px;margin:16px 0}#ups-ads .cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(135px,1fr));gap:10px;margin-top:18px}#ups-ads .cards div{background:#123b32;color:#fff;border-radius:10px;padding:16px}#ups-ads b{display:block;font-size:23px;margin-top:12px;line-height:1.25}#ups-ads form{display:flex;flex-wrap:wrap;gap:12px;align-items:end}#ups-ads label{display:grid;gap:6px}#ups-ads td,#ups-ads th{text-align:right;white-space:nowrap;padding:10px}#ups-ads tr>:first-child{position:sticky;left:0;background:#eef6f4;text-align:left;max-width:245px;white-space:normal;overflow-wrap:anywhere}#ups-ads th{position:sticky;top:0;background:#e6eeed}#ups-ads .scroll{overflow:auto;max-height:62vh}#ups-ads .meter{display:grid;grid-template-columns:minmax(90px,180px) 1fr 60px;align-items:center;margin:10px 0;gap:12px}#ups-ads progress{width:100%;accent-color:#007764}</style>
    <h1>Analityka reklam i sprzedaży</h1>
    <section><form method="get"><input type="hidden" name="page" value="ups-ad-results">
    <label>Zakres<select name="days"><?php $opts([1=>"Dzisiaj",7=>"7 dni",14=>"14 dni",30=>"30 dni",90=>"90 dni"],$days);?></select></label>
    <label>Podział<select name="by"><?php $opts($groups,$by);?></select></label>
    <label>Urządzenie<select name="device"><?php $opts([""=>"Wszystkie","mobile"=>"Telefon","desktop"=>"Desktop"],$device);?></select></label>
    <label>Kampania zawiera<input name="campaign" maxlength="80" value="<?php echo esc_attr($filter);?>"></label>
    <button class="button button-primary">Pokaż</button><a class="button" href="<?php echo esc_url(admin_url("admin.php?page=upsellio-web-leads"));?>">Otwórz zgłoszenia</a></form></section>
    <?php if(!$d["ready"]||$d["cut"])echo '<p role="alert">Dane niepełne. Sprawdź bazę lub skróć zakres raportu.</p>';?>
    <div class="cards"><?php foreach(["entry"=>"Wejścia ze zgodą","start"=>"Starty formularzy","leads"=>"Zgłoszenia CRM","unique"=>"Kontakty","qualified"=>"Zakwalifikowane","won"=>"Wygrane","value"=>"Wartość wygranych zł"] as $k=>$label)echo '<div>'.esc_html($label).'<b>'.esc_html(number_format_i18n($a[$k]??0,$k==="value"?2:0)).'</b></div>';?></div>
    <section><h2>Od wizyty do potwierdzenia</h2>
    <?php foreach(["view","engaged","deep","start","attempt","success","error"] as $k){$num=$a[$k]??0;
    echo '<div class="meter"><span>'.esc_html(["view"=>"Odwiedzone strony","engaged"=>"Aktywne po 15 s","deep"=>"Przewinięcie 75%","start"=>"Start formularza","attempt"=>"Próba wysłania","success"=>"Potwierdzenie WWW","error"=>"Błąd formularza"][$k]).'</span><progress max="'.max(1,$a["view"]??0,$num).'" value="'.$num.'"></progress><strong>'.$num.'</strong></div>';}?>
    <p>Każdy sygnał WWW liczony raz na stronę w sesji karty ze zgodą statystyczną. Sesja wygasa po 30 minutach bez zdarzeń. Telefon i e-mail oznaczają kliknięcia. Starty, błędy i potwierdzenia mogą dotyczyć tej samej sesji.</p>
    <p>CRM obejmuje zapisane zgłoszenia także bez zgody statystycznej. Kontakt przypisany do ostatniego zgłoszenia w wybranym zakresie i filtrze. Status i wartość wygranej są bieżące. Nie sumuj kontaktów z osobnych filtrów. Brak UTM ogranicza przypisanie. Podziały według usługi i formularza dotyczą tylko CRM.</p></section>
    <section><h2><?php echo esc_html($groups[$by]);?></h2><p>Od <?php echo esc_html($d["since"]);?> · najpierw grupy z największą liczbą zakwalifikowanych kontaktów. Przewiń w prawo, aby zobaczyć wyniki sprzedaży.</p>
    <div class="scroll"><table class="widefat striped"><thead><tr><th>Grupa</th><?php foreach($cols as $label)echo "<th>".esc_html($label)."</th>";?><th>Jakość</th></tr></thead><tbody>
    <?php foreach($d["rows"] as $key=>$row){echo '<tr><td>'.esc_html($key).'</td>';foreach($cols as $col=>$name)echo '<td>'.esc_html(number_format_i18n($row[$col]??0,$col==="value"?2:0)).'</td>';echo '<td>'.esc_html($rate($row["qualified"]??0,$row["unique"]??0)).'</td></tr>';}?>
    </tbody></table></div><?php if(!$d["rows"])echo "<p>Brak danych dla tych filtrów.</p>";?>
    <p>Jakość to udział kontaktów zakwalifikowanych, z ofertą, skonwertowanych lub wygranych wśród unikalnych kontaktów.</p></section>
    <section><h2>Opłacalność wybranego zakresu</h2><label>Wydatki na reklamy w zł dla powyższego filtra<input id="ups-cost" type="number" step="0.01" min="0" placeholder="Wpisz koszt z panelu reklam"></label><p id="ups-returns" aria-live="polite"></p>
    <script>(()=>{const el=document.getElementById('ups-cost'),[n,q,w,v]=<?php echo wp_json_encode([$a["unique"]??0,$a["qualified"]??0,$a["won"]??0,$a["value"]??0]);?>;
    el.oninput=()=>{const cost=el.valueAsNumber,price=x=>x?(cost/x).toFixed(2)+' zł':'–';document.getElementById('ups-returns').textContent=cost>0?'Koszt kontaktu '+price(n)+' · kwalifikacji '+price(q)+' · wygranej '+price(w)+' · wartość wygranych / koszt '+(v? (v/cost).toFixed(2)+'×':'–'):''}})();</script>
    <p>Kwota służy wyłącznie do obliczeń w tej karcie. Wartość wygranych w CRM może różnić się od opłaconych faktur.</p></section>
    <section><h2>Kontrola dostarczenia</h2><p><?php echo esc_html("Powiązane z dodatkowym rekordem CRM ".$d["linked"]." · powiadomienia przyjęte przez wp_mail ".($a["ok"]??0)." · błędy wysyłki ".$d["errors"]." · testy pominięte ".$d["tests"]);?></p>
    <p>Przyjęcie przez serwer wysyłający nie gwarantuje obecności w skrzynce. Historyczne zgłoszenia mogą nie mieć statusu e-mail. Liczniki WWW są przechowywane przez 92 dni.</p></section></div>
    <?php
}

// Tie mail transport to this request's CRM journal, never to a user-provided ID.
function ups_ad_mail_result($args,$ok){
    $id=(int)($GLOBALS["ups_ad_journal"]??0);
    if(!$id||!is_array($args)||strpos((string)($args["subject"]??""),"Lead:")===false)return;
    if(get_post_meta($id,"_ups_ad_mail",true)!=="ok")update_post_meta($id,"_ups_ad_mail",$ok?"ok":"failed");
}
add_action("wp_mail_succeeded",static function($args){ups_ad_mail_result($args,true);});
add_action("wp_mail_failed",static function($e){ups_ad_mail_result($e->get_error_data(),false);});
// Exclude a labelled synthetic contact with a reserved drama number from acquisition.
function ups_ad_fixture(){
    return ($_POST["lead_form_origin"]??"")==="contact-page-form" &&
        ($_POST["lead_name"]??"")==="Test techniczny UP1912 nie dzwonić" &&
        preg_replace('/\D/','',is_string($_POST["lead_phone"]??null)?$_POST["lead_phone"]:"")==="447700900123";
}
add_action("init",static function(){
    if(ups_ad_fixture())$GLOBALS["upsellio_web_enquiry_internal"]=true;
},45);
add_action("shutdown",static function(){
    $id=(int)($GLOBALS["ups_ad_journal"]??0);
    if(!$id||!ups_ad_fixture())return;
    $lead=(int)get_post_meta($id,"_ups_web_lead",true);
    if(!$lead||get_post_type($lead)!=="lead"||get_the_title($lead)!=="Test techniczny UP1912 nie dzwonić")return;
    update_post_meta($id,"_ups_delivery_probe",1);
    update_post_meta($lead,"_upsellio_lead_internal_tester","1");
    $crm=(int)get_post_meta($lead,"_upsellio_synced_crm_lead_id",true);
    if($crm)update_post_meta($crm,"_upsellio_lead_internal_tester","1");
    wp_clear_scheduled_hook("upsellio_crm_followup_reminder",[$lead]);
    foreach(get_posts(["post_type"=>"lead_task","meta_key"=>"_upsellio_task_lead_id","meta_value"=>$lead,"fields"=>"ids","posts_per_page"=>10]) as $task){
        if(!in_array(get_post_meta($task,"_upsellio_task_type",true),["followup-4h","followup-24h"],true))continue;
        wp_clear_scheduled_hook("upsellio_crm_task_due",[(int)$task]);
        update_post_meta($task,"_upsellio_task_status","done");
    }
});
// Read-only summary on the existing administrator diagnostics page.
add_filter("rest_prepare_page",static function($response,$post,$request){
    if((int)$post->ID!==947||$request->get_param("context")!=="edit"||!current_user_can("manage_options"))return $response;
    $d=ups_ad_report(30,"campaign");$p=$d["probe"];
    $lead=$p?(int)get_post_meta($p,"_ups_web_lead",true):0;
    $crm=$lead?(int)get_post_meta($lead,"_upsellio_synced_crm_lead_id",true):0;
    $data=$response->get_data();
    $data["meta"]["ups_ad_health"]=["ready"=>$d["ready"],"totals"=>$d["all"],"groups"=>count($d["rows"]),"errors"=>$d["errors"],"linked"=>$d["linked"],"tests"=>$d["tests"],"probe"=>$p,"lead"=>$lead,"legacy_phone"=>function_exists("upsellio_crm_normalize_diagnosis_phone"),"endpoint_limit"=>function_exists("upsellio_crm_is_endpoint_rate_limited"),"synced"=>$crm&&get_post_status($crm),"mail"=>$p?get_post_meta($p,"_ups_ad_mail",true):""];
    $response->set_data($data);
    return $response;
},20,3);

/** Compatibility for installations where the original handler requires email even on phone-only forms. */
function ups_ad_phone(string $rawPhone): string
{
    $digits = preg_replace("/\D+/", "", $rawPhone);
    $phone = "";
    if (strlen($rawPhone) <= 24 && preg_match("/^\+?[0-9 ()-]+$/D", $rawPhone)) {
        if (substr($rawPhone, 0, 1) === "+") {
            $phone = "+" . $digits;
        } elseif (substr($digits, 0, 2) === "00") {
            $phone = "+" . substr($digits, 2);
        } elseif (strlen($digits) === 9) {
            $phone = "+48" . $digits;
        } elseif (strlen($digits) === 11 && substr($digits, 0, 2) === "48") {
            $phone = "+" . $digits;
        }
    }
    if (!preg_match("/^\+[1-9][0-9]{8,14}$/D", $phone)
        || (substr($phone, 0, 3) === "+48" && !preg_match("/^\+48[1-9][0-9]{8}$/D", $phone))) {
        return "";
    }
    return $phone;
}

function ups_ad_phone_limited(string $phone): bool
{
    $key = "ups_cb_rl_" . substr(hash_hmac("sha256", $phone, wp_salt("auth")), 0, 40);
    $attempts = (int) get_transient($key);
    if ($attempts >= 3) {
        return true;
    }
    set_transient($key, $attempts + 1, HOUR_IN_SECONDS);
    return false;
}


function ups_ad_phone_submit(){
    if(($_SERVER["REQUEST_METHOD"]??"")!=="POST"||($_POST["lead_form_origin"]??"")!=="contact-page-form"||
       ($_POST["lead_email"]??"")!==""||isset($_POST["lead_shop_url"]))return;
    $read=static function($key){return is_string($_POST[$key]??null)?sanitize_text_field(wp_unslash($_POST[$key])):"";};
    $redirect=static function($reason=""){
        $params=$reason===""?["ups_lead_status"=>"success"]:["ups_lead_status"=>"error","ups_lead_reason"=>$reason];
        wp_safe_redirect(add_query_arg($params,home_url("/kontakt/")),303);
        exit;
    };
    if(!function_exists("upsellio_crm_is_endpoint_rate_limited")||!function_exists("upsellio_crm_is_rate_limited")||
        !function_exists("upsellio_crm_create_lead")||!function_exists("upsellio_crm_send_emails"))return;
    if(upsellio_crm_is_endpoint_rate_limited())$redirect("rate");
    if(!wp_verify_nonce($read("upsellio_lead_form_nonce"),"upsellio_unified_lead_form"))$redirect("nonce");
    if(($_POST["lead_website"]??"")!==""||($_POST["lead_company_url"]??"")!=="")$redirect("fields");
    $name=$read("lead_name");$phone=ups_ad_phone($read("lead_phone"));
    if($phone===""||$name===""||$read("lead_consent")!=="1")$redirect("fields");
    if(upsellio_crm_is_rate_limited("")||ups_ad_phone_limited($phone))$redirect("rate");
    $message=is_string($_POST["lead_message"]??null)?sanitize_textarea_field(wp_unslash($_POST["lead_message"])):"";
    $company=$read("lead_company");
    if($company!==""&&strpos($message,$company)===false)$message.="\nStrona / firma: ".$company;
    $event=$read("lead_event_id");
    $payload=["name"=>$name,"email"=>"","phone"=>$phone,"message"=>$message,"company"=>$company,
        "service"=>$read("lead_service"),"form_origin"=>"contact-page-form","source"=>"contact-page-form",
        "event_id"=>wp_is_uuid($event)?$event:wp_generate_uuid4(),
        "landing_url"=>home_url(upsellio_web_enquiry_page_path($read("landing_url"))?:"/kontakt/"),
        "referrer"=>esc_url_raw($read("referrer"),["http","https"]),
        "consent_timestamp"=>current_time("mysql"),"consent_form"=>"contact-page-form",
        "consent_ip"=>sanitize_text_field($_SERVER["REMOTE_ADDR"]??""),"consent_ua"=>sanitize_text_field($_SERVER["HTTP_USER_AGENT"]??""),
        "consent_version"=>(string)get_option("ups_consent_policy_version","v1.0")];
    foreach(["utm_source","utm_medium","utm_campaign","utm_content","utm_term"] as $k)$payload[$k]=$read($k);
    $id=(int)upsellio_crm_create_lead($payload);
    if($id<=0)$redirect("save");
    if(!empty($GLOBALS["upsellio_web_enquiry_internal"])){
        update_post_meta($id,"_upsellio_lead_internal_tester","1");
        $crm=(int)get_post_meta($id,"_upsellio_synced_crm_lead_id",true);
        if($crm)update_post_meta($crm,"_upsellio_lead_internal_tester","1");
    }
    upsellio_crm_send_emails($id,$name,"",$message);
    if(!ups_ad_fixture()&&function_exists("upsellio_crm_schedule_followup"))upsellio_crm_schedule_followup($id);
    $redirect();
}
add_action("admin_post_upsellio_submit_lead","ups_ad_phone_submit",5);
add_action("admin_post_nopriv_upsellio_submit_lead","ups_ad_phone_submit",5);
