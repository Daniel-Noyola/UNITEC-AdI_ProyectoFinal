<?php
require_once __DIR__ . '/../../helpers/auth.php';
require_once __DIR__ . '/../../helpers/funciones.php';
require_once __DIR__ . '/../../helpers/layout.php';
require_once __DIR__ . '/../../db/reportes/ventas.php';
require_once __DIR__ . '/../../db/reportes/operacion.php';

requireAdmin();

$tabReport     = $_GET['tab'] ?? '1';
$repFrom       = $_GET['from'] ?? null;
$repTo         = $_GET['to'] ?? null;
$reportScripts = '';

/**
 * Renderiza una fila de tarjetas de resumen en Flexbox para cualquier reporte.
 */
function renderReportSummary(array $items): void
{
    echo '<div class="report-summary">';
    foreach ($items as $item) {
        $toneClass = !empty($item['tone']) ? ' report-stat--' . e($item['tone']) : '';
        echo '<div class="report-stat' . $toneClass . '">';
        echo '<span class="report-stat__label">' . e($item['label']) . '</span>';
        echo '<strong class="report-stat__value">' . e($item['value']) . '</strong>';
        if (!empty($item['sub'])) {
            echo '<span class="report-stat__sub">' . e($item['sub']) . '</span>';
        }
        echo '</div>';
    }
    echo '</div>';
}

renderHeader('Reportes del Restaurante', 'reports');
?>

<div class="segmented-tabs">
  <a href="reports.php?tab=1" class="segmented-tabs__item <?= $tabReport === '1' ? 'segmented-tabs__item--active' : '' ?>">1. Ventas por Periodo</a>
  <a href="reports.php?tab=2" class="segmented-tabs__item <?= $tabReport === '2' ? 'segmented-tabs__item--active' : '' ?>">2. Platillos Más Vendidos</a>
  <a href="reports.php?tab=3" class="segmented-tabs__item <?= $tabReport === '3' ? 'segmented-tabs__item--active' : '' ?>">3. Clientes y Gasto Acumulado</a>
  <a href="reports.php?tab=4" class="segmented-tabs__item <?= $tabReport === '4' ? 'segmented-tabs__item--active' : '' ?>">4. Inventario y Stock Mínimo</a>
  <a href="reports.php?tab=5" class="segmented-tabs__item <?= $tabReport === '5' ? 'segmented-tabs__item--active' : '' ?>">5. Historial Completo de Pedidos</a>
</div>

<?php if (in_array($tabReport, ['1', '2', '3', '5'], true)): ?>
  <div class="card">
    <div class="card__body">
      <form method="GET" action="reports.php" class="form-row">
        <input type="hidden" name="tab" value="<?= e($tabReport) ?>">
        <div class="form-group">
          <label class="form-label" for="from">Fecha Desde</label>
          <input type="date" id="from" name="from" value="<?= e($repFrom) ?>" class="form-control">
        </div>
        <div class="form-group">
          <label class="form-label" for="to">Fecha Hasta</label>
          <input type="date" id="to" name="to" value="<?= e($repTo) ?>" class="form-control">
        </div>
        <div class="form-group filter-bar">
          <button type="submit" class="btn btn--primary">Generar Reporte</button>
          <?php if ($repFrom || $repTo): ?>
            <a href="reports.php?tab=<?= e($tabReport) ?>" class="btn btn--outline">Limpiar</a>
          <?php endif; ?>
        </div>
      </form>
    </div>
  </div>
<?php endif; ?>

