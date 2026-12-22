<?php
/**
 * Plugin Name: Upsellio – Ścieżki leadów
 * Version: 1.0.0
 */
namespace Upsellio\Visit;
defined('ABSPATH') || exit;
const META='_ups_visit_v1';
add_action('plugins_loaded',static function(){
    if (isset($_GET['rest_route']) || strpos($_SERVER['REQUEST_URI']??'', '/wp-json/')===0 || is_admin() || wp_doing_ajax() || wp_doing_cron() || !defined('WP_USE_THEMES') || !WP_USE_THEMES || ($_SERVER['REQUEST_METHOD']??'')!=='GET') return;
    ob_start(static function($html){
        $script='<script defer src="'.esc_url(plugin_dir_url(__FILE__).'visit.js').'"></script>';
        return str_replace('</body>',$script.'</body>',$html);
    });
},0);

function parse_rows($encoded){
    if (!is_string($encoded)||strlen($encoded)>5800) return [];
    $rows=json_decode((string)base64_decode($encoded,true),true,5);
    if (!is_array($rows)||count($rows)>75) return [];
    $out=[];
    foreach($rows as $r){
        if(!is_array($r)||!isset($r[0],$r[1],$r[2],$r[3],$r[4])||!is_int($r[0])||$r[0]<0||
           !is_string($r[1])||!preg_match('#^/[a-z0-9/-]{0,114}$#D',$r[1])||
           !in_array($r[2],['page','click','view'],true)||!is_string($r[3])||strlen($r[3])>280||!is_numeric($r[4]))continue;
        $label=sanitize_text_field($r[3]);
        if(!$label||preg_match('/@|\d[\d ()+-]{7,}|https?:/i',$label))continue;
        $out[]=[min($r[0],604800),$r[1],$r[2],$label,$r[2]==='view'?max(0,min(1800000,(int)$r[4])):0];
    }
    return $out;
}
add_action('upsellio_crm_contact_lead_created',static function($id){
    if(empty($_SERVER['HTTP_X_UPS_VISIT']) || get_post_type($id)!=='lead' ||
       !is_callable(['Upsellio_Website_Enquiries','allowed']) || !\Upsellio_Website_Enquiries::allowed('statistics')) return;
    $rows=parse_rows($_SERVER['HTTP_X_UPS_VISIT']);
    if(!$rows)return;
    if(add_post_meta($id,META,wp_slash(['at'=>time(),'rows'=>$rows,'optin'=>'v1']),true))
        wp_schedule_single_event(time()+30*DAY_IN_SECONDS,'ups_visit_expire',[(int)$id]);
},20);
add_action('ups_visit_expire',static function($id){delete_post_meta($id,META);});
function rows($id){
    $v=get_post_meta($id,META,true);
    return is_array($v)&&($v['at']??0)>time()-30*DAY_IN_SECONDS ? ($v['rows']??[]) : [];
}
function duration($ms){
    $s=(int)round($ms/1000);
    return $s>=60?intdiv($s,60).' min '.($s%60).' s':$s.' s';
}
function report($id){
    if(!current_user_can('manage_options'))return;
    $rows=rows($id);
    if(!$rows){echo '<p>Brak dołączonej historii lub minął okres przechowywania.</p>';return;}
    $pages=[];$sections=[];$clicks=0;$steps=[];
    foreach($rows as [$t,$path,$kind,$title,$ms]){
        $pages[$path]=($pages[$path]??0)+$ms;
        if($kind==='click')$clicks++;
        if($kind==='view'){
            $key=$path.' · '.$title;
            $sections[$key]=($sections[$key]??0)+$ms;
        }
        $last=count($steps)-1;
        if($kind==='view'&&$last>=0&&$steps[$last][1]===$path&&$steps[$last][2]===$kind&&$steps[$last][3]===$title)$steps[$last][4]+=$ms;
        else $steps[]=[$t,$path,$kind,$title,$ms];
    }
    arsort($sections);arsort($pages);
    echo '<div style="background:white;padding:18px;border-left:4px solid #08795c;overflow-wrap:anywhere"><h2>'.esc_html(duration(array_sum($pages))).' aktywności · '.count($pages).' stron · kliknięcia '.(int)$clicks.'</h2>';
    $top=array_key_first($sections);
    if($top&&$sections[$top]>=5000){
        echo '<p><strong>Najdłużej na ekranie</strong> '.esc_html($top.' ('.duration($sections[$top]).')').'</p>';
        $question='Który obszar chciałby Pan omówić w pierwszej kolejności?';
        foreach(['cennik|budżet|koszt|kalkulator'=>'Jaki koszt pozyskania klienta pozwala utrzymać oczekiwaną marżę?',
        'google-ads'=>'Jakie zapytania z Google najczęściej kończą się sprzedażą?',
        'meta-ads'=>'Które reklamy na Facebooku lub Instagramie przyniosły wartościowe zapytania?',
        'tworzenie-stron'=>'Co odwiedzający powinni zrobić po wejściu na stronę?',
        'realizacje'=>'Który przykład najlepiej oddaje cel projektu?'] as $pattern=>$q){
            if(preg_match('/'.$pattern.'/iu',$top)){$question=$q;break;}
        }
        echo '<p><strong>Propozycja pytania</strong> '.esc_html($question).'</p>';
    }
    echo '<p>Szacowany czas widoczności w aktywnej karcie. Pomiar zatrzymuje się po 30 s bezczynności. Ostatnie zdarzenia przed zgłoszeniem, maksymalnie 75. Kliknięcie telefonu nie potwierdza rozmowy.</p>';
    foreach(['Strony'=>$pages,'Sekcje'=>$sections] as $name=>$list){
        echo '<details open><summary><b>'.$name.'</b></summary>';
        foreach($list as $k=>$v)echo '<p><meter min="0" max="'.max(1,max($list)).'" value="'.$v.'"></meter> <b>'.esc_html(duration($v)).'</b> '.esc_html($k).'</p>';
        echo '</details>';
    }
    echo '<h3>Przebieg wizyty</h3><table class="widefat striped"><thead><tr><th>Od startu</th><th>Strona</th><th>Działanie</th><th>Czas</th></tr></thead><tbody>';
    foreach($steps as [$t,$p,$k,$label,$ms]){
        echo '<tr><td>+'.esc_html(duration($t*1000)).'</td><td>'.esc_html($p).'</td><td>'.($k==='click'?'<b>Kliknięcie</b> · ':'').esc_html($label).'</td><td>'.($ms?esc_html(duration($ms)):'—').'</td></tr>';
    }
    echo '</tbody></table><p><b>Zapisano zgłoszenie</b> · '.esc_html(get_the_date('d.m.Y H:i',$id)).'</p></div>';
}
add_action('add_meta_boxes_lead',static function(){
    if(current_user_can('manage_options'))add_meta_box('ups-visit','Przed rozmową · ścieżka wizyty',static function($p){report($p->ID);},'lead','normal','high');
});
add_action('admin_menu',static function(){
    add_menu_page('Ścieżki leadów','Ścieżki leadów','manage_options','ups-visits',__NAMESPACE__.'\\panel','dashicons-chart-area',28);
},1200);
function panel(){
    if(!current_user_can('manage_options'))return;
    $page=max(1,absint($_GET['paged']??1));
    echo '<div class="wrap" style="max-width:1050px"><h1>Ścieżki leadów</h1><p>Rozwiń zgłoszenie, aby przygotować się do rozmowy. Historia jest opcjonalna i dostępna przez 30 dni.</p>';
    $q=new \WP_Query(['post_type'=>'lead','post_status'=>['publish','private','draft','pending'],'posts_per_page'=>20,'paged'=>$page,'orderby'=>'date','order'=>'DESC']);
    if(!$q->posts)echo '<p>Brak zgłoszeń.</p>';
    foreach($q->posts as $p){
        $id=$p->ID;$r=rows($id);
        echo '<details style="margin:10px 0;background:white;padding:16px;border:1px solid #dce3e1;border-radius:10px"><summary style="cursor:pointer;font-size:15px"><b>'.esc_html(get_the_title($p)).'</b> · '.esc_html(get_the_date('d.m.Y H:i',$p)).' · '.($r?esc_html(duration(array_sum(array_column($r,4)))).' aktywności':'Brak historii').'</summary>';
        echo '<p>'.esc_html(implode(' · ',array_filter(array_map(static function($key)use($id){return get_post_meta($id,'_upsellio_lead_'.$key,true);},['service','email','phone'])))).' <a href="'.esc_url(admin_url('post.php?post='.$id.'&action=edit')).'">Otwórz zgłoszenie</a></p>';
        report($id);echo '</details>';
    }
    echo wp_kses_post(paginate_links(['base'=>admin_url('admin.php?page=ups-visits&paged=%#%'),'format'=>'','current'=>$page,'total'=>$q->max_num_pages])?:'');
    echo '</div>';
}
