<?php
require_once __DIR__ . '/../../helpers/auth.php';
require_once __DIR__ . '/../../helpers/funciones.php';
require_once __DIR__ . '/../../helpers/layout.php';
require_once __DIR__ . '/../../db/reportes/dashboard.php';
require_once __DIR__ . '/../../db/pedidos/consultas.php';
require_once __DIR__ . '/../../db/seeder/ejecutar.php';

requireAdmin();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'run_seeder') {
    try {
        $currentUser = getCurrentUser();
        resetDatabaseAndRunSeeder((int)$currentUser['id_usuario']);
        setFlash('success', 'Base de datos vaciada y seeder inicial cargado correctamente.');
    } catch (Exception $e) {
        setFlash('danger', 'Error al ejecutar el seeder: ' . $e->getMessage());
    }
    header('Location: dashboard.php');
    exit;
}

$dateFrom = $_GET['from'] ?? null;
$dateTo   = $_GET['to'] ?? null;
$dashboardData = getDashboardData($dateFrom, $dateTo);
$kpis = $dashboardData['kpis'];
$chartData = $dashboardData['charts'];
$recentOrders = getAllOrders(null, null, null, 5);

$variation = $kpis['variacion_ventas'];
$variationClass = 'kpi-card__pill--neutral';
$variationText = '';
if ($variation !== null) {
    if ($variation > 0) {
        $variationClass = 'kpi-card__pill--up';
        $variationText = '+' . number_format($variation, 1) . '% vs. periodo anterior';
    } elseif ($variation < 0) {
        $variationClass = 'kpi-card__pill--down';
        $variationText = number_format($variation, 1) . '% vs. periodo anterior';
    } else {
        $variationText = '0.0% vs. periodo anterior';
    }
}

$invAlertsCount = (int)$kpis['insumos_bajo_stock'];
$invCardVariant = $invAlertsCount > 0 ? 'kpi-card--danger' : 'kpi-card--success';
$criticalInv    = $kpis['insumo_critico'];

$cancelRate        = (float)$kpis['tasa_cancelacion'];
$cancelCardVariant = $cancelRate > 0 ? 'kpi-card--warning' : 'kpi-card--neutral';

renderHeader('Dashboard de Administración', 'dashboard');
?>

<div class="page-toolbar">
  <div class="page-toolbar__intro">
    <h2 class="page-toolbar__title">Resumen Ejecutivo</h2>
    <p class="page-toolbar__subtitle">Monitoreo de ventas, demanda y operación en tiempo real.</p>
  </div>

  <form method="GET" action="dashboard.php" class="page-toolbar__filters">
    <div class="inline-field">
      <label class="inline-field__label" for="from">Desde</label>
      <input type="date" id="from" name="from" value="<?= e($dateFrom) ?>" class="form-control form-control--sm">
    </div>
    <div class="inline-field">
      <label class="inline-field__label" for="to">Hasta</label>
      <input type="date" id="to" name="to" value="<?= e($dateTo) ?>" class="form-control form-control--sm">
    </div>
    <button type="submit" class="btn btn--primary btn--sm">
      <?= renderIcon('filter') ?>
      <span>Filtrar</span>
    </button>
    <?php if ($dateFrom || $dateTo): ?>
      <a href="dashboard.php" class="btn btn--outline btn--sm">Limpiar</a>
    <?php endif; ?>
  </form>
</div>

