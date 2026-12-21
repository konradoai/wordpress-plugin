<?php
/**
 * Plugin Name:       Konrado AI
 * Description:       Adds your Konrado AI support chat to every page of your site. Paste your Chat ID under Settings > Konrado AI and you're live.
 * Version:           1.0.5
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
const KONRADO_AI_PRIVACY_URL = 'https://konrado.ai/privacy-policy';
const KONRADO_AI_LOADER_HANDLE = 'konrado-ai-chat';

// What the settings page's help texts may print, for wp_kses: a link and bold words.
const KONRADO_AI_HELP_HTML = [
    'a'      => ['href' => true, 'target' => true, 'rel' => true],
    'strong' => [],
];

// The tags and attributes of the settings page's icons, for wp_kses.
const KONRADO_AI_ICON_HTML = [
    'path'     => ['d' => true, 'stroke-width' => true],
    'circle'   => ['cx' => true, 'cy' => true, 'r' => true, 'fill' => true],
    'rect'     => ['width' => true, 'height' => true, 'x' => true, 'y' => true, 'rx' => true, 'ry' => true],
    'polyline' => ['points' => true],
];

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
add_action('admin_enqueue_scripts', 'konrado_ai_settings_assets');
add_filter('plugin_action_links_' . plugin_basename(__FILE__), 'konrado_ai_action_links');
add_filter('plugin_row_meta', 'konrado_ai_row_meta', 10, 2);

/**
 * A new install starts with "Recognize logged-in customers" on, saved like any other setting, so
 * the owner sees it on and can switch it off. A site that already has a Chat ID was set up before,
 * so its setting stays as it is: WordPress never stores an unticked checkbox that was not ticked
 * before (update_option skips a value equal to the registered default ''), so there a missing
 * value is the owner's "off". add_option keeps a value the site already stored.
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
    // Not posted: a shop that signs through WooCommerce shows no secret field, and options.php
    // saves a field it did not get as null. Saving the page there keeps the stored secret.
    if ($value === null) {
        return (string) get_option(KONRADO_AI_OPTION_SECRET, '');
    }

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

/**
 * The settings page: the chat, then logged-in customers with ONE status panel, picked here from
 * how the chat tag signs (WooCommerce key, saved secret, or nothing yet). The switch is the real
 * checkbox; the settings script swaps the on and off blocks without a reload.
 */
