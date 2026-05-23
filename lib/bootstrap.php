<?php

date_default_timezone_set('America/Chicago');

// Start session before any output so CSRF tokens work correctly
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $path = __DIR__ . '/../db.sqlite';
        $pdo = new PDO('sqlite:' . $path);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $pdo->exec('PRAGMA foreign_keys = ON');
        // Only run migrations if base tables are present (schema.sql already applied)
        $tables = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name='documents'")->fetch();
        if ($tables) {
            run_migrations($pdo);
        }
    }
    return $pdo;
}

function run_migrations(PDO $pdo): void {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS schema_migrations (
            migration TEXT PRIMARY KEY,
            applied_at TEXT NOT NULL DEFAULT (datetime('now'))
        )
    ");
    $applied = $pdo->query("SELECT migration FROM schema_migrations")
                   ->fetchAll(PDO::FETCH_COLUMN);
    $files = glob(__DIR__ . '/../migrations/*.sql');
    if (!$files) return;
    sort($files);
    foreach ($files as $file) {
        $name = basename($file);
        if (!in_array($name, $applied, true)) {
            $pdo->exec(file_get_contents($file));
            $pdo->prepare("INSERT INTO schema_migrations (migration) VALUES (?)")->execute([$name]);
        }
    }
}

function generate_slug(string $title, int $attempt = 0): string {
    $base = preg_replace('/[^a-z0-9]+/', '-', strtolower($title));
    $base = trim($base, '-') ?: 'doc';
    $suffix = substr(base_convert(bin2hex(random_bytes(2)), 16, 36), 0, 3);
    return $attempt === 0 ? "{$base}-{$suffix}" : "{$base}-{$suffix}{$attempt}";
}

function create_document(string $title, string $body, int $created_by, ?string $publish_at): int {
    $pdo = db();
    for ($i = 0; $i < 5; $i++) {
        $slug = generate_slug($title, $i);
        try {
            $stmt = $pdo->prepare('
                INSERT INTO documents (title, body, created_by, publish_at, slug)
                VALUES (?, ?, ?, ?, ?)
            ');
            $stmt->execute([$title, $body, $created_by, $publish_at, $slug]);
            return (int) $pdo->lastInsertId();
        } catch (PDOException $e) {
            if (strpos($e->getMessage(), 'UNIQUE') === false) throw $e;
        }
    }
    throw new RuntimeException('Could not generate a unique slug after 5 attempts');
}

function doc_status(array $doc): string {
    if (empty($doc['publish_at'])) return 'published';
    return $doc['publish_at'] > date('Y-m-d H:i:s') ? 'scheduled' : 'published';
}

function current_staff(): array {
    $stmt = db()->prepare('SELECT * FROM staff WHERE id = 1');
    $stmt->execute();
    $row = $stmt->fetch();
    if (!$row) {
        throw new RuntimeException('No staff row #1 found. Did you run `php seed.php`?');
    }
    return $row;
}

function audit_log(string $action, string $entity_type, int $entity_id, array $details = []): void {
    $staff = current_staff();
    $stmt = db()->prepare('
        INSERT INTO audit_log (staff_id, action, entity_type, entity_id, details)
        VALUES (?, ?, ?, ?, ?)
    ');
    $stmt->execute([
        $staff['id'],
        $action,
        $entity_type,
        $entity_id,
        json_encode($details),
    ]);
}

function random_token(int $bytes = 16): string {
    return bin2hex(random_bytes($bytes));
}

function h(string $s): string {
    return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
}

function csrf_token(): string {
    if (session_status() === PHP_SESSION_NONE) session_start();
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf'];
}

function csrf_verify(): void {
    if (session_status() === PHP_SESSION_NONE) session_start();
    $token = $_POST['csrf'] ?? '';
    if (!hash_equals($_SESSION['csrf'] ?? '', $token)) {
        http_response_code(403);
        die('Invalid or missing CSRF token.');
    }
}

function time_ago(string $datetime): string {
    // SQLite stores UTC; append UTC so strtotime doesn't misread as local time
    $diff = time() - strtotime($datetime . ' UTC');
    if ($diff < 60)      return 'just now';
    if ($diff < 3600)    return floor($diff / 60) . 'm ago';
    if ($diff < 86400)   return floor($diff / 3600) . 'h ago';
    return floor($diff / 86400) . 'd ago';
}
