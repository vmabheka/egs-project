<?php if (!defined('ABSPATH')) exit; ?>
<div class="esm-wrap">
    <div class="esm-page-header">
        <div><h1>Add Student</h1><p>Register a new student</p></div>
        <a href="<?php echo admin_url('admin.php?page=esm-students'); ?>" class="esm-btn esm-btn-secondary">← Back</a>
    </div>

    <form method="POST" action="<?php echo admin_url('admin.php?page=esm-students&action=add'); ?>">
        <?php wp_nonce_field('esm_student_add', 'esm_nonce'); ?>
        <div class="esm-grid-2">
            <div class="esm-card">
                <div class="esm-card-header"><h3>Personal Information</h3></div>
                <div class="esm-card-body">
                    <div class="esm-form-group">
                        <label>Admission Number</label>
                        <input type="text" value="<?php echo esc_attr($next_admission); ?>" disabled>
                        <p style="font-size:11px;color:#6b7280;margin-top:4px;">Auto-generated</p>
                    </div>
                    <div class="esm-form-group"><label>First Name <span class="esm-required">*</span></label><input type="text" name="first_name" required></div>
                    <div class="esm-form-group"><label>Last Name <span class="esm-required">*</span></label><input type="text" name="last_name" required></div>
                    <div class="esm-form-group"><label>Other Names</label><input type="text" name="other_names"></div>
                    <div class="esm-form-group"><label>Date of Birth</label><input type="date" name="date_of_birth"></div>
                    <div class="esm-form-group"><label>Gender</label>
                        <select name="gender"><option value="">Select</option><option value="Male">Male</option><option value="Female">Female</option></select>
                    </div>
                    <div class="esm-form-group"><label>National ID</label><input type="text" name="national_id"></div>
                </div>
            </div>

            <div class="esm-card">
                <div class="esm-card-header"><h3>Enrollment</h3></div>
                <div class="esm-card-body">
                    <div class="esm-form-group">
                        <label>Level <span class="esm-required">*</span></label>
                        <select name="level" id="esm-level-select" required>
                            <option value="">Select Level</option>
                            <optgroup label="ECD"><option value="ECD A">ECD A</option><option value="ECD B">ECD B</option></optgroup>
                            <optgroup label="Junior (Grade 1–7)">
                                <?php for ($g=1;$g<=7;$g++): ?><option value="Grade <?php echo $g; ?>">Grade <?php echo $g; ?></option><?php endfor; ?>
                            </optgroup>
                            <optgroup label="O Level (Form 1–4)">
                                <?php for ($f=1;$f<=4;$f++): ?><option value="Form <?php echo $f; ?>">Form <?php echo $f; ?></option><?php endfor; ?>
                            </optgroup>
                            <optgroup label="A Level (Form 5–6)">
                                <option value="Form 5">Form 5</option><option value="Form 6">Form 6</option>
                            </optgroup>
                        </select>
                    </div>
                    <div class="esm-form-group">
                        <label>Class <span class="esm-required">*</span></label>
                        <select name="class_id" id="esm-class-select" required>
                            <option value="">Select Level First</option>
                            <?php foreach ($classes as $c): ?><option value="<?php echo $c->id; ?>"><?php echo esc_html($c->name); ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div id="esm-fee-level-info" style="display:none;padding:10px;background:#f0f2f5;border-radius:8px;font-size:13px;margin-bottom:16px;"></div>
                    <div id="esm-primary-subjects-info" style="display:none;padding:10px;background:#e8f5e9;border-radius:8px;font-size:13px;margin-bottom:16px;">
                        <strong>Primary subjects auto-assigned:</strong> Shona, English, Maths, Science & Technology, Social Science, PE & Arts
                    </div>
                    <div class="esm-form-group"><label>Admission Date</label><input type="date" name="admission_date" value="<?php echo date('Y-m-d'); ?>"></div>
                </div>
            </div>

            <div class="esm-card">
                <div class="esm-card-header"><h3>Fee Classification & Scholarship</h3></div>
                <div class="esm-card-body">
                    <div class="esm-form-group">
                        <label>Fee Classification</label>
                        <select name="fee_classification" id="esm-fee-classification">
                            <option value="Regular">Regular (Full Fee)</option>
                            <option value="Staff Scholarship">Staff Scholarship</option>
                            <option value="Academic Scholarship">Academic Scholarship</option>
                            <option value="Sports Scholarship">Sports Scholarship</option>
                            <option value="Bursary">Bursary</option>
                            <option value="Orphan">Orphan</option>
                        </select>
                    </div>
                    <div class="esm-form-group" id="esm-scholarship-type-group" style="display:none;">
                        <label>Scholarship Type</label>
                        <select name="scholarship_type" id="esm-scholarship-type">
                            <option value="None">None</option><option value="Full">Full (100% discount)</option><option value="Partial">Partial</option>
                        </select>
                    </div>
                    <div class="esm-form-group" id="esm-scholarship-percentage-group" style="display:none;">
                        <label>Discount %</label><input type="number" name="scholarship_percentage" id="esm-scholarship-percentage" min="0" max="100" value="0">
                    </div>
                    <div class="esm-form-group" id="esm-staff-link-group" style="display:none;">
                        <label>Linked Staff</label>
                        <select name="scholarship_staff_id"><option value="">Select Staff</option>
                        <?php foreach ($staff_list as $s): ?><option value="<?php echo $s->id; ?>"><?php echo esc_html($s->employee_number . ' - ' . $s->first_name . ' ' . $s->last_name); ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="esm-form-group" id="esm-scholarship-sponsor-group" style="display:none;"><label>Sponsor</label><input type="text" name="scholarship_sponsor"></div>
                    <div class="esm-form-group" id="esm-scholarship-notes-group" style="display:none;"><label>Notes</label><textarea name="scholarship_notes" rows="2"></textarea></div>
                </div>
            </div>

            <div class="esm-card">
                <div class="esm-card-header"><h3>Contact</h3></div>
                <div class="esm-card-body">
                    <div class="esm-form-group"><label>Address</label><input type="text" name="address"></div>
                    <div class="esm-form-group"><label>City</label><input type="text" name="city"></div>
                    <div class="esm-form-group"><label>Province</label><input type="text" name="province"></div>
                    <div class="esm-form-group"><label>Phone</label><input type="text" name="phone"></div>
                    <div class="esm-form-group"><label>Email</label><input type="email" name="email"></div>
                </div>
            </div>
        </div>
        <p><button type="submit" class="esm-btn esm-btn-primary">Register Student</button></p>
    </form>
</div>
