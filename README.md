# Food Manager

Sistema web de gestión para restaurantes y cafeterías desarrollado en **PHP** y **MySQL / MariaDB** como proyecto final de la materia *Arquitectura de la Información*.

Permite administrar el menú digital, mesas, recetas, inventario de ingredientes con descuento automático por pedido, control de estados de órdenes, dashboard ejecutivo y reportes administrativos con gráficas interactivas.

---

## Características principales

- **Autenticación y control de acceso por roles (`admin` y `cliente`)**:
  - Registro e inicio de sesión con contraseñas cifradas (`password_hash` / `password_verify`).
  - Redirección automática según rol desde `index.php`.
- **Menú digital y creación de pedidos (`views/menu/menu.php`)**:
  - Visualización de platillos disponibles con fotografía o marcador SVG de respaldo.
  - Validación transaccional de stock de ingredientes según la receta de cada platillo y descuento automático al crear el pedido.
- **Gestión de pedidos (`views/orders/orders.php`)**:
  - Flujo de estados controlado: `pendiente` → `preparando` → `entregado` → `pagado` (o `cancelado`, reponiendo inventario).
  - Los clientes consultan únicamente sus propios pedidos; el administrador gestiona todos.
- **Administración de mesas (`views/tables/tables.php`)**:
  - Alta, edición y control de estado (`disponible`, `ocupada`, `inactiva`) con sincronización automática según pedidos activos.
- **Platillos y recetas (`views/dishes/dishes.php`)**:
  - CRUD de platillos con carga de imagen (`JPG`, `PNG`, `WEBP` hasta 3 MB en `uploads/`).
  - Asociación de ingredientes y cantidades requeridas por platillo (`recetas`).
- **Inventario de ingredientes (`views/inventory/inventory.php`)**:
  - Control de stock actual, unidad de medida y alertas de stock mínimo.
- **Dashboard Ejecutivo con ApexCharts (`views/dashboard/dashboard.php`)**:
  - KPIs en tiempo real filtrables por fecha: *Ingresos Confirmados* (con variación vs. periodo anterior y ticket promedio), *Operación Activa*, *Alertas de Inventario*, *Ocupación y Servicio* y *Tasa de Cancelación*.
  - 6 gráficas interactivas vía CDN de **ApexCharts**: tendencia de ventas e ingresos, ventas por categoría, top 6 platillos (ingresos/unidades), demanda por hora, canal de venta (salón vs. para llevar) y cobertura de inventario.
- **5 Reportes Administrativos (`views/reports/reports.php`)**:
  1. **Ventas por periodo**: tarjetas de resumen y gráfica combinada (venta total, ticket promedio y pedidos pagados).
  2. **Platillos más vendidos**: tarjetas de resumen y gráfica de barras horizontales alternable entre unidades e importe.
  3. **Clientes y gasto acumulado**: listado de clientes frecuentes, última compra y gasto total.
  4. **Inventario y stock mínimo**: nivel visual de existencias y alertas de reabastecimiento.
  5. **Historial completo de pedidos**: registro cronológico con acceso al detalle.

---

## Estructura del proyecto

```text
ProyectoFinal/
├── AGENTS.md              # Guía de contexto y convenciones del repositorio
├── README.md              # Documentación principal del proyecto
├── index.php              # Punto de entrada y enrutamiento por rol
├── db/                    # Capa de acceso a datos modularizada (PDO)
│   ├── conexion.php       # Conexión PDO a MySQL / MariaDB (food_manager)
│   ├── ingredientes/      # Consultas y gestión de insumos y unidades
│   ├── mesas/             # Consultas, administración y ocupación de mesas
│   ├── pedidos/           # Consultas, creación transaccional y cambios de estado
│   ├── platillos/         # Consultas, catálogo y disponibilidad de platillos
│   ├── recetas/           # Consultas y asignación de ingredientes por platillo
│   ├── reportes/          # Filtros, reportes de ventas/operación y datos del dashboard
│   ├── seeder/            # Reinicio transaccional y carga de datos iniciales
│   └── usuarios/          # Consultas, registro y autenticación de sesiones
├── docs/                  # Esquema SQL, seeder y documentación de arquitectura/ER
├── helpers/               # Autenticación, utilidades HTML/imágenes y layout compartido
├── styles/                # Hoja de estilos global (style.css)
├── uploads/               # Imágenes de platillos y recursos cargados
└── views/                 # Controladores y vistas HTML por módulo
    ├── auth/              # Inicio de sesión, registro y cierre de sesión
    ├── dashboard/         # Resumen ejecutivo con KPIs y gráficas ApexCharts
    ├── dishes/            # Administración de platillos y recetas
    ├── inventory/         # Control de ingredientes y stock mínimo
    ├── menu/              # Menú digital y captura de pedidos
    ├── orders/            # Seguimiento y detalle de pedidos
    ├── reports/           # 5 vistas de reportes administrativos
    └── tables/            # Administración de mesas del salón
```

---

## Esquema de base de datos

