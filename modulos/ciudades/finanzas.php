
<?php

require_once __DIR__ . "/../../includes/seguridad.php";
require_once __DIR__ . "/../../conexion.php";

verificar_sesion();

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

/* =========================================
   VALIDAR CIUDAD
========================================= */

$ciudad_id = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT);

if (!$ciudad_id || $ciudad_id <= 0) {
    die("Ciudad no válida.");
}

$stmt = $conexion->prepare("
    SELECT id, nombre
    FROM ciudades
    WHERE id = ?
    LIMIT 1
");

$stmt->bind_param("i", $ciudad_id);
$stmt->execute();

$ciudad = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$ciudad) {
    die("La ciudad no existe.");
}

/* =========================================
   RESUMEN FINANCIERO
========================================= */

$sql_resumen = "
    SELECT
        COALESCE((
            SELECT SUM(p.precio_venta)
            FROM pasajeros p
            INNER JOIN viajes v ON v.id = p.viaje_id
            WHERE v.ciudad_id = ?
              AND p.estado = 'inscrito'
        ), 0) AS total_ventas,

        COALESCE((
            SELECT SUM(pp.valor)
            FROM pagos_pasajeros pp
            INNER JOIN pasajeros p ON p.id = pp.pasajero_id
            INNER JOIN viajes v ON v.id = p.viaje_id
            WHERE v.ciudad_id = ?
              AND p.estado = 'inscrito'
        ), 0) AS total_recibido,

        COALESCE((
            SELECT SUM(g.valor_total)
            FROM gastos_viaje g
            INNER JOIN viajes v ON v.id = g.viaje_id
            WHERE v.ciudad_id = ?
        ), 0) AS total_gastos,

        COALESCE((
            SELECT SUM(pg.valor)
            FROM pagos_proveedores pg
            INNER JOIN gastos_viaje g ON g.id = pg.gasto_id
            INNER JOIN viajes v ON v.id = g.viaje_id
            WHERE v.ciudad_id = ?
        ), 0) AS total_pagado
";

$stmt = $conexion->prepare($sql_resumen);

$stmt->bind_param(
    "iiii",
    $ciudad_id,
    $ciudad_id,
    $ciudad_id,
    $ciudad_id
);

$stmt->execute();

$resumen = $stmt->get_result()->fetch_assoc();
$stmt->close();

/* =========================================
   CALCULAR VALORES
========================================= */

$total_ventas = (float)$resumen["total_ventas"];
$total_recibido = (float)$resumen["total_recibido"];
$total_gastos = (float)$resumen["total_gastos"];
$total_pagado = (float)$resumen["total_pagado"];

$por_cobrar = max(0, $total_ventas - $total_recibido);
$por_pagar = max(0, $total_gastos - $total_pagado);

$ganancia_proyectada = $total_ventas - $total_gastos;
$dinero_disponible = $total_recibido - $total_pagado;

/* =========================================
   MOVIMIENTOS POR CUENTA
========================================= */

$sql_cuentas = "
    SELECT
        c.id,
        c.nombre,
        COALESCE(SUM(m.ingresos), 0) AS ingresos,
        COALESCE(SUM(m.egresos), 0) AS egresos
    FROM cuentas c

    LEFT JOIN (
        SELECT
            pp.cuenta_id,
            SUM(pp.valor) AS ingresos,
            0 AS egresos
        FROM pagos_pasajeros pp
        INNER JOIN pasajeros p ON p.id = pp.pasajero_id
        INNER JOIN viajes v ON v.id = p.viaje_id
        WHERE v.ciudad_id = ?
          AND p.estado = 'inscrito'
        GROUP BY pp.cuenta_id

        UNION ALL

        SELECT
            pg.cuenta_id,
            0 AS ingresos,
            SUM(pg.valor) AS egresos
        FROM pagos_proveedores pg
        INNER JOIN gastos_viaje g ON g.id = pg.gasto_id
        INNER JOIN viajes v ON v.id = g.viaje_id
        WHERE v.ciudad_id = ?
        GROUP BY pg.cuenta_id
    ) m ON m.cuenta_id = c.id

    GROUP BY c.id, c.nombre
    ORDER BY c.nombre
