<?php

/**
 * Sign in with buunk (Keycloak) in front of the normal IMAP login.
 *
 * Keycloak says who you are; Migadu still wants the mailbox password, so the
 * first time you sign in Cypht asks for it once (keycloak_link), checks it
 * with a normal IMAP login and keeps it in the table keycloak_login, encrypted
 * with KEYCLOAK_LOGIN_KEY and your Keycloak id. After that a Keycloak sign-in
 * does that same IMAP login for you, so the rest of Cypht (settings encrypted
 * with the mailbox password, the Migadu account added from the login) works
 * exactly as after a password login. If Migadu stops accepting the stored
 * password, you're asked again.
 *
 * Who may sign in: Keycloak client role KEYCLOAK_ROLE of this client (claim
 * "roles"), a verified email, and that email is the mailbox, so it must end
 * in @KEYCLOAK_MAIL_DOMAIN: changing your Keycloak email can't open someone
 * else's mailbox without their password.
 *
 * @package modules
 * @subpackage keycloak_login
 */

if (!defined('DEBUG_MODE')) { die(); }

/**
 * @subpackage keycloak_login/handler
 */
class Hm_Handler_keycloak_login extends Hm_Handler_login {

    const COOKIE = 'hm_keycloak';

    public function process() {
        switch ($this->page) {
            case 'keycloak_login':
                return $this->start();
            case 'keycloak_callback':
                return $this->callback();
            case 'keycloak_link':
                return $this->link();
        }
        parent::process();
    }

    /**
     * To Keycloak (authorization code flow with PKCE); state, nonce and the
     * PKCE verifier wait in a signed cookie for 10 minutes.
     */
    private function start() {
        $c = keycloak_login_config();
        $verifier = keycloak_login_b64(random_bytes(32));
        $state = bin2hex(random_bytes(16));
        $nonce = bin2hex(random_bytes(16));
        $this->set_cookie(array('step' => 'auth', 'state' => $state, 'nonce' => $nonce, 'verifier' => $verifier));
        Hm_Dispatch::page_redirect($c['issuer'].'/protocol/openid-connect/auth?'.http_build_query(array(
            'response_type' => 'code',
            'client_id' => $c['client_id'],
            'redirect_uri' => $c['redirect_uri'],
            'scope' => 'openid email',
            'state' => $state,
            'nonce' => $nonce,
            'code_challenge' => keycloak_login_b64(hash('sha256', $verifier, true)),
            'code_challenge_method' => 'S256'
        )));
    }

    /**
     * Back from Keycloak: exchange the code, check who it is, then log in
     * with the stored password or ask for it.
     */
    private function callback() {
        $c = keycloak_login_config();
        $pending = $this->get_cookie('auth');
        $get = $this->request->get;
        if (!$pending || empty($get['state']) || !hash_equals($pending['state'], (string) $get['state'])) {
            return $this->fail('The sign-in took too long or was started elsewhere. Please try again.');
        }
        if (!empty($get['error']) || empty($get['code'])) {
            return $this->fail('Keycloak did not sign you in.');
        }
        $claims = keycloak_login_exchange($c, (string) $get['code'], $pending['verifier'], $pending['nonce']);
        if (!$claims) {
            return $this->fail('Keycloak\'s answer could not be checked.');
        }
        $email = mb_strtolower((string) ($claims['email'] ?? ''));
        $roles = (array) ($claims['roles'] ?? array());
        if (!in_array($c['role'], $roles, true)) {
            return $this->fail('Your buunk account has no access to mail.');
        }
        if (($claims['email_verified'] ?? false) !== true || !keycloak_login_in_domain($email, $c['domain'])) {
            return $this->fail('Your buunk account needs a verified @'.$c['domain'].' email to read that mailbox.');
        }
        $sub = (string) $claims['sub'];
        $password = keycloak_login_stored($this->config, $c, $sub, $email);
        if ($password !== false && $this->imap_login($email, $password, $sub)) {
            return;
        }
        $this->set_cookie(array('step' => 'link', 'sub' => $sub, 'email' => $email,
            'again' => $password !== false));
        Hm_Dispatch::page_redirect($this->build_page_url('keycloak_link'));
    }

