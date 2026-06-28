<?php
if (!defined('ABSPATH')) exit;
// Staff-only user management
$staff_roles = [
    'esm_super_admin'=>['Super Admin','#ef4444','Directors & Principals — Full system access'],
    'esm_accountant' =>['Accountant','#10b981','Financial management — Fees, payments, reports'],
    'esm_bursar'     =>['Bursar','#3b82f6','Student admissions & financial oversight'],
    'esm_teacher'    =>['Teacher','#f59e0b','Academic — Attendance, exams, class management'],
];
?>

<div class="ph">
  <div><h1><i class="fas fa-users-cog" style="color:var(--primary)"></i> Staff User Management</h1><p>Manage staff accounts and role assignments</p></div>
  <div class="ac"><button class="btn btn-p" id="esm-add-btn"><i class="fas fa-plus"></i> Add Staff User</button></div>
</div>

<!-- Info Banner -->
<div class="cd" style="border-left:4px solid var(--info);margin-bottom:20px"><div class="cd-b" style="display:flex;align-items:center;gap:12px">
<i class="fas fa-info-circle" style="color:var(--info);font-size:20px"></i>
<p style="margin:0;font-size:13px"><strong>Staff-Only:</strong> Only staff members receive user accounts with system roles. Students and parents access the system through their own linked portals.</p>
</div></div>

<!-- Role Legend -->
<div class="cd"><div class="cd-h"><h3><i class="fas fa-shield-alt" style="color:var(--primary)"></i> Staff Roles</h3></div><div class="cd-b">
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:12px">
<?php foreach ($staff_roles as $k=>$v): ?>
<div style="border:1px solid var(--border);border-radius:8px;padding:14px;border-left:4px solid <?php echo esc_attr($v[1]); ?>">
<h4 style="margin:0 0 4px"><?php echo esc_html($v[0]); ?></h4>
<p style="font-size:12px;color:var(--text-light);margin:0"><?php echo esc_html($v[2]); ?></p></div>
<?php endforeach; ?>
</div></div></div>

<!-- Users Table -->
<div class="cd"><div class="cd-h"><h3>Staff User Accounts</h3></div><div class="cd-b">
<table class="et"><thead><tr><th>Staff Member</th><th>Username</th><th>Role</th><th>Status</th><th>Position</th><th>Actions</th></tr></thead>
<tbody id="esm-utb"><tr><td colspan="6" style="text-align:center;padding:24px;color:#6b7280"><i class="fas fa-spinner fa-spin"></i> Loading…</td></tr></tbody>
</table></div></div>

<!-- Add/Edit Modal -->
<div id="esm-umodal" class="mo">
  <div class="mo-c">
    <div class="mo-h"><h3 id="um-title">Add Staff User</h3><button class="mo-x um-close"><i class="fas fa-times"></i></button></div>
    <form id="um-form" class="mo-b">
      <input type="hidden" id="um-id" value="">
      <div class="fgr">
        <div class="fg"><label>Username *</label><input type="text" id="um-uname" required placeholder="e.g. jdoe"></div>
        <div class="fg"><label>Email</label><input type="email" id="um-email" placeholder="email@school.com"></div>
      </div>
      <div class="fgr">
        <div class="fg"><label id="um-pw-label">Password *</label><input type="password" id="um-pw" required minlength="6" placeholder="Min 6 characters"></div>
        <div class="fg"><label>Role *</label><select id="um-role" required>
          <?php foreach ($staff_roles as $k=>$v): ?><option value="<?php echo esc_attr($k); ?>"><?php echo esc_html($v[0]); ?></option><?php endforeach; ?>
        </select></div>
      </div>
      <div class="fg"><label>Link to Staff Member</label><select id="um-link-type"><option value="none">No link</option><option value="staff">Link to Staff</option></select></div>
      <div class="fg" id="um-link-group" style="display:none"><label>Select Staff</label><select id="um-link-id"><option value="">— Select —</option></select></div>
      <div class="fg"><label style="display:flex;align-items:center;gap:8px"><input type="checkbox" id="um-active" checked style="width:18px;height:18px;accent-color:var(--primary)"> Account Active</label></div>
      <div style="display:flex;gap:12px;margin-top:20px"><button type="submit" class="btn btn-p"><i class="fas fa-save"></i> Save</button><button type="button" class="btn btn-s um-close">Cancel</button></div>
    </form>
  </div>
</div>
