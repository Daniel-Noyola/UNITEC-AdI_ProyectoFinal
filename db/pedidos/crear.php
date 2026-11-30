<?php

require_once __DIR__ . '/../conexion.php';

function createOrder(int $userId, ?int $tableId, array $items): int
{
    if (empty($items)) {
        throw new InvalidArgumentException('El pedido debe incluir al menos un platillo.');
    }

    $dishQuantities = [];
    foreach ($items as $item) {
        $dishId = (int)($item['id_platillo'] ?? 0);
        $qty    = (int)($item['cantidad'] ?? 0);
        if ($dishId > 0 && $qty > 0) {
            $dishQuantities[$dishId] = ($dishQuantities[$dishId] ?? 0) + $qty;
        }
    }

    if (empty($dishQuantities)) {
        throw new InvalidArgumentException('No se indicaron cantidades válidas para los platillos.');
    }

    $pdo = getDbConnection();
    $pdo->beginTransaction();

    try {
        // Bloquear mesa mientras se valida disponibilidad
        if ($tableId !== null && $tableId > 0) {
            $tableStmt = $pdo->prepare('SELECT estado FROM mesas WHERE id_mesa = ? FOR UPDATE');
            $tableStmt->execute([$tableId]);
            $tableStatus = $tableStmt->fetchColumn();

            if (!$tableStatus) {
                throw new RuntimeException('La mesa seleccionada no existe.');
            }
            if ($tableStatus === 'inactiva') {
                throw new RuntimeException('No se pueden abrir pedidos en una mesa inactiva.');
            }
            if ($tableStatus === 'ocupada') {
                throw new RuntimeException('La mesa seleccionada ya se encuentra ocupada.');
            }
        }

        // Consultar precios reales en base de datos
        $dishStmt = $pdo->prepare('SELECT id_platillo, nombre, precio, disponible FROM platillos WHERE id_platillo = ?');
        $dishesMap = [];
        foreach ($dishQuantities as $dishId => $qty) {
            $dishStmt->execute([$dishId]);
            $dish = $dishStmt->fetch();
            if (!$dish) {
                throw new RuntimeException('Uno o más platillos seleccionados no existen.');
            }
            if ((int)$dish['disponible'] !== 1) {
                throw new RuntimeException('El platillo "' . $dish['nombre'] . '" no está disponible actualmente.');
            }
            $dishesMap[$dishId] = $dish;
        }

        // Acumular insumos requeridos según recetas
        $requiredIngredients = [];
        $recipeStmt = $pdo->prepare(
            'SELECT r.id_ingrediente, r.cantidad_requerida, i.nombre, i.unidad_medida
             FROM recetas r
             JOIN ingredientes i ON r.id_ingrediente = i.id_ingrediente
             WHERE r.id_platillo = ?'
        );

        foreach ($dishQuantities as $dishId => $qty) {
            $recipeStmt->execute([$dishId]);
            foreach ($recipeStmt->fetchAll() as $rec) {
                $ingId = (int)$rec['id_ingrediente'];
                $needed = (float)$rec['cantidad_requerida'] * $qty;

                if (!isset($requiredIngredients[$ingId])) {
                    $requiredIngredients[$ingId] = [
                        'nombre'        => $rec['nombre'],
                        'unidad_medida' => $rec['unidad_medida'],
                        'cantidad'      => 0.0,
                    ];
                }
                $requiredIngredients[$ingId]['cantidad'] += $needed;
            }
        }

        // Bloquear ingredientes para evitar sobreventa y descontar stock
        $lockStmt   = $pdo->prepare('SELECT cantidad_stock FROM ingredientes WHERE id_ingrediente = ? FOR UPDATE');
        $deductStmt = $pdo->prepare('UPDATE ingredientes SET cantidad_stock = cantidad_stock - ? WHERE id_ingrediente = ?');

        foreach ($requiredIngredients as $ingId => $req) {
            $lockStmt->execute([$ingId]);
            $currentStock = (float)$lockStmt->fetchColumn();

            if ($currentStock < $req['cantidad']) {
                throw new RuntimeException(sprintf(
                    'Inventario insuficiente para "%s". Requerido: %.2f %s, en stock: %.2f %s.',
                    $req['nombre'],
                    $req['cantidad'],
                    $req['unidad_medida'],
                    $currentStock,
                    $req['unidad_medida']
                ));
            }

            $deductStmt->execute([$req['cantidad'], $ingId]);
        }

        $totalOrder = 0.0;
        foreach ($dishQuantities as $dishId => $qty) {
            $totalOrder += (float)$dishesMap[$dishId]['precio'] * $qty;
        }

        $orderStmt = $pdo->prepare(
            "INSERT INTO pedidos (id_usuario, id_mesa, fecha_pedido, estado, total, fecha_cierre)
             VALUES (?, ?, NOW(), 'pendiente', ?, NULL)"
        );
        $orderStmt->execute([
            $userId,
            ($tableId && $tableId > 0) ? $tableId : null,
            $totalOrder,
        ]);
        $orderId = (int)$pdo->lastInsertId();

        $detailStmt = $pdo->prepare(
            'INSERT INTO detalle_pedido (id_pedido, id_platillo, cantidad, precio_unitario, subtotal)
             VALUES (?, ?, ?, ?, ?)'
        );
        foreach ($dishQuantities as $dishId => $qty) {
            $unitPrice = (float)$dishesMap[$dishId]['precio'];
            $detailStmt->execute([$orderId, $dishId, $qty, $unitPrice, $unitPrice * $qty]);
        }

        if ($tableId && $tableId > 0) {
            $updTable = $pdo->prepare("UPDATE mesas SET estado = 'ocupada' WHERE id_mesa = ?");
            $updTable->execute([$tableId]);
        }

        $pdo->commit();
        return $orderId;
    } catch (Exception $e) {
        $pdo->rollBack();
        throw $e;
    }
}