<?php if ($tabReport === '1'): ?>
  <?php
    $salesData = getReportSalesByPeriod($repFrom, $repTo);
    $sumSales = 0.0;
    $sumOrders = 0;
    $maxDaySales = 0.0;
    $bestDayLabel = 'N/D';
    foreach ($salesData as $r) {
        $v = (float)$r['total_ventas'];
        $sumSales += $v;
        $sumOrders += (int)$r['total_pedidos'];
        if ($v > $maxDaySales) {
            $maxDaySales = $v;
            $bestDayLabel = date('d/m/Y', strtotime($r['periodo']));
        }
    }
    $daysCount     = count($salesData);
    $avgTicketAll  = $sumOrders > 0 ? ($sumSales / $sumOrders) : 0.0;
    $avgDailySales = $daysCount > 0 ? ($sumSales / $daysCount) : 0.0;

    $chronologicalSales = array_reverse($salesData);
    $salesChartPayload = [
        'labels'    => [],
        'sales'     => [],
        'avgTicket' => [],
        'orders'    => [],
    ];
    foreach ($chronologicalSales as $row) {
        $salesChartPayload['labels'][]    = date('d/m/Y', strtotime((string)$row['periodo']));
        $salesChartPayload['sales'][]     = round((float)$row['total_ventas'], 2);
        $salesChartPayload['avgTicket'][] = round((float)$row['ticket_promedio'], 2);
        $salesChartPayload['orders'][]    = (int)$row['total_pedidos'];
    }

    renderReportSummary([
        ['label' => 'Venta Total del Periodo', 'value' => '$' . number_format($sumSales, 2), 'sub' => $daysCount . ' días con ventas', 'tone' => 'accent'],
        ['label' => 'Pedidos Pagados', 'value' => (string)$sumOrders, 'sub' => 'Prom. diario: $' . number_format($avgDailySales, 2), 'tone' => 'info'],
        ['label' => 'Ticket Promedio', 'value' => '$' . number_format($avgTicketAll, 2), 'sub' => 'Promedio por cuenta pagada', 'tone' => 'neutral'],
        ['label' => 'Día con Mayor Venta', 'value' => $bestDayLabel, 'sub' => $maxDaySales > 0 ? '$' . number_format($maxDaySales, 2) . ' recaudados' : 'Sin registros', 'tone' => 'success'],
    ]);
  ?>
  <div class="card chart-card">
    <div class="card__header">
      <div>
        <h2 class="card__title">Reporte 1: Ventas por Periodo (Pedidos Pagados)</h2>
        <span class="card__subtitle">Evolución diaria de venta total, ticket promedio y pedidos pagados</span>
      </div>
    </div>
    <div class="card__body">
      <div id="reportSalesChart" class="chart-card__canvas"></div>
    </div>
  </div>
  <?php
    $salesChartJson = json_encode(
        $salesChartPayload,
        JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE
    );
    ob_start();
  ?>
  <script src="https://cdn.jsdelivr.net/npm/apexcharts"></script>
  <script>
    document.addEventListener('DOMContentLoaded', () => {
      const salesData = <?= $salesChartJson ?>;
      const container = document.querySelector('#reportSalesChart');
      if (!container) return;

      const showEmpty = (msg) => {
        container.innerHTML = '';
        const box = document.createElement('div');
        box.className = 'chart-empty';
        box.textContent = msg;
        container.appendChild(box);
      };

      if (typeof ApexCharts === 'undefined') {
        showEmpty('No se pudo cargar ApexCharts desde el CDN.');
        return;
      }

      if (!salesData.labels || salesData.labels.length === 0) {
        showEmpty('No hay ventas registradas en el periodo.');
        return;
      }

      const formatCurrency = (val) => '$' + Number(val || 0).toLocaleString('es-MX', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
      });

      const maxMoney = Math.ceil(Math.max(...salesData.sales, ...salesData.avgTicket, 100) * 1.15);

      new ApexCharts(container, {
        chart: {
          type: 'line',
          height: 360,
          fontFamily: "'Segoe UI', system-ui, -apple-system, sans-serif",
          toolbar: { show: false },
          zoom: { enabled: false },
        },
        series: [
          { name: 'Venta Total ($)', type: 'column', data: salesData.sales },
          { name: 'Ticket Promedio ($)', type: 'line', data: salesData.avgTicket },
          { name: 'Pedidos Pagados', type: 'line', data: salesData.orders },
        ],
        colors: ['#F97316', '#10B981', '#0284C7'],
        stroke: {
          width: [0, 2.5, 3],
          curve: 'smooth',
          dashArray: [0, 5, 0],
        },
        plotOptions: {
          bar: { borderRadius: 6, columnWidth: '50%' },
        },
        dataLabels: { enabled: false },
        labels: salesData.labels,
        xaxis: {
          labels: { style: { colors: '#64748B', fontSize: '12px' } },
          axisBorder: { color: '#E2E8F0' },
        },
        yaxis: [
          {
            seriesName: 'Venta Total ($)',
            min: 0,
            max: maxMoney,
            title: { text: 'Monto ($)', style: { color: '#64748B', fontWeight: 600 } },
            labels: {
              style: { colors: '#64748B' },
              formatter: (val) => '$' + Math.round(val).toLocaleString('es-MX'),
            },
          },
          {
            seriesName: 'Venta Total ($)',
            min: 0,
            max: maxMoney,
            show: false,
          },
          {
            seriesName: 'Pedidos Pagados',
            min: 0,
            opposite: true,
            title: { text: 'Pedidos Pagados', style: { color: '#64748B', fontWeight: 600 } },
            labels: {
              style: { colors: '#64748B' },
              formatter: (val) => Math.round(val),
            },
          },
        ],
        grid: { borderColor: '#E2E8F0', strokeDashArray: 4 },
        legend: { position: 'top', horizontalAlign: 'right' },
        tooltip: {
          shared: true,
          intersect: false,
          y: [
            { formatter: (val) => formatCurrency(val) },
            { formatter: (val) => formatCurrency(val) },
            { formatter: (val) => Math.round(val || 0) + ' pedidos' },
          ],
        },
      }).render();
    });
  </script>
  <?php
    $reportScripts = ob_get_clean();
  ?>

