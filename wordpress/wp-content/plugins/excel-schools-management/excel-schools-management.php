<?php
/**
 * Plugin Name: Excel Group of Schools - Management System
 * Plugin URI: https://excelgroup.edu.zw
 * Description: Complete school management system for Excel Group of Schools. Manages students, staff, fees, attendance, exams, library, transport, hostel, timetable, communication, reports, and sync.
 * Version: 2.0.0
 * Author: Valentine T Mabheka
 * Author URI: https://excelgroup.edu.zw
 * License: GPL v2 or later
 * Text Domain: excel-schools
 * Requires at least: 5.8
 * Requires PHP: 7.4
 */

if (!defined('ABSPATH')) {
    exit;
}

define('ESM_VERSION', '2.0.0');
define('ESM_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('ESM_PLUGIN_URL', plugin_dir_url(__FILE__));
define('ESM_PLUGIN_FILE', __FILE__);
define('ESM_AUTHOR', 'Valentine T Mabheka');
define('ESM_DB_VERSION', '2.0.0');

// ─── Activation / Deactivation ─────────────────────────────────────────

register_activation_hook(__FILE__, 'esm_activate');
register_deactivation_hook(__FILE__, 'esm_deactivate');

function esm_activate() {
    require_once ESM_PLUGIN_DIR . 'includes/class-database.php';
    require_once ESM_PLUGIN_DIR . 'includes/class-portal.php';
    ESM_Database::create_tables();
    ESM_Database::seed_defaults();
    esm_setup_roles();
    esm_schedule_cron();
    // Register rewrite rules before flushing
    ESM_Portal::register_rewrite_rules();
    flush_rewrite_rules();
    set_transient('esm_activated', true, 30);
}

function esm_deactivation() {
    wp_clear_scheduled_hook('esm_daily_attendance_check');
    wp_clear_scheduled_hook('esm_overdue_books_check');
    flush_rewrite_rules();
}

function esm_schedule_cron() {
    if (!wp_next_scheduled('esm_daily_attendance_check')) {
        wp_schedule_event(time(), 'daily', 'esm_daily_attendance_check');
    }
    if (!wp_next_scheduled('esm_overdue_books_check')) {
        wp_schedule_event(time(), 'daily', 'esm_overdue_books_check');
    }
}

// ─── Roles & Capabilities ──────────────────────────────────────────────

function esm_setup_roles() {
    // ─── Define all capabilities ──────────────────────────────────────
    $all_caps = [
        'esm_view_dashboard', 'esm_manage_students', 'esm_manage_staff',
        'esm_manage_fees', 'esm_manage_attendance', 'esm_manage_exams',
        'esm_manage_library', 'esm_manage_transport', 'esm_manage_hostel',
        'esm_manage_timetable', 'esm_manage_communication', 'esm_manage_reports',
        'esm_manage_settings', 'esm_manage_sync', 'esm_manage_users',
        'esm_view_parent_portal', 'esm_view_student_portal',
        'esm_bulk_import',
    ];

    // Grant all to WordPress administrator
    $role = get_role('administrator');
    if ($role) {
        foreach ($all_caps as $cap) {
            $role->add_cap($cap);
        }
    }

    // Remove old roles if they exist
    remove_role('school_admin');
    remove_role('school_staff');

    // ─── Super Admin (Directors, Principals) ──────────────────────────
    // Always remove and re-add to ensure capabilities are up to date
    remove_role('esm_super_admin');
    add_role('esm_super_admin', 'Super Admin (Director/Principal)', array_fill_keys($all_caps, true));

    // Also update any existing esm_super_admin users with any missing caps
    $sa_role = get_role('esm_super_admin');
    if ($sa_role) {
        foreach ($all_caps as $cap) {
            $sa_role->add_cap($cap);
        }
    }

    // ─── Accountant ──────────────────────────────────────────────────
    // Remove and re-add to ensure capabilities are current
    remove_role('esm_accountant');
    $accountant_caps = [
        'esm_view_dashboard' => true,
        'esm_manage_fees' => true,
        'esm_manage_reports' => true,
        'esm_manage_communication' => true,
        'read' => true,
    ];
    add_role('esm_accountant', 'Accountant', $accountant_caps);

    // ─── Bursar (Student Admissions + Financial) ─────────────────────
    // Remove and re-add to ensure capabilities are current
    remove_role('esm_bursar');
    $bursar_caps = [
        'esm_view_dashboard' => true,
        'esm_manage_students' => true,
        'esm_manage_fees' => true,
        'esm_manage_communication' => true,
        'esm_manage_reports' => true,
        'esm_manage_sync' => true,
        'esm_bulk_import' => true,
        'esm_manage_staff' => true,
        'esm_manage_attendance' => true,
        'read' => true,
    ];
    add_role('esm_bursar', 'Bursar', $bursar_caps);

    // ─── Teacher ─────────────────────────────────────────────────────
    remove_role('esm_teacher');
    $teacher_caps = [
        'esm_view_dashboard' => true,
        'esm_manage_students' => true,
        'esm_manage_attendance' => true,
        'esm_manage_exams' => true,
        'esm_manage_library' => true,
        'esm_manage_timetable' => true,
        'esm_manage_communication' => true,
        'esm_manage_reports' => true,
        'read' => true,
    ];
    add_role('esm_teacher', 'Teacher', $teacher_caps);

    // ─── Parent ──────────────────────────────────────────────────────
    remove_role('esm_parent');
    $parent_caps = [
        'esm_view_dashboard' => true,
        'esm_view_parent_portal' => true,
        'esm_manage_communication' => true,
        'read' => true,
    ];
    add_role('esm_parent', 'Parent', $parent_caps);

    // ─── Student ─────────────────────────────────────────────────────
    remove_role('esm_student');
    $student_caps = [
        'esm_view_dashboard' => true,
        'esm_view_student_portal' => true,
        'esm_manage_communication' => true,
        'read' => true,
    ];
    add_role('esm_student', 'Student', $student_caps);

    // Migrate old 'school_admin' users to 'esm_super_admin'
    $old_admins = get_users(['role' => 'school_admin']);
    foreach ($old_admins as $u) {
        $u->add_role('esm_super_admin');
        $u->remove_role('school_admin');
    }
    // Migrate old 'teacher' users to 'esm_teacher'
    $old_teachers = get_users(['role' => 'teacher']);
    foreach ($old_teachers as $u) {
        $u->add_role('esm_teacher');
        $u->remove_role('teacher');
    }

    // ─── Ensure default super admin user exists ──────────────────────
    // The WordPress 'administrator' account should also have esm_super_admin role
    $admin_users = get_users(['role' => 'administrator']);
    foreach ($admin_users as $u) {
        if (!in_array('esm_super_admin', (array) $u->roles)) {
            $u->add_role('esm_super_admin');
        }
    }

    // Create a dedicated ESM super admin if no esm_super_admin users exist
    $esm_admins = get_users(['role' => 'esm_super_admin']);
    if (empty($esm_admins)) {
        $admin_username = 'admin';
        $existing = get_user_by('login', $admin_username);
        if (!$existing) {
            $admin_id = wp_create_user($admin_username, 'admin123', get_option('admin_email'));
            $admin_user = get_user_by('id', $admin_id);
            if ($admin_user && !is_wp_error($admin_user)) {
                $admin_user->add_role('esm_super_admin');
                // Also make them a WP administrator
                $admin_user->add_role('administrator');
            }
        } else {
            // Existing admin user — just add the esm_super_admin role
            $existing->add_role('esm_super_admin');
        }
    }
}

// ─── Load Includes ─────────────────────────────────────────────────────

require_once ESM_PLUGIN_DIR . 'includes/class-database.php';
require_once ESM_PLUGIN_DIR . 'includes/class-helpers.php';
require_once ESM_PLUGIN_DIR . 'includes/class-rest-api.php';
require_once ESM_PLUGIN_DIR . 'includes/class-shortcodes.php';
require_once ESM_PLUGIN_DIR . 'includes/class-portal.php';

// ─── Initialize Frontend Portal ────────────────────────────────────────
ESM_Portal::init();

// ─── Admin Menu ────────────────────────────────────────────────────────

add_action('admin_menu', 'esm_admin_menu');

function esm_admin_menu() {
    // Plugin settings in wp-admin — only for administrators and super admins
    add_menu_page(
        'Excel Schools Settings',
        'Excel Schools',
        'esm_manage_settings',
        'excel-schools',
        'esm_page_settings',
        'dashicons-welcome-learn-more',
        30
    );

    add_submenu_page('excel-schools', 'Settings', 'Settings', 'esm_manage_settings', 'excel-schools', 'esm_page_settings');

    // Admin-only pages that stay in wp-admin for data management
    add_submenu_page('excel-schools', 'Students', 'Students', 'esm_manage_students', 'esm-students', 'esm_page_students');
    add_submenu_page('excel-schools', 'Staff', 'Staff', 'esm_manage_staff', 'esm-staff', 'esm_page_staff');
    add_submenu_page('excel-schools', 'Fees', 'Fees', 'esm_manage_fees', 'esm-fees', 'esm_page_fees');
    add_submenu_page('excel-schools', 'Fee Levels', 'Fee Levels', 'esm_manage_fees', 'esm-fee-levels', 'esm_page_fee_levels');
    add_submenu_page('excel-schools', 'Attendance', 'Attendance', 'esm_manage_attendance', 'esm-attendance', 'esm_page_attendance');
    add_submenu_page('excel-schools', 'Exams', 'Exams', 'esm_manage_exams', 'esm-exams', 'esm_page_exams');
    add_submenu_page('excel-schools', 'Library', 'Library', 'esm_manage_library', 'esm-library', 'esm_page_library');
    add_submenu_page('excel-schools', 'Transport', 'Transport', 'esm_manage_transport', 'esm-transport', 'esm_page_transport');
    add_submenu_page('excel-schools', 'Hostel', 'Hostel', 'esm_manage_hostel', 'esm-hostel', 'esm_page_hostel');
    add_submenu_page('excel-schools', 'Timetable', 'Timetable', 'esm_manage_timetable', 'esm-timetable', 'esm_page_timetable');
    add_submenu_page('excel-schools', 'Communication', 'Communication', 'esm_manage_communication', 'esm-communication', 'esm_page_communication');
    add_submenu_page('excel-schools', 'Reports', 'Reports', 'esm_manage_reports', 'esm-reports', 'esm_page_reports');
    add_submenu_page('excel-schools', 'Sync', 'Sync', 'esm_manage_sync', 'esm-sync', 'esm_page_sync_settings');

    // Portal link — opens the frontend portal
    add_submenu_page('excel-schools', 'Open Portal', '⇱ Open Portal', 'esm_view_dashboard', 'esm-portal-link', 'esm_portal_link_page');
}

function esm_portal_link_page() {
    echo '<script>window.open("' . esc_url(home_url('/sms/')) . '", "_blank");</script>';
    echo '<div class="wrap"><h2>Portal Opening...</h2><p>The school management portal has been opened in a new tab.</p><p><a href="' . esc_url(home_url('/sms/')) . '" target="_blank" class="button button-primary">Open Portal Again</a></p></div>';
}

// ─── Enqueue Admin Assets ──────────────────────────────────────────────

add_action('admin_enqueue_scripts', 'esm_admin_enqueue');

function esm_admin_enqueue($hook) {
    if (strpos($hook, 'excel-schools') === false && strpos($hook, 'esm-') === false) {
        return;
    }
    wp_enqueue_style('esm-admin', ESM_PLUGIN_URL . 'assets/css/admin.css', [], ESM_VERSION);
    wp_enqueue_script('esm-admin', ESM_PLUGIN_URL . 'assets/js/admin.js', ['jquery'], ESM_VERSION, true);
    wp_localize_script('esm-admin', 'esm_ajax', [
        'ajax_url' => admin_url('admin-ajax.php'),
        'nonce' => wp_create_nonce('esm_nonce'),
        'plugin_url' => ESM_PLUGIN_URL,
    ]);
}

// ─── Page Renderers ────────────────────────────────────────────────────

function esm_page_dashboard() {
    global $wpdb;
    $students_active = $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}esm_students WHERE status='Active'");
    $staff_active = $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}esm_staff WHERE status='Active'");
    $total_classes = $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}esm_classes");
    $fees_today = $wpdb->get_var("SELECT COALESCE(SUM(amount),0) FROM {$wpdb->prefix}esm_fee_payments WHERE payment_date=CURDATE()");
    $fees_month = $wpdb->get_var("SELECT COALESCE(SUM(amount),0) FROM {$wpdb->prefix}esm_fee_payments WHERE YEAR(payment_date)=YEAR(CURDATE()) AND MONTH(payment_date)=MONTH(CURDATE())");
    $male_students = $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}esm_students WHERE gender='Male' AND status='Active'");
    $female_students = $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}esm_students WHERE gender='Female' AND status='Active'");
    $books_issued = $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}esm_book_issues WHERE status='Issued'");
    $pending_sync = $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}esm_sync_log WHERE sync_status='pending'");

    $recent_students = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}esm_students WHERE status='Active' ORDER BY created_at DESC LIMIT 5");
    $recent_payments = $wpdb->get_results("SELECT fp.*, s.first_name, s.last_name, s.admission_number FROM {$wpdb->prefix}esm_fee_payments fp LEFT JOIN {$wpdb->prefix}esm_students s ON fp.student_id=s.id ORDER BY fp.created_at DESC LIMIT 5");
    $notices = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}esm_notices WHERE is_active=1 ORDER BY date_posted DESC LIMIT 5");

    include ESM_PLUGIN_DIR . 'templates/dashboard.php';
}

