<?php
/**
 * Plugin Name:       Konrado AI
 * Description:       Adds your Konrado AI support chat to every page of your site. Paste your Chat ID under Settings > Konrado AI and you're live.
 * Version:           1.0.4
 * Requires at least: 5.7
 * Requires PHP:      7.4
 * Author:            Konrado.ai
 * Author URI:        https://konrado.ai
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       konrado-ai
 */

if (!defined('ABSPATH')) {
    exit;
}

// Where the chat is served from. A site can point at another Konrado environment by
// defining KONRADO_AI_HOST in wp-config.php, or with the `konrado_ai_host` filter.
const KONRADO_AI_DEFAULT_HOST = 'https://app.konrado.ai';

// The Chat ID is the website-chat channel's public id - the only thing the loader needs.
const KONRADO_AI_WIDGET_ID_PATTERN = '/^wgt_[0-9a-f]{32}$/';

// Identity tokens are redeemed within seconds of page load and are single-use, so five
// minutes is plenty. Konrado rejects anything without `iat`, `exp`, `jti` and `sub`.
const KONRADO_AI_TOKEN_TTL = 300;

// What the plugin and Konrado both derive a WooCommerce shop's pass key with, from the
// consumer secret of the REST key Konrado reads the shop with.
const KONRADO_AI_PASS_KEY_LABEL = 'konrado-identity-v1';

const KONRADO_AI_OPTION_WIDGET_ID = 'konrado_ai_widget_id';
const KONRADO_AI_OPTION_IDENTIFY = 'konrado_ai_identify_users';
const KONRADO_AI_OPTION_SECRET = 'konrado_ai_signing_secret';
const KONRADO_AI_SETTINGS_PAGE = 'konrado-ai';
const KONRADO_AI_DOCS_URL = 'https://docs.konrado.ai/integrations/wordpress';

function konrado_ai_host()
{
    $host = defined('KONRADO_AI_HOST') ? (string) KONRADO_AI_HOST : KONRADO_AI_DEFAULT_HOST;

    return untrailingslashit((string) apply_filters('konrado_ai_host', $host));
}

function konrado_ai_widget_id()
{
    return (string) get_option(KONRADO_AI_OPTION_WIDGET_ID, '');
}

function konrado_ai_identifies_users()
{
    return get_option(KONRADO_AI_OPTION_IDENTIFY, '') === '1';
}

/* -------------------------------------------------------------------------------------------
 * Settings > Konrado AI
 * ---------------------------------------------------------------------------------------- */

register_activation_hook(__FILE__, 'konrado_ai_activate');
add_action('admin_init', 'konrado_ai_register_settings');
add_action('admin_menu', 'konrado_ai_add_settings_page');
add_action('admin_notices', 'konrado_ai_missing_widget_id_notice');
add_action('admin_enqueue_scripts', 'konrado_ai_settings_script');
add_filter('plugin_action_links_' . plugin_basename(__FILE__), 'konrado_ai_action_links');
add_filter('plugin_row_meta', 'konrado_ai_row_meta', 10, 2);

/**
 * A new install starts with "Recognize customers" ticked, saved like any other setting, so the
 * owner sees it ticked and can untick it. A site that already has a Chat ID was set up before, so
 * its box stays as it is: WordPress never stores an unticked box that was not ticked before
 * (update_option skips a value equal to the registered default ''), so there a missing value is
 * the owner's "off". add_option keeps a value the site already stored.
 */
function konrado_ai_activate()
{
    if (konrado_ai_widget_id() === '') {
        add_option(KONRADO_AI_OPTION_IDENTIFY, '1');
    }
}

