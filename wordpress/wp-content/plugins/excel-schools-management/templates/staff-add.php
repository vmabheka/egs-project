<?php if (!defined('ABSPATH')) exit; ?>
<div class="esm-wrap">
    <div class="esm-page-header">
        <div><h1>Add Staff Member</h1></div>
        <a href="<?php echo admin_url('admin.php?page=esm-staff'); ?>" class="esm-btn esm-btn-secondary">← Back</a>
    </div>
    <form method="POST" action="<?php echo admin_url('admin.php?page=esm-staff&action=add'); ?>">
        <?php wp_nonce_field('esm_staff_add', 'esm_nonce'); ?>
        <div class="esm-grid-2">
            <div class="esm-card">
                <div class="esm-card-header"><h3>Personal Information</h3></div>
                <div class="esm-card-body">
                    <div class="esm-form-group">
                        <label>Employee Number</label>
                        <input type="text" value="<?php echo esc_attr($next_emp); ?>" disabled>
                        <p style="font-size:11px;color:#6b7280;margin-top:4px;">Auto-generated</p>
                    </div>
                    <div class="esm-form-group"><label>First Name <span class="esm-required">*</span></label><input type="text" name="first_name" required></div>
                    <div class="esm-form-group"><label>Last Name <span class="esm-required">*</span></label><input type="text" name="last_name" required></div>
                    <div class="esm-form-group"><label>Date of Birth</label><input type="date" name="date_of_birth"></div>
                    <div class="esm-form-group"><label>Gender</label>
                        <select name="gender"><option value="">Select</option><option value="Male">Male</option><option value="Female">Female</option></select>
                    </div>
                    <div class="esm-form-group"><label>National ID</label><input type="text" name="national_id"></div>
                </div>
            </div>
            <div class="esm-card">
                <div class="esm-card-header"><h3>Employment Details</h3></div>
                <div class="esm-card-body">
                    <div class="esm-form-group"><label>Qualification</label><input type="text" name="qualification" placeholder="e.g., B.Ed"></div>
                    <div class="esm-form-group"><label>Specialization</label><input type="text" name="specialization"></div>
                    <div class="esm-form-group"><label>Department</label><input type="text" name="department" placeholder="e.g., Sciences"></div>
                    <div class="esm-form-group"><label>Position</label>
                        <select name="position">
                            <option value="Teacher">Teacher</option><option value="Head">Head</option>
                            <option value="Deputy Head">Deputy Head</option><option value="HOD">HOD</option>
                            <option value="Clerk">Clerk</option><option value="Bursar">Bursar</option>
                            <option value="Librarian">Librarian</option><option value="Driver">Driver</option>
                        </select>
                    </div>
                    <div class="esm-form-group"><label>Employment Date</label><input type="date" name="employment_date" value="<?php echo date('Y-m-d'); ?>"></div>
                    <div class="esm-form-group"><label>Salary</label><input type="number" name="salary" step="0.01"></div>
                    <div class="esm-form-group"><label>Phone</label><input type="text" name="phone"></div>
                    <div class="esm-form-group"><label>Email</label><input type="email" name="email"></div>
                    <div class="esm-form-group"><label>Address</label><input type="text" name="address"></div>
                </div>
            </div>
        </div>
        <p><button type="submit" class="esm-btn esm-btn-primary">Add Staff Member</button></p>
    </form>
</div>
