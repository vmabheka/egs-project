<?php if (!defined('ABSPATH')) exit;
global $wpdb;
$pfx = $wpdb->prefix;
$action = isset($_GET['action']) ? sanitize_text_field($_GET['action']) : 'dashboard';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_admin_referer('esm_transport_action', 'esm_nonce');

    if (isset($_POST['esm_action']) && $_POST['esm_action'] === 'add_route') {
        $wpdb->insert("{$pfx}esm_transport_routes", [
            'name' => sanitize_text_field($_POST['name']),
            'description' => sanitize_text_field($_POST['description'] ?? ''),
            'pickup_points' => sanitize_text_field($_POST['pickup_points'] ?? ''),
            'fee' => floatval($_POST['fee'] ?? 0),
            'vehicle_id' => intval($_POST['vehicle_id'] ?? 0),
            'sync_id' => wp_generate_uuid4(),
        ]);
        ESM_Helpers::log_sync('TransportRoute', $wpdb->insert_id, 'CREATE');
        echo '<div class="esm-notice success">Route added!</div>';
    }

    if (isset($_POST['esm_action']) && $_POST['esm_action'] === 'add_vehicle') {
        $wpdb->insert("{$pfx}esm_vehicles", [
            'registration_number' => sanitize_text_field($_POST['registration_number']),
            'make' => sanitize_text_field($_POST['make'] ?? ''),
            'model' => sanitize_text_field($_POST['model'] ?? ''),
            'capacity' => intval($_POST['capacity'] ?? 0),
            'year' => intval($_POST['year'] ?? 0),
            'insurance_expiry' => sanitize_text_field($_POST['insurance_expiry'] ?? ''),
            'last_service' => sanitize_text_field($_POST['last_service'] ?? ''),
            'status' => 'Active',
            'sync_id' => wp_generate_uuid4(),
        ]);
        ESM_Helpers::log_sync('Vehicle', $wpdb->insert_id, 'CREATE');
        echo '<div class="esm-notice success">Vehicle added!</div>';
    }

    if (isset($_POST['esm_action']) && $_POST['esm_action'] === 'assign_transport') {
        $student_id = intval($_POST['student_id']);
        $route_id = intval($_POST['route_id']);
        $current_ay = $wpdb->get_row("SELECT * FROM {$pfx}esm_academic_years WHERE is_current=1");
        $wpdb->insert("{$pfx}esm_student_transport", [
            'student_id' => $student_id,
            'route_id' => $route_id,
            'pickup_point' => sanitize_text_field($_POST['pickup_point'] ?? ''),
            'academic_year_id' => $current_ay ? $current_ay->id : 0,
            'sync_id' => wp_generate_uuid4(),
        ]);
        ESM_Helpers::log_sync('StudentTransport', $wpdb->insert_id, 'CREATE');
        echo '<div class="esm-notice success">Student assigned to route!</div>';
    }
}

$routes = $wpdb->get_results("SELECT r.*, v.registration_number, v.make, v.model FROM {$pfx}esm_transport_routes r LEFT JOIN {$pfx}esm_vehicles v ON r.vehicle_id=v.id ORDER BY r.name");
$vehicles = $wpdb->get_results("SELECT * FROM {$pfx}esm_vehicles ORDER BY registration_number");
$students = $wpdb->get_results("SELECT * FROM {$pfx}esm_students WHERE status='Active' ORDER BY last_name, first_name");
$assignments = $wpdb->get_results("SELECT st.*, s.first_name, s.last_name, s.admission_number, r.name as route_name FROM {$pfx}esm_student_transport st LEFT JOIN {$pfx}esm_students s ON st.student_id=s.id LEFT JOIN {$pfx}esm_transport_routes r ON st.route_id=r.id ORDER BY r.name, s.last_name");

