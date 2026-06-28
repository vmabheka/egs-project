<?php
/**
 * ESM Shortcodes - Front-end embeddable views
 * Author: Valentine T Mabheka | Version: 2.0.0
 */
if (!defined('ABSPATH')) exit;

class ESM_Shortcodes {

    /**
     * Get the ESM role label for the current user
     */
    private static function get_user_role_label() {
        $user = wp_get_current_user();
        $role_map = [
            'esm_super_admin' => 'Super Admin',
            'esm_accountant' => 'Accountant',
            'esm_bursar' => 'Bursar',
            'esm_teacher' => 'Teacher',
            'esm_parent' => 'Parent',
            'esm_student' => 'Student',
        ];
        foreach ($role_map as $role => $label) {
            if (in_array($role, (array) $user->roles)) return $label;
        }
        if (in_array('administrator', (array) $user->roles)) return 'Super Admin';
        return 'Staff';
    }

    /**
     * Get the ESM role key for the current user
     */
    private static function get_user_esm_role() {
        $user = wp_get_current_user();
        $esm_roles = ['esm_super_admin', 'esm_accountant', 'esm_bursar', 'esm_teacher', 'esm_parent', 'esm_student'];
        foreach ($esm_roles as $role) {
            if (in_array($role, (array) $user->roles)) return $role;
        }
        if (in_array('administrator', (array) $user->roles)) return 'esm_super_admin';
        return '';
    }

    public static function init() {
        add_shortcode('esm_dashboard', [__CLASS__, 'dashboard']);
        add_shortcode('esm_student_portal', [__CLASS__, 'student_portal']);
        add_shortcode('esm_parent_portal', [__CLASS__, 'parent_portal']);
        add_shortcode('esm_fee_balance', [__CLASS__, 'fee_balance']);
        add_shortcode('esm_notices', [__CLASS__, 'notices']);
        add_shortcode('esm_timetable', [__CLASS__, 'timetable']);
        add_shortcode('esm_role_badge', [__CLASS__, 'role_badge']);
        add_shortcode('esm_role_portal', [__CLASS__, 'role_portal']);
    }

    public static function role_badge($atts) {
        if (!is_user_logged_in()) return '';
        $label = self::get_user_role_label();
        return '<span style="background:#1a5632;color:#fff;padding:4px 14px;border-radius:12px;font-size:12px;font-weight:600;display:inline-block;">' . esc_html($label) . '</span>';
    }

    /**
     * Smart portal shortcode — redirects to the appropriate portal based on role
     * Usage: [esm_role_portal]
     */
    public static function role_portal($atts) {
        if (!is_user_logged_in()) {
            return '<div style="text-align:center;padding:40px;"><h3>Please Log In</h3><p><a href="' . wp_login_url(get_permalink()) . '" class="button button-primary">Login</a></p></div>';
        }

        $role = self::get_user_esm_role();
        switch ($role) {
            case 'esm_parent':
                return self::parent_portal($atts);
            case 'esm_student':
                return self::student_portal($atts);
            case 'esm_teacher':
                return self::dashboard($atts);
            case 'esm_accountant':
                return self::dashboard($atts);
            case 'esm_bursar':
                return self::dashboard($atts);
            case 'esm_super_admin':
                return self::dashboard($atts);
            default:
                return self::dashboard($atts);
        }
    }

