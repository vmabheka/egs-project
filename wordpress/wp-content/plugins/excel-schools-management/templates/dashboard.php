<?php if (!defined('ABSPATH')) exit; ?>
<div class="esm-wrap">
    <div class="esm-page-header">
        <div><h1>Excel Group of Schools — Dashboard</h1><p>v2.0.0 by Valentine T Mabheka</p></div>
    </div>

    <div class="esm-stats-grid">
        <div class="esm-stat-card">
            <div class="icon green"><span class="dashicons dashicons-welcome-learn-more"></span></div>
            <div class="info"><h3><?php echo intval($students_active); ?></h3><p>Active Students</p></div>
        </div>
        <div class="esm-stat-card">
            <div class="icon blue"><span class="dashicons dashicons-admin-users"></span></div>
            <div class="info"><h3><?php echo intval($staff_active); ?></h3><p>Active Staff</p></div>
        </div>
        <div class="esm-stat-card">
            <div class="icon purple"><span class="dashicons dashicons-building"></span></div>
            <div class="info"><h3><?php echo intval($total_classes); ?></h3><p>Classes</p></div>
        </div>
        <div class="esm-stat-card">
            <div class="icon yellow"><span class="dashicons dashicons-money-alt"></span></div>
            <div class="info"><h3>$<?php echo number_format(floatval($fees_today), 2); ?></h3><p>Fees Today</p></div>
        </div>
        <div class="esm-stat-card">
            <div class="icon green"><span class="dashicons dashicons-chart-bar"></span></div>
            <div class="info"><h3>$<?php echo number_format(floatval($fees_month), 2); ?></h3><p>Fees This Month</p></div>
        </div>
        <div class="esm-stat-card">
            <div class="icon red"><span class="dashicons dashicons-update"></span></div>
            <div class="info"><h3><?php echo intval($pending_sync); ?></h3><p>Pending Sync</p></div>
        </div>
    </div>

    <div class="esm-grid-2">
        <!-- Recent Students -->
        <div class="esm-card">
            <div class="esm-card-header"><h3>Recent Students</h3></div>
            <div class="esm-card-body">
                <table class="esm-table">
                    <thead><tr><th>Adm #</th><th>Name</th><th>Status</th></tr></thead>
                    <tbody>
                    <?php foreach ($recent_students as $s): ?>
                        <tr>
                            <td><a href="<?php echo admin_url('admin.php?page=esm-students&action=view&id=' . $s->id); ?>"><?php echo esc_html($s->admission_number); ?></a></td>
                            <td><?php echo esc_html($s->first_name . ' ' . $s->last_name); ?></td>
                            <td><span class="esm-badge esm-badge-success"><?php echo esc_html($s->status); ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Recent Payments -->
        <div class="esm-card">
            <div class="esm-card-header"><h3>Recent Payments</h3></div>
            <div class="esm-card-body">
                <table class="esm-table">
                    <thead><tr><th>Receipt</th><th>Student</th><th>Amount</th></tr></thead>
                    <tbody>
                    <?php foreach ($recent_payments as $p): ?>
                        <tr>
                            <td><?php echo esc_html($p->receipt_number); ?></td>
                            <td><?php echo esc_html($p->first_name . ' ' . $p->last_name); ?></td>
                            <td>$<?php echo number_format(floatval($p->amount), 2); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Notices -->
    <?php if (!empty($notices)): ?>
    <div class="esm-card" style="margin-top:20px;">
        <div class="esm-card-header"><h3>Latest Notices</h3></div>
        <div class="esm-card-body">
            <?php foreach ($notices as $n): ?>
            <div style="border-left:4px solid #1a5632;padding:10px 16px;margin-bottom:10px;background:#f9fafb;">
                <strong><?php echo esc_html($n->title); ?></strong>
                <span style="font-size:11px;color:#6b7280;margin-left:8px;"><?php echo date('M j, Y', strtotime($n->date_posted)); ?></span>
                <p style="margin-top:4px;font-size:13px;"><?php echo esc_html(wp_trim_words($n->content, 30)); ?></p>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>
</div>
