<?php
/**
 * ESM Database - Creates and manages all custom tables
 * Author: Valentine T Mabheka | Version: 2.0.0
 */
if (!defined('ABSPATH')) exit;

class ESM_Database {

    private static $tables = [
        'esm_users', 'esm_academic_years', 'esm_terms', 'esm_classes',
        'esm_subjects', 'esm_students', 'esm_parents', 'esm_student_parent',
        'esm_staff', 'esm_staff_subjects', 'esm_attendance', 'esm_staff_attendance',
        'esm_exams', 'esm_exam_results', 'esm_fee_levels', 'esm_fee_structures',
        'esm_fee_payments', 'esm_library_books', 'esm_book_issues',
        'esm_transport_routes', 'esm_vehicles', 'esm_student_transport',
        'esm_hostels', 'esm_rooms', 'esm_room_allocations',
        'esm_timetable_slots', 'esm_notices', 'esm_messages',
        'esm_sync_log', 'esm_school_settings', 'esm_appearance_settings',
    ];

    public static function create_tables() {
        global $wpdb;
        $charset = $wpdb->get_charset_collate();
        $pfx = $wpdb->prefix;

        $sqls = [];

        // Academic Years
        $sqls[] = "CREATE TABLE IF NOT EXISTS {$pfx}esm_academic_years (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(50) NOT NULL,
            start_date DATE NOT NULL,
            end_date DATE NOT NULL,
            is_current TINYINT(1) DEFAULT 0,
            sync_id VARCHAR(36) DEFAULT (UUID()),
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        ) $charset;";

