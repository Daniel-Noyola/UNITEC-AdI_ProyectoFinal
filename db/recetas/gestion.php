<?php

require_once __DIR__ . '/../conexion.php';

function saveRecipe(int $dishId, array $items): void
{
    $pdo = getDbConnection();
    $pdo->beginTransaction();

    try {
        $del = $pdo->prepare('DELETE FROM recetas WHERE id_platillo = ?');
        $del->execute([$dishId]);

        $ins = $pdo->prepare(
            'INSERT INTO recetas (id_platillo, id_ingrediente, cantidad_requerida) VALUES (?, ?, ?)'
        );

        foreach ($items as $item) {
            $ingId = (int)($item['id_ingrediente'] ?? 0);
            $qty   = (float)($item['cantidad_requerida'] ?? 0);
            if ($ingId > 0 && $qty > 0) {
                $ins->execute([$dishId, $ingId, $qty]);
            }
        }

        $pdo->commit();
    } catch (Exception $e) {
        $pdo->rollBack();
        throw $e;
    }
}
