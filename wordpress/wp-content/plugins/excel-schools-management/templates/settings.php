<?php if (!defined('ABSPATH')) exit;
global $wpdb;
$pfx = $wpdb->prefix;
$tab = isset($_GET['tab']) ? sanitize_text_field($_GET['tab']) : 'general';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_admin_referer('esm_settings_action', 'esm_nonce');

    if (isset($_POST['esm_action']) && $_POST['esm_action'] === 'save_general') {
        $settings = ['school_name', 'school_motto', 'school_phone', 'school_email', 'school_address', 'academic_year_start'];
        foreach ($settings as $key) {
            $val = sanitize_text_field($_POST[$key] ?? '');
            $exists = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$pfx}esm_school_settings WHERE setting_key=%s", $key));
            if ($exists) {
                $wpdb->update("{$pfx}esm_school_settings", ['setting_value' => $val], ['setting_key' => $key]);
            } else {
                $wpdb->insert("{$pfx}esm_school_settings", ['setting_key' => $key, 'setting_value' => $val]);
            }
        }
        echo '<div class="esm-notice success">Settings saved!</div>';
    }

    if (isset($_POST['esm_action']) && $_POST['esm_action'] === 'save_appearance') {
        $appearance_keys = ['school_name', 'school_motto', 'primary_color', 'primary_dark', 'primary_light',
            'secondary_color', 'secondary_light', 'accent_color', 'bg_color', 'card_color',
            'text_color', 'font_family', 'sidebar_style'];
        foreach ($appearance_keys as $key) {
            $val = sanitize_text_field($_POST[$key] ?? '');
            $exists = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$pfx}esm_appearance_settings WHERE setting_key=%s", $key));
            if ($exists) {
                $wpdb->update("{$pfx}esm_appearance_settings", ['setting_value' => $val], ['setting_key' => $key]);
            } else {
                $wpdb->insert("{$pfx}esm_appearance_settings", ['setting_key' => $key, 'setting_value' => $val]);
            }
        }
        // Handle logo upload
        if (!empty($_FILES['logo_upload']['name'])) {
            $upload = wp_handle_upload($_FILES['logo_upload'], ['test_form' => false]);
            if (!isset($upload['error'])) {
                $exists = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$pfx}esm_appearance_settings WHERE setting_key=%s", 'logo_url'));
                if ($exists) {
                    $wpdb->update("{$pfx}esm_appearance_settings", ['setting_value' => $upload['url']], ['setting_key' => 'logo_url']);
                } else {
                    $wpdb->insert("{$pfx}esm_appearance_settings", ['setting_key' => 'logo_url', 'setting_value' => $upload['url']]);
                }
            }
        }
        echo '<div class="esm-notice success">Appearance saved!</div>';
    }

    if (isset($_POST['esm_action']) && $_POST['esm_action'] === 'save_whatsapp') {
        update_option('esm_whatsapp_api_url', esc_url_raw($_POST['whatsapp_api_url'] ?? ''));
        update_option('esm_whatsapp_api_token', sanitize_text_field($_POST['whatsapp_api_token'] ?? ''));
        update_option('esm_whatsapp_phone_id', sanitize_text_field($_POST['whatsapp_phone_id'] ?? ''));
        update_option('esm_whatsapp_business_id', sanitize_text_field($_POST['whatsapp_business_id'] ?? ''));
        echo '<div class="esm-notice success">WhatsApp settings saved!</div>';
    }

    if (isset($_POST['esm_action']) && $_POST['esm_action'] === 'save_smtp') {
        update_option('esm_smtp_host', sanitize_text_field($_POST['smtp_host'] ?? ''));
        update_option('esm_smtp_port', sanitize_text_field($_POST['smtp_port'] ?? '587'));
        update_option('esm_smtp_user', sanitize_text_field($_POST['smtp_user'] ?? ''));
        update_option('esm_smtp_pass', sanitize_text_field($_POST['smtp_pass'] ?? ''));
        update_option('esm_smtp_from', sanitize_email($_POST['smtp_from'] ?? ''));
        update_option('esm_smtp_use_tls', !empty($_POST['smtp_use_tls']));
        echo '<div class="esm-notice success">SMTP settings saved!</div>';
    }

    if (isset($_POST['esm_action']) && $_POST['esm_action'] === 'save_academic') {
        // Add academic year
        if (!empty($_POST['new_ay_name'])) {
            $wpdb->insert("{$pfx}esm_academic_years", [
                'name' => sanitize_text_field($_POST['new_ay_name']),
                'start_date' => sanitize_text_field($_POST['new_ay_start']),
                'end_date' => sanitize_text_field($_POST['new_ay_end']),
                'is_current' => intval($_POST['new_ay_current'] ?? 0),
            ]);
        }
        // Add term
        if (!empty($_POST['new_term_name'])) {
            $wpdb->insert("{$pfx}esm_terms", [
                'name' => sanitize_text_field($_POST['new_term_name']),
                'academic_year_id' => intval($_POST['new_term_ay_id']),
                'start_date' => sanitize_text_field($_POST['new_term_start']),
                'end_date' => sanitize_text_field($_POST['new_term_end']),
                'is_current' => intval($_POST['new_term_current'] ?? 0),
            ]);
        }
        // Add subject
        if (!empty($_POST['new_subject_name'])) {
            $wpdb->insert("{$pfx}esm_subjects", [
                'name' => sanitize_text_field($_POST['new_subject_name']),
                'code' => sanitize_text_field($_POST['new_subject_code'] ?? ''),
                'is_compulsory' => intval($_POST['new_subject_compulsory'] ?? 1),
            ]);
        }
        echo '<div class="esm-notice success">Academic settings saved!</div>';
    }
}

