<?php
/**
 * Plugin Name: Excel Schools - Auto Sync
 * Plugin URI: https://excelgroup.edu.zw
 * Description: Automated bidirectional sync between WordPress (online) and the Flask offline school management system. Handles scheduled push/pull, conflict resolution, and real-time webhooks.
 * Version: 2.0.0
 * Author: Valentine T Mabheka
 * License: GPL v2 or later
 * Text Domain: excel-schools-sync
 */

if (!defined('ABSPATH')) exit;

define('ESS_VERSION', '2.0.0');
define('ESS_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('ESS_PLUGIN_URL', plugin_dir_url(__FILE__));
define('ESS_PLUGIN_FILE', __FILE__);

// ─── Activation / Deactivation ─────────────────────────────────────────

register_activation_hook(__FILE__, 'ess_activate');
register_deactivation_hook(__FILE__, 'ess_deactivate');

function ess_activate() {
    if (!get_option('ess_sync_api_key')) {
        update_option('ess_sync_api_key', wp_generate_password(32, false));
    }
    if (!get_option('ess_flask_endpoint')) {
        update_option('ess_flask_endpoint', 'http://localhost:5000');
    }
    if (!get_option('ess_sync_interval')) {
        update_option('ess_sync_interval', '5min');
    }
    if (!get_option('ess_conflict_strategy')) {
        update_option('ess_conflict_strategy', 'newest_wins');
    }
    if (!get_option('ess_sync_enabled')) {
        update_option('ess_sync_enabled', true);
    }
    if (!get_option('ess_webhook_enabled')) {
        update_option('ess_webhook_enabled', false);
    }
    ess_schedule_cron();
    set_transient('ess_activated', true, 30);
}

function ess_deactivate() {
    wp_clear_scheduled_hook('ess_scheduled_sync');
    wp_clear_scheduled_hook('ess_health_check');
}

function ess_schedule_cron() {
    $interval = get_option('ess_sync_interval', '5min');
    $wp_intervals = ['1min' => 60, '5min' => 300, '15min' => 900, '30min' => 1800, 'hourly' => 3600];
    $seconds = $wp_intervals[$interval] ?? 300;

    // Add custom cron schedule if needed
    add_filter('cron_schedules', function($schedules) use ($seconds, $interval) {
        if (!isset($schedules[$interval])) {
            $schedules[$interval] = ['interval' => $seconds, 'display' => "Every $interval"];
        }
        return $schedules;
    });

    if (!wp_next_scheduled('ess_scheduled_sync')) {
        wp_schedule_event(time(), $interval, 'ess_scheduled_sync');
    }
    if (!wp_next_scheduled('ess_health_check')) {
        wp_schedule_event(time(), 'hourly', 'ess_health_check');
    }
}

// ─── Load Includes ─────────────────────────────────────────────────────

require_once ESS_PLUGIN_DIR . 'includes/class-sync-engine.php';
require_once ESS_PLUGIN_DIR . 'includes/class-webhook-handler.php';

// ─── Admin Menu ────────────────────────────────────────────────────────

add_action('admin_menu', 'ess_admin_menu');

function ess_admin_menu() {
    add_menu_page(
        'Sync Center',
        'Sync Center',
        'esm_manage_sync',
        'excel-schools-sync',
        'ess_page_dashboard',
        'dashicons-update',
        31
    );
    add_submenu_page('excel-schools-sync', 'Dashboard', 'Dashboard', 'esm_manage_sync', 'excel-schools-sync', 'ess_page_dashboard');
    add_submenu_page('excel-schools-sync', 'Settings', 'Settings', 'esm_manage_sync', 'ess-sync-settings', 'ess_page_settings');
    add_submenu_page('excel-schools-sync', 'Logs', 'Sync Logs', 'esm_manage_sync', 'ess-sync-logs', 'ess_page_logs');
    add_submenu_page('excel-schools-sync', 'Manual Sync', 'Manual Sync', 'esm_manage_sync', 'ess-sync-manual', 'ess_page_manual');
}

// ─── Enqueue Assets ────────────────────────────────────────────────────

add_action('admin_enqueue_scripts', 'ess_admin_enqueue');
function ess_admin_enqueue($hook) {
    if (strpos($hook, 'ess-sync') === false && strpos($hook, 'excel-schools-sync') === false) return;
    wp_enqueue_style('ess-admin', ESS_PLUGIN_URL . 'assets/css/sync.css', [], ESS_VERSION);
    wp_enqueue_script('ess-admin', ESS_PLUGIN_URL . 'assets/js/sync.js', ['jquery'], ESS_VERSION, true);
    wp_localize_script('ess-admin', 'ess_ajax', [
        'ajax_url' => admin_url('admin-ajax.php'),
        'nonce' => wp_create_nonce('ess_nonce'),
        'plugin_url' => ESS_PLUGIN_URL,
    ]);
}

// ─── Page Renderers ────────────────────────────────────────────────────

function ess_page_dashboard() {
    global $wpdb;
    $pfx = $wpdb->prefix;
    $pending = $wpdb->get_var("SELECT COUNT(*) FROM {$pfx}esm_sync_log WHERE sync_status='pending'");
    $synced = $wpdb->get_var("SELECT COUNT(*) FROM {$pfx}esm_sync_log WHERE sync_status='synced'");
    $failed = $wpdb->get_var("SELECT COUNT(*) FROM {$pfx}esm_sync_log WHERE sync_status='failed'");
    $last_sync = get_option('ess_last_sync_time', 'Never');
    $last_status = get_option('ess_last_sync_status', 'N/A');
    $flask_endpoint = get_option('ess_flask_endpoint', '');
    $sync_enabled = get_option('ess_sync_enabled', true);

    // Recent sync activity
    $recent = $wpdb->get_results("SELECT * FROM {$pfx}esm_sync_log ORDER BY created_at DESC LIMIT 20");

    include ESS_PLUGIN_DIR . 'templates/dashboard.php';
}

function ess_page_settings() {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ess_save_settings'])) {
        check_admin_referer('ess_settings', 'ess_nonce');
        update_option('ess_flask_endpoint', esc_url_raw($_POST['flask_endpoint']));
        update_option('ess_sync_api_key', sanitize_text_field($_POST['sync_api_key']));
        update_option('ess_sync_interval', sanitize_text_field($_POST['sync_interval']));
        update_option('ess_conflict_strategy', sanitize_text_field($_POST['conflict_strategy']));
        update_option('ess_sync_enabled', isset($_POST['sync_enabled']));
        update_option('ess_webhook_enabled', isset($_POST['webhook_enabled']));
        // Re-schedule cron with new interval
        wp_clear_scheduled_hook('ess_scheduled_sync');
        ess_schedule_cron();
        echo '<div class="notice notice-success"><p>Settings saved.</p></div>';
    }

    $flask_endpoint = get_option('ess_flask_endpoint', 'http://localhost:5000');
    $sync_api_key = get_option('ess_sync_api_key', '');
    $sync_interval = get_option('ess_sync_interval', '5min');
    $conflict_strategy = get_option('ess_conflict_strategy', 'newest_wins');
    $sync_enabled = get_option('ess_sync_enabled', true);
    $webhook_enabled = get_option('ess_webhook_enabled', false);

    include ESS_PLUGIN_DIR . 'templates/settings.php';
}

