<?php if (!defined('ABSPATH')) exit;
global $wpdb;
$pfx = $wpdb->prefix;
$search = isset($_GET['search']) ? sanitize_text_field($_GET['search']) : '';
$dept = isset($_GET['department']) ? sanitize_text_field($_GET['department']) : '';

$query = "SELECT * FROM {$pfx}esm_staff WHERE 1=1";
if ($search) $query .= $wpdb->prepare(" AND (first_name LIKE %s OR last_name LIKE %s OR employee_number LIKE %s)", '%' . $wpdb->esc_like($search) . '%', '%' . $wpdb->esc_like($search) . '%', '%' . $wpdb->esc_like($search) . '%');
if ($dept) $query .= $wpdb->prepare(" AND department=%s", $dept);
$query .= " ORDER BY last_name, first_name";

$staff = $wpdb->get_results($query);
$departments = $wpdb->get_col("SELECT DISTINCT department FROM {$pfx}esm_staff WHERE department != '' ORDER BY department");
$total = count($staff);
$active = count(array_filter($staff, function($s) { return $s->status === 'Active'; }));
?>
<div class="esm-wrap">
    <div class="esm-page-header">
        <div><h1>Staff Management</h1><p><?php echo $total; ?> staff members (<?php echo $active; ?> active)</p></div>
        <div class="actions">
            <a href="<?php echo admin_url('admin.php?page=esm-staff&action=add'); ?>" class="esm-btn esm-btn-primary">+ Add Staff</a>
            <a href="<?php echo admin_url('admin.php?page=esm-staff&action=bulk_import'); ?>" class="esm-btn esm-btn-secondary">Bulk Import</a>
        </div>
    </div>

    <div class="esm-card">
        <div class="esm-card-body">
            <form method="GET" style="display:flex;gap:12px;align-items:end;">
                <input type="hidden" name="page" value="esm-staff">
                <div class="esm-form-group" style="margin:0;"><input type="text" name="search" value="<?php echo esc_attr($search); ?>" placeholder="Search name or emp #..." style="width:250px;"></div>
                <div class="esm-form-group" style="margin:0;">
                    <select name="department" style="width:180px;">
                        <option value="">All Departments</option>
                        <?php foreach ($departments as $d): ?>
                        <option value="<?php echo esc_attr($d); ?>" <?php echo $dept === $d ? 'selected' : ''; ?>><?php echo esc_html($d); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button type="submit" class="esm-btn esm-btn-primary esm-btn-sm">Filter</button>
                <a href="<?php echo admin_url('admin.php?page=esm-staff'); ?>" class="esm-btn esm-btn-secondary esm-btn-sm">Reset</a>
            </form>
        </div>
    </div>

    <div class="esm-card">
        <table class="esm-table">
            <thead><tr><th>Emp #</th><th>Name</th><th>Department</th><th>Position</th><th>Phone</th><th>Status</th><th>Actions</th></tr></thead>
            <tbody>
            <?php foreach ($staff as $s): ?>
            <tr>
                <td><strong><?php echo esc_html($s->employee_number); ?></strong></td>
                <td><a href="<?php echo admin_url('admin.php?page=esm-staff&action=view&id=' . $s->id); ?>"><?php echo esc_html($s->first_name . ' ' . $s->last_name); ?></a></td>
                <td><?php echo esc_html($s->department ?: '-'); ?></td>
                <td><?php echo esc_html($s->position ?: '-'); ?></td>
                <td><?php echo esc_html($s->phone ?: '-'); ?></td>
                <td><span class="esm-badge esm-badge-<?php echo $s->status === 'Active' ? 'success' : 'warning'; ?>"><?php echo esc_html($s->status); ?></span></td>
                <td>
                    <a href="<?php echo admin_url('admin.php?page=esm-staff&action=view&id=' . $s->id); ?>" class="esm-btn esm-btn-sm esm-btn-secondary">View</a>
                    <a href="<?php echo admin_url('admin.php?page=esm-staff&action=edit&id=' . $s->id); ?>" class="esm-btn esm-btn-sm esm-btn-primary">Edit</a>
                </td>
            </tr>
            <?php endforeach; ?>
            <?php if (empty($staff)): ?>
            <tr><td colspan="7" style="text-align:center;color:#6b7280;padding:20px;">No staff members found.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
