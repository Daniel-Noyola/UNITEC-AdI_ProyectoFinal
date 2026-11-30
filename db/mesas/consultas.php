<?php

require_once __DIR__ . '/../conexion.php';

function getTables(): array
{
    $pdo = getDbConnection();
    $stmt = $pdo->query('SELECT * FROM mesas ORDER BY numero_mesa ASC');
    return $stmt->fetchAll();
}

function getTableById(int $tableId): ?array
{
    $pdo = getDbConnection();
    $stmt = $pdo->prepare('SELECT * FROM mesas WHERE id_mesa = ? LIMIT 1');
    $stmt->execute([$tableId]);
    return $stmt->fetch() ?: null;
}
