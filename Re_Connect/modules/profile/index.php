<?php
require_once __DIR__ . '/../../includes/auth.php';

$isAdmin = is_admin();
$currentUser = current_user();
$targetId = (int) $currentUser['id'];
if ($isAdmin && isset($_GET['user_id'])) {
    $targetId = filter_var($_GET['user_id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
}

$error = null;
$uploadedFilename = null;
$statement = $pdo->prepare(
    'SELECT id, full_name AS name, email, student_no, role, profile_photo
     FROM users WHERE id = ?'
);
$statement->execute([$targetId]);
$targetUser = $statement->fetch() ?: null;
if (!$targetUser) {
    http_response_code(404);
    exit('The requested user profile could not be found.');
}
$oldPhoto = $targetUser['profile_photo'] ?? null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$isAdmin) {
        http_response_code(403);
        exit('Only an administrator can edit user profiles.');
    }

    try {
        verify_csrf();
        $action = post_string('action', 'Action', 20);
        $targetId = post_id('user_id', 'User profile');
        $statement = $pdo->prepare(
            'SELECT id, full_name AS name, email, student_no, role, profile_photo
             FROM users WHERE id = ?'
        );
        $statement->execute([$targetId]);
        $targetUser = $statement->fetch() ?: null;
        if (!$targetUser) {
            throw new InvalidArgumentException('That user profile could not be found.');
        }
        $oldPhoto = $targetUser['profile_photo'] ?? null;

        if ($action === 'remove_photo') {
            $statement = $pdo->prepare('UPDATE users SET profile_photo = NULL WHERE id = ?');
            $statement->execute([$targetId]);
            if ($oldPhoto !== null && preg_match('/\A[a-f0-9]{32}\.(?:jpg|png|webp)\z/', $oldPhoto)) {
                $oldPath = __DIR__ . '/../../uploads/profile-photos/' . $oldPhoto;
                if (is_file($oldPath) && !unlink($oldPath)) {
                    error_log('ReConnect could not remove old profile photo: ' . $oldPath);
                }
            }
            flash('success', 'Profile photo removed.');
            redirect('modules/profile/index.php?user_id=' . $targetId);
        }

        if ($action !== 'save_profile') {
            throw new InvalidArgumentException('Choose a valid profile action.');
        }

        $name = post_string('full_name', 'Full name', 150);
        $email = strtolower(post_string('email', 'Email address', 190));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Enter a valid email address.');
        }
        $studentNumber = $targetUser['role'] === 'student'
            ? post_string('student_no', 'Student number', 60, false)
            : $targetUser['student_no'];
        $newPhoto = $oldPhoto;
        $file = $_FILES['profile_photo'] ?? null;

        if ($file !== null) {
            if (!is_array($file) || !isset($file['error']) || !is_int($file['error'])) {
                throw new InvalidArgumentException('The uploaded photo could not be read.');
            }
            if ($file['error'] !== UPLOAD_ERR_NO_FILE) {
                if ($file['error'] !== UPLOAD_ERR_OK) {
                    $message = match ($file['error']) {
                        UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'The photo must be 5 MB or smaller.',
                        UPLOAD_ERR_PARTIAL => 'The photo upload was incomplete. Please try again.',
                        UPLOAD_ERR_NO_TMP_DIR, UPLOAD_ERR_CANT_WRITE => 'The server could not save the photo. Please try again later.',
                        default => 'The photo upload failed. Please choose another image and try again.',
                    };
                    throw new InvalidArgumentException($message);
                }
                if (!isset($file['tmp_name'], $file['size'])
                    || !is_string($file['tmp_name'])
                    || !is_int($file['size'])
                    || $file['size'] < 1
                    || $file['size'] > 5 * 1024 * 1024
                    || !is_uploaded_file($file['tmp_name'])) {
                    throw new InvalidArgumentException('Choose a valid image no larger than 5 MB.');
                }

                $imageInfo = getimagesize($file['tmp_name']);
                $allowedTypes = [
                    IMAGETYPE_JPEG => ['mime' => 'image/jpeg', 'extension' => 'jpg'],
                    IMAGETYPE_PNG => ['mime' => 'image/png', 'extension' => 'png'],
                    IMAGETYPE_WEBP => ['mime' => 'image/webp', 'extension' => 'webp'],
                ];
                if ($imageInfo === false
                    || !isset($allowedTypes[$imageInfo[2]])
                    || ($imageInfo['mime'] ?? '') !== $allowedTypes[$imageInfo[2]]['mime']) {
                    throw new InvalidArgumentException('Upload a valid JPEG, PNG, or WebP image.');
                }
                if ($imageInfo[0] > 3000 || $imageInfo[1] > 3000) {
                    throw new InvalidArgumentException('The photo dimensions must not exceed 3000 by 3000 pixels.');
                }

                $uploadDirectory = __DIR__ . '/../../uploads/profile-photos';
                if (!is_dir($uploadDirectory)
                    && !mkdir($uploadDirectory, 0755, true)
                    && !is_dir($uploadDirectory)) {
                    throw new RuntimeException('Profile photo directory could not be created.');
                }
                $uploadedFilename = bin2hex(random_bytes(16)) . '.' . $allowedTypes[$imageInfo[2]]['extension'];
                if (!move_uploaded_file($file['tmp_name'], $uploadDirectory . '/' . $uploadedFilename)) {
                    $uploadedFilename = null;
                    throw new RuntimeException('Profile photo could not be moved into storage.');
                }
                $newPhoto = $uploadedFilename;
            }
        }

        $statement = $pdo->prepare(
            'UPDATE users SET full_name = ?, email = ?, student_no = ?, profile_photo = ? WHERE id = ?'
        );
        $statement->execute([$name, $email, $studentNumber ?: null, $newPhoto, $targetId]);

        if ($uploadedFilename !== null && $oldPhoto !== null
            && preg_match('/\A[a-f0-9]{32}\.(?:jpg|png|webp)\z/', $oldPhoto)) {
            $oldPath = __DIR__ . '/../../uploads/profile-photos/' . $oldPhoto;
            if (is_file($oldPath) && !unlink($oldPath)) {
                error_log('ReConnect could not remove replaced profile photo: ' . $oldPath);
            }
        }

        flash('success', 'Profile saved.');
        redirect('modules/profile/index.php?user_id=' . $targetId);
    } catch (InvalidArgumentException $exception) {
        if ($uploadedFilename !== null) {
            $newPath = __DIR__ . '/../../uploads/profile-photos/' . $uploadedFilename;
            if (is_file($newPath)) {
                unlink($newPath);
            }
        }
        $error = $exception->getMessage();
    } catch (RuntimeException $exception) {
        if ($uploadedFilename !== null) {
            $newPath = __DIR__ . '/../../uploads/profile-photos/' . $uploadedFilename;
            if (is_file($newPath)) {
                unlink($newPath);
            }
        }
        error_log('ReConnect profile photo storage failed: ' . $exception->getMessage());
        $error = 'We could not store the profile photo. Please check the server upload folder and try again.';
    } catch (PDOException $exception) {
        if ($uploadedFilename !== null) {
            $newPath = __DIR__ . '/../../uploads/profile-photos/' . $uploadedFilename;
            if (is_file($newPath)) {
                unlink($newPath);
            }
        }
        error_log('ReConnect profile update failed: ' . $exception->getMessage());
        $error = $exception->getCode() === '23000'
            ? 'That email address or student number is already assigned to an account.'
            : 'We could not save the profile. Please try again.';
    }
}