function konrado_ai_register_settings()
{
    register_setting('konrado_ai', KONRADO_AI_OPTION_WIDGET_ID, [
        'type'              => 'string',
        'sanitize_callback' => 'konrado_ai_sanitize_widget_id',
        'default'           => '',
    ]);
    register_setting('konrado_ai', KONRADO_AI_OPTION_IDENTIFY, [
        'type'              => 'string',
        'sanitize_callback' => 'konrado_ai_sanitize_checkbox',
        'default'           => '',
    ]);
    register_setting('konrado_ai', KONRADO_AI_OPTION_SECRET, [
        'type'              => 'string',
        'sanitize_callback' => 'konrado_ai_sanitize_secret',
        'default'           => '',
    ]);

    add_settings_section('konrado_ai_main', '', '__return_false', KONRADO_AI_SETTINGS_PAGE);

    add_settings_field(
        KONRADO_AI_OPTION_WIDGET_ID,
        __('Chat ID', 'konrado-ai'),
        'konrado_ai_render_widget_id_field',
        KONRADO_AI_SETTINGS_PAGE,
        'konrado_ai_main',
        ['label_for' => KONRADO_AI_OPTION_WIDGET_ID]
    );
    add_settings_field(
        KONRADO_AI_OPTION_IDENTIFY,
        __('Logged-in customers (optional)', 'konrado-ai'),
        'konrado_ai_render_identify_field',
        KONRADO_AI_SETTINGS_PAGE,
        'konrado_ai_main'
    );
    // The secret only means something once recognition is on, so its row starts hidden
    // until the checkbox is ticked (the settings script toggles it without a reload).
    add_settings_field(
        KONRADO_AI_OPTION_SECRET,
        __('Signing secret', 'konrado-ai'),
        'konrado_ai_render_secret_field',
        KONRADO_AI_SETTINGS_PAGE,
        'konrado_ai_main',
        [
            'label_for' => KONRADO_AI_OPTION_SECRET,
            'class'     => 'konrado-ai-secret-row' . (konrado_ai_identifies_users() ? '' : ' hidden'),
        ]
    );
}

function konrado_ai_sanitize_widget_id($value)
{
    $value = strtolower(trim(sanitize_text_field((string) $value)));

    if ($value === '' || preg_match(KONRADO_AI_WIDGET_ID_PATTERN, $value)) {
        return $value;
    }

    // WordPress runs this callback twice on the very first save; report the problem once.
    static $reported = false;

    if (!$reported) {
        $reported = true;
        add_settings_error(
            KONRADO_AI_OPTION_WIDGET_ID,
            'konrado_ai_invalid_widget_id',
            __('That is not a valid Chat ID. It starts with "wgt_" - copy it from your Konrado dashboard.', 'konrado-ai')
        );
    }

    return konrado_ai_widget_id();
}

function konrado_ai_sanitize_checkbox($value)
{
    return $value ? '1' : '';
}

function konrado_ai_sanitize_secret($value)
{
    // The key is base64url, so anything outside that alphabet is a copy-paste artifact.
    return (string) preg_replace('/[^A-Za-z0-9_\-]/', '', (string) $value);
}

function konrado_ai_add_settings_page()
{
    add_options_page(
        __('Konrado AI', 'konrado-ai'),
        __('Konrado AI', 'konrado-ai'),
        'manage_options',
        KONRADO_AI_SETTINGS_PAGE,
        'konrado_ai_render_settings_page'
    );
}

function konrado_ai_render_settings_page()
{
    if (!current_user_can('manage_options')) {
        return;
    }
    ?>
    <div class="wrap">
        <h1><?php echo esc_html(get_admin_page_title()); ?></h1>
        <p>
            <?php esc_html_e('Your Chat ID is in the Konrado dashboard: open your agent, go to the website chat channel, then Install, and choose WordPress.', 'konrado-ai'); ?>
        </p>
        <?php if (konrado_ai_identifies_users() && get_option(KONRADO_AI_OPTION_SECRET, '') === '') : ?>
            <div class="notice notice-info inline">
                <p><?php esc_html_e('On a WooCommerce shop connected to Konrado, you need nothing else: the plugin signs with the key your shop gave Konrado when you connected it. On any other site, paste the signing secret below.', 'konrado-ai'); ?></p>
            </div>
        <?php endif; ?>
        <form action="options.php" method="post">
            <?php
            settings_fields('konrado_ai');
            do_settings_sections(KONRADO_AI_SETTINGS_PAGE);
            submit_button();
            ?>
        </form>
    </div>
    <?php
}

