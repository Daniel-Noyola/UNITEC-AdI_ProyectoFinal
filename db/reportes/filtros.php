<?php

function buildPaidDateFilter(?string $from, ?string $to, string $alias = 'pedidos'): array
{
    $conditions = ["$alias.estado = 'pagado'"];
    $params = [];

    if ($from !== null && $from !== '') {
        $conditions[] = "DATE($alias.fecha_cierre) >= ?";
        $params[] = $from;
    }
    if ($to !== null && $to !== '') {
        $conditions[] = "DATE($alias.fecha_cierre) <= ?";
        $params[] = $to;
    }

    return [implode(' AND ', $conditions), $params];
}

function buildOrderDateFilter(?string $from, ?string $to, string $alias = 'pedidos', string $column = 'fecha_pedido'): array
{
    $conditions = ['1 = 1'];
    $params = [];

    if ($from !== null && $from !== '') {
        $conditions[] = "DATE($alias.$column) >= ?";
        $params[] = $from;
    }
    if ($to !== null && $to !== '') {
        $conditions[] = "DATE($alias.$column) <= ?";
        $params[] = $to;
    }

    return [implode(' AND ', $conditions), $params];
}
