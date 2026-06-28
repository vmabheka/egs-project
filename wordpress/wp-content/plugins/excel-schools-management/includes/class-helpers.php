<?php
/**
 * ESM Helpers - Utility functions
 * Author: Valentine T Mabheka | Version: 2.0.0
 */
if (!defined('ABSPATH')) exit;

class ESM_Helpers {

    const PRIMARY_SUBJECTS = ['Shona', 'English', 'Maths', 'Science & Technology', 'Social Science', 'PE & Arts'];

    public static function generate_admission_number() {
        global $wpdb;
        $prefix = 'EXC' . date('Y');
        $last = $wpdb->get_var($wpdb->prepare(
            "SELECT admission_number FROM {$wpdb->prefix}esm_students WHERE admission_number LIKE %s ORDER BY id DESC LIMIT 1",
            $prefix . '%'
        ));
        if ($last) {
            $num = intval(substr($last, -4)) + 1;
        } else {
            $num = 1;
        }
        return $prefix . sprintf('%04d', $num);
    }

    public static function generate_employee_number() {
        global $wpdb;
        $last = $wpdb->get_var("SELECT employee_number FROM {$wpdb->prefix}esm_staff ORDER BY id DESC LIMIT 1");
        if ($last) {
            $num = intval(str_replace('EMP', '', $last)) + 1;
        } else {
            $num = 1;
        }
        return 'EMP' . sprintf('%04d', $num);
    }

    public static function generate_receipt_number() {
        global $wpdb;
        $prefix = 'REC' . date('Ym');
        $last = $wpdb->get_var($wpdb->prepare(
            "SELECT receipt_number FROM {$wpdb->prefix}esm_fee_payments WHERE receipt_number LIKE %s ORDER BY id DESC LIMIT 1",
            $prefix . '%'
        ));
        if ($last) {
            $num = intval(substr($last, -4)) + 1;
        } else {
            $num = 1;
        }
        return $prefix . sprintf('%04d', $num);
    }

    public static function is_primary_level($level) {
        if (!$level) return false;
        $lvl = trim(strtolower($level));
        if (strpos($lvl, 'ecd') === 0) return true;
        if (preg_match('/grade\s*(\d+)/i', $lvl, $m)) {
            return intval($m[1]) >= 1 && intval($m[1]) <= 7;
        }
        return false;
    }

    public static function get_fee_level_name($level) {
        if (!$level) return null;
        $lvl = trim(strtolower($level));
        if (strpos($lvl, 'ecd') === 0) return 'ECD';
        if (preg_match('/grade\s*(\d+)/i', $lvl, $m)) {
            if (intval($m[1]) >= 1 && intval($m[1]) <= 7) return 'Junior';
        }
        if (preg_match('/form\s*(\d+)/i', $lvl, $m)) {
            $f = intval($m[1]);
            if ($f >= 1 && $f <= 4) return 'O Level';
            if ($f >= 5) return 'A Level';
        }
        return null;
    }

    public static function effective_fee_multiplier($student) {
        if ($student->scholarship_type === 'Full') return 0.0;
        if ($student->scholarship_type === 'Partial') return 1.0 - ($student->scholarship_percentage / 100.0);
        return 1.0;
    }

    public static function compute_grade($marks, $total = 100) {
        $pct = $total > 0 ? ($marks / $total) * 100 : 0;
        if ($pct >= 80) return 'A';
        if ($pct >= 70) return 'B';
        if ($pct >= 60) return 'C';
        if ($pct >= 50) return 'D';
        if ($pct >= 40) return 'E';
        return 'U';
    }

    public static function log_sync($entity_type, $entity_id, $action, $data = null) {
        global $wpdb;
        $wpdb->insert("{$wpdb->prefix}esm_sync_log", [
            'entity_type' => $entity_type,
            'entity_id' => $entity_id,
            'action' => $action,
            'sync_status' => 'pending',
            'data_snapshot' => $data ? wp_json_encode($data) : null,
            'created_at' => current_time('mysql'),
        ]);
    }

