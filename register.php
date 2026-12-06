<?php
require_once __DIR__ . '/includes/session.php';
require_once 'config/db.php';

$errors = [];
$success = false;

// ---------------------------------------------------------
// Every newly registered instructor is automatically assigned
// these 4 subjects. Edit this list to change what new instructors
// are assigned by default.
// ---------------------------------------------------------
$DEFAULT_SUBJECTS = [
    ['code' => 'IT 110',   'name' => 'Systems Integration and Architecture', 'units' => 3],
    ['code' => 'IT 106',   'name' => 'Application Development and Emerging Technologies', 'units' => 3],
    ['code' => 'STAT 12',  'name' => 'Probability and Statistics', 'units' => 3],
    ['code' => 'ETHICS 3', 'name' => 'Ethics', 'units' => 3],
];

// Pre-fill values so the user doesn't have to retype everything on error
$fullNameVal = '';
$emailVal = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $fullName = trim($_POST['full_name'] ?? '');
    $email    = strtolower(trim($_POST['email'] ?? ''));
    $password = $_POST['password'] ?? '';
    $confirm  = $_POST['confirm_password'] ?? '';

    $fullNameVal = $fullName;
    $emailVal = $email;

    // ---------- Validation ----------
    if (!csrf_verify()) {
        $errors[] = 'Your session expired. Please try again.';
    }

    if ($fullName === '') {
        $errors[] = 'Full name is required.';
    }

    if ($email === '') {
        $errors[] = 'Email is required.';
    } elseif (strlen($email) > 100 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address (for example name@school.edu).';
    }

    if (strlen($password) < 6) {
        $errors[] = 'Password must be at least 6 characters long.';
    }

    if ($password !== $confirm) {
        $errors[] = 'Passwords do not match.';
    }

    // Check if the email is already registered
    if (empty($errors)) {
        $stmt = $conn->prepare('SELECT id FROM users WHERE email = ?');
        $stmt->bind_param('s', $email);
        $stmt->execute();
        $stmt->store_result();

        if ($stmt->num_rows > 0) {
            $errors[] = 'That email is already registered.';
        }
        $stmt->close();
    }

    // ---------- Insert new user ----------
    if (empty($errors)) {
        $hashedPassword = password_hash($password, PASSWORD_DEFAULT);

        // New teacher accounts start as 'pending' until the admin approves them
        $newRole = 'teacher';
        $newStatus = 'pending';
        $stmt = $conn->prepare('INSERT INTO users (full_name, email, password, role, status) VALUES (?, ?, ?, ?, ?)');
        $stmt->bind_param('sssss', $fullName, $email, $hashedPassword, $newRole, $newStatus);

        if ($stmt->execute()) {
            $newInstructorId = $conn->insert_id;
            $stmt->close();

            // Automatically assign the 4 default subjects to this new instructor
            $subjStmt = $conn->prepare('INSERT INTO subjects (subject_code, subject_name, units, instructor_id) VALUES (?, ?, ?, ?)');
            foreach ($DEFAULT_SUBJECTS as $subj) {
                $subjStmt->bind_param('ssii', $subj['code'], $subj['name'], $subj['units'], $newInstructorId);
                $subjStmt->execute();
            }
            $subjStmt->close();

            $success = true;
        } else {
            $errors[] = 'Something went wrong. Please try again.';
            $stmt->close();
        }
    }
}

$pageTitle = 'Register';
require_once 'includes/header.php';
?>

<div class="auth-page">
    <div class="auth-card">
        <div class="auth-brand">
            <i class="fa-solid fa-chalkboard"></i>
            <h1>ClassTrack</h1>
        </div>
        <h2>Create an Account</h2>

        <?php if ($success): ?>
            <div class="alert alert-success">
                <i class="fa-solid fa-circle-check"></i>
                Registration successful! Your account is now waiting for admin approval. You can log in once the admin approves it.
            </div>
            <a href="login.php" class="btn btn-primary btn-block">Back to Login</a>
        <?php else: ?>

            <?php if (!empty($errors)): ?>
                <div class="alert alert-error">
                    <ul>
                        <?php foreach ($errors as $error): ?>
                            <li><?php echo htmlspecialchars($error); ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <form method="POST" action="register.php" novalidate>
                <?php echo csrf_field(); ?>
                <div class="form-group">
                    <label for="full_name">Full Name</label>
                    <input type="text" id="full_name" name="full_name"
                           value="<?php echo htmlspecialchars($fullNameVal); ?>"
                           placeholder="Juan Dela Cruz" required>
                </div>

                <div class="form-group">
                    <label for="email">Email</label>
                    <input type="email" id="email" name="email" autocomplete="email" maxlength="100"
                           value="<?php echo htmlspecialchars($emailVal); ?>"
                           placeholder="e.g. jdelacruz@school.edu" required>
                </div>

                <div class="form-group">
                    <label for="password">Password</label>
                    <input type="password" id="password" name="password"
                           placeholder="At least 6 characters" required minlength="6">
                </div>

                <div class="form-group">
                    <label for="confirm_password">Confirm Password</label>
                    <input type="password" id="confirm_password" name="confirm_password"
                           placeholder="Re-enter your password" required minlength="6">
                </div>

                <button type="submit" class="btn btn-primary btn-block">Register</button>
            </form>

            <p class="auth-switch">Already have an account? <a href="login.php">Log in</a></p>
        <?php endif; ?>
    </div>
</div>

<?php require_once 'includes/footer.php'; ?>
