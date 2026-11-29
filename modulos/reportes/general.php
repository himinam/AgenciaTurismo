
<?php
require_once "../../includes/seguridad.php";
require_once "../../conexion.php";

verificar_sesion();

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

/* =========================================
   CONSULTAR TODOS LOS VIAJES Y SUS VALORES
========================================= */

$sql = "
    SELECT
        v.id,
        v.destino,
        v.modalidad,
        v.fecha_salida,
        v.fecha_regreso,
        v.estado,

        (
            SELECT COUNT(*)
            FROM pasajeros p
            WHERE p.viaje_id = v.id
              AND p.estado = 'inscrito'
        ) AS cantidad_pasajeros,

        (
            SELECT COALESCE(SUM(p.precio_venta), 0)
            FROM pasajeros p
            WHERE p.viaje_id = v.id
              AND p.estado = 'inscrito'
        ) AS total_ventas,

        (
            SELECT COALESCE(SUM(pp.valor), 0)
            FROM pagos_pasajeros pp
            INNER JOIN pasajeros p ON p.id = pp.pasajero_id
            WHERE p.viaje_id = v.id
              AND p.estado = 'inscrito'
        ) AS total_recibido,

        (
            SELECT COALESCE(SUM(g.valor_total), 0)
            FROM gastos_viaje g
            WHERE g.viaje_id = v.id
        ) AS total_gastos,

        (
            SELECT COALESCE(SUM(pg.valor), 0)
            FROM pagos_proveedores pg
            INNER JOIN gastos_viaje g ON g.id = pg.gasto_id
            WHERE g.viaje_id = v.id
        ) AS total_pagado

    FROM viajes v
    ORDER BY v.fecha_salida DESC, v.id DESC
";

$resultado = $conexion->query($sql);

/* =========================================
   TOTALES GENERALES
========================================= */

$cantidad_viajes = 0;
$total_pasajeros = 0;
$total_ventas = 0;
$total_recibido = 0;
$total_gastos = 0;
$total_pagado = 0;

$viajes = [];

while ($fila = $resultado->fetch_assoc()) {

    $fila["cantidad_pasajeros"] = (int)$fila["cantidad_pasajeros"];
    $fila["total_ventas"] = (float)$fila["total_ventas"];
    $fila["total_recibido"] = (float)$fila["total_recibido"];
    $fila["total_gastos"] = (float)$fila["total_gastos"];
    $fila["total_pagado"] = (float)$fila["total_pagado"];

    $fila["pendiente_cobrar"] = max(
        0,
        $fila["total_ventas"] - $fila["total_recibido"]
    );

    $fila["pendiente_pagar"] = max(
        0,
        $fila["total_gastos"] - $fila["total_pagado"]
    );

    $fila["ganancia_estimada"] =
        $fila["total_ventas"] - $fila["total_gastos"];

    $cantidad_viajes++;
    $total_pasajeros += $fila["cantidad_pasajeros"];
    $total_ventas += $fila["total_ventas"];
    $total_recibido += $fila["total_recibido"];
    $total_gastos += $fila["total_gastos"];
    $total_pagado += $fila["total_pagado"];

    $viajes[] = $fila;
}

$pendiente_cobrar = max(0, $total_ventas - $total_recibido);
$pendiente_pagar = max(0, $total_gastos - $total_pagado);
$ganancia_estimada = $total_ventas - $total_gastos;
$dinero_disponible = $total_recibido - $total_pagado;

$porcentaje_cobrado = $total_ventas > 0
    ? min(100, ($total_recibido / $total_ventas) * 100)
    : 0;

$porcentaje_pagado = $total_gastos > 0
    ? min(100, ($total_pagado / $total_gastos) * 100)
    : 0;

/* =========================================
   FUNCIONES
========================================= */

function dinero($valor) {
    return "$" . number_format((float)$valor, 0, ",", ".");
}

function estadoTexto($estado) {

    $estados = [
        "planeado" => "Planeado",
        "abierto" => "Abierto",
        "en_curso" => "En curso",
        "finalizado" => "Finalizado",
        "cancelado" => "Cancelado"
    ];

    return $estados[$estado] ?? ucfirst($estado);
}
?>

