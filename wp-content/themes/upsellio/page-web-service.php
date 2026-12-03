<?php
/*
Template Name: Upsellio - Dedykowana usługa WWW
Template Post Type: page
*/
if (!defined('ABSPATH')) { exit; }
get_header();
?>
<style>
.uw-service,.uw-service *{box-sizing:border-box}.uw-service{font:400 16px/1.65 'DM Sans',system-ui,sans-serif;color:#0f1115;background:#fff}.uw-wrap{max-width:1160px;margin:auto;padding:0 24px}.uw-service h1,.uw-service h2,.uw-service h3{font-family:'Bricolage Grotesque',system-ui,sans-serif;letter-spacing:-.03em;line-height:1.13;color:#0f1115}.uw-service h1{font-size:clamp(36px,5vw,58px);max-width:23ch;margin:18px 0}.uw-service h2{font-size:clamp(26px,3vw,38px);margin:40px 0 16px}.uw-service p,.uw-service li{color:#3a3d44}.uw-hero{padding:64px 0 72px;background:#effaf7}.uw-crumb{display:flex;flex-wrap:wrap;gap:8px;color:#5f636b;font-size:14px}.uw-crumb a,.uw-body a:not(.uw-btn){color:#06745f;text-underline-offset:3px}.uw-lead{font-size:19px;max-width:66ch;margin:0 0 24px}.uw-btn{display:inline-flex;align-items:center;justify-content:center;min-height:52px;padding:12px 24px;border-radius:999px;background:#06745f;color:#fff;text-decoration:none;font-weight:700}.uw-btn:hover{background:#055e4d;color:#fff}.uw-service a:focus-visible{outline:3px solid #0bb39c;outline-offset:3px}.uw-body{padding:32px 0 64px;max-width:900px;margin:auto}.uw-body ul{padding-left:24px}.uw-body li{margin:8px 0}.uw-related{background:#f5f6f8;padding:48px 0}.uw-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(240px,100%),1fr));gap:16px}.uw-grid a{background:#fff;border:1px solid #e3e6ea;border-radius:18px;padding:24px;text-decoration:none;color:#06745f;font-weight:700}.uw-related h2{margin:0 0 24px}@media(max-width:720px){.uw-wrap{padding:0 20px}.uw-hero{padding:40px 0}.uw-body{padding:16px 0 40px}}@media(prefers-reduced-motion:reduce){.uw-service *{transition:none!important}}
</style>
<main class="uw-service">
<?php while(have_posts()): the_post(); ?>
<section class="uw-hero"><div class="uw-wrap">
<nav class="uw-crumb" aria-label="Okruszki"><a href="<?php echo esc_url(home_url('/')); ?>">Strona główna</a><span aria-hidden="true">›</span><a href="<?php echo esc_url(home_url('/tworzenie-stron-internetowych/')); ?>">Strony i sklepy</a><span aria-hidden="true">›</span><span aria-current="page"><?php the_title(); ?></span></nav>
<h1><?php the_title(); ?></h1><p class="uw-lead"><?php echo esc_html(get_the_excerpt()); ?></p>
<a class="uw-btn" href="<?php echo esc_url(home_url('/kontakt/')); ?>" data-cta="web-specialist-hero" data-cta-section="hero" data-cta-position="primary">Umów bezpłatną diagnozę</a>
</div></section>
<div class="uw-wrap"><article class="uw-body"><?php the_content(); ?><p><a class="uw-btn" href="<?php echo esc_url(home_url('/kontakt/')); ?>" data-cta="web-specialist-quote" data-cta-section="content" data-cta-position="primary">Zapytaj o wycenę</a></p></article></div>
<?php endwhile; ?>
<section class="uw-related"><div class="uw-wrap"><h2>Porównaj rozwiązania</h2><div class="uw-grid">
<a href="<?php echo esc_url(home_url('/tworzenie-stron-internetowych/')); ?>">Wszystkie usługi WWW →</a>
<?php foreach(['strony-firmowe','landing-pages','sklepy-woocommerce'] as $slug): $related = get_page_by_path($slug); if (!$related instanceof WP_Post || $related->post_status !== 'publish' || $related->ID === get_queried_object_id()) { continue; } ?>
<a href="<?php echo esc_url(get_permalink($related)); ?>"><?php echo esc_html(get_the_title($related)); ?> →</a>
<?php endforeach; ?>
</div></div></section>
</main>
<?php get_footer(); ?>
