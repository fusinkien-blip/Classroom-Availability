<?php
require_once 'includes/admin_check.php';
require_once 'config/db.php';

$errors = [];
$blank  = ['room_number' => '', 'room_type' => '', 'building' => '', 'floor' => '', 'capacity' => '', 'equipment' => '', 'description' => '', 'status' => 'available'];
$form   = $blank;
$editId = 0;

// ---------------------------------------------------------
// POST: add / update / delete a classroom
// ---------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if (!csrf_verify()) {
        flash_set('error', 'Invalid request. Please try again.');
        header('Location: admin_rooms.php');
        exit;
    }

    // ---- DELETE ----
    if ($action === 'delete') {
        $roomId = (int)($_POST['room_id'] ?? 0);
        $conn->begin_transaction();
        try {
            $stmt = $conn->prepare('DELETE FROM class_schedules WHERE classroom_id = ?');
            $stmt->bind_param('i', $roomId);
            $stmt->execute();
            $stmt->close();

            $stmt = $conn->prepare('DELETE FROM classrooms WHERE id = ?');
            $stmt->bind_param('i', $roomId);
            $stmt->execute();
            $deleted = $stmt->affected_rows > 0;
            $stmt->close();

            $conn->commit();
            flash_set($deleted ? 'success' : 'error', $deleted ? 'Classroom removed.' : 'Classroom not found.');
        } catch (Throwable $e) {
            $conn->rollback();
            flash_set('error', 'Could not remove the classroom. Please try again.');
        }
        header('Location: admin_rooms.php');
        exit;
    }

    // ---- ADD / UPDATE ----
    if ($action === 'save') {
        $editId = (int)($_POST['room_id'] ?? 0);
        foreach (array_keys($blank) as $key) {
            $form[$key] = trim($_POST[$key] ?? '');
        }

        if ($form['room_number'] === '' || strlen($form['room_number']) > 20) {
            $errors[] = 'Room number is required (max 20 characters).';
        }
        if ($form['room_type'] === '' || strlen($form['room_type']) > 50) {
            $errors[] = 'Room type is required (max 50 characters).';
        }
        if ($form['building'] === '' || strlen($form['building']) > 50) {
            $errors[] = 'Building is required (max 50 characters).';
        }
        if ($form['floor'] === '' || strlen($form['floor']) > 20) {
            $errors[] = 'Floor is required (max 20 characters).';
        }
        if (!ctype_digit($form['capacity']) || (int)$form['capacity'] < 1 || (int)$form['capacity'] > 1000) {
            $errors[] = 'Capacity must be a whole number from 1 to 1000.';
        }
        if (strlen($form['equipment']) > 255 || strlen($form['description']) > 255) {
            $errors[] = 'Equipment and description can be at most 255 characters.';
        }
        if (!in_array($form['status'], ['available', 'unavailable'], true)) {
            $errors[] = 'Invalid status.';
        }

        if (empty($errors)) {
            $stmt = $conn->prepare('SELECT id FROM classrooms WHERE room_number = ? AND id <> ?');
            $stmt->bind_param('si', $form['room_number'], $editId);
            $stmt->execute();
            $stmt->store_result();
            if ($stmt->num_rows > 0) {
                $errors[] = 'A classroom with that room number already exists.';
            }
            $stmt->close();
        }

        if (empty($errors)) {
            $capacity    = (int)$form['capacity'];
            $equipment   = $form['equipment'] === '' ? null : $form['equipment'];
            $description = $form['description'] === '' ? null : $form['description'];

            if ($editId > 0) {
                $stmt = $conn->prepare('UPDATE classrooms SET room_number = ?, room_type = ?, building = ?, floor = ?, capacity = ?, equipment = ?, status = ?, description = ? WHERE id = ?');
                $stmt->bind_param('ssssisssi', $form['room_number'], $form['room_type'], $form['building'], $form['floor'], $capacity, $equipment, $form['status'], $description, $editId);
                $stmt->execute();
                $stmt->close();

                if ($form['status'] === 'available') {
                    $stmt = $conn->prepare('UPDATE classrooms SET occupied_by = NULL WHERE id = ?');
                    $stmt->bind_param('i', $editId);
                    $stmt->execute();
                    $stmt->close();
                }
                flash_set('success', 'Room ' . $form['room_number'] . ' was updated.');
            } else {
                $stmt = $conn->prepare('INSERT INTO classrooms (room_number, room_type, building, floor, capacity, equipment, status, description) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
                $stmt->bind_param('ssssisss', $form['room_number'], $form['room_type'], $form['building'], $form['floor'], $capacity, $equipment, $form['status'], $description);
                $stmt->execute();
                $stmt->close();
                flash_set('success', 'Room ' . $form['room_number'] . ' was added.');
            }
            header('Location: admin_rooms.php');
            exit;
        }
    }
} elseif (isset($_GET['edit'])) {
    // GET ?edit=ID -> pre-fill the form with that classroom
    $editId = (int)$_GET['edit'];
    $stmt = $conn->prepare('SELECT * FROM classrooms WHERE id = ?');
    $stmt->bind_param('i', $editId);
    $stmt->execute();
    $room = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($room) {
        foreach (array_keys($blank) as $key) {
            $form[$key] = (string)($room[$key] ?? '');
        }
    } else {
        $editId = 0;
    }
}

