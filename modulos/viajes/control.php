<?php

require_once __DIR__ . "/../../includes/seguridad.php";
require_once __DIR__ . "/../../conexion.php";

verificar_sesion();

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

/* =====================================================
   FUNCIONES
===================================================== */

function pesos($valor) {
    return "$" . number_format((float)$valor, 0, ",", ".");
}

function fechaBonita($fecha) {
    if (!$fecha || $fecha === "0000-00-00") {
        return "No definida";
    }

    return date("d/m/Y", strtotime($fecha));
}

function h($valor) {
    return htmlspecialchars(
        (string)($valor ?? ""),
        ENT_QUOTES,
        "UTF-8"
    );
}

/* IDENTIFICAR GASTOS DEL BUS */

function esGastoBus($concepto, $tipo) {

    $texto = mb_strtolower(
        trim((string)$concepto . " " . (string)$tipo),
        "UTF-8"
    );

    return preg_match(
        '/(^|[^a-záéíóúñ])(bus|buses|buseta|autobus|autobús|transporte terrestre)([^a-záéíóúñ]|$)/iu',
        $texto
    ) === 1;
}

/* =====================================================
   VALIDAR VIAJE
===================================================== */

$viaje_id = (int)($_GET["id"] ?? 0);

if ($viaje_id <= 0) {
    header("Location: listar.php");
    exit;
}

/* =====================================================
   INFORMACIÓN DEL VIAJE
===================================================== */

