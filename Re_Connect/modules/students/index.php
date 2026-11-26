<?php
require_once __DIR__ . '/../../includes/auth.php';
require_staff();

$pageTitle = 'Student accounts';
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        verify_csrf();
        $action = post_string('action', 'Action', 20);

        if ($action === 'create' || $action === 'update') {
            $studentId = $action === 'update' ? post_id('student_id', 'Student') : null;
            $name = post_string('full_name', 'Full name', 150);
            $email = strtolower(post_string('email', 'Email address', 190));
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new InvalidArgumentException('Enter a valid email address.');
            }
            $studentNumber = post_string('student_no', 'Student number', 60);
            $password = post_string('password', 'Temporary password', 255, $action === 'create');

            if ($password !== '' && strlen($password) < 10) {
                throw new InvalidArgumentException('Password must be at least 10 characters long.');
            }

            if ($action === 'create') {
                $statement = $pdo->prepare(
                    'INSERT INTO users (full_name, email, student_no, password_hash, role)
                     VALUES (?, ?, ?, ?, "student")'
                );
                $statement->execute([$name, $email, $studentNumber, password_hash($password, PASSWORD_DEFAULT)]);
                flash('success', 'Student account created.');
            } elseif ($password !== '') {
                $statement = $pdo->prepare(
                    'UPDATE users SET full_name = ?, email = ?, student_no = ?, password_hash = ?
                     WHERE id = ? AND role = "student"'
                );
                $statement->execute([$name, $email, $studentNumber, password_hash($password, PASSWORD_DEFAULT), $studentId]);
                if ($statement->rowCount() === 0) {
                    $check = $pdo->prepare('SELECT id FROM users WHERE id = ? AND role = "student"');
                    $check->execute([$studentId]);
                    if (!$check->fetchColumn()) {
                        throw new InvalidArgumentException('That student account could not be found.');
                    }
                }
                flash('success', 'Student account updated, including its password.');
            } else {
                $statement = $pdo->prepare(
                    'UPDATE users SET full_name = ?, email = ?, student_no = ?
                     WHERE id = ? AND role = "student"'
                );
                $statement->execute([$name, $email, $studentNumber, $studentId]);
                if ($statement->rowCount() === 0) {
                    $check = $pdo->prepare('SELECT id FROM users WHERE id = ? AND role = "student"');
                    $check->execute([$studentId]);
                    if (!$check->fetchColumn()) {
                        throw new InvalidArgumentException('That student account could not be found.');
                    }
                }
                flash('success', 'Student account updated.');
            }
            redirect('modules/students/index.php');
        }

        if ($action === 'toggle') {
            $studentId = post_id('student_id', 'Student');
            $statement = $pdo->prepare(
                'UPDATE users SET is_active = 1 - is_active WHERE id = ? AND role = "student"'
            );
            $statement->execute([$studentId]);
            if ($statement->rowCount() === 0) {
                throw new InvalidArgumentException('That student account could not be found.');
            }
            flash('success', 'Student sign-in access updated.');
            redirect('modules/students/index.php');
        }

        if ($action === 'delete') {
            $studentId = post_id('student_id', 'Student');
            $pdo->beginTransaction();
            $statement = $pdo->prepare('SELECT id FROM users WHERE id = ? AND role = "student" FOR UPDATE');
            $statement->execute([$studentId]);
            if (!$statement->fetchColumn()) {
                throw new InvalidArgumentException('That student account could not be found.');
            }
            $statement = $pdo->prepare('SELECT COUNT(*) FROM document_requests WHERE student_id = ?');
            $statement->execute([$studentId]);
            $hasRequests = (int) $statement->fetchColumn() > 0;
            if ($hasRequests) {
                $statement = $pdo->prepare('UPDATE users SET is_active = 0 WHERE id = ?');
                $statement->execute([$studentId]);
                $message = 'This student has request history, so the account was disabled instead of deleted.';
            } else {
                $statement = $pdo->prepare('DELETE FROM users WHERE id = ? AND role = "student"');
                $statement->execute([$studentId]);
                $message = 'Student account permanently deleted.';
            }
            $pdo->commit();
            flash('success', $message);
            redirect('modules/students/index.php');
        }

        throw new InvalidArgumentException('Choose a valid student account action.');
    } catch (InvalidArgumentException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $error = $exception->getMessage();
    } catch (PDOException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($exception->getCode() === '23000') {
            $error = 'That email address or student number is already assigned to an account.';
        } else {
            error_log('RegistrarConnect student account operation failed: ' . $exception->getMessage());
            $error = 'We could not save this student account. Please try again.';
        }
    }
}