";

$stmt = $conexion->prepare($sql_cuentas);
$stmt->bind_param("ii", $ciudad_id, $ciudad_id);
$stmt->execute();

$resultado_cuentas = $stmt->get_result();

$cuentas = [];

while ($fila = $resultado_cuentas->fetch_assoc()) {
    $fila["ingresos"] = (float)$fila["ingresos"];
    $fila["egresos"] = (float)$fila["egresos"];
    $fila["saldo"] = $fila["ingresos"] - $fila["egresos"];

    $cuentas[] = $fila;
}

$stmt->close();

/* =========================================
   GASTOS POR PROVEEDOR
========================================= */

$sql_proveedores = "
    SELECT
        g.proveedor_id,
        COALESCE(p.nombre, 'Sin proveedor asignado') AS proveedor,
        COUNT(g.id) AS cantidad_gastos,
        COALESCE(SUM(g.valor_total), 0) AS total_gastos,
        COALESCE(SUM(pg.total_pagado), 0) AS total_pagado

    FROM gastos_viaje g

    INNER JOIN viajes v ON v.id = g.viaje_id

    LEFT JOIN proveedores p ON p.id = g.proveedor_id

    LEFT JOIN (
        SELECT
            gasto_id,
            SUM(valor) AS total_pagado
        FROM pagos_proveedores
        GROUP BY gasto_id
    ) pg ON pg.gasto_id = g.id

    WHERE v.ciudad_id = ?

    GROUP BY g.proveedor_id, p.nombre

    ORDER BY total_gastos DESC
";

$stmt = $conexion->prepare($sql_proveedores);
$stmt->bind_param("i", $ciudad_id);
$stmt->execute();

$resultado_proveedores = $stmt->get_result();

$proveedores_financieros = [];

while ($fila = $resultado_proveedores->fetch_assoc()) {
    $fila["total_gastos"] = (float)$fila["total_gastos"];
    $fila["total_pagado"] = (float)$fila["total_pagado"];

    $fila["pendiente"] = max(
        0,
        $fila["total_gastos"] - $fila["total_pagado"]
    );

    $proveedores_financieros[] = $fila;
}

$stmt->close();

/* =========================================
   VIAJES DE LA CIUDAD
========================================= */

$sql_viajes = "
    SELECT
        v.id,
        v.destino,
        v.fecha_salida,
        v.estado,

        COALESCE(p.ventas, 0) AS ventas,
        COALESCE(p.recibido, 0) AS recibido,
        COALESCE(g.gastos, 0) AS gastos,
        COALESCE(g.pagado, 0) AS pagado

    FROM viajes v

    LEFT JOIN (
        SELECT
            p.viaje_id,

            SUM(
                CASE
                    WHEN p.estado = 'inscrito'
                    THEN p.precio_venta
                    ELSE 0
                END
            ) AS ventas,

            SUM(
                CASE
                    WHEN p.estado = 'inscrito'
                    THEN COALESCE(pp.total, 0)
                    ELSE 0
                END
            ) AS recibido

        FROM pasajeros p

        LEFT JOIN (
            SELECT pasajero_id, SUM(valor) AS total
            FROM pagos_pasajeros
            GROUP BY pasajero_id
        ) pp ON pp.pasajero_id = p.id

        GROUP BY p.viaje_id

    ) p ON p.viaje_id = v.id

    LEFT JOIN (
        SELECT
            g.viaje_id,
            SUM(g.valor_total) AS gastos,
            SUM(COALESCE(pg.total, 0)) AS pagado

        FROM gastos_viaje g

        LEFT JOIN (
            SELECT gasto_id, SUM(valor) AS total
            FROM pagos_proveedores
            GROUP BY gasto_id
        ) pg ON pg.gasto_id = g.id

        GROUP BY g.viaje_id

    ) g ON g.viaje_id = v.id

    WHERE v.ciudad_id = ?

    ORDER BY v.fecha_salida DESC
";

