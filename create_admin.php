<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$email = $argv[1] ?? '';
$resetPassword = ($argv[2] ?? '') === '--reset-password';
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 255 || $argc !== ($resetPassword ? 3 : 2)) {
    fwrite(STDERR, "Usage: php create_admin.php <email> [--reset-password]\n");
    exit(1);
}

$password = getenv('METAMOTION_ADMIN_PASSWORD');
if ($password === false || strlen($password) < 12 || strlen($password) > 72) {
    fwrite(STDERR, "Set METAMOTION_ADMIN_PASSWORD to a password of 12 to 72 bytes.\n");
    exit(1);
}

require_once __DIR__ . '/config.php';

try {
    $pdo = getDBConnection();
    $hash = password_hash($password, PASSWORD_BCRYPT);
    if ($resetPassword) {
        $statement = $pdo->prepare('UPDATE admin_users SET password_hash = ? WHERE email = ?');
        $statement->execute([$hash, $email]);
        if ($statement->rowCount() === 0) {
            fwrite(STDERR, "Administrator not found.\n");
            exit(1);
        }
        fwrite(STDOUT, "Administrator password updated.\n");
    } else {
        $statement = $pdo->prepare('INSERT INTO admin_users (email, password_hash) VALUES (?, ?)');
        $statement->execute([$email, $hash]);
        fwrite(STDOUT, "Administrator created.\n");
    }
} catch (PDOException $error) {
    if (($error->errorInfo[1] ?? null) === 1062) {
        fwrite(STDERR, "Administrator already exists. Use --reset-password to change the password.\n");
    } else {
        fwrite(STDERR, "Database operation failed. Check the DB settings and admin_users table.\n");
    }
    exit(1);
} catch (RuntimeException $error) {
    fwrite(STDERR, $error->getMessage() . "\n");
    exit(1);
}