    public static function dashboard($atts) {
        if (!is_user_logged_in()) return '<p>Please log in to view the dashboard.</p>';
        $theme = ESM_Helpers::get_theme();
        global $wpdb;
        $pfx = $wpdb->prefix;
        $students = $wpdb->get_var("SELECT COUNT(*) FROM {$pfx}esm_students WHERE status='Active'");
        $staff = $wpdb->get_var("SELECT COUNT(*) FROM {$pfx}esm_staff WHERE status='Active'");
        $classes = $wpdb->get_var("SELECT COUNT(*) FROM {$pfx}esm_classes");
        ob_start();
        ?>
        <div class="esm-frontend-dashboard" style="font-family:<?php echo esc_attr($theme['font_family']); ?>;max-width:1000px;margin:20px auto;">
            <h2 style="color:<?php echo esc_attr($theme['primary_color']); ?>;border-bottom:2px solid <?php echo esc_attr($theme['primary_color']); ?>;padding-bottom:10px;">
                <?php echo esc_html($theme['school_name']); ?>
            </h2>
            <p style="color:<?php echo esc_attr($theme['text_color']); ?>;">
                <?php echo esc_html($theme['school_motto']); ?> — v2.0.0 by Valentine T Mabheka
            </p>
            <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:16px;margin-top:20px;">
                <div style="background:<?php echo esc_attr($theme['primary_color']); ?>;color:#fff;padding:20px;border-radius:12px;text-align:center;">
                    <h3 style="margin:0;font-size:28px;"><?php echo intval($students); ?></h3><p style="margin:4px 0 0;">Active Students</p>
                </div>
                <div style="background:<?php echo esc_attr($theme['secondary_color']); ?>;color:#fff;padding:20px;border-radius:12px;text-align:center;">
                    <h3 style="margin:0;font-size:28px;"><?php echo intval($staff); ?></h3><p style="margin:4px 0 0;">Active Staff</p>
                </div>
                <div style="background:<?php echo esc_attr($theme['accent_color']); ?>;color:#fff;padding:20px;border-radius:12px;text-align:center;">
                    <h3 style="margin:0;font-size:28px;"><?php echo intval($classes); ?></h3><p style="margin:4px 0 0;">Classes</p>
                </div>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }

