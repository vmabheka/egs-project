<?php if (!defined('ABSPATH')) exit;
global $wpdb;
$pfx = $wpdb->prefix;
$action = isset($_GET['action']) ? sanitize_text_field($_GET['action']) : 'dashboard';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_admin_referer('esm_library_action', 'esm_nonce');

    if (isset($_POST['esm_action']) && $_POST['esm_action'] === 'add_book') {
        $wpdb->insert("{$pfx}esm_library_books", [
            'title' => sanitize_text_field($_POST['title']),
            'author' => sanitize_text_field($_POST['author'] ?? ''),
            'isbn' => sanitize_text_field($_POST['isbn'] ?? ''),
            'category' => sanitize_text_field($_POST['category'] ?? ''),
            'publisher' => sanitize_text_field($_POST['publisher'] ?? ''),
            'quantity' => intval($_POST['quantity'] ?? 1),
            'available' => intval($_POST['quantity'] ?? 1),
            'shelf_location' => sanitize_text_field($_POST['shelf_location'] ?? ''),
            'sync_id' => wp_generate_uuid4(),
        ]);
        ESM_Helpers::log_sync('LibraryBook', $wpdb->insert_id, 'CREATE');
        echo '<div class="esm-notice success">Book added successfully!</div>';
    }

    if (isset($_POST['esm_action']) && $_POST['esm_action'] === 'issue_book') {
        $book_id = intval($_POST['book_id']);
        $student_id = intval($_POST['student_id']);
        $issue_date = sanitize_text_field($_POST['issue_date'] ?? date('Y-m-d'));
        $due_date = sanitize_text_field($_POST['due_date'] ?? date('Y-m-d', strtotime('+14 days')));

        $book = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$pfx}esm_library_books WHERE id=%d", $book_id));
        if ($book && $book->available > 0) {
            $wpdb->insert("{$pfx}esm_book_issues", [
                'book_id' => $book_id, 'student_id' => $student_id,
                'issue_date' => $issue_date, 'due_date' => $due_date,
                'status' => 'Issued', 'sync_id' => wp_generate_uuid4(),
            ]);
            $wpdb->update("{$pfx}esm_library_books", ['available' => $book->available - 1], ['id' => $book_id]);
            ESM_Helpers::log_sync('BookIssue', $wpdb->insert_id, 'CREATE');
            echo '<div class="esm-notice success">Book issued successfully!</div>';
        } else {
            echo '<div class="esm-notice error">Book not available.</div>';
        }
    }

    if (isset($_POST['esm_action']) && $_POST['esm_action'] === 'return_book') {
        $issue_id = intval($_POST['issue_id']);
        $fine = floatval($_POST['fine'] ?? 0);
        $wpdb->update("{$pfx}esm_book_issues", [
            'return_date' => date('Y-m-d'), 'fine' => $fine, 'status' => 'Returned',
        ], ['id' => $issue_id]);
        // Increase available count
        $issue = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$pfx}esm_book_issues WHERE id=%d", $issue_id));
        if ($issue) {
            $wpdb->query($wpdb->prepare("UPDATE {$pfx}esm_library_books SET available = available + 1 WHERE id=%d", $issue->book_id));
        }
        echo '<div class="esm-notice success">Book returned!</div>';
    }
}

// Stats
$total_books = $wpdb->get_var("SELECT COALESCE(SUM(quantity),0) FROM {$pfx}esm_library_books");
$available_books = $wpdb->get_var("SELECT COALESCE(SUM(available),0) FROM {$pfx}esm_library_books");
$books_issued = $wpdb->get_var("SELECT COUNT(*) FROM {$pfx}esm_book_issues WHERE status='Issued'");
$overdue = $wpdb->get_var("SELECT COUNT(*) FROM {$pfx}esm_book_issues WHERE status='Issued' AND due_date < CURDATE()");

