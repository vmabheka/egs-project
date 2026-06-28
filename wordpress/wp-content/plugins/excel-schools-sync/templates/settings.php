<?php if (!defined('ABSPATH')) exit; ?>
<div class="esm-wrap">
    <div class="esm-page-header"><div><h1>Sync Settings</h1></div></div>
    <form method="POST">
        <?php wp_nonce_field('ess_settings', 'ess_nonce'); ?>
        <div class="esm-card">
            <div class="esm-card-header"><h3>Connection Settings</h3></div>
            <div class="esm-card-body">
                <div class="esm-form-grid">
                    <div class="esm-form-group">
                        <label>Flask Server Endpoint</label>
                        <input type="url" name="flask_endpoint" value="<?php echo esc_attr($flask_endpoint); ?>" placeholder="http://localhost:5000" style="width:100%;">
                    </div>
                    <div class="esm-form-group">
                        <label>Sync API Key</label>
                        <input type="text" name="sync_api_key" value="<?php echo esc_attr($sync_api_key); ?>" style="width:100%;">
                        <p style="font-size:11px;color:#6b7280;">Must match the API key on the Flask side.</p>
                    </div>
                </div>
            </div>
        </div>
        <div class="esm-card" style="margin-top:16px;">
            <div class="esm-card-header"><h3>Sync Schedule</h3></div>
            <div class="esm-card-body">
                <div class="esm-form-grid">
                    <div class="esm-form-group">
                        <label>Sync Interval</label>
                        <select name="sync_interval">
                            <option value="1min" <?php selected($sync_interval, '1min'); ?>>Every 1 minute</option>
                            <option value="5min" <?php selected($sync_interval, '5min'); ?>>Every 5 minutes</option>
                            <option value="15min" <?php selected($sync_interval, '15min'); ?>>Every 15 minutes</option>
                            <option value="30min" <?php selected($sync_interval, '30min'); ?>>Every 30 minutes</option>
                            <option value="hourly" <?php selected($sync_interval, 'hourly'); ?>>Hourly</option>
                        </select>
                    </div>
                    <div class="esm-form-group">
                        <label>Enable Auto Sync</label>
                        <label><input type="checkbox" name="sync_enabled" <?php checked($sync_enabled); ?>> Auto-sync enabled</label>
                    </div>
                    <div class="esm-form-group">
                        <label>Enable Webhooks (Real-time)</label>
                        <label><input type="checkbox" name="webhook_enabled" <?php checked($webhook_enabled); ?>> Push webhooks on data change</label>
                    </div>
                </div>
            </div>
        </div>
        <div class="esm-card" style="margin-top:16px;">
            <div class="esm-card-header"><h3>Conflict Resolution</h3></div>
            <div class="esm-card-body">
                <div class="esm-form-group">
                    <label>When the same record is modified on both systems:</label>
                    <select name="conflict_strategy">
                        <option value="newest_wins" <?php selected($conflict_strategy, 'newest_wins'); ?>>Newest modification wins (recommended)</option>
                        <option value="wp_wins" <?php selected($conflict_strategy, 'wp_wins'); ?>>WordPress always wins</option>
                        <option value="flask_wins" <?php selected($conflict_strategy, 'flask_wins'); ?>>Flask (offline) always wins</option>
                    </select>
                </div>
            </div>
        </div>
        <p style="margin-top:16px;"><button type="submit" name="ess_save_settings" class="esm-btn esm-btn-primary">Save Settings</button></p>
    </form>
</div>
