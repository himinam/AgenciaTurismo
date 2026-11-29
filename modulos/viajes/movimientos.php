
<?php
require_once "../../includes/seguridad.php";
require_once "../../conexion.php";

verificar_sesion();

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

/* =========================================
   VALIDAR VIAJE
========================================= */

$viaje_id = filter_input(INPUT_GET, "viaje_id", FILTER_VALIDATE_INT);

if (!$viaje_id || $viaje_id <= 0) {
    header("Location: listar.php");
    exit;
}

/* =========================================
   CONSULTAR VIAJE
========================================= */

$stmt = $conexion->prepare("
    SELECT id, destino, modalidad, fecha_salida
    FROM viajes
    WHERE id = ?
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
   RESUMEN POR CUENTA
========================================= */

$sql_cuentas = "
    SELECT
        c.id,
        c.nombre,

        COALESCE(SUM(
            CASE
                WHEN m.tipo = 'Ingreso' THEN m.valor
                ELSE 0
            END
        ), 0) AS total_ingresos,

        COALESCE(SUM(
            CASE
                WHEN m.tipo = 'Egreso' THEN m.valor
                ELSE 0
            END
        ), 0) AS total_egresos

    FROM cuentas c

    LEFT JOIN (

        SELECT
            pp.cuenta_id,
            'Ingreso' AS tipo,
            pp.valor
        FROM pagos_pasajeros pp
        INNER JOIN pasajeros p
            ON p.id = pp.pasajero_id
        WHERE p.viaje_id = ?
          AND p.estado = 'inscrito'

        UNION ALL

        SELECT
            pg.cuenta_id,
            'Egreso' AS tipo,
            pg.valor
        FROM pagos_proveedores pg
        INNER JOIN gastos_viaje g
            ON g.id = pg.gasto_id
        WHERE g.viaje_id = ?

    ) m ON m.cuenta_id = c.id

    WHERE c.estado = 1

    GROUP BY c.id, c.nombre

    ORDER BY c.id ASC
";

$stmt_cuentas = $conexion->prepare($sql_cuentas);
$stmt_cuentas->bind_param("ii", $viaje_id, $viaje_id);
$stmt_cuentas->execute();

$cuentas = $stmt_cuentas->get_result();

/* =========================================
   MOVIMIENTOS DETALLADOS
========================================= */

$sql_movimientos = "

    SELECT *
    FROM (

        SELECT
            pp.id AS movimiento_id,
            pp.fecha_pago AS fecha,
            'Ingreso' AS tipo,
            p.nombre AS tercero,
            CONCAT('Abono de pasajero - ', p.nombre) AS concepto,
            c.nombre AS cuenta,
            pp.valor AS valor

        FROM pagos_pasajeros pp

        INNER JOIN pasajeros p
            ON p.id = pp.pasajero_id

        INNER JOIN cuentas c
            ON c.id = pp.cuenta_id

        WHERE p.viaje_id = ?
          AND p.estado = 'inscrito'

        UNION ALL

        SELECT
            pg.id AS movimiento_id,
            pg.fecha_pago AS fecha,
            'Egreso' AS tipo,
            COALESCE(pr.nombre, 'Sin proveedor') AS tercero,
            CONCAT('Pago de gasto - ', g.concepto) AS concepto,
            c.nombre AS cuenta,
            pg.valor AS valor

        FROM pagos_proveedores pg

        INNER JOIN gastos_viaje g
            ON g.id = pg.gasto_id

        LEFT JOIN proveedores pr
            ON pr.id = g.proveedor_id

        INNER JOIN cuentas c
            ON c.id = pg.cuenta_id

        WHERE g.viaje_id = ?

    ) movimientos

    ORDER BY fecha DESC, movimiento_id DESC
";

$stmt_movimientos = $conexion->prepare($sql_movimientos);
$stmt_movimientos->bind_param("ii", $viaje_id, $viaje_id);
$stmt_movimientos->execute();

$movimientos = $stmt_movimientos->get_result();

/* =========================================
   TOTALES GENERALES
========================================= */

$total_ingresos = 0;
$total_egresos = 0;

foreach ($cuentas as $cuenta) {
    $total_ingresos += (float)$cuenta["total_ingresos"];
    $total_egresos += (float)$cuenta["total_egresos"];
}

$cuentas->data_seek(0);

$saldo_neto = $total_ingresos - $total_egresos;

function dinero($valor) {
    return "$" . number_format((float)$valor, 0, ",", ".");
}
?>

<!DOCTYPE html>
<html lang="es">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Movimientos de dinero</title>

    <link rel="stylesheet" href="../../assets/css/estilos.css">

    <style>

        .encabezado {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
            margin-bottom: 20px;
        }

        .resumen {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(190px, 1fr));
            gap: 15px;
            margin-bottom: 25px;
        }

        .tarjeta-movimiento {
            background: white;
            padding: 20px;
            border-radius: 10px;
            box-shadow: 0 2px 8px rgba(0,0,0,.06);
        }

        .tarjeta-movimiento small {
            display: block;
            color: #64748b;
            margin-bottom: 10px;
        }

        .tarjeta-movimiento h2 {
            margin: 0;
            font-size: 23px;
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

        .cuentas {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 15px;
        }

        .cuenta {
            background: white;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            padding: 18px;
        }

        .cuenta h3 {
            margin-top: 0;
            color: #1e293b;
        }

        .cuenta p {
            margin: 8px 0;
            font-size: 14px;
        }

        .saldo-cuenta {
            border-top: 1px solid #e2e8f0;
            padding-top: 10px;
            margin-top: 10px;
            font-weight: bold;
        }

        .tabla-movimientos {
            width: 100%;
            min-width: 850px;
            border-collapse: collapse;
        }

        .tabla-movimientos th,
        .tabla-movimientos td {
            padding: 12px;
            border-bottom: 1px solid #e2e8f0;
            text-align: left;
            font-size: 13px;
        }

        .tabla-movimientos th {
            background: #f1f5f9;
            color: #334155;
        }

        .tipo-ingreso {
            color: #15803d;
            font-weight: bold;
        }

        .tipo-egreso {
            color: #dc2626;
            font-weight: bold;
        }

        .btn-volver {
            display: inline-block;
            padding: 10px 15px;
            border-radius: 6px;
            background: #e2e8f0;
            color: #334155;
            text-decoration: none;
            font-size: 13px;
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
            }

            body {
                background: white !important;
            }
        }

    </style>