<?php elseif ($tabReport === '2'): ?>
  <?php
    $topDishes = getReportTopDishes($repFrom, $repTo);
    $totalUnits = 0;
    $totalDishRevenue = 0.0;
    $leaderByRevenue = null;
    $categoryTotals = [];

    foreach ($topDishes as $td) {
        $u   = (int)$td['unidades_vendidas'];
        $imp = (float)$td['importe_total'];
        $cat = (string)$td['categoria'];

        $totalUnits += $u;
        $totalDishRevenue += $imp;
        $categoryTotals[$cat] = ($categoryTotals[$cat] ?? 0.0) + $imp;

        if ($leaderByRevenue === null || $imp > (float)$leaderByRevenue['importe_total']) {
            $leaderByRevenue = $td;
        }
    }

    $dishesCount   = count($topDishes);
    $leaderByUnits = $topDishes[0] ?? null;

    $topCategory = '';
    if (!empty($categoryTotals)) {
        arsort($categoryTotals);
        $topCategory = (string)array_key_first($categoryTotals);
    }

    $sortedByRevenue = $topDishes;
    usort($sortedByRevenue, static function (array $a, array $b): int {
        $revCmp = (float)$b['importe_total'] <=> (float)$a['importe_total'];
        return $revCmp !== 0 ? $revCmp : ((int)$b['unidades_vendidas'] <=> (int)$a['unidades_vendidas']);
    });

    $packDishSeries = static function (array $rows): array {
        $series = [
            'labels'     => [],
            'units'      => [],
            'revenue'    => [],
            'categories' => [],
            'prices'     => [],
        ];
        foreach ($rows as $row) {
            $series['labels'][]     = (string)$row['nombre'];
            $series['units'][]      = (int)$row['unidades_vendidas'];
            $series['revenue'][]    = round((float)$row['importe_total'], 2);
            $series['categories'][] = (string)$row['categoria'];
            $series['prices'][]     = round((float)$row['precio'], 2);
        }
        return $series;
    };

    $dishesChartPayload = [
        'by_units'   => $packDishSeries($topDishes),
        'by_revenue' => $packDishSeries($sortedByRevenue),
    ];

    renderReportSummary([
        [
            'label' => 'Más Pedido (Volumen)',
            'value' => $leaderByUnits ? $leaderByUnits['nombre'] : 'N/D',
            'sub'   => $leaderByUnits ? (int)$leaderByUnits['unidades_vendidas'] . ' unidades · $' . number_format((float)$leaderByUnits['importe_total'], 2) : 'Sin ventas',
            'tone'  => 'accent',
        ],
        [
            'label' => 'Mayor Facturación',
            'value' => $leaderByRevenue ? $leaderByRevenue['nombre'] : 'N/D',
            'sub'   => $leaderByRevenue ? '$' . number_format((float)$leaderByRevenue['importe_total'], 2) . ' · ' . (int)$leaderByRevenue['unidades_vendidas'] . ' uds.' : 'Sin ventas',
            'tone'  => 'success',
        ],
        [
            'label' => 'Total de Unidades',
            'value' => $totalUnits . ' pzas',
            'sub'   => $dishesCount . ' platillos vendidos',
            'tone'  => 'info',
        ],
        [
            'label' => 'Importe Acumulado',
            'value' => '$' . number_format($totalDishRevenue, 2),
            'sub'   => $topCategory !== '' ? 'Categoría líder: ' . $topCategory : 'Sin registros',
            'tone'  => 'accent',
        ],
    ]);
  ?>
  <div class="card chart-card">
    <div class="card__header">
      <div>
        <h2 class="card__title">Reporte 2: Platillos Más Vendidos (Unidades e Importe)</h2>
        <span class="card__subtitle">Comparativa completa por unidades vendidas e importe generado</span>
      </div>
      <div class="chart-toggle" role="group" aria-label="Modo de visualización de platillos">
        <button type="button" class="chart-toggle__btn chart-toggle__btn--active" data-report-dishes-mode="units">Unidades</button>
        <button type="button" class="chart-toggle__btn" data-report-dishes-mode="revenue">Importe ($)</button>
      </div>
    </div>
    <div class="card__body">
      <div id="reportTopDishesChart" class="chart-card__canvas"></div>
      <div class="report-totals-bar">
        <div class="report-totals-bar__item">
          <span class="report-totals-bar__label">Platillos Vendidos</span>
          <span class="report-totals-bar__value"><?= $dishesCount ?> distintos</span>
        </div>
        <div class="report-totals-bar__item">
          <span class="report-totals-bar__label">Total de Unidades</span>
          <span class="report-totals-bar__value"><?= $totalUnits ?> pzas</span>
        </div>
        <div class="report-totals-bar__item">
          <span class="report-totals-bar__label">Importe Acumulado</span>
          <span class="report-totals-bar__value report-totals-bar__value--accent">$<?= number_format($totalDishRevenue, 2) ?></span>
        </div>
        <div class="report-totals-bar__item">
          <span class="report-totals-bar__label">Categoría Líder</span>
          <span class="report-totals-bar__value"><?= e($topCategory !== '' ? $topCategory : 'N/D') ?></span>
        </div>
      </div>
    </div>
  </div>
  <?php
    $dishesChartJson = json_encode(
        $dishesChartPayload,
        JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE
    );
    ob_start();
  ?>
  <script src="https://cdn.jsdelivr.net/npm/apexcharts"></script>
  <script>
    document.addEventListener('DOMContentLoaded', () => {
      const dishesPayload = <?= $dishesChartJson ?>;
      const container = document.querySelector('#reportTopDishesChart');
      const toggleBtns = document.querySelectorAll('[data-report-dishes-mode]');
      if (!container) return;

      const showEmpty = (msg) => {
        container.innerHTML = '';
        const box = document.createElement('div');
        box.className = 'chart-empty';
        box.textContent = msg;
        container.appendChild(box);
      };

      if (typeof ApexCharts === 'undefined') {
        showEmpty('No se pudo cargar ApexCharts desde el CDN.');
        toggleBtns.forEach((btn) => { btn.disabled = true; });
        return;
      }

      const escapeHtml = (str) => String(str ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');

      const formatCurrency = (val) => '$' + Number(val || 0).toLocaleString('es-MX', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
      });

      const getModeConfig = (mode) => {
        const isRevenue = mode === 'revenue';
        const dataset = isRevenue ? (dishesPayload.by_revenue || {}) : (dishesPayload.by_units || {});
        return {
          dataset,
          isRevenue,
          seriesName: isRevenue ? 'Importe ($)' : 'Unidades Vendidas',
          seriesData: isRevenue ? (dataset.revenue || []) : (dataset.units || []),
          color: isRevenue ? '#F97316' : '#0284C7',
        };
      };

      const initial = getModeConfig('units');
      if (!initial.dataset.labels || initial.dataset.labels.length === 0) {
        showEmpty('No se encontraron platillos vendidos en pedidos pagados.');
        toggleBtns.forEach((btn) => { btn.disabled = true; });
        return;
      }

      let currentMode = 'units';
      const chartHeight = Math.max(360, initial.dataset.labels.length * 38);

      const dishesChart = new ApexCharts(container, {
        chart: {
          type: 'bar',
          height: chartHeight,
          fontFamily: "'Segoe UI', system-ui, -apple-system, sans-serif",
          toolbar: { show: false },
        },
        series: [{ name: initial.seriesName, data: initial.seriesData }],
        colors: [initial.color],
        plotOptions: {
          bar: { horizontal: true, borderRadius: 5, barHeight: '64%' },
        },
        dataLabels: {
          enabled: true,
          style: { fontSize: '11px', colors: ['#FFFFFF'] },
          formatter: (val) => currentMode === 'revenue'
            ? '$' + Math.round(val).toLocaleString('es-MX')
            : `${Math.round(val)} uds.`,
        },
        xaxis: {
          categories: initial.dataset.labels,
          labels: {
            style: { colors: '#64748B' },
            formatter: (val) => currentMode === 'revenue'
              ? '$' + Math.round(val).toLocaleString('es-MX')
              : Math.round(val),
          },
        },
        yaxis: {
          labels: { style: { colors: '#1E293B', fontSize: '12px' }, maxWidth: 210 },
        },
        grid: { borderColor: '#E2E8F0', strokeDashArray: 4 },
        tooltip: {
          custom: ({ dataPointIndex }) => {
            const ds = getModeConfig(currentMode).dataset;
            const name = escapeHtml(ds.labels[dataPointIndex] || '');
            const cat = escapeHtml(ds.categories[dataPointIndex] || '');
            const price = formatCurrency(ds.prices[dataPointIndex] || 0);
            const units = ds.units[dataPointIndex] || 0;
            const rev = formatCurrency(ds.revenue[dataPointIndex] || 0);
            return `<div style="padding:8px 10px;font-size:12px;">
              <strong>${name}</strong><br>
              Categoría: <b>${cat}</b><br>
              Precio base: <b>${price}</b><br>
              Unidades vendidas: <b>${units} pzas</b><br>
              Importe total: <b>${rev}</b>
            </div>`;
          },
        },
      });
      dishesChart.render();

      toggleBtns.forEach((btn) => {
        btn.addEventListener('click', () => {
          const nextMode = btn.getAttribute('data-report-dishes-mode');
          if (!nextMode || nextMode === currentMode) return;
          currentMode = nextMode;

          toggleBtns.forEach((b) => b.classList.toggle('chart-toggle__btn--active', b === btn));
          const cfg = getModeConfig(currentMode);
          dishesChart.updateOptions({
            colors: [cfg.color],
            xaxis: { categories: cfg.dataset.labels || [] },
            series: [{ name: cfg.seriesName, data: cfg.seriesData }],
          });
        });
      });
    });
  </script>
  <?php
    $reportScripts = ob_get_clean();
  ?>

