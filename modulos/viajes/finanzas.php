
<?php

require_once __DIR__ . "/../../includes/seguridad.php";
require_once __DIR__ . "/../../conexion.php";

verificar_sesion();

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

/* VALIDAR VIAJE */

$viaje_id = filter_input(INPUT_GET, "viaje_id", FILTER_VALIDATE_INT);

if (!$viaje_id || $viaje_id <= 0) {
    header("Location: listar.php");
    exit;
}

/* INFORMACIÓN DEL VIAJE */

$sql = "SELECT
            v.id,
            v.destino,
            v.modalidad,
            v.fecha_salida,
            v.fecha_regreso,
            v.estado,
            c.nombre AS nombre_ciudad
        FROM viajes v
        LEFT JOIN ciudades c ON c.id = v.ciudad_id
        WHERE v.id = ?";

$stmt = $conexion->prepare($sql);
$stmt->bind_param("i", $viaje_id);
$stmt->execute();

$viaje = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$viaje) {
    header("Location: listar.php");
    exit;
}

/* INGRESOS DE PASAJEROS */

$sql = "SELECT
            COUNT(p.id) AS cantidad_pasajeros,
            COALESCE(SUM(p.cantidad_ninos), 0) AS cantidad_ninos,
            COALESCE(SUM(p.total_seguro_ninos), 0) AS total_seguros_ninos,
            COALESCE(SUM(p.precio_venta), 0) AS total_ventas,
            COALESCE(SUM(pp.total_pagado), 0) AS total_recibido
        FROM pasajeros p
        LEFT JOIN (
            SELECT pasajero_id, SUM(valor) AS total_pagado
            FROM pagos_pasajeros
            GROUP BY pasajero_id
        ) pp ON pp.pasajero_id = p.id
        WHERE p.viaje_id = ?
          AND p.estado = 'inscrito'";

$stmt = $conexion->prepare($sql);
$stmt->bind_param("i", $viaje_id);
$stmt->execute();

$ingresos = $stmt->get_result()->fetch_assoc();
$stmt->close();

$cantidad_pasajeros = (int) $ingresos["cantidad_pasajeros"];
$cantidad_ninos = (int) $ingresos["cantidad_ninos"];
$total_seguros_ninos = (float) $ingresos["total_seguros_ninos"];
$total_ventas = (float) $ingresos["total_ventas"];
$total_recibido = (float) $ingresos["total_recibido"];

$por_cobrar = max(0, $total_ventas - $total_recibido);

/* GASTOS Y PAGOS A PROVEEDORES */

$sql = "SELECT
            COUNT(g.id) AS cantidad_gastos,
            COALESCE(SUM(g.valor_total), 0) AS total_gastos,
            COALESCE(SUM(pg.total_pagado), 0) AS total_pagado
        FROM gastos_viaje g
        LEFT JOIN (
            SELECT gasto_id, SUM(valor) AS total_pagado
            FROM pagos_proveedores
            GROUP BY gasto_id
        ) pg ON pg.gasto_id = g.id
        WHERE g.viaje_id = ?";

$stmt = $conexion->prepare($sql);
$stmt->bind_param("i", $viaje_id);
$stmt->execute();

$egresos = $stmt->get_result()->fetch_assoc();
$stmt->close();

$cantidad_gastos = (int) $egresos["cantidad_gastos"];
$total_gastos = (float) $egresos["total_gastos"];
$total_pagado_proveedores = (float) $egresos["total_pagado"];

$por_pagar = max(0, $total_gastos - $total_pagado_proveedores);

/* RESULTADO DEL VIAJE */

$ganancia_estimada = $total_ventas - $total_gastos;

/* MOVIMIENTOS POR CUENTA */

$sql = "SELECT
            c.id,
            c.nombre,
            COALESCE(ing.total_ingresos, 0) AS total_ingresos,
            COALESCE(egr.total_egresos, 0) AS total_egresos
        FROM cuentas c
        LEFT JOIN (
            SELECT
                pp.cuenta_id,
                SUM(pp.valor) AS total_ingresos
            FROM pagos_pasajeros pp
            INNER JOIN pasajeros p ON p.id = pp.pasajero_id
            WHERE p.viaje_id = ?
              AND p.estado = 'inscrito'
            GROUP BY pp.cuenta_id
        ) ing ON ing.cuenta_id = c.id
        LEFT JOIN (
            SELECT
                pg.cuenta_id,
                SUM(pg.valor) AS total_egresos
            FROM pagos_proveedores pg
            INNER JOIN gastos_viaje g ON g.id = pg.gasto_id
            WHERE g.viaje_id = ?
            GROUP BY pg.cuenta_id
        ) egr ON egr.cuenta_id = c.id
        ORDER BY c.id ASC";

