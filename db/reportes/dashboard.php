<?php

require_once __DIR__ . '/../conexion.php';
require_once __DIR__ . '/filtros.php';
require_once __DIR__ . '/ventas.php';
require_once __DIR__ . '/operacion.php';
require_once __DIR__ . '/../mesas/consultas.php';

function calculateSalesVariation(PDO $pdo, float $currentSales, ?string $dateFrom, ?string $dateTo): ?float
{
    if ($dateFrom === null || $dateFrom === '' || $dateTo === null || $dateTo === '') {
        return null;
    }

    $fromDt = DateTime::createFromFormat('Y-m-d', $dateFrom);
    $toDt   = DateTime::createFromFormat('Y-m-d', $dateTo);

    if (!$fromDt || !$toDt || $fromDt->format('Y-m-d') !== $dateFrom || $toDt->format('Y-m-d') !== $dateTo) {
        return null;
    }
    if ($fromDt > $toDt) {
        return null;
    }

    $days = (int)$fromDt->diff($toDt)->days + 1;
    $prevToDt   = (clone $fromDt)->modify('-1 day');
    $prevFromDt = (clone $prevToDt)->modify('-' . ($days - 1) . ' days');

    [$prevWhere, $prevParams] = buildPaidDateFilter(
        $prevFromDt->format('Y-m-d'),
        $prevToDt->format('Y-m-d'),
        'p'
    );

    $stmtPrev = $pdo->prepare("SELECT COALESCE(SUM(p.total), 0) FROM pedidos p WHERE $prevWhere");
    $stmtPrev->execute($prevParams);
    $prevSales = (float)$stmtPrev->fetchColumn();

    if ($prevSales <= 0) {
        return null;
    }

    return round((($currentSales - $prevSales) / $prevSales) * 100, 1);
}

function formatTopDishSeries(array $rows): array
{
    $series = ['labels' => [], 'revenue' => [], 'units' => []];
    foreach (array_slice($rows, 0, 6) as $row) {
        $series['labels'][]  = (string)$row['nombre'];
        $series['revenue'][] = round((float)$row['importe_total'], 2);
        $series['units'][]   = (int)$row['unidades_vendidas'];
    }
    return $series;
}