$rooms = $conn->query("SELECT c.*, u.full_name AS occupant_name
                       FROM classrooms c LEFT JOIN users u ON c.occupied_by = u.id
                       ORDER BY c.room_number ASC")->fetch_all(MYSQLI_ASSOC);

$pageTitle = 'Manage Rooms';
require_once 'includes/header.php';
require_once 'includes/navbar.php';
?>

<main class="page-container" id="main">
    <div class="page-header">
        <h1><i class="fa-solid fa-door-open"></i> Manage Rooms</h1>
        <p>Add new classrooms, edit their details, or remove rooms you no longer need.</p>
    </div>

    <?php flash_show(); ?>

    <?php if (!empty($errors)): ?>
        <div class="alert alert-error">
            <ul>
                <?php foreach ($errors as $error): ?>
                    <li><?php echo htmlspecialchars($error); ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <section class="admin-panel">
        <h2><i class="fa-solid <?php echo $editId > 0 ? 'fa-pen-to-square' : 'fa-plus'; ?>"></i>
            <?php echo $editId > 0 ? 'Edit Room' : 'Add a New Room'; ?></h2>

        <form method="POST" action="admin_rooms.php" novalidate>
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="room_id" value="<?php echo (int)$editId; ?>">

            <div class="form-grid">
                <div class="form-group">
                    <label for="room_number">Room Number</label>
                    <input type="text" id="room_number" name="room_number" maxlength="20" required
                           value="<?php echo htmlspecialchars($form['room_number']); ?>" placeholder="e.g. 105">
                </div>
                <div class="form-group">
                    <label for="room_type">Room Type</label>
                    <input type="text" id="room_type" name="room_type" maxlength="50" list="roomTypes" required
                           value="<?php echo htmlspecialchars($form['room_type']); ?>" placeholder="e.g. Lecture Hall">
                    <datalist id="roomTypes">
                        <option value="Lecture Hall"><option value="Laboratory"><option value="Computer Lab"><option value="Seminar Room">
                    </datalist>
                </div>
                <div class="form-group">
                    <label for="building">Building</label>
                    <input type="text" id="building" name="building" maxlength="50" required
                           value="<?php echo htmlspecialchars($form['building']); ?>" placeholder="e.g. Acad Building">
                </div>
                <div class="form-group">
                    <label for="floor">Floor</label>
                    <input type="text" id="floor" name="floor" maxlength="20" required
                           value="<?php echo htmlspecialchars($form['floor']); ?>" placeholder="e.g. 1st Floor">
                </div>
                <div class="form-group">
                    <label for="capacity">Capacity</label>
                    <input type="number" id="capacity" name="capacity" min="1" max="1000" required
                           value="<?php echo htmlspecialchars($form['capacity']); ?>" placeholder="e.g. 40">
                </div>
                <div class="form-group">
                    <label for="status">Status</label>
                    <select id="status" name="status">
                        <option value="available" <?php echo $form['status'] === 'available' ? 'selected' : ''; ?>>Available</option>
                        <option value="unavailable" <?php echo $form['status'] === 'unavailable' ? 'selected' : ''; ?>>Occupied / Unavailable</option>
                    </select>
                </div>
                <div class="form-group form-wide">
                    <label for="equipment">Equipment (optional)</label>
                    <input type="text" id="equipment" name="equipment" maxlength="255"
                           value="<?php echo htmlspecialchars($form['equipment']); ?>" placeholder="e.g. Projector, Whiteboard, Air Conditioning">
                </div>
                <div class="form-group form-wide">
                    <label for="description">Description (optional)</label>
                    <input type="text" id="description" name="description" maxlength="255"
                           value="<?php echo htmlspecialchars($form['description']); ?>" placeholder="Short note about the room">
                </div>
            </div>

            <div class="actions">
                <button type="submit" class="btn btn-primary">
                    <i class="fa-solid fa-floppy-disk"></i> <?php echo $editId > 0 ? 'Save Changes' : 'Add Room'; ?>
                </button>
                <?php if ($editId > 0): ?>
                    <a href="admin_rooms.php" class="btn btn-outline">Cancel</a>
                <?php endif; ?>
            </div>
        </form>
    </section>

    <div class="section-heading">
        <h2>All Classrooms (<?php echo count($rooms); ?>)</h2>
    </div>

    <div class="search-box">
        <i class="fa-solid fa-magnifying-glass"></i>
        <input type="search" placeholder="Search rooms..." data-filter=".schedule-table tbody tr" aria-label="Search rooms">
    </div>

    <?php if (empty($rooms)): ?>
        <p class="empty-state">No classrooms yet. Add your first room above.</p>
    <?php else: ?>
        <div class="schedule-table-wrapper">
            <table class="schedule-table">
                <thead>
                    <tr><th>Room</th><th>Type</th><th>Location</th><th>Capacity</th><th>Status</th><th>Actions</th></tr>
                </thead>
                <tbody>
                <?php foreach ($rooms as $r): ?>
                    <?php $isAvailable = $r['status'] === 'available'; ?>
                    <tr>
                        <td data-label="Room"><strong>Room <?php echo htmlspecialchars($r['room_number']); ?></strong></td>
                        <td data-label="Type"><?php echo htmlspecialchars($r['room_type']); ?></td>
                        <td data-label="Location"><?php echo htmlspecialchars($r['building']); ?>, <?php echo htmlspecialchars($r['floor']); ?></td>
                        <td data-label="Capacity"><?php echo (int)$r['capacity']; ?></td>
                        <td data-label="Status">
                            <span class="status-badge <?php echo $isAvailable ? 'badge-available' : 'badge-unavailable'; ?>">
                                <?php echo $isAvailable ? 'Available' : 'Occupied'; ?>
                            </span>
                            <?php if (!$isAvailable && $r['occupant_name']): ?>
                                <br><span class="text-muted">by <?php echo htmlspecialchars($r['occupant_name']); ?></span>
                            <?php endif; ?>
                        </td>
                        <td data-label="Actions">
                            <div class="actions">
                                <a href="admin_rooms.php?edit=<?php echo (int)$r['id']; ?>" class="btn btn-outline btn-sm"><i class="fa-solid fa-pen"></i> Edit</a>
                                <form method="POST" action="admin_rooms.php" class="inline-form"
                                      onsubmit="return confirm('Remove this room? Its class schedule entries will be removed too.');">
                                    <?php echo csrf_field(); ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="room_id" value="<?php echo (int)$r['id']; ?>">
                                    <button type="submit" class="btn btn-danger btn-sm"><i class="fa-solid fa-trash"></i> Remove</button>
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
