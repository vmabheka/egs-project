<?php
if (!defined('ABSPATH')) exit;
global $wpdb;
$pfx = $wpdb->prefix;
$user = wp_get_current_user();
$role = ESM_Portal::get_user_esm_role($user);
$nonce = wp_create_nonce('esm_portal_nonce');
$ajax_url = admin_url('admin-ajax.php');

$smtp_host = get_option('esm_smtp_host', '');
$smtp_user = get_option('esm_smtp_user', '');
$smtp_configured = !empty($smtp_host) && !empty($smtp_user);

// Get classes for dropdown
$classes = $wpdb->get_results("SELECT id, name FROM {$pfx}esm_classes ORDER BY name");
?>

<div class="ph"><div><h1><i class="fas fa-envelope" style="color:var(--primary)"></i> Email Notifications</h1><p>Send email messages to parents, staff, or custom recipients</p></div></div>

<?php if (!$smtp_configured): ?>
<div class="cd" style="border-left:4px solid var(--warning);margin-bottom:20px"><div class="cd-b" style="display:flex;align-items:center;gap:16px">
<div style="width:48px;height:48px;background:var(--warning);color:#fff;border-radius:12px;display:flex;align-items:center;justify-content:center;font-size:20px"><i class="fas fa-exclamation-triangle"></i></div>
<div style="flex:1"><h3 style="margin:0">SMTP Not Configured</h3><p style="margin:4px 0 0;color:var(--text-light);font-size:13px">Email sending requires SMTP configuration. Contact the administrator to set up SMTP in Settings.</p></div>
</div></div>
<?php endif; ?>

<div class="g2">
<div class="cd"><div class="cd-h"><h3><i class="fas fa-paper-plane" style="color:var(--primary)"></i> Compose Email</h3></div><div class="cd-b">
<form id="esm-email-form">
  <div class="fg"><label>Recipients *</label>
  <select name="target" id="em-target" required>
    <option value="all_parents">All Parents</option>
    <option value="all_staff">All Staff</option>
    <option value="custom">Custom Emails</option>
    <?php foreach ($classes as $c): ?>
    <option value="class_<?php echo intval($c->id); ?>">Class: <?php echo esc_html($c->name); ?></option>
    <?php endforeach; ?>
  </select></div>
  <div class="fg" id="em-custom-group" style="display:none"><label>Custom Emails (comma-separated)</label><textarea id="em-custom-emails" rows="2" placeholder="parent1@email.com, parent2@email.com" style="width:100%;padding:10px;border:1px solid var(--border);border-radius:8px;font-size:13px"></textarea></div>
  <div class="fg"><label>Subject *</label><input type="text" id="em-subject" required placeholder="Email subject" style="width:100%;padding:10px;border:1px solid var(--border);border-radius:8px;font-size:13px"></div>
  <div class="fg"><label>Message *</label><textarea id="em-message" rows="6" required placeholder="Type your message here..." style="width:100%;padding:10px;border:1px solid var(--border);border-radius:8px;font-size:13px"></textarea></div>
  <div id="em-result" style="display:none;padding:10px 16px;border-radius:8px;margin-bottom:12px;font-size:13px"></div>
  <button type="submit" class="btn btn-p" <?php if (!$smtp_configured) echo 'disabled'; ?>><i class="fas fa-paper-plane"></i> Send Email</button>
</form>
</div></div>

<div class="cd"><div class="cd-h"><h3><i class="fas fa-info-circle" style="color:var(--info)"></i> SMTP Status</h3></div><div class="cd-b">
<table style="width:100%;border-collapse:collapse;font-size:13px">
<tr style="border-bottom:1px solid var(--border)"><td style="padding:8px 0;font-weight:600">Status</td><td style="padding:8px 0">
<?php if ($smtp_configured): ?>
<span class="bdg bdg-s">Configured</span>
<?php else: ?>
<span class="bdg bdg-d">Not Configured</span>
<?php endif; ?>
</td></tr>
<tr style="border-bottom:1px solid var(--border)"><td style="padding:8px 0;font-weight:600">SMTP Host</td><td style="padding:8px 0"><?php echo $smtp_configured ? esc_html($smtp_host) : '—'; ?></td></tr>
<tr style="border-bottom:1px solid var(--border)"><td style="padding:8px 0;font-weight:600">Encryption</td><td style="padding:8px 0">TLS/STARTTLS</td></tr>
</table>
</div></div>
</div>

<script>
(function($){
$('#em-target').on('change', function(){ $('#em-custom-group').toggle(this.value==='custom'); });
$('#esm-email-form').on('submit', function(e){
  e.preventDefault();
  var res=$('#em-result').hide();
  var fd=new FormData();
  fd.append('action','esm_send_email');
  fd.append('nonce','<?php echo esc_js(wp_create_nonce('esm_nonce')); ?>');
  fd.append('target',$('#em-target').val());
  fd.append('subject',$('#em-subject').val());
  fd.append('message',$('#em-message').val());
  fd.append('custom_emails',$('#em-custom-emails').val());
  $.post(ajaxurl, {action:'esm_send_email',nonce:'<?php echo esc_js(wp_create_nonce('esm_nonce')); ?>',target:$('#em-target').val(),subject:$('#em-subject').val(),message:$('#em-message').val(),custom_emails:$('#em-custom-emails').val()}, function(r){
    if(r.success){res.css({background:'#d1fae5',color:'#065f46',borderLeft:'4px solid var(--success)'}).text('Email: '+r.data.sent+' of '+r.data.total+' sent.').show();}
    else{res.css({background:'#fee2e2',color:'#991b1b',borderLeft:'4px solid var(--danger)'}).text(r.data||'Error').show();}
  }).fail(function(){res.css({background:'#fee2e2',color:'#991b1b'}).text('Network error.').show();});
});
})(jQuery);
</script>
