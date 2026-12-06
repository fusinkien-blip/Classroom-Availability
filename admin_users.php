<?php
require_once 'includes/admin_check.php';
require_once 'config/db.php';

/** Run one prepared statement that takes a single integer id. */
function run_by_id(mysqli $conn, string $sql, int $id): void {
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $stmt->close();
}

// ---------------------------------------------------------
// Handle approve / reject / delete (POST only)
// ---------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $back   = ($_POST['back'] ?? '') === 'admin_dashboard.php' ? 'admin_dashboard.php' : 'admin_users.php';
    $action = $_POST['action'] ?? '';
    $userId = (int)($_POST['user_id'] ?? 0);

    if (!csrf_verify()) {
        flash_set('error', 'Invalid request. Please try again.');
    } elseif ($userId <= 0 || !in_array($action, ['approve', 'reject', 'delete'], true)) {
        flash_set('error', 'Invalid request.');
    } else {
        // Only teacher accounts can be managed here (never the admin)
        $stmt = $conn->prepare("SELECT full_name FROM users WHERE id = ? AND role = 'teacher'");
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $teacher = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$teacher) {
            flash_set('error', 'Teacher account not found.');
        } elseif ($action === 'approve') {
            run_by_id($conn, "UPDATE users SET status = 'approved' WHERE id = ? AND role = 'teacher'", $userId);
            flash_set('success', $teacher['full_name'] . ' was approved and can now log in.');
        } elseif ($action === 'reject') {
            run_by_id($conn, "UPDATE users SET status = 'rejected' WHERE id = ? AND role = 'teacher'", $userId);
            // Free any room this teacher was holding
            run_by_id($conn, "UPDATE classrooms SET status = 'available', occupied_by = NULL WHERE occupied_by = ?", $userId);
            flash_set('success', $teacher['full_name'] . ' was rejected and can no longer log in.');
        } else {
            $conn->begin_transaction();
            try {
                run_by_id($conn, "UPDATE classrooms SET status = 'available', occupied_by = NULL WHERE occupied_by = ?", $userId);
                run_by_id($conn, "DELETE cs FROM class_schedules cs INNER JOIN subjects s ON cs.subject_id = s.id WHERE s.instructor_id = ?", $userId);
                run_by_id($conn, "DELETE FROM subjects WHERE instructor_id = ?", $userId);
                run_by_id($conn, "DELETE FROM users WHERE id = ? AND role = 'teacher'", $userId);
                $conn->commit();
                flash_set('success', $teacher['full_name'] . "'s account was deleted.");
            } catch (Throwable $e) {
                $conn->rollback();
                flash_set('error', 'Could not delete the account. Please try again.');
            }
        }
    }
    header('Location: ' . $back);
    exit;
}

// ---------------------------------------------------------
// Load teachers (optional ?status= filter)
// ---------------------------------------------------------
$filter = $_GET['status'] ?? 'all';
if (!in_array($filter, ['all', 'pending', 'approved', 'rejected'], true)) {
    $filter = 'all';
}

$counts = ['all' => 0, 'pending' => 0, 'approved' => 0, 'rejected' => 0];
$res = $conn->query("SELECT status, COUNT(*) AS c FROM users WHERE role = 'teacher' GROUP BY status");
while ($row = $res->fetch_assoc()) {
    $counts[$row['status']] = (int)$row['c'];
    $counts['all'] += (int)$row['c'];
}

if ($filter === 'all') {
    $teachers = $conn->query("SELECT id, full_name, email, department, status, created_at FROM users WHERE role = 'teacher' ORDER BY FIELD(status, 'pending', 'approved', 'rejected'), created_at DESC")->fetch_all(MYSQLI_ASSOC);
} else {
    $stmt = $conn->prepare("SELECT id, full_name, email, department, status, created_at FROM users WHERE role = 'teacher' AND status = ? ORDER BY created_at DESC");
    $stmt->bind_param('s', $filter);
    $stmt->execute();
    $teachers = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
}

$pageTitle = 'Manage Teachers';
require_once 'includes/header.php';
require_once 'includes/navbar.php';
?>

<main class="page-container" id="main">
    <div class="page-header">
        <h1><i class="fa-solid fa-user-check"></i> Manage Teachers</h1>
        <p>Approve new teacher accounts before they can log in, or reject and remove them.</p>
    </div>

    <?php flash_show(); ?>

    <div class="filter-bar">
        <?php foreach (['all' => 'All', 'pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected'] as $key => $label): ?>
            <a href="admin_users.php?status=<?php echo $key; ?>" class="filter-btn <?php echo $filter === $key ? 'active' : ''; ?>">
                <?php echo $label; ?> (<?php echo $counts[$key]; ?>)
            </a>
        <?php endforeach; ?>
    </div>

    <div class="search-box">
        <i class="fa-solid fa-magnifying-glass"></i>
        <input type="search" placeholder="Search teachers by name or email..." data-filter=".schedule-table tbody tr" aria-label="Search teachers">
    </div>

    <?php if (empty($teachers)): ?>
        <p class="empty-state">No teacher accounts found for this filter.</p>
    <?php else: ?>
        <div class="schedule-table-wrapper">
            <table class="schedule-table">
                <thead>
                    <tr><th>Name</th><th>Email</th><th>Department</th><th>Registered</th><th>Status</th><th>Actions</th></tr>
                </thead>
                <tbody>
                <?php foreach ($teachers as $t): ?>
                    <?php
                        $badge = ['pending' => 'badge-pending', 'approved' => 'badge-available', 'rejected' => 'badge-unavailable'][$t['status']];
                        $label = ucfirst($t['status']);
                    ?>
                    <tr>
                        <td data-label="Name"><strong><?php echo htmlspecialchars($t['full_name']); ?></strong></td>
                        <td data-label="Email"><?php echo htmlspecialchars($t['email']); ?></td>
                        <td data-label="Department"><?php echo htmlspecialchars($t['department'] ?: '—'); ?></td>
                        <td data-label="Registered"><?php echo date('M j, Y', strtotime($t['created_at'])); ?></td>
                        <td data-label="Status"><span class="status-badge <?php echo $badge; ?>"><?php echo $label; ?></span></td>
                        <td data-label="Actions">
                            <div class="actions">
                                <?php if ($t['status'] !== 'approved'): ?>
                                    <form method="POST" action="admin_users.php" class="inline-form">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="action" value="approve">
                                        <input type="hidden" name="user_id" value="<?php echo (int)$t['id']; ?>">
                                        <button type="submit" class="btn btn-primary btn-sm"><i class="fa-solid fa-check"></i> Approve</button>
                                    </form>
                                <?php endif; ?>
                                <?php if ($t['status'] !== 'rejected'): ?>
                                    <form method="POST" action="admin_users.php" class="inline-form">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="action" value="reject">
                                        <input type="hidden" name="user_id" value="<?php echo (int)$t['id']; ?>">
                                        <button type="submit" class="btn btn-warning btn-sm"><i class="fa-solid fa-ban"></i> <?php echo $t['status'] === 'approved' ? 'Suspend' : 'Reject'; ?></button>
                                    </form>
                                <?php endif; ?>
                                <form method="POST" action="admin_users.php" class="inline-form"
                                      onsubmit="return confirm('Delete this teacher account? Their subjects and schedule will be removed too.');">
                                    <?php echo csrf_field(); ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="user_id" value="<?php echo (int)$t['id']; ?>">
                                    <button type="submit" class="btn btn-danger btn-sm"><i class="fa-solid fa-trash"></i> Delete</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</main>

<?php require_once 'includes/footer.php'; ?>
