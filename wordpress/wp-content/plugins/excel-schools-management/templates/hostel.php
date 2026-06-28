<?php if (!defined('ABSPATH')) exit;
global $wpdb;
$pfx = $wpdb->prefix;
$action = isset($_GET['action']) ? sanitize_text_field($_GET['action']) : 'dashboard';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_admin_referer('esm_hostel_action', 'esm_nonce');

    if (isset($_POST['esm_action']) && $_POST['esm_action'] === 'add_hostel') {
        $wpdb->insert("{$pfx}esm_hostels", [
            'name' => sanitize_text_field($_POST['name']),
            'gender' => sanitize_text_field($_POST['gender'] ?? 'Mixed'),
            'capacity' => intval($_POST['capacity'] ?? 0),
            'warden_id' => intval($_POST['warden_id'] ?? 0),
            'sync_id' => wp_generate_uuid4(),
        ]);
        $hostel_id = $wpdb->insert_id;
        ESM_Helpers::log_sync('Hostel', $hostel_id, 'CREATE');
        // Add rooms
        $rooms = intval($_POST['num_rooms'] ?? 0);
        $room_capacity = intval($_POST['room_capacity'] ?? 4);
        for ($i = 1; $i <= $rooms; $i++) {
            $wpdb->insert("{$pfx}esm_rooms", [
                'hostel_id' => $hostel_id,
                'room_number' => sanitize_text_field($_POST['name']) . '-' . sprintf('%02d', $i),
                'capacity' => $room_capacity,
                'current_occupancy' => 0,
            ]);
        }
        echo '<div class="esm-notice success">Hostel created with ' . $rooms . ' rooms!</div>';
    }

    if (isset($_POST['esm_action']) && $_POST['esm_action'] === 'allocate_room') {
        $student_id = intval($_POST['student_id']);
        $room_id = intval($_POST['room_id']);
        $room = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$pfx}esm_rooms WHERE id=%d", $room_id));
        if ($room && $room->current_occupancy < $room->capacity) {
            $wpdb->insert("{$pfx}esm_room_allocations", [
                'student_id' => $student_id, 'room_id' => $room_id,
                'date_allocated' => date('Y-m-d'), 'status' => 'Active',
                'sync_id' => wp_generate_uuid4(),
            ]);
            $wpdb->update("{$pfx}esm_rooms", ['current_occupancy' => $room->current_occupancy + 1], ['id' => $room_id]);
            ESM_Helpers::log_sync('RoomAllocation', $wpdb->insert_id, 'CREATE');
            echo '<div class="esm-notice success">Room allocated!</div>';
        } else {
            echo '<div class="esm-notice error">Room is full!</div>';
        }
    }

    if (isset($_POST['esm_action']) && $_POST['esm_action'] === 'deallocate') {
        $alloc_id = intval($_POST['allocation_id']);
        $alloc = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$pfx}esm_room_allocations WHERE id=%d", $alloc_id));
        if ($alloc) {
            $wpdb->update("{$pfx}esm_room_allocations", ['status' => 'Vacated', 'date_vacated' => date('Y-m-d')], ['id' => $alloc_id]);
            $wpdb->query($wpdb->prepare("UPDATE {$pfx}esm_rooms SET current_occupancy = GREATEST(0, current_occupancy - 1) WHERE id=%d", $alloc->room_id));
            echo '<div class="esm-notice success">Student deallocated!</div>';
        }
    }
}

$hostels = $wpdb->get_results("SELECT h.*, s.first_name as warden_first, s.last_name as warden_last FROM {$pfx}esm_hostels h LEFT JOIN {$pfx}esm_staff s ON h.warden_id=s.id ORDER BY h.name");
$students = $wpdb->get_results("SELECT * FROM {$pfx}esm_students WHERE status='Active' ORDER BY last_name, first_name");
$staff_list = $wpdb->get_results("SELECT * FROM {$pfx}esm_staff WHERE status='Active' AND (position LIKE '%warden%' OR position LIKE '%teacher%' OR position LIKE '%head%') ORDER BY last_name");