function ess_page_logs() {
    global $wpdb;
    $filter = isset($_GET['status']) ? sanitize_text_field($_GET['status']) : '';
    $page = isset($_GET['paged']) ? max(1, intval($_GET['paged'])) : 1;
    $per_page = 50;
    $offset = ($page - 1) * $per_page;
    $pfx = $wpdb->prefix;

    $where = "WHERE 1=1";
    if ($filter) $where .= $wpdb->prepare(" AND sync_status=%s", $filter);
    $logs = $wpdb->get_results("SELECT * FROM {$pfx}esm_sync_log $where ORDER BY created_at DESC LIMIT $per_page OFFSET $offset");
    $total = $wpdb->get_var("SELECT COUNT(*) FROM {$pfx}esm_sync_log $where");

    include ESS_PLUGIN_DIR . 'templates/logs.php';
}

function ess_page_manual() {
    include ESS_PLUGIN_DIR . 'templates/manual-sync.php';
}

// ─── AJAX Handlers ─────────────────────────────────────────────────────

add_action('wp_ajax_ess_trigger_sync', 'ess_ajax_trigger_sync');
function ess_ajax_trigger_sync() {
    check_ajax_referer('ess_nonce', 'nonce');
    $result = ESS_Sync_Engine::run_sync();
    wp_send_json_success($result);
}

