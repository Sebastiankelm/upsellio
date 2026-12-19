<?php

if (!defined("ABSPATH")) {
    exit;
}

/**
 * Czy Rank Math / Yoast przejmuje title, meta description i canonical (żeby motyw nie duplikował znaczników w head).
 */
function upsellio_is_seo_plugin_managing_frontend_meta(): bool
{
    return function_exists("rank_math") || defined("WPSEO_VERSION") || defined("RANK_MATH_VERSION");
}

function upsellio_print_hreflang_tags()
{
    if (is_admin()) {
        return;
    }

    $request_uri = isset($_SERVER["REQUEST_URI"]) ? (string) $_SERVER["REQUEST_URI"] : "/";
    $canonical_url = is_front_page() ? home_url("/") : (is_singular() ? get_permalink() : home_url($request_uri));
    if (!is_string($canonical_url) || $canonical_url === "") {
        $canonical_url = home_url("/");
    }

    echo '<link rel="alternate" hreflang="pl-PL" href="' . esc_url($canonical_url) . '">' . "\n";
    echo '<link rel="alternate" hreflang="pl" href="' . esc_url($canonical_url) . '">' . "\n";
    echo '<link rel="alternate" hreflang="x-default" href="' . esc_url($canonical_url) . '">' . "\n";
}
add_action("wp_head", "upsellio_print_hreflang_tags", 9);

function upsellio_get_robots_txt_content()
{
    if ((string) get_option("blog_public") !== "1") {
        return "User-agent: *\nDisallow: /\n";
    }
    $lines = [
        "User-agent: *",
        "Allow: /",
        "Disallow: /wp-admin/",
        "Allow: /wp-admin/admin-ajax.php",
        "",
        "Sitemap: " . home_url("/sitemap.xml"),
    ];

    return implode("\n", $lines) . "\n";
}

function upsellio_filter_virtual_robots_txt($output, $is_public)
{
    if ((string) $is_public !== "1") {
        return $output;
    }

    return upsellio_get_robots_txt_content();
}
add_filter("robots_txt", "upsellio_filter_virtual_robots_txt", 20, 2);

function upsellio_output_robots_txt_directly()
{
    if (is_admin()) {
        return;
    }

    echo upsellio_get_robots_txt_content();
}
// WordPress already emits the robots_txt filter result; do not append a second copy.

/**
 * Only public, canonical, indexable content belongs in the sitemap.
 * Respect explicitly stored Rank Math and Jetpack SEO directives.
 */
function upsellio_is_internal_seo_page($post): bool
{
    return $post instanceof WP_Post && $post->post_type === "page" && $post->post_name === "crm-app";
}

function upsellio_sitemap_post_is_indexable($post, $permalink): bool
{
    if (!($post instanceof WP_Post) || $post->post_status !== "publish" ||
        $post->post_password !== "" || upsellio_is_internal_seo_page($post)) {
        return false;
    }
    // This landing page is intentionally noindex in the rendered site.
    if ($post->post_type === "page" && $post->post_name === "landing-marketing-b2b") {
        return false;
    }
    $robots = (array) get_post_meta($post->ID, "rank_math_robots", true);
    if (in_array("noindex", $robots, true) ||
        get_post_meta($post->ID, "jetpack_seo_noindex", true) ||
        get_post_meta($post->ID, "_yoast_wpseo_meta-robots-noindex", true) === "1") {
        return false;
    }
    $canonical = trim((string) get_post_meta($post->ID, "rank_math_canonical_url", true));
    if ($canonical === "") {
        $canonical = trim((string) get_post_meta($post->ID, "_yoast_wpseo_canonical", true));
    }
    return $canonical === "" || untrailingslashit($canonical) === untrailingslashit($permalink);
}

function upsellio_collect_sitemap_entries()
{
    $entries = [];
    $home_url = home_url("/");
    if ((string) get_option("blog_public") !== "1") {
        return [];
    }
    $front_id = (int) get_option("page_on_front");
    if ($front_id === 0) {
        // A posts index has no single reliable modification date.
        $entries[$home_url] = ["loc" => $home_url];
    }

    $candidate_types = ["page", "post", "portfolio", "marketing_portfolio", "lead_magnet", "definicja", "miasto"];
    $post_types = [];
    foreach ($candidate_types as $post_type) {
        if (post_type_exists($post_type)) {
            $post_types[] = $post_type;
        }
    }

    if (empty($post_types)) {
        return array_values($entries);
    }

    $post_ids = get_posts([
        "post_type" => $post_types,
        "post_status" => "publish",
        "numberposts" => -1,
        "fields" => "ids",
        "orderby" => "modified",
        "order" => "DESC",
        "suppress_filters" => false,
    ]);

    foreach ((array) $post_ids as $post_id) {
        $post_id = (int) $post_id;
        if ($post_id <= 0) {
            continue;
        }

        $permalink = get_permalink($post_id);
        if (!$permalink || !upsellio_sitemap_post_is_indexable(get_post($post_id), $permalink)) {
            continue;
        }

        $modified = get_post_modified_time("c", true, $post_id);
        $entries[$permalink] = [
            "loc" => (string) $permalink,
            "lastmod" => $modified ? (string) $modified : "",
        ];
    }

    return array_values($entries);
}

function upsellio_render_sitemap_xml()
{
    $entries = upsellio_collect_sitemap_entries();
    $xml = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n";
    $xml .= "<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n";
    foreach ($entries as $entry) {
        $xml .= "  <url>\n";
        $xml .= "    <loc>" . esc_url((string) ($entry["loc"] ?? "")) . "</loc>\n";
        if (!empty($entry["lastmod"])) {
            $xml .= "    <lastmod>" . esc_html((string) $entry["lastmod"]) . "</lastmod>\n";
        }
        $xml .= "  </url>\n";
    }
    $xml .= "</urlset>\n";

    return $xml;
}

function upsellio_render_llms_txt()
{
    $lines = [
        "# Upsellio",
        "",
        "Upsellio to studio growth marketingu B2B i stron WWW prowadzone przez Sebastiana Kelma.",
        "Specjalizacja: Meta Ads, Google Ads, strony pod konwersję i pozyskiwanie klientów B2B.",
        "",
        "Kontakt: " . home_url("/kontakt/"),
        "Strona glowna: " . home_url("/"),
        "Blog: " . home_url("/blog/"),
        "Definicje: " . home_url("/definicje/"),
        "Miasta: " . home_url("/miasta/"),
        "Portfolio: " . home_url("/portfolio/"),
        "Portfolio marketingowe: " . home_url("/portfolio-marketingowe/"),
        "Lead magnety: " . home_url("/lead-magnety/"),
    ];

    return implode("\n", $lines) . "\n";
}

function upsellio_serve_technical_seo_files()
{
    if (is_admin()) {
        return;
    }

    $request_uri = isset($_SERVER["REQUEST_URI"]) ? (string) $_SERVER["REQUEST_URI"] : "/";
    $request_path = (string) wp_parse_url($request_uri, PHP_URL_PATH);
    if ($request_path === "") {
        $request_path = "/";
    }

    if ($request_path === "/robots.txt") {
        status_header(200);
        header("Content-Type: text/plain; charset=UTF-8");
        echo upsellio_get_robots_txt_content();
        exit;
    }

    if ($request_path === "/llms.txt") {
        status_header(200);
        header("Content-Type: text/plain; charset=UTF-8");
        echo upsellio_render_llms_txt();
        exit;
    }

    if ($request_path === "/sitemap.xml" || $request_path === "/sitemap_index.xml") {
        status_header(200);
        header("Content-Type: application/xml; charset=UTF-8");
        echo upsellio_render_sitemap_xml();
        exit;
    }
}
add_action("template_redirect", "upsellio_serve_technical_seo_files", 1);

function upsellio_serve_technical_seo_files_early($wp)
{
    if (is_admin()) {
        return;
    }

    $request_uri = isset($_SERVER["REQUEST_URI"]) ? (string) $_SERVER["REQUEST_URI"] : "/";
    $request_path = (string) wp_parse_url($request_uri, PHP_URL_PATH);
    if ($request_path === "") {
        $request_path = "/";
    }
    if ($request_path === "/robots.txt") {
        status_header(200);
        header("Content-Type: text/plain; charset=UTF-8");
        echo upsellio_get_robots_txt_content();
        exit;
    }
    if ($request_path === "/sitemap.xml" || $request_path === "/sitemap_index.xml") {
        status_header(200);
        header("Content-Type: application/xml; charset=UTF-8");
        echo upsellio_render_sitemap_xml();
        exit;
    }
}
add_action("parse_request", "upsellio_serve_technical_seo_files_early", 1);

