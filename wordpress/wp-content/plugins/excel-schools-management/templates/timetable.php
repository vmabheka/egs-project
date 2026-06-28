<?php if (!defined('ABSPATH')) exit;
global $wpdb;
$pfx = $wpdb->prefix;
$action = isset($_GET['action']) ? sanitize_text_field($_GET['action']) : 'view';
$classes = $wpdb->get_results("SELECT * FROM {$pfx}esm_classes ORDER BY name");
$subjects = $wpdb->get_results("SELECT * FROM {$pfx}esm_subjects ORDER BY name");
$staff_list = $wpdb->get_results("SELECT * FROM {$pfx}esm_staff WHERE status='Active' ORDER BY last_name, first_name");
$sel_class = isset($_GET['class_id']) ? intval($_GET['class_id']) : ($classes ? $classes[0]->id : 0);
$days = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'];

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_admin_referer('esm_timetable_action', 'esm_nonce');

    if (isset($_POST['esm_action']) && $_POST['esm_action'] === 'add_slot') {
        $wpdb->insert("{$pfx}esm_timetable_slots", [
            'class_id' => intval($_POST['class_id']),
            'day_of_week' => sanitize_text_field($_POST['day_of_week']),
            'period' => intval($_POST['period']),
            'start_time' => sanitize_text_field($_POST['start_time']),
            'end_time' => sanitize_text_field($_POST['end_time']),
            'subject_id' => intval($_POST['subject_id'] ?? 0),
            'staff_id' => intval($_POST['staff_id'] ?? 0),
            'room' => sanitize_text_field($_POST['room'] ?? ''),
            'sync_id' => wp_generate_uuid4(),
        ]);
        ESM_Helpers::log_sync('TimetableSlot', $wpdb->insert_id, 'CREATE');
        echo '<div class="esm-notice success">Slot added!</div>';
    }

    if (isset($_POST['esm_action']) && $_POST['esm_action'] === 'generate') {
        $class_id = intval($_POST['class_id']);
        $class_info = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$pfx}esm_classes WHERE id=%d", $class_id));
        $is_primary = $class_info ? ESM_Helpers::is_primary_level($class_info->level) : false;
        $class_subjects = $is_primary
            ? $wpdb->get_results("SELECT * FROM {$pfx}esm_subjects WHERE name IN ('Shona','English','Maths','Science & Technology','Social Science','PE & Arts') ORDER BY name")
            : $wpdb->get_results("SELECT * FROM {$pfx}esm_subjects WHERE name NOT IN ('Shona','English','Maths','Science & Technology','Social Science','PE & Arts') AND is_compulsory=1 ORDER BY name");

        // Clear existing slots
        $wpdb->delete("{$pfx}esm_timetable_slots", ['class_id' => $class_id]);

        $periods_per_day = intval($_POST['periods_per_day'] ?? 8);
        $start_time = sanitize_text_field($_POST['start_time'] ?? '07:30');
        $period_duration = intval($_POST['period_duration'] ?? 40); // minutes

        $subject_idx = 0;
        foreach ($days as $day) {
            for ($p = 1; $p <= $periods_per_day; $p++) {
                $subj = isset($class_subjects[$subject_idx % count($class_subjects)]) ? $class_subjects[$subject_idx % count($class_subjects)] : null;
                $st = date('H:i', strtotime($start_time) + (($p - 1) * ($period_duration + 5) * 60));
                $et = date('H:i', strtotime($st) + $period_duration * 60);
                // Break after period 4
                if ($p > 4) {
                    $st = date('H:i', strtotime($st) + 20 * 60);
                    $et = date('H:i', strtotime($st) + $period_duration * 60);
                }
                $wpdb->insert("{$pfx}esm_timetable_slots", [
                    'class_id' => $class_id,
                    'day_of_week' => $day,
                    'period' => $p,
                    'start_time' => $st,
                    'end_time' => $et,
                    'subject_id' => $subj ? $subj->id : 0,
                    'staff_id' => 0,
                    'room' => $class_info ? $class_info->name : '',
                    'sync_id' => wp_generate_uuid4(),
                ]);
                $subject_idx++;
            }
        }
        echo '<div class="esm-notice success">Timetable generated for ' . count($days) . ' days!</div>';
    }

    if (isset($_POST['esm_action']) && $_POST['esm_action'] === 'delete_slot') {
        $slot_id = intval($_POST['slot_id']);
        $wpdb->delete("{$pfx}esm_timetable_slots", ['id' => $slot_id]);
        echo '<div class="esm-notice success">Slot deleted!</div>';
    }
}

