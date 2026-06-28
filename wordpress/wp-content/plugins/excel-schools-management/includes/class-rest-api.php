<?php
/**
 * ESM REST API - Exposes data for sync with Flask app
 * Author: Valentine T Mabheka | Version: 2.0.0
 */
if (!defined('ABSPATH')) exit;

class ESM_REST_API {

    public static function init() {
        add_action('rest_api_init', [__CLASS__, 'register_routes']);
    }

    public static function register_routes() {
        $ns = 'excel-schools/v2';

        // Sync receive endpoint
        register_rest_route($ns, '/sync/receive', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'receive_sync'],
            'permission_callback' => [__CLASS__, 'verify_api_key'],
        ]);

        // Sync push endpoint (get pending)
        register_rest_route($ns, '/sync/pending', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_pending'],
            'permission_callback' => [__CLASS__, 'verify_api_key'],
        ]);

        // Sync mark as synced
        register_rest_route($ns, '/sync/mark-synced', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'mark_synced'],
            'permission_callback' => [__CLASS__, 'verify_api_key'],
        ]);

        // Full data export
        register_rest_route($ns, '/export/(?P<entity>[a-z_]+)', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'export_entity'],
            'permission_callback' => [__CLASS__, 'verify_api_key'],
        ]);

        // Full data import
        register_rest_route($ns, '/import/(?P<entity>[a-z_]+)', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'import_entity'],
            'permission_callback' => [__CLASS__, 'verify_api_key'],
        ]);

        // Stats
        register_rest_route($ns, '/stats', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_stats'],
            'permission_callback' => [__CLASS__, 'verify_api_key'],
        ]);

        // Fee balance
        register_rest_route($ns, '/fee-balance/(?P<student_id>\d+)', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'fee_balance'],
            'permission_callback' => [__CLASS__, 'verify_api_key'],
        ]);

        // Class level info
        register_rest_route($ns, '/class-level-info/(?P<class_id>\d+)', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'class_level_info'],
            'permission_callback' => [__CLASS__, 'verify_api_key'],
        ]);
    }

    public static function verify_api_key($request) {
        $api_key = $request->get_header('X-ESM-API-Key');
        $stored_key = get_option('esm_sync_api_key', '');
        if (empty($stored_key)) $stored_key = 'excel-schools-sync-key-2024';
        return $api_key === $stored_key;
    }

    public static function receive_sync($request) {
        global $wpdb;
        $params = $request->get_json_params();
        $entity_type = sanitize_text_field($params['entity_type'] ?? '');
        $action = sanitize_text_field($params['action'] ?? '');
        $data = $params['data'] ?? [];
        $sync_id = sanitize_text_field($params['sync_id'] ?? wp_generate_uuid4());

        if (!$entity_type || !$action) {
            return new WP_Error('missing_params', 'entity_type and action are required', ['status' => 400]);
        }

        $table_map = [
            'Student' => 'esm_students',
            'Staff' => 'esm_staff',
            'FeePayment' => 'esm_fee_payments',
            'Attendance' => 'esm_attendance',
            'ExamResult' => 'esm_exam_results',
            'Notice' => 'esm_notices',
            'FeeStructure' => 'esm_fee_structures',
            'FeeLevel' => 'esm_fee_levels',
            'Class' => 'esm_classes',
            'Subject' => 'esm_subjects',
        ];

        $table = $table_map[$entity_type] ?? null;
        if (!$table) {
            return new WP_Error('unknown_entity', "Unknown entity type: $entity_type", ['status' => 400]);
        }

        $pfx = $wpdb->prefix . $table;
        $result = ['status' => 'ok', 'sync_id' => $sync_id];

        if ($action === 'CREATE' || $action === 'UPDATE') {
            // Check if record exists by sync_id
            $existing = $wpdb->get_row($wpdb->prepare("SELECT id FROM $pfx WHERE sync_id=%s", $sync_id));
            $sanitized = [];
            foreach ($data as $k => $v) {
                $sanitized[sanitize_key($k)] = is_string($v) ? sanitize_text_field($v) : $v;
            }
            if (!isset($sanitized['updated_at'])) $sanitized['updated_at'] = current_time('mysql');

            if ($existing) {
                $wpdb->update($pfx, $sanitized, ['id' => $existing->id]);
                $result['entity_id'] = $existing->id;
                $result['action_taken'] = 'UPDATE';
            } else {
                if (!isset($sanitized['created_at'])) $sanitized['created_at'] = current_time('mysql');
                $wpdb->insert($pfx, $sanitized);
                $result['entity_id'] = $wpdb->insert_id;
                $result['action_taken'] = 'CREATE';
            }
        } elseif ($action === 'DELETE') {
            $entity_id = intval($params['entity_id'] ?? 0);
            if ($entity_id) {
                // Soft delete for students/staff
                if (in_array($entity_type, ['Student', 'Staff'])) {
                    $wpdb->update($pfx, ['status' => 'Inactive', 'updated_at' => current_time('mysql')], ['id' => $entity_id]);
                } else {
                    $wpdb->delete($pfx, ['id' => $entity_id]);
                }
                $result['action_taken'] = 'DELETE';
            }
        }

        return rest_ensure_response($result);
    }

    public static function get_pending($request) {
        global $wpdb;
        $logs = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}esm_sync_log WHERE sync_status='pending' ORDER BY created_at ASC LIMIT 500");
        $items = [];
        foreach ($logs as $log) {
            $items[] = [
                'id' => $log->id,
                'entity_type' => $log->entity_type,
                'entity_id' => $log->entity_id,
                'action' => $log->action,
                'data' => json_decode($log->data_snapshot, true),
                'created_at' => $log->created_at,
            ];
        }
        return rest_ensure_response(['pending' => $items, 'count' => count($items)]);
    }

    public static function mark_synced($request) {
        global $wpdb;
        $params = $request->get_json_params();
        $ids = $params['ids'] ?? [];
        if (!empty($ids)) {
            $ids_str = implode(',', array_map('intval', $ids));
            $wpdb->query("UPDATE {$wpdb->prefix}esm_sync_log SET sync_status='synced', sync_timestamp=NOW() WHERE id IN ($ids_str)");
        }
        return rest_ensure_response(['marked' => count($ids)]);
    }

    public static function export_entity($request) {
        global $wpdb;
        $entity = sanitize_text_field($request['entity']);
        $table_map = [
            'students' => 'esm_students',
            'staff' => 'esm_staff',
            'fee_payments' => 'esm_fee_payments',
            'attendance' => 'esm_attendance',
            'exam_results' => 'esm_exam_results',
            'fee_levels' => 'esm_fee_levels',
            'fee_structures' => 'esm_fee_structures',
            'classes' => 'esm_classes',
            'subjects' => 'esm_subjects',
            'notices' => 'esm_notices',
            'academic_years' => 'esm_academic_years',
            'terms' => 'esm_terms',
        ];
        $table = $table_map[$entity] ?? null;
        if (!$table) return new WP_Error('unknown_entity', "Unknown: $entity", ['status' => 400]);
        $rows = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}$table", ARRAY_A);
        return rest_ensure_response(['entity' => $entity, 'data' => $rows, 'count' => count($rows), 'version' => ESM_VERSION]);
    }

    public static function import_entity($request) {
        global $wpdb;
        $entity = sanitize_text_field($request['entity']);
        $params = $request->get_json_params();
        $records = $params['data'] ?? [];
        $table_map = [
            'students' => 'esm_students',
            'staff' => 'esm_staff',
            'fee_payments' => 'esm_fee_payments',
            'fee_levels' => 'esm_fee_levels',
            'fee_structures' => 'esm_fee_structures',
            'classes' => 'esm_classes',
            'subjects' => 'esm_subjects',
            'academic_years' => 'esm_academic_years',
            'terms' => 'esm_terms',
        ];
        $table = $table_map[$entity] ?? null;
        if (!$table) return new WP_Error('unknown_entity', "Unknown: $entity", ['status' => 400]);
        $imported = 0; $errors = [];
        foreach ($records as $rec) {
            $sanitized = [];
            foreach ($rec as $k => $v) {
                $sanitized[sanitize_key($k)] = is_string($v) ? sanitize_text_field($v) : $v;
            }
            $inserted = $wpdb->insert("{$wpdb->prefix}$table", $sanitized);
            if ($inserted) $imported++; else $errors[] = $wpdb->last_error;
        }
        return rest_ensure_response(['imported' => $imported, 'errors' => $errors]);
    }

    public static function get_stats($request) {
        global $wpdb;
        $pfx = $wpdb->prefix;
        return rest_ensure_response([
            'total_students' => $wpdb->get_var("SELECT COUNT(*) FROM {$pfx}esm_students WHERE status='Active'"),
            'total_staff' => $wpdb->get_var("SELECT COUNT(*) FROM {$pfx}esm_staff WHERE status='Active'"),
            'total_classes' => $wpdb->get_var("SELECT COUNT(*) FROM {$pfx}esm_classes"),
            'fees_today' => $wpdb->get_var("SELECT COALESCE(SUM(amount),0) FROM {$pfx}esm_fee_payments WHERE payment_date=CURDATE()"),
            'fees_month' => $wpdb->get_var("SELECT COALESCE(SUM(amount),0) FROM {$pfx}esm_fee_payments WHERE YEAR(payment_date)=YEAR(CURDATE()) AND MONTH(payment_date)=MONTH(CURDATE())"),
            'pending_sync' => $wpdb->get_var("SELECT COUNT(*) FROM {$pfx}esm_sync_log WHERE sync_status='pending'"),
            'version' => ESM_VERSION,
            'author' => ESM_AUTHOR,
        ]);
    }

    public static function fee_balance($request) {
        global $wpdb;
        $student_id = intval($request['student_id']);
        $student = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}esm_students WHERE id=%d", $student_id));
        if (!$student) return new WP_Error('not_found', 'Student not found', ['status' => 404]);
        $level = $wpdb->get_var($wpdb->prepare("SELECT level FROM {$wpdb->prefix}esm_classes WHERE id=%d", $student->class_id));
        $fl_name = ESM_Helpers::get_fee_level_name($level);
        $total_due = 0;
        if ($fl_name) {
            $fl = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}esm_fee_levels WHERE name=%s", $fl_name));
            if ($fl) $total_due = $fl->total;
        }
        $multiplier = ESM_Helpers::effective_fee_multiplier($student);
        $scholarship = $total_due * (1.0 - $multiplier);
        $net_due = $total_due * $multiplier;
        $paid = floatval($wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(amount),0) FROM {$wpdb->prefix}esm_fee_payments WHERE student_id=%d", $student_id)));
        return rest_ensure_response([
            'student' => $student->first_name . ' ' . $student->last_name,
            'fee_classification' => $student->fee_classification,
            'total_due' => $total_due, 'scholarship_amount' => $scholarship,
            'net_due' => $net_due, 'total_paid' => $paid, 'balance' => $net_due - $paid,
        ]);
    }

    public static function class_level_info($request) {
        global $wpdb;
        $class_id = intval($request['class_id']);
        $cls = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}esm_classes WHERE id=%d", $class_id));
        if (!$cls) return new WP_Error('not_found', 'Class not found', ['status' => 404]);
        $level = $cls->level ?? '';
        $fl_name = ESM_Helpers::get_fee_level_name($level);
        $fl = $fl_name ? $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}esm_fee_levels WHERE name=%s", $fl_name)) : null;
        return rest_ensure_response([
            'class_name' => $cls->name, 'level' => $level,
            'is_primary' => ESM_Helpers::is_primary_level($level),
            'fee_level_name' => $fl_name,
            'fee_level_total' => $fl ? $fl->total : 0,
        ]);
    }

    public static function register_pdf_routes() {
        // Receipt print/view
        add_action('admin_init', [__CLASS__, 'handle_pdf_requests']);
    }

    public static function handle_pdf_requests() {
        if (!isset($_GET['esm_pdf'])) return;
        $type = sanitize_text_field($_GET['esm_pdf']);
        if ($type === 'receipt') {
            $id = intval($_GET['payment_id'] ?? 0);
            if (!$id || !current_user_can('esm_manage_fees')) wp_die('Unauthorized');
            $html = ESM_Helpers::generate_receipt_html($id);
            echo '<!DOCTYPE html><html><head><title>Receipt</title></head><body onload="window.print()">' . $html . '</body></html>';
            exit;
        }
        if ($type === 'report_card') {
            $student_id = intval($_GET['student_id'] ?? 0);
            $exam_id = intval($_GET['exam_id'] ?? 0);
            if (!$student_id || !$exam_id || !current_user_can('esm_manage_exams')) wp_die('Unauthorized');
            $html = ESM_Helpers::generate_report_card_html($student_id, $exam_id);
            echo '<!DOCTYPE html><html><head><title>Report Card</title></head><body onload="window.print()">' . $html . '</body></html>';
            exit;
        }
    }
}

ESM_REST_API::init();
ESM_REST_API::register_pdf_routes();