    /**
     * Once per person (or after a password change at Migadu): the mailbox
     * password, checked by a real IMAP login before it is stored.
     */
    private function link() {
        $c = keycloak_login_config();
        $pending = $this->get_cookie('link');
        if (!$pending) {
            Hm_Dispatch::page_redirect($this->build_page_url('home'));
        }
        $token = hash_hmac('sha256', 'link|'.$pending['sub'].'|'.$pending['email'], $c['key']);
        $post = $this->request->post;
        $error = '';
        if (array_key_exists('keycloak_password', $post)) {
            $password = (string) $post['keycloak_password'];
            if (!hash_equals($token, (string) ($post['keycloak_token'] ?? ''))) {
                $error = 'The form expired. Please try again.';
            }
            elseif ($password !== '' && $this->imap_login($pending['email'], $password, $pending['sub'], function () use ($c, $pending, $password) {
                keycloak_login_store($this->config, $c, $pending['sub'], $pending['email'], $password);
            })) {
                return;
            }
            else {
                $error = 'Migadu did not accept that password.';
            }
        }
        $intro = $pending['again']
            ? 'Migadu no longer accepts the password Cypht had for this mailbox. Enter its current password once more.'
            : 'You\'re signed in with buunk. Enter this mailbox\'s password once; Cypht keeps it encrypted and uses it from now on.';
        keycloak_login_page('Connect your mailbox',
            '<p>'.htmlspecialchars($intro).'</p>'.
            ($error ? '<p class="error" role="alert">'.htmlspecialchars($error).'</p>' : '').
            '<form method="POST" action="'.htmlspecialchars($this->build_page_url('keycloak_link')).'">'.
            '<label for="email">Mailbox</label>'.
            '<input id="email" type="email" value="'.htmlspecialchars($pending['email']).'" autocomplete="username" readonly>'.
            '<label for="keycloak_password">Mailbox password</label>'.
            '<input id="keycloak_password" name="keycloak_password" type="password" autocomplete="current-password" required autofocus>'.
            '<input type="hidden" name="keycloak_token" value="'.htmlspecialchars($token).'">'.
            '<button type="submit">Connect</button>'.
            '</form>');
    }

    /**
     * The normal login (core handler, IMAP auth against Migadu) with the
     * mailbox and its password, as if they were posted. On success the rest
     * of the page's handlers run as after a password login (user settings,
     * the Migadu account, the idle timer: without its start time the next
     * request logs you out) and the dispatcher then redirects home.
     * $on_success runs right after the IMAP login worked.
     */
    private function imap_login($email, $password, $sub, $on_success = null) {
        $this->request->post = array('username' => $email, 'password' => $password);
        // The credentials come from Keycloak and our table, not a posted form.
        $this->validate_request = false;
        parent::process();
        if (!$this->session->is_active()) {
            $this->request->post = array();
            return false;
        }
        if ($on_success) {
            $on_success();
        }
        // For keycloak_autosave: who this is, and which password the
        // settings are encrypted with (a keyed hash, not the password).
        $this->session->set('keycloak_autosave', array('sub' => $sub,
            'check' => keycloak_login_password_check(keycloak_login_config(), $sub, $password)));
        Hm_Request_Key::load($this->session, $this->request, true);
        $this->clear_cookie();
        $this->out('redirect_url', $this->build_page_url('home'));
        return true;
    }

    private function fail($message) {
        $this->clear_cookie();
        keycloak_login_page('Not signed in',
            '<p class="error" role="alert">'.htmlspecialchars($message).'</p>'.
            '<p><a href="'.htmlspecialchars($this->build_page_url('home')).'">Back to sign-in</a></p>');
    }

    private function set_cookie($data) {
        $data['exp'] = time() + 600;
        $payload = keycloak_login_b64(json_encode($data));
        $signature = hash_hmac('sha256', $payload, keycloak_login_config()['key']);
        list($secure, $path, $domain) = $this->session->set_session_params($this->request);
        Hm_Functions::setcookie(self::COOKIE, $payload.'.'.$signature, $data['exp'], $path, $domain, $secure, true, 'Lax');
    }

