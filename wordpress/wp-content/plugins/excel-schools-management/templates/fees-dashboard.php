<?php if (!defined('ABSPATH')) exit;
global $wpdb; $pfx = $wpdb->prefix;
$fee_levels = $wpdb->get_results("SELECT * FROM {$pfx}esm_fee_levels ORDER BY id");
$total_students = $wpdb->get_var("SELECT COUNT(*) FROM {$pfx}esm_students WHERE status='Active'");
$total_collected = $wpdb->get_var("SELECT COALESCE(SUM(amount),0) FROM {$pfx}esm_fee_payments WHERE YEAR(payment_date)=YEAR(CURDATE()) AND MONTH(payment_date)=MONTH(CURDATE())");
$recent_payments = $wpdb->get_results("SELECT fp.*, s.first_name, s.last_name, s.admission_number FROM {$pfx}esm_fee_payments fp LEFT JOIN {$pfx}esm_students s ON fp.student_id=s.id ORDER BY fp.created_at DESC LIMIT 20");
$active_students = $wpdb->get_results("SELECT id, first_name, last_name, admission_number FROM {$pfx}esm_students WHERE status='Active' ORDER BY last_name, first_name");
$current_user = wp_get_current_user();
$user_role = '';
$esm_roles = ['esm_super_admin','esm_accountant','esm_bursar','esm_teacher','esm_parent','esm_student'];
foreach ($esm_roles as $r) { if (in_array($r, (array)$current_user->roles)) { $user_role = $r; break; } }
if (!$user_role && in_array('administrator', (array)$current_user->roles)) $user_role = 'esm_super_admin';
$can_record = in_array($user_role, ['esm_super_admin','esm_accountant','esm_bursar']);
?>
<div class="esm-wrap">
    <div class="esm-page-header">
        <div><h1><i class="fas fa-dollar-sign" style="color:var(--primary)"></i> Fee Management</h1></div>
        <?php if ($can_record): ?>
        <button onclick="document.getElementById('pay-modal').style.display='flex'" class="btn btn-p" style="display:inline-flex;align-items:center;gap:6px;padding:8px 16px;border:none;border-radius:8px;font-size:13px;font-weight:500;cursor:pointer;color:#fff;background:var(--primary)">
            <i class="fas fa-plus-circle"></i> Record Payment
        </button>
        <?php endif; ?>
    </div>

    <div class="sg" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:16px;margin-bottom:24px">
        <div class="sc" style="background:#fff;border-radius:12px;padding:20px;border:1px solid #e5e7eb;display:flex;align-items:center;gap:16px">
            <div class="ic gn" style="width:48px;height:48px;border-radius:12px;display:flex;align-items:center;justify-content:center;font-size:20px;background:#d1fae5;color:#065f46"><i class="fas fa-users"></i></div>
            <div class="inf"><h3 style="font-size:24px;font-weight:700"><?php echo intval($total_students); ?></h3><p style="font-size:12px;color:#6b7280">Active Students</p></div>
        </div>
        <div class="sc" style="background:#fff;border-radius:12px;padding:20px;border:1px solid #e5e7eb;display:flex;align-items:center;gap:16px">
            <div class="ic yl" style="width:48px;height:48px;border-radius:12px;display:flex;align-items:center;justify-content:center;font-size:20px;background:#fef3c7;color:#92400e"><i class="fas fa-money-bill-wave"></i></div>
            <div class="inf"><h3 style="font-size:24px;font-weight:700">$<?php echo number_format(floatval($total_collected), 2); ?></h3><p style="font-size:12px;color:#6b7280">Collected This Month</p></div>
        </div>
    </div>

    <!-- Fee Levels -->
    <div class="cd" style="background:#fff;border-radius:12px;border:1px solid #e5e7eb;overflow:hidden;margin-bottom:20px">
        <div class="cd-h" style="padding:16px 20px;border-bottom:1px solid #e5e7eb"><h3 style="font-size:15px;font-weight:600;margin:0">Fee Levels</h3></div>
        <div class="cd-b" style="padding:20px">
            <table class="et" style="width:100%;border-collapse:collapse;font-size:13px">
                <thead><tr style="background:#f8fafc"><th style="padding:12px 16px;text-align:left;font-weight:600;color:#6b7280;font-size:12px">Level</th><th style="padding:12px 16px;text-align:left;font-weight:600;color:#6b7280;font-size:12px">Code</th><th style="padding:12px 16px;text-align:left;font-weight:600;color:#6b7280;font-size:12px">Tuition</th><th style="padding:12px 16px;text-align:left;font-weight:600;color:#6b7280;font-size:12px">Boarding</th><th style="padding:12px 16px;text-align:left;font-weight:600;color:#6b7280;font-size:12px">Transport</th><th style="padding:12px 16px;text-align:left;font-weight:600;color:#6b7280;font-size:12px">Total/Term</th></tr></thead>
                <tbody>
                <?php foreach ($fee_levels as $fl): ?>
                <tr style="border-bottom:1px solid #e5e7eb"><td style="padding:12px 16px"><strong><?php echo esc_html($fl->name); ?></strong></td><td style="padding:12px 16px"><?php echo esc_html($fl->code); ?></td><td style="padding:12px 16px">$<?php echo number_format(floatval($fl->tuition), 2); ?></td><td style="padding:12px 16px">$<?php echo number_format(floatval($fl->boarding), 2); ?></td><td style="padding:12px 16px">$<?php echo number_format(floatval($fl->transport), 2); ?></td><td style="padding:12px 16px"><strong>$<?php echo number_format(floatval($fl->total), 2); ?></strong></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Recent Payments -->
    <div class="cd" style="background:#fff;border-radius:12px;border:1px solid #e5e7eb;overflow:hidden;margin-bottom:20px">
        <div class="cd-h" style="padding:16px 20px;border-bottom:1px solid #e5e7eb"><h3 style="font-size:15px;font-weight:600;margin:0">Recent Payments</h3></div>
        <div class="cd-b" style="padding:20px">
            <table class="et" style="width:100%;border-collapse:collapse;font-size:13px">
                <thead><tr style="background:#f8fafc"><th style="padding:12px 16px;text-align:left;font-weight:600;color:#6b7280;font-size:12px">Receipt</th><th style="padding:12px 16px;text-align:left;font-weight:600;color:#6b7280;font-size:12px">Student</th><th style="padding:12px 16px;text-align:left;font-weight:600;color:#6b7280;font-size:12px">Amount</th><th style="padding:12px 16px;text-align:left;font-weight:600;color:#6b7280;font-size:12px">Date</th><th style="padding:12px 16px;text-align:left;font-weight:600;color:#6b7280;font-size:12px">Method</th></tr></thead>
                <tbody>
                <?php foreach ($recent_payments as $p): ?>
                <tr style="border-bottom:1px solid #e5e7eb">
                    <td style="padding:12px 16px"><?php echo esc_html($p->receipt_number); ?></td>
                    <td style="padding:12px 16px"><?php echo esc_html(($p->first_name ?? '') . ' ' . ($p->last_name ?? '')); ?></td>
                    <td style="padding:12px 16px;font-weight:600;color:#065f46">$<?php echo number_format(floatval($p->amount), 2); ?></td>
                    <td style="padding:12px 16px"><?php echo esc_html($p->payment_date ?? '-'); ?></td>
                    <td style="padding:12px 16px"><?php echo esc_html($p->payment_method ?? 'Cash'); ?></td>
                </tr>
                <?php endforeach; ?>
                <?php if (empty($recent_payments)): ?>
                <tr><td colspan="5" style="text-align:center;color:#6b7280;padding:20px">No payments yet</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Record Payment Modal -->