function konrado_ai_render_settings_page()
{
    if (!current_user_can('manage_options')) {
        return;
    }

    $widget_id = konrado_ai_widget_id();
    $recognizes = konrado_ai_identifies_users();
    $secret = (string) get_option(KONRADO_AI_OPTION_SECRET, '');
    $dashboard = konrado_ai_host() . '/dashboard';
    ?>
    <div class="wrap konrado-ai-settings">
        <div class="kai-header">
            <div class="kai-brand">
                <span class="kai-mark">
                    <svg width="26" height="26" viewBox="0 0 74 74" fill="#10D0A1" aria-hidden="true" focusable="false"><path d="M60.6236 46.1825C59.489 43.9345 58.2731 41.7706 56.9811 39.6976C50.8233 49.2949 40.5136 57.8821 27.4513 63.2222L31.8213 74C45.3314 68.4778 55.3772 58.2119 60.6236 46.1825Z"/><path d="M33.8941 59.3247C35.6811 58.3273 37.4092 57.2764 39.0746 56.1762C27.5827 50.6452 16.9477 39.094 10.7327 23.7655L0 28.1532C6.42456 44.0028 19.2987 55.117 33.8941 59.3247Z"/><path d="M51.1153 10.7778L46.7454 0C31.3717 6.28498 20.4782 18.7142 16.0498 32.897C17.1241 34.6744 18.258 36.3793 19.436 38.0224C25.1546 26.9493 36.3873 16.7988 51.1153 10.7778Z"/><path d="M74 45.58C68.0323 30.8616 56.5064 20.2297 43.205 15.4153C41.2847 16.5465 39.4369 17.7383 37.6671 18.9865C48.0916 24.9512 57.5481 35.8643 63.2666 49.968L74 45.58Z"/><path d="M38.5722 44.715C42.2593 44.715 45.2484 41.7136 45.2484 38.0112C45.2484 34.3088 42.2593 31.3074 38.5722 31.3074C34.885 31.3074 31.896 34.3088 31.896 38.0112C31.896 41.7136 34.885 44.715 38.5722 44.715Z"/></svg>
                </span>
                <div>
                    <h1><?php echo esc_html(get_admin_page_title()); ?></h1>
                    <p class="kai-tagline"><?php esc_html_e('Your AI agent, in a chat on every page of this site.', 'konrado-ai'); ?></p>
                </div>
            </div>
            <div class="kai-links">
                <a class="kai-button" href="<?php echo esc_url(KONRADO_AI_DOCS_URL); ?>" target="_blank" rel="noopener noreferrer"><?php konrado_ai_icon('book', 14); esc_html_e('Docs', 'konrado-ai'); ?></a>
                <a class="kai-button" href="<?php echo esc_url($dashboard); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Konrado dashboard', 'konrado-ai'); konrado_ai_icon('external', 13); ?></a>
            </div>
        </div>
        <hr class="wp-header-end">

        <form action="options.php" method="post">
            <?php settings_fields('konrado_ai'); ?>

            <section class="kai-card">
                <div class="kai-card-head">
                    <h2><?php konrado_ai_icon('chat'); esc_html_e('Chat on your site', 'konrado-ai'); ?></h2>
                    <?php if ($widget_id !== '') : ?>
                        <span class="kai-badge is-green"><?php esc_html_e('Added to every page', 'konrado-ai'); ?></span>
                    <?php else : ?>
                        <span class="kai-badge is-amber"><?php esc_html_e('Not set up yet', 'konrado-ai'); ?></span>
                    <?php endif; ?>
                </div>
                <div class="kai-card-body kai-field">
                    <label for="<?php echo esc_attr(KONRADO_AI_OPTION_WIDGET_ID); ?>"><?php esc_html_e('Chat ID', 'konrado-ai'); ?></label>
                    <input type="text" id="<?php echo esc_attr(KONRADO_AI_OPTION_WIDGET_ID); ?>" name="<?php echo esc_attr(KONRADO_AI_OPTION_WIDGET_ID); ?>" value="<?php echo esc_attr($widget_id); ?>" class="kai-input is-code" placeholder="wgt_..." autocomplete="off" spellcheck="false">
                    <p class="kai-help">
                        <?php
                        printf(
                            /* translators: %s: the menu path in Konrado, "Live chat › Install › WordPress", in bold. */
                            esc_html__('In Konrado, open your agent, then %s, and copy the Chat ID.', 'konrado-ai'),
                            '<strong>' . esc_html__('Live chat › Install › WordPress', 'konrado-ai') . '</strong>'
                        );
                        ?>
                    </p>
                </div>
            </section>

            <section class="kai-card kai-recognize<?php echo $recognizes ? ' is-on' : ''; ?>">
                <div class="kai-card-head">
                    <div class="kai-title">
                        <?php konrado_ai_icon('user'); ?>
                        <div>
                            <h2 id="kai-recognize-title"><?php esc_html_e('Recognize logged-in customers', 'konrado-ai'); ?></h2>
                            <p class="kai-help">
                                <?php
                                // What leaves the site, where the owner turns it off (WordPress.org guideline 7).
                                echo wp_kses(sprintf(
                                    /* translators: %s: a link to Konrado's privacy policy, "Privacy policy". */
                                    esc_html__('On by default. Konrado (app.konrado.ai) then gets each logged-in user\'s WordPress user ID, name and e-mail, signed by your site, so the agent never asks for them. On a WooCommerce shop connected to Konrado, also their username. Visitors who are not logged in always chat anonymously. %s', 'konrado-ai'),
                                    konrado_ai_new_tab_link(KONRADO_AI_PRIVACY_URL, __('Privacy policy', 'konrado-ai'))
                                ), KONRADO_AI_HELP_HTML);
                                ?>
                            </p>
                        </div>
                    </div>
                    <div class="kai-switch-row">
                        <span class="kai-switch-state" aria-hidden="true"><span class="kai-when-on"><?php esc_html_e('On', 'konrado-ai'); ?></span><span class="kai-when-off"><?php esc_html_e('Off', 'konrado-ai'); ?></span></span>
                        <span class="kai-switch">
                            <input type="checkbox" role="switch" id="<?php echo esc_attr(KONRADO_AI_OPTION_IDENTIFY); ?>" name="<?php echo esc_attr(KONRADO_AI_OPTION_IDENTIFY); ?>" value="1" aria-labelledby="kai-recognize-title" <?php checked($recognizes); ?>>
                            <span class="kai-switch-track" aria-hidden="true"></span>
                        </span>
                    </div>
                </div>

                <div class="kai-card-body kai-when-on">
                    <div class="kai-tiles">
                        <div class="kai-tile">
                            <?php konrado_ai_icon('check', 16); ?>
                            <div><strong><?php esc_html_e('ID, name and e-mail', 'konrado-ai'); ?></strong><span><?php esc_html_e('Konrado gets them on every site, so the agent knows who is writing.', 'konrado-ai'); ?></span></div>
                        </div>
                        <div class="kai-tile">
                            <?php konrado_ai_icon('package', 16); ?>
                            <div><strong><?php esc_html_e('Their own orders', 'konrado-ai'); ?></strong><span><?php esc_html_e('On a WooCommerce shop connected to Konrado, it also gets their username and finds their orders. No order number needed.', 'konrado-ai'); ?></span></div>
                        </div>
                    </div>

                    <?php if (konrado_ai_signing_woocommerce_key()) : ?>
                        <div class="kai-panel is-green">
                            <div class="kai-panel-head">
                                <?php konrado_ai_icon('shield', 20); ?>
                                <div>
                                    <strong class="kai-panel-title"><?php esc_html_e('Signed through your WooCommerce connection', 'konrado-ai'); ?></strong>
                                    <span class="kai-panel-text"><?php esc_html_e('This shop is connected to Konrado, so the plugin signs with the key your shop gave Konrado. Nothing to set up.', 'konrado-ai'); ?></span>
                                </div>
                            </div>
                        </div>
                    <?php else : ?>
                        <div class="kai-panel <?php echo $secret === '' ? 'is-amber' : 'is-green'; ?>">
                            <div class="kai-panel-head">
                                <?php if ($secret === '') : ?>
                                    <?php konrado_ai_icon('key', 20); ?>
                                    <div>
                                        <strong class="kai-panel-title"><?php esc_html_e('One step left: add your signing secret', 'konrado-ai'); ?></strong>
                                        <span class="kai-panel-text"><?php esc_html_e('Until you add it, every visitor chats anonymously.', 'konrado-ai'); ?></span>
                                    </div>
                                <?php else : ?>
                                    <?php konrado_ai_icon('shield', 20); ?>
                                    <div>
                                        <strong class="kai-panel-title"><?php esc_html_e('Signed with your signing secret', 'konrado-ai'); ?></strong>
                                        <span class="kai-panel-text"><?php esc_html_e('Konrado checks each signature with the same secret.', 'konrado-ai'); ?></span>
                                    </div>
                                <?php endif; ?>
                            </div>
                            <div class="kai-field">
                                <label for="<?php echo esc_attr(KONRADO_AI_OPTION_SECRET); ?>"><?php esc_html_e('Signing secret', 'konrado-ai'); ?></label>
                                <input type="password" id="<?php echo esc_attr(KONRADO_AI_OPTION_SECRET); ?>" name="<?php echo esc_attr(KONRADO_AI_OPTION_SECRET); ?>" value="<?php echo esc_attr($secret); ?>" class="kai-input" placeholder="<?php esc_attr_e('Paste the secret here', 'konrado-ai'); ?>" autocomplete="new-password" spellcheck="false">
                                <p class="kai-help">
                                    <?php
                                    if ($secret === '') {
                                        echo wp_kses(sprintf(
                                            /* translators: 1: "Identity verification" in bold, 2: a link to the Konrado dashboard. */
                                            esc_html__('Copy it from %1$s on the Install page in your %2$s. Keep it private, like a password.', 'konrado-ai'),
                                            '<strong>' . esc_html__('Identity verification', 'konrado-ai') . '</strong>',
                                            konrado_ai_new_tab_link($dashboard, __('Konrado dashboard', 'konrado-ai'))
                                        ), KONRADO_AI_HELP_HTML);
                                    } else {
                                        echo wp_kses(sprintf(
                                            /* translators: %s: a link to the Konrado dashboard. */
                                            esc_html__('To change it, paste the new one from your %s. Keep it private, like a password.', 'konrado-ai'),
                                            konrado_ai_new_tab_link($dashboard, __('Konrado dashboard', 'konrado-ai'))
                                        ), KONRADO_AI_HELP_HTML);
                                    }
                                    ?>
                                </p>
                                <?php if ($secret === '' && class_exists('WooCommerce')) : ?>
                                    <p class="kai-help">
                                        <?php
                                        echo wp_kses(sprintf(
                                            /* translators: %s: a link to the Konrado dashboard, "Connect it in Konrado". */
                                            esc_html__('Running WooCommerce? %s instead, and you need no secret.', 'konrado-ai'),
                                            konrado_ai_new_tab_link($dashboard, __('Connect it in Konrado', 'konrado-ai'))
                                        ), KONRADO_AI_HELP_HTML);
                                        ?>
                                    </p>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="kai-card-body kai-when-off">
                    <div class="kai-panel is-grey">
                        <div class="kai-panel-head">
                            <?php konrado_ai_icon('info', 20); ?>
                            <div>
                                <strong class="kai-panel-title"><?php esc_html_e('Off. Nobody is recognized.', 'konrado-ai'); ?></strong>
                                <span class="kai-panel-text"><?php esc_html_e('Every visitor chats anonymously, logged in or not. Switch it on to let the agent know who is writing.', 'konrado-ai'); ?></span>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="kai-card-foot">
                    <?php konrado_ai_icon('lock', 15); ?>
                    <p>
                        <strong><?php esc_html_e('Why a signature?', 'konrado-ai'); ?></strong>
                        <?php esc_html_e('The chat is on a public page, so anyone could type another person\'s name or e-mail into it. Your server signs the real details while it builds the page, and Konrado checks the signature. Without a valid one, the visitor chats anonymously and nothing breaks.', 'konrado-ai'); ?>
                        <?php echo wp_kses(konrado_ai_new_tab_link(KONRADO_AI_DOCS_URL . '#recognize-logged-in-customers', __('Learn more', 'konrado-ai')), KONRADO_AI_HELP_HTML); ?>
                    </p>
                </div>
            </section>

            <p><button type="submit" class="kai-save"><?php esc_html_e('Save changes', 'konrado-ai'); ?></button></p>
        </form>
    </div>
    <?php
}