    private function get_cookie($step) {
        $value = (string) ($this->request->cookie[self::COOKIE] ?? '');
        $parts = explode('.', $value);
        if (count($parts) !== 2) {
            return false;
        }
        $signature = hash_hmac('sha256', $parts[0], keycloak_login_config()['key']);
        if (!hash_equals($signature, $parts[1])) {
            return false;
        }
        $data = json_decode(keycloak_login_unb64($parts[0]), true);
        if (!is_array($data) || ($data['step'] ?? '') !== $step || ($data['exp'] ?? 0) < time()) {
            return false;
        }
        return $data;
    }

    private function clear_cookie() {
        list($secure, $path, $domain) = $this->session->set_session_params($this->request);
        Hm_Functions::setcookie(self::COOKIE, '', time() - 3600, $path, $domain, $secure, true, 'Lax');
    }
}

/**
 * The login form with "Sign in with buunk" first; the mailbox password form
 * stays below it, folded, for when Keycloak is down. data-external: a full
 * page load, not Cypht's in-page navigation (a fetch can't follow the
 * redirect to Keycloak).
 * @subpackage keycloak_login/output
 */
/**
 * Save settings without asking for the password, for sessions started with
 * Sign in with buunk. Cypht keeps changes in the session until they're saved
 * with the login password (the Save page); we have that password stored, so
 * changes pending from earlier requests are saved at the start of the next
 * one (Cypht polls, so within moments; also before a logout). Only with the
 * password the session logged in with: settings saved under another one
 * couldn't be read at the next login.
 * @subpackage keycloak_login/handler
 */
class Hm_Handler_keycloak_autosave extends Hm_Handler_Module {
    public function process() {
        $mark = $this->session->get('keycloak_autosave', false);
        error_log('keycloak_autosave: mark='.(is_array($mark) ? 'yes' : 'no').' changed='.count((array) $this->session->get('changed_settings', array())));
        if (!is_array($mark) || !$this->session->get('changed_settings', array())) {
            return;
        }
        $c = keycloak_login_config();
        $user = $this->session->get('username', false);
        $password = $user ? keycloak_login_stored($this->config, $c, (string) $mark['sub'], mb_strtolower($user)) : false;
        error_log('keycloak_autosave: user='.($user ? 'yes' : 'no').' stored='.($password === false ? 'no' : 'yes').' match='.($password !== false && hash_equals((string) $mark['check'], keycloak_login_password_check($c, (string) $mark['sub'], $password)) ? 'yes' : 'no'));
        if ($password === false || !hash_equals((string) $mark['check'], keycloak_login_password_check($c, (string) $mark['sub'], $password))) {
            return;
        }
        try {
            $this->user_config->save($user, $password);
            $this->session->set('changed_settings', array());
        } catch (Exception $e) {
            Hm_Msgs::add('Could not save settings: '.$e->getMessage(), 'warning');
        }
    }
}

class Hm_Output_keycloak_login_form extends Hm_Output_login {
    protected function output() {
        if ($this->get('router_login_state') || $this->get('fancy_login_allowed')) {
            return parent::output();
        }
        return '<div class="bg-light"><div class="d-flex align-items-center justify-content-center vh-100 p-3">
            <div class="card col-12 col-md-6 col-lg-4 p-3">
                <div class="card-body">
                    <p class="text-center"><img class="w-50" src="'.WEB_ROOT.'modules/core/assets/images/logo_dark.svg" alt="Cypht"></p>
                    <div class="d-grid mt-5">
                        <a class="btn btn-primary btn-lg" data-external="1" href="'.$this->html_safe($this->build_page_url('keycloak_login')).'">'.$this->trans('Sign in with buunk').'</a>
                    </div>
                    <details class="mt-4">
                        <summary class="text-muted">'.$this->trans('Sign in with a mailbox password').'</summary>
                        <div class="mt-3">
                            <div class="mb-3 form-floating">
                                <input type="text" placeholder="'.$this->trans('Username').'" id="username" name="username" class="form-control" autocomplete="username">
                                <label for="username" class="form-label screen-reader">'.$this->trans('Username').'</label>
                            </div>
                            <div class="mb-3 form-floating">
                                <input type="password" id="password" placeholder="'.$this->trans('Password').'" name="password" class="form-control" autocomplete="current-password">
                                <label for="password" class="form-label screen-reader">'.$this->trans('Password').'</label>
                            </div>
                            <div class="d-grid">
                                <input type="hidden" name="hm_page_key" value="'.Hm_Request_Key::generate().'" />
                                <input type="submit" id="login" class="btn btn-outline-secondary" value="'.$this->trans('Login').'">
                            </div>
                        </div>
                    </details>
                </div>
            </div>
        </div></div>';
    }
}

