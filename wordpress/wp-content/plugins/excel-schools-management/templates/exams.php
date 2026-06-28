<?php if (!defined('ABSPATH')) exit;
global $wpdb;
$pfx = $wpdb->prefix;
$action = isset($_GET['action']) ? sanitize_text_field($_GET['action']) : 'list';
$exam_id = isset($_GET['exam_id']) ? intval($_GET['exam_id']) : 0;
$classes = $wpdb->get_results("SELECT * FROM {$pfx}esm_classes ORDER BY name");
$subjects = $wpdb->get_results("SELECT * FROM {$pfx}esm_subjects ORDER BY name");

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_admin_referer('esm_exams_action', 'esm_nonce');

    if (isset($_POST['esm_action']) && $_POST['esm_action'] === 'add_exam') {
        $wpdb->insert("{$pfx}esm_exams", [
            'name' => sanitize_text_field($_POST['name']),
            'term_id' => intval($_POST['term_id'] ?? 0),
            'exam_type' => sanitize_text_field($_POST['exam_type'] ?? 'Midterm'),
            'start_date' => sanitize_text_field($_POST['start_date'] ?? ''),
            'end_date' => sanitize_text_field($_POST['end_date'] ?? ''),
            'academic_year_id' => intval($_POST['academic_year_id'] ?? 0),
            'sync_id' => wp_generate_uuid4(),
        ]);
        ESM_Helpers::log_sync('Exam', $wpdb->insert_id, 'CREATE');
        echo '<div class="esm-notice success">Exam created successfully!</div>';
    }

    if (isset($_POST['esm_action']) && $_POST['esm_action'] === 'add_results') {
        $exam_id = intval($_POST['exam_id']);
        if (isset($_POST['results']) && is_array($_POST['results'])) {
            $count = 0;
            foreach ($_POST['results'] as $student_id => $subject_marks) {
                $student_id = intval($student_id);
                foreach ($subject_marks as $subject_id => $marks_obtained) {
                    $subject_id = intval($subject_id);
                    $marks_obtained = floatval($marks_obtained);
                    if ($marks_obtained <= 0) continue;
                    $total_marks = floatval($_POST['marks_total'][$subject_id] ?? 100);
                    $grade = ESM_Helpers::compute_grade($marks_obtained, $total_marks);
                    // Upsert result
                    $existing = $wpdb->get_row($wpdb->prepare(
                        "SELECT id FROM {$pfx}esm_exam_results WHERE student_id=%d AND exam_id=%d AND subject_id=%d",
                        $student_id, $exam_id, $subject_id
                    ));
                    if ($existing) {
                        $wpdb->update("{$pfx}esm_exam_results", [
                            'marks_obtained' => $marks_obtained,
                            'marks_total' => $total_marks,
                            'grade' => $grade,
                        ], ['id' => $existing->id]);
                    } else {
                        $wpdb->insert("{$pfx}esm_exam_results", [
                            'student_id' => $student_id,
                            'exam_id' => $exam_id,
                            'subject_id' => $subject_id,
                            'marks_obtained' => $marks_obtained,
                            'marks_total' => $total_marks,
                            'grade' => $grade,
                            'sync_id' => wp_generate_uuid4(),
                        ]);
                        ESM_Helpers::log_sync('ExamResult', $wpdb->insert_id, 'CREATE');
                    }
                    $count++;
                }
            }
            echo '<div class="esm-notice success">' . $count . ' results saved!</div>';
        }
    }
}

