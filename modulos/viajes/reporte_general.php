
<?php
require_once __DIR__ . "/../../includes/seguridad.php";
require_once __DIR__ . "/../../conexion.php";

verificar_sesion();

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

/* =========================================
   FILTROS
========================================= */

$buscar = trim($_GET["buscar"] ?? "");
$estado = trim($_GET["estado"] ?? "");

$estados_validos = [
    "planeado",
    "abierto",
    "en_curso",
    "finalizado",
    "cancelado"
];

if (!in_array($estado, $estados_validos, true)) {
    $estado = "";
}

/* =========================================
   CONSULTAR VIAJES Y SUS VALORES
========================================= */

$sql = "
    SELECT
        v.id,
        v.destino,
        v.modalidad,
        v.fecha_salida,
        v.estado,

        (
            SELECT COUNT(*)
            FROM pasajeros p
            WHERE p.viaje_id = v.id
              AND p.estado = 'inscrito'
        ) AS total_pasajeros,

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
        ) AS total_pagado_proveedores

    FROM viajes v

    WHERE v.destino LIKE CONCAT('%', ?, '%')
      AND (? = '' OR v.estado = ?)

    ORDER BY v.fecha_salida DESC, v.id DESC
";

$stmt = $conexion->prepare($sql);
$stmt->bind_param("sss", $buscar, $estado, $estado);
$stmt->execute();

$resultado = $stmt->get_result();

$viajes = [];

$total_viajes = 0;
$total_pasajeros = 0;
$total_ventas = 0;
$total_recibido = 0;
$total_pendiente = 0;
$total_gastos = 0;
$total_pagado_proveedores = 0;
$total_pendiente_proveedores = 0;
$total_ganancia_proyectada = 0;
$total_dinero_disponible = 0;

/* =========================================
   CALCULAR TOTALES GENERALES
========================================= */

while ($fila = $resultado->fetch_assoc()) {

    $ventas = (float)$fila["total_ventas"];
    $recibido = (float)$fila["total_recibido"];
    $gastos = (float)$fila["total_gastos"];
    $pagado = (float)$fila["total_pagado_proveedores"];

    $fila["pendiente_pasajeros"] = max(0, $ventas - $recibido);
    $fila["pendiente_proveedores"] = max(0, $gastos - $pagado);

    $fila["ganancia_proyectada"] = $ventas - $gastos;
    $fila["dinero_disponible"] = $recibido - $pagado;

    $total_viajes++;
    $total_pasajeros += (int)$fila["total_pasajeros"];

    $total_ventas += $ventas;
    $total_recibido += $recibido;
    $total_pendiente += $fila["pendiente_pasajeros"];

    $total_gastos += $gastos;
    $total_pagado_proveedores += $pagado;
    $total_pendiente_proveedores += $fila["pendiente_proveedores"];

    $total_ganancia_proyectada += $fila["ganancia_proyectada"];
    $total_dinero_disponible += $fila["dinero_disponible"];

    $viajes[] = $fila;
}

$stmt->close();

/* =========================================
   FORMATO DE DINERO
========================================= */

function dinero($valor) {
    return "$" . number_format((float)$valor, 0, ",", ".");
}

/* =========================================
   ESTADOS
========================================= */

function nombreEstado($estado) {

    $nombres = [
        "planeado" => "Planeado",
        "abierto" => "Abierto",
        "en_curso" => "En curso",
        "finalizado" => "Finalizado",
        "cancelado" => "Cancelado"
    ];

    return $nombres[$estado] ?? ucfirst($estado);
}

$fecha_impresion = date("d/m/Y");
$hora_impresion = date("h:i A");

?>

