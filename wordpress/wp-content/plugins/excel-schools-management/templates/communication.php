<?php if (!defined('ABSPATH')) exit;
global $wpdb;
$pfx = $wpdb->prefix;
$action = isset($_GET['action']) ? sanitize_text_field($_GET['action']) : 'dashboard';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_admin_referer('esm_comm_action', 'esm_nonce');

    if (isset($_POST['esm_action']) && $_POST['esm_action'] === 'add_notice') {
        $wpdb->insert("{$pfx}esm_notices", [
            'title' => sanitize_text_field($_POST['title']),
            'content' => sanitize_textarea_field($_POST['content']),
            'category' => sanitize_text_field($_POST['category'] ?? 'General'),
            'target_audience' => sanitize_text_field($_POST['target_audience'] ?? 'All'),
            'posted_by' => get_current_user_id(),
            'date_posted' => current_time('mysql'),
            'expiry_date' => sanitize_text_field($_POST['expiry_date'] ?? ''),
            'is_active' => 1,
            'sync_id' => wp_generate_uuid4(),
        ]);
        ESM_Helpers::log_sync('Notice', $wpdb->insert_id, 'CREATE');
        echo '<div class="esm-notice success">Notice posted!</div>';
    }

    if (isset($_POST['esm_action']) && $_POST['esm_action'] === 'send_message') {
        $wpdb->insert("{$pfx}esm_messages", [
            'sender_id' => get_current_user_id(),
            'recipient_id' => intval($_POST['recipient_id']),
            'subject' => sanitize_text_field($_POST['subject']),
            'body' => sanitize_textarea_field($_POST['body']),
            'date_sent' => current_time('mysql'),
            'is_read' => 0,
            'sync_id' => wp_generate_uuid4(),
        ]);
        ESM_Helpers::log_sync('Message', $wpdb->insert_id, 'CREATE');
        echo '<div class="esm-notice success">Message sent!</div>';
    }

    if (isset($_POST['esm_action']) && $_POST['esm_action'] === 'send_sms') {
        $recipients = sanitize_text_field($_POST['recipients'] ?? '');
        $message = sanitize_textarea_field($_POST['sms_message']);
        $whatsapp_api = get_option('esm_whatsapp_api_url', '');
        $whatsapp_token = get_option('esm_whatsapp_api_token', '');
        $sent = 0; $failed = 0;

        if ($recipients === 'all_parents') {
            $phones = $wpdb->get_col("SELECT phone FROM {$pfx}esm_parents WHERE phone != ''");
        } elseif ($recipients === 'all_staff') {
            $phones = $wpdb->get_col("SELECT phone FROM {$pfx}esm_staff WHERE status='Active' AND phone != ''");
        } else {
            $phones = array_map('trim', explode(',', sanitize_text_field($_POST['custom_numbers'] ?? '')));
        }

        foreach ($phones as $phone) {
            $phone = preg_replace('/[^0-9+]/', '', $phone);
            if (strlen($phone) < 10) continue;

            if ($whatsapp_api && $whatsapp_token) {
                // Send via WhatsApp Business API
                $response = wp_remote_post($whatsapp_api, [
                    'timeout' => 10,
                    'headers' => [
                        'Authorization' => 'Bearer ' . $whatsapp_token,
                        'Content-Type' => 'application/json',
                    ],
                    'body' => wp_json_encode([
                        'messaging_product' => 'whatsapp',
                        'to' => $phone,
                        'type' => 'text',
                        'text' => ['body' => $message],
                    ]),
                ]);
                if (!is_wp_error($response) && wp_remote_retrieve_response_code($response) < 300) {
                    $sent++;
                } else {
                    $failed++;
                }
            } else {
                // Log SMS for manual processing
                $wpdb->insert("{$pfx}esm_messages", [
                    'sender_id' => get_current_user_id(),
                    'recipient_id' => 0,
                    'subject' => 'WhatsApp/SMS: ' . $phone,
                    'body' => $message,
                    'date_sent' => current_time('mysql'),
                    'is_read' => 1,
                    'sync_id' => wp_generate_uuid4(),
                ]);
                $sent++;
            }
        }
        echo '<div class="esm-notice success">WhatsApp/SMS: ' . $sent . ' sent, ' . $failed . ' failed</div>';
    }
}

