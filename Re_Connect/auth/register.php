<?php
require_once __DIR__ . '/../includes/functions.php';

if (current_user()) {
    redirect(dashboard_path());
}

$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        verify_csrf();
        $name = post_string('name', 'Name', 120);
        $email = strtolower(post_string('email', 'Email', 190));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Enter a valid email address.');
        }
        $password = (string) ($_POST['password'] ?? '');
        if (strlen($password) < 10) {
            throw new InvalidArgumentException('Password must be at least 10 characters long.');
        }
        if ($password !== (string) ($_POST['password_confirmation'] ?? '')) {
            throw new InvalidArgumentException('The password confirmation does not match.');
        }
        $role = 'student';
        $statement = $pdo->prepare(
            'INSERT INTO users (full_name, email, password_hash, role) VALUES (?, ?, ?, ?)'
        );
        $statement->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT), $role]);
        $userId = (int) $pdo->lastInsertId();
        session_regenerate_id(true);
        $_SESSION['user'] = [
            'id' => $userId,
            'name' => $name,
            'email' => $email,
            'student_no' => null,
            'role' => $role,
            'profile_photo' => null,
        ];
        redirect(dashboard_path());
    } catch (PDOException $exception) {
        if ($exception->getCode() === '23000') {
            $error = 'That email address is already registered.';
        } else {
            error_log('RegistrarConnect registration failed: ' . $exception->getMessage());
            $error = 'We could not create your account. Please try again.';
        }
    } catch (InvalidArgumentException $exception) {
        $error = $exception->getMessage();
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Create account · ReConnect</title>
    <link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= e(url('assets/css/style.css')) ?>">
    <script>(()=>{if(localStorage.getItem('registrarconnect-theme')==='dark')document.documentElement.dataset.theme='dark'})()</script>
</head>
<body>
<div class="auth-page">
    <section class="auth-showcase">
        <div class="auth-brand"><img class="brand-mark" src="<?= e(url('assets/images/celtech-registrarconnect-logo.png')) ?>" alt="Celtech College RegistrarConnect logo"><span><strong>CELTECH COLLEGE</strong><b>ReConnect</b><small>OLONGAPO CITY</small></span></div><div class="login-orb"></div>
        <div class="auth-copy"><span class="auth-kicker">CELTECH COLLEGE STUDENT PORTAL</span><h1>Stay connected<br>to your academic<br>records.</h1><p>Create a student account to request transcripts, enrollment certificates, and other academic documents.</p></div>
        <div class="auth-proof">CELTECH COLLEGE OF OLONGAPO CITY <span>·</span> STUDENT SERVICES</div>
    </section>
    <main class="auth-panel">
        <button class="theme-toggle auth-theme" type="button" aria-label="Toggle dark mode">☾</button>
        <form class="auth-card" method="post" action="<?= e(url('auth/register.php')) ?>">
            <h2>Create your student account</h2><p>Use your school email to get started with ReConnect.</p>
            <?php if ($error): ?><div class="alert alert-error auth-notice" role="alert"><?= e($error) ?></div><?php endif; ?>
            <?= csrf_field() ?>
            <div class="field"><label for="name">Full name</label><input id="name" name="name" autocomplete="name" maxlength="120" required value="<?= e($_POST['name'] ?? '') ?>" placeholder="Alex Morgan"></div>
            <div class="field"><label for="email">Email address</label><input id="email" name="email" type="email" autocomplete="email" maxlength="190" required value="<?= e($_POST['email'] ?? '') ?>" placeholder="you@school.edu"></div>
            <div class="field"><label for="password">Password</label><input id="password" name="password" type="password" autocomplete="new-password" minlength="10" required placeholder="At least 10 characters"></div>
            <div class="field"><label for="password_confirmation">Confirm password</label><input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" minlength="10" required placeholder="Enter your password again"></div>
            <button class="btn btn-primary auth-submit" type="submit">Create account <span aria-hidden="true">→</span></button>
            <div class="auth-foot">Already registered? <a href="<?= e(url('auth/login.php')) ?>">Sign in</a></div>
        </form>
    </main>
</div>
<script src="<?= e(url('assets/js/app.js')) ?>" defer></script>
</body>
</html>
