<?php
/**
 * Student Portal - WordPress Admin Page
 * Shows personal attendance, results, fees, timetable, and notices
 * Version: 2.0.0 | Author: Valentine T Mabheka
 */
if (!defined('ABSPATH')) exit;
$theme = ESM_Helpers::get_theme();
?>
<div class="wrap esm-admin-wrap">
    <div style="background:linear-gradient(135deg,<?php echo esc_attr($theme['primary_color']); ?>,<?php echo esc_attr($theme['primary_light'] ?? '#2d8a54'); ?>);color:#fff;padding:24px 32px;border-radius:12px;margin-bottom:24px;display:flex;align-items:center;gap:20px;">
        <div style="width:60px;height:60px;background:rgba(255,255,255,0.2);border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:28px;">
            🎓
        </div>
        <div>
            <h1 style="margin:0;font-size:22px;">Student Portal</h1>
            <p style="margin:4px 0 0;opacity:0.8;font-size:14px;">Your academic information at a glance</p>
        </div>
    </div>

    <?php if (!$data): ?>
    <div style="text-align:center;padding:60px 20px;color:#6b7280;">
        <div style="font-size:48px;margin-bottom:16px;">🔗</div>
        <h3 style="color:#1a1a2e;">Profile Not Linked</h3>
        <p>Your WordPress account is not yet linked to a student record. Please contact the school administrator.</p>
    </div>
    <?php else: 
    $s = $data['student'];
    ?>

    <!-- Profile Card -->
    <div style="background:#fff;border:1px solid #e5e7eb;border-radius:12px;overflow:hidden;margin-bottom:24px;">
        <div style="background:linear-gradient(135deg,<?php echo esc_attr($theme['primary_color']); ?>,<?php echo esc_attr($theme['primary_light'] ?? '#2d8a54'); ?>);color:#fff;padding:20px 24px;display:flex;align-items:center;gap:16px;">
            <div style="width:56px;height:56px;background:rgba(255,255,255,0.2);border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:24px;font-weight:700;">
                <?php echo esc_html(substr($s->first_name, 0, 1) . substr($s->last_name, 0, 1)); ?>
            </div>
            <div>
                <h2 style="margin:0;font-size:18px;"><?php echo esc_html($s->first_name . ' ' . $s->last_name); ?></h2>
                <p style="margin:2px 0 0;opacity:0.8;font-size:13px;">
                    Adm #<?php echo esc_html($s->admission_number); ?> | 
                    <?php echo esc_html($s->class_name ?? 'No Class'); ?> |
                    <?php echo esc_html($data['classification']); ?>
                </p>
            </div>
        </div>
    </div>

    <!-- Quick Stats -->
    <div style="display:grid;grid-template-columns:repeat(4,1fr);gap:16px;margin-bottom:24px;">
        <div style="background:#fff;border:1px solid #e5e7eb;border-radius:12px;padding:20px;text-align:center;">
            <div style="font-size:12px;color:#6b7280;">Total Paid</div>
            <div style="font-size:24px;font-weight:700;color:#10b981;">$<?php echo number_format($data['total_paid'], 2); ?></div>
        </div>
        <div style="background:#fff;border:1px solid #e5e7eb;border-radius:12px;padding:20px;text-align:center;">
            <div style="font-size:12px;color:#6b7280;">Outstanding Balance</div>
            <div style="font-size:24px;font-weight:700;color:<?php echo $data['balance'] > 0 ? '#ef4444' : '#10b981'; ?>;">$<?php echo number_format($data['balance'], 2); ?></div>
        </div>
        <div style="background:#fff;border:1px solid #e5e7eb;border-radius:12px;padding:20px;text-align:center;">
            <div style="font-size:12px;color:#6b7280;">Exam Results</div>
            <div style="font-size:24px;font-weight:700;"><?php echo count($data['results']); ?></div>
        </div>
        <div style="background:#fff;border:1px solid #e5e7eb;border-radius:12px;padding:20px;text-align:center;">
            <div style="font-size:12px;color:#6b7280;">Days Present</div>
            <?php $present = count(array_filter($data['attendances'], function($a) { return $a->status === 'Present'; })); ?>
            <div style="font-size:24px;font-weight:700;"><?php echo $present; ?>/<?php echo count($data['attendances']); ?></div>
        </div>
    </div>

    <div style="display:grid;grid-template-columns:1fr 1fr;gap:20px;margin-bottom:24px;">
        <!-- Fee Details -->
        <div style="background:#fff;border:1px solid #e5e7eb;border-radius:12px;overflow:hidden;">
            <div style="padding:16px 20px;border-bottom:1px solid #e5e7eb;"><h3 style="margin:0;color:<?php echo esc_attr($theme['primary_color']); ?>;">💰 Fee Details</h3></div>
            <div style="padding:20px;">
                <table style="width:100%;border-collapse:collapse;">
                    <tr style="border-bottom:1px solid #e5e7eb;"><td style="padding:8px 0;font-weight:600;">Total Due</td><td style="padding:8px 0;text-align:right;">$<?php echo number_format($data['total_due'], 2); ?></td></tr>
                    <?php $scholarship = $data['total_due'] - $data['net_due']; if ($scholarship > 0): ?>
                    <tr style="border-bottom:1px solid #e5e7eb;"><td style="padding:8px 0;font-weight:600;color:#10b981;">Scholarship</td><td style="padding:8px 0;text-align:right;color:#10b981;">-$<?php echo number_format($scholarship, 2); ?></td></tr>
                    <?php endif; ?>
                    <tr style="border-bottom:1px solid #e5e7eb;"><td style="padding:8px 0;font-weight:600;">Net Due</td><td style="padding:8px 0;text-align:right;">$<?php echo number_format($data['net_due'], 2); ?></td></tr>
                    <tr style="border-bottom:1px solid #e5e7eb;"><td style="padding:8px 0;font-weight:600;color:#10b981;">Paid</td><td style="padding:8px 0;text-align:right;color:#10b981;">$<?php echo number_format($data['total_paid'], 2); ?></td></tr>
                    <tr><td style="padding:8px 0;font-weight:700;font-size:16px;">Balance</td><td style="padding:8px 0;text-align:right;font-weight:700;font-size:16px;color:<?php echo $data['balance'] > 0 ? '#ef4444' : '#10b981'; ?>;">$<?php echo number_format($data['balance'], 2); ?></td></tr>
                </table>
            </div>
        </div>

        <!-- Recent Attendance -->
        <div style="background:#fff;border:1px solid #e5e7eb;border-radius:12px;overflow:hidden;">
            <div style="padding:16px 20px;border-bottom:1px solid #e5e7eb;"><h3 style="margin:0;color:<?php echo esc_attr($theme['primary_color']); ?>;">📋 Recent Attendance</h3></div>
            <div style="padding:20px;">
                <?php if (!empty($data['attendances'])): ?>
                <table style="width:100%;border-collapse:collapse;font-size:13px;">
                    <thead><tr style="background:#f0f2f5;"><th style="padding:8px;text-align:left;">Date</th><th style="padding:8px;text-align:center;">Status</th></tr></thead>
                    <tbody>
                    <?php foreach (array_slice($data['attendances'], 0, 10) as $a): ?>
                    <tr style="border-bottom:1px solid #e5e7eb;">
                        <td style="padding:6px 8px;"><?php echo date('M j, Y', strtotime($a->date)); ?></td>
                        <td style="padding:6px 8px;text-align:center;font-weight:600;color:<?php echo $a->status === 'Present' ? '#065f46' : '#991b1b'; ?>;"><?php echo esc_html($a->status); ?></td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <?php else: ?>
                <p style="color:#6b7280;text-align:center;padding:20px;">No attendance records.</p>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Exam Results -->
    <?php if (!empty($data['results'])): ?>
    <div style="background:#fff;border:1px solid #e5e7eb;border-radius:12px;overflow:hidden;margin-bottom:24px;">
        <div style="padding:16px 20px;border-bottom:1px solid #e5e7eb;"><h3 style="margin:0;color:<?php echo esc_attr($theme['primary_color']); ?>;">📊 Exam Results</h3></div>
        <div style="padding:20px;">
            <table class="wp-list-table widefat fixed striped">
                <thead><tr><th>Subject</th><th style="text-align:center;">Marks</th><th style="text-align:center;">Grade</th></tr></thead>
                <tbody>
                <?php foreach ($data['results'] as $r): ?>
                <tr>
                    <td><?php echo esc_html($r->subject_name ?? 'N/A'); ?></td>
                    <td style="text-align:center;"><?php echo intval($r->marks_obtained) . '/' . intval($r->marks_total); ?></td>
                    <td style="text-align:center;font-weight:700;"><?php echo esc_html($r->grade); ?></td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>

    <!-- Payment History -->
    <?php if (!empty($data['payments'])): ?>
    <div style="background:#fff;border:1px solid #e5e7eb;border-radius:12px;overflow:hidden;margin-bottom:24px;">
        <div style="padding:16px 20px;border-bottom:1px solid #e5e7eb;"><h3 style="margin:0;color:<?php echo esc_attr($theme['primary_color']); ?>;">🧾 Payment History</h3></div>
        <div style="padding:20px;">
            <table class="wp-list-table widefat fixed striped">
                <thead><tr><th>Date</th><th>Receipt</th><th style="text-align:right;">Amount</th></tr></thead>
                <tbody>
                <?php foreach ($data['payments'] as $p): ?>
                <tr>
                    <td><?php echo date('M j, Y', strtotime($p->payment_date)); ?></td>
                    <td><?php echo esc_html($p->receipt_number); ?></td>
                    <td style="text-align:right;font-weight:600;color:#10b981;">$<?php echo number_format(floatval($p->amount), 2); ?></td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>

    <!-- Timetable -->
    <?php if (!empty($data['timetable'])): ?>
    <div style="background:#fff;border:1px solid #e5e7eb;border-radius:12px;overflow:hidden;margin-bottom:24px;">
        <div style="padding:16px 20px;border-bottom:1px solid #e5e7eb;"><h3 style="margin:0;color:<?php echo esc_attr($theme['primary_color']); ?>;">📅 Timetable</h3></div>
        <div style="padding:20px;overflow-x:auto;">
            <?php
            $days = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'];
            $timetable = [];
            $max_period = 0;
            foreach ($data['timetable'] as $slot) {
                $timetable[$slot->day_of_week][$slot->period] = $slot;
                if ($slot->period > $max_period) $max_period = $slot->period;
            }
            ?>
            <table style="width:100%;border-collapse:collapse;font-size:12px;">
                <thead><tr style="background:<?php echo esc_attr($theme['primary_color']); ?>;color:#fff;">
                    <th style="padding:8px;">Period</th>
                    <?php foreach ($days as $d): ?><th style="padding:8px;"><?php echo $d; ?></th><?php endforeach; ?>
                </tr></thead>
                <tbody>
                <?php for ($p = 1; $p <= $max_period; $p++): ?>
                <tr style="border-bottom:1px solid #e5e7eb;">
                    <td style="padding:6px 8px;font-weight:600;background:#f0f2f5;">P<?php echo $p; ?></td>
                    <?php foreach ($days as $d):
                        $slot = $timetable[$d][$p] ?? null;
                    ?>
                    <td style="padding:6px 8px;min-width:100px;">
                        <?php if ($slot): ?>
                            <div style="font-weight:600;color:<?php echo esc_attr($theme['primary_color']); ?>;"><?php echo esc_html($slot->subject_name ?: 'Free'); ?></div>
                            <div style="font-size:10px;color:#6b7280;"><?php echo $slot->start_time . '-' . $slot->end_time; ?></div>
                        <?php else: ?>
                            <span style="color:#d1d5db;">—</span>
                        <?php endif; ?>
                    </td>
                    <?php endforeach; ?>
                </tr>
                <?php endfor; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>

    <!-- Notices -->
    <?php if (!empty($data['notices'])): ?>
    <div style="background:#fff;border:1px solid #e5e7eb;border-radius:12px;overflow:hidden;margin-bottom:24px;">
        <div style="padding:16px 20px;border-bottom:1px solid #e5e7eb;"><h3 style="margin:0;color:<?php echo esc_attr($theme['primary_color']); ?>;">📢 Notices</h3></div>
        <div style="padding:20px;">
            <?php foreach ($data['notices'] as $n): ?>
            <div style="border-left:4px solid <?php echo esc_attr($theme['primary_color']); ?>;padding:12px 16px;margin-bottom:12px;background:#f9fafb;border-radius:0 8px 8px 0;">
                <h4 style="margin:0 0 4px;color:<?php echo esc_attr($theme['primary_color']); ?>;"><?php echo esc_html($n->title); ?></h4>
                <p style="font-size:12px;color:#6b7280;margin:0 0 8px;"><?php echo date('M j, Y', strtotime($n->date_posted)); ?> · <?php echo esc_html($n->category); ?></p>
                <p style="font-size:14px;line-height:1.5;"><?php echo esc_html($n->content); ?></p>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>

    <?php endif; ?>
</div>
