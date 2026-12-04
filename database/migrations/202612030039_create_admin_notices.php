<?php
declare(strict_types=1);

/**
 * Migration 202612030039: Create admin_notices table.
 *
 * Stores official platform-wide notices/announcements published by administrators.
 */
return [
    'id' => '202612030039_create_admin_notices',
    'up' => static function (PDO $pdo): void {
        $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);

        if ($driver === 'sqlite') {
            $pdo->exec(
                "CREATE TABLE IF NOT EXISTS admin_notices (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    admin_id INTEGER NOT NULL,
                    title TEXT NOT NULL,
                    body TEXT NOT NULL,
                    severity TEXT NOT NULL DEFAULT 'info',
                    audience TEXT NOT NULL DEFAULT 'all',
                    is_pinned INTEGER NOT NULL DEFAULT 0,
                    is_active INTEGER NOT NULL DEFAULT 1,
                    expires_at TEXT NULL,
                    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
                )"
            );
            $pdo->exec("CREATE INDEX IF NOT EXISTS idx_admin_notices_active ON admin_notices (is_active, is_pinned, id)");
        } else {
            $pdo->exec(
                "CREATE TABLE IF NOT EXISTS admin_notices (
                    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    admin_id BIGINT UNSIGNED NOT NULL,
                    title VARCHAR(180) NOT NULL,
                    body TEXT NOT NULL,
                    severity VARCHAR(24) NOT NULL DEFAULT 'info',
                    audience VARCHAR(24) NOT NULL DEFAULT 'all',
                    is_pinned TINYINT(1) NOT NULL DEFAULT 0,
                    is_active TINYINT(1) NOT NULL DEFAULT 1,
                    expires_at DATETIME NULL,
                    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    INDEX idx_admin_notices_active (is_active, is_pinned, id)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            );
        }
    },
    'down' => static function (PDO $pdo): void {
        $pdo->exec("DROP TABLE IF EXISTS admin_notices");
    },
];