<?php elseif ($tabReport === '3'): ?>
  <?php
    $topClients = getReportTopClients($repFrom, $repTo);
    $totalClientSpent = 0.0;
    foreach ($topClients as $tc) {
        $totalClientSpent += (float)$tc['total_gastado'];
    }
    $topClient = $topClients[0] ?? null;

    renderReportSummary([
        ['label' => 'Cliente Frecuente', 'value' => $topClient ? $topClient['nombre'] : 'N/D', 'sub' => $topClient ? (int)$topClient['total_pedidos'] . ' pedidos realizados' : 'Sin registros', 'tone' => 'accent'],
        ['label' => 'Clientes con Compras', 'value' => (string)count($topClients), 'sub' => 'Con al menos 1 pedido pagado', 'tone' => 'info'],
        ['label' => 'Gasto Acumulado', 'value' => '$' . number_format($totalClientSpent, 2), 'sub' => 'Suma de clientes listados', 'tone' => 'success'],
    ]);
  ?>
  <div class="card">
    <div class="card__header">
      <div>
        <h2 class="card__title">Reporte 3: Clientes con Más Compras y Gasto Acumulado</h2>
        <span class="card__subtitle">Frecuencia de visita, contacto y gasto total</span>
      </div>
    </div>
    <div class="card__body">
      <div class="table-responsive">
        <table class="data-table data-table--orders">
          <thead>
            <tr>
              <th>Cliente y Contacto</th>
              <th class="num-cell">Pedidos</th>
              <th>Última Compra</th>
              <th class="num-cell">Gasto Acumulado</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($topClients)): ?>
              <tr><td colspan="4">No se encontraron clientes con pedidos pagados.</td></tr>
            <?php else: ?>
              <?php foreach ($topClients as $tc): ?>
                <?php
                  $g = (float)$tc['total_gastado'];
                  $lastBuy = !empty($tc['ultima_compra']) ? date('d/m/Y · H:i', strtotime($tc['ultima_compra'])) : 'N/D';
                ?>
                <tr>
                  <td>
                    <div class="cell-stack">
                      <span class="cell-stack__main"><?= e($tc['nombre']) ?></span>
                      <span class="cell-stack__sub"><?= e($tc['correo']) ?><?= !empty($tc['telefono']) ? ' · ' . e($tc['telefono']) : '' ?></span>
                    </div>
                  </td>
                  <td class="num-cell"><strong><?= (int)$tc['total_pedidos'] ?></strong></td>
                  <td class="cell-stack__sub"><?= e($lastBuy) ?></td>
                  <td class="num-cell"><strong>$<?= number_format($g, 2) ?></strong></td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