<section class="kpi-bento">
  <div class="kpi-card kpi-card--hero">
    <div class="kpi-card__top">
      <span class="kpi-card__eyebrow">Ingresos Confirmados</span>
      <span class="kpi-card__icon kpi-card__icon--hero"><?= renderIcon('money') ?></span>
    </div>
    <div class="kpi-card__value kpi-card__value--hero">$<?= number_format($kpis['total_ventas'], 2) ?></div>
    <div class="kpi-card__meta">
      <span class="kpi-card__pill"><?= (int)$kpis['pedidos_totales'] ?> pedidos pagados</span>
      <?php if ($variationText !== ''): ?>
        <span class="kpi-card__pill <?= e($variationClass) ?>"><?= e($variationText) ?></span>
      <?php endif; ?>
      <span class="kpi-card__subtext">Ticket prom. $<?= number_format($kpis['ticket_promedio'], 2) ?></span>
    </div>
  </div>

  <div class="kpi-bento__secondary">
    <div class="kpi-card kpi-card--metric kpi-card--accent">
      <div class="kpi-card__header">
        <span class="kpi-card__label">Operación Activa</span>
        <div class="kpi-card__icon"><?= renderIcon('clock') ?></div>
      </div>
      <div class="kpi-card__content">
        <span class="kpi-card__value"><?= (int)$kpis['pedidos_activos'] ?> en curso</span>
        <span class="kpi-card__subtext">
          $<?= number_format($kpis['monto_por_cobrar'], 2) ?> por cobrar &middot;
          <?= (int)$kpis['pendientes'] ?> pend. / <?= (int)$kpis['preparando'] ?> prep. / <?= (int)$kpis['entregados'] ?> entr.
        </span>
      </div>
    </div>

    <div class="kpi-card kpi-card--metric <?= e($invCardVariant) ?>">
      <div class="kpi-card__header">
        <span class="kpi-card__label">Alertas de Inventario</span>
        <div class="kpi-card__icon"><?= renderIcon('alert') ?></div>
      </div>
      <div class="kpi-card__content">
        <span class="kpi-card__value"><?= $invAlertsCount ?> / <?= (int)$kpis['total_insumos'] ?> insumos</span>
        <span class="kpi-card__subtext">
          <?php if ($invAlertsCount > 0 && $criticalInv): ?>
            Crítico: <?= e($criticalInv['nombre']) ?> (<?= number_format($criticalInv['cantidad_stock'], 2) ?> <?= e($criticalInv['unidad_medida']) ?>)
          <?php else: ?>
            Todo el stock sobre el mínimo
          <?php endif; ?>
        </span>
      </div>
    </div>

    <div class="kpi-card kpi-card--metric kpi-card--info">
      <div class="kpi-card__header">
        <span class="kpi-card__label">Ocupación y Servicio</span>
        <div class="kpi-card__icon"><?= renderIcon('tables') ?></div>
      </div>
      <div class="kpi-card__content">
        <span class="kpi-card__value">
          <?= (int)$kpis['mesas_ocupadas'] ?> / <?= (int)$kpis['mesas_activas'] ?> mesas (<?= number_format($kpis['ocupacion_pct'], 0) ?>%)
        </span>
        <span class="kpi-card__subtext">Tiempo prom. de cierre: <?= number_format($kpis['tiempo_promedio_min'], 1) ?> min</span>
      </div>
    </div>

    <div class="kpi-card kpi-card--metric <?= e($cancelCardVariant) ?>">
      <div class="kpi-card__header">
        <span class="kpi-card__label">Tasa de Cancelación</span>
        <div class="kpi-card__icon"><?= renderIcon('close') ?></div>
      </div>
      <div class="kpi-card__content">
        <span class="kpi-card__value"><?= number_format($cancelRate, 1) ?>%</span>
        <span class="kpi-card__subtext">
          <?= (int)$kpis['pedidos_cancelados'] ?> cancelados ($<?= number_format($kpis['venta_perdida'], 2) ?> no concretados)
        </span>
      </div>
    </div>
  </div>
</section>

