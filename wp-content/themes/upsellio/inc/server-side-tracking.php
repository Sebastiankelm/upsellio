<?php

if (!defined("ABSPATH")) {
    exit;
}

function upsellio_resolve_ga_client_id(array $payload): string
{
    if (is_string($_COOKIE["_ga"] ?? null) && preg_match("/^GA[0-9]+[.][0-9]+[.][0-9]+[.][0-9]+$/D",$_COOKIE["_ga"])) {
        $parts = explode(".", sanitize_text_field((string) $_COOKIE["_ga"]));
        if (count($parts) >= 4) {
            return $parts[2] . "." . $parts[3];
        }
    }
    return "";
}

function upsellio_build_fbc(array $payload): ?string
{
    if (!empty($_COOKIE["_fbc"])) {
        return sanitize_text_field((string) $_COOKIE["_fbc"]);
    }
    $fbclid = sanitize_text_field((string) ($payload["fbclid"] ?? ""));
    if ($fbclid === "") {
        return null;
    }
    return "fb.1." . time() . "." . $fbclid;
}

function upsellio_server_send_lead_conversion(int $lead_id, array $payload): void
{
    $gaApiSecret = defined("UPSELLIO_GA4_API_SECRET") ? (string) UPSELLIO_GA4_API_SECRET : "";
    $gaMeasurementId = defined("UPSELLIO_GA4_MEASUREMENT_ID") ? (string) UPSELLIO_GA4_MEASUREMENT_ID : "G-R37SMGVBNC";
    $metaToken = defined("UPSELLIO_META_CAPI_TOKEN") ? (string) UPSELLIO_META_CAPI_TOKEN : "";
    $metaPixelId = defined("UPSELLIO_META_PIXEL_ID") ? (string) UPSELLIO_META_PIXEL_ID : "";

    if (!class_exists("Upsellio_Website_Enquiries") || $lead_id < 1) return;
    if (!Upsellio_Website_Enquiries::allowed("statistics")) $gaApiSecret = "";
    if (!Upsellio_Website_Enquiries::allowed("marketing")) $metaToken = "";
    if (!$gaApiSecret && !$metaToken) return;
    $eventId = sanitize_text_field((string) ($payload["event_id"] ?? ""));
    if (!$eventId) $eventId = (string)get_post_meta($lead_id,"_upsellio_lead_event_id",true);
    if (!$eventId) return;
    $email = strtolower(trim((string) ($payload["email"] ?? "")));
    $phone = preg_replace("/\D+/", "", (string) ($payload["phone"] ?? ""));
    if ($phone !== "" && strpos($phone, "48") !== 0 && strlen($phone) === 9) {
        $phone = "48" . $phone;
    }
    $clientId = upsellio_resolve_ga_client_id($payload);
    $ip = isset($_SERVER["REMOTE_ADDR"]) ? sanitize_text_field((string) $_SERVER["REMOTE_ADDR"]) : "";
    $ua = isset($_SERVER["HTTP_USER_AGENT"]) ? sanitize_text_field((string) $_SERVER["HTTP_USER_AGENT"]) : "";
    $eventTime = time();

    if ($clientId !== "" && $gaApiSecret !== "" && $gaMeasurementId !== "") {
        $ga4Url = add_query_arg([
            "measurement_id" => $gaMeasurementId,
            "api_secret" => $gaApiSecret,
        ], "https://www.google-analytics.com/mp/collect");

        wp_remote_post($ga4Url, [
            "timeout" => 4,
            "blocking" => false,
            "sslverify" => true,
            "headers" => ["Content-Type" => "application/json"],
            "body" => wp_json_encode([
                "client_id" => $clientId,
                "events" => [[
                    "name" => "generate_lead",
                    "params" => [
                        "event_id" => $eventId,
                        "currency" => "PLN",
                        "value" => 0,
                        "form_origin" => (string) ($payload["form_origin"] ?? ""),
                        "utm_source" => (string) ($payload["utm_source"] ?? ""),
                        "utm_medium" => (string) ($payload["utm_medium"] ?? ""),
                        "utm_campaign" => (string) ($payload["utm_campaign"] ?? ""),
                    ],
                ]],
            ]),
        ]);
    }

    if ($metaToken !== "" && $metaPixelId !== "") {
        $capiBody = [
            "data" => [[
                "event_name" => "Lead",
                "event_time" => $eventTime,
                "event_id" => $eventId,
                "action_source" => "website",
                "event_source_url" => (string) ($payload["landing_url"] ?? home_url("/")),
                "user_data" => array_filter([
                    "em" => $email !== "" ? hash("sha256", $email) : null,
                    "ph" => $phone !== "" ? hash("sha256", $phone) : null,
                    "client_ip_address" => $ip !== "" ? $ip : null,
                    "client_user_agent" => $ua !== "" ? $ua : null,
                    "fbc" => upsellio_build_fbc($payload),
                    "fbp" => !empty($_COOKIE["_fbp"]) ? sanitize_text_field((string) $_COOKIE["_fbp"]) : null,
                ]),
                "custom_data" => array_filter([
                    "content_name" => (string) ($payload["form_origin"] ?? ""),
                    "content_category" => (string) ($payload["service"] ?? ""),
                    "lead_id" => $lead_id,
                ]),
            ]],
        ];

        $capiUrl = sprintf(
            "https://graph.facebook.com/%s/events",
            rawurlencode($metaPixelId)
        );
        $capiBody["access_token"] = $metaToken;
        wp_remote_post($capiUrl, [
            "timeout" => 4,
            "blocking" => false,
            "sslverify" => true,
            "headers" => ["Content-Type" => "application/json"],
            "body" => wp_json_encode($capiBody),
        ]);
    }
}