// CRM is an application surface, not a public search landing page.
function upsellio_noindex_internal_seo_pages(): void
{
    if (is_page("crm-app") && !headers_sent()) {
        header("X-Robots-Tag: noindex, follow", true);
    }
}
add_action("template_redirect", "upsellio_noindex_internal_seo_pages", 0);

function upsellio_get_schema_url($value, $fallback = "/")
{
    $value = trim((string) $value);
    if ($value === "") {
        $value = (string) $fallback;
    }
    if (preg_match("#^https?://#i", $value)) {
        return esc_url_raw($value);
    }
    return home_url("/" . ltrim($value, "/"));
}

function upsellio_get_organization_schema_payload()
{
    $organization = function_exists("upsellio_get_organization_schema_config") ? upsellio_get_organization_schema_config() : [];
    $social_profiles = function_exists("upsellio_get_trust_seo_section") ? upsellio_get_trust_seo_section("social_profiles") : [];
    $same_as = [];
    foreach ((array) $social_profiles as $profile_url) {
        $profile_url = esc_url_raw((string) $profile_url);
        if ($profile_url !== "") {
            $same_as[] = $profile_url;
        }
    }

    $logo_url = trim((string) ($organization["logo_url"] ?? ""));
    if ($logo_url === "" && function_exists("upsellio_get_generated_logo_url")) {
        $logo_url = upsellio_get_generated_logo_url("png");
    }

    $payload = [
        "@context" => "https://schema.org",
        "@type" => "Organization",
        "@id" => home_url("/#organization"),
        "name" => trim((string) ($organization["name"] ?? "Upsellio")),
        "url" => upsellio_get_schema_url((string) ($organization["url"] ?? "/")),
        "description" => trim((string) ($organization["description"] ?? "")),
    ];

    $alternate_name = trim((string) ($organization["alternate_name"] ?? ""));
    if ($alternate_name !== "") {
        $payload["alternateName"] = $alternate_name;
    }
    if ($logo_url !== "") {
        $payload["logo"] = esc_url_raw($logo_url);
    }
    $email = trim((string) ($organization["email"] ?? ""));
    $telephone = trim((string) ($organization["telephone"] ?? ""));
    if ($email !== "") {
        $payload["email"] = $email;
    }
    if ($telephone !== "") {
        $payload["contactPoint"] = [
            "@type" => "ContactPoint",
            "telephone" => $telephone,
            "email" => $email,
            "contactType" => "customer support",
            "areaServed" => trim((string) ($organization["area_served"] ?? "PL")),
            "availableLanguage" => ["pl-PL"],
        ];
    }
    $founder_name = trim((string) ($organization["founder_name"] ?? ""));
    if ($founder_name !== "") {
        $payload["founder"] = [
            "@type" => "Person",
            "name" => $founder_name,
        ];
    }
    if (!empty($same_as)) {
        $payload["sameAs"] = array_values(array_unique($same_as));
    }

    return array_filter($payload, static function ($value) {
        return $value !== "" && $value !== [];
    });
}

