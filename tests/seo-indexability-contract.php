<?php
// Standalone regression tests for SEO routing and sitemap rules.
define("ABSPATH", __DIR__);
function add_action(...$args) {}
function add_filter(...$args) {}
class WP_Post {
    public $ID, $post_type, $post_name, $post_status, $post_password;
    public function __construct($id, $type, $slug, $status = "publish", $password = "") {
        $this->ID = $id; $this->post_type = $type; $this->post_name = $slug;
        $this->post_status = $status; $this->post_password = $password;
    }
}
function get_post_meta($id, $key, $single = false) {
    global $meta;
    return $meta[$id][$key] ?? ($single ? "" : []);
}
function get_posts($args) {
    global $posts;
    return array_values(array_filter($posts, function ($p) use ($args) {
        return $p->post_type === $args["post_type"] && $p->post_status === "publish";
    }));
}
function untrailingslashit($s) { return rtrim($s, "/"); }
function get_option($key) { global $options; return $options[$key] ?? ""; }
function home_url($p) { return "https://upsellio.pl" . $p; }
function check($condition, $message) {
    if (!$condition) { fwrite(STDERR, $message . PHP_EOL); exit(1); }
}
require __DIR__ . "/../wp-content/themes/upsellio/inc/technical-seo.php";
require __DIR__ . "/../wp-content/themes/upsellio/inc/seo-indexing-fixes.php";
$posts = [new WP_Post(1, "miasto", "marketing-x"), new WP_Post(2, "miasto", "marketing-y"),
    new WP_Post(3, "miasto", "marketing-z"), new WP_Post(4, "miasto", "draft", "draft"),
    new WP_Post(5, "miasto", "private", "publish", "password")];
$meta = [1 => ["_upsellio_city_slug"=>"x", "_wp_old_slug"=>["former-x","ambiguous"]],
    2 => ["_wp_old_slug"=>["ambiguous"]], 3 => ["_wp_old_slug"=>["marketing-x"]]];
check(upsellio_seo_resolve_public_content_alias("miasto","x")->ID === 1, "Dataset alias");
check(upsellio_seo_resolve_public_content_alias("miasto","former-x")->ID === 1, "Old slug");
check(upsellio_seo_resolve_public_content_alias("miasto","ambiguous") === null, "Reject ambiguous");
check(upsellio_seo_resolve_public_content_alias("miasto","marketing-x")->ID === 1, "Current slug wins");
check(upsellio_seo_resolve_public_content_alias("miasto","draft") === null, "Exclude draft");
check(upsellio_seo_resolve_public_content_alias("miasto","private") === null, "Exclude password");
check(upsellio_seo_resolve_public_content_alias("miasto",["x"]) === null, "Reject array input");
check(upsellio_seo_resolve_public_content_alias("miasto","missing") === null, "No guessed target");
$url = home_url("/miasto/marketing-x/");
check(upsellio_sitemap_post_is_indexable($posts[0],$url), "Published page eligible");
$meta[1]["rank_math_robots"] = ["noindex"];
check(!upsellio_sitemap_post_is_indexable($posts[0],$url), "Exclude noindex");
unset($meta[1]["rank_math_robots"]);
$meta[1]["rank_math_canonical_url"] = home_url("/miasto/marketing-y/");
check(!upsellio_sitemap_post_is_indexable($posts[0],$url), "Exclude alternate canonical");
$meta[1]["rank_math_canonical_url"] = $url;
check(upsellio_sitemap_post_is_indexable($posts[0],$url), "Self canonical eligible");
check(!upsellio_sitemap_post_is_indexable(new WP_Post(8,"page","crm-app"),home_url("/crm-app/")), "Exclude CRM");
$options = ["blog_public"=>0];
check(strpos(upsellio_get_robots_txt_content(),"Disallow: /\n") !== false, "Respect private site");
check(upsellio_collect_sitemap_entries() === [], "Private sitemap empty");
check(upsellio_public_copy_short_dash("Nagłówek — treść — przykład") === "Nagłówek - treść - przykład", "Replace em dashes");
check(upsellio_public_copy_short_dash("2024–2026, e-commerce, 5 − 2") === "2024–2026, e-commerce, 5 − 2", "Preserve ranges, compounds and minus");
check(upsellio_public_copy_short_dash("Bez zmian.") === "Bez zmian.", "Ordinary copy unchanged");
check(upsellio_public_copy_output("<?xml version=\"1.0\"?><url>—</url>", PHP_OUTPUT_HANDLER_FINAL) === "<?xml version=\"1.0\"?><url>—</url>", "Non-HTML output untouched");
check(upsellio_public_copy_output("<html>—</html>", PHP_OUTPUT_HANDLER_FLUSH) === "<html>—</html>", "Partial output untouched");
check(upsellio_public_copy_normalize_html("<html>—</html>") === "<html>—</html>", "Fail closed without WordPress HTML API");
echo "SEO indexing and editorial typography regression tests passed\n";