// Do not infer purchases from a CRM status. Only a trusted payment adapter can
// supply the unique transaction reference, PLN amount and current consent.
function upsellio_server_send_closed_won_conversion(int $lead_id): void
{
    if ($lead_id <= 0 || get_post_type($lead_id) !== "lead" ||
        get_post_meta($lead_id,"_upsellio_lead_internal_tester",true)) return;
    $sale = apply_filters("upsellio_verified_payment", null, $lead_id);
    if (!is_array($sale) || ($sale["paid"] ?? false) !== true ||
        ($sale["currency"] ?? "") !== "PLN" || !is_int($sale["grosze"] ?? null) ||
        $sale["grosze"] < 1 || !is_string($sale["reference"] ?? null) ||
        !preg_match('/^[A-Za-z0-9._-]{1,100}$/D',$sale["reference"])) return;
    $reference = $sale["reference"];
    $value = $sale["grosze"]/100;
    $client = (string)get_post_meta($lead_id,"_ups_web_ga_client",true);
    $event = "sale_".hash("sha256",$reference);
    $targets = [];
    if (($sale["statistics"] ?? false) === true && preg_match('/^[0-9]+[.][0-9]+$/D',$client)
        && defined("UPSELLIO_GA4_API_SECRET") && UPSELLIO_GA4_API_SECRET && defined("UPSELLIO_GA4_MEASUREMENT_ID") && UPSELLIO_GA4_MEASUREMENT_ID) {
        $targets["ga4"] = [add_query_arg(["measurement_id"=>UPSELLIO_GA4_MEASUREMENT_ID,"api_secret"=>UPSELLIO_GA4_API_SECRET],
            "https://www.google-analytics.com/mp/collect"),
            ["client_id"=>$client,"events"=>[["name"=>"purchase","params"=>[
                "transaction_id"=>$reference,"event_id"=>$event,"value"=>$value,"currency"=>"PLN"
            ]]]]];
    }
    if (($sale["marketing"] ?? false) === true && get_post_meta($lead_id,"_ups_web_marketing",true)==="1"
        && defined("UPSELLIO_META_PIXEL_ID") && UPSELLIO_META_PIXEL_ID && defined("UPSELLIO_META_CAPI_TOKEN") && UPSELLIO_META_CAPI_TOKEN) {
        $email = strtolower(trim((string)get_post_meta($lead_id,"_upsellio_lead_email",true)));
        $phone = preg_replace("/[^0-9]/","",(string)get_post_meta($lead_id,"_upsellio_lead_phone",true));
        if (strlen($phone)===9) $phone="48".$phone;
        $user = array_filter(["em"=>$email ? hash("sha256",$email) : null,"ph"=>$phone ? hash("sha256",$phone) : null]);
        if ($user) $targets["meta"] = ["https://graph.facebook.com/".rawurlencode(UPSELLIO_META_PIXEL_ID)."/events",
            ["access_token"=>UPSELLIO_META_CAPI_TOKEN,"data"=>[["event_name"=>"Purchase","event_time"=>time(),
            "event_id"=>$event,"action_source"=>"system_generated","user_data"=>$user,
            "custom_data"=>["currency"=>"PLN","value"=>$value,"order_id"=>$reference]]]]];
    }
    foreach ($targets as $channel=>[$url,$body]) {
        $key = "ups_sale_".$channel."_".$event;
        if (!add_option($key,"pending","",false)) continue;
        $response=wp_remote_post($url,["timeout"=>5,"redirection"=>0,"headers"=>["Content-Type"=>"application/json"],"body"=>wp_json_encode($body)]);
        $code = is_wp_error($response) ? 0 : (int)wp_remote_retrieve_response_code($response);
        $ok = $code>=200 && $code<300;
        if ($ok && $channel==="meta") {
            $result=json_decode(wp_remote_retrieve_body($response),true);
            $ok=($result["events_received"] ?? 0)>0;
        }
        // Ambiguous failures require reconciliation before a retry.
        update_option($key,$ok ? "accepted" : "review",false);
        update_post_meta($lead_id,"_ups_sale_".$channel."_state",$ok ? "accepted" : "review");
    }
}
if (!defined("UPSELLIO_VERIFIED_SALES")) define("UPSELLIO_VERIFIED_SALES",true);
add_action("upsellio_payment_confirmed","upsellio_server_send_closed_won_conversion",10,1);