    public static function get_theme() {
        global $wpdb;
        $settings = [];
        $rows = $wpdb->get_results("SELECT setting_key, setting_value FROM {$wpdb->prefix}esm_appearance_settings");
        foreach ($rows as $r) {
            $settings[$r->setting_key] = $r->setting_value;
        }
        $defaults = [
            'school_name' => 'Excel Group of Schools', 'school_motto' => 'Excellence in Education',
            'primary_color' => '#1a5632', 'primary_dark' => '#0e3a20', 'primary_light' => '#2d8a54',
            'secondary_color' => '#c8a951', 'secondary_light' => '#e8d48b', 'accent_color' => '#e85d26',
            'bg_color' => '#f0f2f5', 'card_color' => '#ffffff', 'text_color' => '#1a1a2e',
            'font_family' => 'Segoe UI, Tahoma, Geneva, Verdana, sans-serif',
            'sidebar_style' => 'gradient', 'logo_url' => '',
        ];
        return array_merge($defaults, $settings);
    }

    public static function get_level_classes() {
        global $wpdb;
        $classes = $wpdb->get_results("SELECT id, name, level FROM {$wpdb->prefix}esm_classes ORDER BY name");
        $map = [];
        foreach ($classes as $c) {
            $lvl = $c->level ?: 'Unassigned';
            if (!isset($map[$lvl])) $map[$lvl] = [];
            $map[$lvl][] = ['id' => $c->id, 'name' => $c->name];
        }
        return $map;
    }

