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

/* The theme list with Flatwork added, and for Flatwork plain Bootstrap
 * underneath (it has no Bootswatch file of its own). */
replace_module('handler', 'load_theme', 'flatwork_load_theme');
replace_module('output', 'theme_css', 'flatwork_theme_base');

/* Our stylesheet after site.css, so it wins over Cypht's own rules; also on
 * the login page (not logged in). */
add_module_to_all_pages('output', 'flatwork_theme_css', false, 'flatwork_theme', 'header_css', 'after');

return array();