<section class="dashboard-charts" aria-label="Análisis visual del restaurante">
  <div class="dashboard-charts__row dashboard-charts__row--wide">
    <div class="card chart-card">
      <div class="card__header">
        <div>
          <h2 class="card__title">Tendencia de Ventas e Ingresos</h2>
          <span class="card__subtitle">Ingresos confirmados ($) y cantidad de pedidos por día</span>
        </div>
      </div>
      <div class="card__body">
        <div id="chartSalesTrend" class="chart-card__canvas"></div>
      </div>
    </div>

    <div class="card chart-card">
      <div class="card__header">
        <div>
          <h2 class="card__title">Ventas por Categoría</h2>
          <span class="card__subtitle">Distribución de ingresos en pedidos pagados</span>
        </div>
      </div>
      <div class="card__body">
        <div id="chartCategories" class="chart-card__canvas"></div>
      </div>
    </div>
  </div>

  <div class="dashboard-charts__row dashboard-charts__row--equal">
    <div class="card chart-card">
      <div class="card__header">
        <div>
          <h2 class="card__title">Top 6 Platillos</h2>
          <span class="card__subtitle">Comparativa por facturación o volumen vendido</span>
        </div>
        <div class="chart-toggle" role="group" aria-label="Modo de visualización Top Platillos">
          <button type="button" class="chart-toggle__btn chart-toggle__btn--active" data-dishes-mode="revenue">Ingresos ($)</button>
          <button type="button" class="chart-toggle__btn" data-dishes-mode="units">Unidades</button>
        </div>
      </div>
      <div class="card__body">
        <div id="chartTopDishes" class="chart-card__canvas"></div>
      </div>
    </div>

    <div class="card chart-card">
      <div class="card__header">
        <div>
          <h2 class="card__title">Demanda por Hora del Día</h2>
          <span class="card__subtitle">Pedidos activos y completados por horario de registro</span>
        </div>
      </div>
      <div class="card__body">
        <div id="chartHourlyDemand" class="chart-card__canvas"></div>
      </div>
    </div>
  </div>

  <div class="dashboard-charts__row dashboard-charts__row--equal">
    <div class="card chart-card">
      <div class="card__header">
        <div>
          <h2 class="card__title">Salón vs. Para Llevar</h2>
          <span class="card__subtitle">Participación por canal y estado general de pedidos</span>
        </div>
      </div>
      <div class="card__body">
        <div id="chartChannelMix" class="chart-card__canvas"></div>
        <div class="chart-meta-pills">
          <span class="chart-meta-pill chart-meta-pill--success">Pagados: <?= (int)$chartData['order_status']['pagado'] ?></span>
          <span class="chart-meta-pill chart-meta-pill--warning">Activos: <?= (int)$chartData['order_status']['activos'] ?></span>
          <span class="chart-meta-pill chart-meta-pill--danger">Cancelados: <?= (int)$chartData['order_status']['cancelado'] ?></span>
        </div>
      </div>
    </div>

    <div class="card chart-card">
      <div class="card__header">
        <div>
          <h2 class="card__title">Cobertura de Inventario (Top 6 Críticos)</h2>
          <span class="card__subtitle">Existencia actual frente al stock mínimo requerido (100%)</span>
        </div>
      </div>
      <div class="card__body">
        <div id="chartInventoryCoverage" class="chart-card__canvas"></div>
      </div>
    </div>
  </div>
</section>

