<?php

/**
 * Flatwork theme (hgd1-cypht)
 * @package modules
 * @subpackage flatwork_theme
 */

if (!defined('DEBUG_MODE')) { die(); }

/**
 * Add Flatwork to the custom themes (the site setting config/themes.php
 * fills), which the themes module adds to its list
 * @subpackage flatwork_theme/handler
 */
class Hm_Handler_flatwork_register extends Hm_Handler_Module {
    public function process() {
        $custom = $this->config->get('theme', array());
        if (!is_array($custom)) {
            $custom = array();
        }
        $list = array_key_exists('theme', $custom) && is_array($custom['theme']) ? $custom['theme'] : array();
        if (!in_array('flatwork|Flatwork', $list, true)) {
            $list[] = 'flatwork|Flatwork';
        }
        $custom['theme'] = $list;
        $this->config->set('theme', $custom);
    }
}

/**
 * The Flatwork stylesheet, when it's the theme (or, logged out, the default)
 * @subpackage flatwork_theme/output
 */
class Hm_Output_flatwork_theme_css extends Hm_Output_Module {
    protected function output() {
        $theme = $this->get('router_login_state') ? $this->get('theme', DEFAULT_THEME) : DEFAULT_THEME;
        if ($theme != 'flatwork') {
            return '';
        }
        return '<meta name="color-scheme" content="light dark" />'.
            '<link href="'.WEB_ROOT.'modules/flatwork_theme/assets/flatwork.css?v='.CACHE_ID.'" media="all" rel="stylesheet" type="text/css" />';
    }
}
