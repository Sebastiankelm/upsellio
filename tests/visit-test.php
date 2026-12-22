<?php
define('ABSPATH',1);define('DAY_IN_SECONDS',86400);
function add_action($n,$cb){$GLOBALS['hooks'][$n]=$cb;}
function sanitize_text_field($s){return strip_tags($s);}
function esc_html($s){return htmlspecialchars($s);}
function get_post_type($id){return 'lead';}
function current_user_can($c){return true;}
function get_the_date(...$a){return 'test';}
function wp_slash($x){return $x;}
function add_post_meta($id,$key,$data){$GLOBALS['data']=$data;return true;}
function get_post_meta(...$args){return $GLOBALS['data'];}
function wp_schedule_single_event(...$a){$GLOBALS['expiry']=$a;}
class Upsellio_Website_Enquiries{static function allowed($c){return $GLOBALS['allowed'];}}
require __DIR__.'/../wp-content/plugins/upsellio-journey/journey.php';
$save=$hooks['upsellio_crm_contact_lead_created'];
$allowed=false;
$_SERVER['HTTP_X_UPS_VISIT']=base64_encode(json_encode([[0,'/','page','Start',0],[2,'/','view','Cennik',12000],[14,'/','click','Kontakt',0],[15,'/kontakt/','view','Formularz',4000],[17,'/','click','x@example.org',0],[17,'/?q=x','view','x',45]]));
$save(1);assert(!isset($data));$allowed=true;$save(1);
assert(count($data['rows'])===4);assert(isset($expiry));
ob_start();Upsellio\Visit\report(1);$html=ob_get_clean();
foreach(['16 s','Cennik','Kontakt','marżę','Formularz'] as $s)assert(str_contains($html,$s));
$data['at']-=31*86400;assert(!Upsellio\Visit\rows(1));echo "PHP OK";