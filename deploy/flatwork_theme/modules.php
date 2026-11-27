<?php

/**
 * Flatwork theme (hgd1-cypht)
 * @package modules
 * @subpackage flatwork_theme
 */

if (!defined('DEBUG_MODE')) { die(); }

/**
 * Core's load_theme, with Flatwork in the list
 * @subpackage flatwork_theme/handler
 */
class Hm_Handler_flatwork_load_theme extends Hm_Handler_Module {
    public function process() {
        $theme = $this->user_config->get('theme_setting', DEFAULT_THEME);
        $themes = array('flatwork' => 'Flatwork') + custom_themes($this->config, hm_themes());
        if ($theme == 'hn') {
            $this->user_config->set('list_style', 'news_style');
        }
        $this->out('themes', $themes);
        $this->out('theme', $theme);
    }
}

/**
 * Bootstrap (Cypht's default theme file) under Flatwork; other themes as
 * upstream
 * @subpackage flatwork_theme/output
 */
class Hm_Output_flatwork_theme_base extends Hm_Output_Module {
    protected function output() {
        $theme = $this->get('theme');
        if (!$theme || !in_array($theme, array_keys($this->get('themes', array())), true)) {
            return '';
        }
        if ($theme == 'flatwork') {
            $theme = 'default';
        }
        $theme = $this->html_safe($theme);
        return '<link href="'.ASSETS_THEMES_ROOT.'modules/themes/assets/'.$theme.'/css/'.$theme.'.css?v='.CACHE_ID.'" media="all" rel="stylesheet" type="text/css" />';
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
