<?php
if (!defined('ABSPATH')) exit;
?>
<?php if (!$data): ?>
<div class="ph"><div><h1><i class="fas fa-user-graduate" style="color:var(--primary)"></i> Student Portal</h1></div></div>
<div class="cd"><div class="cd-b" style="text-align:center;padding:60px;color:var(--text-light)">
<i class="fas fa-link" style="font-size:48px;margin-bottom:16px;opacity:.3"></i>
<h3>Profile Not Linked</h3><p>Contact the administrator to link your account.</p></div></div>
<?php else: $s=$data['student']; ?>

<div class="ph"><div><h1><i class="fas fa-user-graduate" style="color:var(--primary)"></i> Student Portal</h1><p>Welcome, <?php echo esc_html($s->first_name.' '.$s->last_name); ?></p></div></div>

<div class="cd" style="margin-bottom:20px">
<div style="background:linear-gradient(135deg,var(--primary),var(--primary-light));color:#fff;padding:20px 24px;display:flex;align-items:center;gap:16px;border-radius:12px 12px 0 0">
<div style="width:56px;height:56px;background:rgba(255,255,255,.2);border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:24px;font-weight:700"><?php echo esc_html(substr($s->first_name,0,1).substr($s->last_name,0,1)); ?></div>
<div><h2 style="margin:0;font-size:18px"><?php echo esc_html($s->first_name.' '.$s->last_name); ?></h2>
<p style="margin:2px 0 0;opacity:.8;font-size:13px">Adm #<?php echo esc_html($s->admission_number); ?> | <?php echo esc_html($s->class_name??'No Class'); ?> | <?php echo esc_html($data['classification']); ?></p></div>
</div>
</div>

<div class="sg">
<div class="sc"><div class="ic gn"><i class="fas fa-dollar-sign"></i></div><div class="inf"><h3>$<?php echo number_format($data['total_paid'],2); ?></h3><p>Total Paid</p></div></div>
<div class="sc"><div class="ic <?php echo $data['balance']>0?'rd':'gn'; ?>"><i class="fas fa-balance-scale"></i></div><div class="inf"><h3>$<?php echo number_format($data['balance'],2); ?></h3><p>Balance</p></div></div>
<div class="sc"><div class="ic bl"><i class="fas fa-chart-line"></i></div><div class="inf"><h3><?php echo count($data['results']); ?></h3><p>Exam Results</p></div></div>
<div class="sc"><div class="ic pr"><i class="fas fa-calendar-check"></i></div><div class="inf"><h3><?php $pr=array_filter($data['attendances'],function($a){return $a->status==='Present';}); echo count($pr).'/'.count($data['attendances']); ?></h3><p>Present (Recent)</p></div></div>
</div>

<div class="g2">
<div class="cd"><div class="cd-h"><h3>💰 Fee Details</h3></div><div class="cd-b">
<table style="width:100%;border-collapse:collapse">
<tr style="border-bottom:1px solid var(--border)"><td style="padding:8px 0;font-weight:600">Total Due</td><td style="padding:8px 0;text-align:right">$<?php echo number_format($data['total_due'],2); ?></td></tr>
<?php $sch=$data['total_due']-$data['net_due']; if($sch>0): ?>
<tr style="border-bottom:1px solid var(--border)"><td style="padding:8px 0;font-weight:600;color:var(--success)">Scholarship</td><td style="padding:8px 0;text-align:right;color:var(--success)">-$<?php echo number_format($sch,2); ?></td></tr>
<?php endif; ?>
<tr style="border-bottom:1px solid var(--border)"><td style="padding:8px 0;font-weight:600;color:var(--success)">Paid</td><td style="padding:8px 0;text-align:right;color:var(--success)">$<?php echo number_format($data['total_paid'],2); ?></td></tr>
<tr><td style="padding:8px 0;font-weight:700;font-size:16px">Balance</td><td style="padding:8px 0;text-align:right;font-weight:700;font-size:16px;color:<?php echo $data['balance']>0?'var(--danger)':'var(--success)'; ?>">$<?php echo number_format($data['balance'],2); ?></td></tr>
</table></div></div>