function konrado_ai_render_widget_id_field()
{
    printf(
        '<input type="text" id="%1$s" name="%1$s" value="%2$s" class="regular-text code" placeholder="wgt_..." autocomplete="off" spellcheck="false" />',
        esc_attr(KONRADO_AI_OPTION_WIDGET_ID),
        esc_attr(konrado_ai_widget_id())
    );
}

function konrado_ai_render_identify_field()
{
    printf(
        '<label for="%1$s"><input type="checkbox" id="%1$s" name="%1$s" value="1" %2$s /> %3$s</label>',
        esc_attr(KONRADO_AI_OPTION_IDENTIFY),
        checked(konrado_ai_identifies_users(), true, false),
        esc_html__('Recognize customers who are logged in to WordPress', 'konrado-ai')
    );
    echo '<p class="description">';
    esc_html_e('The agent knows who is writing: their name, e-mail and WordPress user ID, so it does not have to ask for them. On a WooCommerce shop connected to Konrado, it also gets their username and can answer about their own orders without asking for an order number. Visitors who are not logged in always chat anonymously. Untick the box and nobody is recognized.', 'konrado-ai');
    echo '</p><p class="description">';
    printf(
        '%s <a href="%s" target="_blank" rel="noopener noreferrer">%s</a>',
        esc_html__('Why a signature: the chat is on a public page, and anyone could type another person\'s name or e-mail into it. So the plugin signs the customer\'s details on your server while the page is built, and Konrado checks the signature. Without a valid signature, the visitor simply chats anonymously, and nothing breaks.', 'konrado-ai'),
        esc_url(KONRADO_AI_DOCS_URL . '#recognize-logged-in-customers'),
        esc_html__('Learn more', 'konrado-ai')
    );
    echo '</p>';
}

function konrado_ai_render_secret_field()
{
    printf(
        '<input type="password" id="%1$s" name="%1$s" value="%2$s" class="regular-text code" autocomplete="new-password" spellcheck="false" />',
        esc_attr(KONRADO_AI_OPTION_SECRET),
        esc_attr((string) get_option(KONRADO_AI_OPTION_SECRET, ''))
    );
    echo '<p class="description">';
    printf(
        /* translators: %s: a link to the Konrado dashboard. */
        esc_html__('Copy it from Identity verification on the Install page of your %s. Keep it private, like a password.', 'konrado-ai'),
        sprintf(
            '<a href="%s" target="_blank" rel="noopener noreferrer">%s</a>',
            esc_url(konrado_ai_host() . '/dashboard'),
            esc_html__('Konrado dashboard', 'konrado-ai')
        )
    );
    echo '</p>';
}

/**
 * Shows the Signing secret row only while the checkbox is ticked. The row's starting state is
 * rendered server-side, so this only handles clicks.
 */
function konrado_ai_settings_script($hook_suffix)
{
    if ($hook_suffix !== 'settings_page_' . KONRADO_AI_SETTINGS_PAGE) {
        return;
    }

    wp_register_script('konrado-ai-settings', false, [], '1.0.4', true);
    wp_enqueue_script('konrado-ai-settings');
    wp_add_inline_script('konrado-ai-settings', sprintf(
        "document.addEventListener('DOMContentLoaded', function () {
            var toggle = document.getElementById(%s);
            var row = document.querySelector('.konrado-ai-secret-row');
            if (!toggle || !row) { return; }
            toggle.addEventListener('change', function () { row.classList.toggle('hidden', !toggle.checked); });
        });",
        wp_json_encode(KONRADO_AI_OPTION_IDENTIFY)
    ));
}

function konrado_ai_missing_widget_id_notice()
{
    $screen = function_exists('get_current_screen') ? get_current_screen() : null;

    if (!current_user_can('manage_options') || konrado_ai_widget_id() !== '' || !$screen || $screen->id !== 'plugins') {
        return;
    }

    printf(
        '<div class="notice notice-warning"><p>%s <a href="%s">%s</a></p></div>',
        esc_html__('Konrado AI is active, but the chat will not appear until you add your Chat ID.', 'konrado-ai'),
        esc_url(admin_url('options-general.php?page=' . KONRADO_AI_SETTINGS_PAGE)),
        esc_html__('Add it now', 'konrado-ai')
    );
}

