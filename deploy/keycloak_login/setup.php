<?php

/**
 * Sign in with buunk (Keycloak), our own module (hgd1-cypht). Mounted into
 * the upstream image at modules/keycloak_login; enabled by listing it last
 * in CYPHT_MODULES, after core, so the replacements below find the core
 * login handler and form on every page.
 */

if (!defined('DEBUG_MODE')) { die(); }

handler_source('keycloak_login');
output_source('keycloak_login');

/* keycloak_login sends you to Keycloak, keycloak_callback is where Keycloak
 * sends you back, keycloak_link asks once for the mailbox password. */
setup_base_page('keycloak_login', 'core');
setup_base_page('keycloak_callback', 'core');
setup_base_page('keycloak_link', 'core');

/* The core login handler, with the three pages above added; the login form
 * with a "Sign in with buunk" button on top. */
replace_module('handler', 'login', 'keycloak_login');
replace_module('output', 'login', 'keycloak_login_form');

/* Save settings with the stored mailbox password (no Save page), right after
 * the session's settings are loaded, on every page and background request. */
add_module_to_all_pages('handler', 'keycloak_autosave', true, 'keycloak_login', 'load_user_data', 'after', true);

return array(
    'allowed_pages' => array('keycloak_login', 'keycloak_callback', 'keycloak_link'),
    'allowed_get' => array(
        'code' => FILTER_UNSAFE_RAW,
        'state' => FILTER_UNSAFE_RAW,
        'error' => FILTER_UNSAFE_RAW
    ),
    'allowed_post' => array(
        'keycloak_password' => FILTER_UNSAFE_RAW,
        'keycloak_token' => FILTER_UNSAFE_RAW
    ),
    'allowed_cookie' => array(
        'hm_keycloak' => FILTER_UNSAFE_RAW
    )
);
