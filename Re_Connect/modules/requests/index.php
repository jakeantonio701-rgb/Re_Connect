<?php
require_once __DIR__ . '/../../includes/auth.php';

$isStaff = is_staff();
$pageTitle = $isStaff ? 'Request queue' : 'My requests';
$documentTypes = $isStaff ? [] : document_types($pdo);
$filterStatus = $_GET['status'] ?? '';
if (!is_string($filterStatus) || !array_key_exists($filterStatus, request_statuses())) {
    $filterStatus = '';
}
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        verify_csrf();
        if ($isStaff) {
            $requestId = post_id('request_id', 'Request');
            $quickStatus = post_string('quick_status', 'Request action', 40, false);
            $note = post_string('staff_note', 'Staff note', 2000, false);
            $pdo->beginTransaction();
            $statement = $pdo->prepare(
                'SELECT status, registrar_remarks FROM document_requests WHERE id = ? FOR UPDATE'
            );
            $statement->execute([$requestId]);
            $existing = $statement->fetch();
            if (!$existing) {
                throw new InvalidArgumentException('That request could not be found.');
            }
            $status = $quickStatus !== '' ? $quickStatus : $existing['status'];
            $allowedTransitions = [
                'Pending' => ['Under Review', 'Rejected'],
                'Under Review' => ['Processing', 'Rejected'],
                'Processing' => ['Ready for Release', 'Rejected'],
                'Ready for Release' => ['Completed', 'Rejected'],
                'Rejected' => ['Under Review'],
                'Completed' => [],
            ];
            if ($status !== $existing['status']
                && !in_array($status, $allowedTransitions[$existing['status']] ?? [], true)) {
                throw new InvalidArgumentException('This request cannot move from its current status to that status.');
            }
            if ($status === 'Rejected' && $note === '') {
                throw new InvalidArgumentException('Add a note explaining why the request was declined.');
            }
            $statement = $pdo->prepare(
                'UPDATE document_requests SET status = ?, registrar_remarks = ? WHERE id = ?'
            );
            $statement->execute([$status, $note !== '' ? $note : null, $requestId]);
            if ($existing['status'] !== $status || $existing['registrar_remarks'] !== ($note !== '' ? $note : null)) {
                $statement = $pdo->prepare(
                    'INSERT INTO request_status_history (request_id, changed_by, old_status, new_status, remarks)
                     VALUES (?, ?, ?, ?, ?)'
                );
                $statement->execute([$requestId, (int) current_user()['id'], $existing['status'], $status, $note !== '' ? $note : null]);
            }
            $pdo->commit();
            flash('success', $status === $existing['status'] ? 'Registrar note saved.' : 'Request status updated to ' . $status . '.');
            redirect('modules/requests/index.php');
        }

        $studentNumber = post_string('student_number', 'Student number', 60);
        $documentTypeId = post_id('document_type_id', 'Document type');
        $statement = $pdo->prepare('SELECT id FROM document_types WHERE id = ? AND is_active = 1');
        $statement->execute([$documentTypeId]);
        if (!$statement->fetchColumn()) {
            throw new InvalidArgumentException('Choose an available document type.');
        }
        $academicPeriod = post_string('academic_period', 'Academic period', 100, false);
        $purpose = post_string('purpose', 'Purpose', 100);
        $pdo->beginTransaction();
        $statement = $pdo->prepare('SELECT student_no FROM users WHERE id = ? FOR UPDATE');
        $statement->execute([(int) current_user()['id']]);
        $savedStudentNumber = $statement->fetchColumn();
        if ($savedStudentNumber === false) {
            throw new InvalidArgumentException('Your account could not be found. Please sign in again.');
        }
        if ($savedStudentNumber !== null && $savedStudentNumber !== $studentNumber) {
            throw new InvalidArgumentException('The student number does not match your account.');
        }
        if ($savedStudentNumber === null) {
            $statement = $pdo->prepare('UPDATE users SET student_no = ? WHERE id = ?');
            $statement->execute([$studentNumber, (int) current_user()['id']]);
        }
        $statement = $pdo->prepare(
            'INSERT INTO document_requests (student_id, document_type_id, academic_period, purpose)
             VALUES (?, ?, ?, ?)'
        );
        $statement->execute([
            (int) current_user()['id'],
            $documentTypeId,
            $academicPeriod !== '' ? $academicPeriod : null,
            $purpose,
        ]);
        $requestId = (int) $pdo->lastInsertId();
        $statement = $pdo->prepare(
            "INSERT INTO request_status_history (request_id, changed_by, old_status, new_status, remarks)
             VALUES (?, ?, NULL, 'Pending', NULL)"
        );
        $statement->execute([$requestId, (int) current_user()['id']]);
        $pdo->commit();
        flash('success', 'Your document request has been submitted.');
        redirect('modules/requests/index.php');
    } catch (InvalidArgumentException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $error = $exception->getMessage();
    } catch (PDOException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('RegistrarConnect request operation failed: ' . $exception->getMessage());
        $error = 'We could not save this request. Please try again.';
    }
}

