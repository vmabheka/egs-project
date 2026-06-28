<?php if (!defined('ABSPATH')) exit; ?>
<div class="esm-wrap">
    <div class="esm-page-header">
        <div><h1>🔄 Sync Center</h1><p>Bidirectional sync: WordPress ↔ Flask | v2.0.0 by Valentine T Mabheka</p></div>
    </div>

    <div class="esm-stats-grid">
        <div class="esm-stat-card">
            <div class="icon yellow"><span class="dashicons dashicons-update"></span></div>
            <div class="info"><h3><?php echo intval($pending); ?></h3><p>Pending</p></div>
        </div>
        <div class="esm-stat-card">
            <div class="icon green"><span class="dashicons dashicons-yes-alt"></span></div>
            <div class="info"><h3><?php echo intval($synced); ?></h3><p>Synced</p></div>
        </div>
        <div class="esm-stat-card">
            <div class="icon red"><span class="dashicons dashicons-warning"></span></div>
            <div class="info"><h3><?php echo intval($failed); ?></h3><p>Failed</p></div>
        </div>
        <div class="esm-stat-card">
            <div class="icon blue"><span class="dashicons dashicons-clock"></span></div>
            <div class="info"><h3 style="font-size:14px;"><?php echo esc_html($last_sync); ?></h3><p>Last Sync</p></div>
        </div>
    </div>

    <!-- Connection & Access Point Status -->
    <div class="esm-card" style="margin-bottom:20px;">
        <div class="esm-card-header"><h3>📡 Connection & Access Point Status</h3></div>
        <div class="esm-card-body">
            <div id="ess-connection-status" style="display:flex;align-items:center;gap:16px;padding:12px;background:#f8fafc;border-radius:8px;margin-bottom:16px">
                <div id="ess-conn-icon" style="width:48px;height:48px;border-radius:50%;background:#9ca3af;display:flex;align-items:center;justify-content:center;color:#fff;font-size:20px">
                    <span class="dashicons dashicons-warning" style="font-size:20px;margin:0"></span>
                </div>
                <div style="flex:1">
                    <h4 id="ess-conn-title" style="margin:0">Checking connection...</h4>
                    <p id="ess-conn-detail" style="margin:4px 0 0;color:#6b7280;font-size:13px">Testing connectivity to Flask offline system</p>
                </div>
                <button id="ess-btn-test" class="esm-btn esm-btn-secondary">🔌 Test Connection</button>
            </div>
            <table class="esm-table" style="max-width:600px">
                <tr><td><strong>Flask Endpoint</strong></td><td><?php echo esc_html($flask_endpoint); ?></td></tr>
                <tr><td><strong>Auto Sync</strong></td><td><?php echo $sync_enabled ? '<span class="esm-badge esm-badge-success">Enabled</span>' : '<span class="esm-badge esm-badge-danger">Disabled</span>'; ?></td></tr>
                <tr><td><strong>Last Status</strong></td><td><?php echo esc_html($last_status); ?></td></tr>
                <tr><td><strong>Interval</strong></td><td><?php echo esc_html(get_option('ess_sync_interval', '5min')); ?></td></tr>
                <tr><td><strong>Flask Reachable</strong></td><td id="ess-reachable"><?php echo get_option('ess_flask_reachable', false) ? '<span class="esm-badge esm-badge-success">Yes</span>' : '<span class="esm-badge esm-badge-warning">Unknown</span>'; ?></td></tr>
            </table>
        </div>
    </div>

    <!-- One-Button Sync -->
    <div class="esm-card" style="margin-bottom:20px;">
        <div class="esm-card-header"><h3>⚡ Quick Sync</h3></div>
        <div class="esm-card-body" style="text-align:center;padding:24px">
            <button id="ess-btn-sync" class="esm-btn esm-btn-primary" style="font-size:16px;padding:14px 40px;border-radius:12px">
                🔄 Sync Now (Push + Pull)
            </button>
            <p style="margin-top:10px;color:#6b7280;font-size:13px">
                Pushes WordPress changes to the offline Flask system and pulls new data back. One click does everything.
            </p>
        </div>
        <div class="esm-card-body" style="display:flex;gap:10px;flex-wrap:wrap;justify-content:center;border-top:1px solid #e5e7eb;padding-top:16px">
            <button id="ess-btn-push" class="esm-btn esm-btn-secondary">⬆ Push Only</button>
            <button id="ess-btn-pull" class="esm-btn esm-btn-secondary">⬇ Pull Only</button>
            <button id="ess-btn-full-import" class="esm-btn esm-btn-secondary">📥 Full Import from Flask</button>
            <a href="<?php echo admin_url('admin.php?page=ess-sync-manual'); ?>" class="esm-btn esm-btn-secondary">📝 Manual Sync</a>
        </div>
    </div>

    <!-- Status -->
    <div id="ess-status" style="display:none;" class="esm-notice success"></div>

    <!-- Recent Logs -->
    <div class="esm-card">
        <div class="esm-card-header"><h3>Recent Sync Activity</h3></div>
        <div class="esm-card-body">
            <table class="esm-table">
                <thead><tr><th>ID</th><th>Entity</th><th>Action</th><th>Status</th><th>Time</th></tr></thead>
                <tbody>
                <?php foreach ($recent as $r): ?>
                    <tr>
                        <td><?php echo $r->id; ?></td>
                        <td><?php echo esc_html($r->entity_type); ?></td>
                        <td><?php echo esc_html($r->action); ?></td>
                        <td>
                            <?php
                            $cls = $r->sync_status === 'synced' ? 'success' : ($r->sync_status === 'failed' ? 'danger' : 'warning');
                            echo '<span class="esm-badge esm-badge-' . $cls . '">' . esc_html($r->sync_status) . '</span>';
                            ?>
                        </td>
                        <td><?php echo esc_html($r->created_at); ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (empty($recent)): ?>
                    <tr><td colspan="5" style="text-align:center;color:#6b7280;">No sync activity yet.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- How It Works -->
    <div class="esm-card" style="margin-top:20px">
        <div class="esm-card-header"><h3>ℹ️ How Sync Works</h3></div>
        <div class="esm-card-body" style="font-size:13px;line-height:1.8">
            <p><strong>🔄 One-Button Sync:</strong> Pushes all pending WordPress changes to Flask, then pulls new data from Flask. This is the recommended way to sync.</p>
            <p><strong>📡 Auto-Sync (Scheduled):</strong> WordPress runs a scheduled sync via WP-Cron at the configured interval. The Flask offline system also has an <strong>Access Point Monitor</strong> that detects internet connectivity and auto-syncs from the offline side.</p>
            <p><strong>📡 Access Point Monitor (Flask):</strong> The offline Flask system runs a background thread that checks internet connectivity using HTTP ping, DNS checks, and NetworkManager D-Bus integration. When connectivity is detected, it automatically pushes pending changes and pulls online updates.</p>
            <p><strong>⚡ Conflict Resolution:</strong> When both systems have modified the same record, the newest change wins (timestamp-based, normalized to UTC).</p>
            <p><strong>📥 Manual Sync:</strong> For air-gapped environments, use the Export/Import JSON method to transfer data via USB or offline storage.</p>
        </div>
    </div>