    public static function student_portal($atts) {
        if (!is_user_logged_in()) return '<p>Please log in.</p>';
        global $wpdb;
        $pfx = $wpdb->prefix;
        $current_user = wp_get_current_user();

        // Check role access
        $esm_role = self::get_user_esm_role();
        if (!in_array($esm_role, ['esm_student', 'esm_super_admin', 'administrator'])) {
            return '<p>You do not have permission to access the student portal.</p>';
        }

        // Find student by user_id (preferred) or username (admission number)
        $student = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$pfx}esm_students WHERE user_id=%d AND status='Active'", $current_user->ID));
        if (!$student) {
            $student = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$pfx}esm_students WHERE admission_number=%s AND status='Active'", $current_user->user_login));
        }
        if (!$student) return '<p>Student profile not found. Contact administrator to link your account.</p>';

        $theme = ESM_Helpers::get_theme();
        $class = $student->class_id ? $wpdb->get_row($wpdb->prepare("SELECT * FROM {$pfx}esm_classes WHERE id=%d", $student->class_id)) : null;
        $attendances = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$pfx}esm_attendance WHERE student_id=%d ORDER BY date DESC LIMIT 30", $student->id));
        $results = $wpdb->get_results($wpdb->prepare("SELECT er.*, sub.name as subject_name FROM {$pfx}esm_exam_results er LEFT JOIN {$pfx}esm_subjects sub ON er.subject_id=sub.id WHERE er.student_id=%d ORDER BY er.id DESC", $student->id));
        $payments = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$pfx}esm_fee_payments WHERE student_id=%d ORDER BY payment_date DESC LIMIT 10", $student->id));

        // Fee balance
        $level = $class ? $class->level : '';
        $fl_name = ESM_Helpers::get_fee_level_name($level);
        $total_due = 0;
        if ($fl_name) {
            $fl = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$pfx}esm_fee_levels WHERE name=%s", $fl_name));
            if ($fl) $total_due = $fl->total;
        }
        $multiplier = ESM_Helpers::effective_fee_multiplier($student);
        $net_due = $total_due * $multiplier;
        $total_paid = floatval($wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(amount),0) FROM {$pfx}esm_fee_payments WHERE student_id=%d", $student->id)));
        $balance = $net_due - $total_paid;

        ob_start();
        ?>
        <div class="esm-student-portal" style="font-family:<?php echo esc_attr($theme['font_family']); ?>;max-width:900px;margin:20px auto;">
            <h2 style="color:<?php echo esc_attr($theme['primary_color']); ?>;">Welcome, <?php echo esc_html($student->first_name . ' ' . $student->last_name); ?></h2>
            <p style="color:#6b7280;">Adm #<?php echo esc_html($student->admission_number); ?> | <?php echo esc_html($class ? $class->name : 'No Class'); ?></p>

            <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:12px;margin:20px 0;">
                <div style="background:#f0f2f5;padding:16px;border-radius:8px;text-align:center;">
                    <div style="font-size:12px;color:#6b7280;">Classification</div>
                    <div style="font-size:16px;font-weight:700;color:<?php echo esc_attr($theme['primary_color']); ?>;"><?php echo esc_html($student->fee_classification); ?></div>
                </div>
                <div style="background:#f0f2f5;padding:16px;border-radius:8px;text-align:center;">
                    <div style="font-size:12px;color:#6b7280;">Total Paid</div>
                    <div style="font-size:16px;font-weight:700;color:#10b981;">$<?php echo number_format($total_paid, 2); ?></div>
                </div>
                <div style="background:#f0f2f5;padding:16px;border-radius:8px;text-align:center;">
                    <div style="font-size:12px;color:#6b7280;">Balance</div>
                    <div style="font-size:16px;font-weight:700;color:<?php echo $balance > 0 ? '#ef4444' : '#10b981'; ?>;">$<?php echo number_format($balance, 2); ?></div>
                </div>
            </div>

            <?php if (!empty($results)): ?>
            <h3 style="color:<?php echo esc_attr($theme['primary_color']); ?>;">Exam Results</h3>
            <table style="width:100%;border-collapse:collapse;font-size:13px;margin-bottom:20px;">
                <thead><tr style="background:<?php echo esc_attr($theme['primary_color']); ?>;color:#fff;"><th style="padding:10px;text-align:left;">Subject</th><th style="padding:10px;text-align:center;">Marks</th><th style="padding:10px;text-align:center;">Grade</th></tr></thead>
                <tbody>
                <?php foreach ($results as $r): ?>
                <tr style="border-bottom:1px solid #e5e7eb;"><td style="padding:8px 10px;"><?php echo esc_html($r->subject_name); ?></td><td style="padding:8px 10px;text-align:center;"><?php echo $r->marks_obtained . '/' . $r->marks_total; ?></td><td style="padding:8px 10px;text-align:center;font-weight:700;"><?php echo esc_html($r->grade); ?></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>

            <?php if (!empty($attendances)): ?>
            <h3 style="color:<?php echo esc_attr($theme['primary_color']); ?>;">Recent Attendance</h3>
            <table style="width:100%;border-collapse:collapse;font-size:13px;margin-bottom:20px;">
                <thead><tr style="background:<?php echo esc_attr($theme['primary_color']); ?>;color:#fff;"><th style="padding:10px;text-align:left;">Date</th><th style="padding:10px;text-align:center;">Status</th></tr></thead>
                <tbody>
                <?php foreach (array_slice($attendances, 0, 10) as $a): ?>
                <tr style="border-bottom:1px solid #e5e7eb;"><td style="padding:8px 10px;"><?php echo date('M j, Y', strtotime($a->date)); ?></td><td style="padding:8px 10px;text-align:center;font-weight:600;color:<?php echo $a->status === 'Present' ? '#065f46' : '#991b1b'; ?>;"><?php echo esc_html($a->status); ?></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>

            <?php if (!empty($payments)): ?>
            <h3 style="color:<?php echo esc_attr($theme['primary_color']); ?>;">Payment History</h3>
            <table style="width:100%;border-collapse:collapse;font-size:13px;">
                <thead><tr style="background:<?php echo esc_attr($theme['primary_color']); ?>;color:#fff;"><th style="padding:10px;text-align:left;">Date</th><th style="padding:10px;text-align:left;">Receipt</th><th style="padding:10px;text-align:right;">Amount</th></tr></thead>
                <tbody>
                <?php foreach ($payments as $p): ?>
                <tr style="border-bottom:1px solid #e5e7eb;"><td style="padding:8px 10px;"><?php echo date('M j, Y', strtotime($p->payment_date)); ?></td><td style="padding:8px 10px;"><?php echo esc_html($p->receipt_number); ?></td><td style="padding:8px 10px;text-align:right;font-weight:600;color:#10b981;">$<?php echo number_format(floatval($p->amount), 2); ?></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>
        </div>
        <?php
        return ob_get_clean();
    }

    public static function parent_portal($atts) {
        if (!is_user_logged_in()) return '<p>Please log in.</p>';
        global $wpdb;
        $pfx = $wpdb->prefix;
        $current_user = wp_get_current_user();
        $theme = ESM_Helpers::get_theme();

        // Check role access
        $esm_role = self::get_user_esm_role();
        if (!in_array($esm_role, ['esm_parent', 'esm_super_admin', 'administrator'])) {
            return '<p>You do not have permission to access the parent portal.</p>';
        }

        // Try to find parent by user_id, then email, then username
        $parent = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$pfx}esm_parents WHERE user_id=%d", $current_user->ID));
        if (!$parent) {
            // Try matching by email
            $parent = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$pfx}esm_parents WHERE email=%s", $current_user->user_email));
        }
        if (!$parent) return '<p>Parent profile not found. Contact administrator to link your account.</p>';

        // Get linked students
        $links = $wpdb->get_results($wpdb->prepare("SELECT student_id FROM {$pfx}esm_student_parent WHERE parent_id=%d", $parent->id));
        $student_ids = array_column($links, 'student_id');

        if (empty($student_ids)) return '<p>No students linked to your account. Contact administrator.</p>';

        ob_start();
        ?>
        <div class="esm-parent-portal" style="font-family:<?php echo esc_attr($theme['font_family']); ?>;max-width:900px;margin:20px auto;">
            <h2 style="color:<?php echo esc_attr($theme['primary_color']); ?>;">Welcome, <?php echo esc_html($parent->first_name . ' ' . $parent->last_name); ?></h2>
            <p style="color:#6b7280;">Parent Portal — <?php echo esc_html($theme['school_name']); ?></p>

            <?php foreach ($student_ids as $sid):
                $student = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$pfx}esm_students WHERE id=%d", $sid));
                if (!$student || $student->status !== 'Active') continue;
                $class = $student->class_id ? $wpdb->get_row($wpdb->prepare("SELECT * FROM {$pfx}esm_classes WHERE id=%d", $student->class_id)) : null;
                $level = $class ? $class->level : '';
                $fl_name = ESM_Helpers::get_fee_level_name($level);
                $total_due = 0;
                if ($fl_name) {
                    $fl = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$pfx}esm_fee_levels WHERE name=%s", $fl_name));
                    if ($fl) $total_due = $fl->total;
                }
                $multiplier = ESM_Helpers::effective_fee_multiplier($student);
                $net_due = $total_due * $multiplier;
                $total_paid = floatval($wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(amount),0) FROM {$pfx}esm_fee_payments WHERE student_id=%d", $student->id)));
                $balance = $net_due - $total_paid;
                $attendances = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$pfx}esm_attendance WHERE student_id=%d ORDER BY date DESC LIMIT 15", $student->id));
                $results = $wpdb->get_results($wpdb->prepare("SELECT er.*, sub.name as subject_name FROM {$pfx}esm_exam_results er LEFT JOIN {$pfx}esm_subjects sub ON er.subject_id=sub.id WHERE er.student_id=%d", $student->id));
            ?>
            <div style="border:2px solid <?php echo esc_attr($theme['primary_color']); ?>;border-radius:12px;padding:20px;margin:20px 0;">
                <h3 style="color:<?php echo esc_attr($theme['primary_color']); ?>;margin-top:0;"><?php echo esc_html($student->first_name . ' ' . $student->last_name); ?> <small style="color:#6b7280;">(<?php echo esc_html($student->admission_number); ?>)</small></h3>
                <p style="color:#6b7280;">Class: <?php echo esc_html($class ? $class->name : 'N/A'); ?> | Classification: <?php echo esc_html($student->fee_classification); ?></p>

                <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:12px;margin:16px 0;">
                    <div style="background:#f0f2f5;padding:12px;border-radius:8px;text-align:center;">
                        <div style="font-size:11px;color:#6b7280;">Fees Due</div>
                        <div style="font-size:18px;font-weight:700;"><?php echo '$' . number_format($net_due, 2); ?></div>
                    </div>
                    <div style="background:#f0f2f5;padding:12px;border-radius:8px;text-align:center;">
                        <div style="font-size:11px;color:#6b7280;">Paid</div>
                        <div style="font-size:18px;font-weight:700;color:#10b981;"><?php echo '$' . number_format($total_paid, 2); ?></div>
                    </div>
                    <div style="background:#f0f2f5;padding:12px;border-radius:8px;text-align:center;">
                        <div style="font-size:11px;color:#6b7280;">Balance</div>
                        <div style="font-size:18px;font-weight:700;color:<?php echo $balance > 0 ? '#ef4444' : '#10b981'; ?>;"><?php echo '$' . number_format($balance, 2); ?></div>
                    </div>
                </div>

                <?php if (!empty($results)): ?>
                <h4 style="color:<?php echo esc_attr($theme['primary_color']); ?>;">Exam Results</h4>
                <table style="width:100%;border-collapse:collapse;font-size:12px;">
                    <thead><tr style="background:<?php echo esc_attr($theme['primary_color']); ?>;color:#fff;"><th style="padding:8px;text-align:left;">Subject</th><th style="padding:8px;text-align:center;">Marks</th><th style="padding:8px;text-align:center;">Grade</th></tr></thead>
                    <tbody>
                    <?php foreach ($results as $r): ?>
                    <tr style="border-bottom:1px solid #e5e7eb;"><td style="padding:6px 8px;"><?php echo esc_html($r->subject_name); ?></td><td style="padding:6px 8px;text-align:center;"><?php echo $r->marks_obtained . '/' . $r->marks_total; ?></td><td style="padding:6px 8px;text-align:center;font-weight:700;"><?php echo esc_html($r->grade); ?></td></tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <?php endif; ?>

                <?php if (!empty($attendances)): ?>
                <h4 style="color:<?php echo esc_attr($theme['primary_color']); ?>;margin-top:16px;">Recent Attendance</h4>
                <table style="width:100%;border-collapse:collapse;font-size:12px;">
                    <thead><tr style="background:<?php echo esc_attr($theme['primary_color']); ?>;color:#fff;"><th style="padding:8px;text-align:left;">Date</th><th style="padding:8px;text-align:center;">Status</th></tr></thead>
                    <tbody>
                    <?php foreach (array_slice($attendances, 0, 10) as $a): ?>
                    <tr style="border-bottom:1px solid #e5e7eb;"><td style="padding:6px 8px;"><?php echo date('M j, Y', strtotime($a->date)); ?></td><td style="padding:6px 8px;text-align:center;font-weight:600;color:<?php echo $a->status === 'Present' ? '#065f46' : '#991b1b'; ?>;"><?php echo esc_html($a->status); ?></td></tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
        </div>
        <?php
        return ob_get_clean();
    }

    public static function fee_balance($atts) {
        $atts = shortcode_atts(['student_id' => 0], $atts);
        if (!$atts['student_id']) return '<p>Student ID required.</p>';
        global $wpdb;
        $pfx = $wpdb->prefix;
        $student = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$pfx}esm_students WHERE id=%d", intval($atts['student_id'])));
        if (!$student) return '<p>Student not found.</p>';
        $level = $wpdb->get_var($wpdb->prepare("SELECT level FROM {$pfx}esm_classes WHERE id=%d", $student->class_id));
        $fl_name = ESM_Helpers::get_fee_level_name($level);
        $total_due = 0;
        if ($fl_name) {
            $fl = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$pfx}esm_fee_levels WHERE name=%s", $fl_name));
            if ($fl) $total_due = $fl->total;
        }
        $multiplier = ESM_Helpers::effective_fee_multiplier($student);
        $net_due = $total_due * $multiplier;
        $paid = floatval($wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(amount),0) FROM {$pfx}esm_fee_payments WHERE student_id=%d", $student->id)));
        $balance = $net_due - $paid;
        $theme = ESM_Helpers::get_theme();
        ob_start();
        ?>
        <div style="font-family:<?php echo esc_attr($theme['font_family']); ?>;max-width:400px;margin:20px auto;background:#fff;border:1px solid #e5e7eb;border-radius:12px;padding:20px;">
            <h3 style="color:<?php echo esc_attr($theme['primary_color']); ?>;margin-top:0;">Fee Balance</h3>
            <p><strong><?php echo esc_html($student->first_name . ' ' . $student->last_name); ?></strong> (<?php echo esc_html($student->admission_number); ?>)</p>
            <p>Classification: <?php echo esc_html($student->fee_classification); ?></p>
            <hr style="border:none;border-top:1px solid #e5e7eb;">
            <p>Total Due: <strong>$<?php echo number_format($total_due, 2); ?></strong></p>
            <p>Net Due: <strong>$<?php echo number_format($net_due, 2); ?></strong></p>
            <p>Paid: <strong style="color:#10b981;">$<?php echo number_format($paid, 2); ?></strong></p>
            <p>Balance: <strong style="color:<?php echo $balance > 0 ? '#ef4444' : '#10b981'; ?>;">$<?php echo number_format($balance, 2); ?></strong></p>
        </div>
        <?php
        return ob_get_clean();
    }

    public static function notices($atts) {
        global $wpdb;
        $atts = shortcode_atts(['limit' => 5], $atts);
        $notices = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}esm_notices WHERE is_active=1 ORDER BY date_posted DESC LIMIT %d",
            intval($atts['limit'])
        ));
        if (empty($notices)) return '<p>No active notices.</p>';
        $theme = ESM_Helpers::get_theme();
        $html = '<div class="esm-notices" style="font-family:' . esc_attr($theme['font_family']) . ';max-width:800px;margin:20px auto;">';
        foreach ($notices as $n) {
            $html .= '<div style="border-left:4px solid ' . esc_attr($theme['primary_color']) . ';padding:12px 16px;margin-bottom:12px;background:#f9fafb;border-radius:0 8px 8px 0;">';
            $html .= '<h4 style="margin:0 0 4px;color:' . esc_attr($theme['primary_color']) . ';">' . esc_html($n->title) . '</h4>';
            $html .= '<p style="font-size:12px;color:#6b7280;margin:0 0 8px;">' . esc_html(date('M j, Y', strtotime($n->date_posted))) . ' · ' . esc_html($n->category) . '</p>';
            $html .= '<p style="font-size:14px;line-height:1.5;">' . esc_html($n->content) . '</p>';
            $html .= '</div>';
        }
        $html .= '</div>';
        return $html;
    }

    public static function timetable($atts) {
        $atts = shortcode_atts(['class_id' => 0], $atts);
        if (!$atts['class_id']) return '<p>Class ID required.</p>';
        global $wpdb;
        $pfx = $wpdb->prefix;
        $theme = ESM_Helpers::get_theme();
        $days = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'];
        $slots = $wpdb->get_results($wpdb->prepare(
            "SELECT ts.*, sub.name as subject_name, st.first_name as staff_first, st.last_name as staff_last
            FROM {$pfx}esm_timetable_slots ts
            LEFT JOIN {$pfx}esm_subjects sub ON ts.subject_id=sub.id
            LEFT JOIN {$pfx}esm_staff st ON ts.staff_id=st.id
            WHERE ts.class_id=%d ORDER BY ts.day_of_week, ts.period",
            intval($atts['class_id'])
        ));
        $timetable = [];
        $max_period = 0;
        foreach ($slots as $s) {
            $timetable[$s->day_of_week][$s->period] = $s;
            if ($s->period > $max_period) $max_period = $s->period;
        }
        ob_start();
        ?>
        <div style="font-family:<?php echo esc_attr($theme['font_family']); ?>;overflow-x:auto;">
            <table style="width:100%;border-collapse:collapse;font-size:12px;">
                <thead><tr style="background:<?php echo esc_attr($theme['primary_color']); ?>;color:#fff;"><th style="padding:8px;">Period</th>
                <?php foreach ($days as $d): ?>
                    <th style="padding:8px;"><?php echo $d; ?></th>
                <?php endforeach; ?>
                </tr></thead>
                <tbody>
                <?php for ($p = 1; $p <= $max_period; $p++): ?>
                <tr style="border-bottom:1px solid #e5e7eb;">
                    <td style="padding:8px;font-weight:600;background:#f0f2f5;">P<?php echo $p; ?></td>
                    <?php foreach ($days as $d):
                        $slot = $timetable[$d][$p] ?? null;
                    ?>
                    <td style="padding:6px 8px;min-width:100px;">
                        <?php if ($slot): ?>
                            <div style="font-weight:600;color:<?php echo esc_attr($theme['primary_color']); ?>;"><?php echo esc_html($slot->subject_name ?: 'Free'); ?></div>
                            <div style="font-size:10px;color:#6b7280;"><?php echo $slot->start_time . '-' . $slot->end_time; ?></div>
                        <?php else: ?>
                            <span style="color:#d1d5db;">—</span>
                        <?php endif; ?>
                    </td>
                    <?php endforeach; ?>
                </tr>
                <?php endfor; ?>
                </tbody>
            </table>
        </div>
        <?php
        return ob_get_clean();
    }
}

ESM_Shortcodes::init();