<!DOCTYPE html>
<html lang="es">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Reporte general de la agencia</title>

    <link rel="stylesheet" href="../../assets/css/estilos.css">

    <style>

        
.encabezado-reporte {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 18px;
    margin-bottom: 25px;
}

.encabezado-reporte h2 {
    color: #1e293b;
    margin-bottom: 7px;
}

.encabezado-reporte p {
    color: #64748b;
    margin: 0;
}

/* TARJETAS */

.tarjetas {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(190px, 1fr));
    gap: 15px;
    margin-bottom: 25px;
}

.tarjeta-reporte {
    background: white;
    padding: 20px;
    border-radius: 13px;
    border: 1px solid #e2e8f0;
    box-shadow: 0 3px 12px rgba(0,0,0,.05);
}

.tarjeta-reporte small {
    display: block;
    color: #64748b;
    margin-bottom: 10px;
}

.tarjeta-reporte h2 {
    margin: 0;
    font-size: 22px;
}

.verde { color: #15803d; }
.rojo { color: #dc2626; }
.azul { color: #2563eb; }
.morado { color: #7c3aed; }

/* BOTONES DEL ENCABEZADO */

.no-imprimir {
    display: flex;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
}

.btn-volver,
.btn-imprimir {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 9px;
    min-height: 43px;
    padding: 11px 19px;
    border-radius: 10px;
    text-decoration: none;
    font-size: 13px;
    font-weight: 700;
    cursor: pointer;
    transition: all .25s ease;
    box-shadow: 0 3px 8px rgba(0,0,0,.08);
}

.btn-volver {
    background: #f1f5f9;
    color: #334155;
    border: 1px solid #cbd5e1;
}

.btn-volver:hover {
    background: #e2e8f0;
    color: #0f172a;
    transform: translateY(-2px);
}

.btn-imprimir {
    background: linear-gradient(135deg, #1d4ed8, #2563eb);
    color: white;
    border: 1px solid #1d4ed8;
}

.btn-imprimir:hover {
    background: linear-gradient(135deg, #1e40af, #1d4ed8);
    transform: translateY(-2px);
    box-shadow: 0 6px 14px rgba(37,99,235,.25);
}

/* PROGRESOS */

.progreso {
    background: #e5e7eb;
    height: 11px;
    border-radius: 20px;
    overflow: hidden;
    margin-top: 10px;
}

.progreso div {
    height: 100%;
    background: #16a34a;
    border-radius: 20px;
}

.progreso.gastos div {
    background: #2563eb;
}

.resumen-progreso {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
    gap: 20px;
}

.bloque-progreso {
    background: white;
    padding: 20px;
    border-radius: 12px;
    border: 1px solid #e2e8f0;
    box-shadow: 0 3px 10px rgba(0,0,0,.04);
}

/* TABLA */

.tabla-general {
    width: 100%;
    min-width: 1150px;
    border-collapse: separate;
    border-spacing: 0;
}

.tabla-general th,
.tabla-general td {
    padding: 13px 12px;
    border-bottom: 1px solid #e2e8f0;
    text-align: left;
    font-size: 12px;
}

.tabla-general th {
    background: #f1f5f9;
    color: #334155;
    white-space: nowrap;
}

.tabla-general tr:hover td {
    background: #f8fafc;
}

.tabla-general tfoot th {
    background: #eaf0ff;
    color: #1e3a8a;
    font-weight: 800;
}

/* ESTADOS */

.estado-reporte {
    display: inline-block;
    padding: 6px 10px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: 700;
    background: #e2e8f0;
    color: #334155;
    white-space: nowrap;
}

.estado-reporte:has(+ .estado-reporte) {
    margin: 0;
}

/* BOTÓN VER FINANZAS */

.btn-accion {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    padding: 9px 13px;
    background: #eff6ff;
    color: #1d4ed8;
    border: 1px solid #bfdbfe;
    text-decoration: none;
    border-radius: 9px;
    font-size: 11px;
    font-weight: 700;
    white-space: nowrap;
    transition: all .25s ease;
}

.btn-accion:hover {
    background: #2563eb;
    color: white;
    border-color: #2563eb;
    transform: translateY(-2px);
    box-shadow: 0 4px 10px rgba(37,99,235,.18);
}

/* RESPONSIVE */

@media (max-width: 700px) {
    .encabezado-reporte {
        align-items: flex-start;
    }

    .no-imprimir {
        width: 100%;
    }

    .btn-volver,
    .btn-imprimir {
        flex: 1;
    }
}

/* IMPRESIÓN */

@page {
    size: landscape;
    margin: 12mm;
}

@media print {
    .sidebar,
    .topbar,
    .no-imprimir {
        display: none !important;
    }

    .contenido {
        margin: 0 !important;
        padding: 0 !important;
        width: 100% !important;
    }

    body {
        background: white !important;
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }

    .tarjeta-reporte,
    .bloque-progreso {
        box-shadow: none !important;
        border: 1px solid #ddd !important;
        break-inside: avoid;
    }

    .tabla-general {
        min-width: 0 !important;
        width: 100% !important;
    }

    .tabla-general th,
    .tabla-general td {
        font-size: 8px !important;
        padding: 6px !important;
    }
}


    </style>

</head>

<body>

<div class="contenedor">

  <?php require_once __DIR__ . "/../../includes/sidebar.php"; ?>

    <main class="contenido">

        <header class="topbar">

            <h2>Reporte general</h2>

            <span>
                <?= htmlspecialchars($_SESSION["nombre"] ?? "") ?>
            </span>

        </header>

        <div class="encabezado-reporte">

            <div>

                <h2>Resumen de la agencia</h2>

                <p>
                    Consolidado financiero de todos los viajes registrados.
                </p>

            </div>

            
<div class="no-imprimir">

    <a href="../viajes/listar.php" class="btn-volver">
        ← Volver a viajes
    </a>

    <button
        type="button"
        class="btn-imprimir"
        onclick="window.print()"
    >
        🖨️ Imprimir reporte
    </button>

</div>


        </div>

        <!-- TARJETAS GENERALES -->

        <section class="tarjetas">

            <div class="tarjeta-reporte">

                <small>Viajes registrados</small>

                <h2 class="azul">
                    <?= $cantidad_viajes ?>
                </h2>

            </div>

            <div class="tarjeta-reporte">

                <small>Pasajeros inscritos</small>

                <h2 class="morado">
                    <?= $total_pasajeros ?>
                </h2>

            </div>

            <div class="tarjeta-reporte">

                <small>Total vendido</small>

                <h2 class="azul">
                    <?= dinero($total_ventas) ?>
                </h2>

            </div>

            <div class="tarjeta-reporte">

                <small>Dinero recibido</small>

                <h2 class="verde">
                    <?= dinero($total_recibido) ?>
                </h2>

            </div>

            <div class="tarjeta-reporte">

                <small>Pendiente por cobrar</small>

                <h2 class="rojo">
                    <?= dinero($pendiente_cobrar) ?>
                </h2>

            </div>

            <div class="tarjeta-reporte">

                <small>Total de gastos</small>

                <h2 class="azul">
                    <?= dinero($total_gastos) ?>
                </h2>

            </div>

            <div class="tarjeta-reporte">

                <small>Pagado a proveedores</small>

                <h2 class="verde">
                    <?= dinero($total_pagado) ?>
                </h2>

            </div>

            <div class="tarjeta-reporte">

                <small>Pendiente por pagar</small>

                <h2 class="rojo">
                    <?= dinero($pendiente_pagar) ?>
                </h2>

            </div>

            <div class="tarjeta-reporte">

                <small>Ganancia estimada</small>

                <h2 class="<?= $ganancia_estimada >= 0 ? 'verde' : 'rojo' ?>">
                    <?= dinero($ganancia_estimada) ?>
                </h2>

            </div>

            <div class="tarjeta-reporte">

                <small>Dinero recibido menos pagos</small>

                <h2 class="<?= $dinero_disponible >= 0 ? 'azul' : 'rojo' ?>">
                    <?= dinero($dinero_disponible) ?>
                </h2>

            </div>

        </section>

        <!-- PROGRESOS -->

        <section class="seccion">

            <h3>Estado general de cobros y pagos</h3>

            <div class="resumen-progreso">

                <div class="bloque-progreso">

                    <strong>Dinero cobrado</strong>

                    <p>
                        <?= number_format($porcentaje_cobrado, 1) ?>%
                        del total vendido
                    </p>

                    <div class="progreso">

                        <div style="width: <?= $porcentaje_cobrado ?>%"></div>

                    </div>

                </div>

                <div class="bloque-progreso">

                    <strong>Gastos pagados</strong>

                    <p>
                        <?= number_format($porcentaje_pagado, 1) ?>%
                        del total de gastos
                    </p>

                    <div class="progreso gastos">

                        <div style="width: <?= $porcentaje_pagado ?>%"></div>

                    </div>

                </div>

            </div>

        </section>

        <!-- TABLA DE VIAJES -->

        <section class="seccion">

            <h3>Detalle financiero por viaje</h3>

            <div class="tabla-contenedor">

                <table class="tabla-general">

                    <thead>

                        <tr>
                            <th>Destino</th>
                            <th>Salida</th>
                            <th>Estado</th>
                            <th>Pasajeros</th>
                            <th>Ventas</th>
                            <th>Recibido</th>
                            <th>Pendiente cobrar</th>
                            <th>Gastos</th>
                            <th>Pagado</th>
                            <th>Pendiente pagar</th>
                            <th>Ganancia estimada</th>
                            <th>Acciones</th>
                        </tr>

                    </thead>

                    <tbody>

                    <?php if (count($viajes) > 0): ?>

                        <?php foreach ($viajes as $viaje): ?>

                            <tr>

                                <td>
                                    <strong>
                                        <?= htmlspecialchars($viaje["destino"]) ?>
                                    </strong>
                                </td>

                                <td>
                                    <?= date("d/m/Y", strtotime($viaje["fecha_salida"])) ?>
                                </td>

                                <td>
                                    <span class="estado-reporte">
                                        <?= htmlspecialchars(estadoTexto($viaje["estado"])) ?>
                                    </span>
                                </td>

                                <td>
                                    <?= $viaje["cantidad_pasajeros"] ?>
                                </td>

                                <td>
                                    <?= dinero($viaje["total_ventas"]) ?>
                                </td>

                                <td class="verde">
                                    <?= dinero($viaje["total_recibido"]) ?>
                                </td>

                                <td class="rojo">
                                    <?= dinero($viaje["pendiente_cobrar"]) ?>
                                </td>

                                <td>
                                    <?= dinero($viaje["total_gastos"]) ?>
                                </td>

                                <td class="verde">
                                    <?= dinero($viaje["total_pagado"]) ?>
                                </td>

                                <td class="rojo">
                                    <?= dinero($viaje["pendiente_pagar"]) ?>
                                </td>

                                <td class="<?= $viaje["ganancia_estimada"] >= 0 ? 'verde' : 'rojo' ?>">
                                    <strong>
                                        <?= dinero($viaje["ganancia_estimada"]) ?>
                                    </strong>
                                </td>

                                <td class="no-imprimir">

                                    
<a
    href="../viajes/finanzas.php?viaje_id=<?= (int)$viaje["id"] ?>"
    class="btn-accion"
>
    📊 Ver finanzas
</a>


                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>

                            <td colspan="12">
                                Todavía no hay viajes registrados.
                            </td>

                        </tr>

                    <?php endif; ?>

                    </tbody>

                    <?php if (count($viajes) > 0): ?>

                        <tfoot>

                            <tr>

                                <th colspan="4">TOTALES</th>

                                <th><?= dinero($total_ventas) ?></th>

                                <th class="verde"><?= dinero($total_recibido) ?></th>

                                <th class="rojo"><?= dinero($pendiente_cobrar) ?></th>

                                <th><?= dinero($total_gastos) ?></th>

                                <th class="verde"><?= dinero($total_pagado) ?></th>

                                <th class="rojo"><?= dinero($pendiente_pagar) ?></th>

                                <th class="<?= $ganancia_estimada >= 0 ? 'verde' : 'rojo' ?>">
                                    <?= dinero($ganancia_estimada) ?>
                                </th>

                                <th></th>

                            </tr>

                        </tfoot>

                    <?php endif; ?>

                </table>

            </div>

        </section>

        <p style="font-size:12px;color:#64748b;margin-top:20px;">

            La ganancia estimada corresponde al total vendido menos el total
            de gastos registrados. El dinero recibido menos los pagos realizados
            representa un flujo neto de caja, no necesariamente la ganancia final.

        </p>

    </main>

</div>

</body>
</html>