<div class="dashboard-split">
  <div class="card dashboard-split__main">
    <div class="card__header">
      <div>
        <h2 class="card__title">Últimos Pedidos Registrados</h2>
        <span class="card__subtitle">Actividad reciente de salón y para llevar</span>
      </div>
      <a href="../orders/orders.php" class="btn btn--outline btn--sm">
        <span>Ver Todos</span>
        <?= renderIcon('arrow') ?>
      </a>
    </div>
    <div class="card__body">
      <?php if (empty($recentOrders)): ?>
        <div class="empty-state">
          <div class="empty-state__icon"><?= renderIcon('orders') ?></div>
          <h3 class="empty-state__title">Aún no hay pedidos</h3>
          <p class="empty-state__desc">Los pedidos registrados aparecerán en esta tabla.</p>
        </div>
      <?php else: ?>
        <div class="table-responsive">
          <table class="data-table">
            <thead>
              <tr>
                <th># Pedido</th>
                <th>Cliente</th>
                <th>Mesa</th>
                <th>Fecha</th>
                <th>Estado</th>
                <th>Total</th>
                <th>Acción</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($recentOrders as $ro): ?>
                <tr>
                  <td class="num-cell"><strong>#<?= (int)$ro['id_pedido'] ?></strong></td>
                  <td><?= e($ro['usuario_nombre']) ?></td>
                  <td><?= $ro['numero_mesa'] ? 'Mesa ' . (int)$ro['numero_mesa'] : 'Para Llevar' ?></td>
                  <td class="num-cell"><?= e($ro['fecha_pedido']) ?></td>
                  <td><span class="badge <?= getStatusBadgeClass($ro['estado']) ?>"><?= e($ro['estado']) ?></span></td>
                  <td class="num-cell"><strong>$<?= number_format((float)$ro['total'], 2) ?></strong></td>
                  <td><a href="../orders/orders.php?order_id=<?= (int)$ro['id_pedido'] ?>" class="btn btn--outline btn--sm">Detalle</a></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <aside class="card dashboard-split__aside">
    <div class="card__header">
      <div>
        <h2 class="card__title">Centro de Control</h2>
        <span class="card__subtitle">Accesos operativos frecuentes</span>
      </div>
    </div>
    <div class="card__body">
      <div class="quick-actions">
        <a href="../menu/menu.php" class="quick-action-item quick-action-item--primary">
          <span class="quick-action-item__icon"><?= renderIcon('menu') ?></span>
          <div class="quick-action-item__text">
            <strong>Nueva Comanda</strong>
            <span>Abrir menú digital y tomar pedido</span>
          </div>
          <?= renderIcon('arrow', 'ui-icon quick-action-item__arrow') ?>
        </a>

        <a href="../tables/tables.php" class="quick-action-item">
          <span class="quick-action-item__icon"><?= renderIcon('tables') ?></span>
          <div class="quick-action-item__text">
            <strong>Estado de Mesas</strong>
            <span>Consultar ocupación del salón</span>
          </div>
          <?= renderIcon('arrow', 'ui-icon quick-action-item__arrow') ?>
        </a>

        <a href="../inventory/inventory.php" class="quick-action-item">
          <span class="quick-action-item__icon"><?= renderIcon('inventory') ?></span>
          <div class="quick-action-item__text">
            <strong>Almacén e Insumos</strong>
            <span>Revisar existencias y alertas</span>
          </div>
          <?= renderIcon('arrow', 'ui-icon quick-action-item__arrow') ?>
        </a>

        <a href="../reports/reports.php" class="quick-action-item">
          <span class="quick-action-item__icon"><?= renderIcon('reports') ?></span>
          <div class="quick-action-item__text">
            <strong>Reportes Gerenciales</strong>
            <span>Exportar y analizar 5 vistas</span>
          </div>
          <?= renderIcon('arrow', 'ui-icon quick-action-item__arrow') ?>
        </a>
      </div>
    </div>
  </aside>
</div>

<?php
$chartJson = json_encode(
    $chartData,
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE
);

