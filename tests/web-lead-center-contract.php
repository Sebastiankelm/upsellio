<?php
// Isolated contract: no WordPress server, mail, real leads or advertising calls.
define("ABSPATH", __DIR__);
function add_action(...$a) {}
function add_filter(...$a) {}
function sanitize_text_field($v) { return trim(strip_tags((string)$v)); }
function sanitize_email($v) { return filter_var($v,FILTER_VALIDATE_EMAIL) ?: ""; }
function is_email($v) { return filter_var($v,FILTER_VALIDATE_EMAIL); }
function wp_unslash($v) { return $v; }
function wp_parse_url($u,$c=-1) { return parse_url($u,$c); }
function esc_url_raw($v,$protocols=[]) { return filter_var($v,FILTER_VALIDATE_URL) ?: ""; }
function home_url($path="/") { return "https://upsellio.pl".$path; }
function admin_url($path="") { return home_url("/wp-admin/".$path); }
function wp_json_encode($v,$flags=0) { return json_encode($v,$flags); }
function wp_verify_nonce($v,$action) { return $v==="valid" && $action==="upsellio_unified_lead_form"; }
function upsellio_crm_is_endpoint_rate_limited() { return false; }
function upsellio_crm_is_rate_limited($email) { return false; }
function upsellio_crm_normalize_diagnosis_phone($phone) { return preg_match("/^\+48[1-9][0-9]{8}$/",$phone) ? $phone : ""; }
function upsellio_crm_find_existing_wp_lead_by_email($email) { return 0; }
function wp_generate_uuid4() { return "00000000-0000-4000-8000-000000000001"; }
function get_option($k,$d="") { return $d; }
function current_time($f) { return "2026-12-11 12:00:00"; }
function get_post_type($id) { return (int)$id===123 ? "lead" : "ups_web_enquiry"; }
function post_type_exists($t) { return $t==="ups_web_enquiry"; }
function get_post_meta($id,$key,$single) { return $GLOBALS["mock_meta"][$key] ?? ""; }
function get_post_field($key,$id) { return 1; }
function get_posts($q) { return !empty($GLOBALS["journal"]) ? [456] : []; }
function is_wp_error($v) { return false; }
function wp_insert_post($post,$err) { $GLOBALS["journal"][]=$post; return 456; }
function upsellio_crm_create_lead($payload) {
    $GLOBALS["payloads"][]=$payload;
    foreach($payload as $k=>$v) $GLOBALS["mock_meta"]["_upsellio_lead_".$k]=$v;
    upsellio_web_enquiry_snapshot(null,123,"_upsellio_lead_consent_ua",$payload["consent_ua"],"");
    return 123;
}
function current_user_can($cap) { return false; }
class TestResponse extends Exception {
    public $success,$data,$code;
    public function __construct($s,$d,$c) { parent::__construct(); $this->success=$s;$this->data=$d;$this->code=$c; }
}
function wp_send_json_success($v) { throw new TestResponse(true,$v,200); }
function wp_send_json_error($v,$c) { throw new TestResponse(false,$v,$c); }
function wp_die($msg) { throw new TestResponse(false,["message"=>$msg],403); }
require __DIR__."/../wp-content/themes/upsellio/inc/crm-app/core.php";
function expect($ok,$msg) { if (!$ok) throw new RuntimeException($msg); }
function submit($p) {
    $_POST=$p;
    try { upsellio_web_microform_handle(); } catch(TestResponse $r) { return $r; }
    throw new RuntimeException("Endpoint did not return JSON");
}
$_SERVER["REQUEST_METHOD"]="POST";
$_SERVER["HTTP_REFERER"]="https://upsellio.pl/?utm_source=ignored";
$_SERVER["HTTP_USER_AGENT"]="Mobile Android";
$valid=["nonce"=>"valid","origin"=>"v3-hero-url","subject"=>"example.com","email"=>"test@example.com","phone"=>"","consent"=>"1"];
foreach ([["email"=>"bad"],["consent"=>"0"],["phone"=>"123"],["subject"=>"javascript:alert(1)"],["nonce"=>"bad"],["lead_website"=>"spam"]] as $override) {
    $r=submit(array_replace($valid,$override));expect(!$r->success,"Invalid submission accepted");
}
expect(empty($GLOBALS["payloads"]),"Invalid submissions reached CRM");
$r=submit($valid);
expect($r->success,"Email-first without phone rejected");
expect(count($GLOBALS["payloads"])===1,"Canonical CRM writer not invoked");
expect($GLOBALS["payloads"][0]["phone"]==="" && $GLOBALS["payloads"][0]["company"]==="https://example.com","Optional phone / URL");
expect(count($GLOBALS["journal"])===1,"Journal entry missing");
$j=$GLOBALS["journal"][0];
expect($j["post_status"]==="private" && $j["post_type"]==="ups_web_enquiry","Journal public");
expect($j["meta_input"]["_ups_web_page"]==="/" && $j["meta_input"]["_ups_web_device"]==="Telefon","Page/device attribution");
expect(strpos(json_encode($j),"test@example.com")===false,"PII copied into journal");
submit($valid);
expect(count($GLOBALS["journal"])===1,"Same event journal was counted twice");
expect(upsellio_web_enquiry_page_path("https://example.com/contact")==="","External page trusted");
try { upsellio_web_enquiry_admin_screen(); throw new RuntimeException("Unauthorized panel read"); } catch (TestResponse $r) { expect($r->code===403,"Wrong authorization outcome"); }
if (isset($argv[1])) file_put_contents($argv[1],upsellio_web_microform_script());
echo "Lead center: server validation, optional phone, private per-event attribution, deduplication and access contracts passed\n";

