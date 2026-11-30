<?php

require_once __DIR__ . '/consultas.php';

function saveDish(?int $id, string $name, ?string $description, float $price, string $category, int $available, ?string $image = null): int
{
    if ($price < 0) {
        throw new InvalidArgumentException('El precio del platillo no puede ser negativo.');
    }

    $cleanCategory = trim($category);
    if (!in_array($cleanCategory, DISH_CATEGORIES, true)) {
        throw new InvalidArgumentException('La categoría seleccionada no es válida.');
    }

    $pdo = getDbConnection();
    $desc = $description ? trim($description) : null;
    $disp = $available ? 1 : 0;

    if ($id && $id > 0) {
        if ($image !== null) {
            $stmt = $pdo->prepare(
                'UPDATE platillos SET nombre = ?, descripcion = ?, precio = ?, categoria = ?, disponible = ?, imagen = ? WHERE id_platillo = ?'
            );
            $stmt->execute([trim($name), $desc, $price, $cleanCategory, $disp, $image, $id]);
        } else {
            $stmt = $pdo->prepare(
                'UPDATE platillos SET nombre = ?, descripcion = ?, precio = ?, categoria = ?, disponible = ? WHERE id_platillo = ?'
            );
            $stmt->execute([trim($name), $desc, $price, $cleanCategory, $disp, $id]);
        }
        return $id;
    }

    $stmt = $pdo->prepare(
        'INSERT INTO platillos (nombre, descripcion, precio, categoria, disponible, imagen) VALUES (?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([trim($name), $desc, $price, $cleanCategory, $disp, $image]);

    return (int)$pdo->lastInsertId();
}

function toggleDishAvailability(int $dishId): bool
{
    $dish = getDishById($dishId);
    if (!$dish) {
        return false;
    }

    $newStatus = ((int)$dish['disponible'] === 1) ? 0 : 1;
    $pdo = getDbConnection();
    $stmt = $pdo->prepare('UPDATE platillos SET disponible = ? WHERE id_platillo = ?');
    return $stmt->execute([$newStatus, $dishId]);
}