function esm_page_students() {
    global $wpdb;
    $action = isset($_GET['action']) ? sanitize_text_field($_GET['action']) : 'list';
    $id = isset($_GET['id']) ? intval($_GET['id']) : 0;

    if ($action === 'add' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        esm_handle_student_add();
    }
    if ($action === 'edit' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        esm_handle_student_edit($id);
    }
    if ($action === 'delete' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        esm_handle_student_delete($id);
    }
    if ($action === 'bulk_import' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        esm_handle_student_bulk_import();
    }

    switch ($action) {
        case 'add':
            $classes = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}esm_classes ORDER BY name");
            $staff_list = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}esm_staff WHERE status='Active' ORDER BY last_name");
            $fee_levels = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}esm_fee_levels ORDER BY id");
            $next_admission = ESM_Helpers::generate_admission_number();
            include ESM_PLUGIN_DIR . 'templates/student-add.php';
            break;
        case 'edit':
            $student = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}esm_students WHERE id=%d", $id));
            $classes = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}esm_classes ORDER BY name");
            $staff_list = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}esm_staff WHERE status='Active' ORDER BY last_name");
            $fee_levels = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}esm_fee_levels ORDER BY id");
            include ESM_PLUGIN_DIR . 'templates/student-edit.php';
            break;
        case 'view':
            $student = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}esm_students WHERE id=%d", $id));
            $attendances = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}esm_attendance WHERE student_id=%d ORDER BY date DESC LIMIT 30", $id));
            $results = $wpdb->get_results($wpdb->prepare("SELECT er.*, s.name as subject_name FROM {$wpdb->prefix}esm_exam_results er LEFT JOIN {$wpdb->prefix}esm_subjects s ON er.subject_id=s.id WHERE er.student_id=%d", $id));
            $payments = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}esm_fee_payments WHERE student_id=%d ORDER BY payment_date DESC", $id));
            include ESM_PLUGIN_DIR . 'templates/student-view.php';
            break;
        case 'bulk_import':
            include ESM_PLUGIN_DIR . 'templates/student-bulk-import.php';
            break;
        default:
            $search = isset($_GET['search']) ? sanitize_text_field($_GET['search']) : '';
            $class_filter = isset($_GET['class_id']) ? intval($_GET['class_id']) : 0;
            $scholarship_filter = isset($_GET['scholarship']) ? sanitize_text_field($_GET['scholarship']) : '';
            $page = isset($_GET['paged']) ? max(1, intval($_GET['paged'])) : 1;
            $per_page = 20;
            $offset = ($page - 1) * $per_page;

            $where = "WHERE 1=1";
            if ($search) $where .= $wpdb->prepare(" AND (s.first_name LIKE %s OR s.last_name LIKE %s OR s.admission_number LIKE %s)", "%$search%", "%$search%", "%$search%");
            if ($class_filter) $where .= $wpdb->prepare(" AND s.class_id=%d", $class_filter);
            if ($scholarship_filter === 'Any') $where .= " AND s.fee_classification != 'Regular'";
            elseif ($scholarship_filter) $where .= $wpdb->prepare(" AND s.fee_classification=%s", $scholarship_filter);

            $students = $wpdb->get_results("SELECT s.*, c.name as class_name FROM {$wpdb->prefix}esm_students s LEFT JOIN {$wpdb->prefix}esm_classes c ON s.class_id=c.id $where ORDER BY s.last_name LIMIT $per_page OFFSET $offset");
            $total = $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}esm_students s $where");
            $total_pages = ceil($total / $per_page);
            $classes = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}esm_classes ORDER BY name");
            include ESM_PLUGIN_DIR . 'templates/student-list.php';
            break;
    }
}