$profiles = $isAdmin
    ? $pdo->query('SELECT id, full_name, email, role, is_active FROM users ORDER BY role, full_name')->fetchAll()
    : [];
$photoUrl = profile_photo_url($targetUser['profile_photo'] ?? null);
require __DIR__ . '/../../includes/header.php';
?>
<div class="page-heading">
    <div>
        <h2><?= $isAdmin ? 'Manage profiles' : 'My profile' ?></h2>
        <p><?= $isAdmin ? 'Only administrators can change student and staff profile information.' : 'View your account details. Contact an administrator to request changes.' ?></p>
    </div>
</div>
<?php if ($error): ?><div class="alert alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>
<?php if ($isAdmin): ?>
    <section class="card card-pad profile-list-card">
        <h3 class="section-title">Student and staff accounts</h3>
        <p class="section-subtitle">Select an account to edit its profile information and photo.</p>
        <div class="table-wrap"><table>
            <thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Access</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($profiles as $profile): ?>
                <tr>
                    <td class="product-name"><?= e($profile['full_name']) ?></td>
                    <td><?= e($profile['email']) ?></td>
                    <td><?= e(ucfirst($profile['role'])) ?></td>
                    <td><?= (int) $profile['is_active'] ? 'Active' : 'Disabled' ?></td>
                    <td><a class="btn btn-secondary btn-small" href="<?= e(url('modules/profile/index.php?user_id=' . (int) $profile['id'])) ?>">Edit profile</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    </section>
