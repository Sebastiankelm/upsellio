<?php
/**
 * Plugin Name: Upsellio Mobile Contact
 * Description: Mobile contact actions and response time for the shared Upsellio V3 layout. Disable to revert.
 * Version: 1.0.0
 * Update URI: false
 */
defined( 'ABSPATH' ) || exit;

add_action( 'wp_head', static function () {
    if ( is_admin() || is_feed() ) {
        return;
    }
    ?>
<style id="upsellio-mobile-contact-v1">
@media screen and (max-width: 760px) {
    #ups-v3-directory-nav > div:first-child {
        padding-inline: clamp(8px, 3vw, 20px) !important;
        gap: 6px !important;
        flex-wrap: wrap;
    }
    #ups-v3-directory-nav > div:first-child > div:last-child {
        gap: clamp(4px, 1.3vw, 10px) !important;
        flex-wrap: wrap;
        justify-content: flex-end;
    }
    #ups-v3-directory-nav a.ups-shared-phone.hide-s[href^="tel:"] {
        display: inline-flex !important;
        align-items: center;
        justify-content: center;
        width: 44px;
        min-height: 44px;
        gap: 0 !important;
        font-size: 0 !important;
        background: #e6f7f3;
        border-radius: 50%;
    }
    #ups-v3-directory-nav .ups-shared-phone svg {
        width: 20px !important;
        height: 20px !important;
        color: #006f60;
    }
    #ups-v3-directory-nav > div:first-child span.hide-s:has(> a.btn) {
        display: inline-flex !important;
    }
    #ups-v3-directory-nav > div:first-child span.hide-s > a.btn {
        box-sizing: border-box;
        padding-inline: clamp(8px, 2.6vw, 18px) !important;
        font-size: clamp(13px, 3.6vw, 16px) !important;
        min-height: 44px !important;
    }
    #ups-v3-directory-nav .navm {
        box-sizing: border-box;
        width: 44px !important;
        height: 44px !important;
    }
    #ups-v3-directory-nav :is(a,button):focus-visible {
        outline: 3px solid #007769;
        outline-offset: 2px;
    }
    #o-mnie .photo-frame > .float.chip-dec {
        display: flex !important;
        top: auto !important;
        bottom: 12px;
        right: 12px !important;
        max-width: calc(100% - 24px);
        box-sizing: border-box;
        animation: none !important;
        transform: none !important;
    }
}
@media screen and (max-width: 399px) {
    #ups-v3-directory-nav .ups-v3-brandmark > span {
        font-size: 18px !important;
    }
    #ups-v3-directory-nav .ups-v3-brandmark > svg {
        width: 24px !important;
    }
    #ups-v3-directory-nav > div:first-child span.hide-s > a.btn {
        padding-inline: 7px !important;
        font-size: 13px !important;
    }
}
@media screen and (max-width: 359px) {
    #ups-v3-directory-nav .ups-v3-brandmark > span {
        position: absolute !important;
        width: 1px;
        height: 1px;
        overflow: hidden;
        clip-path: inset(50%);
    }
    #ups-v3-directory-nav .ups-v3-brandmark > svg {
        width: 32px !important;
    }
}
</style>
    <?php
}, 100 );
