<?php if (!defined('ABSPATH')) exit; ?>
<div class="esm-wrap">
    <div class="esm-page-header"><div><h1>Manual Sync</h1><p>Export, import, or reset sync data</p></div></div>

    <div id="ess-manual-status" style="display:none;" class="esm-notice success"></div>

    <div class="esm-grid-2">
        <div class="esm-card">
            <div class="esm-card-header"><h3>⬆ Push to Flask (Offline App)</h3></div>
            <div class="esm-card-body">
                <p>Send all pending WordPress changes to the Flask offline application.</p>
                <button id="ess-btn-manual-push" class="esm-btn esm-btn-primary">Push Pending Changes</button>
            </div>
        </div>
        <div class="esm-card">
            <div class="esm-card-header"><h3>⬇ Pull from Flask (Offline App)</h3></div>
            <div class="esm-card-body">
                <p>Fetch all pending changes from the Flask offline application.</p>
                <button id="ess-btn-manual-pull" class="esm-btn esm-btn-primary">Pull Changes</button>
            </div>
        </div>
        <div class="esm-card">
            <div class="esm-card-header"><h3>📥 Full Import</h3></div>
            <div class="esm-card-body">
                <p>Import all data from Flask. This will upsert records by sync_id (existing records updated, new records created).</p>
                <button id="ess-btn-manual-full-import" class="esm-btn esm-btn-secondary">Full Import from Flask</button>
            </div>
        </div>
        <div class="esm-card">
            <div class="esm-card-header"><h3>🗑 Reset Sync Log</h3></div>
            <div class="esm-card-body">
                <p>Clear all sync log entries. This does not affect actual data.</p>
                <button id="ess-btn-clear-log" class="esm-btn esm-btn-danger" onclick="return confirm('Clear all sync logs?');">Clear Sync Logs</button>
            </div>
        </div>
    </div>
</div>