function getDashboardData(?string $dateFrom = null, ?string $dateTo = null): array
{
    $pdo = getDbConnection();
    [$paidWhere, $paidParams]   = buildPaidDateFilter($dateFrom, $dateTo, 'p');
    [$orderWhere, $orderParams] = buildOrderDateFilter($dateFrom, $dateTo, 'p', 'fecha_pedido');

    // 1. Pedidos pagados del rango: ingresos, tendencia diaria, canal y tiempo de cierre
    $stmtPaid = $pdo->prepare(
        "SELECT p.id_mesa, p.total, p.fecha_pedido, p.fecha_cierre
         FROM pedidos p
         WHERE $paidWhere
         ORDER BY p.fecha_cierre ASC"
    );
    $stmtPaid->execute($paidParams);
    $paidOrders = $stmtPaid->fetchAll();

    $totalVentas = 0.0;
    $totalMinutes = 0.0;
    $closedWithTime = 0;
    $trendByDay = [];
    $channels = [
        'Salón'       => ['revenue' => 0.0, 'orders' => 0],
        'Para Llevar' => ['revenue' => 0.0, 'orders' => 0],
    ];

    foreach ($paidOrders as $po) {
        $amount = (float)$po['total'];
        $totalVentas += $amount;

        if (!empty($po['fecha_cierre'])) {
            $openTs  = strtotime((string)$po['fecha_pedido']);
            $closeTs = strtotime((string)$po['fecha_cierre']);
            if ($openTs && $closeTs && $closeTs >= $openTs) {
                $totalMinutes += ($closeTs - $openTs) / 60;
                $closedWithTime++;
            }

            $dayKey = date('Y-m-d', $closeTs);
            if (!isset($trendByDay[$dayKey])) {
                $trendByDay[$dayKey] = ['revenue' => 0.0, 'orders' => 0];
            }
            $trendByDay[$dayKey]['revenue'] += $amount;
            $trendByDay[$dayKey]['orders']++;
        }

        $channelName = ($po['id_mesa'] === null) ? 'Para Llevar' : 'Salón';
        $channels[$channelName]['revenue'] += $amount;
        $channels[$channelName]['orders']++;
    }

    $pedidosTotales    = count($paidOrders);
    $ticketPromedio    = $pedidosTotales > 0 ? ($totalVentas / $pedidosTotales) : 0.0;
    $tiempoPromedioMin = $closedWithTime > 0 ? round($totalMinutes / $closedWithTime, 1) : 0.0;
    $variacionVentas   = calculateSalesVariation($pdo, $totalVentas, $dateFrom, $dateTo);

    ksort($trendByDay);
    $trendLabels = [];
    $trendRevenue = [];
    $trendOrders = [];
    foreach ($trendByDay as $day => $vals) {
        $trendLabels[]  = date('d/m', strtotime($day));
        $trendRevenue[] = round($vals['revenue'], 2);
        $trendOrders[]  = $vals['orders'];
    }

    $activeChannels = array_filter($channels, static fn(array $c): bool => $c['orders'] > 0);
    uasort($activeChannels, static fn(array $a, array $b): int => $b['revenue'] <=> $a['revenue']);
    $channelLabels = [];
    $channelRevenue = [];
    $channelOrders = [];
    foreach ($activeChannels as $name => $vals) {
        $channelLabels[]  = $name;
        $channelRevenue[] = round($vals['revenue'], 2);
        $channelOrders[]  = $vals['orders'];
    }

    // 2. Pedidos activos en cocina/salón (tiempo real)
    $stmtActive = $pdo->query(
        "SELECT estado, COUNT(*) AS cantidad, COALESCE(SUM(total), 0) AS monto
         FROM pedidos
         WHERE estado IN ('pendiente', 'preparando', 'entregado')
         GROUP BY estado"
    );
    $activeCounts = ['pendiente' => 0, 'preparando' => 0, 'entregado' => 0];
    $pedidosActivos = 0;
    $montoPorCobrar = 0.0;
    foreach ($stmtActive->fetchAll() as $row) {
        $st = (string)$row['estado'];
        $qty = (int)$row['cantidad'];
        $activeCounts[$st] = $qty;
        $pedidosActivos += $qty;
        $montoPorCobrar += (float)$row['monto'];
    }

    // 3. Pedidos generales del rango: cancelaciones, resumen de estados y demanda por hora
    $stmtOrders = $pdo->prepare(
        "SELECT p.estado, p.total, p.fecha_pedido
         FROM pedidos p
         WHERE $orderWhere"
    );
    $stmtOrders->execute($orderParams);
    $allRangeOrders = $stmtOrders->fetchAll();

    $pedidosUniverso = count($allRangeOrders);
    $pedidosCancelados = 0;
    $ventaPerdida = 0.0;
    $statusSummary = ['pagado' => 0, 'activos' => 0, 'cancelado' => 0];
    $hourlyMap = [];

    foreach ($allRangeOrders as $ord) {
        $st = (string)$ord['estado'];
        $amt = (float)$ord['total'];

        if ($st === 'cancelado') {
            $pedidosCancelados++;
            $ventaPerdida += $amt;
            $statusSummary['cancelado']++;
            continue;
        }

        if ($st === 'pagado') {
            $statusSummary['pagado']++;
        } else {
            $statusSummary['activos']++;
        }

        $hour = (int)date('G', strtotime((string)$ord['fecha_pedido']));
        if (!isset($hourlyMap[$hour])) {
            $hourlyMap[$hour] = ['orders' => 0, 'revenue' => 0.0];
        }
        $hourlyMap[$hour]['orders']++;
        if ($st === 'pagado') {
            $hourlyMap[$hour]['revenue'] += $amt;
        }
    }

    $tasaCancelacion = $pedidosUniverso > 0 ? round(($pedidosCancelados / $pedidosUniverso) * 100, 1) : 0.0;

    ksort($hourlyMap);
    $hourlyLabels = [];
    $hourlyOrders = [];
    $hourlyRevenue = [];
    foreach ($hourlyMap as $hour => $vals) {
        $hourlyLabels[]  = sprintf('%02d:00', $hour);
        $hourlyOrders[]  = $vals['orders'];
        $hourlyRevenue[] = round($vals['revenue'], 2);
    }

    // 4. Platillos y categorías reutilizando la consulta de reporte
    $dishesReport = getReportTopDishes($dateFrom, $dateTo);
    $dishesByRevenue = $dishesReport;
    usort($dishesByRevenue, static function (array $a, array $b): int {
        $revCmp = (float)$b['importe_total'] <=> (float)$a['importe_total'];
        return $revCmp !== 0 ? $revCmp : ((int)$b['unidades_vendidas'] <=> (int)$a['unidades_vendidas']);
    });

    $catTotals = [];
    foreach ($dishesReport as $dr) {
        $cat = (string)$dr['categoria'];
        if (!isset($catTotals[$cat])) {
            $catTotals[$cat] = ['revenue' => 0.0, 'units' => 0];
        }
        $catTotals[$cat]['revenue'] += (float)$dr['importe_total'];
        $catTotals[$cat]['units'] += (int)$dr['unidades_vendidas'];
    }
    uasort($catTotals, static fn(array $a, array $b): int => $b['revenue'] <=> $a['revenue']);

    $catLabels = [];
    $catRevenue = [];
    $catUnits = [];
    foreach ($catTotals as $catName => $vals) {
        $catLabels[]  = $catName;
        $catRevenue[] = round($vals['revenue'], 2);
        $catUnits[]   = $vals['units'];
    }

    // 5. Inventario reutilizando el reporte de existencias
    $inventoryRows = getReportInventoryStatus();
    $totalInsumos = count($inventoryRows);
    $insumosBajoStock = 0;
    foreach ($inventoryRows as $inv) {
        if ((int)$inv['bajo_stock'] === 1) {
            $insumosBajoStock++;
        }
    }

    $sortedInventory = $inventoryRows;
    usort($sortedInventory, static function (array $a, array $b): int {
        $covCmp = (float)$a['cobertura_pct'] <=> (float)$b['cobertura_pct'];
        return $covCmp !== 0 ? $covCmp : ((float)$a['cantidad_stock'] <=> (float)$b['cantidad_stock']);
    });

    $criticalRow = $sortedInventory[0] ?? null;
    $criticalIngredient = $criticalRow ? [
        'nombre'         => (string)$criticalRow['nombre'],
        'cantidad_stock' => (float)$criticalRow['cantidad_stock'],
        'stock_minimo'   => (float)$criticalRow['stock_minimo'],
        'unidad_medida'  => (string)$criticalRow['unidad_medida'],
    ] : null;

    $inventoryCoverage = [];
    foreach (array_slice($sortedInventory, 0, 6) as $inv) {
        $inventoryCoverage[] = [
            'nombre'         => (string)$inv['nombre'],
            'cantidad_stock' => (float)$inv['cantidad_stock'],
            'stock_minimo'   => (float)$inv['stock_minimo'],
            'unidad_medida'  => (string)$inv['unidad_medida'],
            'cobertura_pct'  => (float)$inv['cobertura_pct'],
        ];
    }

    // 6. Ocupación de mesas reutilizando el catálogo de mesas
    $mesasOcupadas = 0;
    $mesasActivas = 0;
    foreach (getTables() as $table) {
        if ($table['estado'] !== 'inactiva') {
            $mesasActivas++;
            if ($table['estado'] === 'ocupada') {
                $mesasOcupadas++;
            }
        }
    }
    $ocupacionPct = $mesasActivas > 0 ? round(($mesasOcupadas / $mesasActivas) * 100, 1) : 0.0;

    return [
        'kpis' => [
            'total_ventas'        => $totalVentas,
            'pedidos_totales'     => $pedidosTotales,
            'ticket_promedio'     => $ticketPromedio,
            'variacion_ventas'    => $variacionVentas,
            'pedidos_activos'     => $pedidosActivos,
            'monto_por_cobrar'    => $montoPorCobrar,
            'pendientes'          => $activeCounts['pendiente'],
            'preparando'          => $activeCounts['preparando'],
            'entregados'          => $activeCounts['entregado'],
            'insumos_bajo_stock'  => $insumosBajoStock,
            'total_insumos'       => $totalInsumos,
            'insumo_critico'      => $criticalIngredient,
            'mesas_ocupadas'      => $mesasOcupadas,
            'mesas_activas'       => $mesasActivas,
            'ocupacion_pct'       => $ocupacionPct,
            'tiempo_promedio_min' => $tiempoPromedioMin,
            'pedidos_cancelados'  => $pedidosCancelados,
            'pedidos_universo'    => $pedidosUniverso,
            'tasa_cancelacion'    => $tasaCancelacion,
            'venta_perdida'       => $ventaPerdida,
        ],
        'charts' => [
            'sales_trend' => [
                'labels'  => $trendLabels,
                'revenue' => $trendRevenue,
                'orders'  => $trendOrders,
            ],
            'top_dishes' => [
                'by_revenue' => formatTopDishSeries($dishesByRevenue),
                'by_units'   => formatTopDishSeries($dishesReport),
            ],
            'sales_by_category' => [
                'labels'  => $catLabels,
                'revenue' => $catRevenue,
                'units'   => $catUnits,
            ],
            'hourly_demand' => [
                'labels'  => $hourlyLabels,
                'orders'  => $hourlyOrders,
                'revenue' => $hourlyRevenue,
            ],
            'channel_mix' => [
                'labels'  => $channelLabels,
                'revenue' => $channelRevenue,
                'orders'  => $channelOrders,
            ],
            'order_status'       => $statusSummary,
            'inventory_coverage' => $inventoryCoverage,
        ],
    ];
}
