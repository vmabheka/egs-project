<?php if (!defined('ABSPATH')) exit; ?>
<div class="esm-wrap">
    <div class="esm-page-header">
        <div><h1>Students</h1><p>Manage student records</p></div>
        <div class="actions">
            <a href="<?php echo admin_url('admin.php?page=esm-students&action=add'); ?>" class="esm-btn esm-btn-primary">+ Add Student</a>
            <a href="<?php echo admin_url('admin.php?page=esm-students&action=bulk_import'); ?>" class="esm-btn esm-btn-secondary">Bulk Import</a>
        </div>
    </div>

    <?php if (isset($_GET['message'])): ?>
    <div class="esm-notice success"><?php echo esc_html(ucfirst(str_replace('_', ' ', $_GET['message']))); ?>
        <?php if (!empty($_GET['adm'])): ?> — Admission: <strong><?php echo esc_html($_GET['adm']); ?></strong><?php endif; ?>
    </div>
    <?php endif; ?>

    <!-- Filters -->
    <div class="esm-card" style="margin-bottom:20px;">
        <div class="esm-card-body">
            <form method="GET" style="display:flex;gap:12px;flex-wrap:wrap;align-items:center;">
                <input type="hidden" name="page" value="esm-students">
                <input type="text" name="search" placeholder="Search students..." value="<?php echo esc_attr($search); ?>" style="padding:8px 14px;border:1px solid #e5e7eb;border-radius:8px;min-width:200px;">
                <select name="class_id" style="padding:8px 14px;border:1px solid #e5e7eb;border-radius:8px;">
                    <option value="">All Classes</option>
                    <?php foreach ($classes as $c): ?><option value="<?php echo $c->id; ?>" <?php selected($class_filter, $c->id); ?>><?php echo esc_html($c->name); ?></option><?php endforeach; ?>
                </select>
                <select name="scholarship" style="padding:8px 14px;border:1px solid #e5e7eb;border-radius:8px;">
                    <option value="">All Classifications</option>
                    <option value="Regular" <?php selected($scholarship_filter, 'Regular'); ?>>Regular</option>
                    <option value="Staff Scholarship">Staff Scholarship</option>
                    <option value="Academic Scholarship">Academic Scholarship</option>
                    <option value="Sports Scholarship">Sports Scholarship</option>
                    <option value="Bursary">Bursary</option>
                    <option value="Orphan">Orphan</option>
                    <option value="Any">Any Scholarship</option>
                </select>
                <button type="submit" class="esm-btn esm-btn-primary">Filter</button>
            </form>
        </div>
    </div>

    <div class="esm-card">
        <table class="esm-table">
            <thead><tr><th>Adm #</th><th>Name</th><th>Gender</th><th>Class</th><th>Classification</th><th>Status</th><th>Actions</th></tr></thead>
            <tbody>
            <?php foreach ($students as $s): ?>
                <tr>
                    <td><strong><?php echo esc_html($s->admission_number); ?></strong></td>
                    <td><?php echo esc_html($s->first_name . ' ' . $s->last_name); ?></td>
                    <td><?php echo esc_html($s->gender ?: '-'); ?></td>
                    <td><?php echo esc_html($s->class_name ?: '-'); ?></td>
                    <td>
                        <?php if ($s->fee_classification !== 'Regular'): ?>
                            <span class="esm-badge esm-badge-info"><?php echo esc_html($s->fee_classification); ?></span>
                        <?php else: ?>
                            <span class="esm-badge esm-badge-success">Regular</span>
                        <?php endif; ?>
                    </td>
                    <td><span class="esm-badge esm-badge-success"><?php echo esc_html($s->status); ?></span></td>
                    <td>
                        <a href="<?php echo admin_url('admin.php?page=esm-students&action=view&id=' . $s->id); ?>" class="esm-btn esm-btn-sm esm-btn-secondary">View</a>
                        <a href="<?php echo admin_url('admin.php?page=esm-students&action=edit&id=' . $s->id); ?>" class="esm-btn esm-btn-sm esm-btn-secondary">Edit</a>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (empty($students)): ?>
                <tr><td colspan="7" style="text-align:center;padding:20px;color:#6b7280;">No students found.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php if ($total_pages > 1): ?>
    <div style="margin-top:16px;display:flex;gap:4px;justify-content:center;">
        <?php for ($i=1; $i<=$total_pages; $i++): ?>
            <?php if ($i == $page): ?>
                <span style="padding:8px 12px;background:#1a5632;color:#fff;border-radius:6px;"><?php echo $i; ?></span>
            <?php else: ?>
                <a href="<?php echo add_query_arg(['paged' => $i]); ?>" style="padding:8px 12px;border:1px solid #e5e7eb;border-radius:6px;text-decoration:none;color:#1a1a2e;"><?php echo $i; ?></a>
            <?php endif; ?>
        <?php endfor; ?>
    </div>
    <?php endif; ?>
</div>
