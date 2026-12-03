<?php
/*
Template Name: Upsellio - Blog (Reference)
Template Post Type: page
*/
if (!defined('ABSPATH')) { exit; }

$blog_index_url = function_exists('upsellio_get_blog_index_url') ? upsellio_get_blog_index_url() : '';
if (!$blog_index_url) { $blog_index_url = home_url('/blog/'); }
$category = isset($_GET['category']) && is_string($_GET['category']) ? sanitize_title(wp_unslash($_GET['category'])) : '';
if ($category === 'all') { $category = ''; }
$search = isset($_GET['blog_search']) && is_string($_GET['blog_search']) ? sanitize_text_field(wp_unslash($_GET['blog_search'])) : '';
if ($search === '' && isset($_GET['s']) && is_string($_GET['s'])) { $search = sanitize_text_field(wp_unslash($_GET['s'])); }
$tag_input = $_GET['tags'] ?? $_GET['tag'] ?? '';
$tags = function_exists('upsellio_parse_tag_filters') ? upsellio_parse_tag_filters(wp_unslash($tag_input)) : [];
$paged = max(1, (int) get_query_var('paged'), (int) get_query_var('page'), isset($_GET['paged']) ? (int) $_GET['paged'] : 1);
$payload = upsellio_get_blog_payload($category, $tags, $search, $paged);
$blog_query = $payload['blog_query'];
$posts = $blog_query->posts;
$featured = $paged === 1 && $category === '' && $search === '' && !$tags ? array_shift($posts) : null;
$categories = array_values(array_filter($payload['categories'], static function ($cat) {
    return $cat->slug !== 'uncategorized';
}));
$lead_magnet = function_exists('upsellio_get_primary_lead_magnet') ? upsellio_get_primary_lead_magnet() : [];
$contact_url = function_exists('upsellio_get_contact_page_url') ? upsellio_get_contact_page_url() : home_url('/kontakt/');
if (!$contact_url) { $contact_url = home_url('/kontakt/'); }
$filter_args = static function ($overrides = []) use ($category, $tags, $search) {
    return array_filter(array_merge(['category' => $category, 'tags' => implode(',', $tags), 'blog_search' => $search], $overrides), static function ($value) { return $value !== '' && $value !== null; });
};
// Filters are user controls, not crawlable combinations of links. GET forms
// retain bookmarkable results, keyboard access and operation without JavaScript.
$filter_button = static function ($label, $overrides = [], $current = false) use ($blog_index_url, $filter_args) {
    $html = '<form class="ub-filter-form" method="get" action="' . esc_url($blog_index_url) . '">';
    foreach ($filter_args($overrides) as $key => $value) {
        $html .= '<input type="hidden" name="' . esc_attr($key) . '" value="' . esc_attr((string) $value) . '">';
    }
    return $html . '<button type="submit"' . ($current ? ' aria-current="true"' : '') . '>' . esc_html($label) . '</button></form>';
};
$pager_control = static function ($label, $page) use ($blog_index_url, $category, $tags, $search, $filter_button) {
    if ($category !== '' || $tags || $search !== '') {
        return $filter_button($label, ['paged' => $page > 1 ? $page : null]);
    }
    $url = $page > 1 ? trailingslashit($blog_index_url) . user_trailingslashit('page/' . $page, 'paged') : $blog_index_url;
    return '<a href="' . esc_url($url) . '">' . esc_html($label) . '</a>';
};
$thumb = static function ($id, $size = 'medium_large', $eager = false) {
    if (has_post_thumbnail($id)) {
        return get_the_post_thumbnail($id, $size, ['loading' => $eager ? 'eager' : 'lazy', 'decoding' => 'async']);
    }
    $image = get_post_meta($id, '_upsellio_featured_image_url', true);
    return $image ? '<img src="' . esc_url($image) . '" alt="' . esc_attr(get_the_title($id)) . '" loading="' . ($eager ? 'eager' : 'lazy') . '" decoding="async">' : '<div class="ub-placeholder" aria-hidden="true">Upsellio · Blog</div>';
};
$cat_label = static function ($id) {
    $cats = get_the_category($id);
    return !empty($cats) ? $cats[0]->name : 'Blog';
};
$read = static function ($id) { return function_exists('upsellio_estimated_read_time') ? upsellio_estimated_read_time($id) : ''; };
$teaser = static function ($id, $words) { return wp_trim_words(wp_strip_all_tags(get_the_excerpt($id)), $words, '…'); };
get_header();
?>
<style>
.ub,.ub *{box-sizing:border-box}.ub{font:400 16px/1.6 "DM Sans",sans-serif;color:#0f1115;background:#fff}.ub a{text-decoration:none;color:inherit}.ub .ub-wrap{max-width:1160px;margin:auto;padding:0 24px}.ub h1,.ub h2,.ub h3{font-family:"Bricolage Grotesque",sans-serif;font-weight:800;letter-spacing:-.025em;color:#0f1115;line-height:1.12;margin:0}.ub h1{font-size:clamp(38px,4.6vw,56px);line-height:1.04;letter-spacing:-.035em;margin:0 0 16px}.ub h1 span{color:#06745f}.ub h2{font-size:28px}.ub h3{font-size:20px;font-weight:700;line-height:1.25}.ub p{margin:0;color:#5f636b}.ub-hero{background:#effaf7;padding:64px 0 56px}.ub-hero-grid{display:flex;flex-wrap:wrap;gap:32px;align-items:end;justify-content:space-between}.ub-hero-copy{flex:1 1 500px;max-width:720px}.ub-eyebrow{font-size:14px;font-weight:700;color:#06745f;margin:0 0 16px}.ub .ub-hero-copy p{font-size:19px;max-width:55ch}.ub-search{display:flex;align-items:center;gap:8px;background:#fff;border:1px solid #d8dde3;border-radius:12px;padding:6px;flex:1 1 300px;max-width:370px}.ub-search input{min-width:0;flex:1;border:0;background:transparent;font:inherit;padding:10px;color:#0f1115;outline:none}.ub .ub-btn,.ub-search button{display:inline-flex;align-items:center;justify-content:center;gap:8px;background:#06745f;color:#fff;border:0;border-radius:999px;padding:13px 22px;font:700 15px "DM Sans",sans-serif;cursor:pointer;min-height:46px}.ub-search button{border-radius:8px}.ub .ub-btn:hover,.ub-search button:hover{background:#055e4d}.ub-feature{padding:48px 0 0}.ub-featured{display:grid;grid-template-columns:1fr 1fr;border:1px solid #e3e6ea;border-radius:24px;overflow:hidden;align-items:stretch}.ub-feature-img{position:relative;min-height:320px;background:#dff5ef;overflow:hidden}.ub-feature-img img,.ub-thumb img{width:100%;height:100%;display:block;object-fit:cover}.ub-feature-img img{position:absolute;inset:0}.ub-placeholder{height:100%;min-height:160px;display:grid;place-items:center;color:#06745f;background:#dff5ef;font-weight:700}.ub-feature-img .ub-placeholder{min-height:320px}.ub-feature-badge{position:absolute;top:20px;left:20px;background:#fff;color:#0f1115;border-radius:999px;padding:7px 14px;font-size:13px;font-weight:700;z-index:1}.ub-feature-copy{display:flex;flex-direction:column;justify-content:center;align-items:flex-start;gap:16px;padding:36px}.ub-feature-copy h2{font-size:clamp(26px,2.8vw,34px);letter-spacing:-.025em}.ub-cat{display:inline-flex;align-self:flex-start;background:#dff5ef;color:#06745f;border-radius:999px;padding:5px 11px;font-size:12px;font-weight:700}.ub-meta{font-size:13px;color:#6e727b}.ub-author{display:flex;gap:10px;align-items:center}.ub-avatar{width:40px;height:40px;border-radius:50%;display:grid;place-items:center;background:#dff5ef;color:#06745f;font-weight:800}.ub-author strong{display:block;font-size:14px}.ub-author small{display:block;color:#6e727b}.ub-list{padding:56px 0 80px}.ub-list-head{display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:20px;margin:0 0 24px}.ub-filters{display:flex;flex-wrap:wrap;gap:8px}.ub-filters a,.ub-pager a,.ub-pager span{border:1px solid #e3e6ea;border-radius:999px;padding:8px 14px;font-size:14px;font-weight:600;background:#fff}.ub-filters a[aria-current],.ub-pager span[aria-current]{background:#06745f;color:#fff;border-color:#06745f}.ub-filter-note{margin:0 0 24px;font-size:14px}.ub-filter-note a{color:#06745f;text-decoration:underline}.ub-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:20px}.ub-card{border:1px solid #e3e6ea;border-radius:20px;overflow:hidden;display:flex;flex-direction:column;transition:transform .2s,box-shadow .2s}.ub-card:hover{transform:translateY(-3px);box-shadow:0 12px 32px #0f11150d}.ub-thumb{display:block;aspect-ratio:16/10;overflow:hidden;background:#dff5ef}.ub-card-copy{display:flex;flex-direction:column;gap:12px;padding:22px;flex:1}.ub-card-copy p{font-size:14px}.ub-card-copy .ub-meta{margin-top:auto;padding-top:8px}.ub-empty{padding:40px;background:#f5f6f8;border-radius:20px}.ub-pager{display:flex;justify-content:center;flex-wrap:wrap;gap:8px;margin-top:36px}.ub-magnet{padding:0 0 80px}.ub-magnet-card{padding:40px;background:#effaf7;border:1px solid #dff5ef;border-radius:24px;display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:24px}.ub-magnet-card>div{flex:1 1 480px}.ub-magnet-card h2{margin:0 0 10px;font-size:clamp(26px,2.8vw,34px)}.ub :is(a,button,input):focus-visible{outline:3px solid #0bb39c;outline-offset:3px}@media(max-width:850px){.ub-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.ub-featured{grid-template-columns:1fr}.ub-feature-img{min-height:0;aspect-ratio:16/9}.ub-feature-copy{padding:24px}.ub-hero{padding:48px 0}.ub-search{max-width:none}}@media(max-width:540px){.ub .ub-wrap{padding:0 20px}.ub-grid{grid-template-columns:1fr}.ub-list{padding:40px 0 56px}.ub-magnet-card{padding:24px}.ub-magnet{padding-bottom:56px}.ub-feature-img .ub-placeholder{min-height:0}}@media(prefers-reduced-motion:reduce){.ub-card{transition:none}}
.ub-filter-form{display:inline-flex;margin:0;padding:0}.ub-filter-form button{border:1px solid #e3e6ea;border-radius:999px;padding:8px 14px;font:600 14px/1.6 "DM Sans",sans-serif;background:#fff;color:inherit;cursor:pointer}.ub-filter-form button[aria-current]{background:#06745f;color:#fff;border-color:#06745f}.ub .ub-tag-filter{margin:0 0 24px;font-size:14px;color:#5f636b}.ub .ub-tag-filter summary{cursor:pointer;font-weight:600;color:#06745f}.ub .ub-tag-filter nav{margin:12px 0}.ub .ub-tag-filter p{font-size:13px}
</style>
<main class="ub" id="blog">
<section class="ub-hero"><div class="ub-wrap ub-hero-grid"><div class="ub-hero-copy"><div class="ub-eyebrow">Blog Upsellio</div><h1>Praktyczne porady <span>dla małych firm.</span></h1><p>Reklamy, sklepy i sprzedaż bez żargonu. Krótko, konkretnie i tak, żebyś mógł to wdrożyć sam.</p></div>
<form method="get" action="<?php echo esc_url($blog_index_url); ?>" class="ub-search" role="search"><input type="search" name="blog_search" aria-label="Szukaj w blogu" placeholder="Szukaj w blogu" value="<?php echo esc_attr($search); ?>"><?php if ($category !== '') : ?><input type="hidden" name="category" value="<?php echo esc_attr($category); ?>"><?php endif; ?><?php if ($tags) : ?><input type="hidden" name="tags" value="<?php echo esc_attr(implode(',', $tags)); ?>"><?php endif; ?><button type="submit">Szukaj</button></form></div></section>
<?php if ($featured) : $id = (int) $featured->ID; ?>
<section class="ub-feature"><div class="ub-wrap"><article class="ub-featured"><a class="ub-feature-img" href="<?php echo esc_url(get_permalink($id)); ?>" tabindex="-1" aria-hidden="true"><span class="ub-feature-badge">Polecany</span><?php echo $thumb($id, 'large', true); ?></a><div class="ub-feature-copy"><span class="ub-cat"><?php echo esc_html($cat_label($id)); ?></span><h2><a href="<?php echo esc_url(get_permalink($id)); ?>"><?php echo esc_html(get_the_title($id)); ?></a></h2><p><?php echo esc_html($teaser($id, 36)); ?></p><div class="ub-author"><div class="ub-avatar" aria-hidden="true"><?php $name = get_the_author_meta('display_name', (int) $featured->post_author); echo esc_html(function_exists('upsellio_get_initials_from_text') ? upsellio_get_initials_from_text($name) : 'U'); ?></div><div><strong><?php echo esc_html($name); ?></strong><small><?php echo esc_html(get_the_date('j M Y', $id)); ?> · <?php echo esc_html($read($id)); ?></small></div></div><a class="ub-btn" href="<?php echo esc_url(get_permalink($id)); ?>">Czytaj →</a></div></article></div></section>
<?php endif; ?>
<section class="ub-list"><div class="ub-wrap"><div class="ub-list-head"><h2>Najnowsze wpisy</h2><nav class="ub-filters" aria-label="Kategorie bloga"><?php echo $filter_button('Wszystkie', ['category'=>''], $category === ''); ?><?php foreach ($categories as $cat) : ?><?php echo $filter_button($cat->name, ['category'=>$cat->slug], $category === $cat->slug); ?><?php endforeach; ?></nav></div>
<?php if ($search !== '' || $tags) : ?><p class="ub-filter-note">Aktywne filtry: <?php echo esc_html(trim($search . ' ' . implode(', ', $tags))); ?> · <a href="<?php echo esc_url($blog_index_url); ?>">Wyczyść</a></p><?php endif; ?>
<details class="ub-tag-filter"<?php echo $tags ? ' open' : ''; ?>><summary>Więcej filtrów: tagi</summary><nav class="ub-filters" aria-label="Tagi bloga"><?php echo $filter_button('Wszystkie tagi', ['tags'=>''], !$tags); ?><?php foreach (array_slice($payload['tags'],0,12) as $tag) : $is_active = in_array($tag->slug,$tags,true); $next_tags = $is_active ? array_values(array_diff($tags,[$tag->slug])) : array_slice(array_merge($tags,[$tag->slug]),-3); ?><?php echo $filter_button('#' . $tag->name, ['tags'=>implode(',',$next_tags)], $is_active); ?><?php endforeach; ?></nav><p>Możesz wybrać maksymalnie 3 tagi.</p></details>
<div class="ub-grid"><?php foreach ($posts as $item) : $id = (int) $item->ID; ?><article class="ub-card"><a class="ub-thumb" href="<?php echo esc_url(get_permalink($id)); ?>" aria-hidden="true" tabindex="-1"><?php echo $thumb($id); ?></a><div class="ub-card-copy"><span class="ub-cat"><?php echo esc_html($cat_label($id)); ?></span><h3><a href="<?php echo esc_url(get_permalink($id)); ?>"><?php echo esc_html(get_the_title($id)); ?></a></h3><p><?php echo esc_html($teaser($id, 23)); ?></p><div class="ub-meta"><?php echo esc_html(get_the_date('j M Y', $id)); ?> · <?php echo esc_html($read($id)); ?></div></div></article><?php endforeach; ?></div>
<?php if (!$posts && !$featured) : ?><div class="ub-empty">Brak wpisów pasujących do wybranych filtrów. <a href="<?php echo esc_url($blog_index_url); ?>">Zobacz wszystkie wpisy.</a></div><?php endif; ?>
<?php if ($blog_query->max_num_pages > 1) : ?><nav class="ub-pager" aria-label="Paginacja bloga"><?php if ($paged > 1) : ?><?php echo $pager_control('← Nowsze', $paged - 1); ?><?php endif; ?><?php for ($i=1;$i<=$blog_query->max_num_pages;$i++) : ?><?php if ($i === $paged) : ?><span aria-current="page"><?php echo (int) $i; ?></span><?php else : ?><?php echo $pager_control((string) $i, $i); ?><?php endif; ?><?php endfor; ?><?php if ($paged < $blog_query->max_num_pages) : ?><?php echo $pager_control('Starsze →', $paged + 1); ?><?php endif; ?></nav><?php endif; ?></div></section>
<section class="ub-magnet"><div class="ub-wrap"><div class="ub-magnet-card"><div><div class="ub-eyebrow"><?php echo !empty($lead_magnet['url']) ? 'Materiał do pobrania' : 'Bezpłatna diagnoza'; ?></div><h2><?php echo esc_html(!empty($lead_magnet['title']) ? $lead_magnet['title'] : 'Sprawdźmy, gdzie uciekają Twoi klienci.'); ?></h2><p><?php echo esc_html(!empty($lead_magnet['excerpt']) ? wp_trim_words(wp_strip_all_tags($lead_magnet['excerpt']), 30) : 'Praktyczne wskazówki dla Twojej firmy.'); ?></p></div><a class="ub-btn" href="<?php echo esc_url(!empty($lead_magnet['url']) ? $lead_magnet['url'] : $contact_url); ?>"><?php echo !empty($lead_magnet['url']) ? 'Zobacz materiał' : 'Umów bezpłatną diagnozę'; ?> →</a></div></div></section>
</main>
<?php
$schema_posts = $blog_query->posts;
if ($schema_posts && $category === '' && !$tags && $search === '') {
    $schema = ['@context'=>'https://schema.org','@type'=>'Blog','name'=>'Blog Upsellio','url'=>$blog_index_url,'blogPost'=>array_map(static function ($post) { return ['@type'=>'BlogPosting','headline'=>get_the_title($post),'url'=>get_permalink($post),'description'=>wp_strip_all_tags(get_the_excerpt($post)),'datePublished'=>get_the_date('c',$post),'dateModified'=>get_the_modified_date('c',$post),'author'=>['@type'=>'Person','name'=>get_the_author_meta('display_name',(int)$post->post_author)]]; }, $schema_posts)];
    echo '<script type="application/ld+json">' . wp_json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . '</script>';
}
wp_reset_postdata();
get_footer();
