<?php
defined('ABSPATH') || exit;

function ups_inline_submit_113() {
    $fail = static function ($msg,$code=400) { wp_send_json_error(['message'=>$msg],$code); };
    if (($_SERVER['REQUEST_METHOD']??'')!=='POST') $fail('Wymagany POST.',405);
    $read = static function($key) {
        return is_string($_POST[$key]??null) ? trim(wp_unslash($_POST[$key])) : '';
    };
    if (!wp_verify_nonce($read('nonce'),'upsellio_unified_lead_form') || $read('website')!=='') $fail('Odśwież stronę i spróbuj ponownie.',403);
    if (!function_exists('upsellio_crm_create_lead') || !function_exists('upsellio_crm_is_rate_limited')) $fail('Skorzystaj z zakładki Kontakt.',503);
    if (function_exists('upsellio_crm_is_endpoint_rate_limited') && upsellio_crm_is_endpoint_rate_limited()) $fail('Spróbuj ponownie później.',429);
    $map=[
        'cap-hero'=>['v3-hero-url','Bezpłatna diagnoza'],
        'cap-www'=>['v3-website-audit','Strony i sklepy'],
        'cap-instagram'=>['v3-meta-audit','Meta Ads'],
        'cap-fraza'=>['v3-google-audit','Google Ads'],
        'cm-mail'=>['v3-google-calculator','Kalkulator Google Ads']
    ];
    $key=$read('kind');
    if (!isset($map[$key])) $fail('Nieznany formularz.');
    [$origin,$service]=$map[$key];
    $email=$read('email');
    $name=sanitize_text_field($read('name'));
    $phone=sanitize_text_field($read('phone'));
    $subject=sanitize_textarea_field($read('subject'));
    if ($read('consent')!=='1' || !is_email($email) || strlen($email)>254 || strlen($name)>240 || $subject==='' || strlen($subject)>3000) $fail('Sprawdź dane i zgodę na kontakt.');
    if ($phone!=='' && (!preg_match('/^\+?[\d ()-]{7,25}$/D',$phone) || !preg_match('/^\d{7,15}$/D',preg_replace('/\D/','',$phone)))) $fail('Sprawdź numer telefonu.');
    $page=wp_parse_url($read('page'),PHP_URL_PATH);
    if (!is_string($page) || !preg_match('#^/(?!/)[\w/%.~-]*$#D',$page)) $page='/';
    $page=home_url($page);
    if (upsellio_crm_is_rate_limited($email)) $fail('Zbyt wiele zgłoszeń. Spróbuj później.',429);
    $message=$service."\n".$subject."\nStrona zgłoszenia: ".$page;
    $event=wp_generate_uuid4();
    $payload=['name'=>$name,'email'=>$email,'phone'=>$phone,'service'=>$service,'message'=>$message,
        'form_origin'=>$origin,'source'=>$origin,'landing_url'=>$page,'event_id'=>$event,
        'consent_form'=>$origin,'consent_timestamp'=>current_time('mysql'),
        'consent_version'=>sanitize_text_field((string)get_option('ups_consent_policy_version','v1.0'))];
    $id=upsellio_crm_create_lead($payload);
    if (is_wp_error($id) || (int)$id<1) $fail('Nie udało się zapisać zgłoszenia. Spróbuj ponownie.',500);
    update_post_meta($id,'_ups_inline_subject',$subject);
    update_post_meta($id,'_ups_inline_contact_consent','Zgoda na kontakt w sprawie zgłoszenia');
    if (function_exists('upsellio_crm_send_emails')) upsellio_crm_send_emails($id,$name ?: 'Zgłoszenie WWW',$email,$message);
    wp_send_json_success(['saved'=>true,'event_id'=>$event]);
}
foreach (['wp_ajax_','wp_ajax_nopriv_'] as $prefix) add_action($prefix.'ups_inline_submit','ups_inline_submit_113');
