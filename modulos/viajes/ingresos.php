
<?php

require_once __DIR__ . "/../../includes/seguridad.php";
require_once __DIR__ . "/../../conexion.php";

verificar_sesion();

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

/* =====================================================
   FUNCIONES
===================================================== */

function pesosIngreso($valor) {
    return "$" . number_format((float)$valor, 0, ",", ".");
}

function fechaIngreso($fecha) {
    if (!$fecha) {
        return "No definida";
    }

    return date("d/m/Y", strtotime($fecha));
}

/* =====================================================
   VALIDAR VIAJE
===================================================== */

$viaje_id = filter_input(INPUT_GET, "viaje_id", FILTER_VALIDATE_INT);

if (!$viaje_id || $viaje_id <= 0) {
    header("Location: listar.php");
    exit;
}

/* =====================================================
   CONSULTAR VIAJE Y CIUDAD
===================================================== */

$sql = "SELECT
            v.id,
            v.destino,
            v.fecha_salida,
            v.fecha_regreso,
            v.ciudad_id,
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

/* =====================================================
   RESUMEN DE INGRESOS
===================================================== */

$sql = "SELECT
            COUNT(p.id) AS cantidad_pasajeros,
            COALESCE(SUM(p.cantidad_ninos), 0) AS cantidad_ninos,
            COALESCE(SUM(p.total_seguro_ninos), 0) AS total_seguros_ninos,
            COALESCE(SUM(p.precio_venta), 0) AS total_ventas,
            COALESCE(SUM(pp.total_pagado), 0) AS total_recibido
        FROM pasajeros p
        LEFT JOIN (
            SELECT
                pasajero_id,
                SUM(valor) AS total_pagado
            FROM pagos_pasajeros
            GROUP BY pasajero_id
        ) pp ON pp.pasajero_id = p.id
        WHERE p.viaje_id = ?
          AND p.estado = 'inscrito'";

$stmt = $conexion->prepare($sql);
$stmt->bind_param("i", $viaje_id);
$stmt->execute();

$resumen = $stmt->get_result()->fetch_assoc();
$stmt->close();

$cantidad_pasajeros = (int)$resumen["cantidad_pasajeros"];
$cantidad_ninos = (int)$resumen["cantidad_ninos"];
$total_seguros_ninos = (float)$resumen["total_seguros_ninos"];
$total_ventas = (float)$resumen["total_ventas"];
$total_recibido = (float)$resumen["total_recibido"];

$total_pendiente = max(0, $total_ventas - $total_recibido);

/* =====================================================
   CONSULTAR PASAJEROS Y SUS PAGOS
===================================================== */

$sql = "SELECT
            p.id,
            p.nombre,
            p.cedula,
            p.telefono,
            p.precio_venta,
            p.precio_cupo,
            p.cantidad_ninos,
            p.valor_seguro_nino,
            p.total_seguro_ninos,
            p.estado,
            COALESCE(pp.total_pagado, 0) AS total_pagado
        FROM pasajeros p
        LEFT JOIN (
            SELECT
                pasajero_id,
                SUM(valor) AS total_pagado
            FROM pagos_pasajeros
            GROUP BY pasajero_id
        ) pp ON pp.pasajero_id = p.id
        WHERE p.viaje_id = ?
          AND p.estado = 'inscrito'
        ORDER BY p.nombre ASC";

$stmt_pasajeros = $conexion->prepare($sql);
$stmt_pasajeros->bind_param("i", $viaje_id);
$stmt_pasajeros->execute();

$pasajeros = $stmt_pasajeros->get_result();

/* =====================================================
   HISTORIAL DE ABONOS DEL VIAJE
===================================================== */

$sql = "SELECT
            pp.id,
            pp.valor,
            pp.fecha_pago,
            pp.referencia,
            pp.observaciones,
            c.nombre AS cuenta,
            p.nombre AS pasajero,
            p.cedula
        FROM pagos_pasajeros pp
        INNER JOIN pasajeros p ON p.id = pp.pasajero_id
        INNER JOIN cuentas c ON c.id = pp.cuenta_id
        WHERE p.viaje_id = ?
          AND p.estado = 'inscrito'
        ORDER BY pp.fecha_pago DESC, pp.id DESC";

$stmt_pagos = $conexion->prepare($sql);
$stmt_pagos->bind_param("i", $viaje_id);
$stmt_pagos->execute();

$pagos = $stmt_pagos->get_result();

/* =====================================================
   INGRESOS POR CUENTA
===================================================== */