$stmt_viajes = $conexion->prepare($sql_viajes);
$stmt_viajes->bind_param("i", $ciudad_id);
$stmt_viajes->execute();

$resultado_viajes = $stmt_viajes->get_result();

/* =========================================
   FUNCIONES
========================================= */

function moneda($valor) {
    return "$" . number_format((float)$valor, 0, ",", ".");
}

function estadoViaje($estado) {
    $estados = [
        "planeado" => "Planeado",
        "abierto" => "Inscripciones abiertas",
        "en_curso" => "En curso",
        "finalizado" => "Finalizado",
        "cancelado" => "Cancelado"
    ];

    return $estados[$estado] ?? $estado;
}

?>

<!DOCTYPE html>
<html lang="es">

<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Finanzas por ciudad | Agencia Turismo</title>

<link rel="stylesheet" href="../../assets/css/estilos.css">

<style>

.contenido-ciudad {
    padding-bottom: 35px;
    min-width: 0;
}

.cabecera-ciudad {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    margin-bottom: 22px;
    flex-wrap: wrap;
}

.cabecera-ciudad h1 {
    font-size: 25px;
    margin-bottom: 7px;
}

.btn-volver {
    display: inline-block;
    background: #e2e8f0;
    color: #334155;
    text-decoration: none;
    padding: 11px 15px;
    border-radius: 7px;
    font-size: 12px;
    font-weight: 600;
}

.resumen-ciudad {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 15px;
    margin-bottom: 25px;
}

.tarjeta-financiera {
    background: white;
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    padding: 18px;
    min-width: 0;
}

.tarjeta-financiera span {
    display: block;
    font-size: 12px;
    color: #64748b;
    margin-bottom: 10px;
}

.tarjeta-financiera strong {
    font-size: 20px;
    color: #172554;
    overflow-wrap: anywhere;
}

.tarjeta-financiera.tarjeta-verde strong {
    color: #15803d;
}

.tarjeta-financiera.tarjeta-roja strong {
    color: #b91c1c;
}

.tarjeta-financiera.tarjeta-azul strong {
    color: #1d4ed8;
}

.tarjeta-financiera.tarjeta-morada strong {
    color: #7c3aed;
}

.bloque-ciudad {
    background: white;
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    padding: 20px;
    margin-bottom: 22px;
    min-width: 0;
}

.bloque-ciudad h3 {
    font-size: 16px;
    color: #172554;
    margin-bottom: 16px;
}

.tabla-scroll {
    width: 100%;
    overflow-x: auto;
}

.tabla-scroll table {
    width: 100%;
    min-width: 750px;
    border-collapse: collapse;
}

.tabla-scroll th,
.tabla-scroll td {
    padding: 13px 12px;
    text-align: left;
    border-bottom: 1px solid #e2e8f0;
    font-size: 12px;
}

.tabla-scroll th {
    background: #f8fafc;
    color: #64748b;
    font-size: 10px;
}

.cuenta-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 15px;
}

.tarjeta-cuenta {
    border: 1px solid #e2e8f0;
    border-radius: 9px;
    padding: 16px;
    min-width: 0;
}

.tarjeta-cuenta h4 {
    color: #172554;
    margin-bottom: 12px;
}

.tarjeta-cuenta p {
    font-size: 12px;
    color: #64748b;
    margin: 7px 0;
}

.tarjeta-cuenta strong {
    color: #172554;
}

.estado-tabla {
    display: inline-block;
    padding: 5px 8px;
    border-radius: 20px;
    font-size: 10px;
    background: #f1f5f9;
    color: #475569;
}

.estado-tabla.cancelado {
    background: #fee2e2;
    color: #b91c1c;
}

.estado-tabla.finalizado {
    background: #e2e8f0;
    color: #475569;
}

.estado-tabla.en_curso {
    background: #ffedd5;
    color: #c2410c;
}

.acciones-viaje a {
    display: inline-block;
    text-decoration: none;
    padding: 7px 10px;
    border-radius: 5px;
    font-size: 11px;
    font-weight: 600;
    background: #dbeafe;
    color: #1d4ed8;
}

.acciones-viaje a:hover {
    opacity: .8;
}

