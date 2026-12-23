<?php
/**
 * Plugin Name: WP Speed & Vitals Guard — Performance & DB Optimizer
 * Plugin URI:  https://github.com/tandlesaikiran/wp-speed-vitals-guard
 * Description: Fixes slow WordPress sites and poor Core Web Vitals by removing core bloat, deferring scripts, preloading LCP hero images, throttling Heartbeat, optimizing images, and cleaning/optimizing bloated database tables.
 * Version:     1.0.0
 * Author:      Tandle Saikiran
 * Author URI:  https://webzap.in/
 * License:     MIT
 * Requires at least: 6.2
 * Requires PHP: 8.0
 */

if (!defined('ABSPATH')) {
    exit;
}

final class WP_Speed_Vitals_Guard {
    private const OPT = 'wsvg_settings';

    public function __construct() {
        add_action('init', [$this, 'apply_optimizations']);
        add_action('wp_head', [$this, 'output_resource_hints'], 1);
        add_filter('script_loader_tag', [$this, 'defer_scripts'], 10, 3);
        add_filter('wp_img_tag_add_loading_attr', [$this, 'skip_lazy_first_img'], 10, 2);
        if (is_admin()) {
            add_action('admin_menu', [$this, 'menu']);
        }
    }

    private function opts(): array {
        return wp_parse_args((array) get_option(self::OPT, []), [
            'disable_emojis'     => 1,
            'disable_embeds'     => 1,
            'remove_head_bloat'  => 1,
            'disable_dashicons'  => 1,
            'throttle_heartbeat' => 1,
            'defer_js'           => 0,
            'defer_exclude'      => "jquery\njquery-core",
            'preload_lcp_url'    => '',
            'preconnect_origins' => "https://fonts.googleapis.com\nhttps://fonts.gstatic.com",
        ]);
    }

    public function apply_optimizations(): void {
        $o = $this->opts();
        if (!empty($o['disable_emojis'])) {
            remove_action('wp_head', 'print_emoji_detection_script', 7);
            remove_action('wp_print_styles', 'print_emoji_styles');
            remove_filter('the_content_feed', 'wp_staticize_emoji');
        }
        if (!empty($o['remove_head_bloat'])) {
            remove_action('wp_head', 'wp_generator');
            remove_action('wp_head', 'rsd_link');
            remove_action('wp_head', 'wlwmanifest_link');
            remove_action('wp_head', 'wp_shortlink_wp_head');
            remove_action('wp_head', 'rest_output_link_wp_head', 10);
        }
        if (!empty($o['disable_embeds'])) {
            remove_action('wp_head', 'wp_oembed_add_discovery_links');
            remove_action('wp_head', 'wp_oembed_add_host_js');
        }
        if (!empty($o['disable_dashicons']) && !is_user_logged_in()) {
            add_action('wp_enqueue_scripts', static function () {
                wp_deregister_style('dashicons');
            }, 100);
        }
        if (!empty($o['throttle_heartbeat'])) {
            add_filter('heartbeat_settings', static function ($settings) {
                $settings['interval'] = 60;
                return $settings;
            });
        }
    }

    public function output_resource_hints(): void {
        $o = $this->opts();
        foreach (array_filter(array_map('trim', explode("\n", (string) $o['preconnect_origins']))) as $url) {
            if (filter_var($url, FILTER_VALIDATE_URL)) {
                echo '<link rel="preconnect" href="' . esc_url($url) . '" crossorigin />' . "\n";
            }
        }
        if ($o['preload_lcp_url'] !== '' && filter_var($o['preload_lcp_url'], FILTER_VALIDATE_URL)) {
            echo '<link rel="preload" as="image" href="' . esc_url($o['preload_lcp_url']) . '" fetchpriority="high" />' . "\n";
        }
    }

    public function defer_scripts(string $tag, string $handle, string $src): string {
        $o = $this->opts();
        if (empty($o['defer_js']) || is_admin() || strpos($tag, 'defer') !== false || strpos($tag, 'async') !== false) {
            return $tag;
        }
        $excludes = array_filter(array_map('trim', explode("\n", (string) $o['defer_exclude'])));
        foreach ($excludes as $ex) {
            if (stripos($handle, $ex) !== false || stripos($src, $ex) !== false) {
                return $tag;
            }
        }
        return str_replace(' src=', ' defer src=', $tag);
    }

    public function skip_lazy_first_img(string $value, string $image): string {
        static $count = 0;
        $count++;
        if ($count === 1 && !is_admin()) {
            return 'eager';
        }
        return $value;
    }

    public function menu(): void {
        add_management_page('WP Speed & Vitals Guard', 'Speed & Vitals', 'manage_options', 'wsvg-speed', [$this, 'render_page']);
    }