</head>

<body>

<div class="contenedor">

 <?php require_once __DIR__ . "/../../includes/sidebar.php"; ?>

    <main class="contenido">

        <header class="topbar">

            <h2>Movimientos de dinero</h2>

            <span>
                <?= htmlspecialchars($_SESSION["nombre"] ?? "") ?>
            </span>

        </header>

        <div class="encabezado">

            <div>

                <h2>
                    <?= htmlspecialchars($viaje["destino"]) ?>
                </h2>

                <p>
                    <?= htmlspecialchars($viaje["modalidad"] ?? "") ?>
                    |
                    Salida:
                    <?= date("d/m/Y", strtotime($viaje["fecha_salida"])) ?>
                </p>

            </div>

            <div class="no-imprimir">

                <a href="listar.php" class="btn-volver">
                    ← Volver a viajes
                </a>

                <button type="button" onclick="window.print()">
                    Imprimir
                </button>

            </div>

        </div>

        <!-- RESUMEN GENERAL -->

        <section class="resumen">

            <div class="tarjeta-movimiento">

                <small>Total de ingresos</small>

                <h2 class="verde">
                    <?= dinero($total_ingresos) ?>
                </h2>

            </div>

            <div class="tarjeta-movimiento">

                <small>Total de egresos</small>

                <h2 class="rojo">
                    <?= dinero($total_egresos) ?>
                </h2>

            </div>

            <div class="tarjeta-movimiento">

                <small>Saldo neto de movimientos</small>

                <h2 class="<?= $saldo_neto >= 0 ? 'azul' : 'rojo' ?>">
                    <?= dinero($saldo_neto) ?>
                </h2>

            </div>

        </section>

        <!-- SALDOS POR CUENTA -->

        <section class="seccion">

            <h3>Resumen por cuenta</h3>

            <div class="cuentas">

                <?php while ($cuenta = $cuentas->fetch_assoc()): ?>

                    <?php
                    $ingresos_cuenta = (float)$cuenta["total_ingresos"];
                    $egresos_cuenta = (float)$cuenta["total_egresos"];
                    $saldo_cuenta = $ingresos_cuenta - $egresos_cuenta;
                    ?>

                    <div class="cuenta">

                        <h3>
                            <?= htmlspecialchars($cuenta["nombre"]) ?>
                        </h3>

                        <p class="verde">
                            Ingresos:
                            <strong>
                                <?= dinero($ingresos_cuenta) ?>
                            </strong>
                        </p>

                        <p class="rojo">
                            Egresos:
                            <strong>
                                <?= dinero($egresos_cuenta) ?>
                            </strong>
                        </p>

                        <p class="saldo-cuenta">
                            Saldo neto:
                            <span class="<?= $saldo_cuenta >= 0 ? 'azul' : 'rojo' ?>">
                                <?= dinero($saldo_cuenta) ?>
                            </span>
                        </p>

                    </div>

                <?php endwhile; ?>

            </div>

        </section>

        <!-- HISTORIAL DE MOVIMIENTOS -->

        <section class="seccion">

            <h3>Historial de movimientos</h3>

            <div class="tabla-contenedor">

                <table class="tabla-movimientos">

                    <thead>

                        <tr>
                            <th>Fecha</th>
                            <th>Tipo</th>
                            <th>Concepto</th>
                            <th>Persona / Proveedor</th>
                            <th>Cuenta</th>
                            <th>Valor</th>
                        </tr>

                    </thead>

                    <tbody>

                        <?php if ($movimientos->num_rows > 0): ?>

                            <?php while ($movimiento = $movimientos->fetch_assoc()): ?>

                                <tr>

                                    <td>
                                        <?= date("d/m/Y h:i A", strtotime($movimiento["fecha"])) ?>
                                    </td>

                                    <td>

                                        <?php if ($movimiento["tipo"] === "Ingreso"): ?>

                                            <span class="tipo-ingreso">
                                                Ingreso
                                            </span>

                                        <?php else: ?>

                                            <span class="tipo-egreso">
                                                Egreso
                                            </span>

                                        <?php endif; ?>

                                    </td>

                                    <td>
                                        <?= htmlspecialchars($movimiento["concepto"]) ?>
                                    </td>

                                    <td>
                                        <?= htmlspecialchars($movimiento["tercero"]) ?>
                                    </td>

                                    <td>
                                        <?= htmlspecialchars($movimiento["cuenta"]) ?>
                                    </td>

                                    <td class="<?= $movimiento["tipo"] === "Ingreso" ? 'verde' : 'rojo' ?>">

                                        <?= $movimiento["tipo"] === "Ingreso" ? "+" : "-" ?>

                                        <?= dinero($movimiento["valor"]) ?>

                                    </td>

                                </tr>

                            <?php endwhile; ?>

                        <?php else: ?>

                            <tr>

                                <td colspan="6">
                                    No hay movimientos registrados para este viaje.
                                </td>

                            </tr>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </section>

        <p style="font-size:12px;color:#64748b;margin-top:20px;">
            Este reporte muestra los movimientos registrados en los pagos
            de pasajeros y proveedores. El saldo neto es un cálculo de esos
            movimientos, no una consulta del saldo real de las cuentas bancarias.
        </p>

    </main>

</div>

</body>
</html>

<?php
$stmt_movimientos->close();
$stmt_cuentas->close();
?>
