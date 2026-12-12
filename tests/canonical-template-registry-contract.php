<?php
// Isolate the actual theme registry functions without booting WordPress.
class WP_Post {
    public $post_type;
    public $fixture_template;
    public function __construct($type, $template = "") {
        $this->post_type = $type;
        $this->fixture_template = $template;
    }
}
function get_page_template_slug($post) { return $post->fixture_template; }
$source = file_get_contents(__DIR__ . "/../wp-content/themes/upsellio/functions.php");
$start = strpos($source, "function upsellio_get_forced_page_templates()");
$end = strpos($source, 'add_filter("theme_page_templates"', $start);
if ($start === false || $end === false) { throw new RuntimeException("Registry not found"); }
eval(substr($source, $start, $end - $start));

function check($condition, $message) {
    if (!$condition) { fwrite(STDERR, $message . PHP_EOL); exit(1); }
}
$legacy = upsellio_legacy_page_template_aliases();
$canonical = upsellio_get_forced_page_templates();
$input = array_merge(array_fill_keys(array_keys($legacy), "Legacy"), [
    "page-oferta.php" => "Offer",
    ".claude/worktree/page.php" => "Artifact",
    ".claude\\worktree\\page.php" => "Artifact",
    "" => "Invalid",
]);
$new = upsellio_register_forced_page_templates($input, null, new WP_Post("page"));
check(count($canonical) === 5, "Expected five distinct selectable templates");
check(count($legacy) === 3, "Only genuine compatibility wrappers may be hidden");
foreach (["home.php", "ups-blog-core.php", "template-blog-v4-alt.php"] as $file) {
    check(isset($canonical[$file]) && !isset($legacy[$file]), "Distinct blog entry point hidden: " . $file);
}
foreach ($canonical as $file => $label) {
    check(($new[$file] ?? null) === $label, "Canonical template missing: " . $file);
}
foreach ($legacy as $file => $target) {
    check(!isset($new[$file]), "Legacy alias offered for new assignment: " . $file);
    $existing = upsellio_register_forced_page_templates($input, null, new WP_Post("page", $file));
    check(isset($existing[$file]), "Existing alias lost: " . $file);
    check(isset($existing[$target]), "Canonical migration target missing: " . $target);
    $without_cache = upsellio_register_forced_page_templates([], null, new WP_Post("page", $file));
    check(isset($without_cache[$file]), "Current alias lost when absent from cache");
    foreach ($legacy as $other => $unused) {
        if ($other !== $file) { check(!isset($existing[$other]), "Unassigned alias leaked"); }
    }
    check(is_file(__DIR__ . "/../wp-content/themes/upsellio/" . $file), "Legacy runtime file removed prematurely");
}
check(isset($new["page-oferta.php"]), "Unrelated template lost");
check(!isset($new[""]) && !isset($new[".claude/worktree/page.php"]) && !isset($new[".claude\\worktree\\page.php"]), "Artifact filtering failed");
check($new === upsellio_register_forced_page_templates($input, null, null, "page"), "Global registry differs");
check($input === upsellio_register_forced_page_templates($input, null, new WP_Post("post")), "Other post type modified");
echo "Canonical page template registry contract passed" . PHP_EOL;
