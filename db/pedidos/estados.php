<?php

require_once __DIR__ . '/../conexion.php';
require_once __DIR__ . '/../mesas/gestion.php';

const VALID_ORDER_TRANSITIONS = [
    'pendiente'  => ['preparando', 'cancelado'],
    'preparando' => ['entregado', 'cancelado'],
    'entregado'  => ['pagado', 'cancelado'],
    'pagado'     => [],
    'cancelado'  => [],
];

function updateOrderStatus(int $orderId, string $newStatus): void
{
    $pdo = getDbConnection();
    $pdo->beginTransaction();

    try {
        $stmt = $pdo->prepare('SELECT * FROM pedidos WHERE id_pedido = ? FOR UPDATE');
        $stmt->execute([$orderId]);
        $order = $stmt->fetch();

        if (!$order) {
            throw new RuntimeException('El pedido especificado no existe.');
        }

        $currentStatus = $order['estado'];
        if ($currentStatus === $newStatus) {
            $pdo->commit();
            return;
        }

        $allowed = VALID_ORDER_TRANSITIONS[$currentStatus] ?? [];
        if (!in_array($newStatus, $allowed, true)) {
            throw new RuntimeException("Transición no permitida: de \"$currentStatus\" a \"$newStatus\".");
        }

        // Reponer inventario una sola vez al cancelar
        if ($newStatus === 'cancelado') {
            $detailsStmt = $pdo->prepare('SELECT id_platillo, cantidad FROM detalle_pedido WHERE id_pedido = ?');
            $detailsStmt->execute([$orderId]);

            $recStmt     = $pdo->prepare('SELECT id_ingrediente, cantidad_requerida FROM recetas WHERE id_platillo = ?');
            $restoreStmt = $pdo->prepare('UPDATE ingredientes SET cantidad_stock = cantidad_stock + ? WHERE id_ingrediente = ?');

            foreach ($detailsStmt->fetchAll() as $d) {
                $recStmt->execute([$d['id_platillo']]);
                foreach ($recStmt->fetchAll() as $r) {
                    $restoreStmt->execute([(float)$r['cantidad_requerida'] * (int)$d['cantidad'], $r['id_ingrediente']]);
                }
            }
        }

        if ($newStatus === 'pagado') {
            $upd = $pdo->prepare('UPDATE pedidos SET estado = ?, fecha_cierre = NOW() WHERE id_pedido = ?');
            $upd->execute([$newStatus, $orderId]);
        } else {
            $upd = $pdo->prepare('UPDATE pedidos SET estado = ? WHERE id_pedido = ?');
            $upd->execute([$newStatus, $orderId]);
        }

        if (!empty($order['id_mesa'])) {
            syncTableOccupancy($pdo, (int)$order['id_mesa']);
        }

        $pdo->commit();
    } catch (Exception $e) {
        $pdo->rollBack();
        throw $e;
    }
}
