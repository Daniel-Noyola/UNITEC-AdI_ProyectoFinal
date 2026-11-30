<?php

require_once __DIR__ . '/consultas.php';

function startUserSession(array $user): void
{
    if (!headers_sent()) {
        session_regenerate_id(true);
    }
    unset($user['contrasena_hash']);
    $_SESSION['user'] = $user;
}

function registerUser(string $name, string $email, string $password, ?string $phone, string $role = 'cliente'): int
{
    $pdo = getDbConnection();
    $hash = password_hash($password, PASSWORD_DEFAULT);
    $validRole = ($role === 'admin') ? 'admin' : 'cliente';

    $stmt = $pdo->prepare(
        'INSERT INTO usuarios (nombre, correo, contrasena_hash, telefono, rol, fecha_registro)
         VALUES (?, ?, ?, ?, ?, NOW())'
    );
    $stmt->execute([
        trim($name),
        strtolower(trim($email)),
        $hash,
        $phone ? trim($phone) : null,
        $validRole,
    ]);

    return (int)$pdo->lastInsertId();
}

function authenticateUser(string $email, string $password): ?array
{
    $user = getUserByEmail($email);

    if ($user && password_verify($password, $user['contrasena_hash'])) {
        startUserSession($user);
        return $user;
    }

    return null;
}
