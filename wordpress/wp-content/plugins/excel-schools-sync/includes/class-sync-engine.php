<?php
/**
 * ESS Sync Engine - Core bidirectional sync logic
 * Author: Valentine T Mabheka | Version: 2.0.0
 *
 * Sync Flow:
 *   1. PUSH: WordPress pending sync_log → Flask /api/sync (batch)
 *   2. PULL: Flask /api/sync/pending → WordPress database (apply changes)
 *   3. CONFIRM: Mark pulled items as synced on Flask side
 *   4. RESOLVE: Handle conflicts based on strategy (newest_wins, wp_wins, flask_wins)
 */
if (!defined('ABSPATH')) exit;

class ESS_Sync_Engine {

    private static $entity_tables = [
        'Student' => 'esm_students',
        'Staff' => 'esm_staff',
        'FeePayment' => 'esm_fee_payments',
        'Attendance' => 'esm_attendance',
        'ExamResult' => 'esm_exam_results',
        'Notice' => 'esm_notices',
        'FeeStructure' => 'esm_fee_structures',
        'FeeLevel' => 'esm_fee_levels',
        'Class' => 'esm_classes',
        'Subject' => 'esm_subjects',
        'AcademicYear' => 'esm_academic_years',
        'Term' => 'esm_terms',
    ];

    /**
     * Run a full sync cycle: push then pull
     */
    public static function run_sync() {
        $push_result = self::push_all_pending();
        $pull_result = self::pull_from_flask();
        update_option('ess_last_sync_time', current_time('mysql'));
        update_option('ess_last_sync_status', 'success');
        return [
            'push' => $push_result,
            'pull' => $pull_result,
            'timestamp' => current_time('mysql'),
        ];
    }

    /**
     * Push all pending changes from WordPress to Flask
     */
    public static function push_all_pending() {
        global $wpdb;
        $pfx = $wpdb->prefix;
        $endpoint = get_option('ess_flask_endpoint', '');
        $api_key = get_option('ess_sync_api_key', '');

        if (!$endpoint) return ['error' => 'Flask endpoint not configured'];

        $pending = $wpdb->get_results("SELECT * FROM {$pfx}esm_sync_log WHERE sync_status='pending' ORDER BY created_at ASC LIMIT 500");
        if (empty($pending)) return ['pushed' => 0, 'message' => 'No pending changes'];

        $success = 0;
        $failed = 0;
        $synced_ids = [];

        foreach ($pending as $log) {
            // Enrich the data snapshot with current record data if CREATE/UPDATE
            $data = json_decode($log->data_snapshot, true);
            if (($log->action === 'CREATE' || $log->action === 'UPDATE') && isset(self::$entity_tables[$log->entity_type])) {
                $table = $pfx . self::$entity_tables[$log->entity_type];
                $record = $wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE id=%d", $log->entity_id), ARRAY_A);
                if ($record) {
                    $data = $record;
                    // Add sync_id for upsert matching
                    if (!empty($record['sync_id'])) $data['sync_id'] = $record['sync_id'];
                }
            }

            $payload = [
                'entity_type' => $log->entity_type,
                'entity_id' => $log->entity_id,
                'action' => $log->action,
                'data' => $data,
                'api_key' => $api_key,
                'source' => 'wordpress',
                'timestamp' => current_time('mysql'),
            ];

            $response = wp_remote_post(rtrim($endpoint, '/') . '/api/sync', [
                'timeout' => 15,
                'headers' => ['Content-Type' => 'application/json', 'X-ESM-API-Key' => $api_key],
                'body' => wp_json_encode($payload),
            ]);

            if (is_wp_error($response)) {
                $failed++;
                $wpdb->update("{$pfx}esm_sync_log", ['sync_status' => 'failed', 'sync_timestamp' => current_time('mysql')], ['id' => $log->id]);
            } else {
                $code = wp_remote_retrieve_response_code($response);
                if ($code >= 200 && $code < 300) {
                    $success++;
                    $synced_ids[] = $log->id;
                    $wpdb->update("{$pfx}esm_sync_log", ['sync_status' => 'synced', 'sync_timestamp' => current_time('mysql')], ['id' => $log->id]);
                } else {
                    $failed++;
                    $wpdb->update("{$pfx}esm_sync_log", ['sync_status' => 'failed', 'sync_timestamp' => current_time('mysql')], ['id' => $log->id]);
                }
            }
        }

        return ['pushed' => $success, 'failed' => $failed, 'total' => count($pending)];
    }