$total_hostels = count($hostels);
$total_rooms = $wpdb->get_var("SELECT COUNT(*) FROM {$pfx}esm_rooms");
$total_beds = $wpdb->get_var("SELECT COALESCE(SUM(capacity),0) FROM {$pfx}esm_rooms");
$total_occupied = $wpdb->get_var("SELECT COALESCE(SUM(current_occupancy),0) FROM {$pfx}esm_rooms");
$occupancy_rate = $total_beds > 0 ? round(($total_occupied / $total_beds) * 100, 1) : 0;
?>
<div class="esm-wrap">
    <div class="esm-page-header">
        <div><h1>Hostel Management</h1><p>Manage hostels, rooms, and allocations</p></div>
        <div class="actions">
            <a href="<?php echo admin_url('admin.php?page=esm-hostel&action=add'); ?>" class="esm-btn esm-btn-primary">+ Add Hostel</a>
            <a href="<?php echo admin_url('admin.php?page=esm-hostel&action=allocate'); ?>" class="esm-btn esm-btn-secondary">Allocate Room</a>
        </div>
    </div>

    <?php if ($action === 'add'): ?>
    <div class="esm-card">
        <div class="esm-card-header"><h3>Add Hostel</h3></div>
        <div class="esm-card-body">
            <form method="POST">
                <?php wp_nonce_field('esm_hostel_action', 'esm_nonce'); ?>
                <input type="hidden" name="esm_action" value="add_hostel">
                <div class="esm-form-grid">
                    <div class="esm-form-group"><label>Hostel Name *</label><input type="text" name="name" required placeholder="e.g., Green House"></div>
                    <div class="esm-form-group">
                        <label>Gender</label>
                        <select name="gender">
                            <option value="Mixed">Mixed</option>
                            <option value="Male">Boys Only</option>
                            <option value="Female">Girls Only</option>
                        </select>
                    </div>
                    <div class="esm-form-group"><label>Total Capacity</label><input type="number" name="capacity" value="40"></div>
                    <div class="esm-form-group">
                        <label>Warden</label>
                        <select name="warden_id">
                            <option value="">Select Staff</option>
                            <?php foreach ($staff_list as $st): ?>
                            <option value="<?php echo $st->id; ?>"><?php echo esc_html($st->first_name . ' ' . $st->last_name . ' (' . $st->position . ')'); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="esm-form-group"><label>Number of Rooms</label><input type="number" name="num_rooms" value="10" min="1"></div>
                    <div class="esm-form-group"><label>Beds per Room</label><input type="number" name="room_capacity" value="4" min="1"></div>
                </div>
                <p style="margin-top:16px;"><button type="submit" class="esm-btn esm-btn-primary">Create Hostel</button></p>
            </form>
        </div>
    </div>

    <?php elseif ($action === 'allocate'): ?>
    <?php
    $all_rooms = $wpdb->get_results("SELECT r.*, h.name as hostel_name FROM {$pfx}esm_rooms r JOIN {$pfx}esm_hostels h ON r.hostel_id=h.id WHERE r.current_occupancy < r.capacity ORDER BY h.name, r.room_number");
    ?>
    <div class="esm-card">
        <div class="esm-card-header"><h3>Allocate Room</h3></div>
        <div class="esm-card-body">
            <form method="POST">
                <?php wp_nonce_field('esm_hostel_action', 'esm_nonce'); ?>
                <input type="hidden" name="esm_action" value="allocate_room">
                <div class="esm-form-grid">
                    <div class="esm-form-group">
                        <label>Student *</label>
                        <select name="student_id" required>
                            <option value="">Select Student</option>
                            <?php foreach ($students as $s): ?>
                            <option value="<?php echo $s->id; ?>"><?php echo esc_html($s->first_name . ' ' . $s->last_name . ' (' . $s->admission_number . ') - ' . $s->gender); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="esm-form-group">
                        <label>Room *</label>
                        <select name="room_id" required>
                            <option value="">Select Room</option>
                            <?php foreach ($all_rooms as $rm): ?>
                            <option value="<?php echo $rm->id; ?>"><?php echo esc_html($rm->hostel_name . ' - ' . $rm->room_number . ' (' . $rm->current_occupancy . '/' . $rm->capacity . ')'); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <p style="margin-top:16px;"><button type="submit" class="esm-btn esm-btn-primary">Allocate</button></p>
            </form>
        </div>
    </div>

    <?php else: ?>
    <!-- Dashboard -->
    <div class="esm-stats-grid">
        <div class="esm-stat-card">
            <div class="icon green"><span class="dashicons dashicons-building"></span></div>
            <div class="info"><h3><?php echo $total_hostels; ?></h3><p>Hostels</p></div>
        </div>
        <div class="esm-stat-card">
            <div class="icon blue"><span class="dashicons dashicons-admin-home"></span></div>
            <div class="info"><h3><?php echo intval($total_rooms); ?></h3><p>Rooms</p></div>
        </div>
        <div class="esm-stat-card">
            <div class="icon yellow"><span class="dashicons dashicons-bed"></span></div>
            <div class="info"><h3><?php echo intval($total_occupied); ?>/<?php echo intval($total_beds); ?></h3><p>Beds Occupied</p></div>
        </div>
        <div class="esm-stat-card">
            <div class="icon purple"><span class="dashicons dashicons-chart-pie"></span></div>
            <div class="info"><h3><?php echo $occupancy_rate; ?>%</h3><p>Occupancy Rate</p></div>
        </div>
    </div>

    <?php foreach ($hostels as $h):
        $rooms = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$pfx}esm_rooms WHERE hostel_id=%d ORDER BY room_number", $h->id));
        $h_total = 0; $h_occupied = 0;
        foreach ($rooms as $rm) { $h_total += $rm->capacity; $h_occupied += $rm->current_occupancy; }
    ?>
    <div class="esm-card">
        <div class="esm-card-header">
            <h3><?php echo esc_html($h->name); ?> <span class="esm-badge esm-badge-info"><?php echo esc_html($h->gender); ?></span></h3>
            <span style="font-size:13px;color:#6b7280;">Warden: <?php echo esc_html(($h->warden_first ?? '') . ' ' . ($h->warden_last ?? 'Not assigned')); ?> | Occupancy: <?php echo $h_occupied; ?>/<?php echo $h_total; ?></span>
        </div>
        <div class="esm-card-body">
            <table class="esm-table">
                <thead><tr><th>Room</th><th>Capacity</th><th>Occupied</th><th>Status</th><th>Students</th></tr></thead>
                <tbody>
                <?php foreach ($rooms as $rm):
                    $allocations = $wpdb->get_results($wpdb->prepare(
                        "SELECT ra.*, s.first_name, s.last_name FROM {$pfx}esm_room_allocations ra JOIN {$pfx}esm_students s ON ra.student_id=s.id WHERE ra.room_id=%d AND ra.status='Active'",
                        $rm->id
                    ));
                ?>
                    <tr>
                        <td><strong><?php echo esc_html($rm->room_number); ?></strong></td>
                        <td><?php echo $rm->capacity; ?></td>
                        <td><?php echo $rm->current_occupancy; ?></td>
                        <td>
                            <div style="background:#e5e7eb;border-radius:6px;height:8px;width:60px;display:inline-block;">
                                <div style="background:<?php echo $rm->current_occupancy >= $rm->capacity ? '#ef4444' : '#10b981'; ?>;border-radius:6px;height:8px;width:<?php echo $rm->capacity > 0 ? ($rm->current_occupancy/$rm->capacity*100) : 0; ?>%;"></div>
                            </div>
                            <span style="font-size:11px;margin-left:4px;"><?php echo $rm->current_occupancy >= $rm->capacity ? 'Full' : 'Available'; ?></span>
                        </td>
                        <td>
                            <?php foreach ($allocations as $a): ?>
                                <span style="font-size:12px;margin-right:8px;"><?php echo esc_html($a->first_name . ' ' . $a->last_name); ?>
                                <form method="POST" style="display:inline;">
                                    <?php wp_nonce_field('esm_hostel_action', 'esm_nonce'); ?>
                                    <input type="hidden" name="esm_action" value="deallocate">
                                    <input type="hidden" name="allocation_id" value="<?php echo $a->id; ?>">
                                    <button type="submit" style="color:#ef4444;border:none;background:none;cursor:pointer;font-size:11px;" title="Remove">✕</button>
                                </form>
                                </span>
                            <?php endforeach; ?>
                            <?php if (empty($allocations)): ?><span style="color:#6b7280;font-size:12px;">Empty</span><?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endforeach; ?>
    <?php endif; ?>
</div>