expect(ups_ad_clean("google") === "google" && ups_ad_clean("firma@example.org")==="" && ups_ad_clean("500000000")==="", "Marketing label validation");
expect(count(ups_ad_routes()) === 10 && !in_array("/crm-app/",ups_ad_routes(),true), "Public navigation only");
try { ups_ad_panel(); throw new RuntimeException("Public advertising report"); } catch (TestResponse $r) { expect($r->code===403,"Dashboard requires admin"); }
if (isset($argv[1])) {
    function wp_create_nonce($v){return "local"; }
    function is_user_logged_in(){return false;}
    $_SERVER["REQUEST_URI"]="/kontakt/";
    $js=upsellio_web_microform_script();
    expect(strpos($js,"Cookiebot?.consent?.statistics===true")!==false,"Consent gate");
    file_put_contents($argv[1],$js);
}

expect(ups_ad_phone('575 522 595')==='+48575522595' && ups_ad_phone('+447700900123')==='+447700900123' && ups_ad_phone('000')==='', 'Callback phone formats');

function wp_salt($x){return "secret";}
function get_transient($k){return false;}
function set_transient(...$a){}
define("HOUR_IN_SECONDS",3600);
function add_query_arg($a,$url){return $a;}
function wp_safe_redirect($to,$code){throw new RuntimeException($to["ups_lead_reason"]??"ok");}
function wp_is_uuid($id){return false;}
function upsellio_crm_send_emails(...$a){$GLOBALS["sent"]=$a;}
function wp_generate_password(){return "sample";}
$GLOBALS["upsellio_web_enquiry_internal"]=false;
$_SERVER["REQUEST_METHOD"]="POST";
$fixture=["lead_form_origin"=>"contact-page-form","lead_name"=>"Test","lead_phone"=>"+447700900123","lead_email"=>"","lead_consent"=>"1","upsellio_lead_form_nonce"=>"valid"];
foreach([["lead_consent"=>"0"],["lead_phone"=>"0"],["upsellio_lead_form_nonce"=>"wrong"],["lead_website"=>"bot"],[]] as $v){
 $_POST=array_merge($fixture,$v);$GLOBALS["sent"]=false;
 try{ups_ad_phone_submit();throw new Exception("No redirect");}catch(RuntimeException $e){expect(($e->getMessage()==="ok")===empty($v),"Redirect check");}
 expect((bool)$GLOBALS["sent"]===empty($v),"Notification validation");
}
echo "Phone-only contact contract passed";