$books = $wpdb->get_results("SELECT * FROM {$pfx}esm_library_books ORDER BY title");
$issues = $wpdb->get_results("SELECT bi.*, b.title, s.first_name, s.last_name, s.admission_number FROM {$pfx}esm_book_issues bi LEFT JOIN {$pfx}esm_library_books b ON bi.book_id=b.id LEFT JOIN {$pfx}esm_students s ON bi.student_id=s.id ORDER BY bi.issue_date DESC");
$students = $wpdb->get_results("SELECT * FROM {$pfx}esm_students WHERE status='Active' ORDER BY last_name, first_name");
?>
<div class="esm-wrap">
    <div class="esm-page-header">
        <div><h1>Library Management</h1><p>Manage books, issues, and returns</p></div>
        <div class="actions">
            <a href="<?php echo admin_url('admin.php?page=esm-library&action=add_book'); ?>" class="esm-btn esm-btn-primary">+ Add Book</a>
            <a href="<?php echo admin_url('admin.php?page=esm-library&action=issue'); ?>" class="esm-btn esm-btn-secondary">Issue Book</a>
            <a href="<?php echo admin_url('admin.php?page=esm-library&action=issues'); ?>" class="esm-btn esm-btn-secondary">View Issues</a>
        </div>
    </div>

    <?php if ($action === 'add_book'): ?>
    <div class="esm-card">
        <div class="esm-card-header"><h3>Add New Book</h3></div>
        <div class="esm-card-body">
            <form method="POST">
                <?php wp_nonce_field('esm_library_action', 'esm_nonce'); ?>
                <input type="hidden" name="esm_action" value="add_book">
                <div class="esm-form-grid">
                    <div class="esm-form-group"><label>Title *</label><input type="text" name="title" required></div>
                    <div class="esm-form-group"><label>Author</label><input type="text" name="author"></div>
                    <div class="esm-form-group"><label>ISBN</label><input type="text" name="isbn"></div>
                    <div class="esm-form-group">
                        <label>Category</label>
                        <select name="category">
                            <option value="">Select</option>
                            <option value="Textbook">Textbook</option>
                            <option value="Fiction">Fiction</option>
                            <option value="Non-Fiction">Non-Fiction</option>
                            <option value="Reference">Reference</option>
                            <option value="Past Papers">Past Papers</option>
                            <option value="Other">Other</option>
                        </select>
                    </div>
                    <div class="esm-form-group"><label>Publisher</label><input type="text" name="publisher"></div>
                    <div class="esm-form-group"><label>Quantity *</label><input type="number" name="quantity" value="1" min="1" required></div>
                    <div class="esm-form-group"><label>Shelf Location</label><input type="text" name="shelf_location" placeholder="e.g., A-12"></div>
                </div>
                <p style="margin-top:16px;"><button type="submit" class="esm-btn esm-btn-primary">Add Book</button></p>
            </form>
        </div>
    </div>

    <?php elseif ($action === 'issue'): ?>
    <div class="esm-card">
        <div class="esm-card-header"><h3>Issue Book</h3></div>
        <div class="esm-card-body">
            <form method="POST">
                <?php wp_nonce_field('esm_library_action', 'esm_nonce'); ?>
                <input type="hidden" name="esm_action" value="issue_book">
                <div class="esm-form-grid">
                    <div class="esm-form-group">
                        <label>Book *</label>
                        <select name="book_id" required>
                            <option value="">Select Book</option>
                            <?php foreach ($books as $b): if ($b->available <= 0) continue; ?>
                            <option value="<?php echo $b->id; ?>"><?php echo esc_html($b->title . ' by ' . ($b->author ?: 'Unknown') . ' (' . $b->available . ' available)'); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="esm-form-group">
                        <label>Student *</label>
                        <select name="student_id" required>
                            <option value="">Select Student</option>
                            <?php foreach ($students as $s): ?>
                            <option value="<?php echo $s->id; ?>"><?php echo esc_html($s->first_name . ' ' . $s->last_name . ' (' . $s->admission_number . ')'); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="esm-form-group"><label>Issue Date</label><input type="date" name="issue_date" value="<?php echo date('Y-m-d'); ?>"></div>
                    <div class="esm-form-group"><label>Due Date</label><input type="date" name="due_date" value="<?php echo date('Y-m-d', strtotime('+14 days')); ?>"></div>
                </div>
                <p style="margin-top:16px;"><button type="submit" class="esm-btn esm-btn-primary">Issue Book</button></p>
            </form>
        </div>
    </div>

    <?php elseif ($action === 'issues'): ?>
    <div class="esm-card">
        <div class="esm-card-header"><h3>Book Issues</h3></div>
        <div class="esm-card-body">
            <table class="esm-table">
                <thead><tr><th>Book</th><th>Student</th><th>Issued</th><th>Due</th><th>Status</th><th>Action</th></tr></thead>
                <tbody>
                <?php foreach ($issues as $i): ?>
                    <tr>
                        <td><?php echo esc_html($i->title ?: '-'); ?></td>
                        <td><?php echo esc_html(($i->first_name ?? '') . ' ' . ($i->last_name ?? '')); ?></td>
                        <td><?php echo $i->issue_date ? date('M j', strtotime($i->issue_date)) : '-'; ?></td>
                        <td><?php echo $i->due_date ? date('M j, Y', strtotime($i->due_date)) : '-'; ?></td>
                        <td><span class="esm-badge esm-badge-<?php echo $i->status === 'Issued' ? ($i->due_date < date('Y-m-d') ? 'danger' : 'info') : 'success'; ?>"><?php echo $i->status === 'Issued' && $i->due_date < date('Y-m-d') ? 'Overdue' : esc_html($i->status); ?></span></td>
                        <td>
                            <?php if ($i->status === 'Issued'): ?>
                            <form method="POST" style="display:inline;">
                                <?php wp_nonce_field('esm_library_action', 'esm_nonce'); ?>
                                <input type="hidden" name="esm_action" value="return_book">
                                <input type="hidden" name="issue_id" value="<?php echo $i->id; ?>">
                                <input type="hidden" name="fine" value="0">
                                <button type="submit" class="esm-btn esm-btn-sm esm-btn-primary">Return</button>
                            </form>
                            <?php else: ?>
                            <span style="color:#6b7280;font-size:12px;">Returned<?php echo $i->return_date ? ' ' . date('M j', strtotime($i->return_date)) : ''; ?></span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <?php else: ?>
    <!-- Dashboard -->
    <div class="esm-stats-grid">
        <div class="esm-stat-card">
            <div class="icon green"><span class="dashicons dashicons-book"></span></div>
            <div class="info"><h3><?php echo intval($total_books); ?></h3><p>Total Books</p></div>
        </div>
        <div class="esm-stat-card">
            <div class="icon blue"><span class="dashicons dashicons-book-alt"></span></div>
            <div class="info"><h3><?php echo intval($available_books); ?></h3><p>Available</p></div>
        </div>
        <div class="esm-stat-card">
            <div class="icon yellow"><span class="dashicons dashicons-list-view"></span></div>
            <div class="info"><h3><?php echo intval($books_issued); ?></h3><p>Currently Issued</p></div>
        </div>
        <div class="esm-stat-card">
            <div class="icon red"><span class="dashicons dashicons-warning"></span></div>
            <div class="info"><h3><?php echo intval($overdue); ?></h3><p>Overdue</p></div>
        </div>
    </div>

    <div class="esm-card">
        <div class="esm-card-header"><h3>Library Catalog</h3></div>
        <div class="esm-card-body">
            <table class="esm-table">
                <thead><tr><th>Title</th><th>Author</th><th>Category</th><th>ISBN</th><th>Qty</th><th>Available</th><th>Shelf</th></tr></thead>
                <tbody>
                <?php foreach ($books as $b): ?>
                    <tr>
                        <td><strong><?php echo esc_html($b->title); ?></strong></td>
                        <td><?php echo esc_html($b->author ?: '-'); ?></td>
                        <td><span class="esm-badge esm-badge-info"><?php echo esc_html($b->category ?: 'Uncategorized'); ?></span></td>
                        <td><?php echo esc_html($b->isbn ?: '-'); ?></td>
                        <td><?php echo $b->quantity; ?></td>
                        <td><span style="font-weight:600;color:<?php echo $b->available > 0 ? '#065f46' : '#991b1b'; ?>;"><?php echo $b->available; ?></span></td>
                        <td><?php echo esc_html($b->shelf_location ?: '-'); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>
</div>
