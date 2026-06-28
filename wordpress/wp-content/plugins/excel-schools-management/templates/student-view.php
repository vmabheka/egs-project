<?php if (!defined('ABSPATH')) exit;
global $wpdb;
$pfx = $wpdb->prefix;
$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
$student = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$pfx}esm_students WHERE id=%d", $id));
if (!$student) { echo '<div class="esm-notice error">Student not found.</div>'; return; }
$class = $student->class_id ? $wpdb->get_row($wpdb->prepare("SELECT * FROM {$pfx}esm_classes WHERE id=%d", $student->class_id)) : null;
$level = $class ? $class->level : '';
$fl_name = ESM_Helpers::get_fee_level_name($level);
$fee_level = $fl_name ? $wpdb->get_row($wpdb->prepare("SELECT * FROM {$pfx}esm_fee_levels WHERE name=%s", $fl_name)) : null;
$total_due = $fee_level ? floatval($fee_level->total) : 0;
$multiplier = ESM_Helpers::effective_fee_multiplier($student);
$net_due = $total_due * $multiplier;
$total_paid = floatval($wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(amount),0) FROM {$pfx}esm_fee_payments WHERE student_id=%d", $id)));
$balance = $net_due - $total_paid;
$attendances = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$pfx}esm_attendance WHERE student_id=%d ORDER BY date DESC LIMIT 30", $id));
$results = $wpdb->get_results($wpdb->prepare("SELECT er.*, sub.name as subject_name FROM {$pfx}esm_exam_results er LEFT JOIN {$pfx}esm_subjects sub ON er.subject_id=sub.id WHERE er.student_id=%d ORDER BY er.id DESC", $id));
$payments = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$pfx}esm_fee_payments WHERE student_id=%d ORDER BY payment_date DESC", $id));
$parents = $wpdb->get_results($wpdb->prepare("SELECT p.* FROM {$pfx}esm_parents p JOIN {$pfx}esm_student_parent sp ON p.id=sp.parent_id WHERE sp.student_id=%d", $id));
?>
<div class="esm-wrap">
    <div class="esm-page-header">
        <div><h1>Student Details</h1></div>
        <div class="actions">
            <a href="<?php echo admin_url('admin.php?page=esm-students&action=edit&id=' . $id); ?>" class="esm-btn esm-btn-primary">Edit</a>
            <a href="<?php echo admin_url('admin.php?page=esm-students'); ?>" class="esm-btn esm-btn-secondary">Back to List</a>
        </div>
    </div>

    <div class="esm-card">
        <div class="card-body" style="padding:24px;">
            <div style="display:flex;gap:24px;align-items:start;">
                <?php if ($student->photo): ?>
                <img src="<?php echo esc_url($student->photo); ?>" style="width:100px;height:100px;border-radius:12px;object-fit:cover;border:2px solid #e5e7eb;">
                <?php else: ?>
                <div style="width:100px;height:100px;border-radius:12px;background:#f0f2f5;display:flex;align-items:center;justify-content:center;font-size:36px;color:#6b7280;"><?php echo strtoupper(substr($student->first_name,0,1) . substr($student->last_name,0,1)); ?></div>
                <?php endif; ?>
                <div>
                    <h2 style="margin:0;"><?php echo esc_html($student->first_name . ' ' . $student->last_name); ?></h2>
                    <p style="color:#6b7280;"><?php echo esc_html(($class ? $class->name : 'No Class') . ' — ' . ($fl_name ?: 'No Level')); ?></p>
                    <p><span class="esm-badge esm-badge-info"><?php echo esc_html($student->admission_number); ?></span> <span class="esm-badge esm-badge-<?php echo $student->status === 'Active' ? 'success' : 'warning'; ?>"><?php echo esc_html($student->status); ?></span> <span class="esm-badge esm-badge-<?php echo $student->fee_classification === 'Regular' ? 'success' : 'warning'; ?>"><?php echo esc_html($student->fee_classification); ?></span></p>
                </div>
            </div>
        </div>
    </div>

    <div class="esm-grid-2">
        <div class="esm-card">
            <div class="esm-card-header"><h3>Personal Information</h3></div>
            <div class="esm-card-body">
                <table class="esm-table">
                    <tr><td style="width:40%;color:#6b7280;">Full Name</td><td><strong><?php echo esc_html($student->first_name . ' ' . $student->last_name); ?></strong></td></tr>
                    <tr><td style="color:#6b7280;">Gender</td><td><?php echo esc_html($student->gender ?: '-'); ?></td></tr>
                    <tr><td style="color:#6b7280;">Date of Birth</td><td><?php echo $student->date_of_birth ?: '-'; ?></td></tr>
                    <tr><td style="color:#6b7280;">National ID</td><td><?php echo esc_html($student->national_id ?: '-'); ?></td></tr>
                    <tr><td style="color:#6b7280;">Admission Date</td><td><?php echo $student->admission_date ?: '-'; ?></td></tr>
                    <tr><td style="color:#6b7280;">Previous School</td><td><?php echo esc_html($student->previous_school ?: '-'); ?></td></tr>
                    <tr><td style="color:#6b7280;">Phone</td><td><?php echo esc_html($student->phone ?: '-'); ?></td></tr>
                    <tr><td style="color:#6b7280;">Email</td><td><?php echo esc_html($student->email ?: '-'); ?></td></tr>
                    <tr><td style="color:#6b7280;">Address</td><td><?php echo esc_html(trim(($student->address ?? '') . ', ' . ($student->city ?? '') . ', ' . ($student->province ?? ''), ', ') ?: '-'); ?></td></tr>
                </table>
            </div>
        </div>
        <div class="esm-card">
            <div class="esm-card-header"><h3>Fee Information</h3></div>
            <div class="esm-card-body">
                <table class="esm-table">
                    <tr><td style="width:40%;color:#6b7280;">Fee Level</td><td><?php echo esc_html($fl_name ?: 'N/A'); ?></td></tr>
                    <tr><td style="color:#6b7280;">Classification</td><td><strong><?php echo esc_html($student->fee_classification); ?></strong></td></tr>
                    <tr><td style="color:#6b7280;">Scholarship Type</td><td><?php echo esc_html($student->scholarship_type ?: 'None'); ?></td></tr>
                    <?php if ($student->scholarship_type === 'Partial'): ?>
                    <tr><td style="color:#6b7280;">Scholarship %</td><td><?php echo $student->scholarship_percentage; ?>%</td></tr>
                    <?php endif; ?>
                    <tr><td style="color:#6b7280;">Total Due</td><td>$<?php echo number_format($total_due, 2); ?></td></tr>
                    <tr><td style="color:#6b7280;">Net Due (after scholarship)</td><td>$<?php echo number_format($net_due, 2); ?></td></tr>
                    <tr><td style="color:#6b7280;">Total Paid</td><td style="color:#065f46;font-weight:600;">$<?php echo number_format($total_paid, 2); ?></td></tr>
                    <tr><td style="color:#6b7280;"><strong>Balance</strong></td><td style="font-weight:700;color:<?php echo $balance > 0 ? '#991b1b' : '#065f46'; ?>;">$<?php echo number_format($balance, 2); ?></td></tr>
                </table>
            </div>
        </div>
    </div>

    <?php if (!empty($parents)): ?>
    <div class="esm-card" style="margin-top:20px;">
        <div class="esm-card-header"><h3>Parents/Guardians</h3></div>
        <div class="esm-card-body">
            <table class="esm-table">
                <thead><tr><th>Name</th><th>Relationship</th><th>Phone</th><th>Email</th></tr></thead>
                <tbody>
                <?php foreach ($parents as $p): ?>
                <tr><td><strong><?php echo esc_html($p->first_name . ' ' . $p->last_name); ?></strong></td><td><?php echo esc_html($p->relationship ?: '-'); ?></td><td><?php echo esc_html($p->phone ?: '-'); ?></td><td><?php echo esc_html($p->email ?: '-'); ?></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>

    <?php if (!empty($results)): ?>
    <div class="esm-card" style="margin-top:20px;">
        <div class="esm-card-header"><h3>Exam Results</h3></div>
        <div class="esm-card-body">
            <table class="esm-table">
                <thead><tr><th>Subject</th><th>Marks</th><th>Grade</th><th>Remarks</th></tr></thead>
                <tbody>
                <?php foreach ($results as $r): ?>
                <tr><td><?php echo esc_html($r->subject_name); ?></td><td><?php echo $r->marks_obtained . '/' . $r->marks_total; ?></td><td><span class="esm-badge esm-badge-<?php echo in_array($r->grade, ['A','B']) ? 'success' : 'warning'; ?>"><?php echo esc_html($r->grade); ?></span></td><td><?php echo esc_html($r->remarks ?: '-'); ?></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>

    <?php if (!empty($payments)): ?>
    <div class="esm-card" style="margin-top:20px;">
        <div class="esm-card-header"><h3>Payment History</h3></div>
        <div class="esm-card-body">
            <table class="esm-table">
                <thead><tr><th>Receipt</th><th>Date</th><th>Amount</th><th>Method</th></tr></thead>
                <tbody>
                <?php foreach ($payments as $p): ?>
                <tr><td><?php echo esc_html($p->receipt_number); ?></td><td><?php echo $p->payment_date; ?></td><td style="font-weight:600;color:#065f46;">$<?php echo number_format(floatval($p->amount), 2); ?></td><td><?php echo esc_html($p->payment_method ?: '-'); ?></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>
</div>
