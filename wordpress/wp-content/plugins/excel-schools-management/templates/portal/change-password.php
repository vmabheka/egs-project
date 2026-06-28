<?php
if (!defined('ABSPATH')) exit;
$user = wp_get_current_user();
$nonce = wp_create_nonce('esm_portal_nonce');
$ajax_url = admin_url('admin-ajax.php');
?>
<div class="ph"><div><h1><i class="fas fa-key" style="color:var(--primary)"></i> Change Password</h1><p>Update your account password</p></div></div>

<div class="cd" style="max-width:500px">
<div class="cd-b">
<form id="esm-cp-form">
  <div class="fg"><label>Current Password *</label><input type="password" id="cp-current" required placeholder="Enter current password"></div>
  <div class="fg"><label>New Password *</label><input type="password" id="cp-new" required minlength="6" placeholder="Min 6 characters"></div>
  <div class="fg"><label>Confirm New Password *</label><input type="password" id="cp-confirm" required minlength="6" placeholder="Re-enter new password"></div>
  <div id="cp-msg" style="display:none;padding:10px 16px;border-radius:8px;margin-bottom:16px;font-size:13px"></div>
  <button type="submit" class="btn btn-p"><i class="fas fa-save"></i> Change Password</button>
</form>
</div></div>

<script>
(function($){
$('#esm-cp-form').on('submit', function(e){
  e.preventDefault();
  var msg = $('#cp-msg');
  msg.hide().removeClass('bdg-s bdg-d');
  var fd = new FormData();
  fd.append('action','esm_portal_change_password');
  fd.append('nonce','<?php echo esc_js($nonce); ?>');
  fd.append('current_password',$('#cp-current').val());
  fd.append('new_password',$('#cp-new').val());
  fd.append('confirm_password',$('#cp-confirm').val());
  fetch('<?php echo esc_url($ajax_url); ?>',{method:'POST',body:fd,credentials:'same-origin'})
  .then(function(r){return r.json()})
  .then(function(d){
    if(d.success){
      msg.css({background:'#d1fae5',color:'#065f46',borderLeft:'4px solid var(--success)'}).text(d.data.message||'Password changed.').show();
      setTimeout(function(){window.location.href='<?php echo esc_url(home_url("/sms/login/")); ?>';},2000);
    } else {
      msg.css({background:'#fee2e2',color:'#991b1b',borderLeft:'4px solid var(--danger)'}).text(d.data||'Error').show();
    }
  })
  .catch(function(){msg.css({background:'#fee2e2',color:'#991b1b',borderLeft:'4px solid var(--danger)'}).text('Network error.').show();});
});
})(jQuery);
</script>
