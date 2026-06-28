<?php if (!defined('ABSPATH')) exit;
global $wpdb;
$pfx = $wpdb->prefix;
$report_type = isset($_GET['type']) ? sanitize_text_field($_GET['type']) : 'dashboard';
$classes = $wpdb->get_results("SELECT * FROM {$pfx}esm_classes ORDER BY name");
$fee_levels = $wpdb->get_results("SELECT * FROM {$pfx}esm_fee_levels ORDER BY id");
?>
<div class="esm-wrap">
    <div class="esm-page-header">
        <div><h1>Reports</h1><p>Generate and view school reports</p></div>
        <div class="actions">
            <a href="<?php echo admin_url('admin.php?page=esm-reports&type=students'); ?>" class="esm-btn esm-btn-secondary">Student Report</a>
            <a href="<?php echo admin_url('admin.php?page=esm-reports&type=fees'); ?>" class="esm-btn esm-btn-secondary">Fee Report</a>
            <a href="<?php echo admin_url('admin.php?page=esm-reports&type=attendance'); ?>" class="esm-btn esm-btn-secondary">Attendance</a>
            <a href="<?php echo admin_url('admin.php?page=esm-reports&type=exam_results'); ?>" class="esm-btn esm-btn-secondary">Exam Results</a>
        </div>
    </div>

    <?php if ($report_type === 'students'): ?>
    <!-- Student Report -->
    <?php
    $students = $wpdb->get_results("SELECT s.*, c.name as class_name, c.level FROM {$pfx}esm_students s LEFT JOIN {$pfx}esm_classes c ON s.class_id=c.id WHERE s.status='Active' ORDER BY c.level, c.name, s.last_name");
    $total = count($students);
    $male = $wpdb->get_var("SELECT COUNT(*) FROM {$pfx}esm_students WHERE gender='Male' AND status='Active'");
    $female = $wpdb->get_var("SELECT COUNT(*) FROM {$pfx}esm_students WHERE gender='Female' AND status='Active'");
    $by_level = [];
    foreach ($students as $s) {
        $fl = ESM_Helpers::get_fee_level_name($s->level);
        $key = $fl ?: 'Unassigned';
        if (!isset($by_level[$key])) $by_level[$key] = 0;
        $by_level[$key]++;
    }
    ?>
    <div class="esm-stats-grid">
        <div class="esm-stat-card"><div class="icon green"><span class="dashicons dashicons-groups"></span></div><div class="info"><h3><?php echo $total; ?></h3><p>Total Students</p></div></div>
        <div class="esm-stat-card"><div class="icon blue"><span class="dashicons dashicons-admin-users"></span></div><div class="info"><h3><?php echo intval($male); ?></h3><p>Male</p></div></div>
        <div class="esm-stat-card"><div class="icon purple"><span class="dashicons dashicons-admin-users"></span></div><div class="info"><h3><?php echo intval($female); ?></h3><p>Female</p></div></div>
    </div>
    <div class="esm-card">
        <div class="esm-card-header"><h3>Students by Level</h3></div>
        <div class="esm-card-body">
            <table class="esm-table">
                <thead><tr><th>Level</th><th>Count</th><th>Percentage</th></tr></thead>
                <tbody>
                <?php foreach ($by_level as $lvl => $count): ?>
                    <tr><td><strong><?php echo esc_html($lvl); ?></strong></td><td><?php echo $count; ?></td><td><div style="background:#e5e7eb;border-radius:6px;height:8px;width:100px;display:inline-block;"><div style="background:#1a5632;border-radius:6px;height:8px;width:<?php echo $total > 0 ? round($count/$total*100) : 0; ?>%;"></div></div> <?php echo $total > 0 ? round($count/$total*100, 1) : 0; ?>%</td></tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <div class="esm-card">
        <div class="esm-card-header"><h3>Student List</h3></div>
        <div class="esm-card-body">
            <table class="esm-table">
                <thead><tr><th>Adm #</th><th>Name</th><th>Gender</th><th>Class</th><th>Level</th><th>Classification</th></tr></thead>
                <tbody>
                <?php foreach ($students as $s): ?>
                    <tr>
                        <td><?php echo esc_html($s->admission_number); ?></td>
                        <td><strong><?php echo esc_html($s->first_name . ' ' . $s->last_name); ?></strong></td>
                        <td><?php echo esc_html($s->gender ?: '-'); ?></td>
                        <td><?php echo esc_html($s->class_name ?: '-'); ?></td>
                        <td><span class="esm-level-tag esm-level-<?php echo strtolower(str_replace(' ', '', ESM_Helpers::get_fee_level_name($s->level) ?: '')); ?>"><?php echo esc_html(ESM_Helpers::get_fee_level_name($s->level) ?: '-'); ?></span></td>
                        <td><span class="esm-badge esm-badge-<?php echo $s->fee_classification === 'Regular' ? 'success' : 'warning'; ?>"><?php echo esc_html($s->fee_classification); ?></span></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <?php elseif ($report_type === 'fees'): ?>
    <!-- Fee Report -->
    <?php
    $total_due = 0; $total_paid = 0; $total_scholarship = 0;
    $fee_summary = [];
    foreach ($fee_levels as $fl) {
        $students_in_level = $wpdb->get_col($wpdb->prepare(
            "SELECT s.id FROM {$pfx}esm_students s JOIN {$pfx}esm_classes c ON s.class_id=c.id WHERE s.status='Active' AND (%s IS NULL OR c.level LIKE %s)",
            '', '%' . $fl->name . '%'
        ));
        // Count by level using smart matching
        $count = 0;
        $all_students = $wpdb->get_results("SELECT s.id, c.level, s.fee_classification, s.scholarship_type, s.scholarship_percentage FROM {$pfx}esm_students s LEFT JOIN {$pfx}esm_classes c ON s.class_id=c.id WHERE s.status='Active'");
        $level_students = [];
        $level_paid = 0;
        foreach ($all_students as $st) {
            $stl = ESM_Helpers::get_fee_level_name($st->level);
            if ($stl === $fl->name) {
                $count++;
                $multiplier = ESM_Helpers::effective_fee_multiplier($st);
                $net_due = $fl->total * $multiplier;
                $scholarship = $fl->total * (1 - $multiplier);
                $total_due += $net_due;
                $total_scholarship += $scholarship;
                $paid = floatval($wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(amount),0) FROM {$pfx}esm_fee_payments WHERE student_id=%d", $st->id)));
                $total_paid += $paid;
                $level_paid += $paid;
            }
        }
        $fee_summary[] = ['name' => $fl->name, 'total' => $fl->total, 'count' => $count, 'expected' => $count * $fl->total, 'paid' => $level_paid];
    }
    $total_expected = array_sum(array_column($fee_summary, 'expected'));
    $collection_rate = $total_expected > 0 ? round(($total_paid / $total_expected) * 100, 1) : 0;
    ?>
    <div class="esm-stats-grid">
        <div class="esm-stat-card"><div class="icon green"><span class="dashicons dashicons-money-alt"></span></div><div class="info"><h3>$<?php echo number_format($total_expected, 2); ?></h3><p>Total Expected</p></div></div>
        <div class="esm-stat-card"><div class="icon blue"><span class="dashicons dashicons-saved"></span></div><div class="info"><h3>$<?php echo number_format($total_paid, 2); ?></h3><p>Collected</p></div></div>
        <div class="esm-stat-card"><div class="icon red"><span class="dashicons dashicons-warning"></span></div><div class="info"><h3>$<?php echo number_format($total_expected - $total_paid, 2); ?></h3><p>Outstanding</p></div></div>
        <div class="esm-stat-card"><div class="icon yellow"><span class="dashicons dashicons-gift"></span></div><div class="info"><h3>$<?php echo number_format($total_scholarship, 2); ?></h3><p>Scholarships</p></div></div>
        <div class="esm-stat-card"><div class="icon purple"><span class="dashicons dashicons-chart-line"></span></div><div class="info"><h3><?php echo $collection_rate; ?>%</h3><p>Collection Rate</p></div></div>
    </div>
    <div class="esm-card">
        <div class="esm-card-header"><h3>Fee Collection by Level</h3></div>
        <div class="esm-card-body">
            <table class="esm-table">
                <thead><tr><th>Level</th><th>Fee/Term</th><th>Students</th><th>Expected</th><th>Collected</th><th>Balance</th><th>Rate</th></tr></thead>
                <tbody>
                <?php foreach ($fee_summary as $fs):
                    $bal = $fs['expected'] - $fs['paid'];
                    $rate = $fs['expected'] > 0 ? round(($fs['paid'] / $fs['expected']) * 100, 1) : 0;
                ?>
                    <tr>
                        <td><strong><?php echo esc_html($fs['name']); ?></strong></td>
                        <td>$<?php echo number_format($fs['total'], 2); ?></td>
                        <td><?php echo $fs['count']; ?></td>
                        <td>$<?php echo number_format($fs['expected'], 2); ?></td>
                        <td style="color:#065f46;">$<?php echo number_format($fs['paid'], 2); ?></td>
                        <td style="color:<?php echo $bal > 0 ? '#991b1b' : '#065f46'; ?>;">$<?php echo number_format($bal, 2); ?></td>
                        <td><div style="background:#e5e7eb;border-radius:6px;height:8px;width:80px;display:inline-block;"><div style="background:<?php echo $rate >= 80 ? '#10b981' : ($rate >= 50 ? '#f59e0b' : '#ef4444'); ?>;border-radius:6px;height:8px;width:<?php echo min($rate, 100); ?>%;"></div></div> <?php echo $rate; ?>%</td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <?php elseif ($report_type === 'attendance'): ?>
    <!-- Attendance Report -->
    <?php
    $report_month = isset($_GET['month']) ? sanitize_text_field($_GET['month']) : date('Y-m');
    $start = $report_month . '-01';
    $end = date('Y-m-t', strtotime($start));
    $att_summary = $wpdb->get_results($wpdb->prepare(
        "SELECT c.name as class_name, c.level, COUNT(DISTINCT s.id) as total_students,
        SUM(CASE WHEN a.status='Present' THEN 1 ELSE 0 END) as present_days,
        SUM(CASE WHEN a.status='Absent' THEN 1 ELSE 0 END) as absent_days,
        SUM(CASE WHEN a.status='Late' THEN 1 ELSE 0 END) as late_days,
        COUNT(a.id) as total_records
        FROM {$pfx}esm_classes c
        LEFT JOIN {$pfx}esm_students s ON s.class_id=c.id AND s.status='Active'
        LEFT JOIN {$pfx}esm_attendance a ON a.student_id=s.id AND a.date BETWEEN %s AND %s
        GROUP BY c.id ORDER BY c.name",
        $start, $end
    ));
    ?>
    <div class="esm-card">
        <div class="esm-card-header"><h3>Attendance Report — <?php echo date('F Y', strtotime($start)); ?></h3></div>
        <div class="esm-card-body">
            <div class="esm-form-group"><label>Month</label><input type="month" value="<?php echo esc_attr($report_month); ?>" onchange="window.location.href='<?php echo admin_url('admin.php?page=esm-reports&type=attendance&month='); ?>'+this.value"></div>
            <table class="esm-table">
                <thead><tr><th>Class</th><th>Level</th><th>Students</th><th>Present Days</th><th>Absent Days</th><th>Late Days</th><th>Rate</th></tr></thead>
                <tbody>
                <?php foreach ($att_summary as $r):
                    $total_days = intval($r->present_days) + intval($r->absent_days) + intval($r->late_days);
                    $rate = $total_days > 0 ? round((intval($r->present_days) / $total_days) * 100, 1) : 0;
                ?>
                    <tr>
                        <td><strong><?php echo esc_html($r->class_name); ?></strong></td>
                        <td><?php echo esc_html($r->level ?: '-'); ?></td>
                        <td><?php echo $r->total_students; ?></td>
                        <td style="color:#065f46;"><?php echo $r->present_days; ?></td>
                        <td style="color:#991b1b;"><?php echo $r->absent_days; ?></td>
                        <td style="color:#92400e;"><?php echo $r->late_days; ?></td>
                        <td><div style="background:#e5e7eb;border-radius:6px;height:8px;width:80px;display:inline-block;"><div style="background:<?php echo $rate >= 80 ? '#10b981' : '#ef4444'; ?>;border-radius:6px;height:8px;width:<?php echo $rate; ?>%;"></div></div> <?php echo $rate; ?>%</td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <?php elseif ($report_type === 'exam_results'): ?>
    <!-- Exam Results Report -->
    <?php
    $exams = $wpdb->get_results("SELECT * FROM {$pfx}esm_exams ORDER BY start_date DESC LIMIT 10");
    $sel_exam = isset($_GET['exam_id']) ? intval($_GET['exam_id']) : ($exams ? $exams[0]->id : 0);
    if ($sel_exam) {
        $exam_results = $wpdb->get_results($wpdb->prepare(
            "SELECT er.*, s.first_name, s.last_name, s.admission_number, sub.name as subject_name
            FROM {$pfx}esm_exam_results er
            JOIN {$pfx}esm_students s ON er.student_id=s.id
            JOIN {$pfx}esm_subjects sub ON er.subject_id=sub.id
            WHERE er.exam_id=%d ORDER BY s.last_name, s.first_name",
            $sel_exam
        ));
    }
    ?>
    <div class="esm-card">
        <div class="esm-card-header"><h3>Exam Results Report</h3></div>
        <div class="esm-card-body">
            <div class="esm-form-group">
                <label>Select Exam</label>
                <select onchange="window.location.href='<?php echo admin_url('admin.php?page=esm-reports&type=exam_results&exam_id='); ?>'+this.value">
                    <?php foreach ($exams as $e): ?>
                    <option value="<?php echo $e->id; ?>" <?php echo $e->id == $sel_exam ? 'selected' : ''; ?>><?php echo esc_html($e->name . ' (' . $e->exam_type . ')'); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php if (!empty($exam_results)): ?>
            <table class="esm-table">
                <thead><tr><th>Student</th><th>Adm #</th><th>Subject</th><th>Marks</th><th>Grade</th></tr></thead>
                <tbody>
                <?php foreach ($exam_results as $r): ?>
                    <tr>
                        <td><?php echo esc_html($r->first_name . ' ' . $r->last_name); ?></td>
                        <td><?php echo esc_html($r->admission_number); ?></td>
                        <td><?php echo esc_html($r->subject_name); ?></td>
                        <td><?php echo $r->marks_obtained . '/' . $r->marks_total; ?></td>
                        <td><span class="esm-badge esm-badge-<?php echo in_array($r->grade, ['A','B']) ? 'success' : ($r->grade === 'C' ? 'info' : 'warning'); ?>"><?php echo esc_html($r->grade); ?></span></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php else: ?>
            <p style="text-align:center;color:#6b7280;padding:20px;">No results available for this exam.</p>
            <?php endif; ?>
        </div>
    </div>

    <?php else: ?>
    <!-- Reports Dashboard -->
    <div class="esm-stats-grid">
        <?php
        $active_students = $wpdb->get_var("SELECT COUNT(*) FROM {$pfx}esm_students WHERE status='Active'");
        $total_revenue = $wpdb->get_var("SELECT COALESCE(SUM(amount),0) FROM {$pfx}esm_fee_payments");
        $avg_attendance = $wpdb->get_var("SELECT COALESCE(AVG(CASE WHEN status='Present' THEN 100 ELSE 0 END),0) FROM {$pfx}esm_attendance WHERE date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)");
        $total_exams = $wpdb->get_var("SELECT COUNT(*) FROM {$pfx}esm_exams");
        ?>
        <div class="esm-stat-card"><div class="icon green"><span class="dashicons dashicons-groups"></span></div><div class="info"><h3><?php echo intval($active_students); ?></h3><p>Active Students</p></div></div>
        <div class="esm-stat-card"><div class="icon blue"><span class="dashicons dashicons-money-alt"></span></div><div class="info"><h3>$<?php echo number_format(floatval($total_revenue), 2); ?></h3><p>Total Revenue</p></div></div>
        <div class="esm-stat-card"><div class="icon yellow"><span class="dashicons dashicons-chart-bar"></span></div><div class="info"><h3><?php echo round(floatval($avg_attendance), 1); ?>%</h3><p>Avg Attendance (30d)</p></div></div>
        <div class="esm-stat-card"><div class="icon purple"><span class="dashicons dashicons-clipboard-list"></span></div><div class="info"><h3><?php echo intval($total_exams); ?></h3><p>Exams Conducted</p></div></div>
    </div>
    <div class="esm-grid-2">
        <div class="esm-card" style="cursor:pointer;" onclick="window.location.href='<?php echo admin_url('admin.php?page=esm-reports&type=students'); ?>'">
            <div class="esm-card-body" style="text-align:center;padding:40px;">
                <span class="dashicons dashicons-groups" style="font-size:40px;width:40px;height:40px;color:#1a5632;"></span>
                <h3>Student Report</h3><p>Enrollment, demographics, and class distribution</p>
            </div>
        </div>
        <div class="esm-card" style="cursor:pointer;" onclick="window.location.href='<?php echo admin_url('admin.php?page=esm-reports&type=fees'); ?>'">
            <div class="esm-card-body" style="text-align:center;padding:40px;">
                <span class="dashicons dashicons-money-alt" style="font-size:40px;width:40px;height:40px;color:#92400e;"></span>
                <h3>Fee Report</h3><p>Collection, outstanding balances, and scholarships</p>
            </div>
        </div>
        <div class="esm-card" style="cursor:pointer;" onclick="window.location.href='<?php echo admin_url('admin.php?page=esm-reports&type=attendance'); ?>'">
            <div class="esm-card-body" style="text-align:center;padding:40px;">
                <span class="dashicons dashicons-chart-bar" style="font-size:40px;width:40px;height:40px;color:#1e40af;"></span>
                <h3>Attendance Report</h3><p>Daily and monthly attendance statistics</p>
            </div>
        </div>
        <div class="esm-card" style="cursor:pointer;" onclick="window.location.href='<?php echo admin_url('admin.php?page=esm-reports&type=exam_results'); ?>'">
            <div class="esm-card-body" style="text-align:center;padding:40px;">
                <span class="dashicons dashicons-clipboard-list" style="font-size:40px;width:40px;height:40px;color:#5b21b6;"></span>
                <h3>Exam Results</h3><p>Performance analysis by class and subject</p>
            </div>
        </div>
    </div>
    <?php endif; ?>
</div>
