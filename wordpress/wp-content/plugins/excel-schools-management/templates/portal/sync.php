<?php if (!defined('ABSPATH')) exit;
/**
 * Sync Center Portal Page
 * Displays sync status, access point monitor info, and sync controls.
 * Author: Valentine T Mabheka | Version 2.0.0
 */
global $wpdb;
$pfx = $wpdb->prefix;
$flask_endpoint = get_option('ess_flask_endpoint', '');
$sync_api_key = get_option('ess_sync_api_key', '');
$sync_enabled = get_option('ess_sync_enabled', true);
$sync_interval = get_option('ess_sync_interval', '5min');
$last_sync = get_option('ess_last_sync_time', 'Never');
$last_status = get_option('ess_last_sync_status', 'N/A');
$pending = $wpdb->get_var("SELECT COUNT(*) FROM {$pfx}esm_sync_log WHERE sync_status='pending'");
$synced = $wpdb->get_var("SELECT COUNT(*) FROM {$pfx}esm_sync_log WHERE sync_status='synced'");
$failed = $wpdb->get_var("SELECT COUNT(*) FROM {$pfx}esm_sync_log WHERE sync_status='failed'");
$nonce = wp_create_nonce('ess_nonce');
$ajax_url = admin_url('admin-ajax.php');
?>

<div class="page-header">
    <div>
        <h1><i class="fas fa-sync-alt" style="color:var(--primary)"></i> Sync Center</h1>
        <p>Manage offline-online synchronization — one button to sync everything</p>
    </div>
</div>

<!-- Connection Status -->
<div class="cd">
    <div class="cd-h"><h3><i class="fas fa-wifi" style="color:var(--primary)"></i> Connection Status</h3></div>
    <div class="cd-b">
        <div id="conn-status" style="display:flex;align-items:center;gap:16px;padding:12px;background:var(--bg);border-radius:8px;margin-bottom:16px">
            <div id="conn-icon" style="width:48px;height:48px;border-radius:50%;background:#9ca3af;display:flex;align-items:center;justify-content:center;color:#fff;font-size:18px">
                <i class="fas fa-question"></i>
            </div>
            <div style="flex:1">
                <h4 id="conn-title" style="margin:0">Checking connection...</h4>
                <p id="conn-detail" style="margin:4px 0 0;color:var(--text-light);font-size:13px">Testing connectivity to Flask offline system</p>
            </div>
            <button onclick="testConn()" class="btn btn-s btn-sm"><i class="fas fa-refresh"></i> Recheck</button>
        </div>
        <table style="width:100%;max-width:500px;font-size:13px">
            <tr><td style="padding:8px 0;font-weight:600">Flask Endpoint</td><td style="padding:8px 0"><?php echo esc_html($flask_endpoint ?: 'Not configured'); ?></td></tr>
            <tr><td style="padding:8px 0;font-weight:600">Auto Sync</td><td style="padding:8px 0"><?php echo $sync_enabled ? '<span class="bdg bdg-s">Enabled</span>' : '<span class="bdg bdg-d">Disabled</span>'; ?></td></tr>
            <tr><td style="padding:8px 0;font-weight:600">Last Sync</td><td style="padding:8px 0"><?php echo esc_html($last_sync); ?></td></tr>
            <tr><td style="padding:8px 0;font-weight:600">Last Status</td><td style="padding:8px 0"><?php echo esc_html($last_status); ?></td></tr>
            <tr><td style="padding:8px 0;font-weight:600">Interval</td><td style="padding:8px 0"><?php echo esc_html($sync_interval); ?></td></tr>
        </table>
    </div>
</div>

<!-- API Configuration -->
<div class="cd">
    <div class="cd-h"><h3><i class="fas fa-cog" style="color:var(--primary)"></i> API & Network Configuration</h3></div>
    <div class="cd-b">
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px;margin-bottom:12px">
            <div>
                <label style="font-weight:600;font-size:13px;display:block;margin-bottom:4px">Flask Offline Server Endpoint</label>
                <input type="url" id="portal-flask-endpoint" value="<?php echo esc_attr($flask_endpoint); ?>" placeholder="http://localhost:5000" style="width:100%;padding:8px 12px;border:1px solid #d1d5db;border-radius:6px">
            </div>
            <div>
                <label style="font-weight:600;font-size:13px;display:block;margin-bottom:4px">Sync API Key</label>
                <input type="text" id="portal-sync-api-key" value="<?php echo esc_attr($sync_api_key); ?>" placeholder="Enter API Key" style="width:100%;padding:8px 12px;border:1px solid #d1d5db;border-radius:6px">
            </div>
        </div>
        <button onclick="savePortalSettings()" class="btn btn-p btn-sm"><i class="fas fa-save"></i> Save API Configuration</button>
        <span id="portal-save-status" style="margin-left:12px;font-size:13px;font-weight:600"></span>
    </div>
