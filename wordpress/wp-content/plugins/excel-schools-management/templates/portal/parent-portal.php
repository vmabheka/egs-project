<?php
if (!defined('ABSPATH')) exit;
?>
<div class="ph"><div><h1><i class="fas fa-home" style="color:var(--primary)"></i> Parent Portal</h1><p>View your children's academic progress, fees, and notices</p></div></div>

<?php if (empty($children_data)): ?>
<div class="cd"><div class="cd-b" style="text-align:center;padding:60px 20px;color:var(--text-light)">
<i class="fas fa-link" style="font-size:48px;margin-bottom:16px;opacity:.3"></i>
<h3>No Children Linked</h3><p>Your parent account is not yet linked to any student records. Please contact the school administrator.</p>
</div></div>
<?php else: ?>

<?php foreach ($children_data as $child): $s = $child['student']; ?>
<div class="cd" style="margin-bottom:24px">
<div style="background:linear-gradient(135deg,var(--primary),var(--primary-light));color:#fff;padding:20px 24px;display:flex;align-items:center;gap:16px;border-radius:12px 12px 0 0">
<div style="width:48px;height:48px;background:rgba(255,255,255,.2);border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:20px;font-weight:700"><?php echo esc_html(substr($s->first_name,0,1).substr($s->last_name,0,1)); ?></div>
<div><h2 style="margin:0;font-size:18px"><?php echo esc_html($s->first_name.' '.$s->last_name); ?></h2>
<p style="margin:2px 0 0;opacity:.8;font-size:13px">Adm #<?php echo esc_html($s->admission_number); ?> | <?php echo esc_html($s->class_name??'No Class'); ?> | <?php echo esc_html($child['classification']); ?></p></div>
</div>
<div class="cd-b">
<div style="display:grid;grid-template-columns:repeat(3,1fr);gap:12px;margin-bottom:20px">
<div style="background:var(--bg);padding:16px;border-radius:8px;text-align:center"><div style="font-size:11px;color:var(--text-light)">Net Due</div><div style="font-size:20px;font-weight:700">$<?php echo number_format($child['net_due'],2); ?></div></div>
<div style="background:var(--bg);padding:16px;border-radius:8px;text-align:center"><div style="font-size:11px;color:var(--text-light)">Paid</div><div style="font-size:20px;font-weight:700;color:var(--success)">$<?php echo number_format($child['total_paid'],2); ?></div></div>
<div style="background:var(--bg);padding:16px;border-radius:8px;text-align:center"><div style="font-size:11px;color:var(--text-light)">Balance</div><div style="font-size:20px;font-weight:700;color:<?php echo $child['balance']>0?'var(--danger)':'var(--success)'; ?>">$<?php echo number_format($child['balance'],2); ?></div></div>
</div>

<?php if (!empty($child['results'])): ?>
<h3 style="color:var(--primary);font-size:15px;margin-bottom:12px">📊 Exam Results</h3>
<table class="et" style="margin-bottom:20px"><thead><tr><th>Subject</th><th style="text-align:center">Marks</th><th style="text-align:center">Grade</th></tr></thead><tbody>
<?php foreach ($child['results'] as $r): ?><tr><td><?php echo esc_html($r->subject_name??'N/A'); ?></td><td style="text-align:center"><?php echo intval($r->marks_obtained).'/'.intval($r->marks_total); ?></td><td style="text-align:center;font-weight:700"><?php echo esc_html($r->grade); ?></td></tr><?php endforeach; ?>
</tbody></table>
<?php endif; ?>

<?php if (!empty($child['attendances'])): ?>
<h3 style="color:var(--primary);font-size:15px;margin-bottom:12px">📋 Recent Attendance</h3>
<table class="et" style="margin-bottom:20px"><thead><tr><th>Date</th><th style="text-align:center">Status</th></tr></thead><tbody>
<?php foreach (array_slice($child['attendances'],0,10) as $a): ?><tr><td><?php echo date('M j, Y',strtotime($a->date)); ?></td><td style="text-align:center;font-weight:600;color:<?php echo $a->status==='Present'?'#065f46':'#991b1b'; ?>"><?php echo esc_html($a->status); ?></td></tr><?php endforeach; ?>
</tbody></table>
<?php endif; ?>

<?php if (!empty($child['payments'])): ?>
<h3 style="color:var(--primary);font-size:15px;margin-bottom:12px">🧾 Payment History</h3>
<table class="et"><thead><tr><th>Date</th><th>Receipt</th><th style="text-align:right">Amount</th></tr></thead><tbody>
<?php foreach ($child['payments'] as $p): ?><tr><td><?php echo date('M j, Y',strtotime($p->payment_date)); ?></td><td><?php echo esc_html($p->receipt_number); ?></td><td style="text-align:right;font-weight:600;color:var(--success)">$<?php echo number_format(floatval($p->amount),2); ?></td></tr><?php endforeach; ?>
</tbody></table>
<?php endif; ?>
</div></div>
<?php endforeach; ?>

<?php if (!empty($notices)): ?>
<div class="cd"><div class="cd-h"><h3>📢 Notices</h3></div><div class="cd-b">
<?php foreach ($notices as $n): ?>
<div style="border-left:4px solid var(--primary);padding:12px 16px;margin-bottom:12px;background:var(--bg);border-radius:0 8px 8px 0">
<h4 style="margin:0 0 4px"><?php echo esc_html($n->title); ?></h4>
<p style="font-size:12px;color:var(--text-light);margin:0 0 8px"><?php echo date('M j, Y',strtotime($n->date_posted)); ?></p>
<p style="font-size:13px;line-height:1.5"><?php echo esc_html($n->content); ?></p></div>
<?php endforeach; ?></div></div>
<?php endif; ?>

<?php endif; ?>
