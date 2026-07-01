<?php
/**
 * ESM Frontend Portal — Standalone School Management Portal
 *
 * Provides a complete school management interface at /sms/ that is
 * completely separate from wp-admin. Has its own branded login page,
 * role-based sidebar navigation, user management, and portal views.
 *
 * wp-admin remains for plugin configuration only (Super Admin).
 *
 * Version: 2.0.0
 * Author: Valentine T Mabheka
 */
if (!defined('ABSPATH')) exit;

class ESM_Portal {

    /* ─── Role Configuration ───────────────────────────────────────── */

    private static $role_labels = [
        'esm_super_admin' => 'Super Admin',
        'esm_accountant'  => 'Accountant',
        'esm_bursar'      => 'Bursar',
        'esm_teacher'     => 'Teacher',
        'esm_parent'      => 'Parent',
        'esm_student'     => 'Student',
    ];

    private static $role_descriptions = [
        'esm_super_admin' => 'Directors & Principals — Full system access',
        'esm_accountant'  => 'Financial management — Fees, payments, reports',
        'esm_bursar'      => 'Student admissions & financial oversight',
        'esm_teacher'     => 'Academic — Attendance, exams, class management',
        'esm_parent'      => 'View child info — Fees, results, attendance',
        'esm_student'     => 'Personal portal — Results, timetable, attendance',
    ];

    private static $role_home = [
        'esm_super_admin' => 'dashboard',
        'esm_accountant'  => 'fees',
        'esm_bursar'      => 'dashboard',
        'esm_teacher'     => 'dashboard',
        'esm_parent'      => 'parent-portal',
        'esm_student'     => 'student-portal',
    ];

    private static $page_caps = [
        'dashboard'       => 'esm_view_dashboard',
        'students'        => 'esm_manage_students',
        'staff'           => 'esm_manage_staff',
        'fees'            => 'esm_manage_fees',
        'fee-levels'      => 'esm_manage_fees',
        'exams'           => 'esm_manage_exams',
        'hostel'          => 'esm_manage_hostel',
        'timetable'       => 'esm_manage_timetable',
        'communication'   => 'esm_manage_communication',
        'email'           => 'esm_manage_communication',
        'reports'         => 'esm_manage_reports',
        'sync'            => 'esm_manage_sync',
        'parent-portal'   => 'esm_view_parent_portal',
        'student-portal'  => 'esm_view_student_portal',
        'users'           => 'esm_manage_users',
        'change-password' => 'esm_view_dashboard',
    ];

    private static $nav = [
        'Main' => [
            ['dashboard', 'fa-th-large', 'Dashboard', 'esm_view_dashboard'],
        ],
        'People' => [
            ['students', 'fa-user-graduate', 'Students', 'esm_manage_students'],
            ['staff', 'fa-chalkboard-teacher', 'Staff', 'esm_manage_staff'],
        ],
        'Academic' => [
            ['exams', 'fa-file-alt', 'Exams & Results', 'esm_manage_exams'],
            ['timetable', 'fa-calendar-alt', 'Timetable', 'esm_manage_timetable'],
        ],
        'Finance' => [
            ['fees', 'fa-dollar-sign', 'Fee Management', 'esm_manage_fees'],
            ['fee-levels', 'fa-layer-group', 'Fee Levels', 'esm_manage_fees'],
        ],
        'Resources' => [
            ['hostel', 'fa-bed', 'Hostel', 'esm_manage_hostel'],
        ],
        'Communication' => [
            ['communication', 'fa-bullhorn', 'Communication', 'esm_manage_communication'],
            ['email', 'fa-envelope', 'Email Notifications', 'esm_manage_communication'],
        ],
        'Analytics' => [
            ['reports', 'fa-chart-bar', 'Reports', 'esm_manage_reports'],
        ],
        'Sync' => [
            ['sync', 'fa-sync-alt', 'Sync Center', 'esm_manage_sync'],
        ],
        'My Portal' => [
            ['parent-portal', 'fa-home', 'Parent Portal', 'esm_view_parent_portal'],
            ['student-portal', 'fa-home', 'Student Portal', 'esm_view_student_portal'],
        ],
        'System' => [
            ['users', 'fa-users-cog', 'User Management', 'esm_manage_users'],
            ['change-password', 'fa-key', 'Change Password', 'esm_view_dashboard'],
        ],
    ];

    private static $badge_colors = [
        'esm_super_admin' => '#ef4444',
        'esm_accountant'  => '#10b981',
        'esm_bursar'      => '#3b82f6',
        'esm_teacher'     => '#f59e0b',
        'esm_parent'      => '#c8a951',
        'esm_student'     => '#e85d26',
    ];

    /* ─── Bootstrap ────────────────────────────────────────────────── */

    public static function init() {
        // Rewrite rules must be registered on the 'init' hook so $wp_rewrite exists
        add_action('init', [__CLASS__, 'register_rewrite_rules']);

        add_filter('query_vars',            [__CLASS__, 'query_vars']);
        add_action('template_redirect',     [__CLASS__, 'handle_request'], 1);

        // Redirect ESM roles away from wp-admin
        add_filter('login_redirect',        [__CLASS__, 'login_redirect'], 10, 3);
        add_action('admin_init',            [__CLASS__, 'block_wp_admin']);

        // AJAX handlers
        add_action('wp_ajax_esm_portal_login',       [__CLASS__, 'ajax_login']);
        add_action('wp_ajax_nopriv_esm_portal_login', [__CLASS__, 'ajax_login']);
        add_action('wp_ajax_esm_portal_user_list',   [__CLASS__, 'ajax_user_list']);
        add_action('wp_ajax_esm_portal_user_add',    [__CLASS__, 'ajax_user_add']);
        add_action('wp_ajax_esm_portal_user_edit',   [__CLASS__, 'ajax_user_edit']);
        add_action('wp_ajax_esm_portal_user_delete', [__CLASS__, 'ajax_user_delete']);
        add_action('wp_ajax_esm_get_link_profiles',  [__CLASS__, 'ajax_get_link_profiles']);
        add_action('wp_ajax_esm_record_fee_payment', [__CLASS__, 'ajax_record_fee_payment']);
    }