/**
 * `<a>` to `$url` in a new tab, with `$text` escaped.
 */
function konrado_ai_new_tab_link($url, $text)
{
    return sprintf(
        '<a href="%s" target="_blank" rel="noopener noreferrer">%s</a>',
        esc_url($url),
        esc_html($text)
    );
}

/**
 * Prints one of the settings page's Lucide icons, stroked in the text colour around it.
 */
function konrado_ai_icon($name, $size = 18)
{
    static $icons = [
        'book'     => '<path d="M12 5v16"></path><path d="M20.001 19A2 2 0 0022 17V5a2 2 0 00-1.999-2L16 3.002A5 5 0 0012 5a5 5 0 00-4-2H4a2 2 0 00-2 2v12a2 2 0 001.999 2H8a5 5 0 014 2 5 5 0 014-2z"></path>',
        'external' => '<path d="M15 3h6v6"></path><path d="M10 14 21 3"></path><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"></path>',
        'chat'     => '<path d="M2.992 16.342a2 2 0 0 1 .094 1.167l-1.065 3.29a1 1 0 0 0 1.236 1.168l3.413-.998a2 2 0 0 1 1.099.092 10 10 0 1 0-4.777-4.719"></path>',
        'user'     => '<circle cx="12" cy="8" r="5"></circle><path d="M20 21a8 8 0 0 0-16 0"></path>',
        'check'    => '<path d="M20 6 9 17l-5-5" stroke-width="2.4"></path>',
        'package'  => '<path d="M11 21.73a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73z"></path><path d="M12 22V12"></path><polyline points="3.29 7 12 12 20.71 7"></polyline><path d="m7.5 4.27 9 5.15"></path>',
        'shield'   => '<path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z"></path><path d="m9 12 2 2 4-4"></path>',
        'key'      => '<path d="M2.586 17.414A2 2 0 0 0 2 18.828V21a1 1 0 0 0 1 1h3a1 1 0 0 0 1-1v-1a1 1 0 0 1 1-1h1a1 1 0 0 0 1-1v-1a1 1 0 0 1 1-1h.172a2 2 0 0 0 1.414-.586l.814-.814a6.5 6.5 0 1 0-4-4z"></path><circle cx="16.5" cy="7.5" r=".5" fill="currentColor"></circle>',
        'info'     => '<circle cx="12" cy="12" r="10"></circle><path d="M12 16v-4"></path><path d="M12 8h.01"></path>',
        'lock'     => '<rect width="18" height="11" x="3" y="11" rx="2" ry="2"></rect><path d="M7 11V7a5 5 0 0 1 10 0v4"></path>',
    ];

    printf(
        '<svg class="kai-icon" width="%1$d" height="%1$d" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">%2$s</svg>',
        (int) $size,
        wp_kses($icons[$name], KONRADO_AI_ICON_HTML) // fixed markup from this array, never input
    );
}