    private function db_stats(): array {
        global $wpdb;
        return [
            'revisions'   => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'revision'"),
            'auto_drafts' => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status = 'auto-draft'"),
            'trashed'     => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status = 'trash'"),
            'spam_comms'  => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->comments} WHERE comment_approved IN ('spam','trash')"),
            'transients'  => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE '_transient_%'"),
        ];
    }

    private function clean_db(): int {
        global $wpdb;
        $removed = 0;
        $removed += (int) $wpdb->query("DELETE FROM {$wpdb->posts} WHERE post_type = 'revision'");
        $removed += (int) $wpdb->query("DELETE FROM {$wpdb->posts} WHERE post_status = 'auto-draft'");
        $removed += (int) $wpdb->query("DELETE FROM {$wpdb->posts} WHERE post_status = 'trash'");
        $removed += (int) $wpdb->query("DELETE FROM {$wpdb->comments} WHERE comment_approved IN ('spam','trash')");
        $removed += (int) $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_timeout_%' AND option_value < UNIX_TIMESTAMP()");
        $wpdb->query("DELETE FROM {$wpdb->postmeta} WHERE post_id NOT IN (SELECT ID FROM {$wpdb->posts})");
        foreach ((array) $wpdb->get_col('SHOW TABLES') as $t) {
            if (preg_match('/^[a-zA-Z0-9_]+$/', $t)) {
                $wpdb->query("OPTIMIZE TABLE `{$t}`");
            }
        }
        return $removed;
    }

    public function render_page(): void {
        if (!current_user_can('manage_options')) {
            return;
        }
        $msg = '';
        if (isset($_POST['wsvg_save']) && check_admin_referer('wsvg_nonce')) {
            update_option(self::OPT, [
                'disable_emojis'     => isset($_POST['disable_emojis']) ? 1 : 0,
                'disable_embeds'     => isset($_POST['disable_embeds']) ? 1 : 0,
                'remove_head_bloat'  => isset($_POST['remove_head_bloat']) ? 1 : 0,
                'disable_dashicons'  => isset($_POST['disable_dashicons']) ? 1 : 0,
                'throttle_heartbeat' => isset($_POST['throttle_heartbeat']) ? 1 : 0,
                'defer_js'           => isset($_POST['defer_js']) ? 1 : 0,
                'defer_exclude'      => sanitize_textarea_field(wp_unslash($_POST['defer_exclude'] ?? '')),
                'preload_lcp_url'    => esc_url_raw(wp_unslash($_POST['preload_lcp_url'] ?? '')),
                'preconnect_origins' => sanitize_textarea_field(wp_unslash($_POST['preconnect_origins'] ?? '')),
            ]);
            $msg = 'Performance settings saved.';
        }
        if (isset($_POST['wsvg_clean_db']) && check_admin_referer('wsvg_db_nonce')) {
            $count = $this->clean_db();
            $msg = "Database cleaned & optimized! Removed {$count} bloated rows.";
        }
        $o = $this->opts();
        $s = $this->db_stats();
        ?>
        <div class="wrap">
            <h1>WP Speed &amp; Vitals Guard</h1>
            <?php if ($msg): ?><div class="notice notice-success"><p><?php echo esc_html($msg); ?></p></div><?php endif; ?>
            <form method="post">
                <?php wp_nonce_field('wsvg_nonce'); ?>
                <table class="form-table">
                    <tr><th>Disable WP Emojis</th><td><label><input type="checkbox" name="disable_emojis" value="1" <?php checked(1, $o['disable_emojis']); ?> /> Remove emoji JS/CSS</label></td></tr>
                    <tr><th>Disable oEmbed Discovery</th><td><label><input type="checkbox" name="disable_embeds" value="1" <?php checked(1, $o['disable_embeds']); ?> /> Remove embed head bloat</label></td></tr>
                    <tr><th>Remove Head Bloat</th><td><label><input type="checkbox" name="remove_head_bloat" value="1" <?php checked(1, $o['remove_head_bloat']); ?> /> Strip generator, RSD, WLW, shortlink &amp; REST link</label></td></tr>
                    <tr><th>Dashicons for Guests</th><td><label><input type="checkbox" name="disable_dashicons" value="1" <?php checked(1, $o['disable_dashicons']); ?> /> Deregister Dashicons for logged-out visitors</label></td></tr>
                    <tr><th>Throttle Heartbeat</th><td><label><input type="checkbox" name="throttle_heartbeat" value="1" <?php checked(1, $o['throttle_heartbeat']); ?> /> Set interval to 60s</label></td></tr>
                    <tr><th>Defer Frontend JS</th><td><label><input type="checkbox" name="defer_js" value="1" <?php checked(1, $o['defer_js']); ?> /> Add <code>defer</code> to non-excluded scripts</label></td></tr>
                    <tr><th>Defer Exclusions</th><td><textarea name="defer_exclude" rows="3" class="regular-text"><?php echo esc_textarea($o['defer_exclude']); ?></textarea></td></tr>
                    <tr><th>Preload LCP Hero Image URL</th><td><input type="url" name="preload_lcp_url" value="<?php echo esc_attr($o['preload_lcp_url']); ?>" class="regular-text" placeholder="https://example.com/hero.webp" /></td></tr>
                    <tr><th>Preconnect Origins</th><td><textarea name="preconnect_origins" rows="3" class="regular-text"><?php echo esc_textarea($o['preconnect_origins']); ?></textarea></td></tr>
                </table>
                <p><button class="button button-primary" name="wsvg_save" value="1">Save Performance Settings</button></p>
            </form>
            <hr />
            <h2>Database Cleanup &amp; Optimization</h2>
            <p>Revisions: <strong><?php echo esc_html($s['revisions']); ?></strong> · Auto-Drafts: <strong><?php echo esc_html($s['auto_drafts']); ?></strong> · Trashed: <strong><?php echo esc_html($s['trashed']); ?></strong> · Spam/Trash Comments: <strong><?php echo esc_html($s['spam_comms']); ?></strong> · Transients: <strong><?php echo esc_html($s['transients']); ?></strong></p>
            <form method="post">
                <?php wp_nonce_field('wsvg_db_nonce'); ?>
                <button class="button button-secondary" name="wsvg_clean_db" value="1">Clean &amp; Optimize Database Now</button>
            </form>
        </div>
        <?php
    }
}

new WP_Speed_Vitals_Guard();
