<?php
/**
 * ESS Webhook Handler - Real-time push notifications
 * Author: Valentine T Mabheka | Version: 2.0.0
 *
 * When a change happens in WordPress, this fires a webhook to Flask.
 * Also provides an endpoint for Flask to notify WordPress of changes.
 */
if (!defined('ABSPATH')) exit;

class ESS_Webhook_Handler {

    public static function init() {
        // Listen for ESM data changes and fire webhooks
        add_action('esm_after_student_save', [__CLASS__, 'on_student_change'], 10, 2);
        add_action('esm_after_staff_save', [__CLASS__, 'on_staff_change'], 10, 2);
        add_action('esm_after_fee_payment', [__CLASS__, 'on_fee_payment'], 10, 2);

        // Register REST endpoint for Flask to notify WP
        add_action('rest_api_init', [__CLASS__, 'register_webhook_endpoint']);
    }

    public static function on_student_change($student_id, $action) {
        if (!get_option('ess_webhook_enabled', false)) return;
        self::fire_webhook('Student', $student_id, $action);
    }

    public static function on_staff_change($staff_id, $action) {
        if (!get_option('ess_webhook_enabled', false)) return;
        self::fire_webhook('Staff', $staff_id, $action);
    }

    public static function on_fee_payment($payment_id, $action) {
        if (!get_option('ess_webhook_enabled', false)) return;
        self::fire_webhook('FeePayment', $payment_id, $action);
    }

    /**
     * Fire a webhook to Flask with the change notification
     */
    private static function fire_webhook($entity_type, $entity_id, $action) {
        $endpoint = get_option('ess_flask_endpoint', '');
        $api_key = get_option('ess_sync_api_key', '');
        if (!$endpoint) return;

        global $wpdb;
        $table_map = [
            'Student' => 'esm_students',
            'Staff' => 'esm_staff',
            'FeePayment' => 'esm_fee_payments',
        ];
        $table = $wpdb->prefix . ($table_map[$entity_type] ?? '');
        $record = $wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE id=%d", $entity_id), ARRAY_A);

        $payload = [
            'event' => $action,
            'entity_type' => $entity_type,
            'entity_id' => $entity_id,
            'data' => $record,
            'source' => 'wordpress_webhook',
            'timestamp' => current_time('mysql'),
            'api_key' => $api_key,
        ];

        wp_remote_post(rtrim($endpoint, '/') . '/api/sync/webhook', [
            'timeout' => 5,
            'blocking' => false, // Non-blocking
            'headers' => ['Content-Type' => 'application/json', 'X-ESM-API-Key' => $api_key],
            'body' => wp_json_encode($payload),
        ]);
    }

    /**
     * Register incoming webhook endpoint for Flask → WP notifications
     */
    public static function register_webhook_endpoint() {
        register_rest_route('excel-schools/v2', '/webhook/incoming', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'handle_incoming_webhook'],
            'permission_callback' => [__CLASS__, 'verify_webhook_key'],
        ]);
    }

    public static function verify_webhook_key($request) {
        $api_key = $request->get_header('X-ESM-API-Key');
        $stored = get_option('ess_sync_api_key', '');
        return $api_key === $stored;
    }

    /**
     * Handle incoming webhook from Flask — immediately apply the change
     */
    public static function handle_incoming_webhook($request) {
        $params = $request->get_json_params();
        $entity_type = sanitize_text_field($params['entity_type'] ?? '');
        $action = sanitize_text_field($params['event'] ?? $params['action'] ?? '');
        $data = $params['data'] ?? [];

        if (!$entity_type || !$action) {
            return new WP_Error('missing_params', 'entity_type and action required', ['status' => 400]);
        }

        global $wpdb;
        $table_map = [
            'Student' => 'esm_students',
            'Staff' => 'esm_staff',
            'FeePayment' => 'esm_fee_payments',
            'Attendance' => 'esm_attendance',
            'ExamResult' => 'esm_exam_results',
            'FeeLevel' => 'esm_fee_levels',
            'FeeStructure' => 'esm_fee_structures',
            'Notice' => 'esm_notices',
        ];

        $table = $wpdb->prefix . ($table_map[$entity_type] ?? '');
        if (!$table || !isset($table_map[$entity_type])) {
            return new WP_Error('unknown_entity', "Unknown entity: $entity_type", ['status' => 400]);
        }

        $sanitized = [];
        foreach ($data as $k => $v) {
            $sanitized[sanitize_key($k)] = is_string($v) ? sanitize_text_field($v) : $v;
        }
        unset($sanitized['id']);

        if ($action === 'CREATE' || $action === 'UPDATE') {
            $sync_id = $sanitized['sync_id'] ?? '';
            if ($sync_id) {
                $exists = $wpdb->get_var($wpdb->prepare("SELECT id FROM $table WHERE sync_id=%s", $sync_id));
                if ($exists) {
                    $sanitized['updated_at'] = current_time('mysql');
                    $wpdb->update($table, $sanitized, ['id' => $exists]);
                } else {
                    $sanitized['created_at'] = current_time('mysql');
                    $sanitized['updated_at'] = current_time('mysql');
                    $wpdb->insert($table, $sanitized);
                }
            }
        } elseif ($action === 'DELETE') {
            $entity_id = intval($params['entity_id'] ?? 0);
            if ($entity_id) {
                if (in_array($entity_type, ['Student', 'Staff'])) {
                    $wpdb->update($table, ['status' => 'Inactive', 'updated_at' => current_time('mysql')], ['id' => $entity_id]);
                } else {
                    $wpdb->delete($table, ['id' => $entity_id]);
                }
            }
        }

        return rest_ensure_response(['status' => 'ok', 'applied' => true]);
    }
}

ESS_Webhook_Handler::init();
