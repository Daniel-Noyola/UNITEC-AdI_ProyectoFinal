<?php

require_once __DIR__ . '/../conexion.php';

function getRecipeForDish(int $dishId): array
{
    $pdo = getDbConnection();
    $stmt = $pdo->prepare(
        'SELECT r.id_ingrediente, r.cantidad_requerida, i.nombre, i.unidad_medida, i.cantidad_stock
         FROM recetas r
         JOIN ingredientes i ON r.id_ingrediente = i.id_ingrediente
         WHERE r.id_platillo = ?
         ORDER BY i.nombre ASC'
    );
    $stmt->execute([$dishId]);
    return $stmt->fetchAll();
}

function getRecipeCountsByDish(): array
{
    $pdo = getDbConnection();
    $stmt = $pdo->query('SELECT id_platillo, COUNT(*) AS total FROM recetas GROUP BY id_platillo');

    $counts = [];
    foreach ($stmt->fetchAll() as $row) {
        $counts[(int)$row['id_platillo']] = (int)$row['total'];
    }

    return $counts;
}
