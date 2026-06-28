<?php
/**
 * Parent Portal - WordPress Admin Page
 * Shows children's attendance, results, fees, and notices
 * Version: 2.0.0 | Author: Valentine T Mabheka
 */
if (!defined('ABSPATH')) exit;
$theme = ESM_Helpers::get_theme();
?>
<div class="wrap esm-admin-wrap">
    <div style="background:linear-gradient(135deg,<?php echo esc_attr($theme['primary_color']); ?>,<?php echo esc_attr($theme['primary_light'] ?? '#2d8a54'); ?>);color:#fff;padding:24px 32px;border-radius:12px;margin-bottom:24px;display:flex;align-items:center;gap:20px;">
        <div style="width:60px;height:60px;background:rgba(255,255,255,0.2);border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:28px;">
            👨‍👩‍👧‍👦
        </div>
        <div>
            <h1 style="margin:0;font-size:22px;">Parent Portal</h1>
            <p style="margin:4px 0 0;opacity:0.8;font-size:14px;">View your children's academic progress, fees, and notices</p>
        </div>
    </div>

    <?php if (empty($children_data)): ?>
    <div style="text-align:center;padding:60px 20px;color:#6b7280;">
        <div style="font-size:48px;margin-bottom:16px;">🔗</div>
        <h3 style="color:#1a1a2e;">No Children Linked</h3>
        <p>Your parent account is not yet linked to any student records. Please contact the school administrator.</p>
    </div>
    <?php else: ?>

    <?php foreach ($children_data as $idx => $child): ?>
    <div class="card" style="background:#fff;border:1px solid #e5e7eb;border-radius:12px;margin-bottom:24px;overflow:hidden;">
        <!-- Child Header -->
        <div style="background:linear-gradient(135deg,<?php echo esc_attr($theme['primary_color']); ?>,<?php echo esc_attr($theme['primary_light'] ?? '#2d8a54'); ?>);color:#fff;padding:20px 24px;display:flex;align-items:center;gap:16px;">
            <div style="width:48px;height:48px;background:rgba(255,255,255,0.2);border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:20px;font-weight:700;">
                <?php echo esc_html(substr($child['student']->first_name, 0, 1) . substr($child['student']->last_name, 0, 1)); ?>
            </div>
            <div style="flex:1;">
                <h2 style="margin:0;font-size:18px;"><?php echo esc_html($child['student']->first_name . ' ' . $child['student']->last_name); ?></h2>
                <p style="margin:2px 0 0;opacity:0.8;font-size:13px;">
                    Adm #<?php echo esc_html($child['student']->admission_number); ?> | 
                    <?php echo esc_html($child['student']->class_name ?? 'No Class'); ?> |
                    <?php echo esc_html($child['classification']); ?>
                </p>
            </div>
        </div>

        <div style="padding:20px 24px;">
            <!-- Fee Summary -->
            <h3 style="color:<?php echo esc_attr($theme['primary_color']); ?>;font-size:15px;margin-bottom:12px;">💰 Fee Summary</h3>
            <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:12px;margin-bottom:20px;">
                <div style="background:#f0f2f5;padding:16px;border-radius:8px;text-align:center;">
                    <div style="font-size:11px;color:#6b7280;">Net Due</div>
                    <div style="font-size:20px;font-weight:700;">$<?php echo number_format($child['net_due'], 2); ?></div>
                </div>
                <div style="background:#f0f2f5;padding:16px;border-radius:8px;text-align:center;">
                    <div style="font-size:11px;color:#6b7280;">Paid</div>
                    <div style="font-size:20px;font-weight:700;color:#10b981;">$<?php echo number_format($child['total_paid'], 2); ?></div>
                </div>
                <div style="background:#f0f2f5;padding:16px;border-radius:8px;text-align:center;">
                    <div style="font-size:11px;color:#6b7280;">Balance</div>
                    <div style="font-size:20px;font-weight:700;color:<?php echo $child['balance'] > 0 ? '#ef4444' : '#10b981'; ?>;">$<?php echo number_format($child['balance'], 2); ?></div>
                </div>
            </div>

            <!-- Exam Results -->
            <?php if (!empty($child['results'])): ?>
            <h3 style="color:<?php echo esc_attr($theme['primary_color']); ?>;font-size:15px;margin-bottom:12px;">📊 Exam Results</h3>
            <table class="wp-list-table widefat fixed striped" style="margin-bottom:20px;">
                <thead><tr><th>Subject</th><th style="text-align:center;">Marks</th><th style="text-align:center;">Grade</th></tr></thead>
                <tbody>
                <?php foreach ($child['results'] as $r): ?>
                <tr>
                    <td><?php echo esc_html($r->subject_name ?? 'N/A'); ?></td>
                    <td style="text-align:center;"><?php echo intval($r->marks_obtained) . '/' . intval($r->marks_total); ?></td>
                    <td style="text-align:center;font-weight:700;"><?php echo esc_html($r->grade); ?></td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>

            <!-- Recent Attendance -->
            <?php if (!empty($child['attendances'])): ?>
            <h3 style="color:<?php echo esc_attr($theme['primary_color']); ?>;font-size:15px;margin-bottom:12px;">📋 Recent Attendance</h3>
            <table class="wp-list-table widefat fixed striped" style="margin-bottom:20px;">
                <thead><tr><th>Date</th><th style="text-align:center;">Status</th></tr></thead>
                <tbody>
                <?php foreach (array_slice($child['attendances'], 0, 10) as $a): ?>
                <tr>
                    <td><?php echo date('M j, Y', strtotime($a->date)); ?></td>
                    <td style="text-align:center;font-weight:600;color:<?php echo $a->status === 'Present' ? '#065f46' : '#991b1b'; ?>;"><?php echo esc_html($a->status); ?></td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>

            <!-- Payment History -->
            <?php if (!empty($child['payments'])): ?>
            <h3 style="color:<?php echo esc_attr($theme['primary_color']); ?>;font-size:15px;margin-bottom:12px;">🧾 Payment History</h3>
            <table class="wp-list-table widefat fixed striped">
                <thead><tr><th>Date</th><th>Receipt</th><th style="text-align:right;">Amount</th></tr></thead>
                <tbody>
                <?php foreach ($child['payments'] as $p): ?>
                <tr>
                    <td><?php echo date('M j, Y', strtotime($p->payment_date)); ?></td>
                    <td><?php echo esc_html($p->receipt_number); ?></td>
                    <td style="text-align:right;font-weight:600;color:#10b981;">$<?php echo number_format(floatval($p->amount), 2); ?></td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>
        </div>
    </div>
    <?php endforeach; ?>

    <!-- Notices -->
    <?php if (!empty($notices)): ?>
    <div style="background:#fff;border:1px solid #e5e7eb;border-radius:12px;padding:20px 24px;">
        <h3 style="color:<?php echo esc_attr($theme['primary_color']); ?>;margin-bottom:16px;">📢 Notices</h3>
        <?php foreach ($notices as $n): ?>
        <div style="border-left:4px solid <?php echo esc_attr($theme['primary_color']); ?>;padding:12px 16px;margin-bottom:12px;background:#f9fafb;border-radius:0 8px 8px 0;">
            <h4 style="margin:0 0 4px;color:<?php echo esc_attr($theme['primary_color']); ?>;"><?php echo esc_html($n->title); ?></h4>
            <p style="font-size:12px;color:#6b7280;margin:0 0 8px;"><?php echo date('M j, Y', strtotime($n->date_posted)); ?> · <?php echo esc_html($n->category); ?></p>
            <p style="font-size:14px;line-height:1.5;"><?php echo esc_html($n->content); ?></p>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <?php endif; ?>
</div>