function esm_page_staff() {
    global $wpdb;
    $action = isset($_GET['action']) ? sanitize_text_field($_GET['action']) : 'list';
    $id = isset($_GET['id']) ? intval($_GET['id']) : 0;

    if ($action === 'add' && $_SERVER['REQUEST_METHOD'] === 'POST') esm_handle_staff_add();
    if ($action === 'edit' && $_SERVER['REQUEST_METHOD'] === 'POST') esm_handle_staff_edit($id);
    if ($action === 'bulk_import' && $_SERVER['REQUEST_METHOD'] === 'POST') esm_handle_staff_bulk_import();

    switch ($action) {
        case 'add':
            $next_emp = ESM_Helpers::generate_employee_number();
            include ESM_PLUGIN_DIR . 'templates/staff-add.php';
            break;
        case 'edit':
            $staff = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}esm_staff WHERE id=%d", $id));
            include ESM_PLUGIN_DIR . 'templates/staff-edit.php';
            break;
        case 'view':
            $staff = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}esm_staff WHERE id=%d", $id));
            include ESM_PLUGIN_DIR . 'templates/staff-view.php';
            break;
        case 'bulk_import':
            include ESM_PLUGIN_DIR . 'templates/staff-bulk-import.php';
            break;
        default:
            $search = isset($_GET['search']) ? sanitize_text_field($_GET['search']) : '';
            $page = isset($_GET['paged']) ? max(1, intval($_GET['paged'])) : 1;
            $per_page = 20;
            $offset = ($page - 1) * $per_page;
            $where = "WHERE 1=1";
            if ($search) $where .= $wpdb->prepare(" AND (first_name LIKE %s OR last_name LIKE %s OR employee_number LIKE %s)", "%$search%", "%$search%", "%$search%");
            $staff_list = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}esm_staff $where ORDER BY last_name LIMIT $per_page OFFSET $offset");
            $total = $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}esm_staff $where");
            $total_pages = ceil($total / $per_page);
            include ESM_PLUGIN_DIR . 'templates/staff-list.php';
            break;
    }
}

function esm_page_fees() {
    global $wpdb;
    $action = isset($_GET['action']) ? sanitize_text_field($_GET['action']) : 'dashboard';
    include ESM_PLUGIN_DIR . 'templates/fees-dashboard.php';
}

function esm_page_fee_levels() {
    global $wpdb;
    $action = isset($_GET['action']) ? sanitize_text_field($_GET['action']) : 'list';
    if ($action === 'add' && $_SERVER['REQUEST_METHOD'] === 'POST') esm_handle_fee_level_add();
    if ($action === 'edit' && $_SERVER['REQUEST_METHOD'] === 'POST') esm_handle_fee_level_edit();
    if ($action === 'delete' && $_SERVER['REQUEST_METHOD'] === 'POST') esm_handle_fee_level_delete();

    $levels = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}esm_fee_levels ORDER BY id");
    include ESM_PLUGIN_DIR . 'templates/fee-levels.php';
}

function esm_page_attendance() { include ESM_PLUGIN_DIR . 'templates/attendance.php'; }
function esm_page_exams() { include ESM_PLUGIN_DIR . 'templates/exams.php'; }
function esm_page_library() { include ESM_PLUGIN_DIR . 'templates/library.php'; }
function esm_page_transport() { include ESM_PLUGIN_DIR . 'templates/transport.php'; }
function esm_page_hostel() { include ESM_PLUGIN_DIR . 'templates/hostel.php'; }
function esm_page_timetable() { include ESM_PLUGIN_DIR . 'templates/timetable.php'; }
function esm_page_communication() { include ESM_PLUGIN_DIR . 'templates/communication.php'; }
function esm_page_reports() { include ESM_PLUGIN_DIR . 'templates/reports.php'; }
function esm_page_settings() { include ESM_PLUGIN_DIR . 'templates/settings.php'; }

function esm_page_sync_settings() {
    global $wpdb;
    $pfx = $wpdb->prefix;
    $sync_url = get_option('esm_sync_flask_url', '');
    $sync_key = get_option('esm_sync_api_key', '');
    $last_sync = get_option('esm_last_sync_time', '');
    include ESM_PLUGIN_DIR . 'templates/settings.php';
}

