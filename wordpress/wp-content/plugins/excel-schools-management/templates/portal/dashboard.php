<?php
if (!defined('ABSPATH')) exit;
global $wpdb; $pfx = $wpdb->prefix;
$user = wp_get_current_user();
$role  = ESM_Portal::get_user_esm_role($user);

$sa = $wpdb->get_var("SELECT COUNT(*) FROM {$pfx}esm_students WHERE status='Active'");
$st = $wpdb->get_var("SELECT COUNT(*) FROM {$pfx}esm_staff WHERE status='Active'");
$tc = $wpdb->get_var("SELECT COUNT(*) FROM {$pfx}esm_classes");
$ft = $wpdb->get_var("SELECT COALESCE(SUM(amount),0) FROM {$pfx}esm_fee_payments WHERE payment_date=CURDATE()");
$fm = $wpdb->get_var("SELECT COALESCE(SUM(amount),0) FROM {$pfx}esm_fee_payments WHERE YEAR(payment_date)=YEAR(CURDATE()) AND MONTH(payment_date)=MONTH(CURDATE())");
$bi = $wpdb->get_var("SELECT COUNT(*) FROM {$pfx}esm_book_issues WHERE status='Issued'");
$rs = $wpdb->get_results("SELECT * FROM {$pfx}esm_students WHERE status='Active' ORDER BY created_at DESC LIMIT 5");
$rp = $wpdb->get_results("SELECT fp.*, s.first_name, s.last_name FROM {$pfx}esm_fee_payments fp LEFT JOIN {$pfx}esm_students s ON fp.student_id=s.id ORDER BY fp.created_at DESC LIMIT 5");
$nt = $wpdb->get_results("SELECT * FROM {$pfx}esm_notices WHERE is_active=1 ORDER BY date_posted DESC LIMIT 5");
?>

<div class="ph"><div><h1>Dashboard</h1><p>Welcome back, <?php echo esc_html($user->display_name); ?>!</p></div></div>

<?php if ($role === 'esm_parent'): ?>
<div class="cd" style="border-left:4px solid var(--primary);margin-bottom:20px"><div class="cd-b" style="display:flex;align-items:center;gap:16px">
<div style="width:48px;height:48px;background:var(--primary);color:#fff;border-radius:12px;display:flex;align-items:center;justify-content:center;font-size:20px"><i class="fas fa-home"></i></div>
<div style="flex:1"><h3 style="margin:0">Parent Portal</h3><p style="margin:0;color:var(--text-light);font-size:13px">View your children's attendance, results, and fees.</p></div>
<a href="<?php echo esc_url(home_url('/sms/parent-portal/')); ?>" class="btn btn-p"><i class="fas fa-arrow-right"></i> Go to Portal</a>
</div></div>
<?php elseif ($role === 'esm_student'): ?>
<div class="cd" style="border-left:4px solid var(--primary);margin-bottom:20px"><div class="cd-b" style="display:flex;align-items:center;gap:16px">
<div style="width:48px;height:48px;background:var(--primary);color:#fff;border-radius:12px;display:flex;align-items:center;justify-content:center;font-size:20px"><i class="fas fa-home"></i></div>
<div style="flex:1"><h3 style="margin:0">Student Portal</h3><p style="margin:0;color:var(--text-light);font-size:13px">View your results, attendance, and timetable.</p></div>
<a href="<?php echo esc_url(home_url('/sms/student-portal/')); ?>" class="btn btn-p"><i class="fas fa-arrow-right"></i> Go to Portal</a>
</div></div>
<?php endif; ?>

<div class="sg">
<?php if (in_array($role, ['esm_super_admin','esm_bursar'])): ?>
<div class="sc"><div class="ic gn"><i class="fas fa-user-graduate"></i></div><div class="inf"><h3><?php echo intval($sa); ?></h3><p>Total Students</p></div></div>
<?php endif; ?>
<?php if ($role === 'esm_super_admin'): ?>
<div class="sc"><div class="ic bl"><i class="fas fa-chalkboard-teacher"></i></div><div class="inf"><h3><?php echo intval($st); ?></h3><p>Total Staff</p></div></div>
<?php endif; ?>
<?php if (in_array($role, ['esm_super_admin','esm_accountant','esm_bursar'])): ?>
<div class="sc"><div class="ic yl"><i class="fas fa-dollar-sign"></i></div><div class="inf"><h3>$<?php echo number_format(floatval($fm),2); ?></h3><p>Fees This Month</p></div></div>
<div class="sc"><div class="ic pr"><i class="fas fa-receipt"></i></div><div class="inf"><h3>$<?php echo number_format(floatval($ft),2); ?></h3><p>Fees Today</p></div></div>
<?php endif; ?>
<?php if (in_array($role, ['esm_super_admin','esm_teacher','esm_bursar'])): ?>
<div class="sc"><div class="ic rd"><i class="fas fa-clipboard-check"></i></div><div class="inf"><h3><?php echo intval($tc); ?></h3><p>Classes</p></div></div>
<?php endif; ?>
<?php if ($role === 'esm_super_admin'): ?>
<div class="sc"><div class="ic or"><i class="fas fa-book"></i></div><div class="inf"><h3><?php echo intval($bi); ?></h3><p>Books Issued</p></div></div>
<?php endif; ?>
</div>

<?php if (in_array($role, ['esm_super_admin','esm_bursar']) && $rs): ?>
<div class="g2">
<div class="cd"><div class="cd-h"><h3><i class="fas fa-user-graduate" style="color:var(--primary);margin-right:8px"></i>Recent Students</h3></div><div class="cd-b">
<table class="et"><thead><tr><th>Adm No.</th><th>Name</th><th>Class</th></tr></thead><tbody>
<?php foreach ($rs as $s): ?><tr><td><?php echo esc_html($s->admission_number); ?></td><td><?php echo esc_html($s->first_name.' '.$s->last_name); ?></td><td><?php echo esc_html($s->class_name??'-'); ?></td></tr><?php endforeach; ?>
</tbody></table></div></div>
<div class="cd"><div class="cd-h"><h3><i class="fas fa-dollar-sign" style="color:var(--secondary);margin-right:8px"></i>Recent Payments</h3></div><div class="cd-b">
<table class="et"><thead><tr><th>Student</th><th>Amount</th><th>Date</th></tr></thead><tbody>
<?php foreach ($rp as $p): ?><tr><td><?php echo esc_html(($p->first_name??'').' ' .($p->last_name??'')); ?></td><td style="color:var(--success);font-weight:600">$<?php echo number_format(floatval($p->amount),2); ?></td><td style="font-size:12px;color:var(--text-light)"><?php echo esc_html($p->payment_date); ?></td></tr><?php endforeach; ?>
</tbody></table></div></div>
</div>
<?php endif; ?>

<?php if ($nt): ?>
<div class="cd" style="margin-top:20px"><div class="cd-h"><h3><i class="fas fa-bullhorn" style="color:var(--accent);margin-right:8px"></i>Recent Notices</h3></div><div class="cd-b">
<?php foreach ($nt as $n): ?>
<div style="border-left:4px solid var(--primary);padding:12px 16px;margin-bottom:12px;background:var(--bg);border-radius:0 8px 8px 0">
<h4 style="margin:0 0 4px"><?php echo esc_html($n->title); ?></h4>
<p style="font-size:12px;color:var(--text-light);margin:0 0 8px"><?php echo date('M j, Y',strtotime($n->date_posted)); ?></p>
<p style="font-size:13px;line-height:1.5"><?php echo esc_html($n->content); ?></p></div>
<?php endforeach; ?></div></div>
<?php endif; ?>
