<?php
$hash = password_hash('admin123', PASSWORD_BCRYPT);
echo "admin123 hash: " . $hash . "\n";

$hash2 = password_hash('manager123', PASSWORD_BCRYPT);
echo "manager123 hash: " . $hash2 . "\n";

$hash3 = password_hash('staff123', PASSWORD_BCRYPT);
echo "staff123 hash: " . $hash3 . "\n";
