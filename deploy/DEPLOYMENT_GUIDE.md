# Excel Group of Schools — WordPress Deployment & Sync Guide
**Version:** 2.0.0 | **Author:** Valentine T Mabheka

---

## Architecture Overview

```
┌─────────────────────────────────────────────────────────────┐
│                    SCHOOL NETWORK                           │
│                                                             │
│  ┌──────────────────┐       ┌──────────────────────────┐   │
│  │  FLASK OFFLINE   │◄─────►│  WORDPRESS ONLINE        │   │
│  │  (Port 5000)     │ SYNC │  (Port 8080)             │   │
│  │  SQLite DB       │      │  MySQL DB                │   │
│  │  Local Network   │      │  Internet-facing         │   │
│  └──────────────────┘       └──────────────────────────┘   │
│         │                            │                      │
│         │    ┌─────────────────┐     │                      │
│         │    │  Auto Sync      │     │                      │
│         └───►│  Plugin         │◄────┘                      │
│              │  (5 min cycle)  │                            │
│              └─────────────────┘                            │
└─────────────────────────────────────────────────────────────┘
```

## Quick Start (Docker)

### 1. Clone and Configure
```bash
cd excel_school_mgmt
cp deploy/.env.example deploy/.env
# Edit .env with your passwords
```

### 2. Launch Everything
```bash
cd deploy
docker-compose up -d
```

### 3. Access the Systems
| Service | URL | Credentials |
|---------|-----|-------------|
| WordPress (Online) | http://localhost:8080 | admin / admin123 |
| Flask (Offline) | http://localhost:5000 | admin / admin123 |
| phpMyAdmin | http://localhost:8081 | excel / excel2024 |

### 4. Activate WordPress Plugins
1. Go to **WordPress Admin → Plugins**
2. Activate **Excel Group of Schools - Management System**
3. Activate **Excel Schools - Auto Sync**
4. Go to **Sync Center → Settings** and configure:
   - Flask Server Endpoint: `http://flask:5000`
   - Sync API Key: `excel-schools-sync-key-2024`
   - Sync Interval: `5min`
   - Enable Auto Sync: ✅

---

## Manual WordPress Installation

### 1. Install WordPress
- Use any hosting provider (cPanel, AWS, DigitalOcean, etc.)
- WordPress 5.8+ with PHP 7.4+ and MySQL 5.7+

### 2. Install Plugin
```bash
# Copy plugin to wp-content/plugins/
cp -r wordpress/wp-content/plugins/excel-schools-management /path/to/wp-content/plugins/
cp -r wordpress/wp-content/plugins/excel-schools-sync /path/to/wp-content/plugins/
```

### 3. Activate
- WordPress Admin → Plugins → Activate both plugins

### 4. Configure Sync
- Go to **Sync Center → Settings**
- Set Flask endpoint URL
- Set matching API key on both sides
- Choose sync interval and conflict strategy

---

## Sync System Details

### How It Works

1. **Automatic Sync** (default: every 5 minutes)
   - WordPress pushes pending changes → Flask `/api/sync`
   - WordPress pulls pending changes ← Flask `/api/sync/pending`
   - Confirmed items marked as synced

2. **Webhook Push** (real-time, optional)
   - Enable in Sync Settings
   - Changes fire immediately to the other system
   - Lower latency, requires both systems reachable

3. **Manual Sync**
   - Go to Sync Center → Manual Sync
   - Push, Pull, or Full Import on demand

### API Endpoints (Flask Side)

| Endpoint | Method | Description |
|----------|--------|-------------|
| `/api/sync` | POST | Receive sync data (CREATE/UPDATE/DELETE) |
| `/api/sync/pending` | GET | Get pending changes to pull |
| `/api/sync/mark-synced` | POST | Confirm items were synced |
| `/api/sync/webhook` | POST | Real-time webhook receiver |
| `/api/export/<entity>` | GET | Full data export by entity |
| `/api/stats` | GET | System statistics |
| `/api/class-level-info/<id>` | GET | Class level info |
| `/fees/balance/<id>` | GET | Student fee balance |

### API Endpoints (WordPress Side)

| Endpoint | Method | Description |
|----------|--------|-------------|
| `/wp-json/excel-schools/v2/sync/receive` | POST | Receive sync data |
| `/wp-json/excel-schools/v2/sync/pending` | GET | Get pending changes |
| `/wp-json/excel-schools/v2/sync/mark-synced` | POST | Confirm synced items |
| `/wp-json/excel-schools/v2/export/<entity>` | GET | Full data export |
| `/wp-json/excel-schools/v2/import/<entity>` | POST | Full data import |
| `/wp-json/excel-schools/v2/stats` | GET | System statistics |
| `/wp-json/excel-schools/v2/fee-balance/<id>` | GET | Fee balance |
| `/wp-json/excel-schools/v2/class-level-info/<id>` | GET | Class level info |
| `/wp-json/excel-schools/v2/webhook/incoming` | POST | Incoming webhook |

