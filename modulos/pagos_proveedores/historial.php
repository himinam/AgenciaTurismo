
<?php

require_once __DIR__ . "/../../includes/seguridad.php";
require_once __DIR__ . "/../../conexion.php";

verificar_sesion();

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

function escapar($valor) {
    return htmlspecialchars((string)$valor, ENT_QUOTES, "UTF-8");
}

function pesos($valor) {
    return "$" . number_format((float)$valor, 0, ",", ".");
}

$gasto_id = filter_input(INPUT_GET, "gasto_id", FILTER_VALIDATE_INT);

if (!$gasto_id || $gasto_id <= 0) {
    header("Location: ../viajes/listar.php");
    exit;
}

/* CONSULTAR GASTO */

$stmt = $conexion->prepare("
    SELECT
        g.id,
        g.viaje_id,
        g.concepto,
        g.tipo,
        g.valor_total,
        v.destino,
        p.nombre AS proveedor
    FROM gastos_viaje g
    INNER JOIN viajes v
        ON v.id = g.viaje_id
    LEFT JOIN proveedores p
        ON p.id = g.proveedor_id
    WHERE g.id = ?
    LIMIT 1
");

$stmt->bind_param("i", $gasto_id);
$stmt->execute();

$gasto = $stmt->get_result()->fetch_assoc();

$stmt->close();

if (!$gasto) {
    header("Location: ../viajes/listar.php");
    exit;
}

/* CONSULTAR HISTORIAL */

$stmt = $conexion->prepare("
    SELECT
        pp.id,
        pp.valor,
        pp.fecha_pago,
        pp.referencia,
        pp.observaciones,
        c.nombre AS cuenta
    FROM pagos_proveedores pp
    INNER JOIN cuentas c
        ON c.id = pp.cuenta_id
    WHERE pp.gasto_id = ?
    ORDER BY pp.fecha_pago DESC, pp.id DESC
");

$stmt->bind_param("i", $gasto_id);
$stmt->execute();

$resultado = $stmt->get_result();

$pagos = [];
$total_pagado = 0;

while ($pago = $resultado->fetch_assoc()) {

    $pago["valor"] = (float)$pago["valor"];

    $total_pagado += $pago["valor"];

    $pagos[] = $pago;
}

$stmt->close();

$total_gasto = (float)$gasto["valor_total"];
$pendiente = max(0, $total_gasto - $total_pagado);

?>

<!DOCTYPE html>
<html lang="es">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Historial de pagos</title>

<link rel="stylesheet" href="../../assets/css/estilos.css">

<style>

.contenido-historial {
    background: white;
    padding: 25px;
    border-radius: 12px;
}

.resumen {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 15px;
    margin: 22px 0;
}

.tarjeta {
    background: #f3f6fa;
    padding: 18px;
    border-radius: 9px;
}

.tarjeta span {
    display: block;
    font-size: 13px;
    color: #64748b;
    margin-bottom: 8px;
}

.tarjeta strong {
    color: #10213b;
    font-size: 21px;
}

.tabla-contenedor {
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 750px;
}

th, td {
    padding: 13px;
    text-align: left;
    border-bottom: 1px solid #e5e7eb;
}

th {
    background: #f3f6fa;
    color: #26364d;
}

.vacio {
    padding: 25px;
    background: #f8fafc;
    text-align: center;
    color: #64748b;
    border-radius: 8px;
}

.botones {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
    margin-bottom: 20px;
}

.btn {
    display: inline-block;
    padding: 10px 15px;
    border-radius: 7px;
    text-decoration: none;
    font-weight: 600;
    font-size: 13px;
}

.btn-volver {
    background: #e9edf3;
    color: #26364d;
}

.btn-pagar {
    background: #10213b;
    color: white;
}

@media(max-width:800px) {
    .resumen {
        grid-template-columns: 1fr;
    }
}

</style>

</head>

<body>

<div class="contenedor">

    <?php require_once __DIR__ . "/../../includes/sidebar.php"; ?>

    <main class="contenido">

        <header class="topbar">

            <h2>Historial de pagos</h2>

            <span>
                <?= escapar($_SESSION["nombre"] ?? "Usuario"); ?>
            </span>

        </header>

        <section class="seccion">

            <div class="contenido-historial">

                <div class="botones">

                    <a
                        href="listar.php?viaje_id=<?= (int)$gasto["viaje_id"] ?>"
                        class="btn btn-volver"
                    >
                        ← Volver a pagos del viaje
                    </a>

                    <?php if ($pendiente > 0): ?>

                        <a
                            href="registrar.php?gasto_id=<?= $gasto_id ?>"
                            class="btn btn-pagar"
                        >
                            + Registrar pago
                        </a>

                    <?php endif; ?>

                </div>

                <h2>Detalle del gasto</h2>

                <p>
                    <strong>Destino:</strong>
                    <?= escapar($gasto["destino"]); ?>
                </p>

                <p>
                    <strong>Proveedor:</strong>
                    <?= escapar($gasto["proveedor"] ?: "Sin proveedor"); ?>
                </p>

                <p>
                    <strong>Concepto:</strong>
                    <?= escapar($gasto["concepto"]); ?>
                </p>

                <div class="resumen">

                    <div class="tarjeta">
                        <span>Valor del gasto</span>
                        <strong><?= pesos($total_gasto); ?></strong>
                    </div>

                    <div class="tarjeta">
                        <span>Total abonado</span>
                        <strong><?= pesos($total_pagado); ?></strong>
                    </div>

                    <div class="tarjeta">
                        <span>Saldo pendiente</span>
                        <strong><?= pesos($pendiente); ?></strong>
                    </div>

                </div>

                <h3>Movimientos registrados</h3>

                <?php if (empty($pagos)): ?>

                    <div class="vacio">
                        Todavía no se han registrado pagos para este gasto.
                    </div>

                <?php else: ?>

                    <div class="tabla-contenedor">

                        <table>

                            <thead>
                                <tr>
                                    <th>Fecha</th>
                                    <th>Cuenta</th>
                                    <th>Valor</th>
                                    <th>Referencia</th>
                                    <th>Observaciones</th>
                                </tr>
                            </thead>

                            <tbody>

                            <?php foreach ($pagos as $pago): ?>

                                <tr>

                                    <td>
                                        <?= $pago["fecha_pago"]
                                            ? date("d/m/Y H:i", strtotime($pago["fecha_pago"]))
                                            : "Sin fecha"; ?>
                                    </td>

                                    <td><?= escapar($pago["cuenta"]); ?></td>

                                    <td><strong><?= pesos($pago["valor"]); ?></strong></td>

                                    <td><?= escapar($pago["referencia"] ?: "—"); ?></td>

                                    <td><?= escapar($pago["observaciones"] ?: "—"); ?></td>

                                </tr>

                            <?php endforeach; ?>

                            </tbody>

                        </table>

                    </div>

                <?php endif; ?>

            </div>

        </section>

    </main>

</div>

</body>
</html>