    public static function register_rewrite_rules() {
        add_rewrite_rule('^sms/?$',                     'index.php?esm_portal=login',    'top');
        add_rewrite_rule('^sms/login/?$',               'index.php?esm_portal=login',    'top');
        add_rewrite_rule('^sms/([a-z0-9\-]+)/?$',       'index.php?esm_portal=$matches[1]', 'top');
    }

    public static function query_vars($vars) {
        $vars[] = 'esm_portal';
        return $vars;
    }

    /* ─── wp-admin Blocking ────────────────────────────────────────── */

    public static function login_redirect($redirect_to, $requested, $user) {
        if (is_wp_error($user) || !is_object($user)) return $redirect_to;
        $role = self::get_user_esm_role($user);
        if (!$role) return $redirect_to;
        $page = isset(self::$role_home[$role]) ? self::$role_home[$role] : 'dashboard';
        return home_url('/sms/' . $page . '/');
    }

    public static function block_wp_admin() {
        $user = wp_get_current_user();
        $role = self::get_user_esm_role($user);
        if (!$role) return;
        // Super admins and WP administrators may access wp-admin
        if ($role === 'esm_super_admin' || in_array('administrator', (array) $user->roles)) return;
        if (defined('DOING_AJAX') && DOING_AJAX) return;
        
        // Allow access to admin.php?page=esm-* if user has appropriate capability
        if (isset($_GET['page']) && strpos($_GET['page'], 'esm-') === 0) {
            $page = sanitize_text_field($_GET['page']);
            if ($page === 'esm-students' && (current_user_can('esm_manage_students') || current_user_can('esm_manage_staff'))) return;
            if ($page === 'esm-staff' && current_user_can('esm_manage_staff')) return;
            if ($page === 'esm-exams' && current_user_can('esm_manage_exams')) return;
            if ($page === 'esm-fees' && current_user_can('esm_manage_fees')) return;
            if ($page === 'esm-fee-levels' && current_user_can('esm_manage_fees')) return;
            if ($page === 'esm-timetable' && current_user_can('esm_manage_timetable')) return;
            if ($page === 'esm-communication' && current_user_can('esm_manage_communication')) return;
            if ($page === 'esm-reports' && current_user_can('esm_manage_reports')) return;
            if ($page === 'esm-sync' && current_user_can('esm_manage_sync')) return;
        }

        wp_redirect(home_url('/sms/'));
        exit;
    }

    /* ─── Helpers ──────────────────────────────────────────────────── */

    public static function get_user_esm_role($user = null) {
        if (!$user) $user = wp_get_current_user();
        $esm_roles = array_keys(self::$role_labels);
        foreach ($esm_roles as $r) {
            if (in_array($r, (array) $user->roles)) return $r;
        }
        if (in_array('administrator', (array) $user->roles)) return 'esm_super_admin';
        return '';
    }

    private static function verify_nonce() {
        check_ajax_referer('esm_portal_nonce', 'nonce');
    }

    private static function require_cap($cap) {
        if (!current_user_can($cap)) wp_send_json_error('Forbidden');
    }

    /* ─── Request Router ───────────────────────────────────────────── */

    public static function handle_request() {
        $page = get_query_var('esm_portal');
        if (!$page) return;

        // Login page — no auth needed
        if ($page === 'login') {
            self::render_login();
            exit;
        }

        // All other pages require auth
        if (!is_user_logged_in()) {
            wp_redirect(home_url('/sms/login/'));
            exit;
        }

        $user = wp_get_current_user();
        $role = self::get_user_esm_role($user);

        if (!$role) {
            wp_redirect(home_url('/sms/login/'));
            exit;
        }

        // Capability check
        $cap = isset(self::$page_caps[$page]) ? self::$page_caps[$page] : '';
        if ($cap && !user_can($user, $cap)) {
            self::render_forbidden($role);
            exit;
        }

        self::render_portal($page, $role, $user);
        exit;
    }

    /* ─── AJAX: Login ──────────────────────────────────────────────── */

