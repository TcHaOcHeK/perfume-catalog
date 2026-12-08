<?php
/**
 * Миграция ПР11 (роли, блокировка, журнал действий). Можно запускать повторно — уже сделанное пропускается.
 *   1) users.is_blocked — блокировка пользователя (0 — активен, 1 — заблокирован);
 *   2) таблица admin_logs — журнал действий администратора.
 *
 * Запуск ТОЛЬКО из консоли:  php sql/migrate_pr11.php
 * То же самое одним SQL-файлом: sql/pr11_users_roles.sql (для phpMyAdmin / DataGrip).
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../config/db.php'; // создаёт $pdo

function columnExists(PDO $pdo, string $table, string $column): bool
{
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?'
    );
    $stmt->execute([$table, $column]);
    return (int) $stmt->fetchColumn() > 0;
}

if (columnExists($pdo, 'users', 'is_blocked')) {
    echo "users.is_blocked уже есть — пропускаю\n";
} else {
    $pdo->exec('ALTER TABLE `users` ADD COLUMN `is_blocked` TINYINT(1) NOT NULL DEFAULT 0 AFTER `role`');
    echo "users.is_blocked добавлена\n";
}

// CREATE TABLE IF NOT EXISTS: если таблица уже есть, ничего не меняется
$pdo->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS `admin_logs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `admin_id` int unsigned DEFAULT NULL,
  `admin_login` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `action` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `target_type` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `target_id` int unsigned DEFAULT NULL,
  `target_label` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `details` json DEFAULT NULL,
  `ip` varchar(45) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_admin` (`admin_id`),
  KEY `idx_action` (`action`),
  KEY `idx_created` (`created_at`),
  CONSTRAINT `admin_logs_ibfk_1` FOREIGN KEY (`admin_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
echo "Таблица admin_logs готова\n";
