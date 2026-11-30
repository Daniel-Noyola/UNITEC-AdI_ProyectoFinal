<?php

require_once __DIR__ . '/../conexion.php';

function getUserByEmail(string $email): ?array
{
    $pdo = getDbConnection();
    $stmt = $pdo->prepare('SELECT * FROM usuarios WHERE correo = ? LIMIT 1');
    $stmt->execute([strtolower(trim($email))]);
    return $stmt->fetch() ?: null;
}

function emailExists(string $email): bool
{
    $pdo = getDbConnection();
    $stmt = $pdo->prepare('SELECT id_usuario FROM usuarios WHERE correo = ? LIMIT 1');
    $stmt->execute([strtolower(trim($email))]);
    return (bool)$stmt->fetch();
}
