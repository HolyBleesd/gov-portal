<?php
require 'db.php';
if (!isGovernor()) { header("Location: index.php"); exit; }

$flag = __DIR__ . '/maintenance.flag';
if (file_exists($flag)) {
    unlink($flag);
    log_activity($pdo, $_SESSION['user_id'], 'maintenance_off');
} else {
    file_put_contents($flag, date('Y-m-d H:i:s'));
    log_activity($pdo, $_SESSION['user_id'], 'maintenance_on');
}
header("Location: profile.php");
exit;