    /**
     * Pull pending changes from Flask and apply to WordPress
     * Implements timestamp-based conflict resolution
     */
    public static function pull_from_flask() {
        global $wpdb;
        $pfx = $wpdb->prefix;
        $endpoint = get_option('ess_flask_endpoint', '');
        $api_key = get_option('ess_sync_api_key', '');
        $conflict_strategy = get_option('ess_conflict_strategy', 'newest_wins');

        if (!$endpoint) return ['error' => 'Flask endpoint not configured'];

        // Get pending changes from Flask
        $response = wp_remote_get(rtrim($endpoint, '/') . '/api/sync/pending', [
            'timeout' => 30,
            'headers' => ['X-ESM-API-Key' => $api_key],
        ]);

        if (is_wp_error($response)) {
            update_option('ess_last_sync_status', 'connection_failed');
            return ['error' => $response->get_error_message()];
        }

        $body = json_decode(wp_remote_retrieve_body($response), true);
        $items = $body['pending'] ?? [];
        if (empty($items)) return ['pulled' => 0, 'message' => 'No pending changes from Flask'];

        $applied = 0;
        $conflicts = 0;
        $skipped = 0;
        $synced_flask_ids = [];

        foreach ($items as $item) {
            $entity_type = $item['entity_type'];
            $action = $item['action'];
            $data = $item['data'] ?? [];
            $incoming_timestamp = $item['created_at'] ?? '';

            if (!isset(self::$entity_tables[$entity_type])) continue;
            $table = $pfx . self::$entity_tables[$entity_type];

            if ($action === 'CREATE') {
                $sync_id = $data['sync_id'] ?? '';
                if ($sync_id) {
                    $exists = $wpdb->get_var($wpdb->prepare("SELECT id FROM $table WHERE sync_id=%s", $sync_id));
                    if ($exists) {
                        // Conflict: record already exists — resolve by timestamp
                        $conflicts++;
                        if ($conflict_strategy === 'newest_wins') {
                            $should_update = self::should_update_record($table, $exists, $incoming_timestamp);
                            if ($should_update) {
                                self::upsert_record($table, $data, $sync_id, $exists);
                                $applied++;
                            } else {
                                $skipped++;
                            }
                        } elseif ($conflict_strategy === 'flask_wins') {
                            self::upsert_record($table, $data, $sync_id, $exists);
                            $applied++;
                        } elseif ($conflict_strategy === 'wp_wins') {
                            $skipped++;
                        }
                    } else {
                        self::insert_record($table, $data);
                        $applied++;
                    }
                } else {
                    self::insert_record($table, $data);
                    $applied++;
                }
                $synced_flask_ids[] = $item['id'];
            } elseif ($action === 'UPDATE') {
                $sync_id = $data['sync_id'] ?? '';
                if ($sync_id) {
                    $exists = $wpdb->get_var($wpdb->prepare("SELECT id FROM $table WHERE sync_id=%s", $sync_id));
                    if ($exists) {
                        // Check timestamps before updating
                        $should_update = true;
                        if ($conflict_strategy === 'newest_wins' && $incoming_timestamp) {
                            $should_update = self::should_update_record($table, $exists, $incoming_timestamp);
                        }
                        if ($should_update || $conflict_strategy === 'flask_wins') {
                            self::update_record($table, $data, $exists);
                            $applied++;
                        } else {
                            $skipped++;
                        }
                    } else {
                        self::insert_record($table, $data);
                        $applied++;
                    }
                }
                $synced_flask_ids[] = $item['id'];
            } elseif ($action === 'DELETE') {
                $entity_id = $item['entity_id'] ?? 0;
                if ($entity_id && in_array($entity_type, ['Student', 'Staff'])) {
                    $wpdb->update($table, ['status' => 'Inactive', 'updated_at' => current_time('mysql')], ['id' => $entity_id]);
                } elseif ($entity_id) {
                    $wpdb->delete($table, ['id' => $entity_id]);
                }
                $applied++;
                $synced_flask_ids[] = $item['id'];
            }
        }

        // Confirm synced items on Flask side
        if (!empty($synced_flask_ids)) {
            wp_remote_post(rtrim($endpoint, '/') . '/api/sync/mark-synced', [
                'timeout' => 15,
                'headers' => ['Content-Type' => 'application/json', 'X-ESM-API-Key' => $api_key],
                'body' => wp_json_encode(['ids' => $synced_flask_ids]),
            ]);
        }

        return ['pulled' => $applied, 'conflicts' => $conflicts, 'skipped' => $skipped, 'total' => count($items)];
    }