$sql = "SELECT
            c.id,
            c.nombre,
            COALESCE(ing.total, 0) AS total
        FROM cuentas c
        LEFT JOIN (
            SELECT
                pp.cuenta_id,
                SUM(pp.valor) AS total
            FROM pagos_pasajeros pp
            INNER JOIN pasajeros p
                ON p.id = pp.pasajero_id
            WHERE p.viaje_id = ?
              AND p.estado = 'inscrito'
            GROUP BY pp.cuenta_id
        ) ing ON ing.cuenta_id = c.id
        WHERE c.estado = 1
        ORDER BY c.id ASC";

$stmt_cuentas = $conexion->prepare($sql);
$stmt_cuentas->bind_param("i", $viaje_id);
$stmt_cuentas->execute();

$cuentas = $stmt_cuentas->get_result();

?>

<!DOCTYPE html>
<html lang="es">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Ingresos del viaje | Agencia Turismo</title>

<link rel="stylesheet" href="../../assets/css/estilos.css">

<style>

.encabezado {
    background: #10213b;
    color: white;
    padding: 24px;
    border-radius: 12px;
    margin: 20px 0;
}

.encabezado h2 {
    margin-top: 0;
}

.encabezado p {
    color: #dbeafe;
    margin-bottom: 0;
}

.datos-viaje {
    display: flex;
    flex-wrap: wrap;
    gap: 20px;
    color: #dbeafe;
    font-size: 14px;
    margin-top: 15px;
}

.resumen {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 18px;
    margin: 20px 0;
}

.tarjeta {
    background: white;
    padding: 20px;
    border-radius: 12px;
    box-shadow: 0 3px 12px rgba(0,0,0,0.05);
}

.tarjeta span {
    color: #64748b;
    font-size: 13px;
}

.tarjeta h2 {
    color: #10213b;
    margin-bottom: 0;
}

.tarjeta small {
    display: block;
    margin-top: 8px;
    color: #64748b;
}

.verde {
    color: #15803d !important;
}

.rojo {
    color: #dc2626 !important;
}

.seccion-ingresos {
    background: white;
    padding: 22px;
    border-radius: 12px;
    margin: 22px 0;
}

.seccion-ingresos h2 {
    color: #10213b;
    margin-top: 0;
}

.tabla-responsive {
    overflow-x: auto;
}

.tabla-ingresos {
    width: 100%;
    min-width: 1100px;
    border-collapse: collapse;
}

.tabla-ingresos th,
.tabla-ingresos td {
    padding: 13px;
    border-bottom: 1px solid #e5e7eb;
    text-align: left;
    white-space: nowrap;
}

.tabla-ingresos th {
    background: #f3f6fa;
    color: #334155;
}

.btn {
    display: inline-block;
    padding: 10px 15px;
    border-radius: 7px;
    text-decoration: none;
    font-size: 13px;
    font-weight: 600;
}

.btn-principal {
    background: #10213b;
    color: white;
}

.btn-secundario {
    background: #e2e8f0;
    color: #334155;
}

.btn-abono {
    background: #dcfce7;
    color: #166534;
}

.estado-pagado {
    background: #dcfce7;
    color: #166534;
    padding: 5px 8px;
    border-radius: 5px;
    font-size: 11px;
}

.estado-pendiente {
    background: #fee2e2;
    color: #991b1b;
    padding: 5px 8px;
    border-radius: 5px;
    font-size: 11px;
}

.acciones {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
    margin-bottom: 20px;
}

@media(max-width:800px) {
    .resumen {
        grid-template-columns: 1fr;
    }

    .datos-viaje {
        flex-direction: column;
        gap: 8px;
    }

    .seccion-ingresos {
        padding: 15px;
    }
}

</style>

</head>

<body>