<?php if ($can_record): ?>
<div id="pay-modal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:2000;align-items:center;justify-content:center">
    <div style="background:#fff;border-radius:12px;width:100%;max-width:560px;margin:20px;max-height:90vh;overflow-y:auto">
        <div style="padding:20px 24px;border-bottom:1px solid #e5e7eb;display:flex;justify-content:space-between;align-items:center">
            <h3 style="margin:0"><i class="fas fa-plus-circle" style="color:var(--primary)"></i> Record Fee Payment</h3>
            <button onclick="document.getElementById('pay-modal').style.display='none'" style="background:none;border:none;font-size:18px;cursor:pointer;color:#6b7280">&times;</button>
        </div>
        <div style="padding:20px 24px">
            <div id="pay-error" style="display:none;background:#fee2e2;color:#991b1b;padding:10px 16px;border-radius:8px;margin-bottom:16px;font-size:13px;border-left:4px solid #ef4444"></div>
            <div id="pay-success" style="display:none;background:#d1fae5;color:#065f46;padding:10px 16px;border-radius:8px;margin-bottom:16px;font-size:13px;border-left:4px solid #10b981"></div>

            <div style="margin-bottom:16px">
                <label style="display:block;font-size:13px;font-weight:600;margin-bottom:6px">Student *</label>
                <select id="pay-student" required style="width:100%;padding:10px 14px;border:1px solid #e5e7eb;border-radius:8px;font-size:13px;background:#fff">
                    <option value="">— Select Student —</option>
                    <?php foreach ($active_students as $s): ?>
                    <option value="<?php echo intval($s->id); ?>"><?php echo esc_html($s->first_name . ' ' . $s->last_name . ' (' . $s->admission_number . ')'); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px">
                <div style="margin-bottom:16px">
                    <label style="display:block;font-size:13px;font-weight:600;margin-bottom:6px">Amount ($) *</label>
                    <input type="number" id="pay-amount" step="0.01" min="0.01" required placeholder="0.00" style="width:100%;padding:10px 14px;border:1px solid #e5e7eb;border-radius:8px;font-size:13px">
                </div>
                <div style="margin-bottom:16px">
                    <label style="display:block;font-size:13px;font-weight:600;margin-bottom:6px">Payment Date *</label>
                    <input type="date" id="pay-date" value="<?php echo date('Y-m-d'); ?>" required style="width:100%;padding:10px 14px;border:1px solid #e5e7eb;border-radius:8px;font-size:13px">
                </div>
            </div>

            <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px">
                <div style="margin-bottom:16px">
                    <label style="display:block;font-size:13px;font-weight:600;margin-bottom:6px">Payment Method *</label>
                    <select id="pay-method" required style="width:100%;padding:10px 14px;border:1px solid #e5e7eb;border-radius:8px;font-size:13px;background:#fff">
                        <option value="Cash">Cash</option>
                        <option value="EcoCash">EcoCash</option>
                        <option value="Bank Transfer">Bank Transfer</option>
                        <option value="SWipe">SWipe</option>
                        <option value="Cheque">Cheque</option>
                        <option value="Other">Other</option>
                    </select>
                </div>
                <div style="margin-bottom:16px">
                    <label style="display:block;font-size:13px;font-weight:600;margin-bottom:6px">Term</label>
                    <select id="pay-term" style="width:100%;padding:10px 14px;border:1px solid #e5e7eb;border-radius:8px;font-size:13px;background:#fff">
                        <option value="">— Optional —</option>
                        <?php
                        $terms = $wpdb->get_results("SELECT * FROM {$pfx}esm_terms ORDER BY id DESC LIMIT 5");
                        foreach ($terms as $t): ?>
                        <option value="<?php echo intval($t->id); ?>"><?php echo esc_html($t->name); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div style="margin-bottom:16px">
                <label style="display:block;font-size:13px;font-weight:600;margin-bottom:6px">Description / Note</label>
                <input type="text" id="pay-desc" placeholder="e.g. Term 2 tuition" style="width:100%;padding:10px 14px;border:1px solid #e5e7eb;border-radius:8px;font-size:13px">
            </div>

            <button type="button" id="pay-submit" onclick="submitPayment()" style="width:100%;padding:13px;background:var(--primary);color:#fff;border:none;border-radius:10px;font-size:14px;font-weight:600;cursor:pointer;display:flex;align-items:center;justify-content:center;gap:8px">
                <i class="fas fa-check-circle"></i> Record Payment
            </button>
        </div>
    </div>