// City map: every catalog entry must use a real point inside the rendered map.
$cityTemplate = file_get_contents(__DIR__ . "/../wp-content/themes/upsellio/single-miasto.php");
$cityDataset = file_get_contents(__DIR__ . "/../wp-content/themes/upsellio/inc/cities-data.php");
check(preg_match('/\$cityNames = \[([\s\S]*?)\];/', $cityDataset, $catalog), "City catalog available");
preg_match_all('/"([^"]+)"/', $catalog[1], $names);
check(preg_match('/\$cityCoordinates = \[([\s\S]*?)\];/', $cityTemplate, $coords), "Coordinate table available");
preg_match_all('/"([a-z0-9-]+)" => \[([0-9.]+), ([0-9.]+)\]/', $coords[1], $rows, PREG_SET_ORDER);
check(count($rows) === count($names[1]), "All catalog cities have map points");
$points = [];
foreach ($rows as $row) {
    check(!isset($points[$row[1]]), "Unique city coordinate: " . $row[1]);
    $points[$row[1]] = [(float)$row[2], (float)$row[3]];
}
foreach ($names[1] as $name) {
    $slug = strtolower(str_replace(" ", "-", strtr($name, [
        "ą"=>"a","ć"=>"c","ę"=>"e","ł"=>"l","ń"=>"n","ó"=>"o","ś"=>"s","ź"=>"z","ż"=>"z",
        "Ą"=>"A","Ć"=>"C","Ę"=>"E","Ł"=>"L","Ń"=>"N","Ó"=>"O","Ś"=>"S","Ź"=>"Z","Ż"=>"Z"
    ])));
    check(isset($points[$slug]), "Missing map point for " . $name);
}
preg_match_all('/<path d="([^"]+)"\/>/', $cityTemplate, $paths);
check(count($paths[1]) === 16, "All 16 voivodeship outlines present");
$polygons = [];
foreach ($paths[1] as $path) {
    $rings = [];
    foreach (explode("Z", $path) as $ring) {
        if (trim($ring) === "") { continue; }
        preg_match_all('/[ML]([0-9.]+),([0-9.]+)/', $ring, $vertices, PREG_SET_ORDER);
        $rings[] = $vertices;
    }
    $polygons[] = $rings;
}
foreach ($points as $slug => [$lat, $lon]) {
    $x = 8 + ($lon - 14.1237) * 481 / (24.1454 - 14.1237);
    $y = 8 + (54.8364 - $lat) * 447 / (54.8364 - 49.002);
    $hits = 0;
    foreach ($polygons as $rings) {
        $inside = false;
        foreach ($rings as $vertices) {
            for ($i = 0, $j = count($vertices) - 1; $i < count($vertices); $j = $i++) {
                [, $a, $b] = $vertices[$i]; [, $c, $d] = $vertices[$j];
                if (($b > $y) !== ($d > $y) && $x < ($c - $a) * ($y - $b) / ($d - $b) + $a) {
                    $inside = !$inside;
                }
            }
        }
        if ($inside) { $hits++; }
    }
    check($hits === 1, "City point must lie inside its rendered voivodeship: " . $slug);
}
check($points["olsztyn"][0] > 53 && $points["boleslawiec"][1] < 16, "Disambiguate duplicate names");
check($points["czestochowa-polnoc"][0] > $points["czestochowa"][0], "Northern district distinct");
check(strpos($cityTemplate, '$voivodeshipSpreadPct') === false, "No pseudo-random pins");
check(strpos($cityTemplate, '<?php if ($hasMapPin) : ?>') !== false, "Missing city has no fabricated pin");
echo "City map geographic coverage and geometry tests passed\n";

