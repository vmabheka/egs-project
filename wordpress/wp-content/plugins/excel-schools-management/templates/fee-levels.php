<?php if (!defined('ABSPATH')) exit;
global $wpdb;
$action = isset($_GET['action']) ? sanitize_text_field($_GET['action']) : 'list';
$edit_id = isset($_GET['id']) ? intval($_GET['id']) : 0;
?>
<div class="esm-wrap">
    <div class="esm-page-header">
        <div><h1>Fee Levels</h1><p>ECD, Junior (Grade 1–7), O Level (Form 1–4), A Level (Form 5–6)</p></div>
        <div class="actions">
            <a href="<?php echo admin_url('admin.php?page=esm-fee-levels&action=add'); ?>" class="esm-btn esm-btn-primary">+ Add Fee Level</a>
        </div>
    </div>

    <?php if (isset($_GET['message'])): ?>
    <div class="esm-notice success"><?php echo esc_html(ucfirst($_GET['message'])); ?></div>
    <?php endif; ?>

    <?php if ($action === 'add'): ?>
    <div class="esm-card">
        <div class="esm-card-header"><h3>Add Fee Level</h3></div>
        <div class="esm-card-body">
            <form method="POST" action="<?php echo admin_url('admin.php?page=esm-fee-levels&action=add'); ?>">
                <?php wp_nonce_field('esm_fee_level_add', 'esm_nonce'); ?>
                <div class="esm-form-grid">
                    <div class="esm-form-group"><label>Level Name *</label>
                        <select name="name" required>
                            <option value="">Select</option>
                            <option value="ECD">ECD</option><option value="Junior">Junior</option>
                            <option value="O Level">O Level</option><option value="A Level">A Level</option>
                        </select>
                    </div>
                    <div class="esm-form-group"><label>Code *</label><input type="text" name="code" required placeholder="e.g., ECD, JNR, OLV, ALV"></div>
                </div>
                <div class="esm-form-group"><label>Description</label><input type="text" name="description" style="width:100%;" placeholder="e.g., Junior School (Grade 1 to Grade 7)"></div>
                <h4 style="margin:16px 0 12px;">Fee Components (USD/term)</h4>
                <div class="esm-form-grid">
                    <div class="esm-form-group"><label>Tuition</label><input type="number" name="tuition" step="0.01" value="0"></div>
                    <div class="esm-form-group"><label>Boarding</label><input type="number" name="boarding" step="0.01" value="0"></div>
                    <div class="esm-form-group"><label>Transport</label><input type="number" name="transport" step="0.01" value="0"></div>
                    <div class="esm-form-group"><label>Lunch</label><input type="number" name="lunch" step="0.01" value="0"></div>
                    <div class="esm-form-group"><label>Library</label><input type="number" name="library" step="0.01" value="0"></div>
                    <div class="esm-form-group"><label>Technology</label><input type="number" name="technology" step="0.01" value="0"></div>
                    <div class="esm-form-group"><label>Sports</label><input type="number" name="sports" step="0.01" value="0"></div>
                    <div class="esm-form-group"><label>Other</label><input type="number" name="other" step="0.01" value="0"></div>
                </div>
                <p style="margin-top:16px;"><button type="submit" class="esm-btn esm-btn-primary">Create Fee Level</button></p>
            </form>
        </div>
    </div>

    <?php elseif ($action === 'edit' && $edit_id):
        $fl = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}esm_fee_levels WHERE id=%d", $edit_id));
    ?>
    <div class="esm-card">
        <div class="esm-card-header"><h3>Edit Fee Level: <?php echo esc_html($fl->name); ?></h3></div>
        <div class="esm-card-body">
            <form method="POST" action="<?php echo admin_url('admin.php?page=esm-fee-levels&action=edit&id=' . $edit_id); ?>">
                <?php wp_nonce_field('esm_fee_level_edit_' . $edit_id, 'esm_nonce'); ?>
                <input type="hidden" name="id" value="<?php echo $edit_id; ?>">
                <div class="esm-form-grid">
                    <div class="esm-form-group"><label>Level Name *</label><input type="text" name="name" value="<?php echo esc_attr($fl->name); ?>" required></div>
                    <div class="esm-form-group"><label>Code *</label><input type="text" name="code" value="<?php echo esc_attr($fl->code); ?>" required></div>
                </div>
                <div class="esm-form-group"><label>Description</label><input type="text" name="description" value="<?php echo esc_attr($fl->description); ?>" style="width:100%;"></div>
                <div class="esm-form-grid">
                    <div class="esm-form-group"><label>Tuition</label><input type="number" name="tuition" step="0.01" value="<?php echo $fl->tuition; ?>"></div>
                    <div class="esm-form-group"><label>Boarding</label><input type="number" name="boarding" step="0.01" value="<?php echo $fl->boarding; ?>"></div>
                    <div class="esm-form-group"><label>Transport</label><input type="number" name="transport" step="0.01" value="<?php echo $fl->transport; ?>"></div>
                    <div class="esm-form-group"><label>Lunch</label><input type="number" name="lunch" step="0.01" value="<?php echo $fl->lunch; ?>"></div>
                    <div class="esm-form-group"><label>Library</label><input type="number" name="library" step="0.01" value="<?php echo $fl->library_fee; ?>"></div>
                    <div class="esm-form-group"><label>Technology</label><input type="number" name="technology" step="0.01" value="<?php echo $fl->technology; ?>"></div>
                    <div class="esm-form-group"><label>Sports</label><input type="number" name="sports" step="0.01" value="<?php echo $fl->sports; ?>"></div>
                    <div class="esm-form-group"><label>Other</label><input type="number" name="other" step="0.01" value="<?php echo $fl->other_fee; ?>"></div>
                </div>
                <p style="margin-top:16px;"><button type="submit" class="esm-btn esm-btn-primary">Update Fee Level</button></p>
            </form>
        </div>
    </div>

    <?php else: ?>
    <!-- Fee Levels Table -->
    <div class="esm-card">
        <table class="esm-table">
            <thead><tr><th>Level</th><th>Code</th><th>Description</th><th>Tuition</th><th>Boarding</th><th>Transport</th><th>Total</th><th>Actions</th></tr></thead>
            <tbody>
            <?php foreach ($levels as $fl): ?>
                <tr>
                    <td><strong><?php echo esc_html($fl->name); ?></strong></td>
                    <td><span class="esm-badge esm-badge-info"><?php echo esc_html($fl->code); ?></span></td>
                    <td><?php echo esc_html($fl->description ?: '-'); ?></td>
                    <td>$<?php echo number_format($fl->tuition, 2); ?></td>
                    <td>$<?php echo number_format($fl->boarding, 2); ?></td>
                    <td>$<?php echo number_format($fl->transport, 2); ?></td>
                    <td><strong>$<?php echo number_format($fl->total, 2); ?></strong></td>
                    <td>
                        <a href="<?php echo admin_url('admin.php?page=esm-fee-levels&action=edit&id=' . $fl->id); ?>" class="esm-btn esm-btn-sm esm-btn-secondary">Edit</a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <div class="esm-card" style="margin-top:20px;">
        <div class="esm-card-header"><h3>Level Mapping Reference</h3></div>
        <div class="esm-card-body">
            <table class="esm-table">
                <thead><tr><th>Fee Level</th><th>Classes</th><th>Auto-Subjects</th></tr></thead>
                <tbody>
                    <tr><td><strong>ECD</strong></td><td>ECD A, ECD B</td><td>Shona, English, Maths, Science & Technology, Social Science, PE & Arts</td></tr>
                    <tr><td><strong>Junior</strong></td><td>Grade 1 – Grade 7</td><td>Shona, English, Maths, Science & Technology, Social Science, PE & Arts</td></tr>
                    <tr><td><strong>O Level</strong></td><td>Form 1 – Form 4</td><td>Secondary subjects (configurable)</td></tr>
                    <tr><td><strong>A Level</strong></td><td>Form 5 – Form 6</td><td>Secondary subjects (configurable)</td></tr>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>
</div>
