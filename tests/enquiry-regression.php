<?php
// Offline, no database, advertising network or email.
define("ABSPATH", __DIR__);
define("UPSELLIO_GA4_API_SECRET","fixture");
define("UPSELLIO_GA4_MEASUREMENT_ID","fixture");
define("UPSELLIO_META_PIXEL_ID","fixture");
define("UPSELLIO_META_CAPI_TOKEN","fixture");
$root=dirname(__DIR__)."/wp-content/themes/upsellio/";
function check($ok,$msg){ if(!$ok) throw new RuntimeException($msg); }
function add_action(...$a){}
function wp_unslash($s){return $s;}
function wp_slash($s){return $s;}
function sanitize_text_field($s){return $s;}
function sanitize_email($s){return $s;}
function sanitize_textarea_field($s){return $s;}
function sanitize_title($s){return $s;}
function esc_url_raw($s){return $s;}
function wp_generate_uuid4(){return uniqid("test");}
function upsellio_crm_get_default_owner_id(){return 1;}
function upsellio_crm_run_as_user($id,$f){return $f();}
function upsellio_crm_get_term_id_by_slug(){return 1;}
function wp_set_object_terms(){}
function upsellio_crm_add_timeline_event(){}
function get_post_type(){return "lead";}
function wp_insert_post($a){global $rows,$fail;if($fail)return 0;$rows[]=$a;return count($rows);}
function is_wp_error($v){return false;}
function update_post_meta($id,$k,$v){$GLOBALS["meta"][$id][$k]=$v;}
function get_post_meta($id,$k){return $GLOBALS["meta"][$id][$k]??"";}
function do_action($hook,$id){if($hook==="upsellio_crm_contact_lead_created") Upsellio_Website_Enquiries::record($id);}
function apply_filters($k,$v){return $GLOBALS["payment"]??null;}
function add_option($k,$v){if(isset($GLOBALS["flags"][$k]))return false;$GLOBALS["flags"][$k]=$v;return true;}
function update_option($k,$v){$GLOBALS["flags"][$k]=$v;}
function wp_json_encode($v){return json_encode($v);}
function add_query_arg(){return "mock";}
function wp_remote_post($url,$opts){$GLOBALS["sent"][]=json_decode($opts["body"],true);return [];}
function wp_remote_retrieve_response_code(){return 200;}
function wp_remote_retrieve_body(){return '{"events_received":1}';}
function home_url(){return "https://example.test/";}
require $root."inc/website-guard.php";
require $root."inc/server-side-tracking.php";
$src=file_get_contents($root."inc/crm.php");
$start=strpos($src,"function upsellio_crm_create_lead(");
$end=strpos($src,"function upsellio_crm_find_existing_wp_lead_by_email(");
eval(substr($src,$start,$end-$start));
$rows=$sent=[];$fail=false;
check(upsellio_crm_create_lead(["form_origin"=>"contact-click"])===0 && !$rows,"Click created lead");
check(strpos(file_get_contents($root."assets/js/upsellio.js"),"upsellio_track_contact_click")===false,"Legacy beacon");
$_COOKIE=["_ga"=>"GA1.1.111.222","CookieConsent"=>"{statistics:true,marketing:true}"];
$initial=["email"=>"a@example.test","phone"=>"123456789","company"=>"A","utm_source"=>"google","gclid"=>"fixture","message"=>"first"];
$id=upsellio_crm_create_lead($initial);
$next=upsellio_crm_create_lead(["email"=>"a@example.test","message"=>"second"]);
check($id===1 && $next===2 && $rows[0]["post_content"]==="first" && $rows[1]["post_content"]==="second","Separate enquiries");
foreach(["phone","company","utm_source","gclid"] as $k)check($meta[1]["_upsellio_lead_".$k]===$initial[$k],"Lost ".$k);
$fail=true;
check(upsellio_crm_create_lead($initial)===0 && count($rows)===2,"Write error");
$_COOKIE=["CookieConsent"=>"{statistics:false,marketing:false}","_ga"=>"GA1.1.777.888"];
upsellio_server_send_lead_conversion(1,$initial);
upsellio_server_send_closed_won_conversion(1);
check(!$sent,"Denied or unverified submission");
$payment=["reference"=>"payment-1","grosze"=>0,"currency"=>"PLN","paid"=>true,"statistics"=>true,"marketing"=>true];
upsellio_server_send_closed_won_conversion(1);
check(!$sent,"Zero sale");
$payment["grosze"]=1999;
upsellio_server_send_closed_won_conversion(1);
upsellio_server_send_closed_won_conversion(1);
check(count($sent)===2 && $sent[0]["client_id"]==="111.222" && $sent[0]["events"][0]["params"]["value"]===19.99,"Sale identity, value or duplication");
check(!isset($sent[1]["data"][0]["user_data"]["client_ip_address"]),"Staff IP used");
foreach(["inc/crm-app","inc/crm-app.php","page-marketing-butiku.php","inc/admin-tools.php","inc/landing-butik-analytics.php"] as $path)check(!file_exists($root.$path),"Legacy path ".$path);
echo "Enquiry and payment contracts passed.\n";
