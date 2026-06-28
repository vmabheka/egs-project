<?php if (!defined('ABSPATH')) exit;
global $wpdb;
$pfx = $wpdb->prefix;
$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
$staff = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$pfx}esm_staff WHERE id=%d", $id));
if (!$staff) { echo '<div class="esm-notice error">Staff member not found.</div>'; return; }
$classes = $wpdb->get_results("SELECT * FROM {$pfx}esm_classes ORDER BY name");
$subjects = $wpdb->get_results("SELECT * FROM {$pfx}esm_subjects ORDER BY name");

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_admin_referer('esm_staff_edit_' . $id, 'esm_nonce');
    $wpdb->update("{$pfx}esm_staff", [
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
        'phone' => sanitize_text_field($_POST['phone'] ?? ''),
        'email' => sanitize_email($_POST['email'] ?? ''),
        'address' => sanitize_text_field($_POST['address'] ?? ''),
        'status' => sanitize_text_field($_POST['status'] ?? 'Active'),
        'salary' => floatval($_POST['salary'] ?? 0),
        'updated_at' => current_time('mysql'),
    ], ['id' => $id]);
    ESM_Helpers::log_sync('Staff', $id, 'UPDATE');
    echo '<div class="esm-notice success">Staff updated successfully!</div>';
    $staff = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$pfx}esm_staff WHERE id=%d", $id));
}
?>
<div class="esm-wrap">
    <div class="esm-page-header">
        <div><h1>Edit Staff</h1></div>
        <a href="<?php echo admin_url('admin.php?page=esm-staff&action=view&id=' . $id); ?>" class="esm-btn esm-btn-secondary">Cancel</a>
    </div>
    <div class="esm-card">
        <div class="esm-card-header"><h3>Edit: <?php echo esc_html($staff->first_name . ' ' . $staff->last_name); ?></h3></div>
        <div class="esm-card-body">
            <form method="POST">
                <?php wp_nonce_field('esm_staff_edit_' . $id, 'esm_nonce'); ?>
                <div class="esm-form-grid">
                    <div class="esm-form-group"><label>First Name *</label><input type="text" name="first_name" value="<?php echo esc_attr($staff->first_name); ?>" required></div>
                    <div class="esm-form-group"><label>Last Name *</label><input type="text" name="last_name" value="<?php echo esc_attr($staff->last_name); ?>" required></div>
                    <div class="esm-form-group"><label>Other Names</label><input type="text" name="other_names" value="<?php echo esc_attr($staff->other_names ?? ''); ?>"></div>
                    <div class="esm-form-group"><label>Gender</label><select name="gender"><option value="">Select</option><option value="Male" <?php echo $staff->gender === 'Male' ? 'selected' : ''; ?>>Male</option><option value="Female" <?php echo $staff->gender === 'Female' ? 'selected' : ''; ?>>Female</option></select></div>
                    <div class="esm-form-group"><label>Date of Birth</label><input type="date" name="date_of_birth" value="<?php echo esc_attr($staff->date_of_birth ?? ''); ?>"></div>
                    <div class="esm-form-group"><label>National ID</label><input type="text" name="national_id" value="<?php echo esc_attr($staff->national_id ?? ''); ?>"></div>
                    <div class="esm-form-group"><label>Qualification</label><input type="text" name="qualification" value="<?php echo esc_attr($staff->qualification ?? ''); ?>"></div>
                    <div class="esm-form-group"><label>Specialization</label><input type="text" name="specialization" value="<?php echo esc_attr($staff->specialization ?? ''); ?>"></div>
                    <div class="esm-form-group"><label>Department</label><input type="text" name="department" value="<?php echo esc_attr($staff->department ?? ''); ?>"></div>
                    <div class="esm-form-group"><label>Position</label><input type="text" name="position" value="<?php echo esc_attr($staff->position ?? 'Teacher'); ?>"></div>
                    <div class="esm-form-group"><label>Salary</label><input type="number" name="salary" step="0.01" value="<?php echo esc_attr($staff->salary ?? 0); ?>"></div>
                    <div class="esm-form-group"><label>Status</label><select name="status"><option value="Active" <?php echo $staff->status === 'Active' ? 'selected' : ''; ?>>Active</option><option value="Inactive" <?php echo $staff->status === 'Inactive' ? 'selected' : ''; ?>>Inactive</option><option value="On Leave" <?php echo $staff->status === 'On Leave' ? 'selected' : ''; ?>>On Leave</option></select></div>
                    <div class="esm-form-group"><label>Phone</label><input type="text" name="phone" value="<?php echo esc_attr($staff->phone ?? ''); ?>"></div>
                    <div class="esm-form-group"><label>Email</label><input type="email" name="email" value="<?php echo esc_attr($staff->email ?? ''); ?>"></div>
                </div>
                <div class="esm-form-group"><label>Address</label><input type="text" name="address" value="<?php echo esc_attr($staff->address ?? ''); ?>" style="width:100%;"></div>
                <p style="margin-top:16px;"><button type="submit" class="esm-btn esm-btn-primary">Update Staff</button></p>
            </form>
        </div>
    </div>
</div>