function esm_page_parent_portal() {
    global $wpdb;
    $pfx = $wpdb->prefix;
    $current_user = wp_get_current_user();
    $theme = ESM_Helpers::get_theme();

    // Find parent linked to this WordPress user
    $parent = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$pfx}esm_parents WHERE user_id=%d", $current_user->ID));

    $children_data = [];
    if ($parent) {
        $children = $wpdb->get_results($wpdb->prepare(
            "SELECT s.*, c.name as class_name, c.level as class_level FROM {$pfx}esm_students s " .
            "LEFT JOIN {$pfx}esm_student_parent sp ON s.id=sp.student_id " .
            "LEFT JOIN {$pfx}esm_classes c ON s.class_id=c.id " .
            "WHERE sp.parent_id=%d AND s.status='Active' ORDER BY s.last_name", $parent->id));

        foreach ($children as $child) {
            $level = $child->class_level ?? '';
            $fl_name = ESM_Helpers::get_fee_level_name($level);
            $total_due = 0;
            if ($fl_name) {
                $fl = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$pfx}esm_fee_levels WHERE name=%s", $fl_name));
                if ($fl) $total_due = floatval($fl->total);
            }
            $multiplier = ESM_Helpers::effective_fee_multiplier($child);
            $net_due = $total_due * $multiplier;
            $total_paid = floatval($wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(amount),0) FROM {$pfx}esm_fee_payments WHERE student_id=%d", $child->id)));

            $children_data[] = [
                'student' => $child,
                'attendances' => $wpdb->get_results($wpdb->prepare("SELECT * FROM {$pfx}esm_attendance WHERE student_id=%d ORDER BY date DESC LIMIT 30", $child->id)),
                'results' => $wpdb->get_results($wpdb->prepare("SELECT er.*, sub.name as subject_name FROM {$pfx}esm_exam_results er LEFT JOIN {$pfx}esm_subjects sub ON er.subject_id=sub.id WHERE er.student_id=%d", $child->id)),
                'payments' => $wpdb->get_results($wpdb->prepare("SELECT * FROM {$pfx}esm_fee_payments WHERE student_id=%d ORDER BY payment_date DESC LIMIT 10", $child->id)),
                'total_due' => $total_due,
                'net_due' => $net_due,
                'total_paid' => $total_paid,
                'balance' => $net_due - $total_paid,
                'classification' => $child->fee_classification,
            ];
        }
    }

    $notices = $wpdb->get_results("SELECT * FROM {$pfx}esm_notices WHERE is_active=1 AND (target_audience='All' OR target_audience='Parents') ORDER BY date_posted DESC LIMIT 10");
    include ESM_PLUGIN_DIR . 'templates/parent-portal.php';
}

function esm_page_student_portal() {
    global $wpdb;
    $pfx = $wpdb->prefix;
    $current_user = wp_get_current_user();
    $theme = ESM_Helpers::get_theme();

    // Find student linked to this WordPress user
    $student = $wpdb->get_row($wpdb->prepare("SELECT s.*, c.name as class_name, c.level as class_level FROM {$pfx}esm_students s LEFT JOIN {$pfx}esm_classes c ON s.class_id=c.id WHERE s.user_id=%d AND s.status='Active'", $current_user->ID));

    $data = null;
    if ($student) {
        $level = $student->class_level ?? '';
        $fl_name = ESM_Helpers::get_fee_level_name($level);
        $total_due = 0;
        if ($fl_name) {
            $fl = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$pfx}esm_fee_levels WHERE name=%s", $fl_name));
            if ($fl) $total_due = floatval($fl->total);
        }
        $multiplier = ESM_Helpers::effective_fee_multiplier($student);
        $net_due = $total_due * $multiplier;
        $total_paid = floatval($wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(amount),0) FROM {$pfx}esm_fee_payments WHERE student_id=%d", $student->id)));

        $data = [
            'student' => $student,
            'attendances' => $wpdb->get_results($wpdb->prepare("SELECT * FROM {$pfx}esm_attendance WHERE student_id=%d ORDER BY date DESC LIMIT 30", $student->id)),
            'results' => $wpdb->get_results($wpdb->prepare("SELECT er.*, sub.name as subject_name FROM {$pfx}esm_exam_results er LEFT JOIN {$pfx}esm_subjects sub ON er.subject_id=sub.id WHERE er.student_id=%d ORDER BY er.id DESC", $student->id)),
            'payments' => $wpdb->get_results($wpdb->prepare("SELECT * FROM {$pfx}esm_fee_payments WHERE student_id=%d ORDER BY payment_date DESC LIMIT 10", $student->id)),
            'total_due' => $total_due,
            'net_due' => $net_due,
            'total_paid' => $total_paid,
            'balance' => $net_due - $total_paid,
            'classification' => $student->fee_classification,
            'notices' => $wpdb->get_results("SELECT * FROM {$pfx}esm_notices WHERE is_active=1 AND (target_audience='All' OR target_audience='Students') ORDER BY date_posted DESC LIMIT 10"),
            'timetable' => $student->class_id ? $wpdb->get_results($wpdb->prepare(
                "SELECT ts.*, sub.name as subject_name, st.first_name as staff_first, st.last_name as staff_last FROM {$pfx}esm_timetable_slots ts LEFT JOIN {$pfx}esm_subjects sub ON ts.subject_id=sub.id LEFT JOIN {$pfx}esm_staff st ON ts.staff_id=st.id WHERE ts.class_id=%d ORDER BY ts.day_of_week, ts.period",
                $student->class_id)) : [],
        ];
    }

    include ESM_PLUGIN_DIR . 'templates/student-portal.php';
}

// ─── Login Redirect by Role ────────────────────────────────────────────

add_filter('login_redirect', 'esm_login_redirect', 10, 3);

function esm_login_redirect($redirect_to, $requested_redirect_to, $user) {
    if (is_wp_error($user) || !is_object($user)) return $redirect_to;

    // Get user's ESM role
    $user_roles = (array) $user->roles;

    if (in_array('esm_super_admin', $user_roles) || in_array('administrator', $user_roles)) {
        return admin_url('admin.php?page=excel-schools');
    } elseif (in_array('esm_accountant', $user_roles)) {
        return admin_url('admin.php?page=esm-fees');
    } elseif (in_array('esm_bursar', $user_roles)) {
        return admin_url('admin.php?page=excel-schools');
    } elseif (in_array('esm_teacher', $user_roles)) {
        return admin_url('admin.php?page=excel-schools');
    } elseif (in_array('esm_parent', $user_roles)) {
        return admin_url('admin.php?page=esm-parent-portal');
    } elseif (in_array('esm_student', $user_roles)) {
        return admin_url('admin.php?page=esm-student-portal');
    }

    return $redirect_to;
}

// ─── Role Badge in Admin Bar ───────────────────────────────────────────

add_action('admin_bar_menu', 'esm_role_badge', 100);

function esm_role_badge($wp_admin_bar) {
    $user = wp_get_current_user();
    $role_labels = [
        'esm_super_admin' => 'Super Admin',
        'esm_accountant' => 'Accountant',
        'esm_bursar' => 'Bursar',
        'esm_teacher' => 'Teacher',
        'esm_parent' => 'Parent',
        'esm_student' => 'Student',
    ];
    $label = 'Staff';
    foreach ($role_labels as $role => $lbl) {
        if (in_array($role, (array) $user->roles)) {
            $label = $lbl;
            break;
        }
    }
    $wp_admin_bar->add_node([
        'id' => 'esm-role-badge',
        'title' => '<span style="background:var(--wp-admin-theme-color,#1a5632);color:#fff;padding:2px 10px;border-radius:12px;font-size:11px;font-weight:600;">' . esc_html($label) . '</span>',
        'href' => admin_url('admin.php?page=excel-schools'),
    ]);
}

// ─── Form Handlers ─────────────────────────────────────────────────────

