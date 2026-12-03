<?php
/*
Template Name: Upsellio - Tworzenie Stron
Template Post Type: page
*/
if (!defined("ABSPATH")) {
    exit;
}

add_filter("pre_get_document_title", static function ($title) {
    return is_page_template("page-tworzenie-stron-internetowych.php") ? "Tworzenie stron internetowych dla firm | Upsellio" : $title;
});

add_action("wp_head", static function () {
    if (!is_page_template("page-tworzenie-stron-internetowych.php")) return;

    $url = function_exists("upsellio_get_websites_page_url") ? (string) upsellio_get_websites_page_url() : "";
    echo '<meta name="description" content="Tworzenie stron internetowych dla małych firm i usług lokalnych. Strony i landing pages pod konwersję, SEO i kampanie reklamowe. Bezpłatna analiza.">' . "\n";
    echo '<meta property="og:title" content="Tworzenie stron internetowych dla firm | Upsellio">' . "\n";
    echo '<meta property="og:description" content="Strony internetowe i landing pages pod konwersję, SEO oraz kampanie reklamowe dla małych firm, usług lokalnych i e-commerce.">' . "\n";
    echo '<meta property="og:type" content="website">' . "\n";
    echo '<meta property="og:url" content="' . esc_url($url) . '">' . "\n";
    $og_image = function_exists("upsellio_get_default_og_image_url") ? upsellio_get_default_og_image_url() : "";
    if ($og_image !== "") {
        echo '<meta property="og:image" content="' . esc_url($og_image) . '">' . "\n";
        echo '<meta name="twitter:image" content="' . esc_url($og_image) . '">' . "\n";
    }
    echo '<meta name="twitter:card" content="summary_large_image">' . "\n";
    echo '<link rel="canonical" href="' . esc_url($url) . '">' . "\n";
}, 1);

get_header();

// The schema below runs outside the wp_head callback, so resolve its URL in template scope.
$url = function_exists("upsellio_get_websites_page_url") ? (string) upsellio_get_websites_page_url() : "";
if ($url === "") {
    $url = (string) get_permalink();
}

$front_page_sections = function_exists("upsellio_get_front_page_content_config") ? upsellio_get_front_page_content_config() : [];
$contact_phone = function_exists("upsellio_get_contact_phone")
    ? upsellio_get_contact_phone()
    : trim((string) ($front_page_sections["contact_phone"] ?? "+48 575 522 595"));
$contact_email = trim((string) ($front_page_sections["contact_email"] ?? "kontakt@upsellio.pl"));
$contact_email_href = function_exists("upsellio_get_mailto_href") ? upsellio_get_mailto_href($contact_email) : ("mailto:" . $contact_email);
$contact_email_display = function_exists("upsellio_obfuscate_email_address") ? upsellio_obfuscate_email_address($contact_email) : $contact_email;
$offer_url = function_exists("upsellio_get_offer_page_url") ? (string) upsellio_get_offer_page_url() : "";
$google_ads_url = function_exists("upsellio_get_google_ads_page_url") ? (string) upsellio_get_google_ads_page_url() : "";
$meta_ads_url = function_exists("upsellio_get_meta_ads_page_url") ? (string) upsellio_get_meta_ads_page_url() : "";