<?php elseif ($tabReport === '4'): ?>
  <?php
    $invReport = getReportInventoryStatus();
    $lowStockCount = 0;
    $okStockCount = 0;
    foreach ($invReport as $inv) {
        if ((int)$inv['bajo_stock'] === 1) {
            $lowStockCount++;
        } else {
            $okStockCount++;
        }
    }

    renderReportSummary([
        ['label' => 'Total de Insumos', 'value' => (string)count($invReport), 'sub' => 'Ingredientes registrados', 'tone' => 'info'],
        ['label' => 'Requieren Reabastecimiento', 'value' => (string)$lowStockCount, 'sub' => $lowStockCount > 0 ? 'Igual o menor al stock mínimo' : 'Sin alertas activas', 'tone' => $lowStockCount > 0 ? 'danger' : 'success'],
        ['label' => 'Existencia Suficiente', 'value' => (string)$okStockCount, 'sub' => 'Por encima del mínimo', 'tone' => 'success'],
    ]);
  ?>
  <div class="card">
    <div class="card__header">
      <div>
        <h2 class="card__title">Reporte 4: Inventario Actual y Productos Bajo Stock Mínimo</h2>
        <span class="card__subtitle">Nivel de existencias respecto al umbral mínimo configurado</span>
      </div>
    </div>
    <div class="card__body">
      <div class="table-responsive">
        <table class="data-table data-table--orders">
          <thead>
            <tr>
              <th>Ingrediente</th>
              <th class="num-cell">Existencia</th>
              <th class="num-cell">Mínimo</th>
              <th>Nivel Visual</th>
              <th class="num-cell">Diferencia</th>
              <th>Estado de Alerta</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($invReport as $inv): ?>
              <?php
                $stock = (float)$inv['cantidad_stock'];
                $min   = (float)$inv['stock_minimo'];
                $diff  = (float)$inv['diferencia'];
                $isLow = (int)$inv['bajo_stock'] === 1;
                $ratio = $min > 0 ? min(100, round(($stock / ($min * 2)) * 100)) : 100;
                $meterTone = $isLow ? 'danger' : ($stock <= $min * 1.4 ? 'warning' : 'success');
              ?>
              <tr>
                <td>
                  <div class="cell-stack">
                    <span class="cell-stack__main"><?= e($inv['nombre']) ?></span>
                    <span class="cell-stack__sub">Unidad: <?= e($inv['unidad_medida']) ?></span>
                  </div>
                </td>
                <td class="num-cell"><strong><?= number_format($stock, 2) ?></strong></td>
                <td class="num-cell"><?= number_format($min, 2) ?></td>
                <td>
                  <div class="stock-meter">
                    <div class="stock-meter__fill stock-meter__fill--<?= $meterTone ?>" style="width: <?= $ratio ?>%;"></div>
                  </div>
                </td>
                <td class="num-cell">
                  <strong class="<?= $diff <= 0 ? 'text-danger-strong' : 'text-success-strong' ?>">
                    <?= ($diff > 0 ? '+' : '') . number_format($diff, 2) ?>
                  </strong>
                </td>
                <td>
                  <?php if ($isLow): ?>
                    <span class="badge badge--danger">Requiere Reabastecimiento</span>
                  <?php else: ?>
                    <span class="badge badge--success">Existencia Suficiente</span>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