function esm_handle_student_add() {
    global $wpdb;
    check_admin_referer('esm_student_add', 'esm_nonce');
    $adm = ESM_Helpers::generate_admission_number();
    $inserted = $wpdb->insert("{$wpdb->prefix}esm_students", [
        'admission_number' => $adm,
        'first_name' => sanitize_text_field($_POST['first_name']),
        'last_name' => sanitize_text_field($_POST['last_name']),
        'other_names' => sanitize_text_field($_POST['other_names'] ?? ''),
        'date_of_birth' => sanitize_text_field($_POST['date_of_birth'] ?? ''),
        'gender' => sanitize_text_field($_POST['gender'] ?? ''),
        'national_id' => sanitize_text_field($_POST['national_id'] ?? ''),
        'class_id' => intval($_POST['class_id'] ?? 0) ?: null,
        'admission_date' => sanitize_text_field($_POST['admission_date'] ?? date('Y-m-d')),
        'previous_school' => sanitize_text_field($_POST['previous_school'] ?? ''),
        'address' => sanitize_text_field($_POST['address'] ?? ''),
        'city' => sanitize_text_field($_POST['city'] ?? ''),
        'province' => sanitize_text_field($_POST['province'] ?? ''),
        'phone' => sanitize_text_field($_POST['phone'] ?? ''),
        'email' => sanitize_email($_POST['email'] ?? ''),
        'medical_info' => sanitize_textarea_field($_POST['medical_info'] ?? ''),
        'fee_classification' => sanitize_text_field($_POST['fee_classification'] ?? 'Regular'),
        'scholarship_type' => sanitize_text_field($_POST['scholarship_type'] ?? 'None'),
        'scholarship_percentage' => floatval($_POST['scholarship_percentage'] ?? 0),
        'scholarship_sponsor' => sanitize_text_field($_POST['scholarship_sponsor'] ?? ''),
        'scholarship_staff_id' => intval($_POST['scholarship_staff_id'] ?? 0) ?: null,
        'scholarship_notes' => sanitize_textarea_field($_POST['scholarship_notes'] ?? ''),
        'status' => 'Active',
        'sync_id' => wp_generate_uuid4(),
        'created_at' => current_time('mysql'),
        'updated_at' => current_time('mysql'),
    ]);
    if ($inserted) {
        ESM_Helpers::log_sync('Student', $wpdb->insert_id, 'CREATE');
        wp_redirect(admin_url('admin.php?page=esm-students&message=added&adm=' . $adm));
        exit;
    }
}

function esm_handle_student_edit($id) {
    global $wpdb;
    check_admin_referer('esm_student_edit_' . $id, 'esm_nonce');
    $updated = $wpdb->update("{$wpdb->prefix}esm_students", [
        'first_name' => sanitize_text_field($_POST['first_name']),
        'last_name' => sanitize_text_field($_POST['last_name']),
        'other_names' => sanitize_text_field($_POST['other_names'] ?? ''),
        'date_of_birth' => sanitize_text_field($_POST['date_of_birth'] ?? ''),
        'gender' => sanitize_text_field($_POST['gender'] ?? ''),
        'national_id' => sanitize_text_field($_POST['national_id'] ?? ''),
        'class_id' => intval($_POST['class_id'] ?? 0) ?: null,
        'status' => sanitize_text_field($_POST['status'] ?? 'Active'),
        'fee_classification' => sanitize_text_field($_POST['fee_classification'] ?? 'Regular'),
        'scholarship_type' => sanitize_text_field($_POST['scholarship_type'] ?? 'None'),
        'scholarship_percentage' => floatval($_POST['scholarship_percentage'] ?? 0),
        'scholarship_sponsor' => sanitize_text_field($_POST['scholarship_sponsor'] ?? ''),
        'scholarship_staff_id' => intval($_POST['scholarship_staff_id'] ?? 0) ?: null,
        'scholarship_notes' => sanitize_textarea_field($_POST['scholarship_notes'] ?? ''),
        'address' => sanitize_text_field($_POST['address'] ?? ''),
        'city' => sanitize_text_field($_POST['city'] ?? ''),
        'province' => sanitize_text_field($_POST['province'] ?? ''),
        'phone' => sanitize_text_field($_POST['phone'] ?? ''),
        'email' => sanitize_email($_POST['email'] ?? ''),
        'medical_info' => sanitize_textarea_field($_POST['medical_info'] ?? ''),
        'updated_at' => current_time('mysql'),
    ], ['id' => $id]);
    ESM_Helpers::log_sync('Student', $id, 'UPDATE');
    wp_redirect(admin_url('admin.php?page=esm-students&action=view&id=' . $id . '&message=updated'));
    exit;
}

function esm_handle_student_delete($id) {
    global $wpdb;
    check_admin_referer('esm_student_delete_' . $id, 'esm_nonce');
    $wpdb->update("{$wpdb->prefix}esm_students", ['status' => 'Inactive', 'updated_at' => current_time('mysql')], ['id' => $id]);
    ESM_Helpers::log_sync('Student', $id, 'DELETE');
    wp_redirect(admin_url('admin.php?page=esm-students&message=deactivated'));
    exit;
}

function esm_handle_student_bulk_import() {
    // Excel bulk import handled via AJAX in admin.js
}

function esm_handle_staff_add() {
    global $wpdb;
    check_admin_referer('esm_staff_add', 'esm_nonce');
    $emp_num = ESM_Helpers::generate_employee_number();
    $inserted = $wpdb->insert("{$wpdb->prefix}esm_staff", [
        'employee_number' => $emp_num,
        'first_name' => sanitize_text_field($_POST['first_name']),
        'last_name' => sanitize_text_field($_POST['last_name']),
        'other_names' => sanitize_text_field($_POST['other_names'] ?? ''),
        'date_of_birth' => sanitize_text_field($_POST['date_of_birth'] ?? ''),
        'gender' => sanitize_text_field($_POST['gender'] ?? ''),
        'national_id' => sanitize_text_field($_POST['national_id'] ?? ''),
        'qualification' => sanitize_text_field($_POST['qualification'] ?? ''),
        'specialization' => sanitize_text_field($_POST['specialization'] ?? ''),
        'department' => sanitize_text_field($_POST['department'] ?? ''),
        'position' => sanitize_text_field($_POST['position'] ?? 'Teacher'),
        'employment_date' => sanitize_text_field($_POST['employment_date'] ?? date('Y-m-d')),
        'salary' => floatval($_POST['salary'] ?? 0),
        'phone' => sanitize_text_field($_POST['phone'] ?? ''),
        'email' => sanitize_email($_POST['email'] ?? ''),
        'address' => sanitize_text_field($_POST['address'] ?? ''),
        'status' => 'Active',
        'sync_id' => wp_generate_uuid4(),
        'created_at' => current_time('mysql'),
        'updated_at' => current_time('mysql'),
    ]);
    if ($inserted) {
        ESM_Helpers::log_sync('Staff', $wpdb->insert_id, 'CREATE');
        wp_redirect(admin_url('admin.php?page=esm-staff&message=added&emp=' . $emp_num));
        exit;
    }
}

function esm_handle_staff_edit($id) {
    global $wpdb;
    check_admin_referer('esm_staff_edit_' . $id, 'esm_nonce');
    $wpdb->update("{$wpdb->prefix}esm_staff", [
        'first_name' => sanitize_text_field($_POST['first_name']),
        'last_name' => sanitize_text_field($_POST['last_name']),
        'other_names' => sanitize_text_field($_POST['other_names'] ?? ''),
        'date_of_birth' => sanitize_text_field($_POST['date_of_birth'] ?? ''),
        'gender' => sanitize_text_field($_POST['gender'] ?? ''),
        'national_id' => sanitize_text_field($_POST['national_id'] ?? ''),
        'qualification' => sanitize_text_field($_POST['qualification'] ?? ''),
        'specialization' => sanitize_text_field($_POST['specialization'] ?? ''),
        'department' => sanitize_text_field($_POST['department'] ?? ''),
        'position' => sanitize_text_field($_POST['position'] ?? 'Teacher'),
        'salary' => floatval($_POST['salary'] ?? 0),
        'phone' => sanitize_text_field($_POST['phone'] ?? ''),
        'email' => sanitize_email($_POST['email'] ?? ''),
        'address' => sanitize_text_field($_POST['address'] ?? ''),
        'status' => sanitize_text_field($_POST['status'] ?? 'Active'),
        'updated_at' => current_time('mysql'),
    ], ['id' => $id]);
    ESM_Helpers::log_sync('Staff', $id, 'UPDATE');
    wp_redirect(admin_url('admin.php?page=esm-staff&action=view&id=' . $id . '&message=updated'));
    exit;
}

