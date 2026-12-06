<?php
require_once 'includes/admin_check.php';
require_once 'config/db.php';

function count_of(mysqli $conn, string $sql): int {
    return (int)$conn->query($sql)->fetch_assoc()['c'];
}

$pendingTeachers  = count_of($conn, "SELECT COUNT(*) AS c FROM users WHERE role = 'teacher' AND status = 'pending'");
$approvedTeachers = count_of($conn, "SELECT COUNT(*) AS c FROM users WHERE role = 'teacher' AND status = 'approved'");
$totalRooms       = count_of($conn, 'SELECT COUNT(*) AS c FROM classrooms');
$availableRooms   = count_of($conn, "SELECT COUNT(*) AS c FROM classrooms WHERE status = 'available'");
$occupiedRooms    = count_of($conn, "SELECT COUNT(*) AS c FROM classrooms WHERE status = 'unavailable'");

$pendingList = $conn->query("SELECT id, full_name, email, created_at FROM users WHERE role = 'teacher' AND status = 'pending' ORDER BY created_at ASC LIMIT 5")->fetch_all(MYSQLI_ASSOC);

$roomList = $conn->query("SELECT c.room_number, c.building, c.floor, c.capacity, c.status, u.full_name AS occupant_name
                          FROM classrooms c LEFT JOIN users u ON c.occupied_by = u.id
                          ORDER BY c.id DESC LIMIT 6")->fetch_all(MYSQLI_ASSOC);

$pageTitle = 'Admin Dashboard';
require_once 'includes/header.php';
require_once 'includes/navbar.php';
?>

<main class="page-container" id="main">
    <section class="admin-hero">
        <div>
            <span class="admin-hero-tag"><i class="fa-solid fa-shield-halved"></i> Admin Control Center</span>
            <h1>Welcome back, <?php echo htmlspecialchars($_SESSION['full_name']); ?></h1>
            <p>Approve teacher accounts and keep the classroom list up to date.</p>
        </div>
        <div class="admin-hero-actions">
            <a href="admin_users.php?status=pending" class="btn btn-primary"><i class="fa-solid fa-user-check"></i> Review Approvals</a>
            <a href="admin_rooms.php" class="btn btn-hero-outline"><i class="fa-solid fa-plus"></i> Add Room</a>
        </div>
    </section>

    <?php flash_show(); ?>

    <div class="stats-grid admin-stats">
        <div class="stat-card stat-pending">
            <i class="fa-solid fa-hourglass-half stat-icon"></i>
            <div><h2><?php echo $pendingTeachers; ?></h2><p>Pending Approvals</p></div>
        </div>
        <div class="stat-card">
            <i class="fa-solid fa-user-graduate stat-icon"></i>
            <div><h2><?php echo $approvedTeachers; ?></h2><p>Approved Teachers</p></div>
        </div>
        <div class="stat-card">
            <i class="fa-solid fa-chalkboard stat-icon"></i>
            <div><h2><?php echo $totalRooms; ?></h2><p>Total Rooms</p></div>
        </div>
        <div class="stat-card stat-available">
            <i class="fa-solid fa-circle-check stat-icon"></i>
            <div><h2><?php echo $availableRooms; ?></h2><p>Available Rooms</p></div>
        </div>
        <div class="stat-card stat-unavailable">
            <i class="fa-solid fa-circle-xmark stat-icon"></i>
            <div><h2><?php echo $occupiedRooms; ?></h2><p>Occupied Rooms</p></div>
        </div>
    </div>

    <div class="section-heading">
        <h2>Teachers Waiting for Approval</h2>
        <a href="admin_users.php" class="btn btn-outline">Manage Teachers <i class="fa-solid fa-arrow-right"></i></a>
    </div>

    <?php if (empty($pendingList)): ?>
        <p class="empty-state">No teacher accounts are waiting for approval.</p>
    <?php else: ?>
        <div class="schedule-table-wrapper">
            <table class="schedule-table">
                <thead><tr><th>Name</th><th>Email</th><th>Registered</th><th>Actions</th></tr></thead>
                <tbody>
                <?php foreach ($pendingList as $t): ?>
                    <tr>
                        <td data-label="Name"><strong><?php echo htmlspecialchars($t['full_name']); ?></strong></td>
                        <td data-label="Email"><?php echo htmlspecialchars($t['email']); ?></td>
                        <td data-label="Registered"><?php echo date('M j, Y', strtotime($t['created_at'])); ?></td>
                        <td data-label="Actions">
                            <div class="actions">
                                <?php foreach (['approve' => ['btn-primary', 'fa-check', 'Approve'], 'reject' => ['btn-warning', 'fa-ban', 'Reject']] as $act => $info): ?>
                                    <form method="POST" action="admin_users.php" class="inline-form">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="action" value="<?php echo $act; ?>">
                                        <input type="hidden" name="user_id" value="<?php echo (int)$t['id']; ?>">
                                        <input type="hidden" name="back" value="admin_dashboard.php">
                                        <button type="submit" class="btn <?php echo $info[0]; ?> btn-sm"><i class="fa-solid <?php echo $info[1]; ?>"></i> <?php echo $info[2]; ?></button>
                                    </form>
                                <?php endforeach; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>

    <div class="section-heading">
        <h2>Latest Rooms</h2>
        <a href="admin_rooms.php" class="btn btn-outline">Manage Rooms <i class="fa-solid fa-arrow-right"></i></a>
    </div>

    <?php if (empty($roomList)): ?>
        <p class="empty-state">No classrooms yet.</p>
    <?php else: ?>
        <div class="schedule-table-wrapper">
            <table class="schedule-table">
                <thead><tr><th>Room</th><th>Location</th><th>Capacity</th><th>Status</th></tr></thead>
                <tbody>
                <?php foreach ($roomList as $r): ?>
                    <?php $isAvailable = $r['status'] === 'available'; ?>
                    <tr>
                        <td data-label="Room"><strong>Room <?php echo htmlspecialchars($r['room_number']); ?></strong></td>
                        <td data-label="Location"><?php echo htmlspecialchars($r['building']); ?>, <?php echo htmlspecialchars($r['floor']); ?></td>
                        <td data-label="Capacity"><?php echo (int)$r['capacity']; ?></td>
                        <td data-label="Status">
                            <span class="status-badge <?php echo $isAvailable ? 'badge-available' : 'badge-unavailable'; ?>">
                                <?php echo $isAvailable ? 'Available' : 'Occupied'; ?>
                            </span>
                            <?php if (!$isAvailable && $r['occupant_name']): ?>
                                <span class="text-muted">by <?php echo htmlspecialchars($r['occupant_name']); ?></span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</main>

<?php require_once 'includes/footer.php'; ?>