$stmt = $conexion->prepare($sql);
$stmt->bind_param("ii", $viaje_id, $viaje_id);
$stmt->execute();

$resultado = $stmt->get_result();
$cuentas = [];

while ($cuenta = $resultado->fetch_assoc()) {

    $cuenta["total_ingresos"] = (float) $cuenta["total_ingresos"];
    $cuenta["total_egresos"] = (float) $cuenta["total_egresos"];

    $cuenta["saldo"] = $cuenta["total_ingresos"] - $cuenta["total_egresos"];

    $cuentas[] = $cuenta;
}

$stmt->close();

/* FORMATO */

function pesos($valor) {
    return "$" . number_format((float) $valor, 0, ",", ".");
}

function fechaBonita($fecha) {
    return $fecha
        ? date("d/m/Y", strtotime($fecha))
        : "No definida";
}

$total_ingresos_cuentas = array_sum(array_column($cuentas, "total_ingresos"));
$total_egresos_cuentas = array_sum(array_column($cuentas, "total_egresos"));
$saldo_cuentas = $total_ingresos_cuentas - $total_egresos_cuentas;

?>

<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Control financiero del viaje</title>

    <link rel="stylesheet" href="../../assets/css/estilos.css">

    <style>
        .encabezado-viaje {
            background: #10213b;
            color: white;
            padding: 25px;
            border-radius: 12px;
            margin: 20px 0;
        }

        .encabezado-viaje h2 {
            margin: 0 0 12px;
        }

        .detalles-viaje {
            display: flex;
            flex-wrap: wrap;
            gap: 15px 22px;
            color: #dce6f3;
            font-size: 14px;
        }

        .acciones-financieras {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin: 20px 0;
        }

        .btn-financiero {
            display: inline-block;
            padding: 11px 17px;
            border-radius: 7px;
            background: #10213b;
            color: white;
            text-decoration: none;
            font-weight: 600;
        }

        .btn-secundario {
            background: #e9edf3;
            color: #26364d;
        }

        .resumen-financiero {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 18px;
            margin: 20px 0;
        }

        .tarjeta-financiera {
            background: white;
            border-radius: 12px;
            padding: 21px;
            box-shadow: 0 3px 12px rgba(0,0,0,0.05);
        }

        .tarjeta-financiera .titulo {
            color: #64748b;
            font-size: 13px;
        }

        .tarjeta-financiera h2 {
            color: #10213b;
            font-size: 24px;
            margin: 12px 0 5px;
        }

        .tarjeta-financiera small {
            color: #64748b;
        }

        .verde {
            color: #15803d !important;
        }

        .rojo {
            color: #dc2626 !important;
        }

        .azul {
            color: #2563eb !important;
        }

        .seccion-financiera {
            background: white;
            padding: 23px;
            border-radius: 12px;
            margin: 22px 0;
        }

        .seccion-financiera h2 {
            margin-top: 0;
            color: #10213b;
        }

        .tabla-responsive {
            overflow-x: auto;
        }

        .tabla-financiera {
            width: 100%;
            border-collapse: collapse;
            min-width: 600px;
        }

        .tabla-financiera th,
        .tabla-financiera td {
            padding: 14px;
            border-bottom: 1px solid #e5e7eb;
            text-align: left;
        }

        .tabla-financiera th {
            background: #f3f6fa;
            color: #334155;
        }

        @media(max-width: 900px) {
            .resumen-financiero {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media(max-width: 600px) {
            .resumen-financiero {
                grid-template-columns: 1fr;
            }

            .detalles-viaje {
                flex-direction: column;
                gap: 10px;
            }

            .seccion-financiera {
                padding: 16px;
            }
        }
    </style>
</head>

<body>

<div class="contenedor">

    <?php require_once __DIR__ . "/../../includes/sidebar.php"; ?>

    <main class="contenido">

        <header class="topbar">
            <h2>Control financiero</h2>

            <span>
                <?php echo htmlspecialchars($_SESSION["nombre"] ?? "Usuario"); ?>
            </span>
        </header>

        <section class="seccion">

            <div class="encabezado-viaje">

                <h2>
                    ✈ <?php echo htmlspecialchars($viaje["destino"]); ?>
                </h2>

                <div class="detalles-viaje">

                    <span>
                        <strong>Ciudad:</strong>
                        <?php echo htmlspecialchars($viaje["nombre_ciudad"] ?? "Sin ciudad asignada"); ?>
                    </span>

                    <span>
                        <strong>Modalidad:</strong>
                        <?php echo htmlspecialchars($viaje["modalidad"] ?: "No definida"); ?>
                    </span>

                    <span>
                        <strong>Salida:</strong>
                        <?php echo fechaBonita($viaje["fecha_salida"]); ?>
                    </span>

                    <span>
                        <strong>Regreso:</strong>
                        <?php echo fechaBonita($viaje["fecha_regreso"]); ?>
                    </span>

                    <span>
                        <strong>Estado:</strong>
                        <?php echo htmlspecialchars(ucfirst(str_replace("_", " ", $viaje["estado"]))); ?>
                    </span>

                </div>
            </div>

            <div class="acciones-financieras">

                <a class="btn-financiero"
                   href="../pasajeros/listar.php?viaje_id=<?php echo $viaje_id; ?>">
                    Ver pasajeros
                </a>

                <a class="btn-financiero"
                   href="../gastos/listar.php?viaje_id=<?php echo $viaje_id; ?>">
                    Ver gastos
                </a>

                <a class="btn-financiero btn-secundario"
                   href="listar.php">
                    Volver a viajes
                </a>

            </div>

            <h2>Resumen financiero del viaje</h2>

            <div class="resumen-financiero">

                <div class="tarjeta-financiera">
                    <span class="titulo">Total de ventas</span>
                    <h2><?php echo pesos($total_ventas); ?></h2>
                    <small>
                        <?php echo $cantidad_pasajeros; ?> pasajeros inscritos.
                        <?php echo $cantidad_ninos; ?> niños.
                        <br>
                        Seguros de niños: <?php echo pesos($total_seguros_ninos); ?>
                    </small>
                </div>

                <div class="tarjeta-financiera">
                    <span class="titulo">Dinero recibido</span>
                    <h2 class="verde"><?php echo pesos($total_recibido); ?></h2>
                    <small>Pagos registrados de pasajeros</small>
                </div>

                <div class="tarjeta-financiera">
                    <span class="titulo">Pendiente por cobrar</span>
                    <h2 class="rojo"><?php echo pesos($por_cobrar); ?></h2>
                    <small>Saldo pendiente de pasajeros</small>
                </div>

                <div class="tarjeta-financiera">
                    <span class="titulo">Total de gastos</span>
                    <h2><?php echo pesos($total_gastos); ?></h2>
                    <small><?php echo $cantidad_gastos; ?> gastos registrados</small>
                </div>

                <div class="tarjeta-financiera">
                    <span class="titulo">Pagado a proveedores</span>
                    <h2 class="azul"><?php echo pesos($total_pagado_proveedores); ?></h2>
                    <small>Pagos realizados</small>
                </div>

                <div class="tarjeta-financiera">
                    <span class="titulo">Pendiente por pagar</span>
                    <h2 class="rojo"><?php echo pesos($por_pagar); ?></h2>
                    <small>Saldo pendiente a proveedores</small>
                </div>

                <div class="tarjeta-financiera">
                    <span class="titulo">Ganancia estimada</span>
                    <h2 class="<?php echo $ganancia_estimada >= 0 ? 'verde' : 'rojo'; ?>">
                        <?php echo pesos($ganancia_estimada); ?>
                    </h2>
                    <small>Ventas menos gastos</small>
                </div>

            </div>

            <div class="seccion-financiera">

                <h2>Movimientos por cuenta</h2>

                <div class="tabla-responsive">

                    <table class="tabla-financiera">

                        <thead>
                            <tr>
                                <th>Cuenta</th>
                                <th>Ingresos recibidos</th>
                                <th>Pagos realizados</th>
                                <th>Saldo neto</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php if (!empty($cuentas)): ?>

                                <?php foreach ($cuentas as $cuenta): ?>

                                    <tr>
                                        <td>
                                            <strong>
                                                <?php echo htmlspecialchars($cuenta["nombre"]); ?>
                                            </strong>
                                        </td>

                                        <td class="verde">
                                            <?php echo pesos($cuenta["total_ingresos"]); ?>
                                        </td>

                                        <td class="rojo">
                                            <?php echo pesos($cuenta["total_egresos"]); ?>
                                        </td>

                                        <td class="<?php echo $cuenta["saldo"] >= 0 ? 'verde' : 'rojo'; ?>">
                                            <strong>
                                                <?php echo pesos($cuenta["saldo"]); ?>
                                            </strong>
                                        </td>
                                    </tr>

                                <?php endforeach; ?>

                            <?php else: ?>

                                <tr>
                                    <td colspan="4">No hay cuentas registradas.</td>
                                </tr>

                            <?php endif; ?>

                        </tbody>

                        <tfoot>
                            <tr>
                                <th>Total</th>
                                <th><?php echo pesos($total_ingresos_cuentas); ?></th>
                                <th><?php echo pesos($total_egresos_cuentas); ?></th>
                                <th><?php echo pesos($saldo_cuentas); ?></th>
                            </tr>
                        </tfoot>

                    </table>

                </div>

            </div>

        </section>

    </main>

</div>

</body>
</html>

<?php
$conexion->close();
?>