</div>

<!-- Quick Sync -->
<div class="cd">
    <div class="cd-h"><h3><i class="fas fa-exchange-alt" style="color:var(--secondary)"></i> Quick Sync</h3></div>
    <div class="cd-b" style="text-align:center;padding:24px">
        <button id="sync-btn" onclick="doSync()" class="btn btn-p" style="font-size:16px;padding:14px 40px;border-radius:12px">
            <i class="fas fa-sync-alt"></i> Sync Now (Push + Pull)
        </button>
        <p style="margin-top:10px;color:var(--text-light);font-size:13px">Pushes WordPress changes to the offline Flask system and pulls new data back.</p>
        <div style="margin-top:12px;display:flex;gap:8px;justify-content:center">
            <button onclick="doPush()" class="btn btn-s btn-sm"><i class="fas fa-upload"></i> Push Only</button>
            <button onclick="doPull()" class="btn btn-s btn-sm"><i class="fas fa-download"></i> Pull Only</button>
        </div>
    </div>
    <div id="sync-result" style="display:none;padding:16px"></div>
</div>

<!-- Stats -->
<div class="sg">
    <div class="sc">
        <div class="ic yl"><i class="fas fa-hourglass-half"></i></div>
        <div class="inf"><h3><?php echo intval($pending); ?></h3><p>Pending</p></div>
    </div>
    <div class="sc">
        <div class="ic gn"><i class="fas fa-check-circle"></i></div>
        <div class="inf"><h3><?php echo intval($synced); ?></h3><p>Synced</p></div>
    </div>
    <div class="sc">
        <div class="ic rd"><i class="fas fa-exclamation-circle"></i></div>
        <div class="inf"><h3><?php echo intval($failed); ?></h3><p>Failed</p></div>
    </div>
</div>

<!-- Recent Activity -->
<div class="cd">
    <div class="cd-h"><h3>Recent Sync Activity</h3></div>
    <div class="cd-b" style="max-height:300px;overflow-y:auto">
        <?php
        $recent = $wpdb->get_results("SELECT * FROM {$pfx}esm_sync_log ORDER BY created_at DESC LIMIT 20");
        if ($recent):
        ?>
        <table class="et">
            <thead><tr><th>Date</th><th>Entity</th><th>Action</th><th>Status</th></tr></thead>
            <tbody>
                <?php foreach ($recent as $r): ?>
                <tr>
                    <td><?php echo esc_html(substr($r->created_at, 0, 16)); ?></td>
                    <td><?php echo esc_html($r->entity_type); ?></td>
                    <td><span class="bdg bdg-i"><?php echo esc_html($r->action); ?></span></td>
                    <td><span class="bdg bdg-<?php echo $r->sync_status==='synced'?'s':($r->sync_status==='failed'?'d':'w'); ?>"><?php echo esc_html($r->sync_status); ?></span></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php else: ?>
        <p style="text-align:center;color:var(--text-light);padding:20px">No sync activity yet.</p>
        <?php endif; ?>
    </div>
</div>

<!-- Info -->
<div class="cd">
    <div class="cd-h"><h3><i class="fas fa-info-circle" style="color:var(--info)"></i> How Sync Works</h3></div>
    <div class="cd-b" style="font-size:13px;line-height:1.8">
        <p><strong><i class="fas fa-exchange-alt"></i> One-Button Sync:</strong> Pushes all pending WordPress changes to Flask, then pulls new data from Flask. One click does everything.</p>
        <p><strong><i class="fas fa-satellite-dish"></i> Auto-Sync (WordPress):</strong> WP-Cron runs a scheduled sync at the configured interval. The Flask offline system also has an <strong>Access Point Monitor</strong> that detects internet connectivity and auto-syncs.</p>
        <p><strong><i class="fas fa-satellite-dish"></i> Access Point Monitor (Flask):</strong> The offline Flask system runs a background thread checking internet via HTTP ping, DNS checks, and NetworkManager D-Bus. When connectivity is detected, it auto-syncs pending changes.</p>
        <p><strong><i class="fas fa-clock"></i> Conflict Resolution:</strong> Newest change wins (timestamp-based, normalized to UTC).</p>
    </div>
</div>