</div>

<script>
function submitPayment() {
    var errEl = document.getElementById('pay-error');
    var sucEl = document.getElementById('pay-success');
    var btn = document.getElementById('pay-submit');
    errEl.style.display = 'none';
    sucEl.style.display = 'none';

    var studentId = document.getElementById('pay-student').value;
    var amount = document.getElementById('pay-amount').value;
    var payDate = document.getElementById('pay-date').value;
    var method = document.getElementById('pay-method').value;

    if (!studentId || !amount || !payDate || !method) {
        errEl.textContent = 'Please fill in all required fields.';
        errEl.style.display = 'block';
        return;
    }

    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Processing...';

    var fd = new FormData();
    fd.append('action', 'esm_record_fee_payment');
    fd.append('nonce', '<?php echo esc_js(wp_create_nonce("esm_portal_nonce")); ?>');
    fd.append('student_id', studentId);
    fd.append('amount', amount);
    fd.append('payment_date', payDate);
    fd.append('payment_method', method);
    fd.append('term_id', document.getElementById('pay-term').value);
    fd.append('description', document.getElementById('pay-desc').value);

    fetch('<?php echo esc_url(admin_url("admin-ajax.php")); ?>', {method:'POST', body:fd, credentials:'same-origin'})
    .then(function(r){ return r.json(); })
    .then(function(d){
        btn.disabled = false;
        btn.innerHTML = '<i class="fas fa-check-circle"></i> Record Payment';
        if (d.success) {
            sucEl.textContent = d.data.message || 'Payment recorded successfully!';
            sucEl.style.display = 'block';
            setTimeout(function(){ location.reload(); }, 2000);
        } else {
            errEl.textContent = d.data.message || 'Failed to record payment.';
            errEl.style.display = 'block';
        }
    })
    .catch(function(){
        btn.disabled = false;
        btn.innerHTML = '<i class="fas fa-check-circle"></i> Record Payment';
        errEl.textContent = 'Network error. Please try again.';
        errEl.style.display = 'block';
    });
}
</script>
<?php endif; ?>
