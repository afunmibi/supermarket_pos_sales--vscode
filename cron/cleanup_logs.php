<?php
/**
 * Log Cleanup Script
 * Run via cron: 0 2 * * * php /path/to/cron/cleanup_logs.php
 * Purges old audit logs and cleans up expired sessions
 */

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';

$db = Database::getInstance();

echo date('[Y-m-d H:i:s]') . " Starting log cleanup...\n";

// Clean audit logs older than retention period
$retentionDays = BACKUP_RETENTION_DAYS;
$cutoffDate = date('Y-m-d H:i:s', strtotime("-{$retentionDays} days"));

$deleted = $db->execute(
    "DELETE FROM audit_logs WHERE created_at < ?",
    's', [$cutoffDate]
);
echo "  - Cleared $deleted audit log entries older than {$retentionDays} days\n";

// Clean expired sessions
$expiredSessionCutoff = date('Y-m-d H:i:s', strtotime('-24 hours'));
$deletedSessions = $db->execute(
    "DELETE FROM sessions WHERE last_activity < ?",
    's', [$expiredSessionCutoff]
);
echo "  - Cleared $deletedSessions expired sessions\n";

// Clean old realtime events (keep last 7 days)
$eventCutoff = date('Y-m-d H:i:s', strtotime('-7 days'));
$deletedEvents = $db->execute(
    "DELETE FROM realtime_events WHERE created_at < ?",
    's', [$eventCutoff]
);
echo "  - Cleared $deletedEvents old realtime events\n";

echo date('[Y-m-d H:i:s]') . " Cleanup completed.\n";
