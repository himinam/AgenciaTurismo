
<?php
require_once "../../includes/seguridad.php";
require_once "../../conexion.php";

verificar_sesion();

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$pasajero_id = (int)($_GET["pasajero_id"] ?? 0);

if ($pasajero_id <= 0) {
    header("Location: ../pasajeros/listar.php");
    exit;
}

/* =====================================================
   CONSULTAR PASAJERO Y RESUMEN DE PAGOS
===================================================== */

$sql = "SELECT
            p.id,
            p.nombre,
            p.cedula,
            p.telefono,
            p.precio_venta,
            p.estado,
            v.destino,
            v.fecha_salida,
            COALESCE(SUM(pp.valor), 0) AS total_pagado
        FROM pasajeros p
        INNER JOIN viajes v ON v.id = p.viaje_id
        LEFT JOIN pagos_pasajeros pp ON pp.pasajero_id = p.id
        WHERE p.id = ?
        GROUP BY
            p.id,
            p.nombre,
            p.cedula,
            p.telefono,
            p.precio_venta,
            p.estado,
            v.destino,
            v.fecha_salida";

$stmt = $conexion->prepare($sql);
$stmt->bind_param("i", $pasajero_id);
$stmt->execute();

$pasajero = $stmt->get_result()->fetch_assoc();

$stmt->close();

if (!$pasajero) {
    header("Location: ../pasajeros/listar.php");
    exit;
}

/* =====================================================
   CONSULTAR HISTORIAL DE ABONOS
===================================================== */

$sql = "SELECT
            pp.id,
            pp.valor,
            pp.fecha_pago,
            pp.referencia,
            pp.observaciones,
            c.nombre AS cuenta
        FROM pagos_pasajeros pp
        INNER JOIN cuentas c ON c.id = pp.cuenta_id
        WHERE pp.pasajero_id = ?
        ORDER BY pp.fecha_pago DESC, pp.id DESC";

$stmt = $conexion->prepare($sql);
$stmt->bind_param("i", $pasajero_id);
$stmt->execute();

$pagos = $stmt->get_result();

$stmt->close();

/* =====================================================
   CALCULAR RESUMEN
===================================================== */

$precio = (float)$pasajero["precio_venta"];
$pagado = (float)$pasajero["total_pagado"];
$pendiente = max(0, $precio - $pagado);

$porcentaje = $precio > 0
    ? min(100, ($pagado / $precio) * 100)
    : 0;

?>

<!DOCTYPE html>
<html lang="es">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Historial de pagos</title>

<link rel="stylesheet" href="../../assets/css/estilos.css">

<style>

.resumen-pagos {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 18px;
    margin: 25px 0;
}

.tarjeta-pago {
    background: white;
    padding: 22px;
    border-radius: 12px;
    box-shadow: 0 3px 12px rgba(0,0,0,0.05);
}

.tarjeta-pago span {
    color: #718096;
    font-size: 13px;
}

.tarjeta-pago h2 {
    margin: 12px 0 0;
    color: #10213b;
}

.progreso {
    background: #e5e7eb;
    height: 12px;
    border-radius: 20px;
    overflow: hidden;
    margin-top: 15px;
}

.progreso div {
    background: #16a34a;
    height: 100%;
    border-radius: 20px;
}

.datos-pasajero {
    background: white;
    padding: 22px;
    border-radius: 12px;
    margin-top: 20px;
}

.datos-pasajero p {
    margin: 9px 0;
    color: #334155;
}

.estado {
    display: inline-block;
    padding: 5px 10px;
    border-radius: 20px;
    font-size: 12px;
}

.estado.inscrito {
    background: #dcfce7;
    color: #166534;
}

.estado.cancelado {
    background: #fee2e2;
    color: #991b1b;
}

.boton {
    display: inline-block;
    padding: 11px 17px;
    border-radius: 7px;
    text-decoration: none;
    font-weight: 600;
    margin: 5px 5px 5px 0;
}

.boton-principal {
    background: #10213b;
    color: white;
}

.boton-secundario {
    background: #e9edf3;
    color: #26364d;
}

.tabla-contenedor {
    overflow-x: auto;
}

.tabla-contenedor table {
    width: 100%;
    border-collapse: collapse;
    min-width: 750px;
}

.tabla-contenedor th,
.tabla-contenedor td {
    padding: 13px;
    text-align: left;
    border-bottom: 1px solid #e5e7eb;
}

.tabla-contenedor th {
    background: #f3f6fa;
    color: #334155;
}

