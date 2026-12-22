<?php
/**
 * Plugin Name: Upsellio – oferta i miasta
 * Description: Tytuły Rank Math, nagłówki i linki do usług w szablonie Upsellio.
 * Version: 1.1.4
 */
defined('ABSPATH') || exit;

if (!function_exists('ups_inline_submit_113')) require_once __DIR__.'/inline-contact.php';
// Remove only the promo wrapper adjacent to the shared v3 navigation.
function upsellio_public_layout_114($html) {
    if (strpos($html, '</body>') !== false && strpos($html,'wt-product.js')===false
        && rtrim((string)wp_parse_url($_SERVER['REQUEST_URI']??'',PHP_URL_PATH),'/')==='/realizacje') {
        $base=plugin_dir_url(__FILE__);
        $css='<link rel="stylesheet" href="'.esc_url($base.'wt-product.css').'">';
        $js='<script defer src="'.esc_url($base.'wt-product.js').'"></script>';
        $html=str_replace(['</head>','</body>'],[$css.'</head>',$js.'</body>'],$html);
    }
    if (strpos($html, '</body>') !== false && strpos($html,'studio-compare.js')===false
        && rtrim((string)wp_parse_url($_SERVER['REQUEST_URI']??'',PHP_URL_PATH),'/')==='/tworzenie-stron-internetowych') {
        $base=plugin_dir_url(__FILE__);
        $css='<link rel="stylesheet" href="'.esc_url($base.'studio-compare.css').'">';
        $js='<script defer src="'.esc_url($base.'studio-compare.js').'"></script>';
        $html=str_replace(['</head>','</body>'],[$css.'</head>',$js.'</body>'],$html);
    }
    if (strpos($html, '</body>') !== false && strpos($html,'salon-review.js')===false
        && rtrim((string)wp_parse_url($_SERVER['REQUEST_URI']??'',PHP_URL_PATH),'/')==='/marketing-meta-ads') {
        $base=plugin_dir_url(__FILE__);
        $html=str_replace('</body>','<script defer src="'.esc_url($base.'salon-review.js').'"></script></body>',$html);
    }
    if (strpos($html, '</body>') !== false && strpos($html,'visuals.js')===false
        && in_array(rtrim((string)wp_parse_url($_SERVER['REQUEST_URI']??'',PHP_URL_PATH),'/'),['/marketing-google-ads','/tworzenie-stron-internetowych','/realizacje','/blog'],true)) {
        $html=str_replace('</body>','<script defer src="'.esc_url(plugin_dir_url(__FILE__).'visuals.js').'"></script></body>',$html);
    }
    if (strpos($html,'</body>')!==false && strpos($html,'inline-contact.js')===false) {
        $html=str_replace('if(input.dataset.upsWebEnhanced)return;', 'if(input.dataset.upsWebEnhanced || ["cap-hero","cap-www","cap-fraza","cap-instagram"].includes(input.id))return;', $html);
        $base=plugin_dir_url(__FILE__);
        $css='<link rel="stylesheet" href="'.esc_url($base.'inline-contact.css').'">';
        $js='<script defer data-ajax="'.esc_url(admin_url('admin-ajax.php')).'" src="'.esc_url($base.'inline-contact.js').'"></script>';
        $html=str_replace(['</head>','</body>'],[$css.'</head>',$js.'</body>'],$html);
    }
    $from = strpos($html, '<div id="ups-v3-directory-promo"');
    if ($from === false) return $html;
    $to = strpos($html, '<header id="ups-v3-directory-nav"', $from);
    if ($to === false || $to - $from > 2200) return $html;
    $strip = substr($html, $from, $to - $from);
    if (strpos($strip, 'Bezpłatna diagnoza reklam i strony') === false || substr_count($strip,'</div>') !== 2) return $html;
    return substr($html, 0, $from).substr($html, $to);
}
add_action('plugins_loaded', static function () {
    if (is_admin() || wp_doing_ajax() || wp_doing_cron() || !defined('WP_USE_THEMES') || !WP_USE_THEMES
        || isset($_GET['rest_route']) || strpos($_SERVER['REQUEST_URI'] ?? '', '/wp-json/') === 0
        || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') return;
    ob_start('upsellio_public_layout_114');
}, -10000);
add_action('wp_head', static function () {
    echo '<style id="upsellio-hide-directory-promo">#ups-v3-directory-promo{display:none!important}</style>';
}, 99);
add_action('wp', static function () {
    if (is_admin() || is_feed() || is_embed() || !is_singular(['miasto','page']) || post_password_required()) return;
    $slug = get_post_field('post_name', get_queried_object_id());
    $copy = [
        'chorzow'=>['Google Ads i Meta Ads dla firm z Chorzowa','Jak zdobyć zapytania od firm w Chorzowie? Zobacz, jak łączymy reklamy w Google i na Facebooku ze stroną, która ułatwia porównanie ofert B2B.','W usługach B2B klient porównuje termin, zakres prac i koszt. Pokaż te informacje na stronie, zanim poprosisz go o dane do wyceny.'],
        'marketing-gniezno'=>['Google Ads i strony WWW dla firm z Gniezna','Prowadzisz gabinet lub firmę usługową w Gnieźnie? Sprawdź, jak połączyć kampanię Google Ads z rezerwacjami i mierzyć koszt umówionej wizyty.','W przypadku gabinetu warto policzyć koszt odbytej wizyty. Połącz zapytania telefoniczne i rezerwacje online z informacją, kto faktycznie przyszedł.'],
        'rumia'=>['Rumia – kampanie Google Ads dla dostawców B2B','Sprzedajesz wyposażenie sklepów? Sprawdź, jak kierować reklamy Google Ads do sieci handlowych i zbierać dane potrzebne do wyceny dostawy z Rumi.','Dostawca wyposażenia sklepów inaczej wycenia pojedynczy lokal i całą sieć. Zapytaj o liczbę placówek, termin montażu i zakres dostawy.'],
        'marketing-legionowo'=>['Legionowo – Google Ads dla firm technologicznych','Jak pozyskiwać klientów na oprogramowanie B2B w Legionowie? Połącz kampanie Google Ads z prezentacją produktu i sprawdź koszt rozmowy sprzedażowej.','W sprzedaży oprogramowania liczy się to, ile prezentacji prowadzi do oferty. Rozdziel zapytania o wdrożenie od pytań obecnych użytkowników o pomoc.'],
        'marketing-grodzisk-mazowiecki'=>['Google Ads dla firm z Grodziska Mazowieckiego','Pozyskuj zapytania o produkcję kontraktową. Zobacz, jak łączymy Google Ads z formularzem wyceny i pomiarem kosztu ofert dla firm z Grodziska Mazowieckiego.','Przy produkcji kontraktowej zapytaj o wielkość serii i specyfikację. Dzięki temu handlowiec od razu oceni, czy zamówienie pasuje do możliwości zakładu.'],
        'google-ads-chelm'=>['Google Ads Chełm – kampanie dla producentów B2B','Prowadzisz zakład w Chełmie? Sprawdź, jak dobrać frazy Google Ads do mocy produkcyjnych i ocenić, które zapytania prowadzą do rentownych zamówień.','Podziel kampanie według usług, na które masz wolne moce produkcyjne. Przy każdej wycenie zapisz źródło zapytania i przewidywaną marżę.'],
        'bilgoraj'=>['Meta Ads i Google Ads dla firm z Biłgoraja','Zobacz, jak reklamować meble na Facebooku i w Google. Porównaj koszt zapytań o pojedyncze produkty i wyposażenie całych obiektów w Biłgoraju.','Producent mebli może pokazać realizacje w Meta Ads, a w Google odpowiadać na zapytania o wycenę. Osobno licz koszt kontaktu z klientem detalicznym i inwestorem.'],
        'lodz'=>['Łódź – Google Ads dla logistyki i produkcji','Jak reklamować usługi logistyczne i produkcyjne w Łodzi? Sprawdź, jak dopasować frazy do obsługiwanych tras i mierzyć koszt zapytań o współpracę.','Przy sprzedaży usług transportowych oddziel pojedyncze przewozy od stałych zleceń. Trasa i częstotliwość dostaw pomogą ocenić wartość zapytania.'],
        'marketing-google-ads'=>['Prowadzenie kampanii Google Ads dla firm','Sprawdź, jak dobieramy frazy, planujemy budżet Google Ads i mierzymy koszt pozyskania klienta. Porozmawiaj z Upsellio o wycenie prowadzenia kampanii.'],
        'marketing-meta-ads'=>['Meta Ads – prowadzenie reklam na Facebooku i Instagramie','Zobacz, jak planujemy reklamy na Facebooku i Instagramie, testujemy kreacje i mierzymy sprzedaż oraz zapytania. Zapytaj o obsługę Meta Ads.'],
        'strony-firmowe'=>['Strony internetowe dla małych firm – projekt i wycena','Planujesz stronę dla firmy usługowej? Sprawdź, jak przedstawiamy ofertę, ułatwiamy kontakt i mierzymy zapytania z reklam. Poproś o wycenę strony.'],
        'oferta'=>['Oferta Upsellio – Google Ads, Meta Ads i strony WWW','Porównaj zakres obsługi kampanii Google Ads i Meta Ads oraz tworzenia stron firmowych. Wybierz usługi i zapytaj o budżet dla swojej firmy.'],
    ];
    $row = $copy[$slug] ?? null;
    if ($row) {
        foreach (['rank_math/frontend/title','pre_get_document_title'] as $hook) {
            add_filter($hook,static fn($old)=>$row[0],999);
        }
        add_filter('rank_math/frontend/description',static fn($old)=>$row[1],999);
    }
    if (!is_singular('miasto')) return;
    add_action('template_redirect',static function () use ($row,$slug) {
        ob_start(static function ($html) use ($row,$slug) {
            if (strpos($html,'class="city-h1"')===false) return $html;
            $html=preg_replace_callback('~(<h1 class="city-h1">)Marketing i strony WWW ([^<]+)</h1>~u',static function ($m) use ($row,$slug) {
                $name=html_entity_decode($m[2],ENT_QUOTES,'UTF-8');
                $title=$row[0]??(strpos($slug,'google-ads-')===0?'Google Ads – '.$name:$name.' – Google Ads, Meta Ads i strony WWW');
                return $m[1].esc_html($title).'</h1>';
            },$html,1)??$html;
            $intro=isset($row[2])?esc_html($row[2]).' ':'';
            $links='<a href="'.esc_url(home_url('/marketing-google-ads/')).'">Google Ads</a>, <a href="'.esc_url(home_url('/marketing-meta-ads/')).'">Meta Ads</a> i <a href="'.esc_url(home_url('/strony-firmowe/')).'">strony firmowe</a>';
            return preg_replace_callback('~<p class="city-lead">[^<]*</p>~u',static fn()=>'<p class="city-lead">'.$intro.'Pomagamy pozyskiwać klientów przez '.$links.'.</p>',$html,1)??$html;
        });
    },99);
});
