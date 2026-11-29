
<?php

require_once __DIR__ . "/../../includes/seguridad.php";
require_once __DIR__ . "/../../conexion.php";

verificar_sesion();

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

/* =========================================
   FUNCIONES
========================================= */

function escapar($valor) {
    return htmlspecialchars(
        (string)($valor ?? ""),
        ENT_QUOTES,
        "UTF-8"
    );
}

function dinero($valor) {
    return "$" . number_format((float)$valor, 0, ",", ".");
}

/* =========================================
   VALIDAR VIAJE
========================================= */

$viaje_id = filter_input(INPUT_GET, "viaje_id", FILTER_VALIDATE_INT);

if (!$viaje_id || $viaje_id <= 0) {
    header("Location: listar.php");
    exit;
}

/* =========================================
   INFORMACIÓN DEL VIAJE
========================================= */

$stmt = $conexion->prepare("
    SELECT
        v.id,
        v.destino,
        v.modalidad,
        v.fecha_salida,
        v.fecha_regreso,
        c.nombre AS nombre_ciudad
    FROM viajes v
    LEFT JOIN ciudades c
        ON c.id = v.ciudad_id
    WHERE v.id = ?
    LIMIT 1
");

$stmt->bind_param("i", $viaje_id);
$stmt->execute();

$viaje = $stmt->get_result()->fetch_assoc();

$stmt->close();

if (!$viaje) {
    header("Location: listar.php");
    exit;
}

/* =========================================
   RESUMEN DE GASTOS Y PAGOS

   Se agrupan primero los pagos por gasto.
   Así cada gasto aparece una sola vez
   y no se multiplican los valores.
========================================= */

$stmt = $conexion->prepare("
    SELECT
        COALESCE(SUM(g.valor_total), 0) AS total_gastos,
        COALESCE(SUM(COALESCE(p.total_pagado, 0)), 0) AS total_pagado
    FROM gastos_viaje g
    LEFT JOIN (
        SELECT
            gasto_id,
            SUM(valor) AS total_pagado
        FROM pagos_proveedores
        GROUP BY gasto_id
    ) p
        ON p.gasto_id = g.id
    WHERE g.viaje_id = ?
");

$stmt->bind_param("i", $viaje_id);
$stmt->execute();

$resumen = $stmt->get_result()->fetch_assoc();

$stmt->close();

$total_gastos = (float)$resumen["total_gastos"];
$total_pagado = (float)$resumen["total_pagado"];

$total_pendiente = max(
    0,
    $total_gastos - $total_pagado
);

/* =========================================
   DETALLE DE GASTOS

   Los pagos se agrupan por gasto para
   evitar duplicar registros en la tabla.
========================================= */

$stmt_gastos = $conexion->prepare("
    SELECT
        g.id,
        g.concepto,
        g.tipo,
        g.unidad_cobro,
        g.cantidad,
        g.personas,
        g.valor_total,
        pr.nombre AS proveedor,
        COALESCE(p.total_pagado, 0) AS total_pagado
    FROM gastos_viaje g
    LEFT JOIN proveedores pr
        ON pr.id = g.proveedor_id
    LEFT JOIN (
        SELECT
            gasto_id,
            SUM(valor) AS total_pagado
        FROM pagos_proveedores
        GROUP BY gasto_id
    ) p
        ON p.gasto_id = g.id
    WHERE g.viaje_id = ?
    ORDER BY g.id DESC
");

$stmt_gastos->bind_param("i", $viaje_id);
$stmt_gastos->execute();

$gastos = $stmt_gastos->get_result();

/* =========================================
   PAGOS REALIZADOS POR CUENTA
========================================= */

$stmt_cuentas = $conexion->prepare("
    SELECT
        c.nombre,
        SUM(pp.valor) AS total
    FROM pagos_proveedores pp
    INNER JOIN gastos_viaje g
        ON g.id = pp.gasto_id
    INNER JOIN cuentas c
        ON c.id = pp.cuenta_id
    WHERE g.viaje_id = ?
    GROUP BY c.id, c.nombre
    ORDER BY c.nombre ASC
");

$stmt_cuentas->bind_param("i", $viaje_id);
$stmt_cuentas->execute();

$cuentas = $stmt_cuentas->get_result();

/* =========================================
   CANTIDAD DE GASTOS
========================================= */

$cantidad_gastos = $gastos->num_rows;

?>

<!DOCTYPE html>
<html lang="es">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Gastos del viaje</title>

    <link rel="stylesheet" href="../../assets/css/estilos.css">

    <style>

        .encabezado-reporte {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
            margin-bottom: 20px;
        }

        .informacion-viaje {
            color: #64748b;
            font-size: 14px;
            line-height: 1.8;
        }

        .resumen-gastos {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 15px;
            margin-bottom: 25px;
        }

        .tarjeta-gasto {
            background: white;
            padding: 20px;
            border-radius: 10px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, .06);
            min-width: 0;
        }

        .tarjeta-gasto small {
            display: block;
            color: #64748b;
            margin-bottom: 10px;
        }

        .tarjeta-gasto h2 {
            margin: 0;
            font-size: 23px;
            overflow-wrap: anywhere;
        }

        .texto-verde {
            color: #15803d;
        }

        .texto-rojo {
            color: #dc2626;
        }

        .texto-azul {
            color: #2563eb;
        }

        .tabla-contenedor {
            width: 100%;
            overflow-x: auto;
        }

        .tabla-reporte {
            width: 100%;
            border-collapse: collapse;
            min-width: 850px;
        }

        .tabla-reporte th,
        .tabla-reporte td {
            padding: 12px;
            border-bottom: 1px solid #e5e7eb;
            text-align: left;
            font-size: 13px;
            white-space: nowrap;
        }

        .tabla-reporte th {
            background: #f1f5f9;
            color: #334155;
        }

        .tabla-reporte tr:hover {
            background: #f8fafc;
        }

        .acciones-reporte {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }

        .btn-reporte {
            display: inline-block;
            padding: 11px 16px;
            background: #10213b;
            color: white;
            border-radius: 7px;
            text-decoration: none;
            font-weight: 600;
            font-size: 13px;
        }

        .btn-secundario {
            background: #e2e8f0;
            color: #334155;
        }

        .cuentas-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 15px;
        }

        .cuenta-card {
            padding: 18px;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            background: white;
        }

        .cuenta-card small {
            color: #64748b;
        }

        .cuenta-card h3 {
            margin: 10px 0 0;
        }

        .mensaje-vacio {
            text-align: center;
            padding: 20px;
            color: #64748b;
        }

        .seccion-reporte {
            background: white;
            padding: 20px;
            border-radius: 10px;
            margin-bottom: 20px;
        }

        .seccion-reporte h3 {
            margin-top: 0;
            margin-bottom: 18px;
        }

        @media(max-width: 700px) {

            .resumen-gastos {
                grid-template-columns: 1fr;
            }

            .seccion-reporte {
                padding: 15px;
            }

            .acciones-reporte {
                width: 100%;
            }

            .btn-reporte {
                text-align: center;
            }
        }

    </style>

</head>

<body>

<div class="contenedor">

    <?php require_once __DIR__ . "/../../includes/sidebar.php"; ?>

    <main class="contenido">

        <header class="topbar">

            <h2>Gastos del viaje</h2>

            <span>
                <?= escapar($_SESSION["nombre"] ?? "Usuario"); ?>
            </span>

        </header>

        <section class="seccion">

            <!-- INFORMACIÓN DEL VIAJE -->

            <div class="encabezado-reporte">

                <div>

                    <h2><?= escapar($viaje["destino"]); ?></h2>

                    <div class="informacion-viaje">

                        <div>
                            Ciudad:
                            <?= escapar($viaje["nombre_ciudad"] ?? "Sin ciudad"); ?>
                        </div>

                        <div>
                            Modalidad:
                            <?= escapar($viaje["modalidad"] ?? "Sin modalidad"); ?>
                        </div>

                        <div>
                            Salida:
                            <?= !empty($viaje["fecha_salida"])
                                ? date("d/m/Y", strtotime($viaje["fecha_salida"]))
                                : "Sin fecha"; ?>
                        </div>

                        <div>
                            Regreso:
                            <?= !empty($viaje["fecha_regreso"])
                                ? date("d/m/Y", strtotime($viaje["fecha_regreso"]))
                                : "Sin fecha"; ?>
                        </div>

                    </div>

                </div>

                <div class="acciones-reporte">

                    <a
                        href="../pagos_proveedores/listar.php?viaje_id=<?= (int)$viaje_id; ?>"
                        class="btn-reporte"
                    >
                        Gestionar pagos
                    </a>

                    <a
                        href="listar.php"
                        class="btn-reporte btn-secundario"
                    >
                        Volver a viajes
                    </a>

                </div>

            </div>

            <!-- RESUMEN -->

            <div class="resumen-gastos">

                <div class="tarjeta-gasto">

                    <small>Total de gastos</small>

                    <h2 class="texto-azul">
                        <?= dinero($total_gastos); ?>
                    </h2>

                </div>

                <div class="tarjeta-gasto">

                    <small>Pagado a proveedores</small>

                    <h2 class="texto-verde">
                        <?= dinero($total_pagado); ?>
                    </h2>

                </div>

                <div class="tarjeta-gasto">

                    <small>Pendiente por pagar</small>

                    <h2 class="texto-rojo">
                        <?= dinero($total_pendiente); ?>
                    </h2>

                </div>

            </div>

            <!-- DETALLE DE GASTOS -->

            <section class="seccion-reporte">

                <h3>Detalle de gastos (<?= $cantidad_gastos; ?>)</h3>

                <div class="tabla-contenedor">

                    <table class="tabla-reporte">

                        <thead>

                            <tr>
                                <th>Concepto</th>
                                <th>Tipo</th>
                                <th>Unidad de cobro</th>
                                <th>Proveedor</th>
                                <th>Cantidad</th>
                                <th>Personas</th>
                                <th>Total</th>
                                <th>Pagado</th>
                                <th>Pendiente</th>
                            </tr>

                        </thead>

                        <tbody>

                            <?php if ($gastos->num_rows > 0): ?>

                                <?php while ($gasto = $gastos->fetch_assoc()): ?>

                                    <?php

                                    $total = (float)$gasto["valor_total"];
                                    $pagado = (float)$gasto["total_pagado"];

                                    $pendiente = max(
                                        0,
                                        $total - $pagado
                                    );

                                    ?>

                                    <tr>

                                        <td>
                                            <?= escapar($gasto["concepto"]); ?>
                                        </td>

                                        <td>
                                            <?= escapar($gasto["tipo"]); ?>
                                        </td>

                                        <td>
                                            <?= escapar($gasto["unidad_cobro"]); ?>
                                        </td>

                                        <td>
                                            <?= escapar($gasto["proveedor"] ?? "Sin proveedor"); ?>
                                        </td>

                                        <td>
                                            <?= (int)$gasto["cantidad"]; ?>
                                        </td>

                                        <td>
                                            <?= (int)$gasto["personas"]; ?>
                                        </td>

                                        <td>
                                            <?= dinero($total); ?>
                                        </td>

                                        <td class="texto-verde">
                                            <?= dinero($pagado); ?>
                                        </td>

                                        <td class="texto-rojo">
                                            <?= dinero($pendiente); ?>
                                        </td>

                                    </tr>

                                <?php endwhile; ?>

                            <?php else: ?>

                                <tr>

                                    <td colspan="9" class="mensaje-vacio">
                                        No hay gastos registrados para este viaje.
                                    </td>

                                </tr>

                            <?php endif; ?>

                        </tbody>

                    </table>

                </div>

            </section>

            <!-- PAGOS POR CUENTA -->

            <section class="seccion-reporte">

                <h3>Pagos realizados por cuenta</h3>

                <div class="cuentas-grid">

                    <?php if ($cuentas->num_rows > 0): ?>

                        <?php while ($cuenta = $cuentas->fetch_assoc()): ?>

                            <div class="cuenta-card">

                                <small>
                                    <?= escapar($cuenta["nombre"]); ?>
                                </small>

                                <h3>
                                    <?= dinero($cuenta["total"]); ?>
                                </h3>

                            </div>

                        <?php endwhile; ?>

                    <?php else: ?>

                        <p class="mensaje-vacio">
                            No hay pagos registrados por cuenta.
                        </p>

                    <?php endif; ?>

                </div>

            </section>

        </section>

    </main>

</div>

</body>
</html>

<?php

$stmt_gastos->close();
$stmt_cuentas->close();

$conexion->close();

?>
