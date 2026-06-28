<?php if (!defined('ABSPATH')) exit;
global $wpdb;
$pfx = $wpdb->prefix;
$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
$student = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$pfx}esm_students WHERE id=%d", $id));
if (!$student) { echo '<div class="esm-notice error">Student not found.</div>'; return; }
$classes = $wpdb->get_results("SELECT * FROM {$pfx}esm_classes ORDER BY name");
$staff_list = $wpdb->get_results("SELECT * FROM {$pfx}esm_staff WHERE status='Active' ORDER BY last_name");
$fee_levels = $wpdb->get_results("SELECT * FROM {$pfx}esm_fee_levels ORDER BY id");

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_admin_referer('esm_student_edit_' . $id, 'esm_nonce');
    $wpdb->update("{$pfx}esm_students", [
        'first_name' => sanitize_text_field($_POST['first_name']),
        'last_name' => sanitize_text_field($_POST['last_name']),
        'other_names' => sanitize_text_field($_POST['other_names'] ?? ''),
        'date_of_birth' => sanitize_text_field($_POST['date_of_birth'] ?? ''),
        'gender' => sanitize_text_field($_POST['gender'] ?? ''),
        'national_id' => sanitize_text_field($_POST['national_id'] ?? ''),
        'class_id' => intval($_POST['class_id'] ?? 0) ?: null,
        'phone' => sanitize_text_field($_POST['phone'] ?? ''),
        'email' => sanitize_email($_POST['email'] ?? ''),
        'address' => sanitize_text_field($_POST['address'] ?? ''),
        'city' => sanitize_text_field($_POST['city'] ?? ''),
        'province' => sanitize_text_field($_POST['province'] ?? ''),
        'medical_info' => sanitize_textarea_field($_POST['medical_info'] ?? ''),
        'fee_classification' => sanitize_text_field($_POST['fee_classification'] ?? 'Regular'),
        'scholarship_type' => sanitize_text_field($_POST['scholarship_type'] ?? 'None'),
        'scholarship_percentage' => floatval($_POST['scholarship_percentage'] ?? 0),
        'scholarship_sponsor' => sanitize_text_field($_POST['scholarship_sponsor'] ?? ''),
        'scholarship_staff_id' => intval($_POST['scholarship_staff_id'] ?? 0) ?: null,
        'scholarship_notes' => sanitize_textarea_field($_POST['scholarship_notes'] ?? ''),
        'status' => sanitize_text_field($_POST['status'] ?? 'Active'),
        'updated_at' => current_time('mysql'),
    ], ['id' => $id]);
    ESM_Helpers::log_sync('Student', $id, 'UPDATE');
    echo '<div class="esm-notice success">Student updated successfully!</div>';
    $student = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$pfx}esm_students WHERE id=%d", $id));
}
?>
<div class="esm-wrap">
    <div class="esm-page-header">
        <div><h1>Edit Student</h1></div>
        <a href="<?php echo admin_url('admin.php?page=esm-students&action=view&id=' . $id); ?>" class="esm-btn esm-btn-secondary">Cancel</a>
    </div>
    <div class="esm-card">
        <div class="esm-card-header"><h3>Edit: <?php echo esc_html($student->first_name . ' ' . $student->last_name); ?> (<?php echo esc_html($student->admission_number); ?>)</h3></div>
        <div class="esm-card-body">
            <form method="POST" enctype="multipart/form-data">
                <?php wp_nonce_field('esm_student_edit_' . $id, 'esm_nonce'); ?>
                <div class="esm-form-grid">
                    <div class="esm-form-group"><label>First Name *</label><input type="text" name="first_name" value="<?php echo esc_attr($student->first_name); ?>" required></div>
                    <div class="esm-form-group"><label>Last Name *</label><input type="text" name="last_name" value="<?php echo esc_attr($student->last_name); ?>" required></div>
                    <div class="esm-form-group"><label>Other Names</label><input type="text" name="other_names" value="<?php echo esc_attr($student->other_names ?? ''); ?>"></div>
                    <div class="esm-form-group"><label>Gender</label><select name="gender"><option value="">Select</option><option value="Male" <?php echo $student->gender === 'Male' ? 'selected' : ''; ?>>Male</option><option value="Female" <?php echo $student->gender === 'Female' ? 'selected' : ''; ?>>Female</option></select></div>
                    <div class="esm-form-group"><label>Date of Birth</label><input type="date" name="date_of_birth" value="<?php echo esc_attr($student->date_of_birth ?? ''); ?>"></div>
                    <div class="esm-form-group"><label>National ID</label><input type="text" name="national_id" value="<?php echo esc_attr($student->national_id ?? ''); ?>"></div>
                    <div class="esm-form-group"><label>Class</label><select name="class_id"><option value="">Select Class</option><?php foreach ($classes as $c): ?><option value="<?php echo $c->id; ?>" <?php echo $student->class_id == $c->id ? 'selected' : ''; ?>><?php echo esc_html($c->name . ' (' . ($c->level ?: '') . ')'); ?></option><?php endforeach; ?></select></div>
                    <div class="esm-form-group"><label>Status</label><select name="status"><option value="Active" <?php echo $student->status === 'Active' ? 'selected' : ''; ?>>Active</option><option value="Inactive" <?php echo $student->status === 'Inactive' ? 'selected' : ''; ?>>Inactive</option><option value="Graduated" <?php echo $student->status === 'Graduated' ? 'selected' : ''; ?>>Graduated</option><option value="Transferred" <?php echo $student->status === 'Transferred' ? 'selected' : ''; ?>>Transferred</option></select></div>
                    <div class="esm-form-group"><label>Phone</label><input type="text" name="phone" value="<?php echo esc_attr($student->phone ?? ''); ?>"></div>
                    <div class="esm-form-group"><label>Email</label><input type="email" name="email" value="<?php echo esc_attr($student->email ?? ''); ?>"></div>
                </div>
                <div class="esm-form-grid">
                    <div class="esm-form-group"><label>Address</label><input type="text" name="address" value="<?php echo esc_attr($student->address ?? ''); ?>"></div>
                    <div class="esm-form-group"><label>City</label><input type="text" name="city" value="<?php echo esc_attr($student->city ?? ''); ?>"></div>
                    <div class="esm-form-group"><label>Province</label><input type="text" name="province" value="<?php echo esc_attr($student->province ?? ''); ?>"></div>
                </div>
                <div class="esm-form-group"><label>Medical Info</label><textarea name="medical_info" rows="2"><?php echo esc_textarea($student->medical_info ?? ''); ?></textarea></div>
                <h4 style="margin:16px 0 8px;">Scholarship / Fee Classification</h4>
                <div class="esm-form-grid">
                    <div class="esm-form-group"><label>Fee Classification</label><select name="fee_classification" id="esm-fee-classification"><option value="Regular" <?php echo $student->fee_classification === 'Regular' ? 'selected' : ''; ?>>Regular</option><option value="Staff Scholarship" <?php echo $student->fee_classification === 'Staff Scholarship' ? 'selected' : ''; ?>>Staff Scholarship</option><option value="Academic Scholarship" <?php echo $student->fee_classification === 'Academic Scholarship' ? 'selected' : ''; ?>>Academic Scholarship</option><option value="Sports Scholarship" <?php echo $student->fee_classification === 'Sports Scholarship' ? 'selected' : ''; ?>>Sports Scholarship</option><option value="Bursary" <?php echo $student->fee_classification === 'Bursary' ? 'selected' : ''; ?>>Bursary</option><option value="Orphan" <?php echo $student->fee_classification === 'Orphan' ? 'selected' : ''; ?>>Orphan</option></select></div>
                    <div class="esm-form-group" id="esm-scholarship-type-group" style="display:<?php echo $student->fee_classification !== 'Regular' ? 'block' : 'none'; ?>;"><label>Scholarship Type</label><select name="scholarship_type"><option value="None" <?php echo $student->scholarship_type === 'None' ? 'selected' : ''; ?>>None</option><option value="Full" <?php echo $student->scholarship_type === 'Full' ? 'selected' : ''; ?>>Full</option><option value="Partial" <?php echo $student->scholarship_type === 'Partial' ? 'selected' : ''; ?>>Partial</option></select></div>
                    <div class="esm-form-group" id="esm-scholarship-percentage-group" style="display:<?php echo $student->scholarship_type === 'Partial' ? 'block' : 'none'; ?>;"><label>Scholarship %</label><input type="number" name="scholarship_percentage" min="0" max="100" value="<?php echo esc_attr($student->scholarship_percentage ?? 0); ?>"></div>
                    <div class="esm-form-group" id="esm-staff-link-group" style="display:<?php echo $student->fee_classification === 'Staff Scholarship' ? 'block' : 'none'; ?>;"><label>Linked Staff</label><select name="scholarship_staff_id"><option value="">Select Staff</option><?php foreach ($staff_list as $st): ?><option value="<?php echo $st->id; ?>" <?php echo $student->scholarship_staff_id == $st->id ? 'selected' : ''; ?>><?php echo esc_html($st->first_name . ' ' . $st->last_name . ' (' . $st->employee_number . ')'); ?></option><?php endforeach; ?></select></div>
                </div>
                <p style="margin-top:16px;"><button type="submit" class="esm-btn esm-btn-primary">Update Student</button></p>
            </form>
        </div>
    </div>
</div>
<script>
jQuery(document).ready(function($) {
    $('#esm-fee-classification').on('change', function() {
        var val = $(this).val();
        $('#esm-scholarship-type-group').toggle(val !== 'Regular');
        $('#esm-staff-link-group').toggle(val === 'Staff Scholarship');
        if (val === 'Orphan') {
            $('select[name="scholarship_type"]').val('Full');
            $('input[name="scholarship_percentage"]').val('100');
        }
    });
    $('select[name="scholarship_type"]').on('change', function() {
        $('#esm-scholarship-percentage-group').toggle($(this).val() === 'Partial');
    });
});
</script>