/**
 * The settings page's styles and its switch script, on that page only. The page renders both the
 * on and off blocks; the script only follows the switch.
 */
function konrado_ai_settings_assets($hook_suffix)
{
    if ($hook_suffix !== 'settings_page_' . KONRADO_AI_SETTINGS_PAGE) {
        return;
    }

    wp_register_style('konrado-ai-settings', false, [], '1.0.5');
    wp_enqueue_style('konrado-ai-settings');
    wp_add_inline_style('konrado-ai-settings', <<<'CSS'
.konrado-ai-settings{max-width:760px;color:#1d2327}
.konrado-ai-settings a{color:#0a5c47}
.konrado-ai-settings .kai-header{display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:16px;margin:14px 0 18px}
.konrado-ai-settings .kai-brand{display:flex;align-items:center;gap:14px}
.konrado-ai-settings .kai-mark{display:flex;align-items:center;justify-content:center;box-sizing:border-box;width:44px;height:44px;flex:0 0 44px;border:1px solid #dcdcde;border-radius:11px;background:#fff}
.konrado-ai-settings .kai-header h1{margin:0;padding:0;font-size:22px;line-height:1.25;font-weight:600;letter-spacing:-.01em}
.konrado-ai-settings .kai-tagline{margin:2px 0 0;font-size:13px;color:#50575e}
.konrado-ai-settings .kai-links{display:flex;flex-wrap:wrap;gap:8px}
.konrado-ai-settings .kai-button{display:inline-flex;align-items:center;gap:6px;box-sizing:border-box;height:32px;padding:0 12px;border:1px solid #c3c4c7;border-radius:7px;background:#fff;color:#1d2327;font-size:13px;font-weight:500;text-decoration:none}
.konrado-ai-settings .kai-button:hover{border-color:#8c8f94;color:#1d2327}
.konrado-ai-settings .kai-card{margin:0 0 18px;border:1px solid #dcdcde;border-radius:10px;background:#fff}
.konrado-ai-settings .kai-card-head{display:flex;align-items:center;justify-content:space-between;gap:16px;padding:15px 20px;border-bottom:1px solid #f0f0f1}
.konrado-ai-settings .kai-card h2{display:flex;align-items:center;gap:10px;margin:0;font-size:15px;line-height:1.5;font-weight:600}
.konrado-ai-settings .kai-card-head .kai-icon{flex:0 0 auto;color:#068A68}
.konrado-ai-settings .kai-card-body{padding:18px 20px 20px}
.konrado-ai-settings .kai-badge{display:inline-flex;align-items:center;gap:6px;height:24px;padding:0 9px;border-radius:6px;font-size:12px;font-weight:600;white-space:nowrap}
.konrado-ai-settings .kai-badge::before{content:"";width:7px;height:7px;border-radius:50%}
.konrado-ai-settings .kai-badge.is-green{background:#E8F6F0;color:#055E48}
.konrado-ai-settings .kai-badge.is-green::before{background:#068A68}
.konrado-ai-settings .kai-badge.is-amber{background:#FEF7E8;color:#7C3D06}
.konrado-ai-settings .kai-badge.is-amber::before{background:#B45309}
.konrado-ai-settings .kai-field{display:flex;flex-direction:column;gap:7px}
.konrado-ai-settings .kai-field label{font-size:13px;font-weight:600}
.konrado-ai-settings .kai-input{box-sizing:border-box;width:100%;max-width:420px;height:38px;margin:0;padding:0 12px;border:1px solid #8c8f94;border-radius:6px;background:#fff;color:#1d2327;font-size:13px}
.konrado-ai-settings .kai-input.is-code{font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace}
.konrado-ai-settings .kai-help{margin:0;font-size:13px;color:#646970}
.konrado-ai-settings .kai-help strong{color:#3c434a}
.konrado-ai-settings .kai-recognize .kai-card-head{align-items:flex-start;gap:24px;padding:16px 20px;border-bottom:0}
.konrado-ai-settings .kai-recognize .kai-card-body{display:flex;flex-direction:column;gap:14px;padding:0 20px 20px}
.konrado-ai-settings .kai-title{display:flex;gap:10px}
.konrado-ai-settings .kai-title .kai-icon{margin-top:2px}
.konrado-ai-settings .kai-title .kai-help{margin-top:3px}
.konrado-ai-settings .kai-switch-row{display:flex;align-items:center;gap:10px;flex:0 0 auto;padding-top:1px}
.konrado-ai-settings .kai-switch-state{font-size:13px;font-weight:600;color:#50575e}
.konrado-ai-settings .kai-switch{position:relative;width:40px;height:23px;flex:0 0 40px}
.konrado-ai-settings .kai-switch input{position:absolute;z-index:1;top:0;left:0;width:100%;height:100%;margin:0;opacity:0;cursor:pointer}
.konrado-ai-settings .kai-switch-track{position:absolute;top:0;left:0;right:0;bottom:0;border-radius:12px;background:#8c8f94;transition:background-color .15s}
.konrado-ai-settings .kai-switch-track::after{content:"";position:absolute;top:3px;left:3px;width:17px;height:17px;border-radius:50%;background:#fff;box-shadow:0 1px 2px rgba(0,0,0,.25);transition:left .15s}
.konrado-ai-settings .kai-switch input:checked+.kai-switch-track{background:#068A68}
.konrado-ai-settings .kai-switch input:checked+.kai-switch-track::after{left:20px}
.konrado-ai-settings .kai-switch input:focus-visible+.kai-switch-track{box-shadow:0 0 0 2px #fff,0 0 0 4px #2271b1}
.konrado-ai-settings .kai-recognize:not(.is-on) .kai-when-on,.konrado-ai-settings .kai-recognize.is-on .kai-when-off{display:none}
.konrado-ai-settings .kai-tiles{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}
.konrado-ai-settings .kai-tile{display:flex;gap:10px;padding:12px 14px;border-radius:8px;background:#f6f7f7}
.konrado-ai-settings .kai-tile .kai-icon{flex:0 0 auto;margin-top:2px;color:#068A68}
.konrado-ai-settings .kai-tile strong{display:block;font-size:13px;font-weight:600}
.konrado-ai-settings .kai-tile span{display:block;font-size:12.5px;color:#646970}
.konrado-ai-settings .kai-panel{display:flex;flex-direction:column;gap:14px;padding:14px 16px;border:1px solid;border-radius:8px}
.konrado-ai-settings .kai-panel-head{display:flex;gap:12px}
.konrado-ai-settings .kai-panel-head .kai-icon{flex:0 0 auto}
.konrado-ai-settings .kai-panel-title{display:block;font-size:14px;font-weight:600}
.konrado-ai-settings .kai-panel-text{display:block;font-size:13px}
.konrado-ai-settings .kai-panel .kai-field{padding:0 0 2px 32px}
.konrado-ai-settings .kai-panel.is-green{border-color:#BDE5D5;background:#E8F6F0}
.konrado-ai-settings .kai-panel.is-green .kai-icon{color:#068A68}
.konrado-ai-settings .kai-panel.is-green .kai-panel-title{color:#0B4F3E}
.konrado-ai-settings .kai-panel.is-green .kai-panel-text,.konrado-ai-settings .kai-panel.is-green .kai-help{color:#2F5A4E}
.konrado-ai-settings .kai-panel.is-amber{border-color:#F1D8A3;background:#FEF7E8}
.konrado-ai-settings .kai-panel.is-amber .kai-icon{color:#B45309}
.konrado-ai-settings .kai-panel.is-amber .kai-panel-title{color:#7C3D06}
.konrado-ai-settings .kai-panel.is-amber .kai-panel-text{color:#6B4A1F}
.konrado-ai-settings .kai-panel.is-amber .kai-help{color:#50575e}
.konrado-ai-settings .kai-panel.is-grey{border-color:#e2e4e7;background:#f6f7f7}
.konrado-ai-settings .kai-panel.is-grey .kai-icon{color:#646970}
.konrado-ai-settings .kai-panel.is-grey .kai-panel-text{color:#50575e}
.konrado-ai-settings .kai-card-foot{display:flex;gap:10px;padding:14px 20px;border-top:1px solid #f0f0f1;border-radius:0 0 10px 10px;background:#fafafa}
.konrado-ai-settings .kai-card-foot .kai-icon{flex:0 0 auto;margin-top:3px;color:#646970}
.konrado-ai-settings .kai-card-foot p{margin:0;font-size:12.5px;color:#50575e}
.konrado-ai-settings .kai-card-foot strong{color:#3c434a}
.konrado-ai-settings .kai-save{height:38px;padding:0 18px;border:0;border-radius:7px;background:#068A68;color:#fff;font-size:14px;font-weight:600;cursor:pointer}
.konrado-ai-settings .kai-save:hover{background:#057558}
.konrado-ai-settings .kai-save:focus-visible{outline:0;box-shadow:0 0 0 2px #fff,0 0 0 4px #2271b1}
@media (max-width:782px){
.konrado-ai-settings .kai-tiles{grid-template-columns:minmax(0,1fr)}
}
@media (prefers-reduced-motion:reduce){
.konrado-ai-settings .kai-switch-track,.konrado-ai-settings .kai-switch-track::after{transition:none}
}
CSS
    );

    wp_register_script('konrado-ai-settings', false, [], '1.0.5', true);
    wp_enqueue_script('konrado-ai-settings');
    wp_add_inline_script('konrado-ai-settings', sprintf(
        "document.addEventListener('DOMContentLoaded', function () {
            var toggle = document.getElementById(%s);
            var card = document.querySelector('.kai-recognize');
            if (!toggle || !card) { return; }
            toggle.addEventListener('change', function () { card.classList.toggle('is-on', toggle.checked); });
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

    $links[] = konrado_ai_new_tab_link(KONRADO_AI_DOCS_URL, __('Docs', 'konrado-ai'));

    return $links;
}

/* -------------------------------------------------------------------------------------------
 * The chat on the site
 * ---------------------------------------------------------------------------------------- */

add_action('wp_enqueue_scripts', 'konrado_ai_enqueue_loader');
add_filter('script_loader_tag', 'konrado_ai_loader_tag', 10, 2);

function konrado_ai_loader_src()
{
    return konrado_ai_host() . '/website-chat/v1/loader.js';
}

/**
 * The chat loader goes in the footer of every page once a Chat ID is saved.
 */
function konrado_ai_enqueue_loader()
{
    if (konrado_ai_widget_id() === '') {
        return;
    }

    // No version: konrado_ai_loader_tag() prints the loader's own URL, and Konrado versions the chat.
    // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion
    wp_enqueue_script(KONRADO_AI_LOADER_HANDLE, konrado_ai_loader_src(), [], null, true);
}

/**
 * The loader's tag, with the attributes it reads. WordPress passes an enqueued script's tag
 * through the `wp_script_attributes` filter only from 6.4, and the plugin supports 5.7, so this
 * builds the tag itself with wp_get_script_tag(), the same tag 1.0.4 printed.
 */
function konrado_ai_loader_tag($tag, $handle)
{
    if ($handle !== KONRADO_AI_LOADER_HANDLE) {
        return $tag;
    }

    $attributes = [
        'async'                  => true,
        'src'                    => konrado_ai_loader_src(),
        'data-konrado-widget-id' => konrado_ai_widget_id(),
        // The loader finds Konrado from its own URL and reads the Chat ID from this tag. A
        // speed plugin that copies it into a combined file on the site's own domain breaks both,
        // so these ask each optimizer to leave the tag as it is.
        'data-no-optimize'       => '1',     // LiteSpeed Cache; must be non-empty
        'data-cfasync'           => 'false', // Cloudflare Rocket Loader, also LiteSpeed Cache
        'data-noptimize'         => true,    // Autoptimize
    ];

    // Signed-out visitors, sites with "Recognize logged-in customers" off, and sites with neither
    // a secret nor a WooCommerce Konrado key get the plain anonymous tag.
    $token = konrado_ai_identity_token();

    if ($token !== '') {
        $attributes['data-konrado-user-token'] = $token;
    }

    return wp_get_script_tag($attributes);
}

/**
 * A short-lived, single-use HS256 token for the logged-in WordPress user, or '' when there is
 * no one to identify. Konrado verifies it with the same key. Only while the owner keeps
 * "Recognize logged-in customers" on.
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

    $key = konrado_ai_signing_woocommerce_key();

    if ($key) {
        return konrado_ai_woocommerce_pass($key, wp_get_current_user());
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
 * The WooCommerce key the chat tag signs with, or null; the settings page reads it to show the
 * same. None on a site that hooks `konrado_ai_customer_id`: it maps its users to help-desk clients
 * itself.
 */
function konrado_ai_signing_woocommerce_key()
{
    return has_filter('konrado_ai_customer_id') ? null : konrado_ai_woocommerce_key();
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

        // A direct, prepared query: WooCommerce has no function that reads its REST API keys (it
        // reads this table with $wpdb itself), and the result is never cached, as said above.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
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