function konrado_ai_action_links($links)
{
    array_unshift($links, sprintf(
        '<a href="%s">%s</a>',
        esc_url(admin_url('options-general.php?page=' . KONRADO_AI_SETTINGS_PAGE)),
        esc_html__('Settings', 'konrado-ai')
    ));

    return $links;
}

/**
 * Adds "Docs" to the plugin's row on the Plugins screen, after "Visit plugin site".
 */
function konrado_ai_row_meta($links, $file)
{
    if ($file !== plugin_basename(__FILE__)) {
        return $links;
    }

    $links[] = sprintf(
        '<a href="%s" target="_blank" rel="noopener noreferrer">%s</a>',
        esc_url(KONRADO_AI_DOCS_URL),
        esc_html__('Docs', 'konrado-ai')
    );

    return $links;
}

/* -------------------------------------------------------------------------------------------
 * The chat on the site
 * ---------------------------------------------------------------------------------------- */

add_action('wp_footer', 'konrado_ai_print_loader', 100);

function konrado_ai_print_loader()
{
    $widget_id = konrado_ai_widget_id();

    if ($widget_id === '') {
        return;
    }

    $attributes = [
        'async'                  => true,
        'src'                    => konrado_ai_host() . '/website-chat/v1/loader.js',
        'data-konrado-widget-id' => $widget_id,
        // The loader finds Konrado from its own URL and reads the Chat ID from this tag. A
        // speed plugin that copies it into a combined file on the site's own domain breaks both,
        // so these ask each optimizer to leave the tag as it is.
        'data-no-optimize'       => '1',     // LiteSpeed Cache; must be non-empty
        'data-cfasync'           => 'false', // Cloudflare Rocket Loader, also LiteSpeed Cache
        'data-noptimize'         => true,    // Autoptimize
    ];

    // Signed-out visitors, sites with "Recognize customers" unticked, and sites with neither a
    // secret nor a WooCommerce Konrado key get the plain anonymous tag.
    $token = konrado_ai_identity_token();

    if ($token !== '') {
        $attributes['data-konrado-user-token'] = $token;
    }

    wp_print_script_tag($attributes);
}

/**
 * A short-lived, single-use HS256 token for the logged-in WordPress user, or '' when there is
 * no one to identify. Konrado verifies it with the same key. Only while the owner keeps
 * "Recognize customers" ticked.
 *
 * On a WooCommerce shop Konrado is connected to, that is the WooCommerce pass, signed with the
 * shop's own Konrado key, even when a signing secret is set: Konrado then looks the customer's
 * orders up by their user id. A site that hooks `konrado_ai_customer_id` maps its users to
 * help-desk clients itself, so it keeps its token.
 */
function konrado_ai_identity_token()
{
    if (!konrado_ai_identifies_users() || !is_user_logged_in()) {
        return '';
    }

    if (!has_filter('konrado_ai_customer_id')) {
        $key = konrado_ai_woocommerce_key();

        if ($key) {
            return konrado_ai_woocommerce_pass($key, wp_get_current_user());
        }
    }

    $secret = (string) get_option(KONRADO_AI_OPTION_SECRET, '');

    if ($secret === '') {
        return '';
    }

    $user = wp_get_current_user();

    if (!$user || !$user->exists()) {
        return '';
    }

    // Konrado reads `sub` as the customer's id in the organization's help desk (WHMCS and
    // the like) and gives the agent read-only access to THAT client's invoices, services and
    // tickets. A WordPress user id is not a help-desk id - user 5 here is somebody else's
    // client 5 there - so the default id is signed with `platform: wordpress`. No help desk
    // is called that, so Konrado matches it to no client and the agent only learns the name
    // and e-mail. A site whose WordPress users map to help-desk clients returns the real
    // client id from the `konrado_ai_customer_id` filter, signed without `platform`.
    $default_id = 'wp:' . $user->ID;
    $customer_id = (string) apply_filters('konrado_ai_customer_id', $default_id, $user);

    if ($customer_id === '') {
        return '';
    }

    return konrado_ai_sign_user($user, [
        'sub'      => $customer_id,                                      // your id for this customer
        'platform' => $customer_id === $default_id ? 'wordpress' : null, // the system `sub` is from
    ], $secret);
}

