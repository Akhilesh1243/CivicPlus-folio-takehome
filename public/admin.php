<?php

require __DIR__ . '/../lib/bootstrap.php';
require __DIR__ . '/../lib/layout.php';

$staff = current_staff();
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();

    $title      = trim($_POST['title'] ?? '');
    $body       = trim($_POST['body'] ?? '');
    $publish_at_raw = trim($_POST['publish_at'] ?? '');

    if ($title === '' || $body === '') {
        $error = 'Title and body are required.';
    } else {
        // datetime-local gives "2024-01-15T14:30" — convert to SQLite format
        $publish_at = null;
        if ($publish_at_raw !== '') {
            $ts = strtotime($publish_at_raw);
            if ($ts !== false) {
                $publish_at = date('Y-m-d H:i:s', $ts);
            }
        }

        $docId = create_document($title, $body, $staff['id'], $publish_at);
        audit_log('create', 'document', $docId, [
            'title'      => $title,
            'publish_at' => $publish_at,
        ]);

        header('Location: /admin.php?created=' . $docId);
        exit;
    }
}

// Search
$search = trim($_GET['q'] ?? '');
if ($search !== '') {
    $stmt = db()->prepare('
        SELECT d.*, s.name AS creator_name
        FROM documents d
        JOIN staff s ON s.id = d.created_by
        WHERE d.title LIKE ?
        ORDER BY d.created_at DESC
    ');
    $stmt->execute(['%' . $search . '%']);
    $docs = $stmt->fetchAll();
} else {
    $docs = db()->query('
        SELECT d.*, s.name AS creator_name
        FROM documents d
        JOIN staff s ON s.id = d.created_by
        ORDER BY d.created_at DESC
    ')->fetchAll();
}

// Audit log (last 20)
$audit = db()->query('
    SELECT a.*, s.name AS staff_name
    FROM audit_log a
    LEFT JOIN staff s ON s.id = a.staff_id
    ORDER BY a.created_at DESC
    LIMIT 20
')->fetchAll();

render_header('Admin', $staff);
?>

<div class="flex items-center justify-between" style="margin-bottom:4px">
    <h1 class="page-title">Admin</h1>
</div>
<p class="page-subtitle">Create documents and generate share links for recipients.</p>

<?php if (!empty($_GET['created'])): ?>
    <div class="banner banner-success">
        <svg width="18" height="18" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
        Document #<?= (int) $_GET['created'] ?> created successfully.
    </div>
<?php endif ?>

<?php if ($error): ?>
    <div class="banner banner-error">
        <svg width="18" height="18" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
        <?= h($error) ?>
    </div>
<?php endif ?>

<!-- New Document -->
<section class="card">
    <h2 class="card-title">
        <svg width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
        New document
    </h2>
    <form method="post">
        <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
        <div class="form-field">
            <label for="title">Title</label>
            <input type="text" id="title" name="title" required placeholder="e.g. Onboarding Packet Q2">
        </div>
        <div class="form-field">
            <label for="body">Body</label>
            <textarea id="body" name="body" required placeholder="Document content…"></textarea>
        </div>
        <div class="form-field">
            <label for="publish_at">Publish at <small>(leave blank to publish immediately)</small></label>
            <input type="datetime-local" id="publish_at" name="publish_at">
        </div>
        <button type="submit" class="btn">
            <svg width="15" height="15" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
            Create document
        </button>
    </form>
</section>

<!-- Documents List -->
<section class="card section-gap">
    <div class="flex items-center justify-between" style="margin-bottom:16px">
        <h2 class="card-title" style="margin-bottom:0;border-bottom:none;padding-bottom:0">
            <svg width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
            Documents
        </h2>
    </div>

    <!-- Search -->
    <form method="get" class="search-bar" style="margin-bottom:16px">
        <div class="search-wrap">
            <svg width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><path stroke-linecap="round" d="m21 21-4.35-4.35"/></svg>
            <input type="text" name="q" value="<?= h($search) ?>" placeholder="Search by title…" autocomplete="off">
        </div>
        <button type="submit" class="btn btn-ghost btn-sm">Search</button>
        <?php if ($search !== ''): ?>
            <a href="/admin.php" class="btn-link btn-sm">Clear</a>
        <?php endif ?>
    </form>

    <?php if ($search !== ''): ?>
        <p class="search-count"><?= count($docs) ?> result<?= count($docs) !== 1 ? 's' : '' ?> for <strong>"<?= h($search) ?>"</strong></p>
    <?php endif ?>

    <?php if (empty($docs)): ?>
        <div class="empty-state">
            <svg width="48" height="48" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 13h6m-3-3v6m5 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
            <p><?= $search !== '' ? 'No documents match your search.' : 'No documents yet. Create one above.' ?></p>
        </div>
    <?php else: ?>
        <div style="overflow-x:auto">
            <table class="data">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Title</th>
                        <th>Slug</th>
                        <th>Status</th>
                        <th>Creator</th>
                        <th>Created</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($docs as $d): ?>
                        <?php $status = doc_status($d); ?>
                        <tr>
                            <td class="id" data-label="ID">#<?= (int) $d['id'] ?></td>
                            <td data-label="Title"><strong><?= h($d['title']) ?></strong></td>
                            <td data-label="Slug">
                                <?php if ($d['slug']): ?>
                                    <code class="slug-chip"><?= h($d['slug']) ?></code>
                                <?php else: ?>
                                    <span class="text-muted">—</span>
                                <?php endif ?>
                            </td>
                            <td data-label="Status">
                                <?php if ($status === 'scheduled'): ?>
                                    <span class="badge badge-scheduled">
                                        <span class="badge-dot"></span>Scheduled
                                    </span>
                                    <div class="publish-future" style="margin-top:3px;font-size:0.75rem">
                                        <?= h(date('M j, Y g:i A', strtotime($d['publish_at']))) ?>
                                    </div>
                                <?php else: ?>
                                    <span class="badge badge-published">
                                        <span class="badge-dot"></span>Published
                                    </span>
                                <?php endif ?>
                            </td>
                            <td data-label="Creator" class="text-muted"><?= h($d['creator_name']) ?></td>
                            <td data-label="Created" class="publish-past"><?= h(date('M j, Y', strtotime($d['created_at']))) ?></td>
                            <td class="col-actions" data-label="Actions">
                                <?php if ($d['slug']): ?>
                                    <a href="/share.php?slug=<?= h($d['slug']) ?>" class="btn-link">Share →</a>
                                <?php else: ?>
                                    <a href="/share.php?doc=<?= (int) $d['id'] ?>" class="btn-link">Share →</a>
                                <?php endif ?>
                            </td>
                        </tr>
                    <?php endforeach ?>
                </tbody>
            </table>
        </div>
    <?php endif ?>
</section>

<!-- Audit Log -->
<section class="card section-gap">
    <h2 class="card-title">
        <svg width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
        Recent Activity
    </h2>
    <?php if (empty($audit)): ?>
        <div class="empty-state">
            <p>No activity yet.</p>
        </div>
    <?php else: ?>
        <div class="timeline">
            <?php foreach ($audit as $entry): ?>
                <div class="timeline-item">
                    <div class="timeline-dot timeline-dot-<?= h($entry['action']) ?>"></div>
                    <div class="timeline-body">
                        <span class="timeline-action"><?= h($entry['action']) ?></span>
                        <span class="timeline-entity"> · <?= h($entry['entity_type']) ?> #<?= (int) $entry['entity_id'] ?></span>
                        <?php if ($entry['staff_name']): ?>
                            <span class="timeline-entity"> by <?= h($entry['staff_name']) ?></span>
                        <?php endif ?>
                        <div class="timeline-time"><?= h(time_ago($entry['created_at'])) ?></div>
                    </div>
                </div>
            <?php endforeach ?>
        </div>
    <?php endif ?>
</section>

<?php render_footer(); ?>