function esm_handle_staff_bulk_import() { /* AJAX */ }

function esm_handle_fee_level_add() {
    global $wpdb;
    check_admin_referer('esm_fee_level_add', 'esm_nonce');
    $t = floatval($_POST['tuition'] ?? 0);
    $b = floatval($_POST['boarding'] ?? 0);
    $tr = floatval($_POST['transport'] ?? 0);
    $l = floatval($_POST['lunch'] ?? 0);
    $li = floatval($_POST['library'] ?? 0);
    $te = floatval($_POST['technology'] ?? 0);
    $sp = floatval($_POST['sports'] ?? 0);
    $o = floatval($_POST['other'] ?? 0);
    $wpdb->insert("{$wpdb->prefix}esm_fee_levels", [
        'name' => sanitize_text_field($_POST['name']),
        'code' => sanitize_text_field($_POST['code']),
        'description' => sanitize_text_field($_POST['description'] ?? ''),
        'tuition' => $t, 'boarding' => $b, 'transport' => $tr,
        'lunch' => $l, 'library' => $li, 'technology' => $te,
        'sports' => $sp, 'other' => $o, 'total' => $t+$b+$tr+$l+$li+$te+$sp+$o,
    ]);
    wp_redirect(admin_url('admin.php?page=esm-fee-levels&message=added'));
    exit;
}

function esm_handle_fee_level_edit() {
    global $wpdb;
    $id = intval($_POST['id']);
    check_admin_referer('esm_fee_level_edit_' . $id, 'esm_nonce');
    $t = floatval($_POST['tuition'] ?? 0);
    $b = floatval($_POST['boarding'] ?? 0);
    $tr = floatval($_POST['transport'] ?? 0);
    $l = floatval($_POST['lunch'] ?? 0);
    $li = floatval($_POST['library'] ?? 0);
    $te = floatval($_POST['technology'] ?? 0);
    $sp = floatval($_POST['sports'] ?? 0);
    $o = floatval($_POST['other'] ?? 0);
    $wpdb->update("{$wpdb->prefix}esm_fee_levels", [
        'name' => sanitize_text_field($_POST['name']),
        'code' => sanitize_text_field($_POST['code']),
        'description' => sanitize_text_field($_POST['description'] ?? ''),
        'tuition' => $t, 'boarding' => $b, 'transport' => $tr,
        'lunch' => $l, 'library' => $li, 'technology' => $te,
        'sports' => $sp, 'other' => $o, 'total' => $t+$b+$tr+$l+$li+$te+$sp+$o,
    ], ['id' => $id]);
    wp_redirect(admin_url('admin.php?page=esm-fee-levels&message=updated'));
    exit;
}

function esm_handle_fee_level_delete() {
    global $wpdb;
    $id = intval($_POST['id']);
    check_admin_referer('esm_fee_level_delete_' . $id, 'esm_nonce');
    $wpdb->delete("{$wpdb->prefix}esm_fee_levels", ['id' => $id]);
    wp_redirect(admin_url('admin.php?page=esm-fee-levels&message=deleted'));
    exit;
}

// ─── AJAX Handlers ─────────────────────────────────────────────────────

add_action('wp_ajax_esm_get_class_level_info', 'esm_ajax_get_class_level_info');
function esm_ajax_get_class_level_info() {
    check_ajax_referer('esm_nonce', 'nonce');
    global $wpdb;
    $class_id = intval($_GET['class_id']);
    $cls = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}esm_classes WHERE id=%d", $class_id));
    if (!$cls) wp_send_json_error('Class not found');
    $level = $cls->level ?? '';
    $is_primary = ESM_Helpers::is_primary_level($level);
    $fee_level_name = ESM_Helpers::get_fee_level_name($level);
    $fee_level = $fee_level_name ? $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}esm_fee_levels WHERE name=%s", $fee_level_name)) : null;
    wp_send_json_success([
        'class_name' => $cls->name,
        'level' => $level,
        'is_primary' => $is_primary,
        'fee_level_id' => $fee_level->id ?? null,
        'fee_level_name' => $fee_level_name,
        'fee_level_total' => $fee_level->total ?? 0,
    ]);
}

add_action('wp_ajax_esm_get_fee_balance', 'esm_ajax_get_fee_balance');
function esm_ajax_get_fee_balance() {
    check_ajax_referer('esm_nonce', 'nonce');
    global $wpdb;
    $student_id = intval($_GET['student_id']);
    $student = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}esm_students WHERE id=%d", $student_id));
    if (!$student) wp_send_json_error('Student not found');
    // Calculate balance
    $level = $wpdb->get_var($wpdb->prepare("SELECT level FROM {$wpdb->prefix}esm_classes WHERE id=%d", $student->class_id));
    $fee_level_name = ESM_Helpers::get_fee_level_name($level);
    $fs = null;
    if ($fee_level_name) {
        $fl = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}esm_fee_levels WHERE name=%s", $fee_level_name));
        if ($fl) {
            $current_term = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}esm_terms WHERE is_current=1");
            $current_ay = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}esm_academic_years WHERE is_current=1");
            if ($current_term && $current_ay) {
                $fs = $wpdb->get_row($wpdb->prepare(
                    "SELECT * FROM {$wpdb->prefix}esm_fee_structures WHERE level_id=%d AND academic_year_id=%d AND term_id=%d",
                    $fl->id, $current_ay->id, $current_term->id
                ));
            }
        }
    }
    $total_due = $fs ? $fs->total : ($fl->total ?? 0);
    $multiplier = ESM_Helpers::effective_fee_multiplier($student);
    $scholarship_amount = $total_due * (1.0 - $multiplier);
    $net_due = $total_due * $multiplier;
    $total_paid = floatval($wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(amount),0) FROM {$wpdb->prefix}esm_fee_payments WHERE student_id=%d", $student_id)));
    wp_send_json_success([
        'student' => $student->first_name . ' ' . $student->last_name,
        'fee_classification' => $student->fee_classification,
        'total_due' => $total_due,
        'scholarship_amount' => $scholarship_amount,
        'net_due' => $net_due,
        'total_paid' => $total_paid,
        'balance' => $net_due - $total_paid,
    ]);
}

add_action('wp_ajax_esm_bulk_import_students', 'esm_ajax_bulk_import_students');
function esm_ajax_bulk_import_students() {
    check_ajax_referer('esm_nonce', 'nonce');
    if (empty($_FILES['import_file'])) wp_send_json_error('No file uploaded');
    $file = $_FILES['import_file'];
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['xlsx', 'xls'])) wp_send_json_error('Please upload an Excel file (.xlsx or .xls)');
    require_once ESM_PLUGIN_DIR . 'includes/class-helpers.php';
    $result = ESM_Helpers::import_students_excel($file['tmp_name']);
    wp_send_json_success($result);
}

add_action('wp_ajax_esm_bulk_import_staff', 'esm_ajax_bulk_import_staff');
function esm_ajax_bulk_import_staff() {
    check_ajax_referer('esm_nonce', 'nonce');
    if (empty($_FILES['import_file'])) wp_send_json_error('No file uploaded');
    $file = $_FILES['import_file'];
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['xlsx', 'xls'])) wp_send_json_error('Please upload an Excel file');
    $result = ESM_Helpers::import_staff_excel($file['tmp_name']);
    wp_send_json_success($result);
}

