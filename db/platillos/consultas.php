<?php

require_once __DIR__ . '/../conexion.php';

const DISH_CATEGORIES = [
    'Entradas',
    'Platos Fuertes',
    'Ensaladas',
    'Bebidas',
    'Postres',
    'Desayunos',
];

function getDishes(bool $onlyAvailable = false, ?string $category = null): array
{
    $pdo = getDbConnection();
    $conditions = [];
    $params = [];

    if ($onlyAvailable) {
        $conditions[] = 'disponible = 1';
    }

    if ($category !== null && $category !== '') {
        $conditions[] = 'categoria = ?';
        $params[] = $category;
    }

    $sql = 'SELECT * FROM platillos';
    if (!empty($conditions)) {
        $sql .= ' WHERE ' . implode(' AND ', $conditions);
    }
    $sql .= ' ORDER BY categoria ASC, nombre ASC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function getDishById(int $dishId): ?array
{
    $pdo = getDbConnection();
    $stmt = $pdo->prepare('SELECT * FROM platillos WHERE id_platillo = ? LIMIT 1');
    $stmt->execute([$dishId]);
    return $stmt->fetch() ?: null;
}

function getCategories(): array
{
    $pdo = getDbConnection();
    $stmt = $pdo->query("SELECT DISTINCT categoria FROM platillos WHERE categoria IS NOT NULL AND categoria != '' ORDER BY categoria ASC");
    return $stmt->fetchAll(PDO::FETCH_COLUMN);
}