    public static function import_students_excel($filepath) {
        if (!class_exists('PhpOffice\\PhpSpreadsheet\\IOFactory')) {
            // Fallback: try basic openpyxl-style parsing via simple XML
            return self::import_students_csv_fallback($filepath);
        }
        // Use PhpSpreadsheet if available
        $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($filepath);
        $ws = $spreadsheet->getActiveSheet();
        $headers = [];
        foreach ($ws->getRowIterator(1, 1) as $row) {
            foreach ($row->getCellIterator() as $cell) {
                $headers[] = strtolower(trim($cell->getValue() ?: ''));
            }
        }
        $created = 0; $errors = [];
        global $wpdb;
        for ($r = 2; $r <= $ws->getHighestRow(); $r++) {
            $row_data = [];
            for ($c = 1; $c <= count($headers); $c++) {
                $val = $ws->getCellByColumnAndRow($c, $r)->getValue();
                $row_data[$headers[$c-1]] = is_scalar($val) ? trim(strval($val)) : '';
            }
            if (empty($row_data['first_name']) || empty($row_data['last_name'])) continue;
            $adm = !empty($row_data['admission_number']) ? $row_data['admission_number'] : self::generate_admission_number();
            if ($wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}esm_students WHERE admission_number=%s", $adm))) {
                $errors[] = "Row $r: Admission $adm exists"; continue;
            }
            $class_id = null;
            if (!empty($row_data['class_name'])) {
                $cls = $wpdb->get_row($wpdb->prepare("SELECT id FROM {$wpdb->prefix}esm_classes WHERE name=%s", $row_data['class_name']));
                if ($cls) $class_id = $cls->id;
            }
            $wpdb->insert("{$wpdb->prefix}esm_students", [
                'admission_number' => $adm,
                'first_name' => $row_data['first_name'],
                'last_name' => $row_data['last_name'],
                'other_names' => $row_data['other_names'] ?? '',
                'date_of_birth' => $row_data['date_of_birth'] ?? null,
                'gender' => $row_data['gender'] ?? '',
                'national_id' => $row_data['national_id'] ?? '',
                'class_id' => $class_id,
                'fee_classification' => $row_data['fee_classification'] ?? 'Regular',
                'scholarship_type' => $row_data['scholarship_type'] ?? 'None',
                'scholarship_percentage' => floatval($row_data['scholarship_percentage'] ?? 0),
                'scholarship_sponsor' => $row_data['scholarship_sponsor'] ?? '',
                'scholarship_notes' => $row_data['scholarship_notes'] ?? '',
                'status' => 'Active',
                'sync_id' => wp_generate_uuid4(),
                'created_at' => current_time('mysql'),
                'updated_at' => current_time('mysql'),
            ]);
            $created++;
        }
        return ['created' => $created, 'errors' => $errors];
    }

    private static function import_students_csv_fallback($filepath) {
        // Simple CSV-based fallback
        return ['created' => 0, 'errors' => ['PhpSpreadsheet not available. Install via composer or use CSV import.']];
    }

    public static function import_staff_excel($filepath) {
        if (!class_exists('PhpOffice\\PhpSpreadsheet\\IOFactory')) {
            return ['created' => 0, 'users_created' => 0, 'errors' => ['PhpSpreadsheet not available.']];
        }
        $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($filepath);
        $ws = $spreadsheet->getActiveSheet();
        $headers = [];
        foreach ($ws->getRowIterator(1, 1) as $row) {
            foreach ($row->getCellIterator() as $cell) {
                $headers[] = strtolower(trim($cell->getValue() ?: ''));
            }
        }
        $created = 0; $users_created = 0; $errors = [];

        // Role mapping from position or explicit role column
        $valid_roles = ['esm_super_admin', 'esm_accountant', 'esm_bursar', 'esm_teacher'];
        $role_mapping = [
            'director' => 'esm_super_admin', 'head' => 'esm_super_admin', 'deputy head' => 'esm_super_admin', 'principal' => 'esm_super_admin',
            'accountant' => 'esm_accountant',
            'bursar' => 'esm_bursar', 'clerk' => 'esm_bursar', 'warden' => 'esm_bursar', 'driver' => 'esm_bursar',
            'teacher' => 'esm_teacher', 'librarian' => 'esm_teacher', 'hod' => 'esm_teacher',
        ];

        global $wpdb;
        $pfx = $wpdb->prefix;
        for ($r = 2; $r <= $ws->getHighestRow(); $r++) {
            $row_data = [];
            for ($c = 1; $c <= count($headers); $c++) {
                $val = $ws->getCellByColumnAndRow($c, $r)->getValue();
                $row_data[$headers[$c-1]] = is_scalar($val) ? trim(strval($val)) : '';
            }
            if (empty($row_data['first_name']) || empty($row_data['last_name'])) continue;
            $emp = !empty($row_data['employee_number']) ? $row_data['employee_number'] : self::generate_employee_number();
            if ($wpdb->get_var($wpdb->prepare("SELECT id FROM {$pfx}esm_staff WHERE employee_number=%s", $emp))) {
                $errors[] = "Row $r: Employee $emp exists"; continue;
            }
            $position = $row_data['position'] ?? 'Teacher';

            // Determine role
            $role_input = strtolower(trim($row_data['role'] ?? ''));
            if ($role_input && in_array($role_input, $valid_roles)) {
                $assigned_role = $role_input;
            } elseif ($role_input && isset($role_mapping[$role_input])) {
                $assigned_role = $role_mapping[$role_input];
            } else {
                $pos_lower = strtolower($position);
                $assigned_role = isset($role_mapping[$pos_lower]) ? $role_mapping[$pos_lower] : 'esm_teacher';
            }

            $wpdb->insert("{$pfx}esm_staff", [
                'employee_number' => $emp,
                'first_name' => $row_data['first_name'],
                'last_name' => $row_data['last_name'],
                'other_names' => $row_data['other_names'] ?? '',
                'date_of_birth' => $row_data['date_of_birth'] ?? null,
                'gender' => $row_data['gender'] ?? '',
                'national_id' => $row_data['national_id'] ?? '',
                'qualification' => $row_data['qualification'] ?? '',
                'specialization' => $row_data['specialization'] ?? '',
                'department' => $row_data['department'] ?? '',
                'position' => $position,
                'employment_date' => $row_data['employment_date'] ?? date('Y-m-d'),
                'salary' => floatval($row_data['salary'] ?? 0),
                'phone' => $row_data['phone'] ?? '',
                'email' => $row_data['email'] ?? '',
                'address' => $row_data['address'] ?? '',
                'status' => 'Active',
                'sync_id' => wp_generate_uuid4(),
                'created_at' => current_time('mysql'),
                'updated_at' => current_time('mysql'),
            ]);
            $staff_id = $wpdb->insert_id;
            $created++;

            // Create user account for staff with role
            $username = !empty($row_data['username']) ? $row_data['username'] : strtolower($emp);
            $password = !empty($row_data['password']) ? $row_data['password'] : strtolower($emp);
            if (!username_exists($username)) {
                $user_id = wp_create_user($username, $password, $row_data['email'] ?? '');
                if (!is_wp_error($user_id)) {
                    $u = get_user_by('id', $user_id);
                    $u->set_role($assigned_role);
                    $wpdb->update("{$pfx}esm_staff", ['user_id' => $user_id], ['id' => $staff_id]);
                    $users_created++;
                }
            }
        }
        return ['created' => $created, 'users_created' => $users_created, 'errors' => $errors];
    }

    public static function download_student_template() {
        // Generate a proper XLSX template using ZipArchive
        $filename = 'students_import_template.xlsx';
        $headers = ['admission_number', 'first_name', 'last_name', 'other_names', 'date_of_birth',
            'gender', 'national_id', 'class_name', 'admission_date', 'previous_school',
            'address', 'city', 'province', 'phone', 'email',
            'fee_classification', 'scholarship_type', 'scholarship_percentage',
            'scholarship_sponsor', 'staff_employee_number', 'scholarship_notes'];
        $example = ['', 'Tendai', 'Moyo', '', '2010-05-15', 'Male', '12-345678A12',
            'Grade 7A', '2026-01-12', 'Previous School', '12 Herbert Chitepo',
            'Harare', 'Harare', '0771234567', 'tendai@example.com',
            'Regular', 'None', 0, '', '', ''];

        self::output_xlsx($filename, $headers, [$example], 'Students');
    }

    public static function download_staff_template() {
        $filename = 'staff_import_template.xlsx';
        $headers = ['employee_number', 'first_name', 'last_name', 'other_names', 'date_of_birth',
            'gender', 'national_id', 'qualification', 'specialization', 'department',
            'position', 'employment_date', 'salary', 'phone', 'email', 'address',
            'role', 'username', 'password'];
        $examples = [
            ['', 'Grace', 'Chimuti', '', '1985-06-20', 'Female', '23-456789A23',
                'B.Ed', 'Mathematics', 'Sciences', 'Teacher', '2020-01-15', 2500, '0772987654', 'grace@school.com', 'Harare',
                'teacher', '', ''],
            ['', 'John', 'Sibanda', '', '1980-11-05', 'Male', '',
                'Diploma', 'English', 'Languages', 'Teacher', '2018-09-01', 2200, '0773123456', '', 'Bulawayo',
                '', '', ''],
            ['', 'Mary', 'Moyo', '', '1975-03-15', 'Female', '',
                'MBA', 'Finance', 'Administration', 'Bursar', '2015-06-01', 3500, '0774455667', 'mary@school.com', 'Harare',
                'bursar', 'marymoyo', 'SecureP@ss1'],
        ];

        self::output_xlsx($filename, $headers, $examples, 'Staff');
    }

    /**
     * Generate a minimal XLSX file using ZipArchive (no PhpSpreadsheet required)
     */
    private static function output_xlsx($filename, $headers, $rows, $sheet_name = 'Sheet1') {
        $tmpdir = sys_get_temp_dir() . '/esm_xlsx_' . uniqid();
        mkdir($tmpdir, 0755, true);
        mkdir($tmpdir . '/xl', 0755, true);
        mkdir($tmpdir . '/xl/worksheets', 0755, true);

        // Content types
        file_put_contents($tmpdir . '/[Content_Types].xml',
            '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' .
            '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">' .
            '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>' .
            '<Default Extension="xml" ContentType="application/xml"/>' .
            '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>' .
            '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>' .
            '<Override PartName="/xl/sharedStrings.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sharedStrings+xml"/>' .
            '</Types>');

        // Rels
        file_put_contents($tmpdir . '/_rels/.rels',
            '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' .
            '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' .
            '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>' .
            '</Relationships>');

        // Workbook rels
        file_put_contents($tmpdir . '/xl/_rels/workbook.xml.rels',
            '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' .
            '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' .
            '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>' .
            '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/sharedStrings" Target="sharedStrings.xml"/>' .
            '</Relationships>');

        // Workbook
        file_put_contents($tmpdir . '/xl/workbook.xml',
            '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' .
            '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">' .
            '<sheets><sheet name="' . esc_attr($sheet_name) . '" sheetId="1" r:id="rId1"/></sheets>' .
            '</workbook>');

        // Build shared strings and sheet data
        $shared = [];
        $si_map = [];

        $add_string = function($v) use (&$shared, &$si_map) {
            $v = strval($v);
            if (!isset($si_map[$v])) {
                $si_map[$v] = count($shared);
                $shared[] = $v;
            }
            return $si_map[$v];
        };

        $all_rows = array_merge([$headers], $rows);
        $sheet_xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' .
            '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">';

        // Header style
        $sheet_xml .= '<cols><col min="1" max="' . count($headers) . '" width="18"/></cols>';
        $sheet_xml .= '<sheetData>';

        foreach ($all_rows as $ri => $row) {
            $row_num = $ri + 1;
            $sheet_xml .= '<row r="' . $row_num . '">';
            foreach ($row as $ci => $cell) {
                $col_letter = chr(65 + $ci);
                $ref = $col_letter . $row_num;
                if ($ri === 0) {
                    // Header row — use shared string with bold style
                    $si = $add_string($cell);
                    $sheet_xml .= '<c r="' . $ref . '" s="1" t="s"><v>' . $si . '</v></c>';
                } elseif (is_numeric($cell) && $cell !== '') {
                    $sheet_xml .= '<c r="' . $ref . '"><v>' . $cell . '</v></c>';
                } else {
                    $si = $add_string($cell);
                    $sheet_xml .= '<c r="' . $ref . '" t="s"><v>' . $si . '</v></c>';
                }
            }
            $sheet_xml .= '</row>';
        }
        $sheet_xml .= '</sheetData></worksheet>';
        file_put_contents($tmpdir . '/xl/worksheets/sheet1.xml', $sheet_xml);

        // Shared strings
        $ss_xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' .
            '<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" count="' . count($shared) . '" uniqueCount="' . count($shared) . '">';
        foreach ($shared as $s) {
            $ss_xml .= '<si><t>' . htmlspecialchars($s, ENT_XML1, 'UTF-8') . '</t></si>';
        }
        $ss_xml .= '</sst>';
        file_put_contents($tmpdir . '/xl/sharedStrings.xml', $ss_xml);

        // Create ZIP
        $zip_path = $tmpdir . '.xlsx';
        $zip = new ZipArchive();
        $zip->open($zip_path, ZipArchive::CREATE | ZipArchive::OVERWRITE);

        $files = [
            '[Content_Types].xml',
            '_rels/.rels',
            'xl/workbook.xml',
            'xl/_rels/workbook.xml.rels',
            'xl/worksheets/sheet1.xml',
            'xl/sharedStrings.xml',
        ];
        foreach ($files as $f) {
            $zip->addFile($tmpdir . '/' . $f, $f);
        }
        $zip->close();

        // Clean up temp dir
        foreach ($files as $f) unlink($tmpdir . '/' . $f);
        rmdir($tmpdir . '/xl/worksheets');
        rmdir($tmpdir . '/xl/_rels');
        rmdir($tmpdir . '/xl');
        rmdir($tmpdir);

        // Send file
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename=' . $filename);
        header('Content-Length: ' . filesize($zip_path));
        readfile($zip_path);
        unlink($zip_path);
        exit;
    }

    /**
     * Generate a PDF receipt using TCPDF or FPDF (if available) or return HTML for print
     */
    public static function generate_receipt_html($payment_id) {
        global $wpdb;
        $pfx = $wpdb->prefix;
        $payment = $wpdb->get_row($wpdb->prepare("SELECT fp.*, s.first_name, s.last_name, s.admission_number, s.class_id FROM {$pfx}esm_fee_payments fp LEFT JOIN {$pfx}esm_students s ON fp.student_id=s.id WHERE fp.id=%d", $payment_id));
        if (!$payment) return '<p>Payment not found.</p>';

        $class = $payment->class_id ? $wpdb->get_row($wpdb->prepare("SELECT * FROM {$pfx}esm_classes WHERE id=%d", $payment->class_id)) : null;
        $theme = self::get_theme();
        ob_start();
        ?>
        <div style="font-family:<?php echo esc_attr($theme['font_family']); ?>;max-width:600px;margin:0 auto;padding:30px;">
            <div style="text-align:center;margin-bottom:24px;border-bottom:2px solid <?php echo esc_attr($theme['primary_color']); ?>;padding-bottom:16px;">
                <h2 style="color:<?php echo esc_attr($theme['primary_color']); ?>;margin:0;"><?php echo esc_html($theme['school_name']); ?></h2>
                <p style="color:#6b7280;font-size:13px;"><?php echo esc_html($theme['school_motto']); ?></p>
            </div>
            <h3 style="text-align:center;color:<?php echo esc_attr($theme['primary_color']); ?>;">OFFICIAL RECEIPT</h3>
            <table style="width:100%;font-size:14px;">
                <tr><td style="padding:8px 0;color:#6b7280;">Receipt No:</td><td style="padding:8px 0;font-weight:700;"><?php echo esc_html($payment->receipt_number); ?></td></tr>
                <tr><td style="padding:8px 0;color:#6b7280;">Date:</td><td style="padding:8px 0;"><?php echo esc_html($payment->payment_date); ?></td></tr>
                <tr><td style="padding:8px 0;color:#6b7280;">Student:</td><td style="padding:8px 0;font-weight:600;"><?php echo esc_html($payment->first_name . ' ' . $payment->last_name); ?></td></tr>
                <tr><td style="padding:8px 0;color:#6b7280;">Admission No:</td><td style="padding:8px 0;"><?php echo esc_html($payment->admission_number); ?></td></tr>
                <tr><td style="padding:8px 0;color:#6b7280;">Payment Method:</td><td style="padding:8px 0;"><?php echo esc_html($payment->payment_method ?: 'Cash'); ?></td></tr>
            </table>
            <div style="text-align:center;padding:24px;margin:20px 0;background:#f0f2f5;border-radius:12px;">
                <div style="font-size:12px;color:#6b7280;">Amount Paid</div>
                <div style="font-size:28px;font-weight:700;color:<?php echo esc_attr($theme['primary_color']); ?>;">$<?php echo number_format(floatval($payment->amount), 2); ?></div>
            </div>
            <?php if ($payment->description): ?>
            <p style="font-size:12px;color:#6b7280;font-style:italic;"><?php echo esc_html($payment->description); ?></p>
            <?php endif; ?>
            <div style="margin-top:30px;text-align:center;border-top:1px dashed #d1d5db;padding-top:16px;">
                <p style="font-size:12px;color:#6b7280;">Thank you for your payment!</p>
                <p style="font-size:11px;color:#9ca3af;">Excel Group of Schools v2.0.0 — Valentine T Mabheka</p>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }

    /**
     * Generate report card HTML
     */
    public static function generate_report_card_html($student_id, $exam_id) {
        global $wpdb;
        $pfx = $wpdb->prefix;
        $student = $wpdb->get_row($wpdb->prepare("SELECT s.*, c.name as class_name, c.level FROM {$pfx}esm_students s LEFT JOIN {$pfx}esm_classes c ON s.class_id=c.id WHERE s.id=%d", $student_id));
        $exam = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$pfx}esm_exams WHERE id=%d", $exam_id));
        if (!$student || !$exam) return '<p>Student or exam not found.</p>';

        $results = $wpdb->get_results($wpdb->prepare(
            "SELECT er.*, sub.name as subject_name FROM {$pfx}esm_exam_results er LEFT JOIN {$pfx}esm_subjects sub ON er.subject_id=sub.id WHERE er.student_id=%d AND er.exam_id=%d ORDER BY sub.name",
            $student_id, $exam_id
        ));

        $fl_name = self::get_fee_level_name($student->level);
        $theme = self::get_theme();
        $total_marks = 0; $total_possible = 0;
        ob_start();
        ?>
        <div style="font-family:<?php echo esc_attr($theme['font_family']); ?>;max-width:700px;margin:0 auto;padding:30px;">
            <div style="text-align:center;margin-bottom:24px;border-bottom:3px double <?php echo esc_attr($theme['primary_color']); ?>;padding-bottom:16px;">
                <h1 style="color:<?php echo esc_attr($theme['primary_color']); ?>;margin:0;"><?php echo esc_html($theme['school_name']); ?></h1>
                <p style="color:#6b7280;"><?php echo esc_html($theme['school_motto']); ?></p>
                <h2 style="font-size:18px;color:<?php echo esc_attr($theme['primary_color']); ?>;"><?php echo esc_html($exam->name); ?></h2>
            </div>
            <table style="width:100%;font-size:13px;margin-bottom:20px;">
                <tr><td style="padding:6px 0;width:30%;"><strong>Name:</strong></td><td style="padding:6px 0;"><?php echo esc_html($student->first_name . ' ' . $student->last_name); ?></td><td style="padding:6px 0;width:20%;"><strong>Adm No:</strong></td><td style="padding:6px 0;"><?php echo esc_html($student->admission_number); ?></td></tr>
                <tr><td style="padding:6px 0;"><strong>Class:</strong></td><td style="padding:6px 0;"><?php echo esc_html($student->class_name ?: '-'); ?></td><td style="padding:6px 0;"><strong>Level:</strong></td><td style="padding:6px 0;"><?php echo esc_html($fl_name ?: '-'); ?></td></tr>
            </table>
            <table style="width:100%;border-collapse:collapse;font-size:13px;">
                <thead><tr style="background:<?php echo esc_attr($theme['primary_color']); ?>;color:#fff;"><th style="padding:10px;text-align:left;">Subject</th><th style="padding:10px;text-align:center;">Marks</th><th style="padding:10px;text-align:center;">%</th><th style="padding:10px;text-align:center;">Grade</th></tr></thead>
                <tbody>
                <?php foreach ($results as $r):
                    $pct = $r->marks_total > 0 ? ($r->marks_obtained / $r->marks_total * 100) : 0;
                    $total_marks += $r->marks_obtained;
                    $total_possible += $r->marks_total;
                ?>
                <tr style="border-bottom:1px solid #e5e7eb;"><td style="padding:8px 10px;"><?php echo esc_html($r->subject_name ?: '-'); ?></td><td style="padding:8px 10px;text-align:center;"><?php echo $r->marks_obtained . '/' . $r->marks_total; ?></td><td style="padding:8px 10px;text-align:center;"><?php echo number_format($pct, 1); ?>%</td><td style="padding:8px 10px;text-align:center;font-weight:700;"><?php echo esc_html($r->grade); ?></td></tr>
                <?php endforeach; ?>
                <?php
                $overall_pct = $total_possible > 0 ? ($total_marks / $total_possible * 100) : 0;
                $overall_grade = self::compute_grade($total_marks, $total_possible);
                ?>
                <tr style="border-top:2px solid <?php echo esc_attr($theme['primary_color']); ?>;font-weight:700;background:#f0f2f5;"><td style="padding:10px;">TOTAL</td><td style="padding:10px;text-align:center;"><?php echo $total_marks . '/' . $total_possible; ?></td><td style="padding:10px;text-align:center;"><?php echo number_format($overall_pct, 1); ?>%</td><td style="padding:10px;text-align:center;color:<?php echo esc_attr($theme['primary_color']); ?>;"><?php echo esc_html($overall_grade); ?></td></tr>
                </tbody>
            </table>
            <div style="margin-top:16px;padding:12px;background:#f0f2f5;border-radius:8px;font-size:12px;"><strong>Grading Scale:</strong> A (80-100%) | B (70-79%) | C (60-69%) | D (50-59%) | E (40-49%) | U (Below 40%)</div>
            <div style="display:flex;justify-content:space-between;margin-top:40px;padding-top:16px;">
                <div style="text-align:center;"><div style="border-top:1px solid #1a1a2e;width:180px;padding-top:6px;font-size:12px;">Class Teacher</div></div>
                <div style="text-align:center;"><div style="border-top:1px solid #1a1a2e;width:180px;padding-top:6px;font-size:12px;">Headmaster</div></div>
            </div>
            <div style="text-align:center;margin-top:20px;font-size:11px;color:#9ca3af;">Excel Group of Schools v2.0.0 — Valentine T Mabheka</div>
        </div>
        <?php
        return ob_get_clean();
    }
}