<?php elseif ($tabReport === '5'): ?>
  <?php
    $history = getReportOrdersHistory(null, $repFrom, $repTo);
    $paidCount = 0;
    $paidSum = 0.0;
    $activeCount = 0;
    $cancelledCount = 0;
    foreach ($history as $h) {
        if ($h['estado'] === 'pagado') {
            $paidCount++;
            $paidSum += (float)$h['total'];
        } elseif ($h['estado'] === 'cancelado') {
            $cancelledCount++;
        } else {
            $activeCount++;
        }
    }

    renderReportSummary([
        ['label' => 'Total de Pedidos', 'value' => (string)count($history), 'sub' => $activeCount . ' en curso · ' . $cancelledCount . ' cancelados', 'tone' => 'info'],
        ['label' => 'Pedidos Pagados', 'value' => (string)$paidCount, 'sub' => 'Órdenes cerradas con cobro', 'tone' => 'success'],
        ['label' => 'Monto Cobrado', 'value' => '$' . number_format($paidSum, 2), 'sub' => 'Suma de pedidos pagados', 'tone' => 'accent'],
    ]);
  ?>
  <div class="card">
    <div class="card__header">
      <div>
        <h2 class="card__title">Reporte 5: Historial Completo de Pedidos</h2>
        <span class="card__subtitle">Registro cronológico de órdenes y acceso directo al detalle</span>
      </div>
    </div>
    <div class="card__body">
      <div class="table-responsive">
        <table class="data-table data-table--orders">
          <thead>
            <tr>
              <th>Folio</th>
              <th>Cliente y Fecha</th>
              <th>Modalidad</th>
              <th>Estado</th>
              <th class="num-cell">Total</th>
              <th class="num-cell">Acción</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($history)): ?>
              <tr><td colspan="6">No se encontraron pedidos en el rango seleccionado.</td></tr>
            <?php else: ?>
              <?php foreach ($history as $h): ?>
                <?php $isClosed = in_array($h['estado'], ['pagado', 'cancelado'], true); ?>
                <tr class="<?= $isClosed ? 'order-row--closed' : '' ?>">
                  <td><a href="../orders/orders.php?order_id=<?= (int)$h['id_pedido'] ?>" class="folio-pill">#<?= (int)$h['id_pedido'] ?></a></td>
                  <td>
                    <div class="cell-stack">
                      <span class="cell-stack__main"><?= e($h['usuario_nombre']) ?></span>
                      <span class="cell-stack__sub"><?= e(date('d/m/Y · H:i', strtotime($h['fecha_pedido']))) ?></span>
                    </div>
                  </td>
                  <td>
                    <?php if ($h['numero_mesa']): ?>
                      <span class="place-pill place-pill--table">Mesa <?= str_pad((string)(int)$h['numero_mesa'], 2, '0', STR_PAD_LEFT) ?></span>
                    <?php else: ?>
                      <span class="place-pill place-pill--takeout">Para Llevar</span>
                    <?php endif; ?>
                  </td>
                  <td><span class="badge <?= getStatusBadgeClass($h['estado']) ?>"><?= e($h['estado']) ?></span></td>
                  <td class="num-cell"><strong>$<?= number_format((float)$h['total'], 2) ?></strong></td>
                  <td class="num-cell"><a href="../orders/orders.php?order_id=<?= (int)$h['id_pedido'] ?>" class="btn btn--outline btn--sm">Detalle</a></td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
<?php endif; ?>

<?php renderFooter($reportScripts); ?>
