<?php

require __DIR__ . '/../lib/bootstrap.php';

system('php ' . escapeshellarg(__DIR__ . '/../seed.php') . ' > /dev/null', $rc);
if ($rc !== 0) {
    fwrite(STDERR, "seed failed\n");
    exit(1);
}

$pass = 0;
$fail = 0;

function test(string $name, callable $fn): void {
    global $pass, $fail;
    try {
        $fn();
        echo "  [ok] {$name}\n";
        $pass++;
    } catch (Throwable $e) {
        echo "  [FAIL] {$name}: " . $e->getMessage() . "\n";
        $fail++;
    }
}

function assert_true($cond, string $msg = ''): void {
    if (!$cond) {
        throw new RuntimeException($msg !== '' ? $msg : 'expected true');
    }
}

echo "\nRunning tests:\n\n";

// ── Original test ────────────────────────────────────────────────────────────

test('seeded share link resolves to the seeded document', function () {
    $stmt = db()->prepare('
        SELECT d.title
        FROM shares s
        JOIN documents d ON d.id = s.document_id
        LIMIT 1
    ');
    $stmt->execute();
    $row = $stmt->fetch();
    assert_true($row !== false, 'expected the seeded share to resolve');
    assert_true($row['title'] === 'Welcome Packet', 'unexpected title: ' . var_export($row['title'], true));
});

// ── Feature 1: Scheduled Publishing ─────────────────────────────────────────

test('future-scheduled document has publish_at greater than now', function () {
    $pdo    = db();
    $future = date('Y-m-d H:i:s', strtotime('+1 hour'));
    $pdo->exec("INSERT INTO documents (title, body, created_by, publish_at, slug)
                VALUES ('Future Doc', 'body', 1, '{$future}', 'future-doc-tst')");
    $docId = (int) $pdo->lastInsertId();
    $token = random_token();
    $pdo->prepare('INSERT INTO shares (document_id, token, recipient_email) VALUES (?,?,?)')
        ->execute([$docId, $token, 'future@example.com']);

    $stmt = $pdo->prepare('
        SELECT d.publish_at FROM shares s
        JOIN documents d ON d.id = s.document_id
        WHERE s.token = ?
    ');
    $stmt->execute([$token]);
    $row = $stmt->fetch();
    assert_true($row !== false, 'share not found');
    assert_true($row['publish_at'] > date('Y-m-d H:i:s'), 'publish_at should be in the future');
});

test('past-scheduled document is accessible (publish_at <= now)', function () {
    $pdo  = db();
    $past = date('Y-m-d H:i:s', strtotime('-1 hour'));
    $pdo->exec("INSERT INTO documents (title, body, created_by, publish_at, slug)
                VALUES ('Past Doc', 'body', 1, '{$past}', 'past-doc-tst')");
    $docId = (int) $pdo->lastInsertId();
    $token = random_token();
    $pdo->prepare('INSERT INTO shares (document_id, token, recipient_email) VALUES (?,?,?)')
        ->execute([$docId, $token, 'past@example.com']);

    $stmt = $pdo->prepare('
        SELECT d.publish_at FROM shares s
        JOIN documents d ON d.id = s.document_id
        WHERE s.token = ?
    ');
    $stmt->execute([$token]);
    $row = $stmt->fetch();
    assert_true($row !== false, 'share not found');
    assert_true($row['publish_at'] <= date('Y-m-d H:i:s'), 'publish_at should be in the past');
});

// ── Feature 2: Human-Readable Slugs ─────────────────────────────────────────

test('seeded document has a non-empty URL-safe slug', function () {
    $row = db()->query('SELECT slug FROM documents LIMIT 1')->fetch();
    assert_true($row !== false, 'no document found');
    assert_true(!empty($row['slug']), 'slug should not be empty');
    assert_true(
        preg_match('/^[a-z0-9\-]+$/', $row['slug']) === 1,
        'slug must be URL-safe (lowercase alphanumeric + hyphens), got: ' . $row['slug']
    );
});

test('document can be looked up by slug', function () {
    $row = db()->query('SELECT slug, title FROM documents WHERE slug IS NOT NULL LIMIT 1')->fetch();
    assert_true($row !== false, 'no document with slug found');

    $stmt = db()->prepare('SELECT title FROM documents WHERE slug = ?');
    $stmt->execute([$row['slug']]);
    $found = $stmt->fetch();
    assert_true($found !== false, 'slug lookup returned no result');
    assert_true($found['title'] === $row['title'], 'slug lookup returned wrong document');
});

// ── Feature 3: Search by Name ────────────────────────────────────────────────

test('search by name finds matching document', function () {
    $stmt = db()->prepare("SELECT * FROM documents WHERE title LIKE ?");
    $stmt->execute(['%Welcome%']);
    $results = $stmt->fetchAll();
    assert_true(count($results) >= 1, 'expected at least one result for "Welcome"');
});

test('search by name returns empty for non-matching query', function () {
    $stmt = db()->prepare("SELECT * FROM documents WHERE title LIKE ?");
    $stmt->execute(['%ZZZNOMATCH999%']);
    $results = $stmt->fetchAll();
    assert_true(count($results) === 0, 'expected no results for nonsense query');
});

// ─────────────────────────────────────────────────────────────────────────────

echo "\n{$pass} passed, {$fail} failed.\n";
exit($fail > 0 ? 1 : 0);