</div>

<script>
jQuery(document).ready(function($) {
    // Test connection on page load
    testConnection();

    function testConnection() {
        var icon = $('#ess-conn-icon');
        var title = $('#ess-conn-title');
        var detail = $('#ess-conn-detail');
        icon.css('background', '#f59e0b');
        icon.html('<span class="dashicons dashicons-update" style="font-size:20px;margin:0;animation:rotation 2s infinite linear"></span>');
        title.text('Checking connection...');
        detail.text('Testing connectivity to Flask offline system');

        $.post(ess_ajax.ajax_url, {action: 'ess_test_connection', nonce: ess_ajax.nonce}, function(resp) {
            if (resp.success && resp.data.success) {
                icon.css('background', '#10b981');
                icon.html('<span class="dashicons dashicons-yes-alt" style="font-size:20px;margin:0"></span>');
                title.text('Connected to Flask Offline System');
                detail.text('Flask v' + (resp.data.flask_version || '?') + ' — ' + (resp.data.flask_students || 0) + ' students, ' + (resp.data.flask_staff || 0) + ' staff');
                $('#ess-reachable').html('<span class="esm-badge esm-badge-success">Yes</span>');
            } else {
                icon.css('background', '#ef4444');
                icon.html('<span class="dashicons dashicons-warning" style="font-size:20px;margin:0"></span>');
                title.text('Flask System Unreachable');
                detail.text(resp.data.error || 'Cannot connect to Flask endpoint');
                $('#ess-reachable').html('<span class="esm-badge esm-badge-danger">No</span>');
            }
        }).fail(function() {
            icon.css('background', '#ef4444');
            icon.html('<span class="dashicons dashicons-warning" style="font-size:20px;margin:0"></span>');
            title.text('Connection Error');
            detail.text('Unable to test connection');
            $('#ess-reachable').html('<span class="esm-badge esm-badge-danger">Error</span>');
        });
    }

    // Sync Now button
    $('#ess-btn-sync').on('click', function() {
        var btn = $(this);
        btn.prop('disabled', true).text('🔄 Syncing...');
        $.post(ess_ajax.ajax_url, {action: 'ess_trigger_sync', nonce: ess_ajax.nonce}, function(resp) {
            btn.prop('disabled', false).text('🔄 Sync Now (Push + Pull)');
            if (resp.success) {
                showStatus('Sync complete! Pushed: ' + (resp.data.push.pushed||0) + ', Pulled: ' + (resp.data.pull.pulled||0), 'success');
                setTimeout(function(){ location.reload(); }, 2000);
            } else {
                showStatus('Sync failed.', 'error');
            }
        }).fail(function() {
            btn.prop('disabled', false).text('🔄 Sync Now (Push + Pull)');
            showStatus('Connection error during sync.', 'error');
        });
    });

    // Push only
    $('#ess-btn-push').on('click', function() {
        var btn = $(this);
        btn.prop('disabled', true).text('⬆ Pushing...');
        $.post(ess_ajax.ajax_url, {action: 'ess_push_all', nonce: ess_ajax.nonce}, function(resp) {
            btn.prop('disabled', false).text('⬆ Push Only');
            if (resp.success) {
                showStatus('Push complete! ' + (resp.data.pushed||0) + ' pushed, ' + (resp.data.failed||0) + ' failed.', 'success');
                setTimeout(function(){ location.reload(); }, 2000);
            }
        }).fail(function() {
            btn.prop('disabled', false).text('⬆ Push Only');
            showStatus('Push failed.', 'error');
        });
    });

    // Pull only
    $('#ess-btn-pull').on('click', function() {
        var btn = $(this);
        btn.prop('disabled', true).text('⬇ Pulling...');
        $.post(ess_ajax.ajax_url, {action: 'ess_pull_all', nonce: ess_ajax.nonce}, function(resp) {
            btn.prop('disabled', false).text('⬇ Pull Only');
            if (resp.success) {
                showStatus('Pull complete! ' + (resp.data.pulled||0) + ' applied, ' + (resp.data.conflicts||0) + ' conflicts.', 'success');
                setTimeout(function(){ location.reload(); }, 2000);
            }
        }).fail(function() {
            btn.prop('disabled', false).text('⬇ Pull Only');
            showStatus('Pull failed.', 'error');
        });
    });

    // Full import
    $('#ess-btn-full-import').on('click', function() {
        if (!confirm('This will import ALL data from Flask. Continue?')) return;
        var btn = $(this);
        btn.prop('disabled', true).text('📥 Importing...');
        $.post(ess_ajax.ajax_url, {action: 'ess_full_import', nonce: ess_ajax.nonce}, function(resp) {
            btn.prop('disabled', false).text('📥 Full Import from Flask');
            if (resp.success) {
                showStatus('Full import complete!', 'success');
                setTimeout(function(){ location.reload(); }, 2000);
            }
        }).fail(function() {
            btn.prop('disabled', false).text('📥 Full Import from Flask');
            showStatus('Import failed.', 'error');
        });
    });

    // Test connection button
    $('#ess-btn-test').on('click', function() {
        testConnection();
    });

    function showStatus(msg, type) {
        var el = $('#ess-status');
        el.removeClass('success error').addClass(type);
        el.text(msg).show();
        setTimeout(function(){ el.fadeOut(); }, 5000);
    }
});
</script>

<style>
@keyframes rotation { from { transform: rotate(0deg); } to { transform: rotate(360deg); } }
.esm-badge-warning { background: #f59e0b; color: #fff; }
.esm-notice { padding: 12px 16px; border-radius: 8px; margin-bottom: 16px; font-weight: 600; }
.esm-notice.success { background: #d1fae5; color: #065f46; }
.esm-notice.error { background: #fee2e2; color: #991b1b; }
</style>