// Get timetable data
$slots = $sel_class ? $wpdb->get_results($wpdb->prepare("SELECT ts.*, sub.name as subject_name, st.first_name as staff_first, st.last_name as staff_last FROM {$pfx}esm_timetable_slots ts LEFT JOIN {$pfx}esm_subjects sub ON ts.subject_id=sub.id LEFT JOIN {$pfx}esm_staff st ON ts.staff_id=st.id WHERE ts.class_id=%d ORDER BY ts.day_of_week, ts.period", $sel_class)) : [];

// Organize by day and period
$timetable = [];
$max_period = 0;
foreach ($slots as $s) {
    $timetable[$s->day_of_week][$s->period] = $s;
    if ($s->period > $max_period) $max_period = $s->period;
}
?>
<div class="esm-wrap">
    <div class="esm-page-header">
        <div><h1>Timetable</h1><p>View and manage class schedules</p></div>
        <div class="actions">
            <a href="<?php echo admin_url('admin.php?page=esm-timetable&action=add'); ?>" class="esm-btn esm-btn-primary">+ Add Slot</a>
            <a href="<?php echo admin_url('admin.php?page=esm-timetable&action=generate'); ?>" class="esm-btn esm-btn-secondary">Auto-Generate</a>
        </div>
    </div>

    <?php if ($action === 'add'): ?>
    <div class="esm-card">
        <div class="esm-card-header"><h3>Add Timetable Slot</h3></div>
        <div class="esm-card-body">
            <form method="POST">
                <?php wp_nonce_field('esm_timetable_action', 'esm_nonce'); ?>
                <input type="hidden" name="esm_action" value="add_slot">
                <div class="esm-form-grid">
                    <div class="esm-form-group">
                        <label>Class *</label>
                        <select name="class_id" required>
                            <?php foreach ($classes as $c): ?>
                            <option value="<?php echo $c->id; ?>" <?php echo $c->id == $sel_class ? 'selected' : ''; ?>><?php echo esc_html($c->name); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="esm-form-group">
                        <label>Day *</label>
                        <select name="day_of_week" required>
                            <?php foreach ($days as $d): ?>
                            <option value="<?php echo $d; ?>"><?php echo $d; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="esm-form-group"><label>Period *</label><input type="number" name="period" min="1" max="10" value="1" required></div>
                    <div class="esm-form-group"><label>Start Time *</label><input type="time" name="start_time" value="07:30" required></div>
                    <div class="esm-form-group"><label>End Time *</label><input type="time" name="end_time" value="08:10" required></div>
                    <div class="esm-form-group">
                        <label>Subject</label>
                        <select name="subject_id">
                            <option value="">Select</option>
                            <?php foreach ($subjects as $subj): ?>
                            <option value="<?php echo $subj->id; ?>"><?php echo esc_html($subj->name); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="esm-form-group">
                        <label>Teacher</label>
                        <select name="staff_id">
                            <option value="">Select</option>
                            <?php foreach ($staff_list as $st): ?>
                            <option value="<?php echo $st->id; ?>"><?php echo esc_html($st->first_name . ' ' . $st->last_name . ' (' . $st->specialization . ')'); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="esm-form-group"><label>Room</label><input type="text" name="room" placeholder="e.g., Room 5"></div>
                </div>
                <p style="margin-top:16px;"><button type="submit" class="esm-btn esm-btn-primary">Add Slot</button></p>
            </form>
        </div>
    </div>

    <?php elseif ($action === 'generate'): ?>
    <div class="esm-card">
        <div class="esm-card-header"><h3>Auto-Generate Timetable</h3></div>
        <div class="esm-card-body">
            <div class="esm-notice" style="background:#fef3c7;color:#92400e;border-left:4px solid #f59e0b;margin-bottom:16px;">This will replace all existing slots for the selected class. Subjects are automatically selected based on the class level (primary/secondary).</div>
            <form method="POST">
                <?php wp_nonce_field('esm_timetable_action', 'esm_nonce'); ?>
                <input type="hidden" name="esm_action" value="generate">
                <div class="esm-form-grid">
                    <div class="esm-form-group">
                        <label>Class *</label>
                        <select name="class_id" required>
                            <?php foreach ($classes as $c): ?>
                            <option value="<?php echo $c->id; ?>"><?php echo esc_html($c->name . ' (' . ($c->level ?: '') . ')'); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="esm-form-group"><label>Periods per Day</label><input type="number" name="periods_per_day" value="8" min="4" max="10"></div>
                    <div class="esm-form-group"><label>Start Time</label><input type="time" name="start_time" value="07:30"></div>
                    <div class="esm-form-group"><label>Period Duration (min)</label><input type="number" name="period_duration" value="40" min="20" max="60"></div>
                </div>
                <p style="margin-top:16px;"><button type="submit" class="esm-btn esm-btn-primary">Generate Timetable</button></p>
            </form>
        </div>
    </div>

    <?php else: ?>
    <!-- View Timetable -->
    <div class="esm-card">
        <div class="esm-card-header">
            <h3>Class Timetable</h3>
            <select onchange="window.location.href='<?php echo admin_url('admin.php?page=esm-timetable&class_id='); ?>'+this.value" style="padding:6px 12px;border:1px solid #e5e7eb;border-radius:6px;">
                <?php foreach ($classes as $c): ?>
                <option value="<?php echo $c->id; ?>" <?php echo $c->id == $sel_class ? 'selected' : ''; ?>><?php echo esc_html($c->name . ' (' . ($c->level ?: '') . ')'); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="esm-card-body">
            <?php if ($timetable && $max_period > 0): ?>
            <div style="overflow-x:auto;">
                <table class="esm-table">
                    <thead>
                        <tr><th>Period</th>
                        <?php foreach ($days as $d): ?>
                            <th><?php echo $d; ?></th>
                        <?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody>
                    <?php for ($p = 1; $p <= $max_period; $p++): ?>
                        <tr>
                            <td style="font-weight:600;background:#f0f2f5;">Period <?php echo $p; ?></td>
                            <?php foreach ($days as $d):
                                $slot = $timetable[$d][$p] ?? null;
                            ?>
                            <td style="min-width:120px;">
                                <?php if ($slot): ?>
                                    <div style="font-weight:600;color:#1a5632;font-size:12px;"><?php echo esc_html($slot->subject_name ?: 'Free'); ?></div>
                                    <div style="font-size:11px;color:#6b7280;"><?php echo $slot->start_time . ' - ' . $slot->end_time; ?></div>
                                    <?php if ($slot->staff_first): ?>
                                    <div style="font-size:11px;color:#92400e;"><?php echo esc_html($slot->staff_first . ' ' . $slot->staff_last); ?></div>
                                    <?php endif; ?>
                                    <?php if ($slot->room): ?>
                                    <div style="font-size:10px;color:#6b7280;"><?php echo esc_html($slot->room); ?></div>
                                    <?php endif; ?>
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
            <?php else: ?>
            <p style="text-align:center;color:#6b7280;padding:40px;">No timetable configured for this class. <a href="<?php echo admin_url('admin.php?page=esm-timetable&action=generate'); ?>">Generate one</a> or <a href="<?php echo admin_url('admin.php?page=esm-timetable&action=add'); ?>">add slots manually</a>.</p>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>
</div>