add_action('wp_ajax_ess_push_all', 'ess_ajax_push_all');
function ess_ajax_push_all() {
    check_ajax_referer('ess_nonce', 'nonce');
    $result = ESS_Sync_Engine::push_all_pending();
    wp_send_json_success($result);
}

add_action('wp_ajax_ess_pull_all', 'ess_ajax_pull_all');
function ess_ajax_pull_all() {
    check_ajax_referer('ess_nonce', 'nonce');
    $result = ESS_Sync_Engine::pull_from_flask();
    wp_send_json_success($result);
}

add_action('wp_ajax_ess_full_export', 'ess_ajax_full_export');
function ess_ajax_full_export() {
    check_ajax_referer('ess_nonce', 'nonce');
    $result = ESS_Sync_Engine::full_export();
    wp_send_json_success($result);
}

add_action('wp_ajax_ess_full_import', 'ess_ajax_full_import');
function ess_ajax_full_import() {
    check_ajax_referer('ess_nonce', 'nonce');
    $entities = ['students', 'staff', 'fee_levels', 'fee_structures', 'fee_payments', 'classes', 'subjects', 'academic_years', 'terms'];
    $results = ESS_Sync_Engine::full_import($entities);
    wp_send_json_success($results);
}

add_action('wp_ajax_ess_clear_sync_log', 'ess_ajax_clear_sync_log');
function ess_ajax_clear_sync_log() {
    check_ajax_referer('ess_nonce', 'nonce');
    global $wpdb;
    $wpdb->query("TRUNCATE TABLE {$wpdb->prefix}esm_sync_log");
    wp_send_json_success(['cleared' => true]);
}

add_action('wp_ajax_ess_test_connection', 'ess_ajax_test_connection');
function ess_ajax_test_connection() {
    check_ajax_referer('ess_nonce', 'nonce');
    $endpoint = get_option('ess_flask_endpoint', '');
    $api_key = get_option('ess_sync_api_key', '');
    $result = ESS_Sync_Engine::test_connection($endpoint, $api_key);
    wp_send_json_success($result);
}

add_action('wp_ajax_ess_save_portal_settings', 'ess_ajax_save_portal_settings');
function ess_ajax_save_portal_settings() {
    check_ajax_referer('ess_nonce', 'nonce');
    if (isset($_POST['flask_endpoint'])) {
        update_option('ess_flask_endpoint', esc_url_raw($_POST['flask_endpoint']));
    }
    if (isset($_POST['sync_api_key'])) {
        update_option('ess_sync_api_key', sanitize_text_field($_POST['sync_api_key']));
    }
    wp_send_json_success(['saved' => true]);
}

// ─── Scheduled Sync ────────────────────────────────────────────────────

add_action('ess_scheduled_sync', 'ess_run_scheduled_sync');
function ess_run_scheduled_sync() {
    if (!get_option('ess_sync_enabled', true)) return;
    ESS_Sync_Engine::run_sync();
}

add_action('ess_health_check', 'ess_run_health_check');
function ess_run_health_check() {
    $endpoint = get_option('ess_flask_endpoint', '');
    if (!$endpoint) return;
    $result = ESS_Sync_Engine::test_connection($endpoint, get_option('ess_sync_api_key', ''));
    update_option('ess_flask_reachable', $result['success']);
    if (!$result['success']) {
        update_option('ess_last_sync_status', 'connection_failed');
    }
}

// ─── Activation Notice ─────────────────────────────────────────────────

add_action('admin_notices', 'ess_activation_notice');
function ess_activation_notice() {
    if (get_transient('ess_activated')) {
        delete_transient('ess_activated');
        echo '<div class="notice notice-success is-dismissible"><p><strong>Excel Schools Auto Sync</strong> v' . ESS_VERSION . ' by Valentine T Mabheka has been activated. <a href="' . admin_url('admin.php?page=excel-schools-sync') . '">Configure Sync →</a></p></div>';
    }
}