.sin-registros {
    padding: 25px;
    text-align: center;
    color: #64748b;
    font-size: 13px;
}

@media(max-width: 1000px) {
    .resumen-ciudad {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media(max-width: 650px) {
    .resumen-ciudad,
    .cuenta-grid {
        grid-template-columns: 1fr;
    }

    .cabecera-ciudad {
        align-items: flex-start;
        flex-direction: column;
    }
}

@media print {
    .sidebar,
    .topbar,
    .btn-volver,
    .acciones-viaje {
        display: none !important;
    }

    .contenido-ciudad {
        width: 100%;
    }
}

</style>
</head>

<body>

<div class="contenedor">

    <?php require_once __DIR__ . "/../../includes/sidebar.php"; ?>

    <main class="contenido contenido-ciudad">

        <header class="topbar">

            <h3>Control financiero por ciudad</h3>

            <div class="usuario-info">

                <div class="avatar">
                    <?= htmlspecialchars(
                        strtoupper(substr($_SESSION["nombre"] ?? "U", 0, 1))
                    ) ?>
                </div>

                <div>
                    <strong><?= htmlspecialchars($_SESSION["nombre"] ?? "") ?></strong>
                    <small><?= htmlspecialchars(ucfirst($_SESSION["rol"] ?? "")) ?></small>
                </div>

            </div>

        </header>

        <div class="cabecera-ciudad">

            <div>
                <h1>Finanzas de <?= htmlspecialchars($ciudad["nombre"]) ?></h1>
            </div>

            <a href="listar.php" class="btn-volver">
                ← Volver a ciudades
            </a>

        </div>

        <!-- RESUMEN FINANCIERO -->

        <section class="resumen-ciudad">

            <article class="tarjeta-financiera tarjeta-azul">
                <span>VENTAS A PASAJEROS</span>
                <strong><?= moneda($total_ventas) ?></strong>
            </article>

            <article class="tarjeta-financiera tarjeta-verde">
                <span>DINERO RECIBIDO</span>
                <strong><?= moneda($total_recibido) ?></strong>
            </article>

            <article class="tarjeta-financiera tarjeta-roja">
                <span>PENDIENTE POR COBRAR</span>
                <strong><?= moneda($por_cobrar) ?></strong>
            </article>

            <article class="tarjeta-financiera">
                <span>GASTOS TOTALES</span>
                <strong><?= moneda($total_gastos) ?></strong>
            </article>

            <article class="tarjeta-financiera tarjeta-verde">
                <span>PAGADO A PROVEEDORES</span>
                <strong><?= moneda($total_pagado) ?></strong>
            </article>

            <article class="tarjeta-financiera tarjeta-roja">
                <span>PENDIENTE A PROVEEDORES</span>
                <strong><?= moneda($por_pagar) ?></strong>
            </article>

            <article class="tarjeta-financiera tarjeta-morada">
                <span>GANANCIA PROYECTADA</span>
                <strong><?= moneda($ganancia_proyectada) ?></strong>
            </article>

            <article class="tarjeta-financiera tarjeta-azul">
                <span>DINERO DISPONIBLE</span>
                <strong><?= moneda($dinero_disponible) ?></strong>
            </article>

        </section>

        <!-- MOVIMIENTOS POR CUENTA -->

        <section class="bloque-ciudad">

            <h3>Movimientos por cuenta</h3>

            <?php if (count($cuentas) > 0): ?>

                <div class="cuenta-grid">

                    <?php foreach ($cuentas as $cuenta): ?>

                        <article class="tarjeta-cuenta">

                            <h4><?= htmlspecialchars($cuenta["nombre"]) ?></h4>

                            <p>
                                Ingresos:
                                <strong><?= moneda($cuenta["ingresos"]) ?></strong>
                            </p>

                            <p>
                                Pagos a proveedores:
                                <strong><?= moneda($cuenta["egresos"]) ?></strong>
                            </p>

                            <p>
                                Saldo neto:
                                <strong><?= moneda($cuenta["saldo"]) ?></strong>
                            </p>

                        </article>

                    <?php endforeach; ?>

                </div>

            <?php else: ?>

                <div class="sin-registros">
                    No hay cuentas registradas.
                </div>

            <?php endif; ?>

        </section>

        <!-- GASTOS POR PROVEEDOR -->

        <section class="bloque-ciudad">

            <h3>Gastos y pagos por proveedor</h3>

            <div class="tabla-scroll">

                <table>

                    <thead>
                        <tr>
                            <th>PROVEEDOR</th>
                            <th>CANTIDAD DE GASTOS</th>
                            <th>COSTO TOTAL</th>
                            <th>ABONADO</th>
                            <th>FALTA PAGAR</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if (count($proveedores_financieros) > 0): ?>

                        <?php foreach ($proveedores_financieros as $proveedor): ?>

                            <tr>

                                <td>
                                    <strong>
                                        <?= htmlspecialchars($proveedor["proveedor"]) ?>
                                    </strong>
                                </td>

                                <td>
                                    <?= (int)$proveedor["cantidad_gastos"] ?>
                                </td>

                                <td><?= moneda($proveedor["total_gastos"]) ?></td>

                                <td>
                                    <strong style="color:#15803d;">
                                        <?= moneda($proveedor["total_pagado"]) ?>
                                    </strong>
                                </td>

                                <td>
                                    <strong style="color:#b91c1c;">
                                        <?= moneda($proveedor["pendiente"]) ?>
                                    </strong>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="5">
                                <div class="sin-registros">
                                    Todavía no hay gastos registrados para esta ciudad.
                                </div>
                            </td>
                        </tr>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </section>

        <!-- VIAJES DE LA CIUDAD -->

        <section class="bloque-ciudad">

            <h3>Viajes de <?= htmlspecialchars($ciudad["nombre"]) ?></h3>

            <div class="tabla-scroll">

                <table>

                    <thead>
                        <tr>
                            <th>DESTINO</th>
                            <th>FECHA DE SALIDA</th>
                            <th>ESTADO</th>
                            <th>VENTAS</th>
                            <th>RECIBIDO</th>
                            <th>GASTOS</th>
                            <th>PAGADO</th>
                            <th>PENDIENTE PROVEEDORES</th>
                            <th>ACCIONES</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if ($resultado_viajes->num_rows > 0): ?>

                        <?php while ($viaje = $resultado_viajes->fetch_assoc()): ?>

                            <?php
                                $pendiente_proveedor = max(
                                    0,
                                    (float)$viaje["gastos"] - (float)$viaje["pagado"]
                                );

                                $clase_estado = $viaje["estado"] ?? "";
                            ?>

                            <tr>

                                <td>
                                    <strong>
                                        <?= htmlspecialchars($viaje["destino"]) ?>
                                    </strong>
                                </td>

                                <td>
                                    <?= !empty($viaje["fecha_salida"])
                                        ? date("d/m/Y", strtotime($viaje["fecha_salida"]))
                                        : "-" ?>
                                </td>

                                <td>
                                    <span class="estado-tabla <?= htmlspecialchars($clase_estado) ?>">
                                        <?= htmlspecialchars(estadoViaje($clase_estado)) ?>
                                    </span>
                                </td>

                                <td><?= moneda($viaje["ventas"]) ?></td>
                                <td><?= moneda($viaje["recibido"]) ?></td>
                                <td><?= moneda($viaje["gastos"]) ?></td>
                                <td><?= moneda($viaje["pagado"]) ?></td>
                                <td><?= moneda($pendiente_proveedor) ?></td>

                                <td>
                                    <div class="acciones-viaje">
                                        <a href="../viajes/finanzas.php?viaje_id=<?= (int)$viaje["id"] ?>">
                                            Ver finanzas
                                        </a>
                                    </div>
                                </td>

                            </tr>

                        <?php endwhile; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="9">
                                <div class="sin-registros">
                                    Esta ciudad todavía no tiene viajes asociados.
                                </div>
                            </td>
                        </tr>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </section>

    </main>

</div>

</body>
</html>

<?php
$stmt_viajes->close();
$conexion->close();
?>
