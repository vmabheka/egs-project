<?php if (!defined('ABSPATH')) exit;
global $wpdb;
$pfx = $wpdb->prefix;
$action = isset($_GET['action']) ? sanitize_text_field($_GET['action']) : 'dashboard';
$classes = $wpdb->get_results("SELECT * FROM {$pfx}esm_classes ORDER BY name");
$today = date('Y-m-d');

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['esm_action'])) {
    check_admin_referer('esm_attendance_action', 'esm_nonce');
    if ($_POST['esm_action'] === 'mark_attendance' && isset($_POST['attendance'])) {
        $class_id = intval($_POST['class_id']);
        $att_date = sanitize_text_field($_POST['attendance_date']);
        foreach ($_POST['attendance'] as $student_id => $status) {
            $student_id = intval($student_id);
            $status = sanitize_text_field($status);
            $remarks = sanitize_text_field($_POST['remarks'][$student_id] ?? '');
            // Check if attendance already exists
            $exists = $wpdb->get_var($wpdb->prepare(
                "SELECT id FROM {$pfx}esm_attendance WHERE student_id=%d AND date=%s",
                $student_id, $att_date
            ));
            if ($exists) {
                $wpdb->update("{$pfx}esm_attendance", [
                    'status' => $status, 'remarks' => $remarks,
                ], ['id' => $exists]);
            } else {
                $wpdb->insert("{$pfx}esm_attendance", [
                    'student_id' => $student_id, 'date' => $att_date,
                    'status' => $status, 'remarks' => $remarks,
                    'sync_id' => wp_generate_uuid4(),
                ]);
                ESM_Helpers::log_sync('Attendance', $wpdb->insert_id, 'CREATE');
            }
        }
        echo '<div class="esm-notice success">Attendance saved successfully!</div>';
    }
    if ($_POST['esm_action'] === 'mark_staff_attendance' && isset($_POST['staff_attendance'])) {
        $att_date = sanitize_text_field($_POST['attendance_date']);
        foreach ($_POST['staff_attendance'] as $staff_id => $status) {
            $staff_id = intval($staff_id);
            $status = sanitize_text_field($status);
            $time_in = sanitize_text_field($_POST['time_in'][$staff_id] ?? '');
            $time_out = sanitize_text_field($_POST['time_out'][$staff_id] ?? '');
            $exists = $wpdb->get_var($wpdb->prepare(
                "SELECT id FROM {$pfx}esm_staff_attendance WHERE staff_id=%d AND date=%s",
                $staff_id, $att_date
            ));
            if ($exists) {
                $wpdb->update("{$pfx}esm_staff_attendance", [
                    'status' => $status, 'time_in' => $time_in, 'time_out' => $time_out,
                ], ['id' => $exists]);
            } else {
                $wpdb->insert("{$pfx}esm_staff_attendance", [
                    'staff_id' => $staff_id, 'date' => $att_date,
                    'status' => $status, 'time_in' => $time_in, 'time_out' => $time_out,
                    'sync_id' => wp_generate_uuid4(),
                ]);
            }
        }
        echo '<div class="esm-notice success">Staff attendance saved!</div>';
    }
}