/**
 * The pass Konrado's WooCommerce connection verifies: `sub` is the WordPress user id, which is
 * the WooCommerce customer id its order lookup reads, and the key is derived from the consumer
 * secret, so the secret itself never signs anything.
 *
 * ⚠️ SECURITY: the consumer secret never leaves the server. Of the key, the page gets only `kid`,
 * the 7 characters of the consumer key WooCommerce itself shows in its key list, and the
 * signature made with the derived key.
 */
function konrado_ai_woocommerce_pass($key, $user)
{
    return konrado_ai_sign_user(
        $user,
        ['sub' => (string) $user->ID, 'login' => $user->user_login],
        hash_hmac('sha256', KONRADO_AI_PASS_KEY_LABEL, $key->consumer_secret, true),
        ['kid' => $key->truncated_key]
    );
}

/**
 * The WooCommerce REST key Konrado reads this shop with, or null.
 *
 * Konrado reads the shop with its key every hour, and WooCommerce writes the time of each use to
 * the key's `last_access`, so the most recently used "Konrado" key is the one Konrado holds. A
 * key a failed connect or an earlier "Approve again" left behind is not used, so its
 * `last_access` goes stale or stays empty. The one-click approval names its key
 * "Konrado.AI - API (<date>)"; for a key made by hand, Konrado's paste guide says to type
 * "Konrado" in Description. A site that switches WooCommerce's access log off has no recent
 * `last_access` and keeps the setting-based token.
 */
function konrado_ai_woocommerce_key()
{
    // Once per page render. ⚠️ Never wp_cache_set: on a site with a persistent object cache
    // (Redis, Memcached) that would copy the consumer secret to the cache server.
    static $key = false;

    if ($key === false) {
        global $wpdb;

        $key = class_exists('WooCommerce') ? $wpdb->get_row($wpdb->prepare(
            "SELECT truncated_key, consumer_secret FROM {$wpdb->prefix}woocommerce_api_keys
             WHERE description LIKE %s AND permissions IN ('read', 'read_write') AND last_access >= %s
             ORDER BY last_access DESC LIMIT 1",
            $wpdb->esc_like('Konrado') . '%',
            // The site's time, as `last_access` is written with current_time('mysql').
            wp_date('Y-m-d H:i:s', time() - 2 * DAY_IN_SECONDS)
        )) : null;
    }

    return $key;
}

/**
 * An HS256 token for `$user`, valid for KONRADO_AI_TOKEN_TTL: `$claims` plus the e-mail and name
 * shown to the agent and the `iat`, `exp` and `jti` Konrado requires. A null claim is left out.
 */
function konrado_ai_sign_user($user, array $claims, $key, array $header = [])
{
    $now = time();
    $claims = array_filter($claims + [
        'email' => $user->user_email !== '' ? $user->user_email : null,
        'name'  => $user->display_name !== '' ? $user->display_name : null,
        'iat'   => $now,
        'exp'   => $now + KONRADO_AI_TOKEN_TTL, // redeemed on page load
        'jti'   => bin2hex(random_bytes(16)),   // random per render
    ], static function ($value) {
        return $value !== null;
    });

    $payload = konrado_ai_base64url(wp_json_encode(['alg' => 'HS256', 'typ' => 'JWT'] + $header))
        . '.' . konrado_ai_base64url(wp_json_encode($claims));

    return $payload . '.' . konrado_ai_base64url(hash_hmac('sha256', $payload, $key, true));
}

function konrado_ai_base64url($data)
{
    return rtrim(strtr(base64_encode((string) $data), '+/', '-_'), '=');
}
