<?php

require __DIR__ . '/../lib/bootstrap.php';
require __DIR__ . '/../lib/layout.php';

$staff = current_staff();

// Accept lookup by slug OR by integer doc ID
$slug  = trim($_GET['slug'] ?? '');
$docId = (int) ($_GET['doc'] ?? 0);

if ($slug !== '') {
    $stmt = db()->prepare('SELECT * FROM documents WHERE slug = ?');
    $stmt->execute([$slug]);
    $doc = $stmt->fetch();
} else {
    $stmt = db()->prepare('SELECT * FROM documents WHERE id = ?');
    $stmt->execute([$docId]);
    $doc = $stmt->fetch();
}

if (!$doc) {
    http_response_code(404);
    render_header('Not found', $staff);
    ?>
    <div class="banner banner-error">Document not found.</div>
    <p><a href="/admin.php" class="back-link">← back to admin</a></p>
    <?php
    render_footer();
    exit;
}

$error = null;
$created_token = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();

    $email = trim($_POST['email'] ?? '');
    if ($email === '') {
        $error = 'Recipient email is required.';
    } else {
        $token = random_token();
        $stmt  = db()->prepare('
            INSERT INTO shares (document_id, token, recipient_email)
            VALUES (?, ?, ?)
        ');
        $stmt->execute([$doc['id'], $token, $email]);
        $shareId = (int) db()->lastInsertId();
        audit_log('create', 'share', $shareId, [
            'document_id'     => $doc['id'],
            'recipient_email' => $email,
        ]);
        $created_token = $token;
    }
}

// Existing shares for this document
$existing_shares = db()->prepare('
    SELECT * FROM shares WHERE document_id = ? ORDER BY created_at DESC
');
$existing_shares->execute([$doc['id']]);
$shares = $existing_shares->fetchAll();

$host = $_SERVER['HTTP_HOST'] ?? 'localhost:8000';
$base = 'http://' . $host;

render_header('Share · ' . $doc['title'], $staff);
?>

<a href="/admin.php" class="back-link">
    <svg width="14" height="14" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/></svg>
    Back to admin
</a>

<div style="margin-bottom:4px;display:flex;align-items:baseline;gap:10px">
    <h1 class="page-title"><?= h($doc['title']) ?></h1>
    <?php if ($doc['slug']): ?>
        <code class="slug-chip"><?= h($doc['slug']) ?></code>
    <?php endif ?>
</div>
<p class="page-subtitle">Generate a one-time link for a recipient.</p>

<?php if ($error): ?>
    <div class="banner banner-error">
        <svg width="18" height="18" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
        <?= h($error) ?>
    </div>
<?php endif ?>

<?php if ($created_token): ?>
    <?php $share_url = $base . '/view.php?token=' . $created_token; ?>
    <div class="banner banner-success" id="new-share-banner">
        <svg width="18" height="18" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
        <div style="flex:1">
            Share link ready:<br>
            <code><?= h($share_url) ?></code>
        </div>
        <button class="btn-copy" onclick="copyUrl('<?= h($share_url) ?>', this)">
            <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><rect x="9" y="9" width="13" height="13" rx="2" ry="2"/><path d="M5 15H4a2 2 0 01-2-2V4a2 2 0 012-2h9a2 2 0 012 2v1"/></svg>
            Copy link
        </button>
    </div>
<?php endif ?>

<!-- Create Share Form -->
<section class="card">
    <h2 class="card-title">
        <svg width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8.684 13.342C8.886 12.938 9 12.482 9 12c0-.482-.114-.938-.316-1.342m0 2.684a3 3 0 110-2.684m0 2.684l6.632 3.316m-6.632-6l6.632-3.316m0 0a3 3 0 105.367-2.684 3 3 0 00-5.367 2.684zm0 9.316a3 3 0 105.368 2.684 3 3 0 00-5.368-2.684z"/></svg>
        Create share link
    </h2>
    <form method="post">
        <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
        <div class="form-field">
            <label for="email">Recipient email</label>
            <input type="email" id="email" name="email" required placeholder="recipient@example.com">
        </div>
        <button type="submit" class="btn">
            <svg width="15" height="15" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1"/></svg>
            Generate link
        </button>
    </form>
</section>

<!-- Existing Shares -->
<?php if (!empty($shares)): ?>
<section class="card section-gap">
    <h2 class="card-title">
        <svg width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
        Existing shares <span style="color:var(--muted);font-weight:400;font-size:0.875rem">(<?= count($shares) ?>)</span>
    </h2>
    <?php foreach ($shares as $sh): ?>
        <?php $url = $base . '/view.php?token=' . $sh['token']; ?>
        <div class="share-link-row">
            <div style="min-width:0;flex:1">
                <div style="font-size:0.875rem;font-weight:500"><?= h($sh['recipient_email']) ?></div>
                <div class="share-link-url"><?= h($url) ?></div>
                <div class="timeline-time"><?= h(date('M j, Y g:i A', strtotime($sh['created_at']))) ?></div>
            </div>
            <button class="btn-copy btn-sm" onclick="copyUrl('<?= h($url) ?>', this)">
                <svg width="12" height="12" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><rect x="9" y="9" width="13" height="13" rx="2" ry="2"/><path d="M5 15H4a2 2 0 01-2-2V4a2 2 0 012-2h9a2 2 0 012 2v1"/></svg>
                Copy
            </button>
        </div>
    <?php endforeach ?>
</section>
<?php endif ?>

<script>
function copyUrl(url, btn) {
    navigator.clipboard.writeText(url).then(() => {
        const orig = btn.innerHTML;
        btn.classList.add('copied');
        btn.innerHTML = '<svg width="12" height="12" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg> Copied!';
        setTimeout(() => { btn.classList.remove('copied'); btn.innerHTML = orig; }, 2000);
    });
}
</script>

<?php render_footer(); ?>