$editId = filter_input(INPUT_GET, 'edit', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$editing = null;
if ($editId) {
    $statement = $pdo->prepare(
        'SELECT id, full_name, email, student_no FROM users WHERE id = ? AND role = "student"'
    );
    $statement->execute([$editId]);
    $editing = $statement->fetch() ?: null;
    if (!$editing) {
        $error = 'That student account could not be found.';
    }
}

$students = $pdo->query(
    'SELECT u.id, u.full_name, u.email, u.student_no, u.is_active, u.created_at,
            COUNT(r.id) AS request_count
     FROM users u
     LEFT JOIN document_requests r ON r.student_id = u.id
     WHERE u.role = "student"
     GROUP BY u.id
     ORDER BY u.full_name, u.id'
)->fetchAll();

require __DIR__ . '/../../includes/header.php';
?>
<div class="page-heading"><div><h2>Student accounts</h2><p>Create and maintain student portal accounts. Accounts with request history are retained for the record.</p></div></div>
<?php if ($error): ?><div class="alert alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>
<section class="card card-pad student-account-form">
    <h3 class="section-title"><?= $editing ? 'Edit student account' : 'Add a student' ?></h3>
    <p class="section-subtitle"><?= $editing ? 'Leave the password blank to keep the current password.' : 'The student can sign in using this email and temporary password.' ?></p>
    <form class="admin-add-form student-create-form" method="post" action="<?= e(url('modules/students/index.php')) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="<?= $editing ? 'update' : 'create' ?>">
        <?php if ($editing): ?><input type="hidden" name="student_id" value="<?= (int) $editing['id'] ?>"><?php endif; ?>
        <div class="form-grid">
            <div class="field"><label for="full_name">Full name</label><input id="full_name" name="full_name" maxlength="150" required value="<?= e($editing['full_name'] ?? '') ?>"></div>
            <div class="field"><label for="email">Email address</label><input id="email" name="email" type="email" maxlength="190" required value="<?= e($editing['email'] ?? '') ?>"></div>
            <div class="field"><label for="student_no">Student number</label><input id="student_no" name="student_no" maxlength="60" required value="<?= e($editing['student_no'] ?? '') ?>"></div>
            <div class="field"><label for="password"><?= $editing ? 'New password (optional)' : 'Temporary password' ?></label><input id="password" name="password" type="password" minlength="10" maxlength="255" <?= $editing ? '' : 'required' ?> autocomplete="new-password"><span class="field-hint">At least 10 characters<?= $editing ? '; leave blank to keep current password.' : '.' ?></span></div>
        </div>
        <div class="form-actions"><button class="btn btn-primary" type="submit"><?= $editing ? 'Save changes' : 'Create student account' ?></button><?php if ($editing): ?><a class="btn btn-secondary" href="<?= e(url('modules/students/index.php')) ?>">Cancel</a><?php endif; ?></div>
    </form>
</section>
<section class="card student-table-card">
    <div class="requests-table-heading"><div><h3 class="section-title">Registered students</h3><p class="section-subtitle"><?= count($students) ?> student account(s)</p></div><input class="search-input" type="search" placeholder="Search students..." aria-label="Search students" data-table-search="#students-table"></div>
    <div class="table-wrap"><table id="students-table"><thead><tr><th>Student</th><th>Student number</th><th>Account status</th><th>Requests</th><th>Created</th><th>Actions</th></tr></thead><tbody>
    <?php foreach ($students as $student): ?><tr>
        <td class="product-name"><?= e($student['full_name']) ?><br><span class="muted"><?= e($student['email']) ?></span></td>
        <td><?= e($student['student_no']) ?></td>
        <td><span class="badge <?= (int) $student['is_active'] ? '' : 'badge-out' ?>"><?= (int) $student['is_active'] ? 'Active' : 'Disabled' ?></span></td>
        <td><?= (int) $student['request_count'] ?></td>
        <td><?= e(date('M j, Y', strtotime($student['created_at']))) ?></td>
        <td><div class="actions">
            <a class="btn btn-secondary btn-small" href="<?= e(url('modules/students/index.php?edit=' . (int) $student['id'])) ?>">Edit</a>
            <form method="post" action="<?= e(url('modules/students/index.php')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="student_id" value="<?= (int) $student['id'] ?>"><button class="btn btn-secondary btn-small" type="submit"><?= (int) $student['is_active'] ? 'Disable' : 'Enable' ?></button></form>
            <form method="post" action="<?= e(url('modules/students/index.php')) ?>" data-confirm="Delete this student account? Accounts with request history will be disabled instead to preserve records."><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="student_id" value="<?= (int) $student['id'] ?>"><button class="btn btn-danger btn-small" type="submit">Delete</button></form>
        </div></td>
    </tr><?php endforeach; ?>
    <?php if (!$students): ?><tr><td colspan="6"><div class="empty-state"><strong>No student accounts yet</strong>Create a student account using the form above.</div></td></tr><?php endif; ?>
    </tbody></table></div>
</section>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
