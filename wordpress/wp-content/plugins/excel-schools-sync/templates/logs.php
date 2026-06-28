<?php if (!defined('ABSPATH')) exit; ?>
<div class="esm-wrap">
    <div class="esm-page-header"><div><h1>Sync Logs</h1></div></div>
    <div class="esm-card">
        <div class="esm-card-body">
            <table class="esm-table">
                <thead><tr><th>ID</th><th>Entity</th><th>Entity ID</th><th>Action</th><th>Status</th><th>Timestamp</th><th>Snapshot</th></tr></thead>
                <tbody>
                <?php foreach ($logs as $l): ?>
                    <tr>
                        <td><?php echo $l->id; ?></td>
                        <td><strong><?php echo esc_html($l->entity_type); ?></strong></td>
                        <td><?php echo $l->entity_id; ?></td>
                        <td><?php echo esc_html($l->action); ?></td>
                        <td>
                            <?php
                            $cls = $l->sync_status === 'synced' ? 'success' : ($l->sync_status === 'failed' ? 'danger' : 'warning');
                            echo '<span class="esm-badge esm-badge-' . $cls . '">' . esc_html($l->sync_status) . '</span>';
                            ?>
                        </td>
                        <td><?php echo esc_html($l->created_at); ?></td>
                        <td><details><summary>View</summary><pre style="font-size:11px;max-width:300px;overflow:auto;"><?php echo esc_html($l->data_snapshot ?: 'N/A'); ?></pre></details></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (empty($logs)): ?>
                    <tr><td colspan="7" style="text-align:center;color:#6b7280;">No sync logs.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