    /**
     * Full export — dump all data for initial Flask setup
     */
    public static function full_export() {
        global $wpdb;
        $pfx = $wpdb->prefix;
        $entities = [
            'academic_years', 'terms', 'classes', 'subjects', 'fee_levels',
            'students', 'staff', 'fee_structures', 'fee_payments',
            'attendance', 'exam_results', 'notices',
        ];
        $export = ['version' => ESS_VERSION, 'author' => 'Valentine T Mabheka', 'exported_at' => current_time('mysql')];
        foreach ($entities as $entity) {
            $table = $pfx . 'esm_' . $entity;
            $rows = $wpdb->get_results("SELECT * FROM $table", ARRAY_A);
            $export['data'][$entity] = $rows ?: [];
        }
        return $export;
    }

    /**
     * Full import — bulk load data from Flask into WordPress
     */
    public static function full_import($entities = []) {
        global $wpdb;
        $pfx = $wpdb->prefix;
        $endpoint = get_option('ess_flask_endpoint', '');
        $api_key = get_option('ess_sync_api_key', '');

        if (!$endpoint) return ['error' => 'Flask endpoint not configured'];

        $results = [];
        foreach ($entities as $entity) {
            $response = wp_remote_get(rtrim($endpoint, '/') . '/api/export/' . $entity, [
                'timeout' => 60,
                'headers' => ['X-ESM-API-Key' => $api_key],
            ]);
            if (is_wp_error($response)) {
                $results[$entity] = ['error' => $response->get_error_message()];
                continue;
            }
            $body = json_decode(wp_remote_retrieve_body($response), true);
            $records = $body['data'] ?? [];
            $table = $pfx . 'esm_' . $entity;
            $imported = 0;
            foreach ($records as $rec) {
                $sanitized = [];
                foreach ($rec as $k => $v) {
                    // Map Flask column names to WP column names
                    $mapped = self::map_column($k, $entity);
                    $sanitized[$mapped] = is_string($v) ? sanitize_text_field($v) : $v;
                }
                // Use INSERT ... ON DUPLICATE KEY UPDATE via upsert
                if (isset($sanitized['sync_id']) && $sanitized['sync_id']) {
                    $exists = $wpdb->get_var($wpdb->prepare("SELECT id FROM $table WHERE sync_id=%s", $sanitized['sync_id']));
                    if ($exists) {
                        unset($sanitized['id']);
                        $wpdb->update($table, $sanitized, ['id' => $exists]);
                    } else {
                        unset($sanitized['id']);
                        $wpdb->insert($table, $sanitized);
                    }
                } else {
                    unset($sanitized['id']);
                    $wpdb->insert($table, $sanitized);
                }
                $imported++;
            }
            $results[$entity] = ['imported' => $imported];
        }
        return $results;
    }