<script>
var ajaxUrl = '<?php echo esc_url($ajax_url); ?>';
var nonce = '<?php echo esc_attr($nonce); ?>';

function testConn() {
    var icon = document.getElementById('conn-icon');
    var title = document.getElementById('conn-title');
    var detail = document.getElementById('conn-detail');
    icon.style.background = '#f59e0b';
    icon.innerHTML = '<i class="fas fa-spinner fa-spin"></i>';
    title.textContent = 'Checking connection...';
    detail.textContent = 'Testing connectivity to Flask offline system';

    fetch(ajaxUrl, {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: 'action=ess_test_connection&nonce=' + nonce
    })
    .then(function(r) { return r.json(); })
    .then(function(resp) {
        if (resp.success && resp.data.success) {
            icon.style.background = '#10b981';
            icon.innerHTML = '<i class="fas fa-check"></i>';
            title.textContent = 'Connected to Flask Offline System';
            detail.textContent = 'Flask v' + (resp.data.flask_version||'?') + ' — ' + (resp.data.flask_students||0) + ' students, ' + (resp.data.flask_staff||0) + ' staff';
            document.getElementById('sync-btn').disabled = false;
        } else {
            icon.style.background = '#ef4444';
            icon.innerHTML = '<i class="fas fa-times"></i>';
            title.textContent = 'Flask System Unreachable';
            detail.textContent = (resp.data && resp.data.error) || 'Cannot connect to Flask endpoint';
        }
    })
    .catch(function() {
        icon.style.background = '#ef4444';
        icon.innerHTML = '<i class="fas fa-times"></i>';
        title.textContent = 'Connection Error';
        detail.textContent = 'Unable to test connection';
    });
}

function doSync() {
    var btn = document.getElementById('sync-btn');
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Syncing...';
    fetch(ajaxUrl, {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: 'action=ess_trigger_sync&nonce=' + nonce
    })
    .then(function(r) { return r.json(); })
    .then(function(resp) {
        btn.disabled = false;
        btn.innerHTML = '<i class="fas fa-sync-alt"></i> Sync Now (Push + Pull)';
        if (resp.success) {
            showResult('Sync complete! Pushed: ' + (resp.data.push.pushed||0) + ', Pulled: ' + (resp.data.pull.pulled||0));
            setTimeout(function(){ location.reload(); }, 2000);
        } else {
            showResult('Sync failed.');
        }
    })
    .catch(function() {
        btn.disabled = false;
        btn.innerHTML = '<i class="fas fa-sync-alt"></i> Sync Now (Push + Pull)';
        showResult('Connection error during sync.');
    });
}

function doPush() {
    fetch(ajaxUrl, {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: 'action=ess_push_all&nonce=' + nonce
    })
    .then(function(r) { return r.json(); })
    .then(function(resp) {
        if (resp.success) {
            showResult('Push complete! ' + (resp.data.pushed||0) + ' pushed.');
            setTimeout(function(){ location.reload(); }, 2000);
        }
    });
}

function doPull() {
    fetch(ajaxUrl, {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: 'action=ess_pull_all&nonce=' + nonce
    })
    .then(function(r) { return r.json(); })
    .then(function(resp) {
        if (resp.success) {
            showResult('Pull complete! ' + (resp.data.pulled||0) + ' applied.');
            setTimeout(function(){ location.reload(); }, 2000);
        }
    });
}

function showResult(msg) {
    var el = document.getElementById('sync-result');
    el.innerHTML = '<div style="padding:12px 16px;background:#d1fae5;color:#065f46;border-radius:8px;font-weight:600"><i class="fas fa-check-circle"></i> ' + msg + '</div>';
    el.style.display = 'block';
}

function savePortalSettings() {
    var endpoint = document.getElementById('portal-flask-endpoint').value;
    var apiKey = document.getElementById('portal-sync-api-key').value;
    var status = document.getElementById('portal-save-status');
    status.style.color = '#3b82f6';
    status.textContent = 'Saving...';
    fetch(ajaxUrl, {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: 'action=ess_save_portal_settings&nonce=' + nonce + '&flask_endpoint=' + encodeURIComponent(endpoint) + '&sync_api_key=' + encodeURIComponent(apiKey)
    })
    .then(function(r) { return r.json(); })
    .then(function(resp) {
        if (resp.success) {
            status.style.color = '#10b981';
            status.textContent = '✓ Saved successfully!';
            testConn();
        } else {
            status.style.color = '#ef4444';
            status.textContent = 'Failed to save settings';
        }
    });
}

// Test connection on load
document.addEventListener('DOMContentLoaded', testConn);
</script>