$exams = $wpdb->get_results("SELECT e.*, ay.name as ay_name FROM {$pfx}esm_exams e LEFT JOIN {$pfx}esm_academic_years ay ON e.academic_year_id=ay.id ORDER BY e.start_date DESC");
$terms = $wpdb->get_results("SELECT * FROM {$pfx}esm_terms ORDER BY start_date DESC");
$academic_years = $wpdb->get_results("SELECT * FROM {$pfx}esm_academic_years ORDER BY name DESC");
?>
<div class="esm-wrap">
    <div class="esm-page-header">
        <div><h1>Exams & Results</h1><p>Manage examinations and student results</p></div>
        <div class="actions">
            <a href="<?php echo admin_url('admin.php?page=esm-exams&action=add'); ?>" class="esm-btn esm-btn-primary">+ New Exam</a>
        </div>
    </div>

    <?php if (isset($_GET['message'])): ?>
    <div class="esm-notice success"><?php echo esc_html(ucfirst($_GET['message'])); ?></div>
    <?php endif; ?>

    <?php if ($action === 'add'): ?>
    <div class="esm-card">
        <div class="esm-card-header"><h3>Create Exam</h3></div>
        <div class="esm-card-body">
            <form method="POST">
                <?php wp_nonce_field('esm_exams_action', 'esm_nonce'); ?>
                <input type="hidden" name="esm_action" value="add_exam">
                <div class="esm-form-grid">
                    <div class="esm-form-group"><label>Exam Name *</label><input type="text" name="name" required placeholder="e.g., Term 1 Midterm"></div>
                    <div class="esm-form-group">
                        <label>Exam Type</label>
                        <select name="exam_type">
                            <option value="Midterm">Midterm</option>
                            <option value="End of Term">End of Term</option>
                            <option value="Mock">Mock Exam</option>
                            <option value="Assignment">Assignment</option>
                            <option value="Test">Test</option>
                        </select>
                    </div>
                    <div class="esm-form-group">
                        <label>Academic Year</label>
                        <select name="academic_year_id">
                            <?php foreach ($academic_years as $ay): ?>
                            <option value="<?php echo $ay->id; ?>" <?php echo $ay->is_current ? 'selected' : ''; ?>><?php echo esc_html($ay->name); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="esm-form-group">
                        <label>Term</label>
                        <select name="term_id">
                            <?php foreach ($terms as $t): ?>
                            <option value="<?php echo $t->id; ?>" <?php echo $t->is_current ? 'selected' : ''; ?>><?php echo esc_html($t->name); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="esm-form-group"><label>Start Date</label><input type="date" name="start_date"></div>
                    <div class="esm-form-group"><label>End Date</label><input type="date" name="end_date"></div>
                </div>
                <p style="margin-top:16px;"><button type="submit" class="esm-btn esm-btn-primary">Create Exam</button></p>
            </form>
        </div>
    </div>

    <?php elseif ($action === 'results' && $exam_id): ?>
    <?php
    $exam = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$pfx}esm_exams WHERE id=%d", $exam_id));
    $sel_class = isset($_GET['class_id']) ? intval($_GET['class_id']) : 0;
    $exam_students = $sel_class ? $wpdb->get_results($wpdb->prepare("SELECT * FROM {$pfx}esm_students WHERE class_id=%d AND status='Active' ORDER BY last_name", $sel_class)) : [];
    // Get class subjects (primary or secondary based on level)
    $class_info = $sel_class ? $wpdb->get_row($wpdb->prepare("SELECT * FROM {$pfx}esm_classes WHERE id=%d", $sel_class)) : null;
    $is_primary = $class_info ? ESM_Helpers::is_primary_level($class_info->level) : false;
    $exam_subjects = $is_primary
        ? $wpdb->get_results("SELECT * FROM {$pfx}esm_subjects WHERE name IN ('Shona','English','Maths','Science & Technology','Social Science','PE & Arts') ORDER BY name")
        : $wpdb->get_results("SELECT * FROM {$pfx}esm_subjects WHERE name NOT IN ('Shona','English','Maths','Science & Technology','Social Science','PE & Arts') ORDER BY name");
    ?>
    <div class="esm-card">
        <div class="esm-card-header"><h3>Enter Results: <?php echo esc_html($exam->name ?? ''); ?></h3></div>
        <div class="esm-card-body">
            <div class="esm-form-group">
                <label>Select Class</label>
                <select id="esm-results-class" onchange="window.location.href='<?php echo admin_url("admin.php?page=esm-exams&action=results&exam_id=$exam_id"); ?>&class_id='+this.value">
                    <option value="">Select Class</option>
                    <?php foreach ($classes as $c): ?>
                    <option value="<?php echo $c->id; ?>" <?php echo $sel_class == $c->id ? 'selected' : ''; ?>><?php echo esc_html($c->name . ' (' . ($c->level ?: '') . ')'); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php if ($exam_students && $exam_subjects): ?>
            <form method="POST">
                <?php wp_nonce_field('esm_exams_action', 'esm_nonce'); ?>
                <input type="hidden" name="esm_action" value="add_results">
                <input type="hidden" name="exam_id" value="<?php echo $exam_id; ?>">
                <div style="overflow-x:auto;">
                    <table class="esm-table">
                        <thead>
                            <tr>
                                <th>Student</th>
                                <?php foreach ($exam_subjects as $subj): ?>
                                <th><?php echo esc_html($subj->name); ?><input type="hidden" name="marks_total[<?php echo $subj->id; ?>]" value="100"></th>
                                <?php endforeach; ?>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($exam_students as $s): ?>
                            <tr>
                                <td><strong><?php echo esc_html($s->first_name . ' ' . $s->last_name); ?></strong><br><small style="color:#6b7280;"><?php echo esc_html($s->admission_number); ?></small></td>
                                <?php foreach ($exam_subjects as $subj):
                                    $result = $wpdb->get_row($wpdb->prepare(
                                        "SELECT * FROM {$pfx}esm_exam_results WHERE student_id=%d AND exam_id=%d AND subject_id=%d",
                                        $s->id, $exam_id, $subj->id
                                    ));
                                ?>
                                <td><input type="number" name="results[<?php echo $s->id; ?>][<?php echo $subj->id; ?>]" value="<?php echo $result ? $result->marks_obtained : ''; ?>" min="0" max="100" step="0.5" style="width:70px;text-align:center;" placeholder="--"></td>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <p style="margin-top:16px;"><button type="submit" class="esm-btn esm-btn-primary">Save Results</button></p>
            </form>
            <?php endif; ?>
        </div>
    </div>

    <?php elseif ($action === 'view_results' && $exam_id): ?>
    <?php
    $exam = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$pfx}esm_exams WHERE id=%d", $exam_id));
    $results = $wpdb->get_results($wpdb->prepare(
        "SELECT er.*, s.first_name, s.last_name, s.admission_number, sub.name as subject_name
        FROM {$pfx}esm_exam_results er
        JOIN {$pfx}esm_students s ON er.student_id=s.id
        JOIN {$pfx}esm_subjects sub ON er.subject_id=sub.id
        WHERE er.exam_id=%d ORDER BY s.last_name, s.first_name, sub.name",
        $exam_id
    ));
    // Group by student
    $by_student = [];
    foreach ($results as $r) {
        $key = $r->student_id;
        if (!isset($by_student[$key])) $by_student[$key] = ['name' => $r->first_name . ' ' . $r->last_name, 'adm' => $r->admission_number, 'results' => []];
        $by_student[$key]['results'][] = $r;
    }
    ?>
    <div class="esm-card">
        <div class="esm-card-header"><h3>Results: <?php echo esc_html($exam->name ?? ''); ?></h3></div>
        <div class="esm-card-body">
            <?php foreach ($by_student as $sid => $data): ?>
            <h4 style="margin:12px 0 8px;"><?php echo esc_html($data['name']); ?> <small style="color:#6b7280;">(<?php echo esc_html($data['adm']); ?>)</small></h4>
            <table class="esm-table" style="margin-bottom:16px;">
                <thead><tr><th>Subject</th><th>Marks</th><th>Grade</th></tr></thead>
                <tbody>
                <?php
                $total_marks = 0; $total_possible = 0;
                foreach ($data['results'] as $r):
                    $total_marks += $r->marks_obtained;
                    $total_possible += $r->marks_total;
                ?>
                    <tr><td><?php echo esc_html($r->subject_name); ?></td><td><?php echo $r->marks_obtained . '/' . $r->marks_total; ?></td><td><span class="esm-badge esm-badge-<?php echo in_array($r->grade, ['A','B']) ? 'success' : ($r->grade === 'C' ? 'info' : ($r->grade === 'D' ? 'warning' : 'danger')); ?>"><?php echo esc_html($r->grade); ?></span></td></tr>
                <?php endforeach; ?>
                    <tr style="font-weight:600;background:#f9fafb;"><td>Total</td><td><?php echo $total_marks . '/' . $total_possible; ?></td><td><?php echo $total_possible > 0 ? round(($total_marks/$total_possible)*100, 1) . '%' : '-'; ?></td></tr>
                </tbody>
            </table>
            <?php endforeach; ?>
        </div>
    </div>

    <?php else: ?>
    <!-- Exam List -->
    <div class="esm-card">
        <div class="esm-card-header"><h3>Examinations</h3></div>
        <div class="esm-card-body">
            <table class="esm-table">
                <thead><tr><th>Exam Name</th><th>Type</th><th>Term</th><th>Dates</th><th>Actions</th></tr></thead>
                <tbody>
                <?php foreach ($exams as $e): ?>
                    <tr>
                        <td><strong><?php echo esc_html($e->name); ?></strong></td>
                        <td><span class="esm-badge esm-badge-info"><?php echo esc_html($e->exam_type); ?></span></td>
                        <td><?php echo esc_html($e->ay_name ?: '-'); ?></td>
                        <td><?php echo $e->start_date ? date('M j', strtotime($e->start_date)) : '-'; ?> — <?php echo $e->end_date ? date('M j, Y', strtotime($e->end_date)) : '-'; ?></td>
                        <td>
                            <a href="<?php echo admin_url('admin.php?page=esm-exams&action=results&exam_id=' . $e->id); ?>" class="esm-btn esm-btn-sm esm-btn-primary">Enter Results</a>
                            <a href="<?php echo admin_url('admin.php?page=esm-exams&action=view_results&exam_id=' . $e->id); ?>" class="esm-btn esm-btn-sm esm-btn-secondary">View Results</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (empty($exams)): ?>
                    <tr><td colspan="5" style="text-align:center;color:#6b7280;padding:20px;">No exams created yet. Click "+ New Exam" to get started.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>
</div>