if ($isStaff) {
    $requestSql = 'SELECT r.id, r.status, r.purpose, r.academic_period, r.created_at,
                          r.registrar_remarks, dt.name AS document_type,
                          u.full_name AS student_name, u.email AS student_email, u.student_no AS student_number
                   FROM document_requests r
                   JOIN users u ON u.id = r.student_id
                   JOIN document_types dt ON dt.id = r.document_type_id';
    if ($filterStatus !== '') {
        $statement = $pdo->prepare(
            $requestSql . ' WHERE r.status = ?
             ORDER BY FIELD(r.status, "Pending", "Under Review", "Processing", "Ready for Release", "Completed", "Rejected"),
                      r.created_at ASC, r.id ASC'
        );
        $statement->execute([$filterStatus]);
        $requests = $statement->fetchAll();
    } else {
        $requests = $pdo->query(
            $requestSql . ' ORDER BY FIELD(r.status, "Pending", "Under Review", "Processing", "Ready for Release", "Completed", "Rejected"),
                           r.created_at ASC, r.id ASC'
        )->fetchAll();
    }
} else {
    $requestSql = 'SELECT r.id, r.status, r.purpose, r.academic_period, r.created_at,
                          r.registrar_remarks, dt.name AS document_type
                   FROM document_requests r
                   JOIN document_types dt ON dt.id = r.document_type_id
                   WHERE r.student_id = ?';
    if ($filterStatus !== '') {
        $statement = $pdo->prepare($requestSql . ' AND r.status = ? ORDER BY r.created_at DESC, r.id DESC');
        $statement->execute([(int) current_user()['id'], $filterStatus]);
    } else {
        $statement = $pdo->prepare($requestSql . ' ORDER BY r.created_at DESC, r.id DESC');
        $statement->execute([(int) current_user()['id']]);
    }
    $requests = $statement->fetchAll();
}

$historyByRequest = [];
if ($requests) {
    $requestIds = array_map(static function (array $request): int {
        return (int) $request['id'];
    }, $requests);
    $placeholders = implode(',', array_fill(0, count($requestIds), '?'));
    $statement = $pdo->prepare(
        'SELECT h.request_id, h.old_status AS previous_status, h.new_status,
                h.remarks AS note, h.created_at, u.full_name AS changed_by_name
         FROM request_status_history h LEFT JOIN users u ON u.id = h.changed_by
         WHERE h.request_id IN (' . $placeholders . ')
         ORDER BY h.created_at DESC, h.id DESC'
    );
    $statement->execute($requestIds);
    foreach ($statement->fetchAll() as $history) {
        $historyByRequest[(int) $history['request_id']][] = $history;
    }
}

require __DIR__ . '/../../includes/header.php';
?>
<div class="page-heading">
    <div><h2><?= $isStaff ? 'Student document requests' : 'Request an academic document' ?></h2>
        <p><?= $isStaff ? 'Review student details, process requests, and keep each status up to date.' : 'Submit a request and return here any time to see its latest status.' ?></p></div>