add_action('wp_ajax_esm_download_student_template', 'esm_ajax_download_student_template');
function esm_ajax_download_student_template() {
    check_ajax_referer('esm_nonce', 'nonce');
    ESM_Helpers::download_student_template();
}

add_action('wp_ajax_esm_download_staff_template', 'esm_ajax_download_staff_template');
function esm_ajax_download_staff_template() {
    check_ajax_referer('esm_nonce', 'nonce');
    ESM_Helpers::download_staff_template();
}

// ─── Activation Notice ─────────────────────────────────────────────────

add_action('admin_notices', 'esm_activation_notice');
function esm_activation_notice() {
    if (get_transient('esm_activated')) {
        delete_transient('esm_activated');
        echo '<div class="notice notice-success is-dismissible"><p><strong>Excel Group of Schools Management System</strong> v' . ESM_VERSION . ' by ' . ESM_AUTHOR . ' has been activated. <a href="' . admin_url('admin.php?page=excel-schools') . '">Go to Dashboard →</a></p></div>';
    }
}

// ─── Plugin Row Meta ───────────────────────────────────────────────────

add_filter('plugin_row_meta', 'esm_plugin_row_meta', 10, 2);
function esm_plugin_row_meta($links, $file) {
    if ($file === plugin_basename(ESM_PLUGIN_FILE)) {
        $links[] = 'v' . ESM_VERSION . ' by ' . ESM_AUTHOR;
    }
    return $links;
}

// ─── Additional AJAX Handlers ──────────────────────────────────────────

add_action('wp_ajax_esm_get_level_classes_data', 'esm_ajax_get_level_classes_data');
function esm_ajax_get_level_classes_data() {
    check_ajax_referer('esm_nonce', 'nonce');
    $level_classes = ESM_Helpers::get_level_classes();
    $fee_levels = [];
    global $wpdb;
    $fls = $wpdb->get_results("SELECT name, total FROM {$wpdb->prefix}esm_fee_levels");
    foreach ($fls as $fl) {
        $fee_levels[$fl->name] = floatval($fl->total);
    }
    wp_send_json_success(['level_classes' => $level_classes, 'fee_levels' => $fee_levels]);
}

add_action('wp_ajax_esm_get_class_students', 'esm_ajax_get_class_students');
function esm_ajax_get_class_students() {
    check_ajax_referer('esm_nonce', 'nonce');
    global $wpdb;
    $class_id = intval($_GET['class_id']);
    $students = $wpdb->get_results($wpdb->prepare(
        "SELECT id, admission_number, first_name, last_name, gender FROM {$wpdb->prefix}esm_students WHERE class_id=%d AND status='Active' ORDER BY last_name, first_name",
        $class_id
    ));
    $items = [];
    foreach ($students as $s) {
        $items[] = ['id' => $s->id, 'admission_number' => $s->admission_number, 'name' => $s->first_name . ' ' . $s->last_name, 'gender' => $s->gender];
    }
    wp_send_json_success($items);
}

add_action('wp_ajax_esm_deactivate_notice', 'esm_ajax_deactivate_notice');
function esm_ajax_deactivate_notice() {
    check_ajax_referer('esm_nonce', 'nonce');
    global $wpdb;
    $id = intval($_POST['notice_id']);
    $wpdb->update("{$wpdb->prefix}esm_notices", ['is_active' => 0], ['id' => $id]);
    wp_send_json_success();
}

// ─── Portal AJAX: Get link profiles for user management ────────────────

add_action('wp_ajax_esm_get_link_profiles', 'esm_ajax_get_link_profiles');
function esm_ajax_get_link_profiles() {
    // Consolidated nonce check — accept either portal or admin nonce
    $nonce_ok = check_ajax_referer('esm_portal_nonce', 'nonce', false) || check_ajax_referer('esm_nonce', 'nonce', false);
    if (!$nonce_ok) wp_send_json_error('Security check failed');
    if (!current_user_can('esm_manage_users')) wp_send_json_error('Forbidden');
    global $wpdb;
    $pfx = $wpdb->prefix;
    $type = sanitize_text_field($_GET['type'] ?? '');
    $results = [];
    if ($type === 'staff') {
        $rows = $wpdb->get_results("SELECT id, employee_number, first_name, last_name FROM {$pfx}esm_staff WHERE user_id IS NULL OR user_id=0 ORDER BY last_name");
        foreach ($rows as $r) $results[] = ['id' => $r->id, 'label' => $r->employee_number . ' — ' . $r->first_name . ' ' . $r->last_name];
    } elseif ($type === 'parent') {
        $rows = $wpdb->get_results("SELECT id, first_name, last_name, relationship FROM {$pfx}esm_parents WHERE user_id IS NULL OR user_id=0 ORDER BY last_name");
        foreach ($rows as $r) $results[] = ['id' => $r->id, 'label' => $r->first_name . ' ' . $r->last_name . ' (' . $r->relationship . ')'];
    } elseif ($type === 'student') {
        $rows = $wpdb->get_results("SELECT id, admission_number, first_name, last_name FROM {$pfx}esm_students WHERE (user_id IS NULL OR user_id=0) AND status='Active' ORDER BY last_name");
        foreach ($rows as $r) $results[] = ['id' => $r->id, 'label' => $r->admission_number . ' — ' . $r->first_name . ' ' . $r->last_name];
    }
    wp_send_json_success($results);
}

// ─── Student Photo Upload ──────────────────────────────────────────────

add_action('wp_ajax_esm_upload_student_photo', 'esm_ajax_upload_student_photo');
function esm_ajax_upload_student_photo() {
    check_ajax_referer('esm_nonce', 'nonce');
    if (!current_user_can('esm_manage_students') && !current_user_can('esm_manage_staff')) {
        wp_send_json_error('Forbidden');
    }
    global $wpdb;
    $student_id = intval($_POST['student_id'] ?? 0);
    if (!$student_id) wp_send_json_error('Student ID required');

    if (empty($_FILES['photo'])) wp_send_json_error('No file uploaded');
    $file = $_FILES['photo'];
    $allowed = ['image/png', 'image/jpeg', 'image/gif', 'image/webp'];
    if (!in_array($file['type'], $allowed)) wp_send_json_error('Invalid file type. Allowed: PNG, JPG, GIF, WEBP');
    if ($file['size'] > 5 * 1024 * 1024) wp_send_json_error('File too large. Max 5MB.');

    // Upload to WordPress media library
    require_once ABSPATH . 'wp-admin/includes/image.php';
    require_once ABSPATH . 'wp-admin/includes/file.php';
    require_once ABSPATH . 'wp-admin/includes/media.php';

    $attachment_id = media_handle_upload('photo', 0);
    if (is_wp_error($attachment_id)) wp_send_json_error($attachment_id->get_error_message());

    $url = wp_get_attachment_url($attachment_id);
    $wpdb->update("{$wpdb->prefix}esm_students", ['photo' => $url], ['id' => $student_id]);
    ESM_Helpers::log_sync('Student', $student_id, 'UPDATE', ['photo' => $url]);

    wp_send_json_success(['url' => $url, 'message' => 'Photo uploaded successfully']);
}

// ─── School Logo Upload ────────────────────────────────────────────────

