<?php if (!defined('ABSPATH')) exit; ?>
<div class="esm-wrap">
    <div class="esm-page-header">
        <div><h1>Bulk Import Students</h1><p>Import students from Excel file</p></div>
        <a href="<?php echo admin_url('admin.php?page=esm-students'); ?>" class="esm-btn esm-btn-secondary">Back to List</a>
    </div>

    <div class="esm-card">
        <div class="card-header"><h3>Step 1: Download Template</h3></div>
        <div class="esm-card-body">
            <p>Download the Excel template, fill in student data, then upload it below.</p>
            <button onclick="esmDownloadTemplate('student')" class="esm-btn esm-btn-primary"><span class="dashicons dashicons-download" style="margin-top:4px;"></span> Download Student Template</button>
        </div>
    </div>

    <div class="esm-card">
        <div class="card-header"><h3>Step 2: Upload Completed Template</h3></div>
        <div class="esm-card-body">
            <form id="esm-bulk-import-form" data-action="esm_bulk_import_students">
                <?php wp_nonce_field('esm_nonce', 'esm_nonce'); ?>
                <div class="esm-form-group">
                    <label>Select Excel File (.xlsx or .xls)</label>
                    <input type="file" name="import_file" accept=".xlsx,.xls" required>
                </div>
                <p><button type="submit" class="esm-btn esm-btn-primary"><span class="dashicons dashicons-upload" style="margin-top:4px;"></span> Import Students</button></p>
            </form>
            <div id="esm-import-result" style="margin-top:16px;"></div>
        </div>
    </div>

    <div class="esm-card">
        <div class="card-header"><h3>Template Format</h3></div>
        <div class="esm-card-body">
            <table class="esm-table">
                <thead><tr><th>Column</th><th>Description</th><th>Required</th></tr></thead>
                <tbody>
                <tr><td><code>first_name</code></td><td>Student's first name</td><td>Yes</td></tr>
                <tr><td><code>last_name</code></td><td>Student's last name</td><td>Yes</td></tr>
                <tr><td><code>other_names</code></td><td>Other names</td><td>No</td></tr>
                <tr><td><code>date_of_birth</code></td><td>YYYY-MM-DD format</td><td>No</td></tr>
                <tr><td><code>gender</code></td><td>Male or Female</td><td>No</td></tr>
                <tr><td><code>national_id</code></td><td>National ID number</td><td>No</td></tr>
                <tr><td><code>class_name</code></td><td>Must match an existing class name</td><td>No</td></tr>
                <tr><td><code>admission_number</code></td><td>Leave blank to auto-generate</td><td>No</td></tr>
                <tr><td><code>fee_classification</code></td><td>Regular, Staff Scholarship, etc.</td><td>No</td></tr>
                <tr><td><code>scholarship_type</code></td><td>None, Full, or Partial</td><td>No</td></tr>
                <tr><td><code>scholarship_percentage</code></td><td>0-100 (for Partial type)</td><td>No</td></tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
function esmDownloadTemplate(type) {
    var action = type === 'student' ? 'esm_download_student_template' : 'esm_download_staff_template';
    window.location.href = esm_ajax.ajax_url + '?action=' + action + '&nonce=' + esm_ajax.nonce;
}
</script>
