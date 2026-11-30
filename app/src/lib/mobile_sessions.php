<?php
declare(strict_types=1);
/** Bearer sessions shared by the mobile API and HLS delivery. Idempotent, read-only after setup. */
function sf_mobile_sessions_schema(PDO $p): void {
    static $ready = false;
    if ($ready) return;
    $exists = $p->query("SELECT 1 FROM sqlite_master WHERE type='table' AND name='sessions' LIMIT 1")->fetchColumn();
    if (!$exists) {
        $p->exec("CREATE TABLE IF NOT EXISTS sessions(id TEXT PRIMARY KEY,user_id TEXT NOT NULL,refresh_token_hash TEXT NOT NULL,created_at TEXT NOT NULL,expires_at TEXT NOT NULL,device_label TEXT NOT NULL DEFAULT '',last_used_at TEXT,revoked_at TEXT,FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE)");
    }
    foreach (['sf_sessions_token' => 'sessions(refresh_token_hash)', 'sf_sessions_user' => 'sessions(user_id,expires_at)', 'sf_sessions_expiry' => 'sessions(expires_at)'] as $name => $target) {
        $hasIndex = $p->query("SELECT 1 FROM sqlite_master WHERE type='index' AND name='" . $name . "' LIMIT 1")->fetchColumn();
        if (!$hasIndex) $p->exec('CREATE INDEX IF NOT EXISTS ' . $name . ' ON ' . $target);
    }
    // No pruning here: this runs on every HLS request and a DELETE can block readers.
    $ready = true;
}
function sf_mobile_sessions_revoke_user(PDO $p, string $userId): int {
    if ($userId === '') return 0;
    sf_mobile_sessions_schema($p);
    $q = $p->prepare('UPDATE sessions SET revoked_at=? WHERE user_id=? AND revoked_at IS NULL');
    $q->execute([gmdate('c'), $userId]);
    return $q->rowCount();
}
