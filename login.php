<?php
require_once __DIR__ . '/includes/session.php';
require_once 'config/db.php';

// If already logged in, skip straight to the dashboard
if (isset($_SESSION['user_id'])) {
    header('Location: dashboard.php');
    exit;
}

$errors = [];
$emailVal = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email    = strtolower(trim($_POST['email'] ?? ''));
    $password = $_POST['password'] ?? '';
    $emailVal = $email;

    $lock = $_SESSION['login_lock'] ?? ['count' => 0, 'until' => 0];

    if (!csrf_verify()) {
        $errors[] = 'Your session expired. Please try again.';
    } elseif ($lock['until'] > time()) {
        $errors[] = 'Too many failed attempts. Please wait ' . ($lock['until'] - time()) . ' seconds and try again.';
    } elseif ($email === '' || $password === '') {
        $errors[] = 'Please enter both email and password.';
    } else {
        $stmt = $conn->prepare('SELECT id, full_name, email, password, role, status FROM users WHERE email = ?');
        $stmt->bind_param('s', $email);
        $stmt->execute();
        $result = $stmt->get_result();
        $user = $result->fetch_assoc();
        $stmt->close();

        if ($user && password_verify($password, $user['password'])) {
            if ($user['status'] === 'pending') {
                $errors[] = 'Your account is waiting for admin approval. Please try again later.';
            } elseif ($user['status'] === 'rejected') {
                $errors[] = 'Your registration was declined. Please contact the administrator.';
            } else {
                // Credentials are correct and the account is approved — start the session
                session_regenerate_id(true);
                unset($_SESSION['login_lock']);
                $_SESSION['user_id']   = $user['id'];
                $_SESSION['full_name'] = $user['full_name'];
                $_SESSION['email']     = $user['email'];
                $_SESSION['role']      = $user['role'];

                header('Location: ' . ($user['role'] === 'admin' ? 'admin_dashboard.php' : 'dashboard.php'));
                exit;
            }
        } else {
            // Lock this session for 60 seconds after 5 wrong passwords in a row
            $lock['count']++;
            if ($lock['count'] >= 5) {
                $lock = ['count' => 0, 'until' => time() + 60];
            }
            $_SESSION['login_lock'] = $lock;
            $errors[] = 'Invalid email or password.';
        }
    }
}

$pageTitle = 'Login';
require_once 'includes/header.php';
?>

<div class="auth-page">
    <div class="auth-card">
        <div class="auth-brand">
            <i class="fa-solid fa-chalkboard"></i>
            <h1>ClassTrack</h1>
        </div>
        <h2>Welcome Back</h2>

        <?php if (!empty($errors)): ?>
            <div class="alert alert-error">
                <ul>
                    <?php foreach ($errors as $error): ?>
                        <li><?php echo htmlspecialchars($error); ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form method="POST" action="login.php" novalidate>
            <?php echo csrf_field(); ?>
            <div class="form-group">
                <label for="email">Email</label>
                <input type="email" id="email" name="email" autocomplete="email"
                       value="<?php echo htmlspecialchars($emailVal); ?>"
                       placeholder="e.g. jdelacruz@school.edu" required>
            </div>

            <div class="form-group">
                <label for="password">Password</label>
                <input type="password" id="password" name="password"
                       placeholder="Your password" required>
            </div>

            <button type="submit" class="btn btn-primary btn-block">Log In</button>
        </form>

        <p class="auth-switch">Don't have an account? <a href="register.php">Register here</a></p>
    </div>
</div>

<?php require_once 'includes/footer.php'; ?>