.sin-pagos {
    background: white;
    padding: 30px;
    text-align: center;
    border-radius: 10px;
    color: #64748b;
}

@media(max-width: 800px) {
    .resumen-pagos {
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
                <?php echo htmlspecialchars($_SESSION["nombre"]); ?>
            </span>

        </header>

        <section class="seccion">

            <h2>Información del pasajero</h2>

            <div class="datos-pasajero">

                <p>
                    <strong>Nombre:</strong>
                    <?php echo htmlspecialchars($pasajero["nombre"]); ?>
                </p>

                <p>
                    <strong>Documento:</strong>
                    <?php echo htmlspecialchars($pasajero["cedula"] ?: "No registrado"); ?>
                </p>

                <p>
                    <strong>Teléfono:</strong>
                    <?php echo htmlspecialchars($pasajero["telefono"] ?: "No registrado"); ?>
                </p>

                <p>
                    <strong>Destino:</strong>
                    <?php echo htmlspecialchars($pasajero["destino"]); ?>
                </p>

                <p>
                    <strong>Fecha de salida:</strong>
                    <?php echo date("d/m/Y", strtotime($pasajero["fecha_salida"])); ?>
                </p>

                <p>
                    <strong>Estado:</strong>

                    <span class="estado <?php echo htmlspecialchars($pasajero["estado"]); ?>">
                        <?php echo ucfirst($pasajero["estado"]); ?>
                    </span>

                </p>

            </div>

            <div class="resumen-pagos">

                <div class="tarjeta-pago">

                    <span>Valor del viaje</span>

                    <h2>
                        $<?php echo number_format($precio, 0, ",", "."); ?>
                    </h2>

                </div>

                <div class="tarjeta-pago">

                    <span>Total recibido</span>

                    <h2 style="color:#15803d;">
                        $<?php echo number_format($pagado, 0, ",", "."); ?>
                    </h2>

                </div>

                <div class="tarjeta-pago">

                    <span>Saldo pendiente</span>

                    <h2 style="color:#dc2626;">
                        $<?php echo number_format($pendiente, 0, ",", "."); ?>
                    </h2>

                </div>

            </div>

            <div class="tarjeta-pago">

                <strong>Porcentaje pagado: <?php echo number_format($porcentaje, 1); ?>%</strong>

                <div class="progreso">

                    <div style="width:<?php echo $porcentaje; ?>%;"></div>

                </div>

            </div>

            <div style="margin:25px 0;">

                <a href="../pasajeros/listar.php" class="boton boton-secundario">
                    ← Volver a pasajeros
                </a>

                <?php if ($pasajero["estado"] === "inscrito" && $pendiente > 0): ?>

                    <a
                        href="registrar_pasajero.php?pasajero_id=<?php echo $pasajero_id; ?>"
                        class="boton boton-principal"
                    >
                        + Registrar otro abono
                    </a>

                <?php endif; ?>

            </div>

            <h2>Movimientos registrados</h2>

            <div class="tabla-contenedor">

                <?php if ($pagos->num_rows > 0): ?>

                    <table>

                        <thead>

                            <tr>
                                <th>#</th>
                                <th>Fecha</th>
                                <th>Cuenta</th>
                                <th>Valor recibido</th>
                                <th>Referencia</th>
                                <th>Observaciones</th>
                            </tr>

                        </thead>

                        <tbody>

                            <?php $numero = 1; ?>

                            <?php while ($pago = $pagos->fetch_assoc()): ?>

                                <tr>

                                    <td><?php echo $numero++; ?></td>

                                    <td>
                                        <?php echo date("d/m/Y h:i A", strtotime($pago["fecha_pago"])); ?>
                                    </td>

                                    <td>
                                        <?php echo htmlspecialchars($pago["cuenta"]); ?>
                                    </td>

                                    <td style="font-weight:700;color:#15803d;">
                                        $<?php echo number_format((float)$pago["valor"], 0, ",", "."); ?>
                                    </td>

                                    <td>
                                        <?php echo htmlspecialchars($pago["referencia"] ?: "-"); ?>
                                    </td>

                                    <td>
                                        <?php echo htmlspecialchars($pago["observaciones"] ?: "-"); ?>
                                    </td>

                                </tr>

                            <?php endwhile; ?>

                        </tbody>

                    </table>

                <?php else: ?>

                    <div class="sin-pagos">
                        Este pasajero todavía no tiene abonos registrados.
                    </div>

                <?php endif; ?>

            </div>

        </section>

    </main>

</div>

</body>
</html>

<?php
$conexion->close();
?>
