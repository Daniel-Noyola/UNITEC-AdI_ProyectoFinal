<?php

require_once __DIR__ . '/../conexion.php';

const INGREDIENT_UNITS = [
    'kg'  => 'Kilogramos (kg)',
    'g'   => 'Gramos (g)',
    'L'   => 'Litros (L)',
    'ml'  => 'Mililitros (ml)',
    'pza' => 'Piezas (pza)',
    'paq' => 'Paquetes (paq)',
];

function getIngredients(): array
{
    $pdo = getDbConnection();
    $stmt = $pdo->query('SELECT * FROM ingredientes ORDER BY nombre ASC');
    return $stmt->fetchAll();
}
