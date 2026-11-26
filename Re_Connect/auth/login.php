<?php
require_once __DIR__ . '/../includes/functions.php';

if (current_user()) {
    redirect(dashboard_path());
}

$error = flash('error');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        verify_csrf();
        $accountType = post_string('account_type', 'Account type', 10);
        if (!in_array($accountType, ['student', 'staff'], true)) {
            throw new InvalidArgumentException('Choose whether you are signing in as a student or staff member.');
        }
        $email = strtolower(post_string('email', 'Email', 190));
        $password = $_POST['password'] ?? '';
        if (!is_string($password)) {
            throw new InvalidArgumentException('Enter a valid password.');
        }
        $clientAddress = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
        $attemptKey = hash('sha256', $email . "\0" . $clientAddress);

        $pdo->beginTransaction();
        $statement = $pdo->prepare(
            'INSERT INTO login_attempts (attempt_key, failed_attempts)
             VALUES (?, 0) ON DUPLICATE KEY UPDATE failed_attempts = failed_attempts'
        );
        $statement->execute([$attemptKey]);
        $statement = $pdo->prepare(
            'SELECT failed_attempts, locked_until,
                    GREATEST(TIMESTAMPDIFF(SECOND, NOW(), locked_until), 0) AS lock_seconds
             FROM login_attempts WHERE attempt_key = ? FOR UPDATE'
        );
        $statement->execute([$attemptKey]);
        $attempt = $statement->fetch();
        $remainingSeconds = (int) $attempt['lock_seconds'];
        if ($remainingSeconds > 0) {
            $pdo->commit();
            $remainingMinutes = intdiv($remainingSeconds, 60);
            $remainingSecondsPart = $remainingSeconds % 60;
            $remainingTime = [];
            if ($remainingMinutes > 0) {
                $remainingTime[] = $remainingMinutes . ' minute' . ($remainingMinutes === 1 ? '' : 's');
            }
            if ($remainingSecondsPart > 0 || !$remainingTime) {
                $remainingTime[] = $remainingSecondsPart . ' second' . ($remainingSecondsPart === 1 ? '' : 's');
            }
            $error = 'Sign-in is temporarily locked after 5 failed attempts. Try again in '
                . implode(' and ', $remainingTime) . '.';
        } else {
            $failedAttempts = $attempt['locked_until'] !== null ? 0 : (int) $attempt['failed_attempts'];
            $statement = $pdo->prepare(
                'SELECT id, full_name AS name, email, student_no, password_hash AS password, role, profile_photo
                 FROM users WHERE email = ? AND is_active = 1 LIMIT 1'
            );
            $statement->execute([$email]);
            $user = $statement->fetch();
            $roleMatches = $user && (
                ($accountType === 'student' && $user['role'] === 'student')
                || ($accountType === 'staff' && in_array($user['role'], ['registrar', 'admin'], true))
            );
            if (!$user || !$roleMatches || !password_verify($password, $user['password'])) {
                $failedAttempts++;
                if ($failedAttempts >= 5) {
                    $statement = $pdo->prepare(
                        'UPDATE login_attempts
                         SET failed_attempts = 5, locked_until = DATE_ADD(NOW(), INTERVAL 5 MINUTE)
                         WHERE attempt_key = ?'
                    );
                    $statement->execute([$attemptKey]);
                    $error = 'Too many failed sign-in attempts. Sign-in is locked for 5 minutes.';
                } else {
                    $statement = $pdo->prepare(
                        'UPDATE login_attempts SET failed_attempts = ?, locked_until = NULL WHERE attempt_key = ?'
                    );
                    $statement->execute([$failedAttempts, $attemptKey]);
                    $remainingAttempts = 5 - $failedAttempts;
                    $error = 'Email or password is incorrect. ' . $remainingAttempts
                        . ' attempt' . ($remainingAttempts === 1 ? '' : 's') . ' remaining before a 5-minute lock.';
                }
                $pdo->commit();
            } else {
                $statement = $pdo->prepare('DELETE FROM login_attempts WHERE attempt_key = ?');
                $statement->execute([$attemptKey]);
                $pdo->commit();
                session_regenerate_id(true);
                unset($user['password']);
                $_SESSION['user'] = $user;
                redirect(dashboard_path());
            }
        }
    } catch (InvalidArgumentException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $error = $exception->getMessage();
    } catch (PDOException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('RegistrarConnect sign-in failed: ' . $exception->getMessage());
        $error = 'Sign-in is temporarily unavailable. Please try again shortly.';
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Sign in · ReConnect</title>
    <link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= e(url('assets/css/style.css')) ?>">
    <script>(()=>{if(localStorage.getItem('registrarconnect-theme')==='dark')document.documentElement.dataset.theme='dark'})()</script>
</head>
<body>
<div class="auth-page">
    <section class="auth-showcase">
        <div class="auth-background" aria-hidden="true"></div>
        <div class="auth-brand"><img class="brand-mark" src="<?= e(url('assets/images/celtech-registrarconnect-logo.png')) ?>" alt="Celtech College RegistrarConnect logo"><span><strong>CELTECH COLLEGE</strong><b>ReConnect</b><small>OLONGAPO CITY</small></span></div><div class="login-orb"></div>
        <div class="auth-copy"><span class="auth-kicker">CELTECH COLLEGE · STUDENT &amp; STAFF PORTAL</span><h1>Academic services,<br>within reach.</h1><p>Students can request and track documents, while authorized registrar staff review requests and manage student accounts.</p></div>
        <div class="auth-proof">CELTECH COLLEGE OF OLONGAPO CITY <span>·</span> ACADEMIC SERVICES</div>
    </section>
    <main class="auth-panel">
        <button class="theme-toggle auth-theme" type="button" aria-label="Toggle dark mode">☾</button>
        <form class="auth-card" method="post" action="<?= e(url('auth/login.php')) ?>">
            <h2>Welcome back</h2><p>Choose your account type to continue.</p>
            <?php if ($error): ?><div class="alert alert-error auth-notice" role="alert"><?= e($error) ?></div><?php endif; ?>
            <?php if ($message = flash('success')): ?><div class="alert alert-success auth-notice"><?= e($message) ?></div><?php endif; ?>
            <?= csrf_field() ?>
            <fieldset class="login-role-field">
                <legend>Sign in as</legend>
                <div class="login-role-options">
                    <label><input type="radio" name="account_type" value="student" <?= ($_POST['account_type'] ?? 'student') === 'student' ? 'checked' : '' ?>><span>Student</span></label>
                    <label><input type="radio" name="account_type" value="staff" <?= ($_POST['account_type'] ?? '') === 'staff' ? 'checked' : '' ?>><span>Staff</span></label>
                </div>
                <small class="field-hint">Staff sign-in is for registrar and administrator accounts.</small>
            </fieldset>
            <div class="field"><label for="email">Email address</label><input id="email" name="email" type="email" autocomplete="username" maxlength="190" required value="<?= e($_POST['email'] ?? '') ?>" placeholder="you@school.edu"></div>
            <div class="field"><label for="password">Password</label><input id="password" name="password" type="password" autocomplete="current-password" required placeholder="Enter your password"></div>
            <button class="btn btn-primary auth-submit" type="submit">Sign in <span aria-hidden="true">→</span></button>
            <div class="auth-foot">New to ReConnect? <a href="<?= e(url('auth/register.php')) ?>">Create a student account</a></div>
        </form>
    </main>
</div>
<script src="<?= e(url('assets/js/app.js')) ?>" defer></script>
</body>
</html>