/**
 * Settings from the environment (deploy/cypht.yaml); the client secret and
 * the key come from the Secret cypht-keycloak.
 * @subpackage keycloak_login/functions
 */
if (!hm_exists('keycloak_login_config')) {
function keycloak_login_config() {
    $c = array(
        'issuer' => rtrim((string) getenv('KEYCLOAK_ISSUER'), '/'),
        'client_id' => (string) getenv('KEYCLOAK_CLIENT_ID'),
        'client_secret' => (string) getenv('KEYCLOAK_CLIENT_SECRET'),
        'redirect_uri' => (string) getenv('KEYCLOAK_REDIRECT_URI'),
        'role' => (string) getenv('KEYCLOAK_ROLE'),
        'domain' => mb_strtolower((string) getenv('KEYCLOAK_MAIL_DOMAIN')),
        'key' => (string) getenv('KEYCLOAK_LOGIN_KEY')
    );
    foreach ($c as $name => $value) {
        if ($value === '') {
            Hm_Functions::cease('keycloak_login: missing setting '.$name);
        }
    }
    if (strlen($c['key']) < 32) {
        Hm_Functions::cease('keycloak_login: KEYCLOAK_LOGIN_KEY is too short');
    }
    return $c;
}}

/**
 * Code → tokens at Keycloak's token endpoint, and the ID token's claims if
 * they are for us. The token comes straight from Keycloak over TLS with our
 * client secret, so its TLS check stands in for checking the signature
 * (OpenID Connect Core 3.1.3.7, 6); issuer, audience, expiry and nonce are
 * checked here.
 * @subpackage keycloak_login/functions
 */
if (!hm_exists('keycloak_login_exchange')) {
function keycloak_login_exchange($c, $code, $verifier, $nonce) {
    $ch = curl_init($c['issuer'].'/protocol/openid-connect/token');
    curl_setopt_array($ch, array(
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query(array(
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => $c['redirect_uri'],
            'client_id' => $c['client_id'],
            'client_secret' => $c['client_secret'],
            'code_verifier' => $verifier
        )),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_HTTPHEADER => array('Accept: application/json')
    ));
    $body = curl_exec($ch);
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($status !== 200 || !is_string($body)) {
        Hm_Debug::add(sprintf('keycloak_login: token endpoint answered %s', $status), 'warning');
        return false;
    }
    $tokens = json_decode($body, true);
    $parts = explode('.', (string) ($tokens['id_token'] ?? ''));
    if (count($parts) !== 3) {
        return false;
    }
    $claims = json_decode(keycloak_login_unb64($parts[1]), true);
    if (!is_array($claims) || empty($claims['sub'])) {
        return false;
    }
    $aud = (array) ($claims['aud'] ?? array());
    if (($claims['iss'] ?? '') !== $c['issuer'] || !in_array($c['client_id'], $aud, true) ||
        ($claims['exp'] ?? 0) < time() || !hash_equals($nonce, (string) ($claims['nonce'] ?? ''))) {
        return false;
    }
    return $claims;
}}

/**
 * @subpackage keycloak_login/functions
 */
if (!hm_exists('keycloak_login_in_domain')) {
function keycloak_login_in_domain($email, $domain) {
    $at = mb_strrpos($email, '@');
    return $at > 0 && mb_substr($email, $at + 1) === $domain;
}}

/**
 * The table, made on first use (Cypht's own setup only creates its tables).
 * @subpackage keycloak_login/functions
 */
if (!hm_exists('keycloak_login_db')) {
function keycloak_login_db($config) {
    $dbh = Hm_DB::connect($config);
    if (!$dbh) {
        Hm_Functions::cease('keycloak_login: no database');
    }
    $dbh->exec('create table if not exists keycloak_login (
        sub varchar(255) primary key,
        email varchar(255) not null,
        secret text not null,
        updated_at timestamp not null default now())');
    return $dbh;
}}

