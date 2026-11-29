
<?php

require_once __DIR__ . "/../../includes/seguridad.php";
require_once __DIR__ . "/../../conexion.php";

verificar_sesion();

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$viaje_id = filter_input(INPUT_GET, "viaje_id", FILTER_VALIDATE_INT);

if (!$viaje_id || $viaje_id <= 0) {
    header("Location: ../viajes/listar.php");
    exit;
}

/* CONSULTAR VIAJE */

$stmt = $conexion->prepare("
    SELECT id, destino, fecha_salida
    FROM viajes
    WHERE id = ?
    LIMIT 1
");
$stmt->bind_param("i", $viaje_id);
$stmt->execute();
$viaje = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$viaje) {
    header("Location: ../viajes/listar.php");
    exit;
}

/* CONSULTAR GASTOS Y PAGOS */

$stmt = $conexion->prepare("
    SELECT
        g.id,
        g.concepto,
        g.tipo,
        g.valor_total,
        COALESCE(p.total_pagado, 0) AS total_pagado
    FROM gastos_viaje g
    LEFT JOIN (
        SELECT gasto_id, SUM(valor) AS total_pagado
        FROM pagos_proveedores
        GROUP BY gasto_id
    ) p ON p.gasto_id = g.id
    WHERE g.viaje_id = ?
    ORDER BY g.id DESC
");

$stmt->bind_param("i", $viaje_id);
$stmt->execute();
$gastos = $stmt->get_result();

$total_gastos = 0;
$total_pagado = 0;
$total_pendiente = 0;

$filas = [];

while ($gasto = $gastos->fetch_assoc()) {
    $gasto["valor_total"] = (float)$gasto["valor_total"];
    $gasto["total_pagado"] = (float)$gasto["total_pagado"];
    $gasto["pendiente"] = max(
        0,
        $gasto["valor_total"] - $gasto["total_pagado"]
    );

    $total_gastos += $gasto["valor_total"];
    $total_pagado += $gasto["total_pagado"];
    $total_pendiente += $gasto["pendiente"];

    $filas[] = $gasto;
}

$stmt->close();

function dinero($valor) {
    return "$" . number_format((float)$valor, 0, ",", ".");
}

?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pagos a proveedores</title>
    <link rel="stylesheet" href="../../assets/css/estilos.css">

    <style>
        .resumen {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(190px, 1fr));
            gap: 15px;
            margin: 20px 0;
        }

        .tarjeta {
            background: white;
            padding: 20px;
            border-radius: 10px;
            box-shadow: 0 2px 8px rgba(0,0,0,.05);
        }

        .tarjeta small {
            display: block;
            color: #64748b;
            margin-bottom: 9px;
        }

        .tarjeta h2 {
            margin: 0;
            font-size: 22px;
        }

        .azul { color: #2563eb; }
        .verde { color: #15803d; }
        .rojo { color: #dc2626; }

        .tabla {
            width: 100%;
            border-collapse: collapse;
            min-width: 750px;
        }

        .tabla th, .tabla td {
            padding: 12px;
            border-bottom: 1px solid #e5e7eb;
            text-align: left;
            font-size: 13px;
        }

        .tabla th {
            background: #f1f5f9;
            white-space: nowrap;
        }

        .btn {
            display: inline-block;
            padding: 9px 13px;
            border-radius: 6px;
            text-decoration: none;
            font-size: 13px;
            font-weight: 600;
            border: none;
            cursor: pointer;
        }

        .btn-pagar {
            background: #10213b;
            color: white;
        }

        .btn-volver {
            background: #e2e8f0;
            color: #334155;
        }

        .estado-pagado {
            color: #15803d;
            font-weight: 700;
        }

        .vacio {
            text-align: center;
            padding: 25px;
            color: #64748b;
        }
    </style>
</head>

<body>

<div class="contenedor">

    <?php require_once __DIR__ . "/../../includes/sidebar.php"; ?>

    <main class="contenido">

        <header class="topbar">
            <h2>Pagos a proveedores</h2>
            <span><?= htmlspecialchars($_SESSION["nombre"] ?? "Usuario") ?></span>
        </header>

        <section class="seccion">

            <h2><?= htmlspecialchars($viaje["destino"]) ?></h2>

            <p>
                Control de pagos de los gastos registrados para este viaje.
            </p>

            <div class="resumen">

                <div class="tarjeta">
                    <small>Total de gastos</small>
                    <h2 class="azul"><?= dinero($total_gastos) ?></h2>
                </div>

                <div class="tarjeta">
                    <small>Total pagado</small>
                    <h2 class="verde"><?= dinero($total_pagado) ?></h2>
                </div>

                <div class="tarjeta">
                    <small>Total pendiente</small>
                    <h2 class="rojo"><?= dinero($total_pendiente) ?></h2>
                </div>

            </div>

            <div style="margin-bottom:20px;">
                <a class="btn btn-volver"
                   href="../viajes/gastos.php?viaje_id=<?= (int)$viaje_id ?>">
                    ← Volver al reporte de gastos
                </a>
            </div>

            <div class="tabla-contenedor">

                <table class="tabla">
                    <thead>
                        <tr>
                            <th>Concepto</th>
                            <th>Tipo</th>
                            <th>Valor del gasto</th>
                            <th>Pagado</th>
                            <th>Pendiente</th>
                            <th>Acción</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if (!empty($filas)): ?>

                        <?php foreach ($filas as $gasto): ?>

                            <tr>
                                <td><?= htmlspecialchars($gasto["concepto"]) ?></td>

                                <td><?= htmlspecialchars($gasto["tipo"] ?? "") ?></td>

                                <td><?= dinero($gasto["valor_total"]) ?></td>

                                <td class="verde">
                                    <?= dinero($gasto["total_pagado"]) ?>
                                </td>

                                <td class="rojo">
                                    <?= dinero($gasto["pendiente"]) ?>
                                </td>

                                <td>
                                    <?php if ($gasto["pendiente"] > 0): ?>
                                        <a class="btn btn-pagar"
                                           href="registrar.php?gasto_id=<?= (int)$gasto["id"] ?>">
                                            Registrar pago
                                        </a>
                                    <?php else: ?>
                                        <span class="estado-pagado">Pagado</span>
                                    <?php endif; ?>
                                </td>
                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="6" class="vacio">
                                Todavía no hay gastos registrados para este viaje.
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