ob_start();
?>
<script src="https://cdn.jsdelivr.net/npm/apexcharts"></script>
<script>
  document.addEventListener('DOMContentLoaded', () => {
    const dashboardData = <?= $chartJson ?>;
    const chartSelectors = [
      '#chartSalesTrend',
      '#chartCategories',
      '#chartTopDishes',
      '#chartHourlyDemand',
      '#chartChannelMix',
      '#chartInventoryCoverage',
    ];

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

    const renderEmptyChart = (selector, message) => {
      const el = document.querySelector(selector);
      if (!el) return;
      el.innerHTML = '';
      const box = document.createElement('div');
      box.className = 'chart-empty';
      box.textContent = message;
      el.appendChild(box);
    };

    if (typeof ApexCharts === 'undefined') {
      chartSelectors.forEach((selector) => {
        renderEmptyChart(selector, 'No se pudo cargar la librería de gráficas (ApexCharts CDN).');
      });
      return;
    }

    const baseChartFont = "'Segoe UI', system-ui, -apple-system, sans-serif";
    const mutedColor = '#64748B';
    const borderColor = '#E2E8F0';

    // 1. Tendencia de Ventas e Ingresos
    const trend = dashboardData.sales_trend || {};
    if (!trend.labels || trend.labels.length === 0) {
      renderEmptyChart('#chartSalesTrend', 'Sin ventas pagadas en el rango seleccionado.');
    } else {
      new ApexCharts(document.querySelector('#chartSalesTrend'), {
        chart: {
          type: 'line',
          height: 300,
          fontFamily: baseChartFont,
          toolbar: { show: false },
          zoom: { enabled: false },
        },
        series: [
          { name: 'Ingresos ($)', type: 'column', data: trend.revenue },
          { name: 'Pedidos', type: 'line', data: trend.orders },
        ],
        colors: ['#F97316', '#0284C7'],
        stroke: { width: [0, 3], curve: 'smooth' },
        plotOptions: { bar: { borderRadius: 6, columnWidth: '52%' } },
        dataLabels: { enabled: false },
        labels: trend.labels,
        xaxis: {
          labels: { style: { colors: mutedColor, fontSize: '12px' } },
          axisBorder: { color: borderColor },
        },
        yaxis: [
          {
            title: { text: 'Ingresos ($)', style: { color: mutedColor, fontWeight: 600 } },
            labels: {
              style: { colors: mutedColor },
              formatter: (val) => '$' + Math.round(val).toLocaleString('es-MX'),
            },
          },
          {
            opposite: true,
            title: { text: 'Pedidos', style: { color: mutedColor, fontWeight: 600 } },
            labels: {
              style: { colors: mutedColor },
              formatter: (val) => Math.round(val),
            },
          },
        ],
        grid: { borderColor, strokeDashArray: 4 },
        legend: { position: 'top', horizontalAlign: 'right' },
        tooltip: {
          shared: true,
          intersect: false,
          y: [
            { formatter: (val) => formatCurrency(val) },
            { formatter: (val) => Math.round(val || 0) + ' pedidos' },
          ],
        },
      }).render();
    }

    // 2. Ventas por Categoría (Dona)
    const categories = dashboardData.sales_by_category || {};
    if (!categories.labels || categories.labels.length === 0) {
      renderEmptyChart('#chartCategories', 'Sin ventas por categoría en el periodo.');
    } else {
      new ApexCharts(document.querySelector('#chartCategories'), {
        chart: {
          type: 'donut',
          height: 300,
          fontFamily: baseChartFont,
        },
        series: categories.revenue,
        labels: categories.labels,
        colors: ['#F97316', '#0F172A', '#0284C7', '#10B981', '#F59E0B', '#64748B'],
        legend: { position: 'bottom', fontSize: '12px' },
        dataLabels: {
          enabled: true,
          formatter: (val) => val.toFixed(0) + '%',
        },
        plotOptions: {
          pie: {
            donut: {
              size: '66%',
              labels: {
                show: true,
                total: {
                  show: true,
                  label: 'Total',
                  color: mutedColor,
                  formatter: (w) => {
                    const sum = w.globals.seriesTotals.reduce((a, b) => a + b, 0);
                    return formatCurrency(sum);
                  },
                },
              },
            },
          },
        },
        tooltip: {
          y: {
            formatter: (val, opts) => {
              const idx = opts.seriesIndex;
              const units = categories.units[idx] || 0;
              return `${formatCurrency(val)} (${units} uds.)`;
            },
          },
        },
      }).render();
    }

    // 3. Top 6 Platillos (con selector Ingresos / Unidades)
    const topDishes = dashboardData.top_dishes || {};
    const dishesContainer = document.querySelector('#chartTopDishes');
    const toggleButtons = document.querySelectorAll('[data-dishes-mode]');

    const getDishesSeriesConfig = (mode) => {
      const dataset = mode === 'units' ? (topDishes.by_units || {}) : (topDishes.by_revenue || {});
      const isUnits = mode === 'units';
      return {
        dataset,
        isUnits,
        seriesData: isUnits ? (dataset.units || []) : (dataset.revenue || []),
        seriesName: isUnits ? 'Unidades' : 'Ingresos ($)',
        barColor: isUnits ? '#0284C7' : '#F97316',
      };
    };

    const initialDishes = getDishesSeriesConfig('revenue');
    if (!initialDishes.dataset.labels || initialDishes.dataset.labels.length === 0) {
      renderEmptyChart('#chartTopDishes', 'Sin platillos vendidos en el rango seleccionado.');
      toggleButtons.forEach((btn) => { btn.disabled = true; });
    } else {
      let currentMode = 'revenue';
      const topDishesChart = new ApexCharts(dishesContainer, {
        chart: {
          type: 'bar',
          height: 300,
          fontFamily: baseChartFont,
          toolbar: { show: false },
        },
        series: [{ name: initialDishes.seriesName, data: initialDishes.seriesData }],
        colors: [initialDishes.barColor],
        plotOptions: {
          bar: { horizontal: true, borderRadius: 5, barHeight: '62%' },
        },
        dataLabels: {
          enabled: true,
          style: { fontSize: '11px', colors: ['#FFFFFF'] },
          formatter: (val) => currentMode === 'units'
            ? `${Math.round(val)} uds.`
            : '$' + Math.round(val).toLocaleString('es-MX'),
        },
        xaxis: {
          categories: initialDishes.dataset.labels,
          labels: {
            style: { colors: mutedColor },
            formatter: (val) => currentMode === 'units'
              ? Math.round(val)
              : '$' + Math.round(val).toLocaleString('es-MX'),
          },
        },
        yaxis: {
          labels: { style: { colors: '#1E293B', fontSize: '12px' }, maxWidth: 165 },
        },
        grid: { borderColor, strokeDashArray: 4 },
        tooltip: {
          custom: ({ dataPointIndex }) => {
            const activeSet = getDishesSeriesConfig(currentMode).dataset;
            const dishName = escapeHtml(activeSet.labels[dataPointIndex] || '');
            const rev = formatCurrency(activeSet.revenue[dataPointIndex] || 0);
            const uds = activeSet.units[dataPointIndex] || 0;
            return `<div style="padding:8px 10px;font-size:12px;">
              <strong>${dishName}</strong><br>
              Ingresos: <b>${rev}</b><br>
              Unidades: <b>${uds} uds.</b>
            </div>`;
          },
        },
      });
      topDishesChart.render();

      toggleButtons.forEach((btn) => {
        btn.addEventListener('click', () => {
          const nextMode = btn.getAttribute('data-dishes-mode');
          if (!nextMode || nextMode === currentMode) return;
          currentMode = nextMode;

          toggleButtons.forEach((b) => b.classList.toggle('chart-toggle__btn--active', b === btn));
          const cfg = getDishesSeriesConfig(currentMode);
          topDishesChart.updateOptions({
            colors: [cfg.barColor],
            xaxis: { categories: cfg.dataset.labels || [] },
            series: [{ name: cfg.seriesName, data: cfg.seriesData }],
          });
        });
      });
    }

    // 4. Demanda por Hora del Día
    const hourly = dashboardData.hourly_demand || {};
    if (!hourly.labels || hourly.labels.length === 0) {
      renderEmptyChart('#chartHourlyDemand', 'Sin pedidos registrados en el periodo.');
    } else {
      new ApexCharts(document.querySelector('#chartHourlyDemand'), {
        chart: {
          type: 'bar',
          height: 300,
          fontFamily: baseChartFont,
          toolbar: { show: false },
        },
        series: [{ name: 'Pedidos', data: hourly.orders }],
        colors: ['#0F172A'],
        plotOptions: {
          bar: { borderRadius: 5, columnWidth: '56%' },
        },
        dataLabels: { enabled: false },
        xaxis: {
          categories: hourly.labels,
          labels: { style: { colors: mutedColor, fontSize: '12px' } },
        },
        yaxis: {
          title: { text: 'Pedidos', style: { color: mutedColor, fontWeight: 600 } },
          labels: {
            style: { colors: mutedColor },
            formatter: (val) => Math.round(val),
          },
        },
        grid: { borderColor, strokeDashArray: 4 },
        tooltip: {
          y: {
            formatter: (val, opts) => {
              const rev = formatCurrency((hourly.revenue || [])[opts.dataPointIndex] || 0);
              return `${Math.round(val)} pedidos · ${rev} cobrados`;
            },
          },
        },
      }).render();
    }

    // 5. Salón vs. Para Llevar (Dona)
    const channel = dashboardData.channel_mix || {};
    if (!channel.labels || channel.labels.length === 0) {
      renderEmptyChart('#chartChannelMix', 'Sin ventas pagadas para desglosar por canal.');
    } else {
      new ApexCharts(document.querySelector('#chartChannelMix'), {
        chart: {
          type: 'donut',
          height: 255,
          fontFamily: baseChartFont,
        },
        series: channel.revenue,
        labels: channel.labels,
        colors: ['#0284C7', '#F97316'],
        legend: { position: 'bottom', fontSize: '12px' },
        dataLabels: {
          enabled: true,
          formatter: (val) => val.toFixed(0) + '%',
        },
        plotOptions: {
          pie: {
            donut: {
              size: '65%',
              labels: {
                show: true,
                total: {
                  show: true,
                  label: 'Canales',
                  color: mutedColor,
                  formatter: () => {
                    const totalOrders = (channel.orders || []).reduce((a, b) => a + b, 0);
                    return `${totalOrders} ped.`;
                  },
                },
              },
            },
          },
        },
        tooltip: {
          y: {
            formatter: (val, opts) => {
              const ord = (channel.orders || [])[opts.seriesIndex] || 0;
              return `${formatCurrency(val)} (${ord} pedidos)`;
            },
          },
        },
      }).render();
    }

    // 6. Cobertura de Inventario (Top 6 Críticos)
    const invItems = dashboardData.inventory_coverage || [];
    if (invItems.length === 0) {
      renderEmptyChart('#chartInventoryCoverage', 'No hay ingredientes registrados en el almacén.');
    } else {
      const invLabels = invItems.map((item) => item.nombre);
      const invValues = invItems.map((item) => item.cobertura_pct);
      const invColors = invItems.map((item) => {
        if (item.cobertura_pct <= 100) return '#EF4444';
        if (item.cobertura_pct <= 150) return '#F59E0B';
        return '#10B981';
      });

      new ApexCharts(document.querySelector('#chartInventoryCoverage'), {
        chart: {
          type: 'bar',
          height: 300,
          fontFamily: baseChartFont,
          toolbar: { show: false },
        },
        series: [{ name: 'Cobertura (%)', data: invValues }],
        colors: invColors,
        plotOptions: {
          bar: {
            horizontal: true,
            distributed: true,
            borderRadius: 5,
            barHeight: '60%',
          },
        },
        legend: { show: false },
        dataLabels: {
          enabled: true,
          formatter: (val) => Number(val).toFixed(0) + '%',
          style: { fontSize: '11px', colors: ['#FFFFFF'] },
        },
        xaxis: {
          categories: invLabels,
          labels: {
            style: { colors: mutedColor },
            formatter: (val) => Math.round(val) + '%',
          },
        },
        yaxis: {
          labels: { style: { colors: '#1E293B', fontSize: '12px' }, maxWidth: 165 },
        },
        annotations: {
          xaxis: [
            {
              x: 100,
              borderColor: '#EF4444',
              strokeDashArray: 4,
              label: {
                text: 'Mínimo (100%)',
                borderColor: '#EF4444',
                style: { color: '#FFFFFF', background: '#EF4444', fontSize: '10px' },
              },
            },
          ],
        },
        grid: { borderColor, strokeDashArray: 4 },
        tooltip: {
          custom: ({ dataPointIndex }) => {
            const item = invItems[dataPointIndex];
            if (!item) return '';
            const name = escapeHtml(item.nombre);
            const unit = escapeHtml(item.unidad_medida);
            return `<div style="padding:8px 10px;font-size:12px;">
              <strong>${name}</strong><br>
              Stock actual: <b>${Number(item.cantidad_stock).toFixed(2)} ${unit}</b><br>
              Stock mínimo: <b>${Number(item.stock_minimo).toFixed(2)} ${unit}</b><br>
              Cobertura: <b>${Number(item.cobertura_pct).toFixed(1)}%</b>
            </div>`;
          },
        },
      }).render();
    }
  });
</script>
<?php
$dashboardScripts = ob_get_clean();
renderFooter($dashboardScripts);
?>