// Stats
$total_present = $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$pfx}esm_attendance WHERE date=%s AND status='Present'", $today));
$total_absent = $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$pfx}esm_attendance WHERE date=%s AND status='Absent'", $today));
$total_late = $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$pfx}esm_attendance WHERE date=%s AND status='Late'", $today));
$total_marked = $total_present + $total_absent + $total_late;
$attendance_rate = $total_marked > 0 ? round(($total_present / $total_marked) * 100, 1) : 0;
?>
<div class="esm-wrap">
    <div class="esm-page-header">
        <div><h1>Attendance Management</h1><p>Track student and staff attendance</p></div>
        <div class="actions">
            <a href="<?php echo admin_url('admin.php?page=esm-attendance&action=mark'); ?>" class="esm-btn esm-btn-primary">Mark Attendance</a>
            <a href="<?php echo admin_url('admin.php?page=esm-attendance&action=staff'); ?>" class="esm-btn esm-btn-secondary">Staff Attendance</a>
            <a href="<?php echo admin_url('admin.php?page=esm-attendance&action=report'); ?>" class="esm-btn esm-btn-secondary">Reports</a>
        </div>
    </div>

    <?php if ($action === 'mark'): ?>
    <!-- Mark Attendance -->
    <div class="esm-card">
        <div class="esm-card-header"><h3>Mark Student Attendance</h3></div>
        <div class="esm-card-body">
            <form method="POST">
                <?php wp_nonce_field('esm_attendance_action', 'esm_nonce'); ?>
                <input type="hidden" name="esm_action" value="mark_attendance">
                <div class="esm-form-grid">
                    <div class="esm-form-group">
                        <label>Class *</label>
                        <select name="class_id" id="esm-att-class" required>
                            <option value="">Select Class</option>
                            <?php foreach ($classes as $c): ?>
                            <option value="<?php echo $c->id; ?>" <?php echo (isset($_GET['class_id']) && $_GET['class_id'] == $c->id) ? 'selected' : ''; ?>><?php echo esc_html($c->name . ' (' . ($c->level ?: 'No Level') . ')'); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="esm-form-group">
                        <label>Date *</label>
                        <input type="date" name="attendance_date" value="<?php echo $today; ?>" required>
                    </div>
                </div>
                <div id="esm-students-list" style="margin-top:20px;">
                    <?php
                    $class_id = isset($_GET['class_id']) ? intval($_GET['class_id']) : 0;
                    if ($class_id):
                        $students = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$pfx}esm_students WHERE class_id=%d AND status='Active' ORDER BY last_name, first_name", $class_id));
                    ?>
                    <table class="esm-table">
                        <thead><tr><th>Adm #</th><th>Name</th><th>Status</th><th>Remarks</th></tr></thead>
                        <tbody>
                        <?php foreach ($students as $s):
                            $att = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$pfx}esm_attendance WHERE student_id=%d AND date=%s", $s->id, $today));
                        ?>
                            <tr>
                                <td><?php echo esc_html($s->admission_number); ?></td>
                                <td><?php echo esc_html($s->first_name . ' ' . $s->last_name); ?></td>
                                <td>
                                    <select name="attendance[<?php echo $s->id; ?>]">
                                        <option value="Present" <?php echo ($att && $att->status === 'Present') ? 'selected' : ''; ?>>Present</option>
                                        <option value="Absent" <?php echo ($att && $att->status === 'Absent') ? 'selected' : ''; ?>>Absent</option>
                                        <option value="Late" <?php echo ($att && $att->status === 'Late') ? 'selected' : ''; ?>>Late</option>
                                        <option value="Excused" <?php echo ($att && $att->status === 'Excused') ? 'selected' : ''; ?>>Excused</option>
                                    </select>
                                </td>
                                <td><input type="text" name="remarks[<?php echo $s->id; ?>]" value="<?php echo esc_attr($att->remarks ?? ''); ?>" placeholder="Optional" style="width:200px;"></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                    <p style="margin-top:16px;"><button type="submit" class="esm-btn esm-btn-primary">Save Attendance</button></p>
                    <?php else: ?>
                    <p style="color:#6b7280;text-align:center;padding:20px;">Select a class above to mark attendance.</p>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </div>

    <?php elseif ($action === 'staff'): ?>
    <!-- Staff Attendance -->
    <?php $staff_list = $wpdb->get_results("SELECT * FROM {$pfx}esm_staff WHERE status='Active' ORDER BY last_name, first_name"); ?>
    <div class="esm-card">
        <div class="esm-card-header"><h3>Staff Attendance</h3></div>
        <div class="esm-card-body">
            <form method="POST">
                <?php wp_nonce_field('esm_attendance_action', 'esm_nonce'); ?>
                <input type="hidden" name="esm_action" value="mark_staff_attendance">
                <div class="esm-form-group">
                    <label>Date *</label>
                    <input type="date" name="attendance_date" value="<?php echo $today; ?>" required>
                </div>
                <table class="esm-table">
                    <thead><tr><th>Emp #</th><th>Name</th><th>Department</th><th>Status</th><th>Time In</th><th>Time Out</th></tr></thead>
                    <tbody>
                    <?php foreach ($staff_list as $st):
                        $satt = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$pfx}esm_staff_attendance WHERE staff_id=%d AND date=%s", $st->id, $today));
                    ?>
                        <tr>
                            <td><?php echo esc_html($st->employee_number); ?></td>
                            <td><?php echo esc_html($st->first_name . ' ' . $st->last_name); ?></td>
                            <td><?php echo esc_html($st->department ?: '-'); ?></td>
                            <td>
                                <select name="staff_attendance[<?php echo $st->id; ?>]">
                                    <option value="Present" <?php echo ($satt && $satt->status === 'Present') ? 'selected' : ''; ?>>Present</option>
                                    <option value="Absent" <?php echo ($satt && $satt->status === 'Absent') ? 'selected' : ''; ?>>Absent</option>
                                    <option value="Late" <?php echo ($satt && $satt->status === 'Late') ? 'selected' : ''; ?>>Late</option>
                                    <option value="On Leave" <?php echo ($satt && $satt->status === 'On Leave') ? 'selected' : ''; ?>>On Leave</option>
                                </select>
                            </td>
                            <td><input type="time" name="time_in[<?php echo $st->id; ?>]" value="<?php echo esc_attr($satt->time_in ?? '07:30'); ?>" style="width:120px;"></td>
                            <td><input type="time" name="time_out[<?php echo $st->id; ?>]" value="<?php echo esc_attr($satt->time_out ?? '16:30'); ?>" style="width:120px;"></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <p style="margin-top:16px;"><button type="submit" class="esm-btn esm-btn-primary">Save Staff Attendance</button></p>
            </form>
        </div>
    </div>

    <?php elseif ($action === 'report'): ?>
    <!-- Attendance Report -->
    <?php
    $report_class = isset($_GET['class_id']) ? intval($_GET['class_id']) : 0;
    $report_month = isset($_GET['month']) ? sanitize_text_field($_GET['month']) : date('Y-m');
    $report_data = [];
    if ($report_class) {
        $start_date = $report_month . '-01';
        $end_date = date('Y-m-t', strtotime($start_date));
        $report_data = $wpdb->get_results($wpdb->prepare(
            "SELECT s.admission_number, s.first_name, s.last_name, a.date, a.status, a.remarks
            FROM {$pfx}esm_attendance a
            JOIN {$pfx}esm_students s ON a.student_id = s.id
            WHERE s.class_id=%d AND a.date BETWEEN %s AND %s
            ORDER BY s.last_name, a.date",
            $report_class, $start_date, $end_date
        ));
    }
    ?>
    <div class="esm-card">
        <div class="esm-card-header"><h3>Attendance Report</h3></div>
        <div class="esm-card-body">
            <div class="esm-form-grid">
                <div class="esm-form-group">
                    <label>Class</label>
                    <select id="esm-report-class" onchange="esmFilterAttendance()">
                        <option value="">Select Class</option>
                        <?php foreach ($classes as $c): ?>
                        <option value="<?php echo $c->id; ?>" <?php echo $report_class == $c->id ? 'selected' : ''; ?>><?php echo esc_html($c->name); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="esm-form-group">
                    <label>Month</label>
                    <input type="month" id="esm-report-month" value="<?php echo esc_attr($report_month); ?>" onchange="esmFilterAttendance()">
                </div>
            </div>
            <?php if ($report_data): ?>
            <table class="esm-table" style="margin-top:16px;">
                <thead><tr><th>Student</th><th>Date</th><th>Status</th><th>Remarks</th></tr></thead>
                <tbody>
                <?php foreach ($report_data as $r): ?>
                    <tr>
                        <td><?php echo esc_html($r->first_name . ' ' . $r->last_name); ?></td>
                        <td><?php echo date('M j, Y', strtotime($r->date)); ?></td>
                        <td><span class="esm-badge esm-badge-<?php echo $r->status === 'Present' ? 'success' : ($r->status === 'Absent' ? 'danger' : 'warning'); ?>"><?php echo esc_html($r->status); ?></span></td>
                        <td><?php echo esc_html($r->remarks ?: '-'); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php else: ?>
            <p style="text-align:center;color:#6b7280;padding:20px;">Select a class and month to view the attendance report.</p>
            <?php endif; ?>
        </div>
    </div>

    <?php else: ?>
    <!-- Dashboard -->
    <div class="esm-stats-grid">
        <div class="esm-stat-card">
            <div class="icon green"><span class="dashicons dashicons-yes-alt"></span></div>
            <div class="info"><h3><?php echo intval($total_present); ?></h3><p>Present Today</p></div>
        </div>
        <div class="esm-stat-card">
            <div class="icon red"><span class="dashicons dashicons-dismiss"></span></div>
            <div class="info"><h3><?php echo intval($total_absent); ?></h3><p>Absent Today</p></div>
        </div>
        <div class="esm-stat-card">
            <div class="icon yellow"><span class="dashicons dashicons-clock"></span></div>
            <div class="info"><h3><?php echo intval($total_late); ?></h3><p>Late Today</p></div>
        </div>
        <div class="esm-stat-card">
            <div class="icon blue"><span class="dashicons dashicons-chart-pie"></span></div>
            <div class="info"><h3><?php echo $attendance_rate; ?>%</h3><p>Attendance Rate</p></div>
        </div>
    </div>

    <!-- Class-wise attendance summary -->
    <div class="esm-card">
        <div class="esm-card-header"><h3>Class Attendance Summary (Today)</h3></div>
        <div class="esm-card-body">
            <table class="esm-table">
                <thead><tr><th>Class</th><th>Level</th><th>Total</th><th>Present</th><th>Absent</th><th>Rate</th></tr></thead>
                <tbody>
                <?php foreach ($classes as $c):
                    $class_total = $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$pfx}esm_students WHERE class_id=%d AND status='Active'", $c->id));
                    $class_present = $wpdb->get_var($wpdb->prepare(
                        "SELECT COUNT(*) FROM {$pfx}esm_attendance a JOIN {$pfx}esm_students s ON a.student_id=s.id WHERE s.class_id=%d AND a.date=%s AND a.status='Present'",
                        $c->id, $today
                    ));
                    $class_absent = $wpdb->get_var($wpdb->prepare(
                        "SELECT COUNT(*) FROM {$pfx}esm_attendance a JOIN {$pfx}esm_students s ON a.student_id=s.id WHERE s.class_id=%d AND a.date=%s AND a.status='Absent'",
                        $c->id, $today
                    ));
                    $rate = $class_total > 0 ? round(($class_present / $class_total) * 100, 1) : 0;
                ?>
                    <tr>
                        <td><strong><?php echo esc_html($c->name); ?></strong></td>
                        <td><span class="esm-level-tag esm-level-<?php echo strtolower(str_replace(' ', '', ESM_Helpers::get_fee_level_name($c->level) ?: '')); ?>"><?php echo esc_html($c->level ?: '-'); ?></span></td>
                        <td><?php echo $class_total; ?></td>
                        <td><span style="color:#065f46;font-weight:600;"><?php echo $class_present; ?></span></td>
                        <td><span style="color:#991b1b;font-weight:600;"><?php echo $class_absent; ?></span></td>
                        <td>
                            <div style="background:#e5e7eb;border-radius:6px;height:8px;width:80px;display:inline-block;">
                                <div style="background:<?php echo $rate >= 80 ? '#10b981' : ($rate >= 50 ? '#f59e0b' : '#ef4444'); ?>;border-radius:6px;height:8px;width:<?php echo $rate; ?>%;"></div>
                            </div>
                            <span style="font-size:12px;margin-left:6px;"><?php echo $rate; ?>%</span>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>
</div>

<script>
function esmFilterAttendance() {
    var cls = document.getElementById('esm-report-class').value;
    var month = document.getElementById('esm-report-month').value;
    if (cls && month) {
        window.location.href = '<?php echo admin_url("admin.php?page=esm-attendance&action=report"); ?>&class_id=' + cls + '&month=' + month;
    }
}
</script>