/**
 * The stored mailbox password for this Keycloak user, or false. Only used
 * for the mailbox it was stored for.
 * @subpackage keycloak_login/functions
 */
if (!hm_exists('keycloak_login_stored')) {
function keycloak_login_stored($config, $c, $sub, $email) {
    $row = Hm_DB::execute(keycloak_login_db($config), 'select email, secret from keycloak_login where sub=?', array($sub));
    if (!is_array($row) || $row['email'] !== $email) {
        return false;
    }
    return Hm_Crypt::plaintext($row['secret'], $c['key'].'|'.$sub);
}}

/**
 * A keyed hash of a mailbox password, to tell later whether the stored one is
 * still the one a session logged in with.
 * @subpackage keycloak_login/functions
 */
if (!hm_exists('keycloak_login_password_check')) {
function keycloak_login_password_check($c, $sub, $password) {
    return hash_hmac('sha256', 'autosave|'.$sub.'|'.$password, $c['key']);
}}

/**
 * @subpackage keycloak_login/functions
 */
if (!hm_exists('keycloak_login_store')) {
function keycloak_login_store($config, $c, $sub, $email, $password) {
    Hm_DB::execute(keycloak_login_db($config),
        'insert into keycloak_login (sub, email, secret) values (?, ?, ?) '.
        'on conflict (sub) do update set email = excluded.email, secret = excluded.secret, updated_at = now()',
        array($sub, $email, Hm_Crypt::ciphertext($password, $c['key'].'|'.$sub)));
}}

/**
 * A small page of our own (link and errors), outside Cypht's page layout.
 * @subpackage keycloak_login/functions
 */
if (!hm_exists('keycloak_login_page')) {
function keycloak_login_page($title, $body) {
    Hm_Functions::header('Content-Type: text/html; charset=utf-8');
    Hm_Functions::header('Cache-Control: no-store');
    Hm_Functions::cease('<!doctype html><html lang="en"><head><meta charset="utf-8">'.
        '<meta name="viewport" content="width=device-width, initial-scale=1">'.
        '<title>'.htmlspecialchars($title).' · Cypht</title><style>'.
        ':root{color-scheme:light dark;--bg:#f6f5f4;--card:#fff;--text:#1f1d1d;--muted:#6b6767;--line:#dcd8d6;--accent:#5d7a82;--err:#a33a2f}'.
        '@media (prefers-color-scheme:dark){:root{--bg:#1b1818;--card:#242020;--text:#ece8e6;--muted:#a19b98;--line:#3a3434;--accent:#8aa1a8;--err:#e0857a}}'.
        'body{margin:0;min-height:100vh;display:grid;place-items:center;background:var(--bg);color:var(--text);font:16px/1.5 system-ui,sans-serif}'.
        'main{width:min(420px,100% - 32px);background:var(--card);border:1px solid var(--line);border-radius:12px;padding:28px}'.
        'h1{font-size:1.25rem;margin:0 0 12px}p{margin:0 0 16px;color:var(--muted)}.error{color:var(--err)}'.
        'label{display:block;font-size:.875rem;margin:12px 0 4px}'.
        'input{box-sizing:border-box;width:100%;padding:10px 12px;border:1px solid var(--line);border-radius:8px;background:transparent;color:inherit;font:inherit}'.
        'input[readonly]{color:var(--muted)}input:focus-visible,button:focus-visible,a:focus-visible{outline:2px solid var(--accent);outline-offset:2px}'.
        'button{margin-top:20px;width:100%;padding:10px;border:0;border-radius:8px;background:var(--accent);color:#fff;font:inherit;font-weight:600;cursor:pointer}'.
        'a{color:var(--accent)}</style></head><body><main><h1>'.htmlspecialchars($title).'</h1>'.$body.'</main></body></html>');
}}

/**
 * base64url, for PKCE and the cookie.
 * @subpackage keycloak_login/functions
 */
if (!hm_exists('keycloak_login_b64')) {
function keycloak_login_b64($bytes) {
    return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
}}

if (!hm_exists('keycloak_login_unb64')) {
function keycloak_login_unb64($text) {
    return (string) base64_decode(strtr($text, '-_', '+/'));
}}
