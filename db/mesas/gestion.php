<?php

require_once __DIR__ . '/consultas.php';

function saveTable(?int $id, int $number, int $capacity, string $status): bool
{
    $pdo = getDbConnection();

    if ($id && $id > 0) {
        $stmt = $pdo->prepare('UPDATE mesas SET numero_mesa = ?, capacidad = ?, estado = ? WHERE id_mesa = ?');
        return $stmt->execute([$number, $capacity, $status, $id]);
    }

    $stmt = $pdo->prepare('INSERT INTO mesas (numero_mesa, capacidad, estado) VALUES (?, ?, ?)');
    return $stmt->execute([$number, $capacity, $status]);
}

function toggleTableStatus(int $tableId): bool
{
    $pdo = getDbConnection();
    $table = getTableById($tableId);
    if (!$table) {
        return false;
    }

    if ($table['estado'] === 'ocupada') {
        throw new RuntimeException('No se puede desactivar una mesa que se encuentra ocupada con pedidos activos.');
    }

    $newStatus = ($table['estado'] === 'inactiva') ? 'disponible' : 'inactiva';
    $stmt = $pdo->prepare('UPDATE mesas SET estado = ? WHERE id_mesa = ?');
    return $stmt->execute([$newStatus, $tableId]);
}

// Actualiza la ocupación solo si la mesa no está desactivada
function syncTableOccupancy(PDO $pdo, int $tableId): void
{
    $stmt = $pdo->prepare(
        "SELECT COUNT(*) FROM pedidos
         WHERE id_mesa = ? AND estado IN ('pendiente', 'preparando', 'entregado')"
    );
    $stmt->execute([$tableId]);
    $activeOrders = (int)$stmt->fetchColumn();

    $newStatus = ($activeOrders > 0) ? 'ocupada' : 'disponible';
    $upd = $pdo->prepare("UPDATE mesas SET estado = ? WHERE id_mesa = ? AND estado != 'inactiva'");
    $upd->execute([$newStatus, $tableId]);
}