    public static function ajax_login() {
        check_ajax_referer('esm_portal_login_nonce', 'nonce');
        $username = sanitize_text_field($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';

        if (empty($username) || empty($password)) {
            wp_send_json_error(['message' => 'Please enter both username and password.']);
        }

        $creds = [
            'user_login'    => $username,
            'user_password' => $password,
            'remember'      => !empty($_POST['remember']),
        ];

        // Prevent wp_signon from sending security headers that block AJAX
        add_filter('wp_redirect', '__return_empty_string');
        $user = wp_signon($creds, false);  // false = don't use secure cookie (works on HTTP too)
        remove_filter('wp_redirect', '__return_empty_string');

        if (is_wp_error($user)) {
            // Provide more specific error messages
            $error_codes = $user->get_error_codes();
            if (in_array('invalid_username', $error_codes)) {
                wp_send_json_error(['message' => 'Invalid username. Please check your credentials.']);
            } elseif (in_array('incorrect_password', $error_codes)) {
                wp_send_json_error(['message' => 'Incorrect password. Please try again.']);
            } elseif (in_array('spammed_account', $error_codes) || in_array('blocked_account', $error_codes)) {
                wp_send_json_error(['message' => 'Your account has been suspended. Contact the administrator.']);
            } else {
                wp_send_json_error(['message' => 'Login failed: ' . $user->get_error_message()]);
            }
        }

        $role = self::get_user_esm_role($user);
        if (!$role) {
            wp_send_json_error(['message' => 'You do not have a school management role. Contact the administrator to assign you an ESM role.']);
        }
        $page  = isset(self::$role_home[$role]) ? self::$role_home[$role] : 'dashboard';
        $label = isset(self::$role_labels[$role]) ? self::$role_labels[$role] : $role;
        wp_send_json_success(['redirect' => home_url('/sms/' . $page . '/'), 'role' => $label]);
    }

    /* ─── AJAX: User Management ────────────────────────────────────── */

    public static function ajax_user_list() {
        self::verify_nonce();
        self::require_cap('esm_manage_users');

        global $wpdb;
        $pfx = $wpdb->prefix;
        $esm_role_keys = array_keys(self::$role_labels);
        $users = get_users(['role__in' => array_merge($esm_role_keys, ['administrator'])]);
        $list = [];

        foreach ($users as $u) {
            $esm_role   = self::get_user_esm_role($u);
            $link_type  = '';
            $link_name  = '';

            $staff = $wpdb->get_row($wpdb->prepare("SELECT first_name, last_name FROM {$pfx}esm_staff WHERE user_id=%d", $u->ID));
            if ($staff) { $link_type = 'Staff'; $link_name = $staff->first_name . ' ' . $staff->last_name; }

            if (!$link_type) {
                $parent = $wpdb->get_row($wpdb->prepare("SELECT first_name, last_name FROM {$pfx}esm_parents WHERE user_id=%d", $u->ID));
                if ($parent) { $link_type = 'Parent'; $link_name = $parent->first_name . ' ' . $parent->last_name; }
            }
            if (!$link_type) {
                $student = $wpdb->get_row($wpdb->prepare("SELECT first_name, last_name FROM {$pfx}esm_students WHERE user_id=%d", $u->ID));
                if ($student) { $link_type = 'Student'; $link_name = $student->first_name . ' ' . $student->last_name; }
            }

            $list[] = [
                'id'         => $u->ID,
                'username'   => $u->user_login,
                'email'      => $u->user_email,
                'role'       => $esm_role,
                'role_label' => isset(self::$role_labels[$esm_role]) ? self::$role_labels[$esm_role] : $esm_role,
                'active'     => ($u->user_status == 0),
                'last_login' => get_user_meta($u->ID, 'last_login', true),
                'link_type'  => $link_type,
                'link_name'  => $link_name,
            ];
        }
        wp_send_json_success($list);
    }

    public static function ajax_user_add() {
        self::verify_nonce();
        self::require_cap('esm_manage_users');

        global $wpdb;
        $username  = sanitize_text_field($_POST['username'] ?? '');
        $password  = $_POST['password'] ?? '';
        $role      = sanitize_text_field($_POST['role'] ?? '');
        $email     = sanitize_email($_POST['email'] ?? '');
        $link_type = sanitize_text_field($_POST['link_type'] ?? 'none');
        $link_id   = intval($_POST['link_id'] ?? 0);

        if (empty($username) || empty($password) || empty($role)) {
            wp_send_json_error('Username, password, and role are required.');
        }
        if (username_exists($username)) {
            wp_send_json_error('Username already exists.');
        }
        if (!isset(self::$role_labels[$role])) {
            wp_send_json_error('Invalid role.');
        }

        $user_id = wp_create_user($username, $password, $email);
        if (is_wp_error($user_id)) {
            wp_send_json_error($user_id->get_error_message());
        }

        $u = get_user_by('id', $user_id);
        $u->set_role($role);

        // Link profile
        $pfx = $wpdb->prefix;
        if ($link_type === 'staff' && $link_id) {
            $wpdb->update($pfx . 'esm_staff', ['user_id' => $user_id], ['id' => $link_id]);
        } elseif ($link_type === 'parent' && $link_id) {
            $wpdb->update($pfx . 'esm_parents', ['user_id' => $user_id], ['id' => $link_id]);
        } elseif ($link_type === 'student' && $link_id) {
            $wpdb->update($pfx . 'esm_students', ['user_id' => $user_id], ['id' => $link_id]);
        }

        wp_send_json_success(['id' => $user_id, 'message' => "User '$username' created as " . self::$role_labels[$role]]);
    }

    public static function ajax_user_edit() {
        self::verify_nonce();
        self::require_cap('esm_manage_users');

        $user_id      = intval($_POST['user_id'] ?? 0);
        $role         = sanitize_text_field($_POST['role'] ?? '');
        $active       = !empty($_POST['active']);
        $new_password = $_POST['new_password'] ?? '';

        $u = get_user_by('id', $user_id);
        if (!$u) wp_send_json_error('User not found.');
        if ($u->ID === get_current_user_id()) wp_send_json_error('Cannot edit your own account this way.');

        if (!empty($role) && isset(self::$role_labels[$role])) {
            $u->set_role($role);
        }
        if (!$active) {
            foreach (array_keys(self::$role_labels) as $r) {
                $u->remove_role($r);
            }
        }
        if (!empty($new_password)) {
            wp_set_password($new_password, $user_id);
        }

        wp_send_json_success(['message' => 'User updated.']);
    }

    public static function ajax_user_delete() {
        self::verify_nonce();
        self::require_cap('esm_manage_users');

        $user_id = intval($_POST['user_id'] ?? 0);
        if ($user_id === get_current_user_id()) wp_send_json_error('Cannot delete your own account.');

        require_once ABSPATH . 'wp-admin/includes/user.php';
        wp_delete_user($user_id);
        wp_send_json_success(['message' => 'User deleted.']);
    }

    public static function ajax_get_link_profiles() {
        // Consolidated nonce check — accept either portal or admin nonce
        $nonce_ok = check_ajax_referer('esm_portal_nonce', 'nonce', false) || check_ajax_referer('esm_nonce', 'nonce', false);
        if (!$nonce_ok) wp_send_json_error('Security check failed');
        if (!current_user_can('esm_manage_users')) wp_send_json_error('Forbidden');

        global $wpdb;
        $pfx = $wpdb->prefix;
        $type = sanitize_text_field($_GET['type'] ?? $_POST['type'] ?? '');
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

    /* ─── AJAX: Record Fee Payment ─────────────────────────────────── */

    public static function ajax_record_fee_payment() {
        $nonce_ok = check_ajax_referer('esm_portal_nonce', 'nonce', false) || check_ajax_referer('esm_nonce', 'nonce', false);
        if (!$nonce_ok) wp_send_json_error(['message' => 'Security check failed']);

        // Only roles that can manage fees
        if (!current_user_can('esm_manage_fees')) wp_send_json_error(['message' => 'You do not have permission to record payments.']);

        global $wpdb;
        $pfx = $wpdb->prefix;

        $student_id   = intval($_POST['student_id'] ?? 0);
        $amount       = floatval($_POST['amount'] ?? 0);
        $payment_date = sanitize_text_field($_POST['payment_date'] ?? date('Y-m-d'));
        $payment_method = sanitize_text_field($_POST['payment_method'] ?? 'Cash');
        $term_id      = intval($_POST['term_id'] ?? 0) ?: null;
        $description  = sanitize_text_field($_POST['description'] ?? '');
        $received_by  = get_current_user_id();

        if (!$student_id || $amount <= 0) {
            wp_send_json_error(['message' => 'Please select a student and enter a valid amount.']);
        }

        // Verify student exists
        $student = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$pfx}esm_students WHERE id=%d AND status='Active'", $student_id));
        if (!$student) {
            wp_send_json_error(['message' => 'Student not found or inactive.']);
        }

        // Generate receipt number
        $last_receipt = $wpdb->get_var("SELECT receipt_number FROM {$pfx}esm_fee_payments ORDER BY id DESC LIMIT 1");
        $num = 1;
        if ($last_receipt && preg_match('/(\d+)$/', $last_receipt, $m)) {
            $num = intval($m[1]) + 1;
        }
        $today = date('Ym');
        $receipt_number = 'REC' . $today . str_pad($num, 4, '0', STR_PAD_LEFT);

        $inserted = $wpdb->insert("{$pfx}esm_fee_payments", [
            'student_id'      => $student_id,
            'receipt_number'  => $receipt_number,
            'amount'          => $amount,
            'payment_date'    => $payment_date,
            'payment_method'  => $payment_method,
            'term_id'         => $term_id,
            'description'     => $description,
            'received_by'     => $received_by,
            'created_at'      => current_time('mysql'),
        ]);

        if ($inserted) {
            // Also log to sync table
            $wpdb->insert("{$pfx}esm_sync_log", [
                'entity_type'   => 'FeePayment',
                'entity_id'     => $wpdb->insert_id,
                'action'        => 'CREATE',
                'sync_status'   => 'pending',
                'data_snapshot' => json_encode(['receipt' => $receipt_number, 'amount' => $amount, 'student_id' => $student_id]),
                'created_at'    => current_time('mysql'),
            ]);
            wp_send_json_success([
                'message'  => 'Payment recorded successfully! Receipt: ' . $receipt_number,
                'receipt'  => $receipt_number,
                'amount'   => $amount,
            ]);
        } else {
            wp_send_json_error(['message' => 'Failed to record payment. Database error.']);
        }
    }

    /* ─── Render: Login Page ────────────────────────────────────────── */

    public static function render_login() {
        $theme      = ESM_Helpers::get_theme();
        $school     = $theme['school_name'] ?? 'Excel Group of Schools';
        $motto      = $theme['school_motto'] ?? 'Excellence in Education';
        $primary    = $theme['primary_color'] ?? '#1a5632';
        $dark       = $theme['primary_dark'] ?? '#0e3a20';
        $secondary  = $theme['secondary_color'] ?? '#c8a951';
        $nonce      = wp_create_nonce('esm_portal_login_nonce');
        $ajax_url   = admin_url('admin-ajax.php');
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Login | <?php echo esc_html($school); ?></title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<style>
*{margin:0;padding:0;box-sizing:border-box}
body{font-family:'Segoe UI',Tahoma,Geneva,Verdana,sans-serif;background:linear-gradient(135deg,<?php echo esc_attr($dark); ?> 0%,<?php echo esc_attr($primary); ?> 50%,#2d8a54 100%);min-height:100vh;display:flex;align-items:center;justify-content:center;padding:20px}
.lc{width:100%;max-width:440px}
.lcard{background:#fff;border-radius:16px;overflow:hidden;box-shadow:0 20px 60px rgba(0,0,0,.3)}
.lhead{text-align:center;padding:40px 32px;background:linear-gradient(135deg,<?php echo esc_attr($dark); ?>,<?php echo esc_attr($primary); ?>);color:#fff}
.lhead .logo{width:72px;height:72px;background:<?php echo esc_attr($secondary); ?>;border-radius:50%;margin:0 auto 16px;display:flex;align-items:center;justify-content:center;font-size:28px;font-weight:700;color:<?php echo esc_attr($dark); ?>}
.lhead h1{font-size:20px;font-weight:700;letter-spacing:.5px}
.lhead p{font-size:12px;opacity:.7;margin-top:4px}
.lbody{padding:32px}
.lbody h2{text-align:center;font-size:17px;margin-bottom:24px;color:#1a1a2e}
.fg{margin-bottom:18px}
.fg label{display:block;font-size:13px;font-weight:600;margin-bottom:6px;color:#1a1a2e}
.fg input{width:100%;padding:12px 14px;border:1px solid #e5e7eb;border-radius:10px;font-size:14px;transition:border-color .2s,box-shadow .2s}
.fg input:focus{outline:none;border-color:<?php echo esc_attr($primary); ?>;box-shadow:0 0 0 3px rgba(26,86,50,.1)}
.fchk{display:flex;align-items:center;gap:8px;margin-bottom:18px;font-size:13px;color:#6b7280}
.fchk input{width:16px;height:16px;accent-color:<?php echo esc_attr($primary); ?>}
.lbtn{width:100%;padding:13px;background:<?php echo esc_attr($primary); ?>;color:#fff;border:none;border-radius:10px;font-size:14px;font-weight:600;cursor:pointer;transition:background .2s;display:flex;align-items:center;justify-content:center;gap:8px}
.lbtn:hover{background:<?php echo esc_attr($dark); ?>}
.lbtn:disabled{opacity:.7;cursor:not-allowed}
.lerr{background:#fee2e2;color:#991b1b;padding:10px 16px;border-radius:8px;margin-bottom:16px;font-size:13px;border-left:4px solid #ef4444;display:none}
.lfoot{text-align:center;margin-top:24px;padding-top:16px;border-top:1px solid #e5e7eb}
.rb{display:flex;flex-wrap:wrap;justify-content:center;gap:6px;margin-top:10px}
.rb span{padding:2px 8px;border-radius:8px;font-size:10px;font-weight:600;color:#fff}
.ver{font-size:10px;color:#9ca3af;margin-top:8px}
.spin{display:none;width:18px;height:18px;border:2px solid #fff;border-top-color:transparent;border-radius:50%;animation:sp .6s linear infinite}
@keyframes sp{to{transform:rotate(360deg)}}
</style>
</head>
<body>
<div class="lc">
  <div class="lcard">
    <div class="lhead">
      <div class="logo">E</div>
      <h1><?php echo esc_html($school); ?></h1>
      <p><?php echo esc_html($motto); ?></p>
    </div>
    <div class="lbody">
      <h2>School Management System</h2>
      <div class="lerr" id="lerr"></div>
      <form id="lform" onsubmit="return doLogin(event)">
        <div class="fg"><label for="uname">Username</label><input type="text" id="uname" placeholder="Enter username" required autofocus></div>
        <div class="fg"><label for="upw">Password</label><input type="password" id="upw" placeholder="Enter password" required></div>
        <div class="fchk"><input type="checkbox" id="urem"><label for="urem">Remember me</label></div>
        <button type="submit" class="lbtn" id="lbtn"><i class="fas fa-sign-in-alt"></i> Sign In<div class="spin" id="lspin"></div></button>
      </form>
      <div class="lfoot">
        <p style="font-size:11px;color:#9ca3af">Default: <strong>admin</strong> / <strong>admin123</strong></p>
        <div class="rb">
          <span style="background:#ef4444">Super Admin</span>
          <span style="background:#10b981">Accountant</span>
          <span style="background:#3b82f6">Bursar</span>
          <span style="background:#f59e0b">Teacher</span>
          <span style="background:#c8a951">Parent</span>
          <span style="background:#e85d26">Student</span>
        </div>
        <p class="ver">v2.0.0 — Developed by Valentine T Mabheka</p>
      </div>
    </div>
  </div>
</div>
<script>
function doLogin(e){
  e.preventDefault();
  var btn=document.getElementById('lbtn'),spin=document.getElementById('lspin'),err=document.getElementById('lerr');
  btn.disabled=true;spin.style.display='inline-block';err.style.display='none';
  var fd=new FormData();
  fd.append('action','esm_portal_login');
  fd.append('nonce','<?php echo esc_js($nonce); ?>');
  fd.append('username',document.getElementById('uname').value);
  fd.append('password',document.getElementById('upw').value);
  fd.append('remember',document.getElementById('urem').checked?'1':'0');
  fetch('<?php echo esc_url($ajax_url); ?>',{method:'POST',body:fd,credentials:'same-origin'})
  .then(function(r){return r.json()})
  .then(function(d){
    if(d.success){window.location.href=d.data.redirect;}
    else{err.textContent=d.data.message||'Login failed.';err.style.display='block';btn.disabled=false;spin.style.display='none';}
  })
  .catch(function(){err.textContent='Network error. Please try again.';err.style.display='block';btn.disabled=false;spin.style.display='none';});
  return false;
}
</script>
</body></html>
<?php
    }

    /* ─── Render: Access Denied ─────────────────────────────────────── */

    public static function render_forbidden($role) {
        $home = isset(self::$role_home[$role]) ? self::$role_home[$role] : 'dashboard';
?><!DOCTYPE html><html><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Access Denied | Excel Schools</title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<style>body{font-family:'Segoe UI',sans-serif;background:#f0f2f5;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:20px}
.c{background:#fff;border-radius:16px;padding:48px 32px;text-align:center;max-width:420px;box-shadow:0 4px 24px rgba(0,0,0,.08)}
.c i{font-size:48px;color:#ef4444;margin-bottom:16px}.c h2{font-size:20px;margin-bottom:8px}.c p{color:#6b7280;font-size:14px;margin-bottom:20px}
.btn{display:inline-flex;align-items:center;gap:8px;padding:10px 24px;background:#1a5632;color:#fff;border:none;border-radius:8px;font-size:14px;font-weight:500;cursor:pointer;text-decoration:none}
</style></head><body><div class="c">
<i class="fas fa-lock"></i><h2>Access Denied</h2>
<p>You don't have permission to view this page.</p>
<a href="<?php echo esc_url(home_url('/sms/' . $home . '/')); ?>" class="btn"><i class="fas fa-home"></i> Go to My Portal</a>
</div></body></html>
<?php
    }

    /* ─── Render: Portal Shell ──────────────────────────────────────── */

    public static function render_portal($page, $role, $user) {
        $theme       = ESM_Helpers::get_theme();
        $school      = $theme['school_name'] ?? 'Excel Group of Schools';
        $motto       = $theme['school_motto'] ?? 'Excellence in Education';
        $primary     = $theme['primary_color'] ?? '#1a5632';
        $dark        = $theme['primary_dark'] ?? '#0e3a20';
        $light       = $theme['primary_light'] ?? '#2d8a54';
        $secondary   = $theme['secondary_color'] ?? '#c8a951';
        $accent      = $theme['accent_color'] ?? '#e85d26';
        $role_label  = isset(self::$role_labels[$role]) ? self::$role_labels[$role] : $role;
        $badge_color = isset(self::$badge_colors[$role]) ? self::$badge_colors[$role] : '#6b7280';
        $home        = isset(self::$role_home[$role]) ? self::$role_home[$role] : 'dashboard';
        $nonce       = wp_create_nonce('esm_portal_nonce');
        $ajax_url    = admin_url('admin-ajax.php');
        $logout_url  = wp_logout_url(home_url('/sms/login/'));
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?php echo esc_html(ucfirst(str_replace('-',' ',$page))); ?> | <?php echo esc_html($school); ?></title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<style>
:root{--primary:<?php echo esc_attr($primary); ?>;--primary-dark:<?php echo esc_attr($dark); ?>;--primary-light:<?php echo esc_attr($light); ?>;--secondary:<?php echo esc_attr($secondary); ?>;--accent:<?php echo esc_attr($accent); ?>;--bg:#f0f2f5;--card:#fff;--text:#1a1a2e;--text-light:#6b7280;--border:#e5e7eb;--success:#10b981;--danger:#ef4444;--warning:#f59e0b;--info:#3b82f6;--sw:260px;--hh:60px}
*{margin:0;padding:0;box-sizing:border-box}body{font-family:'Segoe UI',Tahoma,Geneva,Verdana,sans-serif;background:var(--bg);color:var(--text);min-height:100vh}

/* Sidebar */
.sb{position:fixed;left:0;top:0;width:var(--sw);height:100vh;background:linear-gradient(180deg,var(--primary-dark),var(--primary));color:#fff;overflow-y:auto;z-index:1000;transition:transform .3s}
.sb-h{padding:20px;text-align:center;border-bottom:1px solid rgba(255,255,255,.1)}
.sb-h .lg{width:52px;height:52px;background:var(--secondary);border-radius:50%;margin:0 auto 10px;display:flex;align-items:center;justify-content:center;font-size:20px;font-weight:700;color:var(--primary-dark)}
.sb-h h2{font-size:14px;font-weight:700;letter-spacing:.5px}.sb-h p{font-size:10px;opacity:.7;margin-top:2px}
.ns{padding:10px 20px 4px;font-size:10px;text-transform:uppercase;letter-spacing:1.5px;opacity:.5;font-weight:600}
.ni{display:flex;align-items:center;padding:9px 20px;color:rgba(255,255,255,.8);text-decoration:none;font-size:13px;border-left:3px solid transparent;transition:all .2s}
.ni:hover{background:rgba(255,255,255,.1);color:#fff;border-left-color:var(--secondary)}
.ni.act{background:rgba(255,255,255,.15);color:#fff;border-left-color:var(--secondary);font-weight:600}
.ni i{width:20px;margin-right:12px;font-size:14px;text-align:center}

/* Header */
.hd{position:fixed;top:0;left:var(--sw);right:0;height:var(--hh);background:var(--card);border-bottom:1px solid var(--border);display:flex;align-items:center;justify-content:space-between;padding:0 24px;z-index:999}
.hd-l{display:flex;align-items:center;gap:12px}
.mt{display:none;background:none;border:none;font-size:20px;color:var(--text);cursor:pointer}
.hd-r{display:flex;align-items:center;gap:16px}
.ub{padding:4px 14px;border-radius:12px;font-size:11px;font-weight:600;color:#fff;background:<?php echo esc_attr($badge_color); ?>}
.hu{display:flex;align-items:center;gap:10px;cursor:pointer;position:relative}
.hu .av{width:36px;height:36px;background:var(--primary);color:#fff;border-radius:50%;display:flex;align-items:center;justify-content:center;font-weight:600;font-size:14px}
.hu .ui{font-size:13px}.hu .ui .nm{font-weight:600}.hu .ui .rl{color:var(--text-light);font-size:11px}
.dd{position:absolute;top:100%;right:0;background:var(--card);border:1px solid var(--border);border-radius:8px;min-width:200px;box-shadow:0 10px 25px rgba(0,0,0,.1);display:none;overflow:hidden;z-index:100}
.dd.show{display:block}
.dd a{display:flex;align-items:center;gap:10px;padding:10px 16px;color:var(--text);text-decoration:none;font-size:13px;transition:background .2s}
.dd a:hover{background:var(--bg)}.dd a.dg{color:var(--danger)}

/* Main */
.mn{margin-left:var(--sw);margin-top:var(--hh);padding:24px;min-height:calc(100vh - var(--hh))}

/* Shared content styles */
.ph{display:flex;justify-content:space-between;align-items:center;margin-bottom:24px}
.ph h1{font-size:22px;font-weight:700}.ph p{color:var(--text-light);font-size:13px;margin-top:4px}.ph .ac{display:flex;gap:8px}
.btn{display:inline-flex;align-items:center;gap:6px;padding:8px 16px;border:none;border-radius:8px;font-size:13px;font-weight:500;cursor:pointer;text-decoration:none;transition:all .2s;white-space:nowrap}
.btn-p{background:var(--primary);color:#fff}.btn-p:hover{background:var(--primary-light)}
.btn-s{background:var(--bg);color:var(--text);border:1px solid var(--border)}
.btn-d{background:var(--danger);color:#fff}.btn-w{background:var(--warning);color:#fff}
.btn-sm{padding:5px 10px;font-size:12px}
.cd{background:var(--card);border-radius:12px;border:1px solid var(--border);overflow:hidden;margin-bottom:20px}
.cd-h{padding:16px 20px;border-bottom:1px solid var(--border);display:flex;justify-content:space-between;align-items:center}
.cd-h h3{font-size:15px;font-weight:600;margin:0}.cd-b{padding:20px}
.sg{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:16px;margin-bottom:24px}
.sc{background:var(--card);border-radius:12px;padding:20px;border:1px solid var(--border);display:flex;align-items:center;gap:16px}
.sc .ic{width:48px;height:48px;border-radius:12px;display:flex;align-items:center;justify-content:center;font-size:20px}
.sc .ic.gn{background:#d1fae5;color:#065f46}.sc .ic.bl{background:#dbeafe;color:#1e40af}
.sc .ic.yl{background:#fef3c7;color:#92400e}.sc .ic.rd{background:#fee2e2;color:#991b1b}
.sc .ic.pr{background:#ede9fe;color:#5b21b6}.sc .ic.or{background:#ffedd5;color:#9a3412}
.sc .inf h3{font-size:24px;font-weight:700}.sc .inf p{font-size:12px;color:var(--text-light)}
table.et{width:100%;border-collapse:collapse;font-size:13px}
table.et th{background:var(--bg);padding:12px 16px;text-align:left;font-weight:600;color:var(--text-light);font-size:12px;text-transform:uppercase;letter-spacing:.5px}
table.et td{padding:12px 16px;border-bottom:1px solid var(--border)}table.et tr:hover td{background:#f9fafb}
.bdg{display:inline-block;padding:3px 10px;border-radius:12px;font-size:11px;font-weight:600}
.bdg-s{background:#d1fae5;color:#065f46}.bdg-d{background:#fee2e2;color:#991b1b}
.bdg-w{background:#fef3c7;color:#92400e}.bdg-i{background:#dbeafe;color:#1e40af}
.g2{display:grid;grid-template-columns:1fr 1fr;gap:20px}
.fg{margin-bottom:16px}.fg label{display:block;font-size:13px;font-weight:600;margin-bottom:6px}
.fg input,.fg select,.fg textarea{width:100%;padding:10px 14px;border:1px solid var(--border);border-radius:8px;font-size:13px}
.fg input:focus,.fg select:focus{outline:none;border-color:var(--primary);box-shadow:0 0 0 3px rgba(26,86,50,.1)}
.fgr{display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:16px}
/* Modal */
.mo{display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:2000;align-items:center;justify-content:center}
.mo.show{display:flex}
.mo-c{background:#fff;border-radius:12px;width:100%;max-width:540px;margin:20px;max-height:90vh;overflow-y:auto}
.mo-h{padding:20px 24px;border-bottom:1px solid var(--border);display:flex;justify-content:space-between;align-items:center}
.mo-h h3{margin:0}.mo-x{background:none;border:none;font-size:18px;cursor:pointer;color:var(--text-light)}
.mo-b{padding:20px 24px}

@media(max-width:1024px){.sb{transform:translateX(-100%)}.sb.open{transform:translateX(0)}.hd{left:0}.mn{margin-left:0}.mt{display:block}}
@media(max-width:768px){.sg{grid-template-columns:1fr 1fr}.g2{grid-template-columns:1fr}.fgr{grid-template-columns:1fr}}
</style>
</head>
<body>

<!-- Sidebar -->
<aside class="sb" id="sb">
  <div class="sb-h">
    <div class="lg">E</div>
    <h2><?php echo esc_html($school); ?></h2>
    <p><?php echo esc_html($motto); ?></p>
  </div>
  <nav>
<?php foreach (self::$nav as $section => $items):
    $visible = false;
    foreach ($items as $it) { if (user_can($user, $it[3])) { $visible = true; break; } }
    if (!$visible) continue;
    if ($section === 'My Portal' && !in_array($role, ['esm_parent','esm_student','esm_super_admin'])) continue;
    if ($section === 'System' && $role !== 'esm_super_admin') { 
        // Only show System section if user can see items in it (e.g. change-password)
        $has_visible = false;
        foreach ($items as $it) { if (user_can($user, $it[3]) && $it[0] === 'change-password') { $has_visible = true; break; } }
        if (!$has_visible) continue;
    }
?>
    <div class="ns"><?php echo esc_html($section); ?></div>
<?php foreach ($items as $it):
    if (!user_can($user, $it[3])) continue;
    if ($section === 'My Portal') {
        if ($it[0] === 'parent-portal' && !in_array($role, ['esm_parent','esm_super_admin'])) continue;
        if ($it[0] === 'student-portal' && !in_array($role, ['esm_student','esm_super_admin'])) continue;
    }
?>
    <a href="<?php echo esc_url(home_url('/sms/'.$it[0].'/')); ?>" class="ni<?php echo $page===$it[0]?' act':''; ?>"><i class="fas <?php echo esc_attr($it[1]); ?>"></i> <?php echo esc_html($it[2]); ?></a>
<?php endforeach; endforeach; ?>
  </nav>
</aside>

<!-- Header -->
<header class="hd">
  <div class="hd-l">
    <button class="mt" onclick="document.getElementById('sb').classList.toggle('open')"><i class="fas fa-bars"></i></button>
    <span class="ub"><?php echo esc_html($role_label); ?></span>
  </div>
  <div class="hd-r">
    <div style="position:relative">
      <div class="hu" onclick="document.getElementById('dd').classList.toggle('show')">
        <div class="av"><?php echo esc_html(substr($user->display_name,0,1)); ?></div>
        <div class="ui"><div class="nm"><?php echo esc_html($user->display_name); ?></div><div class="rl"><?php echo esc_html($role_label); ?></div></div>
        <i class="fas fa-chevron-down" style="font-size:11px;color:var(--text-light)"></i>
      </div>
      <div class="dd" id="dd">
        <a href="<?php echo esc_url(home_url('/sms/'.$home.'/')); ?>"><i class="fas fa-home"></i> My Portal</a>
        <?php if (in_array($role, ['esm_super_admin']) || in_array('administrator', (array) $user->roles)): ?>
        <a href="<?php echo esc_url(admin_url('admin.php?page=excel-schools')); ?>"><i class="fas fa-cog"></i> Plugin Settings (wp-admin)</a>
        <?php endif; ?>
        <a href="<?php echo esc_url($logout_url); ?>" class="dg"><i class="fas fa-sign-out-alt"></i> Logout</a>
      </div>
    </div>
  </div>
</header>

<!-- Main -->
<main class="mn">
<?php self::render_page_content($page, $role, $user, $theme); ?>
</main>

<script>
document.addEventListener('click',function(e){if(!e.target.closest('.hu'))document.getElementById('dd').classList.remove('show');});
document.addEventListener('click',function(e){var s=document.getElementById('sb');if(s.classList.contains('open')&&!e.target.closest('.sb')&&!e.target.closest('.mt'))s.classList.remove('open');});
var ESM={ajax:'<?php echo esc_url($ajax_url); ?>',nonce:'<?php echo esc_js($nonce); ?>',page:'<?php echo esc_js($page); ?>',role:'<?php echo esc_js($role); ?>'};
</script>
<script src="<?php echo esc_url(ESM_PLUGIN_URL.'assets/js/portal.js'); ?>"></script>
</body></html>
<?php
    }

    /* ─── Render: Page Content ──────────────────────────────────────── */

    public static function render_page_content($page, $role, $user, $theme) {
        global $wpdb;
        $pfx = $wpdb->prefix;

        switch ($page) {

            case 'dashboard':
                include ESM_PLUGIN_DIR . 'templates/portal/dashboard.php';
                break;

            case 'users':
                include ESM_PLUGIN_DIR . 'templates/portal/users.php';
                break;

            case 'change-password':
                include ESM_PLUGIN_DIR . 'templates/portal/change-password.php';
                break;

            case 'email':
                include ESM_PLUGIN_DIR . 'templates/portal/email.php';
                break;

            case 'sync':
                include ESM_PLUGIN_DIR . 'templates/portal/sync.php';
                break;

            case 'parent-portal':
                $parent = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$pfx}esm_parents WHERE user_id=%d", $user->ID));
                $children_data = [];
                if ($parent) {
                    $children = $wpdb->get_results($wpdb->prepare(
                        "SELECT s.*, c.name as class_name, c.level as class_level FROM {$pfx}esm_students s " .
                        "LEFT JOIN {$pfx}esm_student_parent sp ON s.id=sp.student_id " .
                        "LEFT JOIN {$pfx}esm_classes c ON s.class_id=c.id " .
                        "WHERE sp.parent_id=%d AND s.status='Active' ORDER BY s.last_name", $parent->id));
                    foreach ($children as $child) {
                        $fl_name = ESM_Helpers::get_fee_level_name($child->class_level ?? '');
                        $total_due = 0;
                        if ($fl_name) { $fl = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$pfx}esm_fee_levels WHERE name=%s", $fl_name)); if ($fl) $total_due = floatval($fl->total); }
                        $multiplier = ESM_Helpers::effective_fee_multiplier($child);
                        $net_due = $total_due * $multiplier;
                        $total_paid = floatval($wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(amount),0) FROM {$pfx}esm_fee_payments WHERE student_id=%d", $child->id)));
                        $children_data[] = [
                            'student' => $child, 'total_due' => $total_due, 'net_due' => $net_due,
                            'total_paid' => $total_paid, 'balance' => $net_due - $total_paid, 'classification' => $child->fee_classification,
                            'attendances' => $wpdb->get_results($wpdb->prepare("SELECT * FROM {$pfx}esm_attendance WHERE student_id=%d ORDER BY date DESC LIMIT 30", $child->id)),
                            'results' => $wpdb->get_results($wpdb->prepare("SELECT er.*, sub.name as subject_name FROM {$pfx}esm_exam_results er LEFT JOIN {$pfx}esm_subjects sub ON er.subject_id=sub.id WHERE er.student_id=%d", $child->id)),
                            'payments' => $wpdb->get_results($wpdb->prepare("SELECT * FROM {$pfx}esm_fee_payments WHERE student_id=%d ORDER BY payment_date DESC LIMIT 10", $child->id)),
                        ];
                    }
                }
                $notices = $wpdb->get_results("SELECT * FROM {$pfx}esm_notices WHERE is_active=1 AND (target_audience='All' OR target_audience='Parents') ORDER BY date_posted DESC LIMIT 10");
                include ESM_PLUGIN_DIR . 'templates/portal/parent-portal.php';
                break;

            case 'student-portal':
                $student = $wpdb->get_row($wpdb->prepare("SELECT s.*, c.name as class_name, c.level as class_level FROM {$pfx}esm_students s LEFT JOIN {$pfx}esm_classes c ON s.class_id=c.id WHERE s.user_id=%d AND s.status='Active'", $user->ID));
                $data = null;
                if ($student) {
                    $fl_name = ESM_Helpers::get_fee_level_name($student->class_level ?? '');
                    $total_due = 0;
                    if ($fl_name) { $fl = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$pfx}esm_fee_levels WHERE name=%s", $fl_name)); if ($fl) $total_due = floatval($fl->total); }
                    $multiplier = ESM_Helpers::effective_fee_multiplier($student);
                    $net_due = $total_due * $multiplier;
                    $total_paid = floatval($wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(amount),0) FROM {$pfx}esm_fee_payments WHERE student_id=%d", $student->id)));
                    $data = [
                        'student' => $student, 'total_due' => $total_due, 'net_due' => $net_due,
                        'total_paid' => $total_paid, 'balance' => $net_due - $total_paid, 'classification' => $student->fee_classification,
                        'results' => $wpdb->get_results($wpdb->prepare("SELECT er.*, sub.name as subject_name FROM {$pfx}esm_exam_results er LEFT JOIN {$pfx}esm_subjects sub ON er.subject_id=sub.id WHERE er.student_id=%d ORDER BY er.id DESC", $student->id)),
                        'payments' => $wpdb->get_results($wpdb->prepare("SELECT * FROM {$pfx}esm_fee_payments WHERE student_id=%d ORDER BY payment_date DESC LIMIT 10", $student->id)),
                        'notices' => $wpdb->get_results("SELECT * FROM {$pfx}esm_notices WHERE is_active=1 AND (target_audience='All' OR target_audience='Students') ORDER BY date_posted DESC LIMIT 10"),
                        'timetable' => $student->class_id ? $wpdb->get_results($wpdb->prepare("SELECT ts.*, sub.name as subject_name FROM {$pfx}esm_timetable_slots ts LEFT JOIN {$pfx}esm_subjects sub ON ts.subject_id=sub.id WHERE ts.class_id=%d ORDER BY ts.day_of_week, ts.period", $student->class_id)) : [],
                    ];
                }
                include ESM_PLUGIN_DIR . 'templates/portal/student-portal.php';
                break;

            case 'students':
                echo '<div class="wrap esm-admin-wrap">';
                if (function_exists('esm_page_students')) esm_page_students();
                echo '</div>';
                break;

            case 'staff':
                echo '<div class="wrap esm-admin-wrap">';
                if (function_exists('esm_page_staff')) esm_page_staff();
                echo '</div>';
                break;

            case 'fees':
                echo '<div class="wrap esm-admin-wrap">';
                if (function_exists('esm_page_fees')) esm_page_fees();
                echo '</div>';
                break;

            case 'fee-levels':
                echo '<div class="wrap esm-admin-wrap">';
                if (function_exists('esm_page_fee_levels')) esm_page_fee_levels();
                echo '</div>';
                break;

            case 'exams':
                echo '<div class="wrap esm-admin-wrap">';
                if (function_exists('esm_page_exams')) esm_page_exams();
                echo '</div>';
                break;

            case 'hostel':
                echo '<div class="wrap esm-admin-wrap">';
                if (function_exists('esm_page_hostel')) esm_page_hostel();
                echo '</div>';
                break;

            case 'timetable':
                echo '<div class="wrap esm-admin-wrap">';
                if (function_exists('esm_page_timetable')) esm_page_timetable();
                echo '</div>';
                break;

            case 'communication':
                echo '<div class="wrap esm-admin-wrap">';
                if (function_exists('esm_page_communication')) esm_page_communication();
                echo '</div>';
                break;

            case 'reports':
                echo '<div class="wrap esm-admin-wrap">';
                if (function_exists('esm_page_reports')) esm_page_reports();
                echo '</div>';
                break;

            default:
                echo '<div class="cd"><div class="cd-b" style="text-align:center;padding:60px"><i class="fas fa-exclamation-circle" style="font-size:48px;color:var(--text-light);margin-bottom:16px"></i><h3>Page Not Found</h3><p>The requested page could not be loaded.</p></div></div>';
                break;
        }
        }
    }
}