$stmt = $conexion->prepare("
    SELECT
        id,
        destino,
        ciudad_id,
        modalidad,
        fecha_salida,
        fecha_regreso,
        estado
    FROM viajes
    WHERE id = ?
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

/* =====================================================
   RESUMEN DE PASAJEROS
===================================================== */

$stmt = $conexion->prepare("
    SELECT
        COUNT(*) AS adultos,
        COALESCE(SUM(cantidad_ninos), 0) AS ninos_menores,
        COALESCE(SUM(cantidad_ninos_mayores), 0) AS ninos_mayores,
        COALESCE(SUM(precio_venta), 0) AS total_ventas
    FROM pasajeros
    WHERE viaje_id = ?
      AND estado = 'inscrito'
");

$stmt->bind_param("i", $viaje_id);
$stmt->execute();

$datos_pasajeros = $stmt->get_result()->fetch_assoc();

$stmt->close();

$cantidad_adultos = (int)$datos_pasajeros["adultos"];

$cantidad_ninos_menores = (int)$datos_pasajeros["ninos_menores"];

$cantidad_ninos_mayores = (int)$datos_pasajeros["ninos_mayores"];

$cantidad_ninos =
    $cantidad_ninos_menores + $cantidad_ninos_mayores;

$cantidad_personas =
    $cantidad_adultos + $cantidad_ninos;

/*
 * Cupos completos:
 * Adultos responsables + niños de 5 años en adelante.
 */

$cantidad_cupos_completos =
    $cantidad_adultos + $cantidad_ninos_mayores;

$total_ventas = (float)$datos_pasajeros["total_ventas"];

/* =====================================================
   PASAJEROS CANCELADOS
===================================================== */

$stmt = $conexion->prepare("
    SELECT COUNT(*) AS cancelados
    FROM pasajeros
    WHERE viaje_id = ?
      AND estado = 'cancelado'
");

$stmt->bind_param("i", $viaje_id);
$stmt->execute();

$cantidad_cancelados =
    (int)$stmt->get_result()->fetch_assoc()["cancelados"];

$stmt->close();

/* =====================================================
   LISTADO DE PASAJEROS Y PAGOS
===================================================== */

$stmt = $conexion->prepare("
    SELECT
        p.id,
        p.nombre,
        p.cedula,
        p.telefono,
        p.precio_venta,
        p.cantidad_ninos,
        p.cantidad_ninos_mayores,
        p.total_seguro_ninos,
        COALESCE(SUM(pp.valor), 0) AS recibido
    FROM pasajeros p
    LEFT JOIN pagos_pasajeros pp
        ON pp.pasajero_id = p.id
    WHERE p.viaje_id = ?
      AND p.estado = 'inscrito'
    GROUP BY
        p.id,
        p.nombre,
        p.cedula,
        p.telefono,
        p.precio_venta,
        p.cantidad_ninos,
        p.cantidad_ninos_mayores,
        p.total_seguro_ninos
    ORDER BY p.nombre ASC
");

$stmt->bind_param("i", $viaje_id);
$stmt->execute();

$resultado = $stmt->get_result();

$pasajeros = [];

$total_recibido = 0;
$pendiente_pasajeros = 0;

while ($pasajero = $resultado->fetch_assoc()) {

    $pasajero["precio_venta"] =
        (float)$pasajero["precio_venta"];

    $pasajero["recibido"] =
        (float)$pasajero["recibido"];

    $pasajero["cantidad_ninos"] =
        (int)$pasajero["cantidad_ninos"];

    $pasajero["cantidad_ninos_mayores"] =
        (int)$pasajero["cantidad_ninos_mayores"];

    $pasajero["total_seguro_ninos"] =
        (float)$pasajero["total_seguro_ninos"];

    $pasajero["pendiente"] = max(
        0,
        $pasajero["precio_venta"] - $pasajero["recibido"]
    );

    $total_recibido += $pasajero["recibido"];

    $pendiente_pasajeros += $pasajero["pendiente"];

    $pasajeros[] = $pasajero;
}

$stmt->close();

/* =====================================================
   GASTOS Y PAGOS A PROVEEDORES
===================================================== */

$stmt = $conexion->prepare("
    SELECT
        g.id,
        g.proveedor_id,
        g.concepto,
        g.tipo,
        g.unidad_cobro,
        g.precio,
        g.cantidad,
        g.personas,
        g.valor_total,
        COALESCE(pr.nombre, 'Sin proveedor') AS proveedor,
        COALESCE(pagos.abonado, 0) AS abonado
    FROM gastos_viaje g
    LEFT JOIN proveedores pr
        ON pr.id = g.proveedor_id
    LEFT JOIN (
        SELECT
            gasto_id,
            SUM(valor) AS abonado
        FROM pagos_proveedores
        GROUP BY gasto_id
    ) pagos
        ON pagos.gasto_id = g.id
    WHERE g.viaje_id = ?
    ORDER BY g.id ASC
");

$stmt->bind_param("i", $viaje_id);
$stmt->execute();

$resultado = $stmt->get_result();

$gastos = [];

$total_gastos = 0;
$total_pagado_proveedores = 0;
$total_bus = 0;

while ($gasto = $resultado->fetch_assoc()) {

    $gasto["precio"] = (float)$gasto["precio"];

    $gasto["cantidad"] = (int)$gasto["cantidad"];

    $gasto["personas"] = (int)$gasto["personas"];

    $gasto["valor_total"] = (float)$gasto["valor_total"];

    $gasto["abonado"] = (float)$gasto["abonado"];

    $gasto["falta_pagar"] = max(
        0,
        $gasto["valor_total"] - $gasto["abonado"]
    );

    $gasto["es_bus"] = esGastoBus(
        $gasto["concepto"],
        $gasto["tipo"]
    );

    $gasto["costo_por_adulto"] = 0;

    /*
     * Solamente los gastos identificados como bus
     * se incluyen en el cálculo del costo del transporte.
     */

    if ($gasto["es_bus"]) {

        $total_bus += $gasto["valor_total"];

        if ($cantidad_adultos > 0) {

            $gasto["costo_por_adulto"] =
                $gasto["valor_total"] / $cantidad_adultos;
        }
    }

    $total_gastos += $gasto["valor_total"];

    $total_pagado_proveedores += $gasto["abonado"];

    $gastos[] = $gasto;
}

$stmt->close();

/* =====================================================
   TOTALES FINANCIEROS
===================================================== */

$pendiente_proveedores = max(
    0,
    $total_gastos - $total_pagado_proveedores
);

$ganancia_estimada = $total_ventas - $total_gastos;

$costo_bus_por_adulto = $cantidad_adultos > 0
    ? $total_bus / $cantidad_adultos
    : 0;

/* =====================================================
   CONTACTOS DE LA CIUDAD
===================================================== */

$contactos = [];

if (!empty($viaje["ciudad_id"])) {

    $stmt = $conexion->prepare("
        SELECT
            id,
            categoria,
            nombre,
            empresa,
            cargo,
            telefono,
            whatsapp,
            correo,
            direccion
        FROM contactos_ciudad
        WHERE ciudad_id = ?
          AND estado = 'activo'
        ORDER BY categoria ASC, nombre ASC
    ");

    $stmt->bind_param("i", $viaje["ciudad_id"]);
    $stmt->execute();

    $resultado = $stmt->get_result();

    while ($fila = $resultado->fetch_assoc()) {
        $contactos[] = $fila;
    }

    $stmt->close();
}

?>

<!DOCTYPE html>
<html lang="es">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Control del viaje</title>

<link rel="stylesheet" href="../../assets/css/estilos.css">

<style>

.encabezado-viaje {
    background: white;
    padding: 24px;
    border-radius: 12px;
    margin: 20px 0;
}

.encabezado-viaje h2 {
    margin: 0 0 15px;
    color: #10213b;
}

.detalles-viaje {
    display: flex;
    flex-wrap: wrap;
    gap: 12px 25px;
    color: #64748b;
    font-size: 14px;
}

.botones-viaje {
    margin-top: 20px;
}

.btn-control {
    display: inline-block;
    padding: 10px 15px;
    border-radius: 7px;
    text-decoration: none;
    background: #10213b;
    color: white;
    font-weight: 600;
    margin: 4px 5px 4px 0;
}

.btn-secundario {
    background: #e9edf3;
    color: #26364d;
}

.seccion-control {
    background: white;
    border-radius: 12px;
    padding: 22px;
    margin: 20px 0;
}

.seccion-control h2 {
    color: #10213b;
    font-size: 19px;
    margin: 0 0 18px;
}

.resumen {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 14px;
}

.tarjeta-financiera {
    background: #f8fafc;
    border: 1px solid #e8edf3;
    padding: 17px;
    border-radius: 9px;
    min-width: 0;
}

.tarjeta-financiera span {
    display: block;
    color: #64748b;
    font-size: 13px;
    margin-bottom: 9px;
}

.tarjeta-financiera strong {
    display: block;
    color: #10213b;
    font-size: 21px;
    overflow-wrap: anywhere;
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

.tabla-responsive {
    width: 100%;
    overflow-x: auto;
}

.tabla-responsive table {
    width: 100%;
    border-collapse: collapse;
    min-width: 750px;
}

.tabla-responsive th,
.tabla-responsive td {
    padding: 12px;
    text-align: left;
    border-bottom: 1px solid #e5e7eb;
    font-size: 13px;
    white-space: nowrap;
}

.tabla-responsive th {
    background: #f3f6fa;
    color: #334155;
}

.tabla-total {
    background: #f3f6fa;
    font-weight: bold;
}

.nota {
    background: #eff6ff;
    color: #1e40af;
    padding: 14px;
    border-radius: 8px;
    font-size: 13px;
    margin-top: 16px;
    line-height: 1.6;
}

.contacto-categoria {
    display: inline-block;
    padding: 5px 9px;
    border-radius: 15px;
    background: #eff6ff;
    color: #1d4ed8;
    font-size: 12px;
    font-weight: 600;
}

.contacto-vacio {
    text-align: center;
    padding: 25px;
    color: #64748b;
    background: #f8fafc;
    border-radius: 8px;
}

@media(max-width:1100px) {
    .resumen {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media(max-width:600px) {

    .resumen {
        grid-template-columns: 1fr;
    }

    .seccion-control,
    .encabezado-viaje {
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

    <h2>Control del viaje</h2>

    <span><?= h($_SESSION["nombre"] ?? ""); ?></span>

</header>

<section class="seccion">

    <!-- INFORMACIÓN DEL VIAJE -->

    <div class="encabezado-viaje">

        <h2>✈ <?= h($viaje["destino"]); ?></h2>

        <div class="detalles-viaje">

            <span>
                <strong>Modalidad:</strong>
                <?= h($viaje["modalidad"] ?: "No definida"); ?>
            </span>

            <span>
                <strong>Salida:</strong>
                <?= fechaBonita($viaje["fecha_salida"]); ?>
            </span>

            <span>
                <strong>Regreso:</strong>
                <?= fechaBonita($viaje["fecha_regreso"]); ?>
            </span>

            <span>
                <strong>Estado:</strong>
                <?= h(ucfirst(str_replace("_", " ", $viaje["estado"]))); ?>
            </span>

        </div>

        <div class="botones-viaje">

            <a href="listar.php" class="btn-control btn-secundario">
                ← Volver a viajes
            </a>

            <a
                href="../pasajeros/listar.php?viaje_id=<?= $viaje_id; ?>"
                class="btn-control"
            >
                Ver pasajeros
            </a>

            <a
                href="../gastos/listar.php?viaje_id=<?= $viaje_id; ?>"
                class="btn-control"
            >
                Ver gastos
            </a>

            <a href="#contactos-viaje" class="btn-control">
                Ver contactos
            </a>

        </div>

    </div>

    <!-- PASAJEROS -->

    <div class="seccion-control">

        <h2>Pasajeros del viaje</h2>

        <div class="resumen">

            <div class="tarjeta-financiera">
                <span>Adultos responsables</span>
                <strong><?= $cantidad_adultos; ?></strong>
            </div>

            <div class="tarjeta-financiera">
                <span>Niños menores de 5 años</span>
                <strong><?= $cantidad_ninos_menores; ?></strong>
            </div>

            <div class="tarjeta-financiera">
                <span>Niños de 5 años en adelante</span>
                <strong><?= $cantidad_ninos_mayores; ?></strong>
            </div>

            <div class="tarjeta-financiera">
                <span>Total de personas registradas</span>
                <strong><?= $cantidad_personas; ?></strong>
            </div>

            <div class="tarjeta-financiera">
                <span>Cupos completos</span>
                <strong><?= $cantidad_cupos_completos; ?></strong>
            </div>

            <div class="tarjeta-financiera">
                <span>Pasajeros cancelados</span>
                <strong><?= $cantidad_cancelados; ?></strong>
            </div>

        </div>

    </div>

    <!-- RESUMEN FINANCIERO -->

    <div class="seccion-control">

        <h2>Resumen financiero</h2>

        <div class="resumen">

            <div class="tarjeta-financiera">
                <span>Total de ventas</span>
                <strong class="azul"><?= pesos($total_ventas); ?></strong>
            </div>

            <div class="tarjeta-financiera">
                <span>Dinero recibido</span>
                <strong class="verde"><?= pesos($total_recibido); ?></strong>
            </div>

            <div class="tarjeta-financiera">
                <span>Pendiente por cobrar</span>
                <strong class="rojo"><?= pesos($pendiente_pasajeros); ?></strong>
            </div>

            <div class="tarjeta-financiera">
                <span>Total de gastos</span>
                <strong><?= pesos($total_gastos); ?></strong>
            </div>

            <div class="tarjeta-financiera">
                <span>Pagado a proveedores</span>
                <strong class="verde"><?= pesos($total_pagado_proveedores); ?></strong>
            </div>

            <div class="tarjeta-financiera">
                <span>Pendiente por pagar a proveedores</span>
                <strong class="rojo"><?= pesos($pendiente_proveedores); ?></strong>
            </div>

            <div class="tarjeta-financiera">
                <span>Ganancia estimada</span>
                <strong class="<?= $ganancia_estimada >= 0 ? 'verde' : 'rojo'; ?>">
                    <?= pesos($ganancia_estimada); ?>
                </strong>
            </div>

        </div>

        <div class="nota">
            La ganancia estimada se calcula restando todos los gastos
            registrados al total de las ventas de los pasajeros.
        </div>

    </div>

    <!-- COSTO DEL BUS -->

    <div class="seccion-control">

        <h2>Costo del transporte</h2>

        <div class="resumen">

            <div class="tarjeta-financiera">
                <span>Costo total del bus</span>
                <strong><?= pesos($total_bus); ?></strong>
            </div>

            <div class="tarjeta-financiera">
                <span>Adultos responsables</span>
                <strong><?= $cantidad_adultos; ?></strong>
            </div>

            <div class="tarjeta-financiera">
                <span>Costo del bus por adulto</span>
                <strong><?= pesos($costo_bus_por_adulto); ?></strong>
            </div>

        </div>

        <div class="nota">
            El costo del bus se divide únicamente entre los adultos
            responsables. Los niños no se incluyen en esta división.
            Los niños de 5 años en adelante pagan cupo completo.
        </div>

    </div>

    <!-- GASTOS DEL VIAJE -->

    <div class="seccion-control">

        <h2>Gastos del viaje</h2>

        <div class="tabla-responsive">

            <table>

                <thead>
                    <tr>
                        <th>N.º</th>
                        <th>Proveedor</th>
                        <th>Concepto</th>
                        <th>Tipo</th>
                        <th>Unidad</th>
                        <th>Precio</th>
                        <th>Cantidad</th>
                        <th>Personas</th>
                        <th>Valor total</th>
                        <th>Abonado</th>
                        <th>Pendiente</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if (count($gastos) > 0): ?>

                        <?php foreach ($gastos as $indice => $gasto): ?>

                            <tr>

                                <td><?= $indice + 1; ?></td>

                                <td><?= h($gasto["proveedor"]); ?></td>

                                <td>
                                    <strong><?= h($gasto["concepto"]); ?></strong>
                                </td>

                                <td><?= h($gasto["tipo"]); ?></td>

                                <td><?= h($gasto["unidad_cobro"]); ?></td>

                                <td><?= pesos($gasto["precio"]); ?></td>

                                <td><?= $gasto["cantidad"]; ?></td>

                                <td><?= $gasto["personas"]; ?></td>

                                <td>
                                    <strong><?= pesos($gasto["valor_total"]); ?></strong>
                                </td>

                                <td class="verde">
                                    <?= pesos($gasto["abonado"]); ?>
                                </td>

                                <td class="rojo">
                                    <?= pesos($gasto["falta_pagar"]); ?>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                        <tr class="tabla-total">

                            <td colspan="8">TOTALES</td>

                            <td><?= pesos($total_gastos); ?></td>

                            <td><?= pesos($total_pagado_proveedores); ?></td>

                            <td><?= pesos($pendiente_proveedores); ?></td>

                        </tr>

                    <?php else: ?>

                        <tr>
                            <td colspan="11">
                                No hay gastos registrados para este viaje.
                            </td>
                        </tr>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>

    </div>

    <!-- PASAJEROS Y PAGOS -->

    <div class="seccion-control">

        <h2>Detalle de pasajeros y pagos</h2>

        <div class="tabla-responsive">

            <table>

                <thead>
                    <tr>
                        <th>N.º</th>
                        <th>Adulto responsable</th>
                        <th>Cédula</th>
                        <th>Teléfono</th>
                        <th>Niños menores de 5</th>
                        <th>Niños de 5 o más</th>
                        <th>Seguro de niños</th>
                        <th>Total a pagar</th>
                        <th>Recibido</th>
                        <th>Pendiente</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if (count($pasajeros) > 0): ?>

                        <?php foreach ($pasajeros as $indice => $pasajero): ?>

                            <tr>

                                <td><?= $indice + 1; ?></td>

                                <td>
                                    <strong><?= h($pasajero["nombre"]); ?></strong>
                                </td>

                                <td><?= h($pasajero["cedula"]); ?></td>

                                <td><?= h($pasajero["telefono"]); ?></td>

                                <td><?= $pasajero["cantidad_ninos"]; ?></td>

                                <td><?= $pasajero["cantidad_ninos_mayores"]; ?></td>

                                <td><?= pesos($pasajero["total_seguro_ninos"]); ?></td>

                                <td>
                                    <strong><?= pesos($pasajero["precio_venta"]); ?></strong>
                                </td>

                                <td class="verde">
                                    <?= pesos($pasajero["recibido"]); ?>
                                </td>

                                <td class="rojo">
                                    <?= pesos($pasajero["pendiente"]); ?>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                        <tr class="tabla-total">

                            <td colspan="7">TOTALES</td>

                            <td><?= pesos($total_ventas); ?></td>

                            <td><?= pesos($total_recibido); ?></td>

                            <td><?= pesos($pendiente_pasajeros); ?></td>

                        </tr>

                    <?php else: ?>

                        <tr>
                            <td colspan="10">
                                No hay pasajeros inscritos en este viaje.
                            </td>
                        </tr>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>

    </div>

    <!-- CONTACTOS DE LA CIUDAD -->

    <div class="seccion-control" id="contactos-viaje">

        <h2>Contactos del destino</h2>

        <p>
            Contactos activos registrados para la ciudad de este viaje.
        </p>

        <?php if (count($contactos) > 0): ?>

            <div class="tabla-responsive">

                <table>

                    <thead>
                        <tr>
                            <th>Categoría</th>
                            <th>Nombre</th>
                            <th>Empresa</th>
                            <th>Cargo</th>
                            <th>Teléfono</th>
                            <th>WhatsApp</th>
                            <th>Correo</th>
                            <th>Dirección</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php foreach ($contactos as $contacto): ?>

                            <tr>

                                <td>
                                    <span class="contacto-categoria">
                                        <?= h($contacto["categoria"]); ?>
                                    </span>
                                </td>

                                <td>
                                    <strong><?= h($contacto["nombre"]); ?></strong>
                                </td>

                                <td><?= h($contacto["empresa"]); ?></td>

                                <td><?= h($contacto["cargo"]); ?></td>

                                <td><?= h($contacto["telefono"]); ?></td>

                                <td><?= h($contacto["whatsapp"]); ?></td>

                                <td><?= h($contacto["correo"]); ?></td>

                                <td><?= h($contacto["direccion"]); ?></td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            </div>

        <?php else: ?>

            <div class="contacto-vacio">
                No hay contactos activos registrados para la ciudad de este viaje.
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