<div class="contenedor">

    <?php require_once __DIR__ . "/../../includes/sidebar.php"; ?>

    <main class="contenido">

        <header class="topbar">

            <h3>Ingresos del viaje</h3>

            <span>
                <?php echo htmlspecialchars($_SESSION["nombre"] ?? "Usuario"); ?>
            </span>

        </header>

        <section class="seccion">

            <!-- INFORMACIÓN DEL VIAJE -->

            <div class="encabezado">

                <h2>
                    💰 <?php echo htmlspecialchars($viaje["destino"]); ?>
                </h2>

                <div class="datos-viaje">

                    <span>
                        <strong>Ciudad:</strong>
                        <?php echo htmlspecialchars($viaje["nombre_ciudad"] ?? "Sin ciudad asignada"); ?>
                    </span>

                    <span>
                        <strong>Salida:</strong>
                        <?php echo fechaIngreso($viaje["fecha_salida"]); ?>
                    </span>

                    <span>
                        <strong>Regreso:</strong>
                        <?php echo fechaIngreso($viaje["fecha_regreso"]); ?>
                    </span>

                </div>

            </div>

            <!-- ACCIONES -->

            <div class="acciones">

                <a href="finanzas.php?viaje_id=<?php echo $viaje_id; ?>"
                   class="btn btn-principal">
                    📊 Control financiero
                </a>

                <a href="../pasajeros/registrar.php?viaje_id=<?php echo $viaje_id; ?>"
                   class="btn btn-abono">
                    + Registrar pasajero
                </a>

                <a href="listar.php"
                   class="btn btn-secundario">
                    Volver a viajes
                </a>

            </div>

            <!-- RESUMEN -->

            <h2>Resumen de ingresos</h2>

            <div class="resumen">

                <div class="tarjeta">
                    <span>Adultos con cupo</span>

                    <h2><?php echo $cantidad_pasajeros; ?></h2>

                    <small>Personas que pagan el cupo del viaje</small>
                </div>

                <div class="tarjeta">
                    <span>Niños con seguro</span>

                    <h2><?php echo $cantidad_ninos; ?></h2>

                    <small>
                        Total de seguros:
                        <?php echo pesosIngreso($total_seguros_ninos); ?>
                    </small>
                </div>

                <div class="tarjeta">
                    <span>Total de ventas</span>

                    <h2><?php echo pesosIngreso($total_ventas); ?></h2>

                    <small>Incluye cupos de adultos y seguros de niños</small>
                </div>

                <div class="tarjeta">
                    <span>Total recibido</span>

                    <h2 class="verde">
                        <?php echo pesosIngreso($total_recibido); ?>
                    </h2>

                    <small>Dinero recibido de los pasajeros</small>
                </div>

                <div class="tarjeta">
                    <span>Saldo pendiente</span>

                    <h2 class="rojo">
                        <?php echo pesosIngreso($total_pendiente); ?>
                    </h2>

                    <small>Dinero pendiente por cobrar</small>
                </div>

            </div>

            <!-- INGRESOS POR CUENTA -->

            <div class="seccion-ingresos">

                <h2>Ingresos por cuenta</h2>

                <div class="tabla-responsive">

                    <table class="tabla-ingresos">

                        <thead>
                            <tr>
                                <th>Cuenta</th>
                                <th>Total recibido</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php if ($cuentas->num_rows > 0): ?>

                                <?php while ($cuenta = $cuentas->fetch_assoc()): ?>

                                    <tr>
                                        <td>
                                            <?php echo htmlspecialchars($cuenta["nombre"]); ?>
                                        </td>

                                        <td class="verde">
                                            <strong>
                                                <?php echo pesosIngreso($cuenta["total"]); ?>
                                            </strong>
                                        </td>
                                    </tr>

                                <?php endwhile; ?>

                            <?php else: ?>

                                <tr>
                                    <td colspan="2">
                                        No hay cuentas activas registradas.
                                    </td>
                                </tr>

                            <?php endif; ?>

                        </tbody>

                    </table>

                </div>

            </div>

            <!-- ESTADO DE CUENTA DE PASAJEROS -->

            <div class="seccion-ingresos">

                <h2>Estado de cuenta de los pasajeros</h2>

                <div class="tabla-responsive">

                    <table class="tabla-ingresos">

                        <thead>
                            <tr>
                                <th>Responsable</th>
                                <th>Cédula</th>
                                <th>Teléfono</th>
                                <th>Adultos con cupo</th>
                                <th>Niños con seguro</th>
                                <th>Valor del cupo</th>
                                <th>Seguro de niños</th>
                                <th>Total familiar</th>
                                <th>Abonado</th>
                                <th>Pendiente</th>
                                <th>Estado</th>
                                <th>Acciones</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php if ($pasajeros->num_rows > 0): ?>

                                <?php while ($pasajero = $pasajeros->fetch_assoc()): ?>

                                    <?php

                                    $precio = (float)$pasajero["precio_venta"];
                                    $cupo = (float)$pasajero["precio_cupo"];
                                    $cantidad_ninos_pasajero = (int)$pasajero["cantidad_ninos"];
                                    $seguro_ninos = (float)$pasajero["total_seguro_ninos"];

                                    // Compatibilidad con registros anteriores
                                    if ($cupo == 0 && $cantidad_ninos_pasajero == 0) {
                                        $cupo = $precio;
                                    }

                                    $abonado = (float)$pasajero["total_pagado"];
                                    $pendiente = max(0, $precio - $abonado);

                                    ?>

                                    <tr>

                                        <td>
                                            <strong>
                                                <?php echo htmlspecialchars($pasajero["nombre"]); ?>
                                            </strong>
                                        </td>

                                        <td>
                                            <?php echo htmlspecialchars($pasajero["cedula"] ?: "-"); ?>
                                        </td>

                                        <td>
                                            <?php echo htmlspecialchars($pasajero["telefono"] ?: "-"); ?>
                                        </td>

                                        <td>1</td>

                                        <td>
                                            <?php echo $cantidad_ninos_pasajero; ?>
                                        </td>

                                        <td>
                                            <?php echo pesosIngreso($cupo); ?>
                                        </td>

                                        <td>
                                            <?php echo pesosIngreso($seguro_ninos); ?>
                                        </td>

                                        <td>
                                            <strong>
                                                <?php echo pesosIngreso($precio); ?>
                                            </strong>
                                        </td>

                                        <td class="verde">
                                            <?php echo pesosIngreso($abonado); ?>
                                        </td>

                                        <td class="rojo">
                                            <?php echo pesosIngreso($pendiente); ?>
                                        </td>

                                        <td>

                                            <?php if ($pendiente <= 0): ?>

                                                <span class="estado-pagado">
                                                    Pagado
                                                </span>

                                            <?php else: ?>

                                                <span class="estado-pendiente">
                                                    Pendiente
                                                </span>

                                            <?php endif; ?>

                                        </td>

                                        <td>

                                            <a
                                                href="../pagos/registrar_pasajero.php?pasajero_id=<?php echo (int)$pasajero["id"]; ?>"
                                                class="btn btn-abono">
                                                Registrar abono
                                            </a>

                                            <a
                                                href="../pagos/historial_pasajero.php?pasajero_id=<?php echo (int)$pasajero["id"]; ?>"
                                                class="btn btn-secundario">
                                                Historial
                                            </a>

                                        </td>

                                    </tr>

                                <?php endwhile; ?>

                            <?php else: ?>

                                <tr>
                                    <td colspan="12" style="text-align:center;padding:25px;">
                                        No hay pasajeros inscritos en este viaje.
                                    </td>
                                </tr>

                            <?php endif; ?>

                        </tbody>

                    </table>

                </div>

            </div>

            <!-- HISTORIAL DE ABONOS -->

            <div class="seccion-ingresos">

                <h2>Historial de abonos recibidos</h2>

                <div class="tabla-responsive">

                    <table class="tabla-ingresos">

                        <thead>
                            <tr>
                                <th>Fecha</th>
                                <th>Responsable</th>
                                <th>Cédula</th>
                                <th>Cuenta</th>
                                <th>Valor recibido</th>
                                <th>Referencia</th>
                                <th>Observaciones</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php if ($pagos->num_rows > 0): ?>

                                <?php while ($pago = $pagos->fetch_assoc()): ?>

                                    <tr>

                                        <td>
                                            <?php
                                            echo $pago["fecha_pago"]
                                                ? date("d/m/Y h:i A", strtotime($pago["fecha_pago"]))
                                                : "-";
                                            ?>
                                        </td>

                                        <td>
                                            <?php echo htmlspecialchars($pago["pasajero"]); ?>
                                        </td>

                                        <td>
                                            <?php echo htmlspecialchars($pago["cedula"] ?: "-"); ?>
                                        </td>

                                        <td>
                                            <?php echo htmlspecialchars($pago["cuenta"]); ?>
                                        </td>

                                        <td class="verde">
                                            <strong>
                                                <?php echo pesosIngreso($pago["valor"]); ?>
                                            </strong>
                                        </td>

                                        <td>
                                            <?php echo htmlspecialchars($pago["referencia"] ?: "-"); ?>
                                        </td>

                                        <td>
                                            <?php echo htmlspecialchars($pago["observaciones"] ?: "-"); ?>
                                        </td>

                                    </tr>

                                <?php endwhile; ?>

                            <?php else: ?>

                                <tr>
                                    <td colspan="7" style="text-align:center;padding:25px;">
                                        Todavía no hay abonos registrados.
                                    </td>
                                </tr>

                            <?php endif; ?>

                        </tbody>

                    </table>

                </div>

            </div>

        </section>

    </main>

</div>

</body>
</html>

<?php

$stmt_pasajeros->close();
$stmt_pagos->close();
$stmt_cuentas->close();

$conexion->close();

?>