$total_routes = count($routes);
$total_vehicles = count($vehicles);
$total_assigned = count($assignments);
?>
<div class="esm-wrap">
    <div class="esm-page-header">
        <div><h1>Transport Management</h1><p>Manage routes, vehicles, and student assignments</p></div>
        <div class="actions">
            <a href="<?php echo admin_url('admin.php?page=esm-transport&action=add_route'); ?>" class="esm-btn esm-btn-primary">+ Add Route</a>
            <a href="<?php echo admin_url('admin.php?page=esm-transport&action=add_vehicle'); ?>" class="esm-btn esm-btn-secondary">+ Add Vehicle</a>
            <a href="<?php echo admin_url('admin.php?page=esm-transport&action=assign'); ?>" class="esm-btn esm-btn-secondary">Assign Student</a>
        </div>
    </div>

    <?php if ($action === 'add_route'): ?>
    <div class="esm-card">
        <div class="esm-card-header"><h3>Add Transport Route</h3></div>
        <div class="esm-card-body">
            <form method="POST">
                <?php wp_nonce_field('esm_transport_action', 'esm_nonce'); ?>
                <input type="hidden" name="esm_action" value="add_route">
                <div class="esm-form-grid">
                    <div class="esm-form-group"><label>Route Name *</label><input type="text" name="name" required placeholder="e.g., City Centre Route"></div>
                    <div class="esm-form-group"><label>Fee (USD/term)</label><input type="number" name="fee" step="0.01" value="0"></div>
                    <div class="esm-form-group">
                        <label>Assigned Vehicle</label>
                        <select name="vehicle_id">
                            <option value="">Select Vehicle</option>
                            <?php foreach ($vehicles as $v): ?>
                            <option value="<?php echo $v->id; ?>"><?php echo esc_html($v->registration_number . ' - ' . $v->make . ' ' . $v->model); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="esm-form-group"><label>Pickup Points</label><textarea name="pickup_points" rows="3" placeholder="One per line: e.g.,&#10;CBD Bus Stop&#10;Market Square&#10;Mbare Rank"></textarea></div>
                <div class="esm-form-group"><label>Description</label><input type="text" name="description" style="width:100%;" placeholder="Route description"></div>
                <p style="margin-top:16px;"><button type="submit" class="esm-btn esm-btn-primary">Create Route</button></p>
            </form>
        </div>
    </div>

    <?php elseif ($action === 'add_vehicle'): ?>
    <div class="esm-card">
        <div class="esm-card-header"><h3>Add Vehicle</h3></div>
        <div class="esm-card-body">
            <form method="POST">
                <?php wp_nonce_field('esm_transport_action', 'esm_nonce'); ?>
                <input type="hidden" name="esm_action" value="add_vehicle">
                <div class="esm-form-grid">
                    <div class="esm-form-group"><label>Registration Number *</label><input type="text" name="registration_number" required placeholder="e.g., ABC 1234"></div>
                    <div class="esm-form-group"><label>Make</label><input type="text" name="make" placeholder="e.g., Toyota"></div>
                    <div class="esm-form-group"><label>Model</label><input type="text" name="model" placeholder="e.g., Coaster"></div>
                    <div class="esm-form-group"><label>Capacity</label><input type="number" name="capacity" value="30"></div>
                    <div class="esm-form-group"><label>Year</label><input type="number" name="year" placeholder="e.g., 2018"></div>
                    <div class="esm-form-group"><label>Insurance Expiry</label><input type="date" name="insurance_expiry"></div>
                    <div class="esm-form-group"><label>Last Service Date</label><input type="date" name="last_service"></div>
                </div>
                <p style="margin-top:16px;"><button type="submit" class="esm-btn esm-btn-primary">Add Vehicle</button></p>
            </form>
        </div>
    </div>

    <?php elseif ($action === 'assign'): ?>
    <div class="esm-card">
        <div class="esm-card-header"><h3>Assign Student to Route</h3></div>
        <div class="esm-card-body">
            <form method="POST">
                <?php wp_nonce_field('esm_transport_action', 'esm_nonce'); ?>
                <input type="hidden" name="esm_action" value="assign_transport">
                <div class="esm-form-grid">
                    <div class="esm-form-group">
                        <label>Student *</label>
                        <select name="student_id" required>
                            <option value="">Select Student</option>
                            <?php foreach ($students as $s): ?>
                            <option value="<?php echo $s->id; ?>"><?php echo esc_html($s->first_name . ' ' . $s->last_name . ' (' . $s->admission_number . ')'); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="esm-form-group">
                        <label>Route *</label>
                        <select name="route_id" required>
                            <option value="">Select Route</option>
                            <?php foreach ($routes as $r): ?>
                            <option value="<?php echo $r->id; ?>"><?php echo esc_html($r->name . ' - $' . number_format($r->fee, 2)); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="esm-form-group"><label>Pickup Point</label><input type="text" name="pickup_point" placeholder="e.g., Market Square"></div>
                </div>
                <p style="margin-top:16px;"><button type="submit" class="esm-btn esm-btn-primary">Assign</button></p>
            </form>
        </div>
    </div>

    <?php else: ?>
    <!-- Dashboard -->
    <div class="esm-stats-grid">
        <div class="esm-stat-card">
            <div class="icon green"><span class="dashicons dashicons-location-alt"></span></div>
            <div class="info"><h3><?php echo $total_routes; ?></h3><p>Routes</p></div>
        </div>
        <div class="esm-stat-card">
            <div class="icon blue"><span class="dashicons dashicons-car"></span></div>
            <div class="info"><h3><?php echo $total_vehicles; ?></h3><p>Vehicles</p></div>
        </div>
        <div class="esm-stat-card">
            <div class="icon yellow"><span class="dashicons dashicons-groups"></span></div>
            <div class="info"><h3><?php echo $total_assigned; ?></h3><p>Students on Transport</p></div>
        </div>
    </div>

    <div class="esm-grid-2">
        <div class="esm-card">
            <div class="esm-card-header"><h3>Routes</h3></div>
            <div class="esm-card-body">
                <table class="esm-table">
                    <thead><tr><th>Name</th><th>Vehicle</th><th>Fee</th></tr></thead>
                    <tbody>
                    <?php foreach ($routes as $r): ?>
                        <tr><td><strong><?php echo esc_html($r->name); ?></strong></td><td><?php echo esc_html($r->registration_number ?: '-'); ?></td><td>$<?php echo number_format($r->fee, 2); ?></td></tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="esm-card">
            <div class="esm-card-header"><h3>Vehicles</h3></div>
            <div class="esm-card-body">
                <table class="esm-table">
                    <thead><tr><th>Reg #</th><th>Make/Model</th><th>Capacity</th><th>Status</th></tr></thead>
                    <tbody>
                    <?php foreach ($vehicles as $v): ?>
                        <tr>
                            <td><strong><?php echo esc_html($v->registration_number); ?></strong></td>
                            <td><?php echo esc_html(trim($v->make . ' ' . $v->model) ?: '-'); ?></td>
                            <td><?php echo $v->capacity; ?></td>
                            <td><span class="esm-badge esm-badge-success"><?php echo esc_html($v->status); ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="esm-card" style="margin-top:20px;">
        <div class="esm-card-header"><h3>Student Assignments</h3></div>
        <div class="esm-card-body">
            <table class="esm-table">
                <thead><tr><th>Student</th><th>Adm #</th><th>Route</th><th>Pickup Point</th></tr></thead>
                <tbody>
                <?php foreach ($assignments as $a): ?>
                    <tr>
                        <td><?php echo esc_html($a->first_name . ' ' . $a->last_name); ?></td>
                        <td><?php echo esc_html($a->admission_number); ?></td>
                        <td><?php echo esc_html($a->route_name); ?></td>
                        <td><?php echo esc_html($a->pickup_point ?: '-'); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>
</div>
