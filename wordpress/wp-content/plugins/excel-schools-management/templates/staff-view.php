<?php if (!defined('ABSPATH')) exit;
global $wpdb;
$pfx = $wpdb->prefix;
$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
$staff = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$pfx}esm_staff WHERE id=%d", $id));
if (!$staff) { echo '<div class="esm-notice error">Staff member not found.</div>'; return; }
$subjects = $wpdb->get_results($wpdb->prepare("SELECT ss.*, sub.name as subject_name, c.name as class_name FROM {$pfx}esm_staff_subjects ss LEFT JOIN {$pfx}esm_subjects sub ON ss.subject_id=sub.id LEFT JOIN {$pfx}esm_classes c ON ss.class_id=c.id WHERE ss.staff_id=%d", $id));
$attendances = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$pfx}esm_staff_attendance WHERE staff_id=%d ORDER BY date DESC LIMIT 30", $id));
?>
<div class="esm-wrap">
    <div class="esm-page-header">
        <div><h1>Staff Details</h1></div>
        <div class="actions">
            <a href="<?php echo admin_url('admin.php?page=esm-staff&action=edit&id=' . $id); ?>" class="esm-btn esm-btn-primary">Edit</a>
            <a href="<?php echo admin_url('admin.php?page=esm-staff'); ?>" class="esm-btn esm-btn-secondary">Back to List</a>
        </div>
    </div>

    <div class="esm-card">
        <div class="card-body" style="padding:24px;">
            <div style="display:flex;gap:24px;align-items:start;">
                <?php if ($staff->photo): ?>
                <img src="<?php echo esc_url($staff->photo); ?>" style="width:100px;height:100px;border-radius:12px;object-fit:cover;border:2px solid #e5e7eb;">
                <?php else: ?>
                <div style="width:100px;height:100px;border-radius:12px;background:#f0f2f5;display:flex;align-items:center;justify-content:center;font-size:36px;color:#6b7280;"><?php echo strtoupper(substr($staff->first_name,0,1) . substr($staff->last_name,0,1)); ?></div>
                <?php endif; ?>
                <div>
                    <h2 style="margin:0;"><?php echo esc_html($staff->first_name . ' ' . $staff->last_name); ?></h2>
                    <p style="color:#6b7280;"><?php echo esc_html($staff->position . ' — ' . $staff->department); ?></p>
                    <p><span class="esm-badge esm-badge-info"><?php echo esc_html($staff->employee_number); ?></span> <span class="esm-badge esm-badge-<?php echo $staff->status === 'Active' ? 'success' : 'warning'; ?>"><?php echo esc_html($staff->status); ?></span></p>
                </div>
            </div>
        </div>
    </div>

    <div class="esm-grid-2">
        <div class="esm-card">
            <div class="esm-card-header"><h3>Personal Information</h3></div>
            <div class="esm-card-body">
                <table class="esm-table">
                    <tr><td style="width:40%;color:#6b7280;">Full Name</td><td><strong><?php echo esc_html($staff->first_name . ' ' . $staff->last_name . ($staff->other_names ? ' ' . $staff->other_names : '')); ?></strong></td></tr>
                    <tr><td style="color:#6b7280;">Gender</td><td><?php echo esc_html($staff->gender ?: '-'); ?></td></tr>
                    <tr><td style="color:#6b7280;">Date of Birth</td><td><?php echo $staff->date_of_birth ?: '-'; ?></td></tr>
                    <tr><td style="color:#6b7280;">National ID</td><td><?php echo esc_html($staff->national_id ?: '-'); ?></td></tr>
                    <tr><td style="color:#6b7280;">Phone</td><td><?php echo esc_html($staff->phone ?: '-'); ?></td></tr>
                    <tr><td style="color:#6b7280;">Email</td><td><?php echo esc_html($staff->email ?: '-'); ?></td></tr>
                    <tr><td style="color:#6b7280;">Address</td><td><?php echo esc_html($staff->address ?: '-'); ?></td></tr>
                </table>
            </div>
        </div>
        <div class="esm-card">
            <div class="esm-card-header"><h3>Employment Details</h3></div>
            <div class="esm-card-body">
                <table class="esm-table">
                    <tr><td style="width:40%;color:#6b7280;">Employee Number</td><td><strong><?php echo esc_html($staff->employee_number); ?></strong></td></tr>
                    <tr><td style="color:#6b7280;">Position</td><td><?php echo esc_html($staff->position ?: '-'); ?></td></tr>
                    <tr><td style="color:#6b7280;">Department</td><td><?php echo esc_html($staff->department ?: '-'); ?></td></tr>
                    <tr><td style="color:#6b7280;">Qualification</td><td><?php echo esc_html($staff->qualification ?: '-'); ?></td></tr>
                    <tr><td style="color:#6b7280;">Specialization</td><td><?php echo esc_html($staff->specialization ?: '-'); ?></td></tr>
                    <tr><td style="color:#6b7280;">Employment Date</td><td><?php echo $staff->employment_date ?: '-'; ?></td></tr>
                    <tr><td style="color:#6b7280;">Salary</td><td><?php echo $staff->salary ? '$' . number_format(floatval($staff->salary), 2) : '-'; ?></td></tr>
                </table>
            </div>
        </div>
    </div>

    <?php if (!empty($subjects)): ?>
    <div class="esm-card" style="margin-top:20px;">
        <div class="esm-card-header"><h3>Subject Assignments</h3></div>
        <div class="esm-card-body">
            <table class="esm-table">
                <thead><tr><th>Subject</th><th>Class</th></tr></thead>
                <tbody>
                <?php foreach ($subjects as $sa): ?>
                <tr><td><?php echo esc_html($sa->subject_name ?: '-'); ?></td><td><?php echo esc_html($sa->class_name ?: '-'); ?></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>
</div>