</div>
<?php if ($error): ?><div class="alert alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>
<?php if (!$isStaff): ?>
<section class="card card-pad request-form-card">
    <h3 class="section-title">New document request</h3><p class="section-subtitle">Please enter your student details and how you plan to use the document.</p>
    <form method="post" action="<?= e(url('modules/requests/index.php')) ?>">
        <?= csrf_field() ?>
        <div class="form-grid">
            <div class="field"><label for="student_number">Student number</label><input id="student_number" name="student_number" maxlength="60" required value="<?= e($_POST['student_number'] ?? current_user()['student_no'] ?? '') ?>" autocomplete="off"></div>
            <div class="field"><label for="document_type_id">Document type</label><select id="document_type_id" name="document_type_id" required><option value="">Select a document</option><?php foreach ($documentTypes as $type): ?><option value="<?= (int) $type['id'] ?>" <?= (string) ($_POST['document_type_id'] ?? '') === (string) $type['id'] ? 'selected' : '' ?>><?= e($type['name']) ?></option><?php endforeach; ?></select></div>
            <div class="field"><label for="academic_period">Academic period <span class="muted">(if applicable)</span></label><input id="academic_period" name="academic_period" maxlength="100" value="<?= e($_POST['academic_period'] ?? '') ?>" placeholder="e.g. 1st semester, 2025–2026"></div>
            <div class="field"><label for="purpose">Purpose of request</label><input id="purpose" name="purpose" maxlength="100" required value="<?= e($_POST['purpose'] ?? '') ?>" placeholder="e.g. Employment application"></div>
            <div class="field field-full"><span class="field-hint">Your student number is saved to your account and used for future requests. Do not include sensitive information that is not needed to process your request.</span></div>
        </div>
        <div class="form-actions"><button class="btn btn-primary" type="submit">Submit request →</button></div>
    </form>