<!DOCTYPE html>
<html lang="es">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Reporte general</title>

    <link rel="stylesheet" href="../../assets/css/estilos.css">

    <style>

        /* =====================================
           ENCABEZADO
        ===================================== */

        .encabezado-reporte {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
            margin-bottom: 25px;
        }

        .encabezado-reporte h2 {
            margin-bottom: 7px;
            color: #172554;
            font-size: 25px;
        }

        .encabezado-reporte p {
            color: #64748b;
            margin: 0;
        }

        /* =====================================
           BOTONES PRINCIPALES
        ===================================== */

        .grupo-botones {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }

        .btn-reporte {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 11px 18px;
            border: none;
            border-radius: 10px;
            font-size: 13px;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
            transition: all .25s ease;
            box-shadow: 0 3px 8px rgba(0,0,0,.08);
        }

        .btn-reporte:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 14px rgba(0,0,0,.13);
        }

        .btn-volver {
            background: #f1f5f9;
            color: #334155;
            border: 1px solid #cbd5e1;
        }

        .btn-volver:hover {
            background: #e2e8f0;
        }

        .btn-imprimir {
            background: linear-gradient(135deg, #1d4ed8, #2563eb);
            color: white;
        }

        .btn-imprimir:hover {
            background: linear-gradient(135deg, #1e40af, #1d4ed8);
        }

        .btn-filtrar {
            background: #2563eb;
            color: white;
            border: none;
            padding: 11px 20px;
            border-radius: 9px;
            font-weight: 600;
            cursor: pointer;
            transition: .2s;
        }

        .btn-filtrar:hover {
            background: #1d4ed8;
            transform: translateY(-1px);
        }

        .btn-limpiar {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 11px 17px;
            background: #f1f5f9;
            color: #475569;
            border: 1px solid #cbd5e1;
            border-radius: 9px;
            text-decoration: none;
            font-size: 13px;
            font-weight: 600;
            transition: .2s;
        }

        .btn-limpiar:hover {
            background: #e2e8f0;
        }

        /* =====================================
           TARJETAS FINANCIERAS
        ===================================== */

        .tarjetas {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(190px, 1fr));
            gap: 16px;
            margin-bottom: 25px;
        }

        .tarjeta-reporte {
            position: relative;
            background: white;
            padding: 20px;
            border-radius: 13px;
            border: 1px solid #e2e8f0;
            box-shadow: 0 3px 12px rgba(15,23,42,.05);
            overflow: hidden;
            transition: .2s;
        }

        .tarjeta-reporte:hover {
            transform: translateY(-3px);
            box-shadow: 0 7px 18px rgba(15,23,42,.09);
        }

        .tarjeta-reporte small {
            color: #64748b;
            display: block;
            margin-bottom: 12px;
            font-size: 12px;
            font-weight: 600;
        }

        .tarjeta-reporte h2 {
            margin: 0;
            font-size: 22px;
            font-weight: 750;
            overflow-wrap: anywhere;
        }

        .tarjeta-reporte::after {
            content: "";
            position: absolute;
            right: -15px;
            top: -15px;
            width: 55px;
            height: 55px;
            background: rgba(37,99,235,.05);
            border-radius: 50%;
        }

        .verde {
            color: #15803d;
        }

        .rojo {
            color: #dc2626;
        }

        .azul {
            color: #2563eb;
        }

        .morado {
            color: #7c3aed;
        }

        /* =====================================
           FILTROS
        ===================================== */

        .filtros {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            margin-bottom: 20px;
            align-items: center;
        }

        .filtros input,
        .filtros select {
            min-height: 42px;
            padding: 10px 13px;
            border: 1px solid #cbd5e1;
            border-radius: 9px;
            background: white;
            color: #334155;
            outline: none;
        }

        .filtros input:focus,
        .filtros select:focus {
            border-color: #2563eb;
            box-shadow: 0 0 0 3px rgba(37,99,235,.12);
        }

        /* =====================================
           TABLA
        ===================================== */

        .tabla-reporte {
            width: 100%;
            min-width: 1200px;
            border-collapse: separate;
            border-spacing: 0;
        }

        .tabla-reporte th,
        .tabla-reporte td {
            padding: 13px 12px;
            border-bottom: 1px solid #e2e8f0;
            text-align: left;
            font-size: 12px;
        }

        .tabla-reporte th {
            background: #f1f5f9;
            color: #334155;
            white-space: nowrap;
            font-weight: 700;
        }

        .tabla-reporte tr:hover td {
            background: #f8fafc;
        }

        .tabla-reporte td strong {
            color: #1e293b;
        }

        /* =====================================
           ESTADOS
        ===================================== */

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

        .estado-abierto {
            background: #dcfce7;
            color: #166534;
        }

        .estado-finalizado {
            background: #dbeafe;
            color: #1d4ed8;
        }

        .estado-cancelado {
            background: #fee2e2;
            color: #991b1b;
        }

        .estado-en_curso {
            background: #fef3c7;
            color: #92400e;
        }

        .estado-planeado {
            background: #ede9fe;
            color: #6d28d9;
        }

        /* =====================================
           ACCIONES POR VIAJE
        ===================================== */

        .acciones-reporte {
            display: flex;
            gap: 7px;
            flex-wrap: wrap;
        }

        .acciones-reporte a {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 5px;
            padding: 8px 11px;
            border-radius: 8px;
            text-decoration: none;
            font-size: 11px;
            font-weight: 700;
            white-space: nowrap;
            transition: .2s;
        }

        .acciones-reporte a:hover {
            transform: translateY(-2px);
            filter: brightness(.96);
        }

        .btn-finanzas {
            background: #dcfce7;
            color: #166534;
            border: 1px solid #bbf7d0;
        }

        .btn-movimientos {
            background: #ede9fe;
            color: #6d28d9;
            border: 1px solid #ddd6fe;
        }

        /* =====================================
           ENCABEZADO DE IMPRESIÓN
        ===================================== */

        .encabezado-impresion {
            display: none;
        }

        .nota-reporte {
            font-size: 12px;
            color: #64748b;
            margin-top: 18px;
            line-height: 1.6;
        }

        /* =====================================
           RESPONSIVE
        ===================================== */

        @media (max-width: 700px) {

            .encabezado-reporte {
                align-items: flex-start;
            }

            .grupo-botones {
                width: 100%;
            }

            .grupo-botones .btn-reporte {
                flex: 1;
            }

            .tarjetas {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .tarjeta-reporte {
                padding: 15px;
            }

            .tarjeta-reporte h2 {
                font-size: 17px;
            }

        }

        /* =====================================
           IMPRESIÓN PROFESIONAL
        ===================================== */

        @page {
            size: landscape;
            margin: 12mm;
        }

        @media print {

            body {
                background: white !important;
                color: #1e293b !important;
                font-family: Arial, sans-serif !important;
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
            }

            .sidebar,
            .topbar,
            .no-imprimir {
                display: none !important;
            }

            .contenedor,
            .contenido {
                display: block !important;
                width: 100% !important;
                max-width: 100% !important;
                margin: 0 !important;
                padding: 0 !important;
                box-shadow: none !important;
                background: white !important;
            }

            .encabezado-impresion {
                display: flex !important;
                justify-content: space-between;
                align-items: center;
                border-bottom: 3px solid #1d4ed8;
                padding-bottom: 15px;
                margin-bottom: 22px;
            }

            .marca-impresion h1 {
                color: #1e3a8a;
                font-size: 24px;
                margin: 0 0 5px;
            }

            .marca-impresion p {
                margin: 0;
                font-size: 11px;
                color: #64748b;
            }

            .datos-impresion {
                text-align: right;
                font-size: 11px;
                line-height: 1.7;
                color: #475569;
            }

            .titulo-impresion {
                display: block !important;
                margin-bottom: 15px;
            }

            .titulo-impresion h2 {
                margin: 0 0 5px;
                font-size: 18px;
                color: #0f172a;
            }

            .titulo-impresion p {
                margin: 0;
                color: #64748b;
                font-size: 11px;
            }

            .tarjetas {
                grid-template-columns: repeat(5, 1fr) !important;
                gap: 8px !important;
                margin-bottom: 20px !important;
            }

            .tarjeta-reporte {
                padding: 11px !important;
                border: 1px solid #cbd5e1 !important;
                border-radius: 7px !important;
                box-shadow: none !important;
                break-inside: avoid;
            }

            .tarjeta-reporte::after {
                display: none !important;
            }

            .tarjeta-reporte small {
                font-size: 9px !important;
                margin-bottom: 7px !important;
            }

            .tarjeta-reporte h2 {
                font-size: 14px !important;
            }

            .seccion {
                border: none !important;
                box-shadow: none !important;
                padding: 0 !important;
                margin-bottom: 15px !important;
                break-inside: auto;
            }

            .seccion h3 {
                font-size: 14px !important;
                color: #1e3a8a !important;
                margin-bottom: 10px !important;
            }

            .tabla-contenedor {
                overflow: visible !important;
                width: 100% !important;
            }

            .tabla-reporte {
                min-width: 0 !important;
                width: 100% !important;
                table-layout: auto;
                border-collapse: collapse !important;
            }

            .tabla-reporte th,
            .tabla-reporte td {
                padding: 7px 5px !important;
                font-size: 8px !important;
                border: 1px solid #cbd5e1 !important;
            }

            .tabla-reporte th {
                background: #eaf0ff !important;
                color: #1e3a8a !important;
            }

            .tabla-reporte tr {
                break-inside: avoid;
            }

            .estado-reporte {
                border: 1px solid #cbd5e1;
                padding: 3px 5px;
                font-size: 8px;
            }

            .nota-reporte {
                font-size: 9px !important;
                color: #475569 !important;
                border-top: 1px solid #cbd5e1;
                padding-top: 10px;
                margin-top: 15px !important;
            }

            .verde {
                color: #15803d !important;
            }

            .rojo {
                color: #dc2626 !important;
            }

            .azul {
                color: #1d4ed8 !important;
            }

        }

    </style>

</head>

<body>

<div class="contenedor">

    <?php require_once __DIR__ . "/../../includes/sidebar.php"; ?>

    <main class="contenido">

        <header class="topbar">

            <h2>Reporte general de la agencia</h2>

            <span>
                <?= htmlspecialchars($_SESSION["nombre"] ?? "") ?>
            </span>

        </header>

        <!-- ENCABEZADO EXCLUSIVO PARA IMPRESIÓN -->

        <div class="encabezado-impresion">

            <div class="marca-impresion">
                <h1>AGENCIA DE VIAJES</h1>
                <p>Reporte administrativo y financiero</p>
            </div>

            <div class="datos-impresion">
                <strong>REPORTE GENERAL</strong><br>
                Fecha: <?= $fecha_impresion ?><br>
                Hora: <?= $hora_impresion ?><br>
                Generado por: <?= htmlspecialchars($_SESSION["nombre"] ?? "Usuario") ?>
            </div>

        </div>

        <div class="encabezado-reporte">

            <div>
                <h2>Resumen de todos los viajes</h2>

                <p>
                    Consulta los ingresos, gastos y ganancias proyectadas
                    de la agencia.
                </p>
            </div>

            <div class="grupo-botones no-imprimir">

                <a href="listar.php" class="btn-reporte btn-volver">
                    <span>←</span> Volver a viajes
                </a>

                <button
                    type="button"
                    class="btn-reporte btn-imprimir"
                    onclick="window.print()"
                >
                    <span>🖨️</span> Imprimir reporte
                </button>

            </div>

        </div>

        <div class="titulo-impresion" style="display:none;">
            <h2>Resumen financiero general</h2>
            <p>Información consolidada de los viajes registrados en el sistema.</p>
        </div>

        <!-- RESUMEN GENERAL -->

        <section class="tarjetas">

            <div class="tarjeta-reporte">
                <small>Total de viajes</small>
                <h2><?= $total_viajes ?></h2>
            </div>

            <div class="tarjeta-reporte">
                <small>Pasajeros inscritos</small>
                <h2><?= $total_pasajeros ?></h2>
            </div>

            <div class="tarjeta-reporte">
                <small>Total vendido</small>
                <h2 class="azul"><?= dinero($total_ventas) ?></h2>
            </div>

            <div class="tarjeta-reporte">
                <small>Dinero recibido</small>
                <h2 class="verde"><?= dinero($total_recibido) ?></h2>
            </div>

            <div class="tarjeta-reporte">
                <small>Pendiente por cobrar</small>
                <h2 class="rojo"><?= dinero($total_pendiente) ?></h2>
            </div>

            <div class="tarjeta-reporte">
                <small>Total de gastos</small>
                <h2 class="rojo"><?= dinero($total_gastos) ?></h2>
            </div>

            <div class="tarjeta-reporte">
                <small>Pagado a proveedores</small>
                <h2 class="verde"><?= dinero($total_pagado_proveedores) ?></h2>
            </div>

            <div class="tarjeta-reporte">
                <small>Pendiente a proveedores</small>
                <h2 class="rojo"><?= dinero($total_pendiente_proveedores) ?></h2>
            </div>

            <div class="tarjeta-reporte">
                <small>Ganancia proyectada</small>
                <h2 class="<?= $total_ganancia_proyectada >= 0 ? 'verde' : 'rojo' ?>">
                    <?= dinero($total_ganancia_proyectada) ?>
                </h2>
            </div>

            <div class="tarjeta-reporte">
                <small>Dinero disponible según movimientos</small>
                <h2 class="<?= $total_dinero_disponible >= 0 ? 'azul' : 'rojo' ?>">
                    <?= dinero($total_dinero_disponible) ?>
                </h2>
            </div>

        </section>

        <!-- FILTROS -->

        <section class="seccion no-imprimir">

            <h3>Buscar viajes</h3>

            <form method="GET" class="filtros">

                <input
                    type="text"
                    name="buscar"
                    placeholder="Buscar por destino..."
                    value="<?= htmlspecialchars($buscar) ?>"
                >

                <select name="estado">

                    <option value="">Todos los estados</option>

                    <option value="planeado" <?= $estado === "planeado" ? "selected" : "" ?>>
                        Planeado
                    </option>

                    <option value="abierto" <?= $estado === "abierto" ? "selected" : "" ?>>
                        Abierto
                    </option>

                    <option value="en_curso" <?= $estado === "en_curso" ? "selected" : "" ?>>
                        En curso
                    </option>

                    <option value="finalizado" <?= $estado === "finalizado" ? "selected" : "" ?>>
                        Finalizado
                    </option>

                    <option value="cancelado" <?= $estado === "cancelado" ? "selected" : "" ?>>
                        Cancelado
                    </option>

                </select>

                <button type="submit" class="btn-filtrar">
                    🔎 Buscar
                </button>

                <a href="reporte_general.php" class="btn-limpiar">
                    ↺ Limpiar
                </a>

            </form>

        </section>

        <!-- TABLA DE VIAJES -->

        <section class="seccion">

            <h3>Detalle financiero por viaje</h3>

            <div class="tabla-contenedor">

                <table class="tabla-reporte">

                    <thead>

                        <tr>
                            <th>Destino</th>
                            <th>Salida</th>
                            <th>Estado</th>
                            <th>Pasajeros</th>
                            <th>Total vendido</th>
                            <th>Recibido</th>
                            <th>Pendiente</th>
                            <th>Gastos</th>
                            <th>Pagado</th>
                            <th>Ganancia proyectada</th>
                            <th>Dinero disponible</th>
                            <th class="no-imprimir">Acciones</th>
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
                                    <span class="estado-reporte estado-<?= htmlspecialchars($viaje["estado"]) ?>">
                                        <?= htmlspecialchars(nombreEstado($viaje["estado"])) ?>
                                    </span>
                                </td>

                                <td>
                                    <?= (int)$viaje["total_pasajeros"] ?>
                                </td>

                                <td>
                                    <?= dinero($viaje["total_ventas"]) ?>
                                </td>

                                <td class="verde">
                                    <?= dinero($viaje["total_recibido"]) ?>
                                </td>

                                <td class="rojo">
                                    <?= dinero($viaje["pendiente_pasajeros"]) ?>
                                </td>

                                <td>
                                    <?= dinero($viaje["total_gastos"]) ?>
                                </td>

                                <td class="verde">
                                    <?= dinero($viaje["total_pagado_proveedores"]) ?>
                                </td>

                                <td class="<?= $viaje["ganancia_proyectada"] >= 0 ? 'verde' : 'rojo' ?>">
                                    <strong>
                                        <?= dinero($viaje["ganancia_proyectada"]) ?>
                                    </strong>
                                </td>

                                <td class="<?= $viaje["dinero_disponible"] >= 0 ? 'azul' : 'rojo' ?>">
                                    <?= dinero($viaje["dinero_disponible"]) ?>
                                </td>

                                <td class="no-imprimir">

                                    <div class="acciones-reporte">

                                        <a
                                            href="finanzas.php?viaje_id=<?= (int)$viaje["id"] ?>"
                                            class="btn-finanzas"
                                        >
                                            📊 Finanzas
                                        </a>

                                        <a
                                            href="movimientos.php?viaje_id=<?= (int)$viaje["id"] ?>"
                                            class="btn-movimientos"
                                        >
                                            📋 Movimientos
                                        </a>

                                    </div>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="12">
                                No se encontraron viajes con esos filtros.
                            </td>
                        </tr>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </section>

        <p class="nota-reporte">
            <strong>Nota:</strong>
            La ganancia proyectada corresponde al total vendido menos
            los gastos registrados. El dinero disponible corresponde
            al dinero recibido menos los pagos realizados a proveedores.
            Son indicadores distintos y no representan necesariamente
            el saldo real de las cuentas bancarias.
        </p>

    </main>

</div>

</body>
</html>