<?php endif; ?>
<section class="card card-pad profile-card">
    <div class="profile-summary">
        <?php if ($photoUrl): ?>
            <img class="profile-photo" src="<?= e($photoUrl) ?>" alt="Profile photo">
        <?php else: ?>
            <span class="profile-photo profile-photo-placeholder" aria-hidden="true"><?= e(strtoupper(substr($targetUser['name'] ?? 'U', 0, 1))) ?></span>
        <?php endif; ?>
        <div>
            <h3 class="section-title"><?= e($targetUser['name']) ?></h3>
            <p class="section-subtitle"><?= e(ucfirst($targetUser['role'])) ?> account · <?= e($targetUser['email']) ?></p>
        </div>
    </div>
    <?php if ($isAdmin): ?>
        <form class="profile-form" method="post" enctype="multipart/form-data" action="<?= e(url('modules/profile/index.php?user_id=' . (int) $targetUser['id'])) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="user_id" value="<?= (int) $targetUser['id'] ?>">
            <input type="hidden" name="action" value="save_profile">
            <div class="field">
                <label for="full_name">Full name</label>
                <input id="full_name" name="full_name" maxlength="150" required value="<?= e($_POST['full_name'] ?? $targetUser['name']) ?>" autocomplete="name">
            </div>
            <div class="field">
                <label for="email">Email address</label>
                <input id="email" name="email" type="email" maxlength="190" required value="<?= e($_POST['email'] ?? $targetUser['email']) ?>" autocomplete="email">
            </div>
            <?php if ($targetUser['role'] === 'student'): ?>
                <div class="field">
                    <label for="student_no">Student number</label>
                    <input id="student_no" name="student_no" maxlength="60" value="<?= e($_POST['student_no'] ?? $targetUser['student_no'] ?? '') ?>">
                </div>
            <?php endif; ?>
            <div class="field">
                <label for="profile_photo">Profile photo</label>
                <input id="profile_photo" name="profile_photo" type="file" accept="image/jpeg,image/png,image/webp">
                <span class="field-hint">JPEG, PNG, or WebP. Maximum 5 MB and 3000 × 3000 pixels.</span>
            </div>
            <div class="form-actions">
                <button class="btn btn-primary" type="submit">Save profile</button>
                <?php if ($photoUrl): ?>
                    <button class="btn btn-secondary" type="submit" form="remove-profile-photo">Remove photo</button>
                <?php endif; ?>
            </div>
        </form>
        <?php if ($photoUrl): ?>
            <form id="remove-profile-photo" method="post" action="<?= e(url('modules/profile/index.php')) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="user_id" value="<?= (int) $targetUser['id'] ?>">
                <input type="hidden" name="action" value="remove_photo">
            </form>
        <?php endif; ?>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