    /**
     * Test connection to Flask server
     */
    public static function test_connection($endpoint, $api_key) {
        $response = wp_remote_get(rtrim($endpoint, '/') . '/api/stats', [
            'timeout' => 10,
            'headers' => ['X-ESM-API-Key' => $api_key],
        ]);
        if (is_wp_error($response)) {
            return ['success' => false, 'error' => $response->get_error_message()];
        }
        $code = wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);
        if ($code >= 200 && $code < 300 && $body) {
            return [
                'success' => true,
                'status_code' => $code,
                'flask_version' => $body['version'] ?? 'unknown',
                'flask_students' => $body['total_students'] ?? 0,
                'flask_staff' => $body['total_staff'] ?? 0,
                'flask_pending_sync' => $body['pending_sync'] ?? 0,
            ];
        }
        return ['success' => false, 'status_code' => $code, 'error' => 'Connection failed'];
    }

    // ─── Private helpers ───────────────────────────────────────────────

    private static function insert_record($table, $data) {
        global $wpdb;
        $sanitized = [];
        foreach ($data as $k => $v) {
            $sanitized[sanitize_key($k)] = is_string($v) ? sanitize_text_field($v) : $v;
        }
        unset($sanitized['id']);
        if (!isset($sanitized['created_at'])) $sanitized['created_at'] = current_time('mysql');
        if (!isset($sanitized['updated_at'])) $sanitized['updated_at'] = current_time('mysql');
        $wpdb->insert($table, $sanitized);
    }

    private static function update_record($table, $data, $id) {
        global $wpdb;
        $sanitized = [];
        foreach ($data as $k => $v) {
            $sanitized[sanitize_key($k)] = is_string($v) ? sanitize_text_field($v) : $v;
        }
        unset($sanitized['id']);
        $sanitized['updated_at'] = current_time('mysql');
        $wpdb->update($table, $sanitized, ['id' => $id]);
    }

    private static function upsert_record($table, $data, $sync_id, $existing_id) {
        self::update_record($table, $data, $existing_id);
    }

    /**
     * Timestamp-based conflict resolution: compare incoming timestamp with existing record's updated_at
     * Handles timezone differences by normalizing both timestamps to UTC before comparison.
     * WordPress stores local time (via current_time('mysql')), Flask stores UTC.
     * 
     * Returns true if incoming data is newer and should overwrite existing
     */
    private static function should_update_record($table, $existing_id, $incoming_timestamp) {
        global $wpdb;
        if (empty($incoming_timestamp)) return true; // If no timestamp, allow update

        $existing_updated = $wpdb->get_var($wpdb->prepare("SELECT updated_at FROM $table WHERE id=%d", $existing_id));
        if (empty($existing_updated)) return true; // No existing timestamp, allow update

        // Normalize both timestamps to UTC for comparison
        $existing_dt = self::normalize_to_utc($existing_updated);
        $incoming_dt = self::normalize_to_utc($incoming_timestamp);

        if ($existing_dt === false || $incoming_dt === false) return true; // Parse failure, allow update

        return $incoming_dt > $existing_dt; // Only update if incoming is strictly newer
    }

    /**
     * Normalize a timestamp string to a Unix timestamp in UTC.
     * Handles: UTC ('2026-01-15 10:30:00'), offset notation ('2026-01-15 10:30:00+02:00'),
     * and WordPress local time (assumes site timezone if no offset indicator).
     */
    private static function normalize_to_utc($timestamp_str) {
        if (empty($timestamp_str)) return false;

        // Try DateTime with timezone detection
        try {
            // If timestamp has timezone offset (e.g., +02:00), DateTime will handle it
            if (preg_match('/[+-]\d{2}:\d{2}$/', $timestamp_str) || substr($timestamp_str, -1) === 'Z') {
                $dt = new DateTime($timestamp_str);
                $dt->setTimezone(new DateTimeZone('UTC'));
                return $dt->getTimestamp();
            }

            // No timezone indicator — assume WordPress local time
            $tz_string = get_option('timezone_string', 'UTC');
            $tz_offset = get_option('gmt_offset', 0);

            if ($tz_string) {
                $dt = new DateTime($timestamp_str, new DateTimeZone($tz_string));
            } else {
                // Use numeric offset
                $dt = new DateTime($timestamp_str, new DateTimeZone('UTC'));
                if ($tz_offset != 0) {
                    $dt->modify(($tz_offset > 0 ? '-' : '+') . abs($tz_offset) . ' hours');
                }
            }

            $dt->setTimezone(new DateTimeZone('UTC'));
            return $dt->getTimestamp();
        } catch (Exception $e) {
            // Fallback to strtotime
            return strtotime($timestamp_str);
        }
    }

    /**
     * Map Flask column names to WordPress column names where they differ
     */
    private static function map_column($col, $entity) {
        $map = [
            'library' => 'library_fee',
            'other' => 'other_fee',
        ];
        return $map[$col] ?? $col;
    }
}
