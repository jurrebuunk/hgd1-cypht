<?php

/**
 * Flatwork, our theme (hgd1-cypht): the flatwork-saas design system over
 * Cypht's markup. Mounted into the upstream image at modules/flatwork_theme;
 * listed after themes in CYPHT_MODULES. DEFAULT_SETTING_THEME=flatwork makes
 * it what people get until they pick another theme in Settings.
 */

if (!defined('DEBUG_MODE')) { die(); }

handler_source('flatwork_theme');
output_source('flatwork_theme');

/* Flatwork as a custom theme, before the themes module reads the list. Its
 * own theme file (bootstrap.css, mounted at themes/assets/flatwork) only
 * brings Bootstrap; the look is flatwork.css below. */
add_module_to_all_pages('handler', 'flatwork_register', true, 'flatwork_theme', 'load_theme', 'before');

/* Our stylesheet after site.css, so it wins over Cypht's own rules; also on
 * the login page (not logged in). */
add_module_to_all_pages('output', 'flatwork_theme_css', false, 'flatwork_theme', 'header_css', 'after');

return array();
