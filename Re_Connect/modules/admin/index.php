<?php
require_once __DIR__ . '/../../includes/auth.php';
require_admin();

$pageTitle = 'System settings';
$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        verify_csrf();
        $action = post_string('action', 'Action', 40);

        if ($action === 'add_document_type') {
            $name = post_string('name', 'Document name', 150);
            $description = post_string('description', 'Description', 255);
            $statement = $pdo->prepare(
                'INSERT INTO document_types (name, description, is_active)
                 VALUES (?, ?, 1)'
            );
            $statement->execute([$name, $description]);
            flash('success', 'Document type added.');
            redirect('modules/admin/index.php');
        }

        if ($action === 'toggle_document_type') {
            $documentTypeId = post_id('document_type_id', 'Document type');
            $statement = $pdo->prepare(
                'UPDATE document_types SET is_active = 1 - is_active WHERE id = ?'
            );
            $statement->execute([$documentTypeId]);
            if ($statement->rowCount() === 0) {
                throw new InvalidArgumentException('That document type could not be found.');
            }
            flash('success', 'Document type availability updated.');
            redirect('modules/admin/index.php');
        }

        if ($action === 'add_registrar') {
            $name = post_string('name', 'Name', 150);
            $email = strtolower(post_string('email', 'Email', 190));
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new InvalidArgumentException('Enter a valid email address.');
            }
            $password = post_string('password', 'Temporary password', 255);
            if (strlen($password) < 10) {
                throw new InvalidArgumentException('Password must be at least 10 characters long.');
            }
            $statement = $pdo->prepare(
                'INSERT INTO users (full_name, email, password_hash, role)
                 VALUES (?, ?, ?, "registrar")'
            );
            $statement->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT)]);
            flash('success', 'Registrar account created.');
            redirect('modules/admin/index.php');
        }

        if ($action === 'toggle_registrar') {
            $registrarId = post_id('registrar_id', 'Registrar account');
            $statement = $pdo->prepare(
                'UPDATE users SET is_active = 1 - is_active WHERE id = ? AND role = "registrar"'
            );
            $statement->execute([$registrarId]);
            if ($statement->rowCount() === 0) {
                throw new InvalidArgumentException('That registrar account could not be found.');
            }
            flash('success', 'Registrar access updated.');
            redirect('modules/admin/index.php');
        }

        throw new InvalidArgumentException('Choose a valid system settings action.');
    } catch (InvalidArgumentException $exception) {
        $error = $exception->getMessage();
    } catch (PDOException $exception) {
        if ($exception->getCode() === '23000') {
            $error = 'That email address or document type is already in use.';
        } else {
            error_log('RegistrarConnect administration update failed: ' . $exception->getMessage());
            $error = 'We could not save this change. Please try again.';
        }
    }
}

$documentTypes = $pdo->query(
    'SELECT id, name, description, is_active FROM document_types ORDER BY sort_order, name'
)->fetchAll();
$registrars = $pdo->query(
    "SELECT id, full_name, email, is_active, created_at
     FROM users WHERE role = 'registrar' ORDER BY full_name"
)->fetchAll();

require __DIR__ . '/../../includes/header.php';
?>
<div class="page-heading"><div><h2>Institution settings</h2><p>Manage registrar access and the academic documents available to students.</p></div></div>
<?php if ($error): ?><div class="alert alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>
<div class="admin-settings-grid">
    <section class="card card-pad">
        <h3 class="section-title">Available document types</h3>
        <p class="section-subtitle">Inactive types cannot be selected for new requests. Existing request records remain available.</p>
        <form class="admin-add-form" method="post" action="<?= e(url('modules/admin/index.php')) ?>">
            <?= csrf_field() ?><input type="hidden" name="action" value="add_document_type">
            <div class="field"><label for="document_name">Document name</label><input id="document_name" name="name" maxlength="150" required></div>
            <div class="field"><label for="document_description">Description</label><input id="document_description" name="description" maxlength="255" required></div>
            <button class="btn btn-primary" type="submit">Add document type</button>
        </form>
        <div class="table-wrap"><table><thead><tr><th>Document</th><th>Description</th><th>Availability</th><th></th></tr></thead><tbody>
        <?php foreach ($documentTypes as $type): ?><tr>
            <td class="product-name"><?= e($type['name']) ?></td><td><?= e($type['description']) ?></td>
            <td><span class="badge <?= (int) $type['is_active'] ? '' : 'badge-out' ?>"><?= (int) $type['is_active'] ? 'Active' : 'Inactive' ?></span></td>
            <td><form method="post" action="<?= e(url('modules/admin/index.php')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="toggle_document_type"><input type="hidden" name="document_type_id" value="<?= (int) $type['id'] ?>"><button class="btn btn-secondary btn-small" type="submit"><?= (int) $type['is_active'] ? 'Deactivate' : 'Activate' ?></button></form></td>
        </tr><?php endforeach; ?>
        <?php if (!$documentTypes): ?><tr><td colspan="4" class="muted">No document types have been configured.</td></tr><?php endif; ?>
        </tbody></table></div>
    </section>
    <section class="card card-pad">
        <h3 class="section-title">Registrar accounts</h3>
        <p class="section-subtitle">Only authorized registrar personnel should have staff access.</p>
        <form class="admin-add-form" method="post" action="<?= e(url('modules/admin/index.php')) ?>">
            <?= csrf_field() ?><input type="hidden" name="action" value="add_registrar">
            <div class="field"><label for="registrar_name">Full name</label><input id="registrar_name" name="name" maxlength="150" required></div>
            <div class="field"><label for="registrar_email">Email address</label><input id="registrar_email" name="email" type="email" maxlength="190" required></div>
            <div class="field"><label for="registrar_password">Temporary password</label><input id="registrar_password" name="password" type="password" minlength="10" maxlength="255" required><span class="field-hint">At least 10 characters.</span></div>
            <button class="btn btn-primary" type="submit">Create registrar account</button>
        </form>
        <div class="table-wrap"><table><thead><tr><th>Registrar</th><th>Account</th><th>Access</th><th></th></tr></thead><tbody>
        <?php foreach ($registrars as $registrar): ?><tr>
            <td class="product-name"><?= e($registrar['full_name']) ?></td><td><?= e($registrar['email']) ?></td>
            <td><span class="badge <?= (int) $registrar['is_active'] ? '' : 'badge-out' ?>"><?= (int) $registrar['is_active'] ? 'Active' : 'Disabled' ?></span></td>
            <td><form method="post" action="<?= e(url('modules/admin/index.php')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="toggle_registrar"><input type="hidden" name="registrar_id" value="<?= (int) $registrar['id'] ?>"><button class="btn btn-secondary btn-small" type="submit"><?= (int) $registrar['is_active'] ? 'Disable' : 'Enable' ?></button></form></td>
        </tr><?php endforeach; ?>
        <?php if (!$registrars): ?><tr><td colspan="4" class="muted">No registrar accounts have been added.</td></tr><?php endif; ?>
        </tbody></table></div>
    </section>
</div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
