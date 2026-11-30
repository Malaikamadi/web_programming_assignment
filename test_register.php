<?php
require_once __DIR__ . '/config/db.php';
$pdo = getDBConnection();
$stmt = $pdo->prepare('INSERT INTO `users` (`full_name`,`username`,`email`,`phone`,`track`,`experience_level`,`password_hash`,`role`) VALUES (?,?,?,?,?,?,?,?)');
$stmt->execute([
    'Test User',
    'testuser',
    'testuser@example.com',
    '+232123456',
    'Python & Django Web Development',
    'Beginner',
    password_hash('TestPass123', PASSWORD_DEFAULT),
    'member'
]);
echo "User inserted\n";
?>