        // Terms
        $sqls[] = "CREATE TABLE IF NOT EXISTS {$pfx}esm_terms (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(50) NOT NULL,
            academic_year_id BIGINT UNSIGNED,
            start_date DATE NOT NULL,
            end_date DATE NOT NULL,
            is_current TINYINT(1) DEFAULT 0,
            sync_id VARCHAR(36) DEFAULT (UUID()),
            KEY idx_ay (academic_year_id)
        ) $charset;";

        // Classes
        $sqls[] = "CREATE TABLE IF NOT EXISTS {$pfx}esm_classes (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(50) NOT NULL,
            level VARCHAR(20),
            stream VARCHAR(10),
            teacher_id BIGINT UNSIGNED,
            capacity INT DEFAULT 40,
            academic_year_id BIGINT UNSIGNED,
            sync_id VARCHAR(36) DEFAULT (UUID())
        ) $charset;";

        // Subjects
        $sqls[] = "CREATE TABLE IF NOT EXISTS {$pfx}esm_subjects (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(100) NOT NULL,
            code VARCHAR(20) UNIQUE,
            description TEXT,
            is_compulsory TINYINT(1) DEFAULT 1
        ) $charset;";

        // Students
        $sqls[] = "CREATE TABLE IF NOT EXISTS {$pfx}esm_students (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            admission_number VARCHAR(20) NOT NULL UNIQUE,
            first_name VARCHAR(50) NOT NULL,
            last_name VARCHAR(50) NOT NULL,
            other_names VARCHAR(50),
            date_of_birth DATE,
            gender VARCHAR(10),
            national_id VARCHAR(20),
            photo VARCHAR(200),
            class_id BIGINT UNSIGNED,
            admission_date DATE,
            previous_school VARCHAR(200),
            medical_info TEXT,
            address VARCHAR(300),
            city VARCHAR(100),
            province VARCHAR(100),
            country VARCHAR(100) DEFAULT 'Zimbabwe',
            phone VARCHAR(20),
            email VARCHAR(100),
            fee_classification VARCHAR(30) DEFAULT 'Regular',
            scholarship_type VARCHAR(20) DEFAULT 'None',
            scholarship_percentage FLOAT DEFAULT 0,
            scholarship_sponsor VARCHAR(200),
            scholarship_staff_id BIGINT UNSIGNED,
            scholarship_notes TEXT,
            status VARCHAR(20) DEFAULT 'Active',
            user_id BIGINT UNSIGNED,
            sync_id VARCHAR(36) DEFAULT (UUID()),
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            KEY idx_class (class_id),
            KEY idx_status (status)
        ) $charset;";

        // Parents
        $sqls[] = "CREATE TABLE IF NOT EXISTS {$pfx}esm_parents (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            first_name VARCHAR(50) NOT NULL,
            last_name VARCHAR(50) NOT NULL,
            relationship VARCHAR(20),
            phone VARCHAR(20),
            email VARCHAR(100),
            address VARCHAR(300),
            occupation VARCHAR(100),
            national_id VARCHAR(20),
            user_id BIGINT UNSIGNED,
            sync_id VARCHAR(36) DEFAULT (UUID()),
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        ) $charset;";

        // Student-Parent junction
        $sqls[] = "CREATE TABLE IF NOT EXISTS {$pfx}esm_student_parent (
            student_id BIGINT UNSIGNED,
            parent_id BIGINT UNSIGNED,
            PRIMARY KEY (student_id, parent_id)
        ) $charset;";

        // Staff
        $sqls[] = "CREATE TABLE IF NOT EXISTS {$pfx}esm_staff (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            employee_number VARCHAR(20) NOT NULL UNIQUE,
            first_name VARCHAR(50) NOT NULL,
            last_name VARCHAR(50) NOT NULL,
            other_names VARCHAR(50),
            date_of_birth DATE,
            gender VARCHAR(10),
            national_id VARCHAR(20),
            photo VARCHAR(200),
            qualification VARCHAR(200),
            specialization VARCHAR(200),
            department VARCHAR(100),
            position VARCHAR(100),
            employment_date DATE,
            salary FLOAT,
            phone VARCHAR(20),
            email VARCHAR(100),
            address VARCHAR(300),
            status VARCHAR(20) DEFAULT 'Active',
            user_id BIGINT UNSIGNED,
            sync_id VARCHAR(36) DEFAULT (UUID()),
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) $charset;";

        // Staff-Subject assignments
        $sqls[] = "CREATE TABLE IF NOT EXISTS {$pfx}esm_staff_subjects (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            staff_id BIGINT UNSIGNED,
            subject_id BIGINT UNSIGNED,
            class_id BIGINT UNSIGNED,
            academic_year_id BIGINT UNSIGNED
        ) $charset;";

        // Attendance
        $sqls[] = "CREATE TABLE IF NOT EXISTS {$pfx}esm_attendance (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            student_id BIGINT UNSIGNED,
            date DATE NOT NULL,
            status VARCHAR(20) NOT NULL,
            remarks VARCHAR(200),
            marked_by BIGINT UNSIGNED,
            sync_id VARCHAR(36) DEFAULT (UUID()),
            KEY idx_student_date (student_id, date)
        ) $charset;";

        // Staff Attendance
        $sqls[] = "CREATE TABLE IF NOT EXISTS {$pfx}esm_staff_attendance (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            staff_id BIGINT UNSIGNED,
            date DATE NOT NULL,
            status VARCHAR(20) NOT NULL,
            time_in TIME,
            time_out TIME,
            remarks VARCHAR(200),
            sync_id VARCHAR(36) DEFAULT (UUID())
        ) $charset;";

        // Exams
        $sqls[] = "CREATE TABLE IF NOT EXISTS {$pfx}esm_exams (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(100) NOT NULL,
            term_id BIGINT UNSIGNED,
            exam_type VARCHAR(50),
            start_date DATE,
            end_date DATE,
            academic_year_id BIGINT UNSIGNED,
            sync_id VARCHAR(36) DEFAULT (UUID())
        ) $charset;";

        // Exam Results
        $sqls[] = "CREATE TABLE IF NOT EXISTS {$pfx}esm_exam_results (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            student_id BIGINT UNSIGNED,
            exam_id BIGINT UNSIGNED,
            subject_id BIGINT UNSIGNED,
            marks_obtained FLOAT,
            marks_total FLOAT DEFAULT 100,
            grade VARCHAR(5),
            remarks VARCHAR(200),
            sync_id VARCHAR(36) DEFAULT (UUID())
        ) $charset;";

        // Fee Levels
        $sqls[] = "CREATE TABLE IF NOT EXISTS {$pfx}esm_fee_levels (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(50) NOT NULL,
            code VARCHAR(20) NOT NULL UNIQUE,
            description TEXT,
            tuition FLOAT DEFAULT 0,
            boarding FLOAT DEFAULT 0,
            transport FLOAT DEFAULT 0,
            lunch FLOAT DEFAULT 0,
            library_fee FLOAT DEFAULT 0,
            technology FLOAT DEFAULT 0,
            sports FLOAT DEFAULT 0,
            other_fee FLOAT DEFAULT 0,
            total FLOAT DEFAULT 0,
            sync_id VARCHAR(36) DEFAULT (UUID())
        ) $charset;";

        // Fee Structures
        $sqls[] = "CREATE TABLE IF NOT EXISTS {$pfx}esm_fee_structures (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(100) NOT NULL,
            class_id BIGINT UNSIGNED,
            level_id BIGINT UNSIGNED,
            academic_year_id BIGINT UNSIGNED,
            term_id BIGINT UNSIGNED,
            tuition FLOAT DEFAULT 0,
            boarding FLOAT DEFAULT 0,
            transport FLOAT DEFAULT 0,
            lunch FLOAT DEFAULT 0,
            library_fee FLOAT DEFAULT 0,
            technology FLOAT DEFAULT 0,
            sports FLOAT DEFAULT 0,
            other_fee FLOAT DEFAULT 0,
            total FLOAT DEFAULT 0,
            sync_id VARCHAR(36) DEFAULT (UUID())
        ) $charset;";

        // Fee Payments
        $sqls[] = "CREATE TABLE IF NOT EXISTS {$pfx}esm_fee_payments (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            student_id BIGINT UNSIGNED NOT NULL,
            receipt_number VARCHAR(20) NOT NULL UNIQUE,
            amount FLOAT NOT NULL,
            payment_date DATE,
            payment_method VARCHAR(30),
            term_id BIGINT UNSIGNED,
            academic_year_id BIGINT UNSIGNED,
            description VARCHAR(200),
            received_by BIGINT UNSIGNED,
            sync_id VARCHAR(36) DEFAULT (UUID()),
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        ) $charset;";

        // Library Books
        $sqls[] = "CREATE TABLE IF NOT EXISTS {$pfx}esm_library_books (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            isbn VARCHAR(20),
            title VARCHAR(200) NOT NULL,
            author VARCHAR(200),
            publisher VARCHAR(200),
            category VARCHAR(100),
            edition VARCHAR(50),
            total_copies INT DEFAULT 1,
            available_copies INT DEFAULT 1,
            shelf_location VARCHAR(50),
            date_added DATE,
            sync_id VARCHAR(36) DEFAULT (UUID())
        ) $charset;";

        // Book Issues
        $sqls[] = "CREATE TABLE IF NOT EXISTS {$pfx}esm_book_issues (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            book_id BIGINT UNSIGNED,
            student_id BIGINT UNSIGNED,
            staff_id BIGINT UNSIGNED,
            issue_date DATE,
            due_date DATE,
            return_date DATE,
            fine FLOAT DEFAULT 0,
            status VARCHAR(20) DEFAULT 'Issued',
            sync_id VARCHAR(36) DEFAULT (UUID())
        ) $charset;";

        // Transport Routes
        $sqls[] = "CREATE TABLE IF NOT EXISTS {$pfx}esm_transport_routes (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(100) NOT NULL,
            description TEXT,
            pickup_points TEXT,
            fee FLOAT DEFAULT 0,
            vehicle_id BIGINT UNSIGNED,
            driver_id BIGINT UNSIGNED,
            sync_id VARCHAR(36) DEFAULT (UUID())
        ) $charset;";

        // Vehicles
        $sqls[] = "CREATE TABLE IF NOT EXISTS {$pfx}esm_vehicles (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            registration_number VARCHAR(20) NOT NULL UNIQUE,
            make VARCHAR(50),
            model VARCHAR(50),
            capacity INT,
            year INT,
            insurance_expiry DATE,
            last_service DATE,
            status VARCHAR(20) DEFAULT 'Active',
            sync_id VARCHAR(36) DEFAULT (UUID())
        ) $charset;";

        // Student Transport
        $sqls[] = "CREATE TABLE IF NOT EXISTS {$pfx}esm_student_transport (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            student_id BIGINT UNSIGNED,
            route_id BIGINT UNSIGNED,
            pickup_point VARCHAR(100),
            academic_year_id BIGINT UNSIGNED,
            sync_id VARCHAR(36) DEFAULT (UUID())
        ) $charset;";

        // Hostels
        $sqls[] = "CREATE TABLE IF NOT EXISTS {$pfx}esm_hostels (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(100) NOT NULL,
            gender VARCHAR(10),
            capacity INT,
            warden_id BIGINT UNSIGNED,
            sync_id VARCHAR(36) DEFAULT (UUID())
        ) $charset;";

        // Rooms
        $sqls[] = "CREATE TABLE IF NOT EXISTS {$pfx}esm_rooms (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            hostel_id BIGINT UNSIGNED,
            room_number VARCHAR(20) NOT NULL,
            capacity INT DEFAULT 4,
            current_occupancy INT DEFAULT 0,
            KEY idx_hostel (hostel_id)
        ) $charset;";

        // Room Allocations
        $sqls[] = "CREATE TABLE IF NOT EXISTS {$pfx}esm_room_allocations (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            student_id BIGINT UNSIGNED,
            room_id BIGINT UNSIGNED,
            date_allocated DATE,
            date_vacated DATE,
            status VARCHAR(20) DEFAULT 'Active',
            sync_id VARCHAR(36) DEFAULT (UUID())
        ) $charset;";

        // Timetable Slots
        $sqls[] = "CREATE TABLE IF NOT EXISTS {$pfx}esm_timetable_slots (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            class_id BIGINT UNSIGNED,
            day_of_week VARCHAR(10) NOT NULL,
            period INT NOT NULL,
            start_time TIME NOT NULL,
            end_time TIME NOT NULL,
            subject_id BIGINT UNSIGNED,
            staff_id BIGINT UNSIGNED,
            room VARCHAR(50),
            sync_id VARCHAR(36) DEFAULT (UUID())
        ) $charset;";

        // Notices
        $sqls[] = "CREATE TABLE IF NOT EXISTS {$pfx}esm_notices (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            title VARCHAR(200) NOT NULL,
            content TEXT NOT NULL,
            category VARCHAR(50),
            target_audience VARCHAR(50),
            posted_by BIGINT UNSIGNED,
            date_posted DATETIME DEFAULT CURRENT_TIMESTAMP,
            expiry_date DATETIME,
            is_active TINYINT(1) DEFAULT 1,
            sync_id VARCHAR(36) DEFAULT (UUID())
        ) $charset;";

        // Messages
        $sqls[] = "CREATE TABLE IF NOT EXISTS {$pfx}esm_messages (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            sender_id BIGINT UNSIGNED,
            recipient_id BIGINT UNSIGNED,
            subject VARCHAR(200),
            body TEXT,
            date_sent DATETIME DEFAULT CURRENT_TIMESTAMP,
            is_read TINYINT(1) DEFAULT 0,
            sync_id VARCHAR(36) DEFAULT (UUID())
        ) $charset;";

        // Sync Log
        $sqls[] = "CREATE TABLE IF NOT EXISTS {$pfx}esm_sync_log (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            entity_type VARCHAR(50) NOT NULL,
            entity_id BIGINT UNSIGNED,
            action VARCHAR(20) NOT NULL,
            sync_status VARCHAR(20) DEFAULT 'pending',
            sync_timestamp DATETIME,
            data_snapshot LONGTEXT,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            KEY idx_status (sync_status)
        ) $charset;";

        // School Settings
        $sqls[] = "CREATE TABLE IF NOT EXISTS {$pfx}esm_school_settings (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            setting_key VARCHAR(100) NOT NULL UNIQUE,
            setting_value TEXT,
            description VARCHAR(200)
        ) $charset;";

        // Appearance Settings
        $sqls[] = "CREATE TABLE IF NOT EXISTS {$pfx}esm_appearance_settings (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            setting_key VARCHAR(100) NOT NULL UNIQUE,
            setting_value TEXT,
            description VARCHAR(200)
        ) $charset;";

        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        foreach ($sqls as $sql) {
            dbDelta($sql);
        }

        update_option('esm_db_version', ESM_DB_VERSION);
    }

    public static function seed_defaults() {
        global $wpdb;
        $pfx = $wpdb->prefix;

        // Academic Year
        if (!$wpdb->get_var("SELECT COUNT(*) FROM {$pfx}esm_academic_years")) {
            $wpdb->insert("{$pfx}esm_academic_years", [
                'name' => '2026', 'start_date' => '2026-01-01',
                'end_date' => '2026-12-31', 'is_current' => 1,
            ]);
            $ay_id = $wpdb->insert_id;
            $terms = [
                ['Term 1', '2026-01-12', '2026-04-02', 0],
                ['Term 2', '2026-05-04', '2026-08-07', 1],
                ['Term 3', '2026-09-07', '2026-12-04', 0],
            ];
            foreach ($terms as $t) {
                $wpdb->insert("{$pfx}esm_terms", [
                    'name' => $t[0], 'academic_year_id' => $ay_id,
                    'start_date' => $t[1], 'end_date' => $t[2], 'is_current' => $t[3],
                ]);
            }
        }

        // Primary subjects
        if (!$wpdb->get_var("SELECT COUNT(*) FROM {$pfx}esm_subjects")) {
            $subjects = [
                ['Shona', 'SHO', 1], ['English', 'ENG', 1], ['Maths', 'MTH', 1],
                ['Science & Technology', 'SCI', 1], ['Social Science', 'SOC', 1], ['PE & Arts', 'PEA', 1],
                ['Mathematics', 'MATH', 1], ['English Language', 'ELAN', 1],
                ['History', 'HIST', 1], ['Geography', 'GEO', 1],
                ['Religious Studies', 'RS', 1], ['Physical Education', 'PE', 1],
                ['Art', 'ART', 0], ['Music', 'MUS', 0], ['Computer Studies', 'CS', 0],
                ['Agriculture', 'AGR', 0], ['Commerce', 'COM', 0], ['French', 'FRE', 0],
                ['Biology', 'BIO', 1], ['Chemistry', 'CHEM', 1], ['Physics', 'PHY', 1],
                ['Combined Science', 'CSC', 1], ['Business Studies', 'BUST', 0],
                ['Economics', 'ECO', 0], ['Literature in English', 'LIT', 0],
            ];
            foreach ($subjects as $s) {
                $wpdb->insert("{$pfx}esm_subjects", ['name' => $s[0], 'code' => $s[1], 'is_compulsory' => $s[2]]);
            }
        }

        // Fee Levels
        if (!$wpdb->get_var("SELECT COUNT(*) FROM {$pfx}esm_fee_levels")) {
            $levels = [
                ['ECD', 'ECD', 'Early Childhood Development (ECD A & B)', 150, 0, 50, 30, 0, 10, 10, 0],
                ['Junior', 'JNR', 'Junior School (Grade 1 to Grade 7)', 250, 0, 60, 40, 0, 15, 15, 0],
                ['O Level', 'OLV', 'O Level (Form 1 to Form 4)', 350, 100, 70, 50, 20, 20, 20, 10],
                ['A Level', 'ALV', 'A Level (Form 5 to Form 6)', 450, 120, 80, 60, 25, 25, 25, 15],
            ];
            foreach ($levels as $l) {
                $total = $l[3]+$l[4]+$l[5]+$l[6]+$l[7]+$l[8]+$l[9]+$l[10];
                $wpdb->insert("{$pfx}esm_fee_levels", [
                    'name' => $l[0], 'code' => $l[1], 'description' => $l[2],
                    'tuition' => $l[3], 'boarding' => $l[4], 'transport' => $l[5],
                    'lunch' => $l[6], 'library_fee' => $l[7], 'technology' => $l[8],
                    'sports' => $l[9], 'other_fee' => $l[10], 'total' => $total,
                ]);
            }
        }

        // Appearance defaults
        if (!$wpdb->get_var("SELECT COUNT(*) FROM {$pfx}esm_appearance_settings")) {
            $defaults = [
                'school_name' => 'Excel Group of Schools',
                'school_motto' => 'Excellence in Education',
                'primary_color' => '#1a5632',
                'primary_dark' => '#0e3a20',
                'primary_light' => '#2d8a54',
                'secondary_color' => '#c8a951',
                'secondary_light' => '#e8d48b',
                'accent_color' => '#e85d26',
                'bg_color' => '#f0f2f5',
                'card_color' => '#ffffff',
                'text_color' => '#1a1a2e',
                'font_family' => 'Segoe UI, Tahoma, Geneva, Verdana, sans-serif',
                'sidebar_style' => 'gradient',
                'logo_url' => '',
            ];
            foreach ($defaults as $k => $v) {
                $wpdb->insert("{$pfx}esm_appearance_settings", ['setting_key' => $k, 'setting_value' => $v]);
            }
        }
    }
}