function upsellio_print_organization_schema()
{
    if (is_admin()) {
        return;
    }
    echo '<script type="application/ld+json">' . wp_json_encode(upsellio_get_organization_schema_payload(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "</script>\n";
}
add_action("wp_head", "upsellio_print_organization_schema", 8);

function upsellio_render_faq_schema($faq_items)
{
    $entities = [];
    foreach ((array) $faq_items as $item) {
        if (!is_array($item)) {
            continue;
        }
        $question = trim(wp_strip_all_tags((string) ($item["question"] ?? "")));
        $answer = trim(wp_strip_all_tags((string) ($item["answer"] ?? "")));
        if ($question === "" || $answer === "") {
            continue;
        }
        $entities[] = [
            "@type" => "Question",
            "name" => $question,
            "acceptedAnswer" => [
                "@type" => "Answer",
                "text" => $answer,
            ],
        ];
    }
    if (empty($entities)) {
        return;
    }
    echo '<script type="application/ld+json">' . wp_json_encode([
        "@context" => "https://schema.org",
        "@type" => "FAQPage",
        "mainEntity" => $entities,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "</script>\n";
}

function upsellio_get_service_schema_payload($name, $description, $url, $service_type = "")
{
    $organization = upsellio_get_organization_schema_payload();
    $payload = [
        "@context" => "https://schema.org",
        "@type" => "Service",
        "name" => trim((string) $name),
        "description" => trim((string) $description),
        "url" => upsellio_get_schema_url($url),
        "serviceType" => trim((string) $service_type),
        "areaServed" => trim((string) ($organization["contactPoint"]["areaServed"] ?? "PL")),
        "priceRange" => "$$",
        "provider" => [
            "@type" => "Organization",
            "@id" => home_url("/#organization"),
            "name" => (string) ($organization["name"] ?? "Upsellio"),
            "url" => (string) ($organization["url"] ?? home_url("/")),
        ],
    ];
    return array_filter($payload, static function ($value) {
        return $value !== "" && $value !== [];
    });
}

function upsellio_render_service_schema($name, $description, $url, $service_type = "")
{
    echo '<script type="application/ld+json">' . wp_json_encode(upsellio_get_service_schema_payload($name, $description, $url, $service_type), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "</script>\n";
}

function upsellio_render_breadcrumb_schema($items)
{
    $list_items = [];
    $position = 1;
    foreach ((array) $items as $item) {
        if (!is_array($item)) {
            continue;
        }
        $name = trim((string) ($item["name"] ?? ""));
        $url = trim((string) ($item["url"] ?? ""));
        if ($name === "" || $url === "") {
            continue;
        }
        $list_items[] = [
            "@type" => "ListItem",
            "position" => $position,
            "name" => $name,
            "item" => upsellio_get_schema_url($url),
        ];
        $position++;
    }
    if (empty($list_items)) {
        return;
    }
    echo '<script type="application/ld+json">' . wp_json_encode([
        "@context" => "https://schema.org",
        "@type" => "BreadcrumbList",
        "itemListElement" => $list_items,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "</script>\n";
}

/**
 * JSON-LD BlogPosting / Article dla pojedynczego wpisu (E-E-A-T: autor, daty, wydawca).
 *
 * @return array<string, mixed>
 */
function upsellio_get_blogposting_schema_payload(int $post_id): array
{
    $post = get_post($post_id);
    if (!$post instanceof WP_Post || $post->post_type !== "post" || $post->post_status !== "publish") {
        return [];
    }

    $desc = trim((string) get_post_meta($post_id, "_upsellio_meta_description", true));
    if ($desc === "") {
        $raw_ex = trim((string) $post->post_excerpt);
        $desc = $raw_ex !== ""
            ? wp_strip_all_tags($raw_ex)
            : wp_trim_words(wp_strip_all_tags((string) $post->post_content), 55, "…");
    }

    $keywords = trim((string) get_post_meta($post_id, "_upsellio_query_cluster", true));
    if ($keywords === "") {
        $tags = get_the_tags($post_id);
        if (is_array($tags) && $tags !== []) {
            $keywords = implode(", ", array_map(static function ($t) {
                return $t instanceof WP_Term ? $t->name : "";
            }, $tags));
        }
    }

    $img = get_the_post_thumbnail_url($post_id, "large");
    $author_id = (int) $post->post_author;
    $author_name = get_the_author_meta("display_name", $author_id);
    if ($author_name === "") {
        $author_name = __("Autor", "upsellio");
    }

    $org = function_exists("upsellio_get_organization_schema_payload") ? upsellio_get_organization_schema_payload() : [];
    $publisher = [
        "@type" => "Organization",
        "@id" => home_url("/#organization"),
        "name" => (string) ($org["name"] ?? get_bloginfo("name")),
        "url" => (string) ($org["url"] ?? home_url("/")),
    ];
    if (!empty($org["logo"])) {
        $publisher["logo"] = [
            "@type" => "ImageObject",
            "url" => (string) $org["logo"],
        ];
    }

    $permalink = get_permalink($post_id);
    if (!is_string($permalink) || $permalink === "") {
        return [];
    }

    $published = get_post_time("c", true, $post_id);
    $modified = get_post_modified_time("c", true, $post_id);
    if (!is_string($published) || $published === "") {
        $published = gmdate("c", (int) strtotime((string) $post->post_date_gmt));
    }
    if (!is_string($modified) || $modified === "") {
        $modified = $published;
    }

    $payload = [
        "@context" => "https://schema.org",
        "@type" => "BlogPosting",
        "headline" => get_the_title($post_id),
        "description" => $desc,
        "datePublished" => $published,
        "dateModified" => $modified,
        "author" => [
            "@type" => "Person",
            "name" => $author_name,
            "url" => get_author_posts_url($author_id),
        ],
        "publisher" => $publisher,
        "mainEntityOfPage" => [
            "@type" => "WebPage",
            "@id" => $permalink . "#webpage",
        ],
        "url" => $permalink,
    ];

    if ($keywords !== "") {
        $payload["keywords"] = $keywords;
    }

    if (is_string($img) && $img !== "") {
        $payload["image"] = [$img];
    } else {
        $fallback_img = trim((string) get_post_meta($post_id, "_upsellio_featured_image_url", true));
        if ($fallback_img !== "") {
            $payload["image"] = [esc_url_raw($fallback_img)];
        }
    }

    return array_filter($payload, static function ($v) {
        return $v !== "" && $v !== [] && $v !== null;
    });
}

/**
 * FAQ z treści wpisu (sekcja po nagłówku FAQ / Często zadawane).
 *
 * @return list<array{question:string, answer:string}>
 */
function upsellio_extract_faq_from_content(string $content): array
{
    $content = trim($content);
    if ($content === "") {
        return [];
    }
    if (!preg_match('/<h[23][^>]*>(?:[^<]*(?:FAQ|Często zadawane|często zadawane)[^<]*)<\/h[23]>/iu', $content)) {
        return [];
    }
    $parts = preg_split('/<h[23][^>]*>(?:[^<]*(?:FAQ|Często zadawane|często zadawane)[^<]*)<\/h[23]>/iu', $content);
    if (!isset($parts[1]) || !is_string($parts[1])) {
        return [];
    }
    $faq_section = $parts[1];
    if (preg_match('/<h2[^>]*>/i', $faq_section, $m, PREG_OFFSET_CAPTURE)) {
        $faq_section = substr($faq_section, 0, (int) $m[0][1]);
    }
    $items = [];
    preg_match_all(
        '/<h3[^>]*>(.*?)<\/h3>\s*(?:<p[^>]*>(.*?)<\/p>|<div[^>]*>(.*?)<\/div>)/is',
        $faq_section,
        $matches,
        PREG_SET_ORDER
    );
    foreach ($matches as $match) {
        $question = trim(wp_strip_all_tags((string) ($match[1] ?? "")));
        $answer = trim(wp_strip_all_tags((string) (($match[2] ?? "") !== "" ? $match[2] : ($match[3] ?? ""))));
        if ($question !== "" && $answer !== "") {
            $items[] = ["question" => $question, "answer" => $answer];
            if (count($items) >= 10) {
                break;
            }
        }
    }

    return $items;
}

/**
 * BlogPosting + FAQPage + BreadcrumbList dla pojedynczego wpisu.
 */
function upsellio_print_blog_post_schema(): void
{
    if (is_admin()) {
        return;
    }
    if (!apply_filters("upsellio_output_blogposting_jsonld", true)) {
        return;
    }
    if (!is_singular("post")) {
        return;
    }

    $post_id = (int) get_queried_object_id();
    if ($post_id <= 0) {
        return;
    }

    $payload = upsellio_get_blogposting_schema_payload($post_id);
    if ($payload === []) {
        return;
    }

    $content_raw = (string) get_post_field("post_content", $post_id);
    $faq_items = upsellio_extract_faq_from_content($content_raw);
    if ($faq_items !== []) {
        $entities = [];
        foreach ($faq_items as $item) {
            $entities[] = [
                "@type" => "Question",
                "name" => (string) ($item["question"] ?? ""),
                "acceptedAnswer" => [
                    "@type" => "Answer",
                    "text" => (string) ($item["answer"] ?? ""),
                ],
            ];
        }
        echo '<script type="application/ld+json">' . wp_json_encode([
            "@context" => "https://schema.org",
            "@type" => "FAQPage",
            "mainEntity" => $entities,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "</script>\n";
    }

    echo '<script type="application/ld+json">' . wp_json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "</script>\n";

    $title = get_the_title($post_id);
    $url = get_permalink($post_id);
    if (!is_string($url) || $url === "") {
        return;
    }
    $blog_archive = get_post_type_archive_link("post");
    $blog_archive = is_string($blog_archive) ? $blog_archive : home_url("/");
    $crumbs = [
        ["name" => __("Strona główna", "upsellio"), "url" => home_url("/")],
        ["name" => __("Blog", "upsellio"), "url" => $blog_archive],
    ];
    $categories = get_the_category($post_id);
    if (is_array($categories) && isset($categories[0]) && $categories[0] instanceof WP_Term) {
        $cat = $categories[0];
        $link = get_category_link((int) $cat->term_id);
        if (!is_wp_error($link) && is_string($link) && $link !== "") {
            $crumbs[] = ["name" => (string) $cat->name, "url" => $link];
        }
    }
    $crumbs[] = ["name" => $title, "url" => $url];
    upsellio_render_breadcrumb_schema($crumbs);
}

add_action("wp_head", "upsellio_print_blog_post_schema", 9);

/**
 * BreadcrumbList na stronie szablonu Blog (archiwum bloga jako strona).
 */
function upsellio_print_blog_page_breadcrumb_schema(): void
{
    if (is_admin() || !is_page()) {
        return;
    }
    $tid = (int) get_queried_object_id();
    if ($tid <= 0) {
        return;
    }
    $tpl = get_page_template_slug($tid);
    if ($tpl !== "page-blog.php") {
        return;
    }
    $permalink = get_permalink($tid);
    if (!is_string($permalink) || $permalink === "") {
        return;
    }
    upsellio_render_breadcrumb_schema([
        ["name" => __("Strona główna", "upsellio"), "url" => home_url("/")],
        ["name" => __("Blog", "upsellio"), "url" => $permalink],
    ]);
}

add_action("wp_head", "upsellio_print_blog_page_breadcrumb_schema", 9);

/**
 * Canonical gdy Rank Math / Yoast nie dodają znacznika.
 */
function upsellio_canonical_fallback(): void
{
    if (is_admin()) {
        return;
    }
    if (defined("WPSEO_VERSION") || defined("RANK_MATH_VERSION")) {
        return;
    }

    $canonical = "";
    if (is_singular()) {
        $canonical = (string) get_permalink();
    } elseif (is_category() || is_tag() || is_tax()) {
        $term_link = get_term_link(get_queried_object());
        $canonical = !is_wp_error($term_link) ? (string) $term_link : "";
    } elseif (is_home() && !is_front_page()) {
        $canonical = (string) get_post_type_archive_link("post");
    } elseif (is_front_page()) {
        $canonical = home_url("/");
    }

    $canonical = trim($canonical);
    if ($canonical !== "") {
        echo '<link rel="canonical" href="' . esc_url($canonical) . "\" />\n";
    }
}

add_action("wp_head", "upsellio_canonical_fallback", 1);


/**
 * Public editorial typography: replace the long em dash in reader-facing copy.
 * Keep the stored originals, URL attributes, scripts, CSS and code samples intact.
 */
function upsellio_public_copy_short_dash(string $text): string
{
    return str_replace("—", "-", $text);
}

function upsellio_public_copy_normalize_html(string $html): string
{
    if (!class_exists("WP_HTML_Tag_Processor") ||
        !method_exists("WP_HTML_Tag_Processor", "set_modifiable_text")) {
        return $html;
    }
    // WordPress 6.7+ decodes HTML text entities and updates only selected tokens.
    $processor = new WP_HTML_Tag_Processor($html);
    $protected = ["PRE", "CODE", "KBD", "SAMP", "SVG", "MATH", "TEMPLATE", "SCRIPT", "STYLE", "TEXTAREA"];
    $stack = [];
    while ($processor->next_token()) {
        $token = $processor->get_token_name();
        if (in_array($token, $protected, true)) {
            // SCRIPT, STYLE and TEXTAREA are atomic tokens in the HTML API.
            if (in_array($token, ["SCRIPT", "STYLE", "TEXTAREA"], true)) {
                continue;
            }
            if ($processor->is_tag_closer()) {
                if (end($stack) === $token) {
                    array_pop($stack);
                }
            } else {
                $stack[] = $token;
            }
            continue;
        }
        if ($stack !== []) {
            continue;
        }
        if ($token === "#text" || $token === "TITLE") {
            $text = $processor->get_modifiable_text();
            $updated = upsellio_public_copy_short_dash($text);
            if ($updated !== $text) {
                $processor->set_modifiable_text($updated);
            }
            continue;
        }
        if ($processor->get_token_type() !== "#tag" || $processor->is_tag_closer()) {
            continue;
        }
        $attributes = ["title", "alt", "aria-label", "placeholder"];
        if ($token === "META") {
            $key = strtolower((string) ($processor->get_attribute("name") ?? $processor->get_attribute("property") ?? ""));
            if (in_array($key, ["description", "og:title", "og:description", "twitter:title", "twitter:description"], true)) {
                $attributes[] = "content";
            }
        }
        foreach ($attributes as $attribute) {
            $text = $processor->get_attribute($attribute);
            if (!is_string($text)) {
                continue;
            }
            $updated = upsellio_public_copy_short_dash($text);
            if ($updated !== $text) {
                $processor->set_attribute($attribute, $updated);
            }
        }
    }
    return $processor->get_updated_html();
}

/**
 * The production v3 views can render their own navigation and pricing markup.
 * Enhance only the public homepage pricing link; leave service-local pricing,
 * form handlers, CRM and tracking listeners intact.
 */
function upsellio_public_pricing_navigation_js(): string
{
    return <<<'UPSELLIO_PRICING_JS'
(function () {
    function initPricing() {
        const home = new URL("/", location.origin);
        home.hash = "cennik";
        const isHome = location.pathname === home.pathname;
        const clean = text => text.replace(/\s+/g, " ").trim();
        const heading = isHome ? Array.from(document.querySelectorAll("h2")).find(
            h => clean(h.textContent) === "Znasz cenę, zanim zadzwonisz"
        ) : null;
        const section = heading && (heading.closest("section") || heading);
        let target = null;
        if (section) {
            const existing = document.getElementById("cennik");
            if (existing && (section.contains(existing) || existing.contains(heading))) {
                target = existing;
            } else {
                target = section;
                if (!existing) {
                    if (!section.id) section.id = "cennik";
                    else if (!heading.id) heading.id = "cennik";
                    else {
                        const anchor = document.createElement("span");
                        anchor.id = "cennik";
                        anchor.setAttribute("aria-hidden", "true");
                        heading.before(anchor);
                    }
                }
            }
        }
        const links = Array.from(document.querySelectorAll("header a[href],nav a[href],footer a[href]"));
        links.forEach(link => {
            if (clean(link.textContent).replace(/\s*→$/, "") !== "Cennik") return;
            let url;
            try { url = new URL(link.getAttribute("href"), location.href); } catch (_) { return; }
            if (url.origin !== home.origin) return;
            const root = url.pathname === home.pathname;
            const localHash = url.pathname === location.pathname && url.hash === "#cennik";
            if (!root && !localHash) return;
            if (url.hash && url.hash !== "#cennik") return;
            link.href = home.href;
            link.dataset.upsellioHomePricing = "1";
            link.addEventListener("click", event => {
                if (event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
                event.preventDefault();
                event.stopImmediatePropagation();
                if (isHome && target) {
                    if (location.hash !== "#cennik") location.hash = "cennik";
                    else scrollPricing();
                } else location.assign(home.href);
            }, true);
        });
        if (!target) return;
        function scrollPricing() {
            if (location.hash !== "#cennik") return;
            let offset = 16;
            document.querySelectorAll("header, #wpadminbar").forEach(header => {
                const style = getComputedStyle(header);
                const rect = header.getBoundingClientRect();
                if (rect.height > 0 && rect.height < innerHeight / 2 &&
                    (style.position === "sticky" || style.position === "fixed")) {
                    offset = Math.max(offset, rect.height + Math.max(0, parseFloat(style.top) || 0) + 16);
                }
            });
            const previous = parseFloat(getComputedStyle(target).scrollMarginTop) || 0;
            target.style.scrollMarginTop = Math.max(previous, offset) + "px";
            target.scrollIntoView({block:"start",behavior:"auto"});
        }
        if (location.hash === "#cennik") requestAnimationFrame(scrollPricing);
        window.addEventListener("hashchange", scrollPricing);
        document.addEventListener("click", event => {
            const link = event.target.closest && event.target.closest("a[data-upsellio-home-pricing]");
            if (link && event.button === 0 && !event.ctrlKey && !event.metaKey && !event.shiftKey && !event.altKey) {
                requestAnimationFrame(scrollPricing);
            }
        });
    }
    if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", initPricing, {once:true});
    else initPricing();
})();
UPSELLIO_PRICING_JS;
}

function upsellio_public_pricing_navigation_html(string $html): string
{
    if (stripos($html, "</body>") === false || strpos($html, 'id="upsellio-pricing-navigation"') !== false) {
        return $html;
    }
    $pos = strripos($html, "</body>");
    $forms = "";
    if (function_exists("upsellio_web_microform_script") && strpos($html, 'id="upsellio-web-forms"') === false) {
        $forms = '<style id="upsellio-web-form-css">.ups-web-extra{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px 12px;width:100%;max-width:100%;min-width:0;box-sizing:border-box;flex-basis:100%;margin:12px 0;padding:16px;border:1px solid #dfe3e0;border-radius:20px;background:#fff;color:#151a17;text-align:left;font:inherit}.ups-web-extra[hidden],.ups-web-message[hidden]{display:none!important}.ups-web-label{display:flex;flex-direction:column;gap:6px;min-width:0;font-size:14px;font-weight:600}.ups-web-label input{width:100%;min-width:0;box-sizing:border-box;min-height:48px;padding:12px 14px;border:1px solid #dfe3e0;border-radius:12px;background:#fff;color:#151a17;font:inherit;font-weight:400}.ups-web-label input:focus{outline:2px solid #06745f;outline-offset:1px}.ups-web-consent,.ups-web-message{grid-column:1/-1;font-size:13px;line-height:1.5}.ups-web-consent{display:flex;align-items:flex-start;gap:8px}.ups-web-consent input{flex:0 0 auto;margin-top:3px;accent-color:#06745f}.ups-web-consent a{color:#06745f;text-decoration:underline}.ups-web-message{margin:0;color:#06745f;font-weight:600}.ups-web-message[data-error="1"]{color:#b42318}.ups-web-trap{position:absolute!important;left:-10000px!important;width:1px!important;height:1px!important;opacity:0!important;pointer-events:none!important}@media(max-width:600px){.ups-web-extra{grid-template-columns:1fr;padding:12px}}</style>'
            . '<script id="upsellio-web-forms">' . upsellio_web_microform_script() . '</script>';
    }
    return substr($html, 0, $pos)
        . '<script id="upsellio-pricing-navigation">' . upsellio_public_pricing_navigation_js() . '</script>'
        . $forms . substr($html, $pos);
}

function upsellio_public_copy_output(string $html, int $phase): string
{
    // Do not touch partial output, non-HTML responses or downloads.
    if (($phase & PHP_OUTPUT_HANDLER_FINAL) === 0 || stripos($html, "<html") === false) {
        return $html;
    }
    foreach (headers_list() as $header) {
        if (stripos($header, "Content-Disposition:") === 0 ||
            (stripos($header, "Content-Type:") === 0 && stripos($header, "text/html") === false)) {
            return $html;
        }
    }
    $path = (string) parse_url((string) ($_SERVER["REQUEST_URI"] ?? "/"), PHP_URL_PATH);
    $html = upsellio_public_head_cleanup($html, $path);
    $html = upsellio_public_pricing_navigation_html(upsellio_public_copy_normalize_html($html));
    return upsellio_navigation_contact_layout($html, $path);
}

function upsellio_public_copy_template($template)
{
    if (strtoupper((string) ($_SERVER["REQUEST_METHOD"] ?? "GET")) !== "GET" ||
        is_admin() || wp_doing_ajax() || wp_doing_cron() || is_feed() || is_preview() ||
        (defined("REST_REQUEST") && REST_REQUEST) || is_page("crm-app")) {
        return $template;
    }
    if (is_singular()) {
        $post = get_queried_object();
        if (!($post instanceof WP_Post) || $post->post_status !== "publish" || $post->post_password !== "" ||
            !in_array($post->post_type, ["page", "post", "miasto", "definicja", "portfolio", "marketing_portfolio", "lead_magnet"], true)) {
            return $template;
        }
    } elseif (!(is_front_page() || is_home() || is_archive() || is_search() || is_404())) {
        return $template;
    }
    ob_start("upsellio_public_copy_output");
    return $template;
}
add_filter("template_include", "upsellio_public_copy_template", PHP_INT_MAX);


/**
 * Public editorial UI, separate from pending shared mobile/contact assets.
 * This module already scopes public HTML normalization; the same public-only
 * boundary keeps these styles and progressive enhancements out of CRM/offers.
 */
function upsellio_public_editorial_assets()
{
    if (is_admin() || wp_doing_ajax() || wp_doing_cron() || is_feed() || is_preview() ||
        (defined("REST_REQUEST") && REST_REQUEST) || is_page("crm-app")) {
        return;
    }
    if (is_singular()) {
        $post = get_queried_object();
        if (!($post instanceof WP_Post) || $post->post_status !== "publish" || $post->post_password !== "" ||
            !in_array($post->post_type, ["page", "post", "miasto", "definicja", "portfolio", "marketing_portfolio", "lead_magnet"], true)) {
            return;
        }
    } elseif (!(is_front_page() || is_home() || is_archive() || is_search() || is_404())) {
        return;
    }
    $path = get_template_directory() . "/style.css";
    if (is_readable($path)) {
        wp_enqueue_style("upsellio-public-editorial", get_template_directory_uri() . "/style.css",
            ["upsellio-main"], (string) filemtime($path));
    }
    if (wp_script_is("upsellio-ui", "enqueued")) {
        wp_add_inline_script("upsellio-ui", <<<'UPSELLIO_EDITORIAL_JS'
// Editorial tables and FAQs: progressively enhance public content; never touch CRM.
// Native tables, headings and answers remain readable if JavaScript is unavailable.
(function () {
  function initEditorial() {
    const roots = ".sp-prose,.definition-prose,.city-prose,.pp-wrap,.pf-content,.mc-block-body,.lms-content";
    document.querySelectorAll(roots).forEach(root => {
      root.querySelectorAll("table").forEach(table => {
        if (table.closest(".city-table-card,.city-table-scroll,.up-editorial-table") || table.closest("table table")) return;
        const wrapper = document.createElement("div");
        wrapper.className = "up-editorial-table";
        const scroll = document.createElement("div");
        scroll.className = "up-editorial-scroll";
        scroll.setAttribute("role","region");
        scroll.setAttribute("aria-label",table.caption?.textContent.trim() || "Tabela danych");
        const count = Math.max(1,...Array.from(table.rows,row => Array.from(row.cells).reduce((n,cell) => n + cell.colSpan,0)));
        const min = count <= 2 ? 340 : count === 3 ? 510 : Math.max(620,count * 135);
        wrapper.style.setProperty("--up-table-min",min + "px");
        const hint = document.createElement("p");
        hint.className = "up-table-hint";
        hint.textContent = "Przesuń tabelę w bok, aby zobaczyć wszystkie kolumny.";
        hint.hidden = true;
        table.before(wrapper);
        wrapper.append(scroll,hint);
        scroll.append(table);
        function update() {
          const overflow = scroll.scrollWidth > scroll.clientWidth + 2;
          scroll.tabIndex = overflow ? 0 : -1;
          hint.hidden = !overflow;
        }
        update();
        if ("ResizeObserver" in window) new ResizeObserver(update).observe(scroll);
        else window.addEventListener("resize",update,{passive:true});
      });
      // Convert simple FAQ heading/answer pairs only; preserve other sections,
      // forms, existing links/IDs, native heading structure and structured data.
      let inFaq = false;
      Array.from(root.children).forEach(node => {
        if (node.matches("h2")) {
          inFaq = /(?:\bFAQ\b|najczęściej zadawane pytania|często zadawane pytania|częste pytania|najczęstsze pytania|^pytania (?:o|i odpowiedzi))/i.test(node.textContent.trim());
          return;
        }
        if (!inFaq || !node.matches("h3,h4") || node.closest("details")) return;
        const answers = [];
        for (let sibling = node.nextElementSibling; sibling && sibling.matches("p,ul,ol"); sibling = sibling.nextElementSibling) {
          if (sibling.querySelector("form,input,button,iframe")) break;
          answers.push(sibling);
        }
        if (!answers.length) return;
        const disclosure = document.createElement("details");
        disclosure.className = "up-faq-disclosure";
        const summary = document.createElement("summary");
        const answer = document.createElement("div");
        answer.className = "up-faq-answer";
        node.before(disclosure);
        disclosure.append(summary,answer);
        summary.append(node);
        answers.forEach(p => answer.append(p));
      });
    });
    // Match explicit FAQ components on public service, industry and audit pages.
    document.querySelectorAll("details").forEach(d => {
      if (d.matches(".up-faq-disclosure,.up-extra-content,.up-mobile-toc") || d.closest("footer,header,form,#wpadminbar,.crm-app")) return;
      const explicit = Array.from(d.classList).some(c => /(?:^|-)faq(?:-|$)/i.test(c));
      const parent = d.closest('#faq,[class*="faq-list"],[class*="faq-grid"],.lms-faq,.lpc-faq,.am-faq');
      if (explicit || parent || d.matches('.mc-block-body > details[style*="border:1px solid #e2e8f0"]')) d.classList.add("up-faq-disclosure");
    });
    function revealFaq(hash) {
      if (!hash || hash.length < 2) return;
      let id; try { id = decodeURIComponent(hash.slice(1)); } catch (_) { return; }
      const node = document.getElementById(id);
      const disclosure = node?.closest("details.up-faq-disclosure");
      if (disclosure && !disclosure.open) {
        disclosure.open = true;
        requestAnimationFrame(() => node.scrollIntoView({block:"start",behavior:"instant"}));
      }
    }
    revealFaq(location.hash);
    window.addEventListener("hashchange",() => revealFaq(location.hash));
    document.addEventListener("click",e => {
      const a = e.target.closest?.('a[href^="#"]');
      if (a && !e.defaultPrevented && e.button === 0) revealFaq(a.hash);
    },true);
  }
  if (document.readyState === "loading") document.addEventListener("DOMContentLoaded",initEditorial,{once:true});
  else initEditorial();
})();
UPSELLIO_EDITORIAL_JS
        , "after");
    }
}
add_action("wp_enqueue_scripts", "upsellio_public_editorial_assets", 100);


/**
 * The legacy root 404/template guard marks the marketing homepage is_home=true.
 * Restore the actual static page context after each guard, before v3 selects
 * its template and before SEO plugins derive the canonical and social metadata.
 * Do not change the blog index, search, feeds, REST or other routed requests.
 */
function upsellio_restore_static_front_context($query): void
{
    if (!($query instanceof WP_Query) || !$query->is_main_query()
        || !function_exists("upsellio_is_homepage_request")
        || !upsellio_is_homepage_request()
        || get_option("show_on_front") !== "page") {
        return;
    }
    $front_id = (int) get_option("page_on_front");
    $front = $front_id > 0 ? get_post($front_id) : null;
    if (!($front instanceof WP_Post) || $front->post_type !== "page"
        || $front->post_status !== "publish") {
        return;
    }
    $query->is_home = false;
    $query->is_page = true;
    $query->is_singular = true;
    $query->is_posts_page = false;
    $query->is_404 = false;
    $query->queried_object = $front;
    $query->queried_object_id = $front_id;
    $query->set("page_id", $front_id);
    // Correct only the unexpected legacy posts query; preserve normal page data.
    if (!$query->post instanceof WP_Post || (int) $query->post->ID !== $front_id) {
        $query->posts = [$front];
        $query->post = $front;
        $query->post_count = 1;
        $query->found_posts = 1;
        $query->max_num_pages = 1;
        $query->current_post = -1;
        $GLOBALS["post"] = $front;
    }
}
add_filter("pre_handle_404", static function ($preempt, $query) {
    upsellio_restore_static_front_context($query);
    return $preempt;
}, 2, 2);
add_filter("template_include", static function ($template) {
    global $wp_query;
    upsellio_restore_static_front_context($wp_query);
    return $template;
}, 2);

add_filter("rank_math/frontend/canonical", static function ($canonical) {
    return function_exists("upsellio_is_homepage_request")
        && upsellio_is_homepage_request() && is_front_page()
        ? home_url("/") : $canonical;
}, 99);

/** Use existing public copy only where Rank Math has no description. */
function upsellio_public_meta_excerpt($description)
{
    if (!empty($description) || is_admin() || is_search() || is_404() || is_paged() ||
        !is_singular() || post_password_required()) {
        return $description;
    }
    $by_path = [
        "/" => "Prowadzę kampanie Google Ads i reklamy na Facebooku i Instagramie oraz robię strony i sklepy dla małych firm.",
        "/marketing-google-ads/" => "Kampanie Google Ads i reklamy produktowe dla sklepów i lokalnych firm. Budżet idzie na frazy, po których ludzie kupują - 1 500 zł miesięcznie, 0% prowizji.",
        "/marketing-meta-ads/" => "Reklamy na Facebooku i Instagramie dla marek z produktem, który trzeba zobaczyć, żeby go chcieć. Kreacje, odbiorcy i remarketing - 1 500 zł miesięcznie, 0% prowizji.",
        "/tworzenie-stron-internetowych/" => "Projektuję strony i sklepy na WordPressie pod jeden cel: telefon, zapytanie albo zamówienie. Teksty, wersja na telefon i pomiar w cenie.",
        "/audyt-google-ads/" => "30 minut. Patrzymy razem na Twoje konto, wskazuję 3 najważniejsze błędy i mówię wprost - które naprawisz sam, a które warto oddać.",
        "/polityka-prywatnosci/" => "W sprawach związanych z ochroną danych osobowych może Pani/Pan kontaktować się bezpośrednio z Administratorem pod wskazanym adresem e-mail.",
    ];
    $path = parse_url((string) get_permalink(get_queried_object_id()), PHP_URL_PATH);
    return $by_path[$path] ?? $description;
}
add_filter("rank_math/frontend/description", "upsellio_public_meta_excerpt", 99);
add_filter("rank_math/opengraph/facebook/og_description", "upsellio_public_meta_excerpt", 99);
add_filter("rank_math/opengraph/twitter/twitter_description", "upsellio_public_meta_excerpt", 99);

function upsellio_public_social_title($title)
{
    if (is_front_page() && !is_paged() && preg_match('/^Strona g[lł][oó]wna\s*[-–|]/iu', (string) $title)) {
        return "Marketing B2B, Google Ads i Meta Ads | Upsellio";
    }
    return $title;
}
add_filter("rank_math/opengraph/facebook/og_title", "upsellio_public_social_title", 99);
add_filter("rank_math/opengraph/twitter/twitter_title", "upsellio_public_social_title", 99);

/** Deterministic handling of legacy archive tags. Never rewrite scripts or body copy. */
function upsellio_public_head_cleanup(string $html, string $path): string
{
    if (!preg_match('~<head\b[^>]*>~i', $html, $opening, PREG_OFFSET_CAPTURE)) {
        return $html;
    }
    $start = $opening[0][1];
    $end = stripos($html, "</head>");
    if ($start === false || $end === false || $end <= $start) {
        return $html;
    }
    $head = substr($html, $start, $end - $start);
    $canonical = [];
    $described = false;
    $archives = ["/miasta/", "/portfolio/", "/portfolio-marketingowe/", "/lead-magnety/"];
    $clean = preg_replace_callback(
        '~<!--.*?-->|<(script|style|noscript)\b[^>]*>.*?</\1\s*>|<(?:meta|link)\b[^>]*>~is',
        static function ($match) use (&$canonical, &$described, $path, $archives) {
            $tag = $match[0];
            if (stripos($tag, "<link") === 0) {
                if (preg_match('~\srel=["\']canonical["\']~i', $tag) &&
                    preg_match('~\shref=["\']([^"\']+)["\']~i', $tag, $href)) {
                    if (isset($canonical[$href[1]])) {
                        return "";
                    }
                    $canonical[$href[1]] = true;
                }
                if (strpos($tag, "fonts.googleapis.com/css") !== false &&
                    preg_match('~\srel=["\']stylesheet["\']~i', $tag) && stripos($tag, "onload=") === false &&
                    !preg_match('~\smedia=["\'](?!all["\'])~i', $tag)) {
                    $link = preg_replace('~\smedia=["\']all["\']~i', '', $tag);
                    return preg_replace('~\s*/?>$~', ' media="print" onload="this.media=\'all\';this.onload=null">', $link)
                        . "<noscript>" . $tag . "</noscript>";
                }
            }
            if (stripos($tag, "<meta") === 0 && in_array($path, $archives, true) &&
                preg_match('~\sname=["\']description["\']~i', $tag)) {
                if ($described) {
                    return "";
                }
                $described = true;
                if ($path === "/miasta/" && strpos($tag, "Miasta Archive") !== false) {
                    $page = get_page_by_path("miasta");
                    $saved = $page ? trim((string) get_post_meta($page->ID, "rank_math_description", true)) : "";
                    if ($saved !== "") {
                        return '<meta name="description" content="' . esc_attr($saved) . '">';
                    }
                }
            }
            return $tag;
        }, $head
    );
    if (!is_string($clean)) {
        return $html;
    }
    if (strpos($clean, "fonts.googleapis.com/css") !== false && strpos($clean, "ups-font-connect") === false) {
        $clean = substr_replace($clean, '<link id="ups-font-connect" rel="preconnect" href="https://consent.cookiebot.com"><link rel="preconnect" href="https://fonts.googleapis.com">'
            . '<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>', strlen($opening[0][0]), 0);
    }
    return substr($html, 0, $start) . $clean . substr($html, $end);
}

/** The original and all sizes of attachment 563 are missing. Preserve its alt and dimensions. */
add_filter("wp_get_attachment_image_attributes", static function ($attrs, $attachment) {
    if ((int) $attachment->ID !== 563 || is_admin() ||
        strpos((string) ($attrs["src"] ?? ""), "ChatGPT-Image-27-kwi-2026-12_30_02") === false ||
        is_file((string) get_attached_file(563))) {
        return $attrs;
    }
    $chart = '<svg xmlns="http://www.w3.org/2000/svg" width="1024" height="683" viewBox="0 0 1024 683">'
        . '<rect width="1024" height="683" fill="#d4f4e9"/><rect x="95" y="74" width="834" height="535" rx="26" fill="#fff"/>'
        . '<path d="M140 140h170m-170 42h85" stroke="#173f39" stroke-width="16" stroke-linecap="round"/>'
        . '<path d="M140 535H885M140 415H885M140 295H885" stroke="#e1e9e6" stroke-width="4"/>'
        . '<path d="M157 537V460h68v77m46 0V380h68v157m46 0V420h68v117m46 0V338h68v199m46 0V293h68v244m46 0V323h68v214" fill="#8adeca"/>'
        . '<path d="M152 402l133-106 111 33 154-123 112 39 164-102" fill="none" stroke="#006858" stroke-width="14" stroke-linecap="round" stroke-linejoin="round"/></svg>';
    $attrs["src"] = "data:image/svg+xml;base64," . base64_encode($chart);
    unset($attrs["srcset"], $attrs["sizes"]);
    return $attrs;
}, 99, 2);

function upsellio_public_accessibility_styles()
{
    if (is_admin() || is_feed() || is_page("crm-app")) {
        return;
    }
    echo <<<'UPS_PUBLIC_A11Y'
<style id="ups-public-contrast">
.sc-host #formularz > div > div > span,
.sc-host .gc-pane [style*="color: rgb(127, 134, 129)"],
.sc-host .gc-pane [style*="color:#7f8681" i],
.sc-host .gc-pane [style*="color: #7f8681" i]{color:#535e58!important}
.sc-host .ups-real-caption > span{color:#00231e!important;opacity:1!important}
.op-metric-card .op-metric-card-status,.op-metric-card .op-kpi-change.up{color:#116234!important}
.sc-host .wt2-cfg > div > div > span,.sc-host .wt2-src-h > span,
.sc-host span[style*="color: rgb(127, 134, 129)"]{color:#515c56!important}
.sc-host .hide-s > a.float > span > strong[style*="255, 159, 177"]{color:#a52a50!important}
.sc-host .hide-s > a.float > span > strong[style*="#ff9fb1" i]{color:#a52a50!important}
.sc-host li:is(.wr0,.wr1,.wr2,.wr3,.wr4,.wr5){opacity:1!important}
.sc-host li[class^="wr"] span:is(.wb0,.wb1,.wb2,.wb3,.wb4,.wb5){color:#004c3e!important}
.sc-host .rc,.sc-host li[class^="wr"] span:is([class^="wp"],[class^="wb"]){animation-timing-function:steps(1,end)!important}
@media(prefers-reduced-motion:reduce){
.sc-host .ping,.sc-host .float,.sc-host .float2{animation:none!important}
}
</style>
UPS_PUBLIC_A11Y;
}
add_action("wp_head", "upsellio_public_accessibility_styles", 105);

/** Use a neutral placeholder only for missing local April portfolio PNGs. */
function upsellio_project_image_src(string $url): string
{
    $uploads = wp_get_upload_dir();
    $prefix = trailingslashit($uploads["baseurl"]) . "2026/04/";
    $file = substr($url, strlen($prefix));
    if (strpos($url, $prefix) !== 0 || !preg_match('/^[a-z0-9_-]+\.png$/iD', $file) ||
        is_file(trailingslashit($uploads["basedir"]) . "2026/04/" . $file)) {
        return esc_url($url);
    }
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="960" height="620" viewBox="0 0 960 620">'
        . '<rect width="960" height="620" fill="#dcf5ee"/><rect x="110" y="76" width="740" height="468" rx="26" fill="#fff"/>'
        . '<path d="M110 148h740" stroke="#dcf5ee" stroke-width="5"/><path d="M158 113h2m28 0h2m28 0h2" stroke="#107565" stroke-width="14" stroke-linecap="round"/>'
        . '<rect x="158" y="196" width="294" height="295" rx="14" fill="#a2e8d6"/><path d="M510 235h233m-233 60h270m-270 44h210" stroke="#28594f" stroke-width="20" stroke-linecap="round"/>'
        . '<rect x="500" y="405" width="158" height="54" rx="27" fill="#007562"/></svg>';
    return "data:image/svg+xml;base64," . base64_encode($svg);
}

/** Limit shared V3 contact fixes to top-level menu and footer destinations. */
function upsellio_navigation_contact_layout(string $html, string $path): string
{
    $routes = ["/kontakt/", "/", "/marketing-google-ads/", "/marketing-meta-ads/",
        "/tworzenie-stron-internetowych/", "/realizacje/", "/blog/", "/miasta/",
        "/definicje/", "/polityka-prywatnosci/"];
    $head = stripos($html, "</head>");
    $body = strripos($html, "</body>");
    if (!in_array(rtrim($path, "/") . "/", $routes, true) ||
        $head === false || $body === false || $head >= $body ||
        strpos($html, 'id="ups-nav-layout"') !== false) {
        return $html;
    }
    $contact = rtrim($path, "/") === "/kontakt";
    // Match the static snapshot and the embedded template. Runtime rebuilds are handled below.
    if ($contact) {
        $html = str_replace(["[godziny - uzupełnij]", "[godziny – uzupełnij]"], "8:00–16:00", $html);
        $head = stripos($html, "</head>");
        $body = strripos($html, "</body>");
    }
    $style = <<<'UPS_NAV_CSS'
<style id="ups-nav-layout">
.sc-host .hero :is(h1,p,#formularz,.card){animation:none!important;opacity:1!important}
.sc-host .wtchip{background:#194183!important;color:#fff!important;opacity:1!important;transition:none!important}
#formularz :is(input,textarea,select,button),.ups-web-extra input{scroll-margin-block:96px}
#formularz :is(h2,h3)[tabindex="-1"]:focus{outline-offset:4px}
@media(max-width:840px){
.sc-host .hero:has(:is(#formularz,.u3-search)){grid-template-columns:minmax(0,1fr)!important;box-sizing:border-box;width:100%;padding-inline:clamp(14px,4vw,24px)!important;gap:28px!important}
.sc-host .hero:has(:is(#formularz,.u3-search)) :is(div,.card,form,select,input,textarea,button){min-width:0;max-width:100%;box-sizing:border-box;overflow-wrap:anywhere}
.sc-host .hero:has(#formularz) h1{font-size:clamp(29px,8.5vw,48px)!important;overflow-wrap:anywhere}
#formularz :is(input:not([type=checkbox]),textarea,select),.sc-host .u3-search input,.sc-host input[id^=cap-],.ups-web-extra input:not([type=checkbox]){font-size:16px!important}
#formularz :is(button,select){min-height:44px;white-space:normal!important}
#formularz .vis3 div:has(>button+button){flex-wrap:wrap}
.sc-host .m-bar{bottom:calc(12px + env(safe-area-inset-bottom))!important}
body:has(.m-bar) {padding-bottom:calc(84px + env(safe-area-inset-bottom))}
body:has(:is(input,textarea,select):focus) .m-bar{visibility:hidden!important}
.ups-web-extra{flex-basis:auto!important;overflow-wrap:anywhere}
}
@media(max-width:520px){
#formularz{padding:16px!important}
#formularz .vis3 [style*="repeat(2"]{grid-template-columns:minmax(0,1fr)!important}
#formularz .vis3 [style*="repeat(2"]>*{grid-column:auto!important}
#formularz .vis3 [style*="repeat(4"]{grid-template-columns:repeat(2,minmax(0,1fr))!important}
#formularz .vis3 div:has(>button+button)[style*="flex"]>button{flex:1 1 auto!important}
}
@media(max-width:840px){
.sc-host:has(.u3-search) :is(div,section,article,.card,form,input,button){min-width:0!important;box-sizing:border-box;overflow-wrap:anywhere}
.sc-host:has(.u3-search) [style*="grid-template-columns: repeat(auto-fit"],.sc-host:has(.u3-search) [style*="grid-template-columns:repeat(auto-fit"]{grid-template-columns:minmax(0,1fr)!important}
.sc-host .dots-bg:has(>div>.tlink){padding-inline:16px!important}
.sc-host .dots-bg>div:has(>.tlink){min-width:0!important;width:100%;max-width:100%}
.sc-host :is(.lnk3,.b3),.sc-host div:has(>input[id^=cap-])>button{max-width:100%;min-width:0!important;box-sizing:border-box;white-space:normal!important;overflow-wrap:anywhere}
.sc-host div:has(>input[id^=cap-]){border-radius:24px!important;height:auto!important;max-height:none!important}
.sc-host div:has(>input[id^=cap-])>:is(button,input[id^=cap-]){flex:1 1 100%!important;width:100%}
.sc-host .ups-real-track{transform:scale(.85)!important;transform-origin:center}
.sc-host .ups-web-extra{grid-template-columns:minmax(0,1fr);color:#151a17}
}
@media(max-width:767px){
html body #ups-v3-directory-promo,html body #dc-root #ups-v3-directory-promo{display:none!important}
html:has(#ups-nav-layout) body:has(#ups-nav-contact) h1{font-size:clamp(1.75rem,8vw,2.25rem)!important;line-height:1.09!important;letter-spacing:-.03em!important;overflow-wrap:anywhere}
html:has(#ups-nav-layout) body:has(#ups-nav-contact) h2{font-size:clamp(1.45rem,6.6vw,1.875rem)!important;line-height:1.16!important;overflow-wrap:anywhere}
html:has(#ups-nav-layout) body:has(#ups-nav-contact) section[style*="padding"]{padding-block:36px!important}
html:has(#ups-nav-layout) body:has(#ups-nav-contact) section:has(>.hero){padding-block:30px 38px!important}
html body .sc-host .hero{gap:22px!important}
html body :is(.miasta-hero,.defs-hero){padding-block:26px!important}
html:has(#ups-nav-layout) body:has(#ups-nav-contact) :is(.miasta-lead,.defs-lead,section p:is([style*="font-size: 17px"],[style*="font-size: 18px"],[style*="font-size: 19px"],[style*="font-size: 20px"],[style*="font-size: clamp(17"],[style*="font-size: clamp(18"])){font-size:1rem!important;line-height:1.5!important}
html body #formularz{gap:18px!important}
html body #formularz .vis3{gap:16px!important}
}
</style>
UPS_NAV_CSS;
    $script = <<<'UPS_NAV_JS'
<script id="ups-nav-contact">
(()=>{
 const brands={'3e36483774bba7d6':'Szyk i Moda','c09fa8e5c5a16fe1':'WTapes','69bd47baad7caf6b':'Fabryka','a9ca802d102e97c9':'Stylowa Ania'};
 function portraits(){
  for(const img of document.querySelectorAll('img[alt=""][src*="/v31-"]')){
   const brand=brands[img.src.match(/v31-([a-f0-9]+)\.webp/)?.[1]];
   if(brand)img.alt='Zdjęcie profilowe '+brand;
  }
 }
 portraits();
 window.addEventListener('load',portraits,{once:true});
 document.addEventListener('load',e=>{if(e.target instanceof HTMLImageElement&&!e.target.alt&&e.target.src.includes('/v31-'))portraits()},true);
 const mail='mailto:kontakt@upsellio.pl';
 let step='', queued=false;
 function sync(){
  queued=false;
  for(const a of document.querySelectorAll('.m-bar a')){
   if(a.textContent.trim()==='Napisz' && (a.href===mail || (a.pathname==='/kontakt/' && a.origin===location.origin))){
    if(a.href!==mail)a.href=mail;
    if(a.dataset.ev!=='email_click')a.dataset.ev='email_click';
    a.removeAttribute('data-dc-tpl');
   }
  }
  const f=document.getElementById('formularz');
  if(!f)return;
  const hours=f.closest('.hero')?.querySelector('span[data-dc-tpl="69"]');
  if(hours&&hours.textContent.includes('uzupełnij'))hours.textContent=hours.textContent.replace(/\[godziny\s*[-–]\s*uzupełnij\]/,'8:00–16:00');
  const current=f.querySelector('#k-name')?'details':f.querySelector('input[type=checkbox]')?'schedule':f.querySelector('.vis3 button')?'service':'';
  if(!current||step===current)return;
  const changed=!!step;
  step=current;
  for(const [id,value] of [['k-name','name'],['k-phone','tel'],['k-www','url']]){
   const field=document.getElementById(id);
   if(field)field.autocomplete=value;
  }
  if(!changed)return;
  const heading=f.querySelector('.vis3 h2,.vis3 h3');
  if(heading){heading.tabIndex=-1;heading.focus({preventScroll:true})}
  const top=f.getBoundingClientRect().top;
  if(top<80||top>innerHeight/3)window.scrollBy({top:top-88,behavior:'instant'});
 }
 new MutationObserver(records=>{if(!queued&&records.some(r=>r.type==='attributes'?r.target.closest('.m-bar'):r.target.nodeType===1&&(r.target.closest('#formularz,.m-bar')||[...r.addedNodes].some(n=>n.nodeType===1&&(n.matches('#formularz,.m-bar')||n.querySelector('#formularz,.m-bar'))))) ){queued=true;requestAnimationFrame(sync)}}).observe(document.body,{childList:true,subtree:true,attributes:true,attributeFilter:['href']});
 sync();
})();
</script>
UPS_NAV_JS;
    // Start the existing blocking resources earlier without moving the consent gate.
    $html = substr_replace($html, $script, $body, 0);
    $html = substr_replace($html, $style, $head, 0);
    if (preg_match('~<head\b[^>]*>~i', $html, $opening, PREG_OFFSET_CAPTURE)) {
        $hints = "";
        foreach (['https://consent.cookiebot.com/uc.js', '/upsellio-v3-production/assets/production.js'] as $asset) {
            if (preg_match('~<script\b[^>]*\ssrc=["\']([^"\']*' . preg_quote($asset, '~') . '(?:\?[^"\']*)?)["\'][^>]*>~i', $html, $tag) &&
                !preg_match('~\b(?:crossorigin|data-cookieconsent|async|defer)\b~i', $tag[0]) &&
                preg_match('~^https://(?:consent\.cookiebot\.com/uc\.js|upsellio\.pl/wp-content/plugins/upsellio-v3-production/assets/production\.js)(?:\?|$)~', $tag[1])) {
                $hints .= '<link rel="preload" as="script" href="' . $tag[1] . '">';
            }
        }
        $html = substr_replace($html, $hints, $opening[0][1] + strlen($opening[0][0]), 0);
    }
    // The local contact script registers a DOMContentLoaded listener. Keep it
    // ahead of that event and let the parser discover content in parallel.
    $html = preg_replace_callback('~<script\b[^>]*\ssrc=["\']https://upsellio\.pl/wp-content/plugins/upsellio-v3-production/assets/production\.js(?:\?[^"\']*)?["\'][^>]*>~i',
        static function ($m) {
            return preg_match('~\b(?:async|defer)\b~i', $m[0]) ? $m[0] : substr_replace($m[0], " defer", 7, 0);
        }, $html) ?? $html;
    // V3 reads its same-origin form configuration once at startup. Keep only the
    // literal settings synchronous. No event, cookie or tracking code is exempted.
    $html = preg_replace_callback('~<script>window\.upsV3Config=(\{[^<>]*\});</script>~', static function ($m) {
        $cfg = json_decode($m[1], true);
        if (!is_array($cfg) || ($cfg["ajax"] ?? "") !== "https://upsellio.pl/wp-admin/admin-ajax.php" ||
            ($cfg["post"] ?? "") !== "https://upsellio.pl/wp-admin/admin-post.php" ||
            array_diff(array_keys($cfg), ["ajax","post","contact","layout","test","tracking","page"])) {
            return $m[0];
        }
        return '<script data-cookieconsent="ignore">window.upsV3Config=' . $m[1] . ';</script>';
    }, $html) ?? $html;
    // Avoid late typeface swaps on slow connections. Keep existing families and weights.
    $html = preg_replace_callback('~<link\\b[^>]*href=["\\x27]https://fonts\\.googleapis\\.com/css[^>]*>~i', static function ($m) {
        return str_replace("display=swap", "display=optional", $m[0]);
    }, $html) ?? $html;
    // Inline only the small local layout styles. Preserve cascade position,
    // fallback links and any future stylesheet that depends on relative assets.
    if (defined("WP_PLUGIN_DIR")) {
        $html = preg_replace_callback('~<link\b[^>]*\shref=["\']https://upsellio\.pl/wp-content/plugins/upsellio-v3-production/assets/(shared-chrome|v31-responsive|directory)\.css(?:\?[^"\']*)?["\'][^>]*>~i',static function ($m) {
            if (!preg_match('~\srel=["\']stylesheet["\']~i',$m[0]) ||
                preg_match('~\s(?:integrity|disabled|onload|nonce|media=["\'](?!all))~i',$m[0])) return $m[0];
            $path=WP_PLUGIN_DIR."/upsellio-v3-production/assets/".$m[1].".css";
            if (!is_readable($path)||!is_file($path)||filesize($path)>48000)return $m[0];
            $css=file_get_contents($path);
            if (!$css||preg_match('~</style|@import|url\s*\(~i',$css))return $m[0];
            return '<style data-ups-critical="'.$m[1].'">'.$css.'</style>';
        }, $html) ?? $html;
    }
    $html = upsellio_nav_social($html);
    // Hydrated bars are handled separately by the script above.
    return preg_replace_callback('~<a\s[^>]*>\s*(?:<svg\b[^>]*>(?:(?!</?a\b|</svg>).)*</svg>\s*)?Napisz\s*</a>~isu', static function ($match) {
        return preg_replace('~\bhref=(["\'])(?:https://upsellio\.pl)?/kontakt/?\1~i',
            'href="mailto:kontakt@upsellio.pl"', $match[0]);
    }, $html) ?? $html;
}

/** Resolve only known V3 portraits, retaining empty alt on purely decorative images. */
function upsellio_nav_social(string $html): string
{
    $alts = [
        "v31-3e36483774bba7d6.webp"=>"Szyk i Moda",
        "v31-c09fa8e5c5a16fe1.webp"=>"WTapes",
        "v31-69bd47baad7caf6b.webp"=>"Fabryka",
        "v31-a9ca802d102e97c9.webp"=>"Stylowa Ania",
    ];
    $html = preg_replace_callback('~<img\b[^>]*\bv31-[a-f0-9]+\.webp[^>]*>~i',static function($m)use($alts){
        foreach($alts as $file=>$brand){
            if(strpos($m[0],$file)!==false)return preg_replace('~\salt=(?:""|\'\')~i',' alt="Zdjęcie profilowe '.$brand.'"',$m[0],1);
        }
        return $m[0];
    },$html)??$html;
    $end=stripos($html,"</head>");
    if($end===false||!function_exists("get_theme_mod"))return $html;
    $head=substr($html,0,$end);
    $seen=[];
    $head=preg_replace_callback('~<meta\b[^>]*\sproperty=["\']og:(title|description|type|url|image)["\'][^>]*>~i',static function($m)use(&$seen){
        if($m[1]==="image"&&strpos($m[0],"/themes/upsellio/assets/images/upsellio-logo.png")!==false)return "";
        if(isset($seen[$m[1]]))return "";
        $seen[$m[1]]=true;
        return $m[0];
    },$head)??$head;
    if(empty($seen["image"])){
        $id=(int)get_theme_mod("custom_logo");
        $logo=$id?wp_get_attachment_image_src($id,"full"):false;
        $url=$logo&&is_file((string)get_attached_file($id))?$logo[0]:"https://upsellio.pl/wp-content/uploads/2026/11/fb-upsellio-google-meta-2026-12.png";
        $head.='<meta property="og:image" content="'.esc_url($url).'"><meta property="og:image:alt" content="Upsellio">';
    }
    return $head.substr($html,$end);
}

/** One-time metadata migration, restricted to published navigation pages. */
add_action("init",static function(){
    if(!wp_doing_cron()||get_option("ups_nav_terms_20261219"))return;
    $terms=[431=>"marketing B2B",551=>"Google Ads",550=>"Meta Ads",552=>"tworzenie stron internetowych",
        1502=>"realizacje i case study",537=>"kontakt",302=>"blog",511=>"miasta",512=>"polityka prywatności"];
    foreach($terms as $id=>$term){
        if(get_post_type($id)!=="page"||get_post_status($id)!=="publish")continue;
        if(trim((string)get_post_meta($id,"rank_math_focus_keyword",true))==="")update_post_meta($id,"rank_math_focus_keyword",$term);
    }
    add_option("ups_nav_terms_20261219",1,"",false);
},90);