</section>
<?php endif; ?>
<section class="card requests-table-card">
    <div class="requests-table-heading"><div><h3 class="section-title"><?= $isStaff ? 'Request queue' : 'Your submitted requests' ?></h3><p class="section-subtitle"><?= $isStaff ? count($requests) . ' request(s)' . ($filterStatus !== '' ? ' · ' . (request_statuses()[$filterStatus] ?? $filterStatus) : ' total') : 'Status updates from the registrar appear here.' ?></p></div><div class="request-filters"><form method="get" action="<?= e(url('modules/requests/index.php')) ?>"><label class="sr-only" for="status-filter">Filter by status</label><select class="search-input" id="status-filter" name="status" onchange="this.form.submit()"><option value="">All statuses</option><?php foreach (request_statuses() as $value => $label): ?><option value="<?= e($value) ?>" <?= $filterStatus === $value ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></form><input class="search-input" type="search" placeholder="Search requests..." aria-label="Search requests" data-table-search="#requests-table"></div></div>
    <div class="table-wrap"><table id="requests-table"><thead><tr>
        <?php if ($isStaff): ?><th>Student</th><th>Student no.</th><?php endif; ?><th>Reference</th><th>Document</th><th>Academic period</th><th>Purpose</th><th>Status</th><th>Submitted</th><?php if ($isStaff): ?><th>Update request</th><?php else: ?><th>Registrar note</th><?php endif; ?><th>History</th>
    </tr></thead><tbody>
    <?php foreach ($requests as $request): ?><tr>
        <?php if ($isStaff): ?><td><?= e($request['student_name']) ?><br><span class="muted"><?= e($request['student_email']) ?></span></td><td><?= e($request['student_number']) ?></td><?php endif; ?>
        <td><span class="product-name">RC-<?= str_pad((string) $request['id'], 6, '0', STR_PAD_LEFT) ?></span></td><td class="product-name"><?= e($request['document_type']) ?></td><td><?= e($request['academic_period'] ?: '—') ?></td><td class="request-purpose"><?= e($request['purpose']) ?></td>
        <td><span class="badge <?= e(request_status_class($request['status'])) ?>"><?= e(request_statuses()[$request['status']] ?? $request['status']) ?></span></td>
        <td><?= e(date('M j, Y', strtotime($request['created_at']))) ?></td>
        <?php if ($isStaff): ?><td>
            <form class="request-update-form" method="post" action="<?= e(url('modules/requests/index.php')) ?>"><?= csrf_field() ?><input type="hidden" name="request_id" value="<?= (int) $request['id'] ?>">
                <input name="staff_note" maxlength="2000" value="<?= e($request['registrar_remarks'] ?? '') ?>" placeholder="<?= $request['status'] === 'Rejected' ? 'Reason required for decline' : 'Note visible to student' ?>" aria-label="Note visible to student">
                <button class="btn btn-secondary btn-small" type="submit" name="quick_status" value="">Save note</button>
                <div class="request-action-buttons">
                    <?php if ($request['status'] === 'Pending'): ?>
                        <button class="btn btn-primary btn-small" type="submit" name="quick_status" value="Under Review">Start review</button>
                        <button class="btn btn-danger btn-small" type="submit" name="quick_status" value="Rejected" data-confirm="Decline this request? Add a reason in the note field first.">Decline</button>
                    <?php elseif ($request['status'] === 'Under Review'): ?>
                        <button class="btn btn-primary btn-small" type="submit" name="quick_status" value="Processing">Approve &amp; process</button>
                        <button class="btn btn-danger btn-small" type="submit" name="quick_status" value="Rejected" data-confirm="Decline this request? Add a reason in the note field first.">Decline</button>
                    <?php elseif ($request['status'] === 'Processing'): ?>
                        <button class="btn btn-primary btn-small" type="submit" name="quick_status" value="Ready for Release">Mark ready for release</button>
                        <button class="btn btn-danger btn-small" type="submit" name="quick_status" value="Rejected" data-confirm="Decline this request? Add a reason in the note field first.">Decline</button>
                    <?php elseif ($request['status'] === 'Ready for Release'): ?>
                        <button class="btn btn-primary btn-small" type="submit" name="quick_status" value="Completed" data-confirm="Confirm the document has been released to the student?">Confirm released</button>
                        <button class="btn btn-danger btn-small" type="submit" name="quick_status" value="Rejected" data-confirm="Decline this request? Add a reason in the note field first.">Decline</button>
                    <?php elseif ($request['status'] === 'Rejected'): ?>
                        <button class="btn btn-secondary btn-small" type="submit" name="quick_status" value="Under Review">Reopen for review</button>
                    <?php else: ?>
                        <span class="muted">Request completed</span>
                    <?php endif; ?>
                </div>
            </form>
        </td>
        <?php else: ?><td><?= e($request['registrar_remarks'] ?: 'No update yet') ?></td><?php endif; ?>
        <td class="history-cell"><?php if ($history = ($historyByRequest[(int) $request['id']] ?? [])): ?><details class="request-history"><summary>History (<?= count($history) ?>)</summary><ul><?php foreach ($history as $entry): ?><li><strong><?= e(request_statuses()[$entry['new_status']] ?? $entry['new_status']) ?></strong><span><?= e(date('M j, Y g:i a', strtotime($entry['created_at']))) ?> · <?= e($entry['changed_by_name'] ?? 'Former account') ?></span><?php if ($entry['note']): ?><span><?= e($entry['note']) ?></span><?php endif; ?></li><?php endforeach; ?></ul></details><?php else: ?><span class="muted">No updates</span><?php endif; ?></td>
    </tr><?php endforeach; ?>
    <?php if (!$requests): ?><tr><td colspan="<?= $isStaff ? '10' : '8' ?>"><div class="empty-state"><strong><?= $isStaff ? 'No document requests yet' : 'No requests submitted yet' ?></strong><?= $isStaff ? 'New student requests will appear in this queue.' : 'Submit your first request using the form above.' ?></div></td></tr><?php endif; ?>
    </tbody></table></div>
</section>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