$theme = ESM_Helpers::get_theme();
$academic_years = $wpdb->get_results("SELECT * FROM {$pfx}esm_academic_years ORDER BY name DESC");
$terms = $wpdb->get_results("SELECT t.*, ay.name as ay_name FROM {$pfx}esm_terms t LEFT JOIN {$pfx}esm_academic_years ay ON t.academic_year_id=ay.id ORDER BY t.start_date DESC");
$subjects = $wpdb->get_results("SELECT * FROM {$pfx}esm_subjects ORDER BY name");
$school_settings = [];
$rows = $wpdb->get_results("SELECT setting_key, setting_value FROM {$pfx}esm_school_settings");
foreach ($rows as $r) $school_settings[$r->setting_key] = $r->setting_value;
?>
<div class="esm-wrap">
    <div class="esm-page-header">
        <div><h1>Settings</h1><p>Configure your school management system</p></div>
    </div>

    <!-- Tabs -->
    <div style="display:flex;gap:8px;margin-bottom:24px;border-bottom:2px solid #e5e7eb;padding-bottom:12px;">
        <a href="<?php echo admin_url('admin.php?page=esm-settings&tab=general'); ?>" class="esm-btn esm-btn-sm <?php echo $tab === 'general' ? 'esm-btn-primary' : 'esm-btn-secondary'; ?>">General</a>
        <a href="<?php echo admin_url('admin.php?page=esm-settings&tab=appearance'); ?>" class="esm-btn esm-btn-sm <?php echo $tab === 'appearance' ? 'esm-btn-primary' : 'esm-btn-secondary'; ?>">Appearance</a>
        <a href="<?php echo admin_url('admin.php?page=esm-settings&tab=academic'); ?>" class="esm-btn esm-btn-sm <?php echo $tab === 'academic' ? 'esm-btn-primary' : 'esm-btn-secondary'; ?>">Academic</a>
        <a href="<?php echo admin_url('admin.php?page=esm-settings&tab=whatsapp'); ?>" class="esm-btn esm-btn-sm <?php echo $tab === 'whatsapp' ? 'esm-btn-primary' : 'esm-btn-secondary'; ?>">WhatsApp/SMS</a>
        <a href="<?php echo admin_url('admin.php?page=esm-settings&tab=email'); ?>" class="esm-btn esm-btn-sm <?php echo $tab === 'email' ? 'esm-btn-primary' : 'esm-btn-secondary'; ?>">Email/SMTP</a>
    </div>

    <?php if ($tab === 'general'): ?>
    <div class="esm-card">
        <div class="esm-card-header"><h3>School Information</h3></div>
        <div class="esm-card-body">
            <form method="POST" enctype="multipart/form-data">
                <?php wp_nonce_field('esm_settings_action', 'esm_nonce'); ?>
                <input type="hidden" name="esm_action" value="save_general">
                <div class="esm-form-grid">
                    <div class="esm-form-group"><label>School Name</label><input type="text" name="school_name" value="<?php echo esc_attr($school_settings['school_name'] ?? $theme['school_name']); ?>"></div>
                    <div class="esm-form-group"><label>School Motto</label><input type="text" name="school_motto" value="<?php echo esc_attr($school_settings['school_motto'] ?? $theme['school_motto']); ?>"></div>
                    <div class="esm-form-group"><label>Phone</label><input type="text" name="school_phone" value="<?php echo esc_attr($school_settings['school_phone'] ?? ''); ?>"></div>
                    <div class="esm-form-group"><label>Email</label><input type="email" name="school_email" value="<?php echo esc_attr($school_settings['school_email'] ?? ''); ?>"></div>
                </div>
                <div class="esm-form-group"><label>Address</label><input type="text" name="school_address" value="<?php echo esc_attr($school_settings['school_address'] ?? ''); ?>" style="width:100%;"></div>
                <p style="margin-top:16px;"><button type="submit" class="esm-btn esm-btn-primary">Save Settings</button></p>
            </form>
        </div>
    </div>

    <?php elseif ($tab === 'appearance'): ?>
    <div class="esm-card">
        <div class="esm-card-header"><h3>Appearance & Branding</h3></div>
        <div class="esm-card-body">
            <form method="POST" enctype="multipart/form-data">
                <?php wp_nonce_field('esm_settings_action', 'esm_nonce'); ?>
                <input type="hidden" name="esm_action" value="save_appearance">
                <div class="esm-form-grid">
                    <div class="esm-form-group"><label>School Name</label><input type="text" name="school_name" value="<?php echo esc_attr($theme['school_name']); ?>"></div>
                    <div class="esm-form-group"><label>School Motto</label><input type="text" name="school_motto" value="<?php echo esc_attr($theme['school_motto']); ?>"></div>
                    <div class="esm-form-group"><label>Primary Color</label><input type="color" name="primary_color" value="<?php echo esc_attr($theme['primary_color']); ?>" style="height:40px;"></div>
                    <div class="esm-form-group"><label>Primary Dark</label><input type="color" name="primary_dark" value="<?php echo esc_attr($theme['primary_dark']); ?>" style="height:40px;"></div>
                    <div class="esm-form-group"><label>Secondary Color</label><input type="color" name="secondary_color" value="<?php echo esc_attr($theme['secondary_color']); ?>" style="height:40px;"></div>
                    <div class="esm-form-group"><label>Accent Color</label><input type="color" name="accent_color" value="<?php echo esc_attr($theme['accent_color']); ?>" style="height:40px;"></div>
                    <div class="esm-form-group"><label>Background</label><input type="color" name="bg_color" value="<?php echo esc_attr($theme['bg_color']); ?>" style="height:40px;"></div>
                    <div class="esm-form-group"><label>Text Color</label><input type="color" name="text_color" value="<?php echo esc_attr($theme['text_color']); ?>" style="height:40px;"></div>
                </div>
                <div class="esm-form-group">
                    <label>Font Family</label>
                    <select name="font_family">
                        <option value="Segoe UI, Tahoma, Geneva, Verdana, sans-serif" <?php echo strpos($theme['font_family'], 'Segoe') !== false ? 'selected' : ''; ?>>Segoe UI</option>
                        <option value="'Inter', sans-serif" <?php echo strpos($theme['font_family'], 'Inter') !== false ? 'selected' : ''; ?>>Inter</option>
                        <option value="'Roboto', sans-serif" <?php echo strpos($theme['font_family'], 'Roboto') !== false ? 'selected' : ''; ?>>Roboto</option>
                        <option value="'Open Sans', sans-serif" <?php echo strpos($theme['font_family'], 'Open Sans') !== false ? 'selected' : ''; ?>>Open Sans</option>
                        <option value="Arial, Helvetica, sans-serif" <?php echo strpos($theme['font_family'], 'Arial') !== false ? 'selected' : ''; ?>>Arial</option>
                    </select>
                </div>
                <div class="esm-form-group">
                    <label>School Logo</label>
                    <input type="file" name="logo_upload" accept="image/*" style="border:none;padding:0;">
                    <?php if (!empty($theme['logo_url'])): ?>
                    <p style="margin-top:8px;"><img src="<?php echo esc_url($theme['logo_url']); ?>" style="max-height:60px;border:1px solid #e5e7eb;border-radius:8px;padding:4px;"></p>
                    <?php endif; ?>
                </div>
                <p style="margin-top:16px;"><button type="submit" class="esm-btn esm-btn-primary">Save Appearance</button></p>
            </form>
        </div>
    </div>

    <?php elseif ($tab === 'academic'): ?>
    <div class="esm-card">
        <div class="esm-card-header"><h3>Academic Years</h3></div>
        <div class="esm-card-body">
            <table class="esm-table">
                <thead><tr><th>Name</th><th>Start</th><th>End</th><th>Current</th></tr></thead>
                <tbody>
                <?php foreach ($academic_years as $ay): ?>
                    <tr><td><strong><?php echo esc_html($ay->name); ?></strong></td><td><?php echo $ay->start_date; ?></td><td><?php echo $ay->end_date; ?></td><td><?php echo $ay->is_current ? '<span class="esm-badge esm-badge-success">Yes</span>' : 'No'; ?></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <h4 style="margin:16px 0 8px;">Add Academic Year</h4>
            <form method="POST">
                <?php wp_nonce_field('esm_settings_action', 'esm_nonce'); ?>
                <input type="hidden" name="esm_action" value="save_academic">
                <div class="esm-form-grid">
                    <div class="esm-form-group"><label>Name</label><input type="text" name="new_ay_name" placeholder="e.g., 2026"></div>
                    <div class="esm-form-group"><label>Start</label><input type="date" name="new_ay_start"></div>
                    <div class="esm-form-group"><label>End</label><input type="date" name="new_ay_end"></div>
                    <div class="esm-form-group"><label>Current</label><select name="new_ay_current"><option value="0">No</option><option value="1">Yes</option></select></div>
                </div>
                <button type="submit" class="esm-btn esm-btn-primary esm-btn-sm">Add Year</button>
            </form>
        </div>
    </div>

    <div class="esm-card">
        <div class="esm-card-header"><h3>Terms</h3></div>
        <div class="esm-card-body">
            <table class="esm-table">
                <thead><tr><th>Term</th><th>Academic Year</th><th>Start</th><th>End</th><th>Current</th></tr></thead>
                <tbody>
                <?php foreach ($terms as $t): ?>
                    <tr><td><strong><?php echo esc_html($t->name); ?></strong></td><td><?php echo esc_html($t->ay_name); ?></td><td><?php echo $t->start_date; ?></td><td><?php echo $t->end_date; ?></td><td><?php echo $t->is_current ? '<span class="esm-badge esm-badge-success">Yes</span>' : 'No'; ?></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <h4 style="margin:16px 0 8px;">Add Term</h4>
            <form method="POST">
                <?php wp_nonce_field('esm_settings_action', 'esm_nonce'); ?>
                <input type="hidden" name="esm_action" value="save_academic">
                <div class="esm-form-grid">
                    <div class="esm-form-group"><label>Term Name</label><input type="text" name="new_term_name" placeholder="e.g., Term 1"></div>
                    <div class="esm-form-group"><label>Academic Year</label><select name="new_term_ay_id"><?php foreach ($academic_years as $ay): ?><option value="<?php echo $ay->id; ?>"><?php echo esc_html($ay->name); ?></option><?php endforeach; ?></select></div>
                    <div class="esm-form-group"><label>Start</label><input type="date" name="new_term_start"></div>
                    <div class="esm-form-group"><label>End</label><input type="date" name="new_term_end"></div>
                </div>
                <button type="submit" class="esm-btn esm-btn-primary esm-btn-sm">Add Term</button>
            </form>
        </div>
    </div>

    <div class="esm-card">
        <div class="esm-card-header"><h3>Subjects</h3></div>
        <div class="esm-card-body">
            <table class="esm-table">
                <thead><tr><th>Name</th><th>Code</th><th>Compulsory</th></tr></thead>
                <tbody>
                <?php foreach ($subjects as $sub): ?>
                    <tr><td><strong><?php echo esc_html($sub->name); ?></strong></td><td><span class="esm-badge esm-badge-info"><?php echo esc_html($sub->code); ?></span></td><td><?php echo $sub->is_compulsory ? '<span class="esm-badge esm-badge-success">Yes</span>' : 'No'; ?></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <h4 style="margin:16px 0 8px;">Add Subject</h4>
            <form method="POST">
                <?php wp_nonce_field('esm_settings_action', 'esm_nonce'); ?>
                <input type="hidden" name="esm_action" value="save_academic">
                <div class="esm-form-grid">
                    <div class="esm-form-group"><label>Name</label><input type="text" name="new_subject_name" required></div>
                    <div class="esm-form-group"><label>Code</label><input type="text" name="new_subject_code" placeholder="e.g., MATH"></div>
                    <div class="esm-form-group"><label>Compulsory</label><select name="new_subject_compulsory"><option value="1">Yes</option><option value="0">No</option></select></div>
                </div>
                <button type="submit" class="esm-btn esm-btn-primary esm-btn-sm">Add Subject</button>
            </form>
        </div>
    </div>

    <?php elseif ($tab === 'whatsapp'): ?>
    <div class="esm-card">
        <div class="esm-card-header"><h3>WhatsApp Business API</h3></div>
        <div class="esm-card-body">
            <div class="esm-notice" style="background:#dbeafe;color:#1e40af;border-left:4px solid #3b82f6;margin-bottom:16px;">
                Configure the WhatsApp Business API to send automated notifications to parents and staff. You need a <a href="https://developers.facebook.com/docs/whatsapp/cloud-api" target="_blank">WhatsApp Business API account</a> with a valid token.
            </div>
            <form method="POST">
                <?php wp_nonce_field('esm_settings_action', 'esm_nonce'); ?>
                <input type="hidden" name="esm_action" value="save_whatsapp">
                <div class="esm-form-grid">
                    <div class="esm-form-group">
                        <label>API URL</label>
                        <input type="url" name="whatsapp_api_url" value="<?php echo esc_attr(get_option('esm_whatsapp_api_url', '')); ?>" placeholder="https://graph.facebook.com/v17.0">
                    </div>
                    <div class="esm-form-group">
                        <label>Access Token</label>
                        <input type="password" name="whatsapp_api_token" value="<?php echo esc_attr(get_option('esm_whatsapp_api_token', '')); ?>" placeholder="EAAxxxxxxxxx">
                    </div>
                    <div class="esm-form-group">
                        <label>Phone Number ID</label>
                        <input type="text" name="whatsapp_phone_id" value="<?php echo esc_attr(get_option('esm_whatsapp_phone_id', '')); ?>" placeholder="1234567890">
                    </div>
                    <div class="esm-form-group">
                        <label>WhatsApp Business Account ID</label>
                        <input type="text" name="whatsapp_business_id" value="<?php echo esc_attr(get_option('esm_whatsapp_business_id', '')); ?>" placeholder="1234567890">
                    </div>
                </div>
                <p style="margin-top:16px;"><button type="submit" class="esm-btn esm-btn-primary">Save WhatsApp Settings</button></p>
            </form>
        </div>
    </div>
    <?php elseif ($tab === 'email'): ?>
    <div class="esm-card">
        <div class="esm-card-header"><h3>Email / SMTP Configuration</h3></div>
        <div class="esm-card-body">
            <div class="esm-notice" style="background:#dbeafe;color:#1e40af;border-left:4px solid #3b82f6;margin-bottom:16px;">
                Configure SMTP to send email notifications to parents and staff via the Communication module. 
                The system uses <code>wp_mail()</code> which respects WordPress mail settings.
            </div>
            <?php
            $smtp_host = get_option('esm_smtp_host', '');
            $smtp_port = get_option('esm_smtp_port', '587');
            $smtp_user = get_option('esm_smtp_user', '');
            $smtp_pass = get_option('esm_smtp_pass', '');
            $smtp_from = get_option('esm_smtp_from', '');
            $smtp_tls = get_option('esm_smtp_use_tls', true);
            ?>
            <form method="POST">
                <?php wp_nonce_field('esm_settings_action', 'esm_nonce'); ?>
                <input type="hidden" name="esm_action" value="save_smtp">
                <div class="esm-form-grid">
                    <div class="esm-form-group">
                        <label>SMTP Host *</label>
                        <input type="text" name="smtp_host" value="<?php echo esc_attr($smtp_host); ?>" placeholder="smtp.gmail.com">
                    </div>
                    <div class="esm-form-group">
                        <label>SMTP Port</label>
                        <input type="text" name="smtp_port" value="<?php echo esc_attr($smtp_port); ?>" placeholder="587">
                    </div>
                    <div class="esm-form-group">
                        <label>SMTP Username *</label>
                        <input type="text" name="smtp_user" value="<?php echo esc_attr($smtp_user); ?>" placeholder="your-email@gmail.com">
                    </div>
                    <div class="esm-form-group">
                        <label>SMTP Password *</label>
                        <input type="password" name="smtp_pass" value="<?php echo esc_attr($smtp_pass); ?>" placeholder="App password">
                    </div>
                    <div class="esm-form-group">
                        <label>From Email</label>
                        <input type="email" name="smtp_from" value="<?php echo esc_attr($smtp_from); ?>" placeholder="noreply@school.edu.zw">
                    </div>
                    <div class="esm-form-group">
                        <label>Use TLS</label>
                        <select name="smtp_use_tls">
                            <option value="1" <?php echo $smtp_tls ? 'selected' : ''; ?>>Yes (Recommended)</option>
                            <option value="0" <?php echo !$smtp_tls ? 'selected' : ''; ?>>No</option>
                        </select>
                    </div>
                </div>
                <div style="margin-top:12px;padding:16px;background:#f0f2f5;border-radius:8px;font-size:13px">
                    <h4 style="margin:0 0 8px">Common SMTP Settings</h4>
                    <table style="width:100%;font-size:12px">
                    <tr><td style="font-weight:600">Gmail</td><td>smtp.gmail.com:587 (Use App Password)</td></tr>
                    <tr><td style="font-weight:600">Outlook</td><td>smtp.office365.com:587</td></tr>
                    <tr><td style="font-weight:600">Yahoo</td><td>smtp.mail.yahoo.com:587</td></tr>
                    <tr><td style="font-weight:600">Zoho</td><td>smtp.zoho.com:587</td></tr>
                    </table>
                </div>
                <p style="margin-top:16px;"><button type="submit" class="esm-btn esm-btn-primary">Save SMTP Settings</button></p>
            </form>
        </div>
    </div>
    <?php endif; ?>

    <div class="esm-card" style="margin-top:20px;">
        <div class="esm-card-body" style="text-align:center;color:#6b7280;padding:20px;">
            <p>Excel Group of Schools Management System v2.0.0</p>
            <p>Developed by <strong>Valentine T Mabheka</strong></p>
        </div>
    </div>
</div>
