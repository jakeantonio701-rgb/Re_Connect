<?php
require_once __DIR__ . '/../../includes/auth.php';

$pageTitle = 'Dashboard';
$userId = (int) current_user()['id'];
$statusKeys = [
    'Pending' => 'pending',
    'Under Review' => 'under_review',
    'Processing' => 'processing',
    'Ready for Release' => 'ready',
    'Completed' => 'completed',
    'Rejected' => 'rejected',
];
$stats = array_fill_keys(array_merge(array_values($statusKeys), ['total']), 0);
$statusSql = 'SELECT status, COUNT(*) AS status_count FROM document_requests';
if (is_staff()) {
    $statement = $pdo->query($statusSql . ' GROUP BY status');
} else {
    $statement = $pdo->prepare($statusSql . ' WHERE student_id = ? GROUP BY status');
    $statement->execute([$userId]);
}
foreach ($statement->fetchAll() as $statusCount) {
    $key = $statusKeys[$statusCount['status']] ?? null;
    if ($key !== null) {
        $stats[$key] = (int) $statusCount['status_count'];
        $stats['total'] += $stats[$key];
    }
}

if (is_staff()) {
    $statement = $pdo->query(
        'SELECT r.id, dt.name AS document_type, r.status, r.created_at, u.full_name AS student_name
         FROM document_requests r
         JOIN users u ON u.id = r.student_id
         JOIN document_types dt ON dt.id = r.document_type_id
         ORDER BY r.created_at DESC, r.id DESC LIMIT 8'
    );
    $recent = $statement->fetchAll();
} else {
    $statement = $pdo->prepare(
        'SELECT r.id, dt.name AS document_type, r.status, r.created_at, r.registrar_remarks AS staff_note
         FROM document_requests r
         JOIN document_types dt ON dt.id = r.document_type_id
         WHERE r.student_id = ? ORDER BY r.created_at DESC, r.id DESC LIMIT 6'
    );
    $statement->execute([$userId]);
    $recent = $statement->fetchAll();
}

require __DIR__ . '/../../includes/header.php';
?>
<div class="page-heading">
    <div><h2><?= is_staff() ? 'Registrar overview' : 'Welcome, ' . e(explode(' ', current_user()['name'])[0]) ?></h2>
        <p><?= is_staff() ? 'Review incoming requests and keep document processing moving.' : 'Request academic documents and follow their progress here.' ?></p></div>
    <?php if (!is_staff()): ?><a class="btn btn-primary" href="<?= e(url('modules/requests/index.php')) ?>">＋ Request a document</a><?php else: ?><a class="btn btn-primary" href="<?= e(url('modules/requests/index.php')) ?>">Open request queue →</a><?php endif; ?>
</div>
<section class="stats-grid">
    <article class="card stat-card"><div class="stat-top"><span><?= is_staff() ? 'All requests' : 'My requests' ?></span><span class="stat-icon">▤</span></div><strong class="stat-value"><?= number_format((int) $stats['total']) ?></strong><span class="stat-foot">Submitted through ReConnect</span></article>
    <article class="card stat-card"><div class="stat-top"><span>Pending review</span><span class="stat-icon">◷</span></div><strong class="stat-value"><?= number_format((int) $stats['pending']) ?></strong><span class="stat-foot">Awaiting registrar review</span></article>
    <article class="card stat-card"><div class="stat-top"><span>Under review</span><span class="stat-icon">⌕</span></div><strong class="stat-value"><?= number_format((int) $stats['under_review']) ?></strong><span class="stat-foot">Being checked by the registrar</span></article>
    <article class="card stat-card"><div class="stat-top"><span>Processing</span><span class="stat-icon">↻</span></div><strong class="stat-value"><?= number_format((int) $stats['processing']) ?></strong><span class="stat-foot">Being prepared by the registrar</span></article>
    <article class="card stat-card"><div class="stat-top"><span>Ready for release</span><span class="stat-icon">✓</span></div><strong class="stat-value"><?= number_format((int) $stats['ready']) ?></strong><span class="stat-foot">Available through registrar procedures</span></article>
    <article class="card stat-card"><div class="stat-top"><span>Completed</span><span class="stat-icon">✓</span></div><strong class="stat-value"><?= number_format((int) $stats['completed']) ?></strong><span class="stat-foot">Requests marked complete</span></article>
    <article class="card stat-card"><div class="stat-top"><span>Declined</span><span class="stat-icon">!</span></div><strong class="stat-value"><?= number_format((int) $stats['rejected']) ?></strong><span class="stat-foot">Requests needing student follow-up</span></article>
</section>
<section class="card card-pad">
    <h3 class="section-title"><?= is_staff() ? 'Latest requests' : 'Recent requests' ?></h3>
    <p class="section-subtitle"><?= is_staff() ? 'The newest requests submitted by students.' : 'Latest updates to your document requests.' ?></p>
    <?php if ($recent): ?>
        <div class="table-wrap"><table><thead><tr>
            <?php if (is_staff()): ?><th>Student</th><?php endif; ?><th>Document</th><th>Status</th><th>Submitted</th><?php if (!is_staff()): ?><th>Registrar update</th><?php endif; ?>
        </tr></thead><tbody>
        <?php foreach ($recent as $request): ?><tr>
            <?php if (is_staff()): ?><td><?= e($request['student_name']) ?></td><?php endif; ?>
            <td class="product-name"><?= e($request['document_type']) ?></td>
            <td><span class="badge <?= e(request_status_class($request['status'])) ?>"><?= e(request_statuses()[$request['status']] ?? $request['status']) ?></span></td>
            <td><?= e(date('M j, Y', strtotime($request['created_at']))) ?></td>
            <?php if (!is_staff()): ?><td><?= e($request['staff_note'] ?: 'No update yet') ?></td><?php endif; ?>
        </tr><?php endforeach; ?>
        </tbody></table></div>
    <?php else: ?><div class="empty-state"><strong><?= is_staff() ? 'No requests yet' : 'Your request list is empty' ?></strong><?= is_staff() ? 'Student submissions will appear here.' : 'Your submitted documents and status updates will appear here.' ?></div><?php endif; ?>
</section>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