$url = home_url('/tworzenie-stron-internetowych/');
$web_services = [
    'Sklep internetowy' => 'sklepy-woocommerce',
    'Strona firmowa' => 'strony-firmowe',
    'Landing page' => 'landing-pages',
];
$service_link = static function ($label) use ($web_services) {
    $page = get_page_by_path($web_services[$label] ?? '');
    if ($page instanceof WP_Post && $page->post_status === 'publish') {
        return '<a class="usr-service-link" href="' . esc_url(get_permalink($page)) . '">Poznaj zakres usługi →</a>';
    }
    return '';
};
$faq_items = [
    ["question" => "Czy sam dodam produkty i zmienię ceny?", "answer" => "Tak. Strona lub sklep powstaje na WordPressie z prostym panelem. Zmienisz produkty, ceny, menu czy zdjęcia bez programisty."],
    ["question" => "Czy piszesz teksty?", "answer" => "Tak, teksty są w cenie. Ty opowiadasz o swoich produktach, ja zamieniam to w przekaz, który sprzedaje."],
    ["question" => "Mam już stronę. Muszę robić nową?", "answer" => "Nie zawsze. Czasem wystarczy poprawić ofertę, przyciski i koszyk. Na rozmowie powiem, co ma większy sens."],
    ["question" => "Czy zrobisz też reklamy do sklepu?", "answer" => "Tak. Strona i reklamy od jednej osoby to spójny przekaz od reklamy aż do koszyka."],
];
?>
<style id="upsellio-service-reference">
.usr,.usr *{box-sizing:border-box}.usr{background:#fff;color:#0f1115;font:400 16px/1.6 'DM Sans',sans-serif;overflow-wrap:break-word}.usr section{padding:96px 0;scroll-margin-top:90px}.usr .usr-hero{padding:56px 0 96px;background:#effaf7}.usr .usr-wrap{width:100%;max-width:1160px;margin:0 auto;padding:0 24px}.usr h1,.usr h2,.usr h3{font-family:'Bricolage Grotesque',sans-serif;color:inherit;font-weight:800;letter-spacing:-.03em;margin:0;max-width:none}.usr h1{font-size:clamp(38px,4.6vw,58px);line-height:1.03;letter-spacing:-.035em;margin:0 0 24px}.usr h1 span{color:#06745f}.usr h2{font-size:clamp(30px,3.4vw,42px);line-height:1.08;max-width:24ch;margin:0 0 40px}.usr h3{font-size:21px;line-height:1.25;letter-spacing:-.01em;font-weight:700;margin:18px 0 6px}.usr p{margin:0;color:#3a3d44;font-size:15px}.usr .usr-lead{font-size:19px;max-width:54ch;margin:0 0 28px}.usr .usr-eyebrow{font-size:14px;color:#06745f;font-weight:700;margin:0 0 12px}.usr .usr-intro{font-size:17px;color:#5f636b;margin:-28px 0 40px;max-width:60ch}.usr .usr-flex{display:flex;flex-wrap:wrap;gap:64px;align-items:center}.usr .usr-copy{flex:1 1 500px;min-width:0}.usr .usr-preview{flex:1 1 420px;min-width:0}.usr .usr-crumb{display:flex;align-items:center;gap:8px;font-size:14px;margin-bottom:24px;color:#5f636b}.usr .usr-crumb a{color:#5f636b}.usr .usr-crumb span:last-child{color:#06745f;font-weight:600}.usr .usr-hero .usr-copy>.usr-icon{width:52px;height:52px;background:#fff;margin:0 0 20px}.usr .usr-icon{width:44px;height:44px;flex:0 0 44px;border-radius:12px;background:#dff5ef;color:#06745f;display:grid;place-items:center}.usr .usr-check{display:flex;flex-wrap:wrap;gap:10px 24px;list-style:none;padding:0;margin:0 0 32px;font-size:15px;font-weight:600}.usr .usr-check li{display:flex;gap:8px;align-items:center;margin:0;padding:0}.usr .usr-check svg{width:18px;height:18px;flex:0 0 18px;color:#06745f;stroke-width:2.6}.usr .usr-buttons{display:flex;flex-wrap:wrap;gap:12px}.usr .usr-btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;min-height:54px;border-radius:999px;border:1.5px solid #d8dde3;background:#fff;color:#0f1115;padding:0 26px;font:700 16px/1.35 'DM Sans',sans-serif;text-decoration:none;transition:transform .18s,background .18s}.usr .usr-btn svg{width:18px;height:18px}.usr .usr-btn:hover{transform:translateY(-1px);border-color:#06745f}.usr .usr-primary{background:#06745f;color:#fff;border-color:#06745f}.usr .usr-primary:hover{background:#055e4d;color:#fff}.usr .usr-mint{background:#0bb39c;border-color:#0bb39c;color:#0f1115}.usr .usr-mint:hover{background:#7fe3d2}.usr .usr-grid{display:grid;gap:16px;grid-template-columns:repeat(auto-fit,minmax(min(280px,100%),1fr))}.usr .usr-problems{grid-template-columns:repeat(auto-fit,minmax(min(240px,100%),1fr))}.usr .usr-card{border:1px solid #e3e6ea;border-radius:20px;background:#fff;padding:28px;height:100%;box-shadow:none}.usr .usr-card-top{display:flex;align-items:flex-start;justify-content:space-between}.usr .usr-problems h3{font-size:19px}.usr .usr-problems .usr-icon{background:#fff4e5;color:#b54708}.usr .usr-num{font:800 28px/1.2 'Bricolage Grotesque',sans-serif;color:#d5d9de}.usr .usr-scope .usr-card{display:flex;align-items:flex-start;gap:14px}.usr .usr-scope h3{font-size:19px;margin:0 0 6px}.usr .usr-soft{background:#f5f6f8}.usr .usr-cross{margin-top:24px;padding:18px 22px;background:#f5f6f8;border-radius:16px;display:flex;gap:12px;align-items:center;font-size:15px;color:#3a3d44}.usr .usr-cross svg{flex:0 0 18px;color:#06745f}.usr a:not(.usr-btn){text-underline-offset:3px}.usr .usr-cross a{color:#06745f;font-weight:700}.usr .usr-dark{background:#0f1115;color:#fff;padding:88px 0}.usr .usr-dark h2{color:#fff;margin-bottom:24px}.usr .usr-dark p{color:#c4c8ce}.usr .usr-dark .usr-eyebrow{color:#7fe3d2}.usr .usr-dark .usr-flex{gap:40px}.usr .usr-dark .usr-dark-card{background:#1a1e25;border:1px solid #2a2f38;border-radius:24px;padding:36px;flex:1 1 420px;min-width:0}.usr .usr-dark-card h3{margin:0 0 12px;color:#fff}.usr .usr-dark-card p{font-size:17px;margin-bottom:20px}.usr .usr-dark-card a{color:#7fe3d2;font-weight:700}.usr .usr-pricing{display:flex;flex-wrap:wrap;gap:24px;align-items:stretch}.usr .usr-price{flex:1 1 400px;min-width:0;background:#0f1115;color:#fff;border-radius:28px;padding:40px;display:flex;flex-direction:column;gap:16px}.usr .usr-price .usr-eyebrow{align-self:flex-start;border-radius:999px;background:#1f2a2a;color:#7fe3d2;padding:6px 12px;font-size:13px;margin:0}.usr .usr-price-value{font:800 clamp(44px,4.4vw,56px)/1 'Bricolage Grotesque',sans-serif;letter-spacing:-.03em}.usr .usr-price-value small{font:500 18px/1.4 'DM Sans',sans-serif;color:#c4c8ce;letter-spacing:0}.usr .usr-price p{color:#c4c8ce;font-size:16px}.usr .usr-price .usr-check{display:flex;flex-direction:column;gap:10px;border-top:1px solid #2a2f38;padding-top:20px;margin:8px 0}.usr .usr-price .usr-check svg{color:#0bb39c}.usr .usr-price .usr-btn{align-self:flex-start;margin-top:auto;min-height:52px}.usr .usr-steps{flex:1 1 460px;min-width:0;background:#f5f6f8;border-radius:28px;padding:40px}.usr .usr-steps ol{list-style:none;margin:0;padding:0;display:flex;flex-direction:column;gap:28px}.usr .usr-steps li{display:flex;gap:16px;align-items:flex-start;margin:0;padding:0}.usr .usr-step-num{display:grid;place-items:center;border:1.5px solid #d8dde3;background:#fff;width:40px;height:40px;border-radius:50%;flex:0 0 40px;font:800 16px 'Bricolage Grotesque',sans-serif}.usr .usr-steps li:first-child .usr-step-num{background:#0bb39c;border-color:#0bb39c}.usr .usr-steps h3{font-size:18px;margin:6px 0}.usr .usr-faq{display:flex;flex-wrap:wrap;gap:56px}.usr .usr-faq-left{flex:1 1 300px;min-width:0}.usr .usr-faq-left h2{max-width:14ch}.usr .usr-faq-help{display:flex;align-items:flex-start;gap:14px;background:#effaf7;border-radius:20px;padding:24px;margin-top:-16px}.usr .usr-faq-help .usr-icon{background:#fff}.usr .usr-faq-help h3{font-size:17px;margin:0 0 6px}.usr .usr-faq-help a{display:inline-block;color:#0f1115;font-size:17px;font-weight:700;margin-top:8px}.usr .usr-faq-list{flex:2 1 520px;min-width:0;border-top:1px solid #e3e6ea}.usr details{border:0;border-bottom:1px solid #e3e6ea;padding:0;margin:0;background:transparent;border-radius:0;box-shadow:none}.usr summary{display:flex;align-items:center;justify-content:space-between;gap:16px;padding:22px 0;font-size:18px;font-weight:700;list-style:none;cursor:pointer}.usr summary::-webkit-details-marker{display:none}.usr summary:after{content:'+';display:grid;place-items:center;width:32px;height:32px;flex:0 0 32px;border-radius:50%;background:#f5f6f8;font:400 20px 'DM Sans',sans-serif;transition:transform .2s}.usr details[open] summary:after{transform:rotate(45deg);background:#dff5ef}.usr details p{margin:0 0 22px;font-size:16px;max-width:62ch}.usr .usr-cta{text-align:center}.usr .usr-cta h2{max-width:24ch;margin:0 auto 16px}.usr .usr-cta p{font-size:18px;margin:0 auto 28px;max-width:58ch}.usr .usr-cta .usr-buttons{justify-content:center}.usr :is(a,summary):focus-visible{outline:3px solid #0bb39c;outline-offset:3px}.usr .usr-mock{background:white;border:1px solid #d5efe8;border-radius:28px;padding:32px;box-shadow:0 24px 48px rgba(15,17,21,.08);display:flex;flex-direction:column;gap:16px}.usr .usr-search{display:flex;align-items:center;gap:12px;border:1px solid #e3e6ea;border-radius:999px;padding:14px 20px}.usr .usr-ad{border:1px solid #e3e6ea;border-radius:16px;padding:20px}.usr .usr-ad small{color:#5f636b;display:block;font-size:13px}.usr .usr-ad strong{display:block;font-size:18px;color:#1a0dab;margin:5px 0}.usr .usr-mock-caption{font-size:13px;color:#5f636b}.usr .usr-mock-head{display:flex;gap:12px;align-items:center}.usr .usr-mock-head small{display:block;color:#5f636b}.usr .usr-avatar{width:44px;height:44px;border-radius:50%;background:#dff5ef;display:grid;place-items:center;color:#06745f;font-weight:800}.usr .usr-mock-photo{min-height:184px;background:#dff5ef;border:1px dashed #a9d4ca;border-radius:14px;display:grid;place-items:center;text-align:center;color:#06745f;padding:20px;font-size:15px}.usr .usr-mock-bottom{display:flex;justify-content:space-between;align-items:center;background:#f5f6f8;padding:14px;border-radius:12px;gap:12px}.usr .usr-fake{display:inline-flex;padding:8px 14px;border-radius:8px;background:#e3e6ea;font-size:14px;font-weight:700}.usr .usr-web-mock{display:grid;grid-template-columns:1fr 1fr;gap:18px;background:#effaf7;border-radius:12px;padding:20px}.usr .usr-web-mock h3{margin:0 0 12px;font-size:22px}.usr .usr-web-mock .usr-fake{margin-top:14px;background:#06745f;color:#fff}.usr .usr-web-mock .usr-mock-photo{min-height:156px}.usr .usr-preview .usr-check{margin:0;gap:8px 16px;font-size:13px}
@media(max-width:720px){.usr section{padding:64px 0}.usr .usr-hero{padding:40px 0 64px}.usr .usr-dark{padding:64px 0}.usr .usr-wrap{padding:0 20px}.usr .usr-flex,.usr .usr-faq{gap:32px}.usr .usr-price,.usr .usr-steps,.usr .usr-card,.usr .usr-mock,.usr .usr-dark-card{padding:24px}.usr .usr-web-mock{grid-template-columns:1fr}.usr .usr-buttons a{width:100%}.usr .usr-intro{margin:-20px 0 28px}.usr h2{margin-bottom:32px}}@media(prefers-reduced-motion:reduce){.usr *{transition:none!important}}
.usr .usr-service-link{display:inline-flex;margin-top:16px;color:#06745f;font-weight:700;min-height:44px;align-items:center}.usr .usr-card a:focus-visible{outline:2px solid #06745f;outline-offset:3px}
</style>
<main class="usr usr-web" id="upsellio-service-reference-main">
<section class="usr-hero" id="start"><div class="usr-wrap usr-flex"><div class="usr-copy"><nav class="usr-crumb" aria-label="Okruszki"><a href="<?php echo esc_url(home_url('/')); ?>">Strona główna</a><span aria-hidden="true">›</span><span>Strony i sklepy</span></nav><span class="usr-icon"><svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 5h16v14H4zM4 9h16M9 9v10"/></svg></span><h1>Strony i sklepy internetowe dla <span>małych firm</span>.</h1><p class="usr-lead">Robię strony i sklepy internetowe dla małych firm z jasną ofertą i prostą drogą do zamówienia lub telefonu. Teksty, podstawowe SEO i panel do edycji w cenie.</p><ul class="usr-check"><li><svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12 4 4L19 6"/></svg>Teksty w cenie</li><li><svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12 4 4L19 6"/></svg>Sam edytujesz produkty i ceny</li><li><svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12 4 4L19 6"/></svg>Bez abonamentu za sam WordPress</li></ul><div class="usr-buttons"><a class="usr-btn usr-primary" href="<?php echo esc_url(home_url('/kontakt/')); ?>" data-cta="web-hero-diagnosis" data-cta-section="hero" data-cta-position="primary">Umów bezpłatną diagnozę <svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"/></svg></a><a class="usr-btn " href="#cena">Zobacz cennik</a></div></div><div class="usr-preview" aria-label="Przykładowa makieta"><div class="usr-mock"><div class="usr-search"><svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 5h16v14H4zM4 9h16M9 9v10"/></svg>twojsklep.pl</div><div class="usr-web-mock"><div><h3>Ręcznie robione świece sojowe</h3><p>Naturalne zapachy, pakowane na prezent. Wysyłka w 24h.</p><span class="usr-fake">Zobacz kolekcję</span></div><div class="usr-mock-photo"><svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3c2 3 4 4.5 4 8a4 4 0 0 1-8 0c0-2 1-3 2-4 0 2 1 3 2 3 0-2 1-4 0-7zM9 21h6"/></svg>Świeca „Las”</div></div><ul class="usr-check"><li><svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12 4 4L19 6"/></svg>Jasna oferta</li><li><svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12 4 4L19 6"/></svg>Opinie klientów</li><li><svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12 4 4L19 6"/></svg>Szybki koszyk</li></ul></div></div></div></section>
<section id="dla-kogo"><div class="usr-wrap"><p class="usr-eyebrow">Dla kogo</p><h2>Co jest Ci potrzebne?</h2><div class="usr-grid usr-audience"><article class="usr-card"><div class="usr-card-top"><span class="usr-icon"><svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="20" r="1.5"/><circle cx="18" cy="20" r="1.5"/><path d="M3 4h2l2.5 11h11L21 8H6.5"/></svg></span></div><div><h3>Sklep internetowy</h3><p>Dla marek sprzedających produkty online. Zarządzanie katalogiem, płatnościami i zamówieniami.</p><?php echo $service_link('Sklep internetowy'); ?></div></article><article class="usr-card"><div class="usr-card-top"><span class="usr-icon"><svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 21s7-6 7-11a7 7 0 1 0-14 0c0 5 7 11 7 11z"/><circle cx="12" cy="10" r="2.5"/></svg></span></div><div><h3>Strona firmowa</h3><p>Dla lokali i usług: oferta, menu lub cennik, opinie, mapa dojazdu i szybki kontakt.</p><?php echo $service_link('Strona firmowa'); ?></div></article><article class="usr-card"><div class="usr-card-top"><span class="usr-icon"><svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3c2 3 4 4.5 4 8a4 4 0 0 1-8 0c0-2 1-3 2-4 0 2 1 3 2 3 0-2 1-4 0-7zM9 21h6"/></svg></span></div><div><h3>Landing page</h3><p>Jedna strona pod jedną ofertę lub promocję. Dla konkretnej kampanii, produktu lub usługi.</p><?php echo $service_link('Landing page'); ?></div></article></div><div class="usr-cross"><svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"/></svg><span>Masz już stronę lub sklep i chcesz więcej zamówień? Zacznij od <a href="<?php echo esc_url(home_url('/kontakt/')); ?>">bezpłatnej diagnozy →</a></span></div></div></section>
<div id="problemy" style="scroll-margin-top:90px" aria-hidden="true"></div>
<section id="zakres"><div class="usr-wrap"><p class="usr-eyebrow">Zakres</p><h2>Co dostajesz</h2><p class="usr-intro">Zakres wspólny dla projektów, niezależnie od wybranego typu strony.</p><div class="usr-grid usr-scope"><article class="usr-card"><div class="usr-card-top"><span class="usr-icon"><svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg></span></div><div><h3>Analiza</h3><p>Kim jest Twój klient i co ma go przekonać do zakupu.</p></div></article><article class="usr-card"><div class="usr-card-top"><span class="usr-icon"><svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 4h16v16H4zM8 8h8M8 12h8M8 16h4"/></svg></span></div><div><h3>Teksty sprzedażowe</h3><p>Nagłówki, opisy oferty i produktów, przyciski, FAQ.</p></div></article><article class="usr-card"><div class="usr-card-top"><span class="usr-icon"><svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 5h16v14H4zM4 9h16M9 9v10"/></svg></span></div><div><h3>Projekt i wdrożenie</h3><p>WordPress lub WooCommerce, dopasowany do Twojej marki.</p></div></article><article class="usr-card"><div class="usr-card-top"><span class="usr-icon"><svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 3v18h18M7 15l4-4 4 3 5-7"/></svg></span></div><div><h3>Wersja na telefon</h3><p>Wygodne zakupy i szybkie ładowanie na każdym ekranie.</p></div></article><article class="usr-card"><div class="usr-card-top"><span class="usr-icon"><svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12 4 4L19 6"/></svg></span></div><div><h3>SEO i pomiar</h3><p>Podstawowe SEO oraz pomiar zamówień i formularzy.</p></div></article><article class="usr-card"><div class="usr-card-top"><span class="usr-icon"><svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 4h16v16H4zM8 8h8M8 12h8M8 16h4"/></svg></span></div><div><h3>Panel do edycji</h3><p>Sam zmieniasz produkty, ceny, menu i zdjęcia.</p></div></article></div></div></section>
<div id="realizacje" class="usr-wrap"><div class="usr-cross"><span>Chcesz ocenić styl i zakres projektów? <a href="<?php echo esc_url(home_url('/portfolio/')); ?>">Zobacz portfolio →</a></span></div></div>
<section id="cena"><div class="usr-wrap usr-pricing"><div class="usr-price" id="cennik"><p class="usr-eyebrow">Cennik</p><div class="usr-price-value">od 4 000 zł <small>jednorazowo</small></div><p>Cena zależy od liczby podstron, funkcjonalności i integracji. Szczegółowy zakres i koszty ustalamy przed rozpoczęciem.</p><ul class="usr-check"><li><svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12 4 4L19 6"/></svg>Teksty i projekt</li><li><svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12 4 4L19 6"/></svg>Wersja na telefon i SEO</li><li><svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12 4 4L19 6"/></svg>Szkolenie z edycji panelu</li></ul><a class="usr-btn usr-mint" href="<?php echo esc_url(home_url('/kontakt/')); ?>">Zapytaj o wycenę<svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"/></svg></a></div><div class="usr-steps" id="proces"><p class="usr-eyebrow">Jak zaczynamy</p><ol><li><span class="usr-step-num">1</span><div><h3>Rozmowa i zakres</h3><p>Ustalamy, co sprzedajesz, komu i co ma się znaleźć na stronie.</p></div></li><li><span class="usr-step-num">2</span><div><h3>Teksty i projekt</h3><p>Akceptujesz strukturę, treści i projekt przed wdrożeniem.</p></div></li><li><span class="usr-step-num">3</span><div><h3>Wdrożenie i start</h3><p>Testuję działanie i przekazuję dostęp oraz instrukcję obsługi.</p></div></li></ol></div></div></section>
<section id="faq"><div class="usr-wrap usr-faq"><div class="usr-faq-left"><h2>Częste pytania</h2><div class="usr-faq-help"><span class="usr-icon"><svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2z"/></svg></span><div><h3>Nie ma tu Twojego pytania?</h3><p>Zadzwoń, odbieram osobiście, pn–pt 9–17.</p><a href="tel:<?php echo esc_attr(preg_replace('/\s+/', '', $contact_phone)); ?>"><?php echo esc_html($contact_phone); ?></a></div></div></div><div class="usr-faq-list"><?php foreach ($faq_items as $faq_item): ?><details><summary><?php echo esc_html($faq_item['question']); ?></summary><p><?php echo esc_html($faq_item['answer']); ?></p></details><?php endforeach; ?></div></div></section>

<div id="kontakt" style="scroll-margin-top:90px" aria-hidden="true"></div>
</main>

<?php if (!empty($faq_items)) : ?>
<script type="application/ld+json">
<?php
echo wp_json_encode([
    "@context" => "https://schema.org",
    "@type" => "FAQPage",
    "mainEntity" => array_map(static function ($faq_item) {
        return [
            "@type" => "Question",
            "name" => (string) $faq_item["question"],
            "acceptedAnswer" => [
                "@type" => "Answer",
                "text" => (string) $faq_item["answer"],
            ],
        ];
    }, $faq_items),
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
?>
</script>
<script type="application/ld+json">
<?php
echo wp_json_encode([
    "@context" => "https://schema.org",
    "@type" => "BreadcrumbList",
    "itemListElement" => [
        ["@type" => "ListItem", "position" => 1, "name" => "Strona główna", "item" => home_url("/")],
        ["@type" => "ListItem", "position" => 2, "name" => "Tworzenie stron internetowych", "item" => $url],
    ],
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
?>
</script>
<script type="application/ld+json">
<?php
echo wp_json_encode([
    "@context" => "https://schema.org",
    "@type" => "ProfessionalService",
    "name" => "Upsellio - tworzenie stron internetowych",
    "url" => $url,
    "email" => $contact_email,
    "telephone" => $contact_phone,
    "description" => "Tworzenie stron internetowych, landing pages i optymalizacja konwersji dla małych firm, usług lokalnych i e-commerce.",
    "areaServed" => "PL",
    "serviceType" => "Web Design and Development",
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
?>
</script>
<?php endif; ?>
<?php
if (function_exists("upsellio_render_service_schema")) {
    upsellio_render_service_schema(
        "Tworzenie stron internetowych dla firm",
        "Tworzenie stron internetowych, landing pages i optymalizacja konwersji dla małych firm, usług lokalnych i e-commerce.",
        "/tworzenie-stron-internetowych/",
        "Web Design and Development"
    );
}
?>



<?php
get_footer(null, ['reference_cta' => home_url('/kontakt/')]);