$fixture = '<html><head><title>Example</title><link rel="canonical" href="https://upsellio.pl/portfolio/"><link rel="canonical" href="https://upsellio.pl/portfolio/"><meta name="description" content="First"><meta name="description" content="Second"><script>const text = "<meta name=\"description\">";</script></head><body>Treść strony</body></html>';
$result = upsellio_public_head_cleanup($fixture, "/portfolio/");
check(substr_count($result, 'rel="canonical"') === 1 && strpos($result,'Second') === false && strpos($result,'First') !== false, "One archive description and canonical");
check(substr($fixture, strpos($fixture,'<body>')) === substr($result, strpos($result,'<body>')), "Text unchanged");
check(upsellio_public_head_cleanup($result, "/portfolio/") === $result, "Idempotent head cleanup");
check(!upsellio_sitemap_post_is_indexable(new WP_Post(89,"page","landing-marketing-b2b"),"https://upsellio.pl/landing-marketing-b2b/"), "Existing noindex landing excluded");

function wp_get_upload_dir() { return ["baseurl"=>"https://upsellio.pl/wp-content/uploads","basedir"=>__DIR__ . "/fixtures/missing"]; }
function trailingslashit($p) { return rtrim($p, "/") . "/"; }
function esc_url($u) { return htmlspecialchars($u, ENT_QUOTES); }
$base = "https://upsellio.pl/wp-content/uploads/2026/04/";
check(strpos(upsellio_project_image_src($base . "missing.png"), "data:image/svg+xml;base64,") === 0, "Missing local project image");
check(upsellio_project_image_src("https://example.org/a.png") === "https://example.org/a.png", "Remote image kept");
check(upsellio_project_image_src($base . "example.jpg") === $base . "example.jpg", "Other image types kept");
foreach (["page-portfolio.php","page-portfolio-marketingowe.php","single-portfolio.php","single-marketing_portfolio.php","single-lead_magnet.php","page-audyt-google-ads.php"] as $file) {
    $source = file_get_contents(__DIR__ . "/../wp-content/themes/upsellio/" . $file);
    check(strpos($source, '<?php') !== false, "Template present");
    passthru(escapeshellarg(PHP_BINARY) . ' -n -l ' . escapeshellarg(__DIR__ . "/../wp-content/themes/upsellio/" . $file), $exit);
    check($exit === 0, "Template syntax");
}

$fixture = '<html><head></head><body><a href="/kontakt/">Napisz</a><a href="/kontakt/">Kontakt</a></body></html>';
$nav = upsellio_navigation_contact_layout($fixture, "/");
check(strpos($nav, 'href="mailto:kontakt@upsellio.pl"') !== false, "Quick email");
check(strpos($nav, 'href="/kontakt/">Kontakt') !== false, "Keep contact page links");
check(upsellio_navigation_contact_layout($fixture, "/blog/artykul/") === $fixture, "Navigation routes only");
check(upsellio_navigation_contact_layout($nav, "/") === $nav, "Idempotent contact layout");

$bar = '<html><head></head><body><a href="/kontakt/"><svg aria-hidden="true"><path></path></svg>Napisz</a></body></html>';
check(strpos(upsellio_navigation_contact_layout($bar, "/realizacje/"), 'href="mailto:kontakt@upsellio.pl"') !== false, "Email before scripts with SVG");

$fixture = '<html><head><script src="https://upsellio.pl/wp-content/plugins/upsellio-v3-production/assets/production.js?ver=0.4.26"></script></head><body>Pon.–pt. [godziny - uzupełnij]</body></html>';
$out = upsellio_navigation_contact_layout($fixture, "/kontakt/");
check(strpos($out,"8:00–16:00") !== false && strpos($out,'<script defer src=') !== false, "Contact hours and nonblocking script");

$portrait = '<img alt="" src="/v31-3e36483774bba7d6.webp">';
check(strpos(upsellio_nav_social($portrait), "Szyk i Moda") !== false, "Portrait description");
check(strpos($nav,"#ups-v3-directory-promo") !== false,"Mobile promotion style");