El archivo [`docs/schema.sql`](docs/schema.sql) define la base de datos `food_manager` con 7 tablas principales (puedes consultar su representación visual en [`docs/diagrama_er.md`](docs/diagrama_er.md) y el flujo de negocio en [`docs/flujo_datos_arquitectura.md`](docs/flujo_datos_arquitectura.md)), mientras que [`docs/seeder.sql`](docs/seeder.sql) contiene los datos iniciales independientes (clientes, mesas, ingredientes, platillos con imágenes, recetas y pedidos históricos):

1. `usuarios` — Cuentas de `admin` y `cliente`.
2. `mesas` — Mesas del establecimiento y su disponibilidad.
3. `platillos` — Catálogo de productos del menú.
4. `ingredientes` — Insumos con stock actual y stock mínimo.
5. `recetas` — Relación muchos a muchos entre `platillos` e `ingredientes` con cantidad requerida.
6. `pedidos` — Cabecera de órdenes, usuario, mesa, estado y total.
7. `detalle_pedido` — Partidas de cada pedido con precio unitario y subtotal.

---

## Requisitos e instalación

### Requisitos
- PHP 8.0 o superior con extensión `pdo_mysql`.
- MySQL 5.7+ o MariaDB 10.4+.
- Servidor web local (XAMPP, WAMP, MAMP, Laragon o servidor embebido de PHP).

### Pasos para instalar, preparar y ejecutar el proyecto

#### 1. Colocar el proyecto y verificar requisitos
- Copia la carpeta del proyecto dentro de la raíz de tu servidor web (por ejemplo `C:\wamp64\www\ProyectoFinal` en WAMP o `C:\xampp\htdocs\ProyectoFinal` en XAMPP), o déjala en cualquier carpeta si usarás el servidor embebido de PHP.
- Asegúrate de tener encendidos los servicios de **Apache** (o Nginx) y **MySQL / MariaDB**.

#### 2. Importar la base de datos (estructura y administrador inicial)
La aplicación **no** crea la base de datos ni las tablas automáticamente.
1. Abre **phpMyAdmin** (o tu cliente MySQL favorito).
2. Importa o ejecuta el archivo [`docs/schema.sql`](docs/schema.sql).
   Esto creará la base de datos `food_manager`, sus 7 tablas y el usuario administrador inicial:
   - **Correo**: `admin@foodmanager.com`
   - **Contraseña**: `Admin123`

#### 3. Configurar la conexión a MySQL
Abre [`db/conexion.php`](db/conexion.php) y ajusta las credenciales según tu entorno:
- `$host`: `'127.0.0.1'` (o `'localhost'`)
- `$port`: `'3306'` (en MAMP suele ser `'8889'`)
- `$dbName`: `'food_manager'`
- `$user`: `'root'`
- `$pass`: en WAMP/XAMPP por defecto suele ser `''` (vacía); en MAMP suele ser `'root'`.

#### 4. Cargar los datos de prueba (Seeder)
Importa [`docs/seeder.sql`](docs/seeder.sql) dentro de la base de datos `food_manager` en phpMyAdmin (o desde consola).
*(También puedes recargarlo en cualquier momento desde el Dashboard del Administrador con el botón **Cargar Seeder** ubicado junto a **Cerrar Sesión**).*

#### 5. Ejecutar y ver el proyecto en el navegador
- **Con WAMP / XAMPP**: Abre tu navegador y entra a `http://localhost/ProyectoFinal` (ajustando el nombre de la carpeta si la renombraste).
- **Con el servidor embebido de PHP** (desde la carpeta del proyecto):
  ```bash
  php -S localhost:8000
  ```
  Luego abre `http://localhost:8000` en tu navegador.

---

## Cómo probar la aplicación (Cliente de prueba del Seeder)

Una vez cargado [`docs/seeder.sql`](docs/seeder.sql), puedes iniciar sesión inmediatamente como **cliente** usando cualquiera de estas cuentas (por ejemplo, la primera):

- **Correo**: `ana.lopez@ejemplo.com`
- **Contraseña**: `pass123`

Con este usuario podrás explorar el **Menú Digital**, realizar nuevos pedidos y revisar el historial en **Mis Pedidos** (ya incluye pedidos previos pagados y cancelados para probar la vista de detalle).

### Todos los clientes del Seeder
En total se cargan **5 clientes de prueba**, **6 mesas**, **32 ingredientes**, **15 platillos con imagen**, sus **recetas** y **45 pedidos históricos** (37 pagados y 8 cancelados) para poblar el Dashboard y los reportes. Todos comparten la contraseña **`pass123`**:

| Nombre | Correo electrónico | Contraseña | Pedidos en seeder |
| --- | --- | --- | --- |
| Ana López | `ana.lopez@ejemplo.com` | `pass123` | 10 |
| Carlos Méndez | `carlos.mendez@ejemplo.com` | `pass123` | 9 |
| Sofía Ramírez | `sofia.ramirez@ejemplo.com` | `pass123` | 9 |
| Javier Torres | `javier.torres@ejemplo.com` | `pass123` | 8 |
| Lucía Fernández | `lucia.fernandez@ejemplo.com` | `pass123` | 9 |