$notices = $wpdb->get_results("SELECT * FROM {$pfx}esm_notices ORDER BY date_posted DESC LIMIT 20");
$messages = $wpdb->get_results("SELECT m.*, u.display_name as sender_name FROM {$pfx}esm_messages m LEFT JOIN {$wpdb->users} u ON m.sender_id=u.ID ORDER BY m.date_sent DESC LIMIT 20");
$staff_list = $wpdb->get_results("SELECT * FROM {$pfx}esm_staff WHERE status='Active' ORDER BY last_name");
$active_notices = $wpdb->get_var("SELECT COUNT(*) FROM {$pfx}esm_notices WHERE is_active=1");
$total_messages = $wpdb->get_var("SELECT COUNT(*) FROM {$pfx}esm_messages");
?>
<div class="esm-wrap">
    <div class="esm-page-header">
        <div><h1>Communication</h1><p>Notices, messages, and WhatsApp/SMS notifications</p></div>
        <div class="actions">
            <a href="<?php echo admin_url('admin.php?page=esm-communication&action=add_notice'); ?>" class="esm-btn esm-btn-primary">+ New Notice</a>
            <a href="<?php echo admin_url('admin.php?page=esm-communication&action=send_message'); ?>" class="esm-btn esm-btn-secondary">Send Message</a>
            <a href="<?php echo admin_url('admin.php?page=esm-communication&action=send_sms'); ?>" class="esm-btn esm-btn-secondary">WhatsApp/SMS</a>
        </div>
    </div>

    <?php if ($action === 'add_notice'): ?>
    <div class="esm-card">
        <div class="esm-card-header"><h3>Post Notice</h3></div>
        <div class="esm-card-body">
            <form method="POST">
                <?php wp_nonce_field('esm_comm_action', 'esm_nonce'); ?>
                <input type="hidden" name="esm_action" value="add_notice">
                <div class="esm-form-grid">
                    <div class="esm-form-group"><label>Title *</label><input type="text" name="title" required style="width:100%;"></div>
                    <div class="esm-form-group">
                        <label>Category</label>
                        <select name="category">
                            <option value="General">General</option>
                            <option value="Urgent">Urgent</option>
                            <option value="Academic">Academic</option>
                            <option value="Sports">Sports</option>
                            <option value="Events">Events</option>
                            <option value="Holiday">Holiday</option>
                        </select>
                    </div>
                    <div class="esm-form-group">
                        <label>Target Audience</label>
                        <select name="target_audience">
                            <option value="All">All</option>
                            <option value="Students">Students Only</option>
                            <option value="Parents">Parents Only</option>
                            <option value="Staff">Staff Only</option>
                        </select>
                    </div>
                    <div class="esm-form-group"><label>Expiry Date</label><input type="date" name="expiry_date"></div>
                </div>
                <div class="esm-form-group"><label>Content *</label><textarea name="content" rows="6" required style="width:100%;" placeholder="Enter notice content..."></textarea></div>
                <p style="margin-top:16px;"><button type="submit" class="esm-btn esm-btn-primary">Post Notice</button></p>
            </form>
        </div>
    </div>

    <?php elseif ($action === 'send_message'): ?>
    <div class="esm-card">
        <div class="esm-card-header"><h3>Send Message</h3></div>
        <div class="esm-card-body">
            <form method="POST">
                <?php wp_nonce_field('esm_comm_action', 'esm_nonce'); ?>
                <input type="hidden" name="esm_action" value="send_message">
                <div class="esm-form-grid">
                    <div class="esm-form-group">
                        <label>Recipient (Staff) *</label>
                        <select name="recipient_id" required>
                            <?php foreach ($staff_list as $st): ?>
                            <option value="<?php echo $st->id; ?>"><?php echo esc_html($st->first_name . ' ' . $st->last_name . ' (' . $st->position . ')'); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="esm-form-group"><label>Subject *</label><input type="text" name="subject" required style="width:100%;"></div>
                </div>
                <div class="esm-form-group"><label>Message *</label><textarea name="body" rows="5" required style="width:100%;"></textarea></div>
                <p style="margin-top:16px;"><button type="submit" class="esm-btn esm-btn-primary">Send Message</button></p>
            </form>
        </div>
    </div>

    <?php elseif ($action === 'send_sms'): ?>
    <div class="esm-card">
        <div class="esm-card-header"><h3>WhatsApp/SMS Notifications</h3></div>
        <div class="esm-card-body">
            <div class="esm-notice" style="background:#dbeafe;color:#1e40af;border-left:4px solid #3b82f6;margin-bottom:16px;">
                Configure WhatsApp Business API in <a href="<?php echo admin_url('admin.php?page=esm-settings'); ?>">Settings</a> to enable automatic sending. Without configuration, messages are logged for manual processing.
            </div>
            <form method="POST">
                <?php wp_nonce_field('esm_comm_action', 'esm_nonce'); ?>
                <input type="hidden" name="esm_action" value="send_sms">
                <div class="esm-form-grid">
                    <div class="esm-form-group">
                        <label>Recipients *</label>
                        <select name="recipients" id="esm-sms-recipients">
                            <option value="all_parents">All Parents</option>
                            <option value="all_staff">All Staff</option>
                            <option value="custom">Custom Numbers</option>
                        </select>
                    </div>
                    <div class="esm-form-group" id="esm-custom-numbers-group" style="display:none;">
                        <label>Phone Numbers (comma-separated)</label>
                        <input type="text" name="custom_numbers" placeholder="+263771234567, +263772987654">
                    </div>
                </div>
                <div class="esm-form-group"><label>Message *</label><textarea name="sms_message" rows="4" required style="width:100%;" placeholder="Type your message..." maxlength="640"></textarea><small style="color:#6b7280;">WhatsApp: max 640 chars. Current: <span id="esm-sms-count">0</span>/640</small></div>
                <p style="margin-top:16px;"><button type="submit" class="esm-btn esm-btn-primary">Send WhatsApp/SMS</button></p>
            </form>
        </div>
    </div>
    <script>
    jQuery(document).ready(function($) {
        $('#esm-sms-recipients').on('change', function() {
            $('#esm-custom-numbers-group').toggle($(this).val() === 'custom');
        });
        $('textarea[name="sms_message"]').on('input', function() {
            $('#esm-sms-count').text($(this).val().length);
        });
    });
    </script>

    <?php else: ?>
    <!-- Dashboard -->
    <div class="esm-stats-grid">
        <div class="esm-stat-card">
            <div class="icon green"><span class="dashicons dashicons-megaphone"></span></div>
            <div class="info"><h3><?php echo intval($active_notices); ?></h3><p>Active Notices</p></div>
        </div>
        <div class="esm-stat-card">
            <div class="icon blue"><span class="dashicons dashicons-email"></span></div>
            <div class="info"><h3><?php echo intval($total_messages); ?></h3><p>Messages Sent</p></div>
        </div>
    </div>

    <div class="esm-grid-2">
        <div class="esm-card">
            <div class="esm-card-header"><h3>Recent Notices</h3></div>
            <div class="esm-card-body">
                <?php foreach (array_slice($notices, 0, 5) as $n): ?>
                <div style="border-left:4px solid <?php echo $n->category === 'Urgent' ? '#ef4444' : '#1a5632'; ?>;padding:12px 16px;margin-bottom:12px;background:#f9fafb;border-radius:0 8px 8px 0;">
                    <div style="display:flex;justify-content:space-between;align-items:center;">
                        <strong><?php echo esc_html($n->title); ?></strong>
                        <span class="esm-badge esm-badge-<?php echo $n->category === 'Urgent' ? 'danger' : 'info'; ?>"><?php echo esc_html($n->category); ?></span>
                    </div>
                    <p style="font-size:12px;color:#6b7280;margin-top:4px;"><?php echo esc_html(wp_trim_words($n->content, 20)); ?></p>
                    <small style="color:#9ca3af;"><?php echo date('M j, Y g:i A', strtotime($n->date_posted)); ?> · <?php echo esc_html($n->target_audience); ?></small>
                </div>
                <?php endforeach; ?>
                <?php if (empty($notices)): ?>
                <p style="text-align:center;color:#6b7280;">No notices yet.</p>
                <?php endif; ?>
            </div>
        </div>

        <div class="esm-card">
            <div class="esm-card-header"><h3>Recent Messages</h3></div>
            <div class="esm-card-body">
                <?php foreach (array_slice($messages, 0, 5) as $m): ?>
                <div style="border-bottom:1px solid #e5e7eb;padding:10px 0;">
                    <div style="display:flex;justify-content:space-between;">
                        <strong style="font-size:13px;"><?php echo esc_html($m->subject ?: '(No Subject)'); ?></strong>
                        <span style="font-size:11px;color:#6b7280;"><?php echo date('M j', strtotime($m->date_sent)); ?></span>
                    </div>
                    <p style="font-size:12px;color:#6b7280;margin-top:2px;"><?php echo esc_html(wp_trim_words($m->body, 15)); ?></p>
                    <small style="color:#9ca3af;">From: <?php echo esc_html($m->sender_name ?: 'System'); ?></small>
                </div>
                <?php endforeach; ?>
                <?php if (empty($messages)): ?>
                <p style="text-align:center;color:#6b7280;">No messages yet.</p>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- All Notices Table -->
    <div class="esm-card" style="margin-top:20px;">
        <div class="esm-card-header"><h3>All Notices</h3></div>
        <div class="esm-card-body">
            <table class="esm-table">
                <thead><tr><th>Title</th><th>Category</th><th>Audience</th><th>Posted</th><th>Expires</th><th>Status</th></tr></thead>
                <tbody>
                <?php foreach ($notices as $n): ?>
                    <tr>
                        <td><strong><?php echo esc_html($n->title); ?></strong></td>
                        <td><span class="esm-badge esm-badge-<?php echo $n->category === 'Urgent' ? 'danger' : ($n->category === 'Academic' ? 'info' : 'success'); ?>"><?php echo esc_html($n->category); ?></span></td>
                        <td><?php echo esc_html($n->target_audience); ?></td>
                        <td><?php echo date('M j, Y', strtotime($n->date_posted)); ?></td>
                        <td><?php echo $n->expiry_date ? date('M j, Y', strtotime($n->expiry_date)) : '-'; ?></td>
                        <td><span class="esm-badge esm-badge-<?php echo $n->is_active ? 'success' : 'warning'; ?>"><?php echo $n->is_active ? 'Active' : 'Inactive'; ?></span></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>
</div>
