<?php

if (!defined("ABSPATH")) {
    exit;
}
// Dedicated public service pages use editable WordPress content. Other requests keep the original fallback.
if (is_page(['strony-firmowe', 'landing-pages', 'sklepy-woocommerce'])) {
get_header();
?>
<style>
.uw-service,.uw-service *{box-sizing:border-box}.uw-service{font:400 16px/1.65 'DM Sans',system-ui,sans-serif;color:#0f1115;background:#fff}.uw-wrap{max-width:1160px;margin:auto;padding:0 24px}.uw-service h1,.uw-service h2,.uw-service h3{font-family:'Bricolage Grotesque',system-ui,sans-serif;letter-spacing:-.03em;line-height:1.13;color:#0f1115}.uw-service h1{font-size:clamp(36px,5vw,58px);max-width:23ch;margin:18px 0}.uw-service h2{font-size:clamp(26px,3vw,38px);margin:40px 0 16px}.uw-service p,.uw-service li{color:#3a3d44}.uw-hero{padding:64px 0 72px;background:#effaf7}.uw-crumb{display:flex;flex-wrap:wrap;gap:8px;color:#5f636b;font-size:14px}.uw-crumb a,.uw-body a:not(.uw-btn){color:#06745f;text-underline-offset:3px}.uw-lead{font-size:19px;max-width:66ch;margin:0 0 24px}.uw-btn{display:inline-flex;align-items:center;justify-content:center;min-height:52px;padding:12px 24px;border-radius:999px;background:#06745f;color:#fff;text-decoration:none;font-weight:700}.uw-btn:hover{background:#055e4d;color:#fff}.uw-service a:focus-visible{outline:3px solid #0bb39c;outline-offset:3px}.uw-body{padding:32px 0 64px;max-width:900px;margin:auto}.uw-body ul{padding-left:24px}.uw-body li{margin:8px 0}.uw-related{background:#f5f6f8;padding:48px 0}.uw-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(240px,100%),1fr));gap:16px}.uw-grid a{background:#fff;border:1px solid #e3e6ea;border-radius:18px;padding:24px;text-decoration:none;color:#06745f;font-weight:700}.uw-related h2{margin:0 0 24px}@media(max-width:720px){.uw-wrap{padding:0 20px}.uw-hero{padding:40px 0}.uw-body{padding:16px 0 40px}}@media(prefers-reduced-motion:reduce){.uw-service *{transition:none!important}}
</style>
<main class="uw-service">
<?php while(have_posts()): the_post(); ?>
<section class="uw-hero"><div class="uw-wrap">
<p class="uw-crumb"><a href="<?php echo esc_url(home_url('/tworzenie-stron-internetowych/')); ?>">Wszystkie usługi WWW</a></p>
<h1><?php the_title(); ?></h1><p class="uw-lead"><?php echo esc_html(get_the_excerpt()); ?></p>
<a class="uw-btn" href="<?php echo esc_url(home_url('/kontakt/')); ?>" data-cta="web-specialist-hero" data-cta-section="hero" data-cta-position="primary">Umów bezpłatną diagnozę</a>
</div></section>
<div class="uw-wrap"><article class="uw-body"><?php the_content(); ?><p><a class="uw-btn" href="<?php echo esc_url(home_url('/kontakt/')); ?>" data-cta="web-specialist-quote" data-cta-section="content" data-cta-position="primary">Zapytaj o wycenę</a></p></article></div>
<?php endwhile; ?>
<section class="uw-related"><div class="uw-wrap"><h2>Porównaj rozwiązania</h2><div class="uw-grid">
<a href="<?php echo esc_url(home_url('/tworzenie-stron-internetowych/')); ?>">Wszystkie usługi WWW →</a>
<?php foreach(['strony-firmowe','landing-pages','sklepy-woocommerce'] as $slug): $related = get_page_by_path($slug); if (!($related instanceof WP_Post) || $related->post_status !== 'publish' || $related->ID === get_queried_object_id()) { continue; } ?>
<a href="<?php echo esc_url(get_permalink($related)); ?>"><?php echo esc_html(get_the_title($related)); ?> →</a>
<?php endforeach; ?>
</div></div></section>
</main>
<?php
$service_post = get_queried_object();
if ($service_post instanceof WP_Post) {
    $service_schema = [
        '@context' => 'https://schema.org',
        '@type' => 'Service',
        'name' => get_the_title($service_post),
        'description' => wp_strip_all_tags(get_the_excerpt($service_post)),
        'url' => get_permalink($service_post),
        'provider' => ['@type' => 'Organization', 'name' => 'Upsellio', 'url' => home_url('/')],
        'areaServed' => ['@type' => 'Country', 'name' => 'Polska'],
    ];
    echo '<script type="application/ld+json">' . wp_json_encode($service_schema, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . '</script>';
}
get_footer();
return;


}

$upsellio_load_public_tracking = !function_exists("upsellio_should_load_public_tracking_tags") || upsellio_should_load_public_tracking_tags();
?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
  <?php if ($upsellio_load_public_tracking) : ?>
  <script id="Cookiebot" src="https://consent.cookiebot.com/uc.js" data-cbid="91229b76-132c-42e8-9021-9542287ad319" data-blockingmode="auto" type="text/javascript"></script>
  <script type="text/plain" data-cookieconsent="statistics" src="https://www.googletagmanager.com/gtag/js?id=G-R37SMGVBNC"></script>
  <script type="text/plain" data-cookieconsent="statistics">
    window.dataLayer = window.dataLayer || [];
    function gtag(){dataLayer.push(arguments);}
    gtag("js", new Date());
    gtag("config", "G-R37SMGVBNC");
  </script>
  <script type="text/plain" data-cookieconsent="marketing">(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({"gtm.start":
new Date().getTime(),event:"gtm.js"});var f=d.getElementsByTagName(s)[0],
j=d.createElement(s),dl=l!="dataLayer"?"&l="+l:"";j.async=true;j.src=
"https://www.googletagmanager.com/gtm.js?id="+i+dl;f.parentNode.insertBefore(j,f);
})(window,document,"script","dataLayer","GTM-KM9J5XC2");</script>
  <?php endif; ?>
  <meta charset="<?php bloginfo("charset"); ?>" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
  <?php wp_body_open(); ?>
  <?php if ($upsellio_load_public_tracking) : ?>
  <noscript data-cookieconsent="marketing"><iframe src="https://www.googletagmanager.com/ns.html?id=GTM-KM9J5XC2"
  height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>
  <?php endif; ?>
  <main style="max-width:760px;margin:80px auto;padding:0 16px;font-family:Arial,sans-serif;">
    <?php if (have_posts()) : ?>
      <?php while (have_posts()) : the_post(); ?>
        <article>
          <h1><?php the_title(); ?></h1>
          <?php the_content(); ?>
        </article>
      <?php endwhile; ?>
    <?php else : ?>
      <h1>Upsellio</h1>
      <p>Motyw aktywny. Ustaw stronę główną i landing w panelu WordPress.</p>
    <?php endif; ?>
  </main>
  <?php wp_footer(); ?>
</body>
</html>