add_action('wp_ajax_esm_upload_school_logo', 'esm_ajax_upload_school_logo');
function esm_ajax_upload_school_logo() {
    check_ajax_referer('esm_nonce', 'nonce');
    if (!current_user_can('esm_manage_settings')) wp_send_json_error('Forbidden');

    if (empty($_FILES['logo'])) wp_send_json_error('No file uploaded');
    $file = $_FILES['logo'];
    $allowed = ['image/png', 'image/jpeg', 'image/gif', 'image/svg+xml', 'image/webp'];
    if (!in_array($file['type'], $allowed)) wp_send_json_error('Invalid file type');

    require_once ABSPATH . 'wp-admin/includes/image.php';
    require_once ABSPATH . 'wp-admin/includes/file.php';
    require_once ABSPATH . 'wp-admin/includes/media.php';

    $attachment_id = media_handle_upload('logo', 0);
    if (is_wp_error($attachment_id)) wp_send_json_error($attachment_id->get_error_message());

    $url = wp_get_attachment_url($attachment_id);
    global $wpdb;
    $exists = $wpdb->get_row($wpdb->prepare("SELECT id FROM {$wpdb->prefix}esm_appearance_settings WHERE setting_key=%s", 'logo_url'));
    if ($exists) {
        $wpdb->update("{$wpdb->prefix}esm_appearance_settings", ['setting_value' => $url], ['setting_key' => 'logo_url']);
    } else {
        $wpdb->insert("{$wpdb->prefix}esm_appearance_settings", ['setting_key' => 'logo_url', 'setting_value' => $url]);
    }

    wp_send_json_success(['url' => $url, 'message' => 'Logo uploaded successfully']);
}

// ─── Email Notification ────────────────────────────────────────────────

add_action('wp_ajax_esm_send_email', 'esm_ajax_send_email');
function esm_ajax_send_email() {
    check_ajax_referer('esm_nonce', 'nonce');
    if (!current_user_can('esm_manage_communication')) wp_send_json_error('Forbidden');

    $target = sanitize_text_field($_POST['target'] ?? 'all_parents');
    $subject = sanitize_text_field($_POST['subject'] ?? '');
    $message = sanitize_textarea_field($_POST['message'] ?? '');
    $custom_emails = sanitize_textarea_field($_POST['custom_emails'] ?? '');

    if (empty($subject) || empty($message)) wp_send_json_error('Subject and message are required');

    $smtp_host = get_option('esm_smtp_host', '');
    $smtp_user = get_option('esm_smtp_user', '');
    $smtp_pass = get_option('esm_smtp_pass', '');
    if (!$smtp_host || !$smtp_user || !$smtp_pass) wp_send_json_error('SMTP not configured. Go to Settings to configure.');

    $emails = [];
    global $wpdb;
    $pfx = $wpdb->prefix;

    if ($target === 'all_parents') {
        $rows = $wpdb->get_results("SELECT DISTINCT email FROM {$pfx}esm_parents WHERE email IS NOT NULL AND email != ''");
        $emails = array_map(function($r) { return $r->email; }, $rows);
    } elseif ($target === 'all_staff') {
        $rows = $wpdb->get_results("SELECT DISTINCT email FROM {$pfx}esm_staff WHERE status='Active' AND email IS NOT NULL AND email != ''");
        $emails = array_map(function($r) { return $r->email; }, $rows);
    } elseif ($target === 'custom' && $custom_emails) {
        $emails = array_filter(array_map('trim', explode(',', $custom_emails)), function($e) { return filter_var($e, FILTER_VALIDATE_EMAIL); });
    } elseif (strpos($target, 'class_') === 0) {
        $class_id = intval(str_replace('class_', '', $target));
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT DISTINCT p.email FROM {$pfx}esm_parents p " .
            "INNER JOIN {$pfx}esm_student_parent sp ON p.id=sp.parent_id " .
            "INNER JOIN {$pfx}esm_students s ON sp.student_id=s.id " .
            "WHERE s.class_id=%d AND s.status='Active' AND p.email IS NOT NULL AND p.email != ''", $class_id));
        $emails = array_map(function($r) { return $r->email; }, $rows);
    }

    $emails = array_unique($emails);
    if (empty($emails)) wp_send_json_error('No valid email addresses found');

    // Build HTML email
    $theme = ESM_Helpers::get_theme();
    $html = "<div style='font-family:Segoe UI,sans-serif;max-width:600px;margin:0 auto'>" .
        "<div style='background:{$theme['primary_color']};color:#fff;padding:20px;text-align:center;border-radius:12px 12px 0 0'>" .
        "<h2 style='margin:0'>{$theme['school_name']}</h2>" .
        "<p style='margin:4px 0 0;opacity:.8'>{$theme['school_motto']}</p></div>" .
        "<div style='padding:20px;background:#fff;border:1px solid #e5e7eb;border-top:none;border-radius:0 0 12px 12px'>" .
        "<h3>" . esc_html($subject) . "</h3><p style='line-height:1.6'>" . nl2br(esc_html($message)) . "</p></div>" .
        "<p style='text-align:center;font-size:11px;color:#9ca3af;margin-top:12px'>Excel Group of Schools v2.0.0 — Valentine T Mabheka</p></div>";

    $sent = 0;
    $failed = 0;
    $smtp_port = intval(get_option('esm_smtp_port', '587'));
    $smtp_from = get_option('esm_smtp_from', $smtp_user);

    // Use wp_mail if available (respects WordPress mail settings)
    add_filter('wp_mail_content_type', function() { return 'text/html'; });
    add_filter('wp_mail_from', function() use ($smtp_from) { return $smtp_from; });
    add_filter('wp_mail_from_name', function() use ($theme) { return $theme['school_name']; });

    foreach ($emails as $email) {
        if (wp_mail($email, '[Excel Schools] ' . $subject, $html)) {
            $sent++;
        } else {
            $failed++;
        }
    }

    wp_send_json_success(['sent' => $sent, 'failed' => $failed, 'total' => count($emails)]);
}

// ─── SMTP Settings Save ────────────────────────────────────────────────

add_action('wp_ajax_esm_save_smtp_settings', 'esm_ajax_save_smtp_settings');
function esm_ajax_save_smtp_settings() {
    check_ajax_referer('esm_nonce', 'nonce');
    if (!current_user_can('esm_manage_settings')) wp_send_json_error('Forbidden');
    update_option('esm_smtp_host', sanitize_text_field($_POST['smtp_host'] ?? ''));
    update_option('esm_smtp_port', sanitize_text_field($_POST['smtp_port'] ?? '587'));
    update_option('esm_smtp_user', sanitize_text_field($_POST['smtp_user'] ?? ''));
    update_option('esm_smtp_pass', sanitize_text_field($_POST['smtp_pass'] ?? ''));
    update_option('esm_smtp_from', sanitize_email($_POST['smtp_from'] ?? ''));
    update_option('esm_smtp_use_tls', !empty($_POST['smtp_use_tls']));
    wp_send_json_success(['message' => 'SMTP settings saved']);
}

// ─── Portal AJAX: Change Password ─────────────────────────────────────

add_action('wp_ajax_esm_portal_change_password', 'esm_ajax_portal_change_password');
function esm_ajax_portal_change_password() {
    check_ajax_referer('esm_portal_nonce', 'nonce');
    $user_id = get_current_user_id();
    $current = $_POST['current_password'] ?? '';
    $new = $_POST['new_password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';

    $user = get_user_by('id', $user_id);
    if (!$user) wp_send_json_error('User not found');

    if (!wp_check_password($current, $user->user_pass, $user_id)) {
        wp_send_json_error('Current password is incorrect');
    }
    if (strlen($new) < 6) wp_send_json_error('New password must be at least 6 characters');
    if ($new !== $confirm) wp_send_json_error('Passwords do not match');

    wp_set_password($new, $user_id);
    wp_send_json_success(['message' => 'Password changed successfully. Please log in again.']);
}