### Conflict Resolution Strategies

| Strategy | Description |
|----------|-------------|
| `newest_wins` | The most recently modified record wins (recommended) |
| `wp_wins` | WordPress data always overwrites Flask data |
| `flask_wins` | Flask (offline) data always overwrites WordPress data |

### Synced Entities

| Entity | Flask Table | WordPress Table |
|--------|-------------|-----------------|
| Students | `student` | `esm_students` |
| Staff | `staff` | `esm_staff` |
| Fee Payments | `fee_payment` | `esm_fee_payments` |
| Fee Levels | `fee_level` | `esm_fee_levels` |
| Fee Structures | `fee_structure` | `esm_fee_structures` |
| Classes | `class` | `esm_classes` |
| Subjects | `subject` | `esm_subjects` |
| Attendance | `attendance` | `esm_attendance` |
| Exam Results | `exam_result` | `esm_exam_results` |
| Notices | `notice` | `esm_notices` |

---

## WordPress Plugin: Excel Schools Management

### Features
- Full school management within WordPress admin
- Students, Staff, Fees, Attendance, Exams, Library, Transport, Hostel, Timetable, Communication, Reports
- Fee Levels: ECD, Junior, O Level, A Level
- Auto-generated admission numbers (EXC20260001, EXC20260002...)
- Auto-generated employee numbers (EMP0001, EMP0002...)
- Level-based class dropdowns (ECD A → Form 6)
- Primary subjects auto-assigned (ECD–Grade 7): Shona, English, Maths, Science & Technology, Social Science, PE & Arts
- Scholarship system: Regular, Staff, Academic, Sports, Bursary, Orphan
- REST API for sync
- Shortcodes for front-end embedding

### WordPress Shortcodes
```
[esm_dashboard]          — Embed dashboard on a page
[esm_student_portal]     — Student self-service portal
[esm_parent_portal]      — Parent view of child's data
[esm_fee_balance student_id="5"]  — Show fee balance
[esm_notices limit="5"]  — Display latest notices
[esm_timetable class_id="3"]  — Show timetable
```

---

## WordPress Plugin: Excel Schools Auto Sync

### Features
- Bidirectional sync: WordPress ↔ Flask
- Configurable interval (1 min to hourly)
- Real-time webhooks (optional)
- Conflict resolution strategies
- Full import/export for initial setup
- Connection health monitoring
- Detailed sync logs with data snapshots

### Setup Checklist
1. ✅ Install & activate both plugins
2. ✅ Configure Flask endpoint in Sync Settings
3. ✅ Set matching API key on both sides
4. ✅ Test Connection (should show Flask version & stats)
5. ✅ Run Full Import to seed WordPress from Flask (or vice versa)
6. ✅ Enable Auto Sync
7. ✅ Optionally enable Webhooks for real-time sync

---

## Environment Variables

### Flask (Offline)
```env
SECRET_KEY=your-secret-key
DATABASE_URL=sqlite:///excel_schools.db
DEPLOYMENT_MODE=offline          # offline|online
SYNC_ENDPOINT=http://your-school.com/wp-json/excel-schools/v2/sync/receive
SYNC_API_KEY=your-sync-api-key
```

### WordPress (Online)
Set via **Sync Center → Settings** or `wp-config.php`:
```php
define('ESS_FLASK_ENDPOINT', 'http://offline-server:5000');
define('ESS_SYNC_API_KEY', 'your-sync-api-key');
```

### Docker (.env)
```env
DB_PASSWORD=your-db-password
DB_ROOT_PASSWORD=your-root-password
SECRET_KEY=your-flask-secret-key
SYNC_API_KEY=your-sync-api-key
```

---

## Troubleshooting

### Sync Not Working
1. Check both systems are reachable (Test Connection)
2. Verify API keys match on both sides
3. Check sync logs for error details
4. Try manual sync first

### Connection Failed
- Flask: ensure it's running on `0.0.0.0` (not `localhost`)
- WordPress: ensure REST API is not blocked by security plugins
- Docker: use service names (`flask`, `wordpress`) not `localhost`

### Data Conflicts
- Check conflict strategy in Sync Settings
- Use "newest_wins" for normal operation
- Review sync logs for conflict entries

---

*Developed by Valentine T Mabheka | Version 2.0.0*
