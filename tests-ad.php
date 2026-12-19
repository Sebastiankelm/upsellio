<?php
define('ABSPATH',__DIR__);define('ARRAY_A','ARRAY_A');
function add_action(...$a){}function add_filter(...$a){}
function get_option($k,$d=''){return $k==='ups_ad_db_v1'?1:$d;}
function current_datetime(){return new DateTimeImmutable();}
function current_user_can($c){return true;}
function selected($a,$b,$c){return $a==$b?'selected':'';}
function esc_attr($x){return htmlspecialchars($x);}
function esc_html($x){return htmlspecialchars($x);}
function admin_url($p){return '/wp-admin/'.$p;}
function esc_url($p){return $p;}
function number_format_i18n($v,$d=0){return number_format($v,$d);}
function wp_json_encode($v){return json_encode($v);}
function get_posts($q){return [10,9,8,7];}
function update_meta_cache(...$a){}
function get_post_meta($id,$k,$single){
 if($k==='_ups_web_test')return $id===7?'1':'0';
 if($k==='_ups_web_lead')return $id===8?81:80;
 if($k==='_ups_web_utm_source')return 'google';
 if($k==='_ups_web_utm_medium')return 'cpc';
 if($k==='_ups_web_utm_campaign')return 'test';
 if($k==='_upsellio_lead_close_value')return 3000;
 return '';
}
function get_the_date(...$a){return '2026-12-19';}
function get_post_status($id){return 'private';}
function get_post_type($id){return 'lead';}
function wp_get_object_terms($id,...$a){return [$id===80?'won':'new'];}
class DB{
 public $prefix='wp_';
 function prepare($sql,...$a){return $sql;}
 function get_results(...$a){return [['day'=>'2026-12-19','attrs'=>json_encode(['device'=>'mobile','source'=>'google','medium'=>'cpc','campaign'=>'test']),'event'=>'view','hits'=>12]];}
}
$wpdb=new DB;
require 'wp-content/themes/upsellio/inc/crm-app/core.php';
$r=ups_ad_report(30,'campaign');echo json_encode($r['all']);
if($r['all']['leads']!==3||$r['all']['unique']!==2||$r['all']['won']!==1||$r['all']['value']!=3000||$r['tests']!==1||count($r['rows'])!==1)throw new RuntimeException('metrics');
ob_start();ups_ad_panel();$html=ob_get_clean();if(strpos($html,'google / cpc / test')===false||strpos($html,'50.0%')===false)throw new RuntimeException('render');
echo " Dashboard passed";