<div class="cd"><div class="cd-h"><h3>📋 Recent Attendance</h3></div><div class="cd-b">
<?php if (!empty($data['attendances'])): ?>
<table class="et"><thead><tr><th>Date</th><th style="text-align:center">Status</th></tr></thead><tbody>
<?php foreach(array_slice($data['attendances'],0,10) as $a): ?>
<tr><td><?php echo date('M j, Y',strtotime($a->date)); ?></td><td style="text-align:center;font-weight:600;color:<?php echo $a->status==='Present'?'#065f46':'#991b1b'; ?>"><?php echo esc_html($a->status); ?></td></tr>
<?php endforeach; ?></tbody></table>
<?php else: ?><p style="color:var(--text-light);text-align:center;padding:20px">No attendance records.</p><?php endif; ?>
</div></div>
</div>

<?php if (!empty($data['results'])): ?>
<div class="cd"><div class="cd-h"><h3>📊 Exam Results</h3></div><div class="cd-b">
<table class="et"><thead><tr><th>Subject</th><th style="text-align:center">Marks</th><th style="text-align:center">Grade</th></tr></thead><tbody>
<?php foreach($data['results'] as $r): ?>
<tr><td><?php echo esc_html($r->subject_name??'N/A'); ?></td><td style="text-align:center"><?php echo intval($r->marks_obtained).'/'.intval($r->marks_total); ?></td><td style="text-align:center;font-weight:700"><?php echo esc_html($r->grade); ?></td></tr>
<?php endforeach; ?></tbody></table></div></div>
<?php endif; ?>

<?php if (!empty($data['timetable'])): ?>
<div class="cd"><div class="cd-h"><h3>📅 Timetable</h3></div><div class="cd-b" style="overflow-x:auto">
<?php
$days=['Monday','Tuesday','Wednesday','Thursday','Friday']; $tt=[]; $mp=0;
foreach($data['timetable'] as $sl){$tt[$sl->day_of_week][$sl->period]=$sl;if($sl->period>$mp)$mp=$sl->period;}
?>
<table style="width:100%;border-collapse:collapse;font-size:12px">
<thead><tr style="background:var(--primary);color:#fff"><th style="padding:8px">Period</th><?php foreach($days as $d) echo '<th style="padding:8px">'.$d.'</th>'; ?></tr></thead><tbody>
<?php for($p=1;$p<=$mp;$p++): ?>
<tr style="border-bottom:1px solid var(--border)"><td style="padding:6px 8px;font-weight:600;background:var(--bg)">P<?php echo $p; ?></td>
<?php foreach($days as $d): $sl=$tt[$d][$p]??null; ?>
<td style="padding:6px 8px;min-width:100px"><?php if($sl): ?><div style="font-weight:600;color:var(--primary)"><?php echo esc_html($sl->subject_name?:'Free'); ?></div><div style="font-size:10px;color:var(--text-light)"><?php echo $sl->start_time.'-'.$sl->end_time; ?></div><?php else: ?><span style="color:#d1d5db">—</span><?php endif; ?></td>
<?php endforeach; ?></tr>
<?php endfor; ?>
</tbody></table></div></div>
<?php endif; ?>

<?php if (!empty($data['notices'])): ?>
<div class="cd"><div class="cd-h"><h3>📢 Notices</h3></div><div class="cd-b">
<?php foreach($data['notices'] as $n): ?>
<div style="border-left:4px solid var(--primary);padding:12px 16px;margin-bottom:12px;background:var(--bg);border-radius:0 8px 8px 0">
<h4 style="margin:0 0 4px"><?php echo esc_html($n->title); ?></h4>
<p style="font-size:12px;color:var(--text-light);margin:0 0 8px"><?php echo date('M j, Y',strtotime($n->date_posted)); ?></p>
<p style="font-size:13px;line-height:1.5"><?php echo esc_html($n->content); ?></p></div>
<?php endforeach; ?></div></div>
<?php endif; ?>

<?php endif; ?>
