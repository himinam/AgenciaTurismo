
<?php

require_once __DIR__ . "/../../includes/seguridad.php";
require_once __DIR__ . "/../../conexion.php";

verificar_sesion();

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

/* =====================================================
   FILTROS
===================================================== */

$buscar = trim($_GET["buscar"] ?? "");
$viaje_id = (int)($_GET["viaje_id"] ?? 0);
$fecha_inicio = trim($_GET["fecha_inicio"] ?? "");
$fecha_fin = trim($_GET["fecha_fin"] ?? "");

/* =====================================================
   CONSULTAR VIAJES
===================================================== */

$sql_viajes = "SELECT id, destino FROM viajes ORDER BY fecha_salida DESC";
$resultado_viajes = $conexion->query($sql_viajes);

/* =====================================================
   CONSTRUIR CONSULTA DE PAGOS
===================================================== */

$sql = "SELECT
            pp.id,
            pp.valor,
            pp.fecha_pago,
            pp.referencia,
            pp.observaciones,
            p.id AS pasajero_id,
            p.nombre AS pasajero,
            p.cedula,
            v.id AS viaje_id,
            v.destino,
            c.nombre AS cuenta
        FROM pagos_pasajeros pp
        INNER JOIN pasajeros p ON p.id = pp.pasajero_id
        INNER JOIN viajes v ON v.id = p.viaje_id
        INNER JOIN cuentas c ON c.id = pp.cuenta_id
        WHERE 1=1";

$parametros = [];
$tipos = "";

if ($buscar !== "") {
    $sql .= " AND (
        p.nombre LIKE ?
        OR p.cedula LIKE ?
        OR pp.referencia LIKE ?
    )";

    $busqueda = "%" . $buscar . "%";

    $parametros[] = $busqueda;
    $parametros[] = $busqueda;
    $parametros[] = $busqueda;

    $tipos .= "sss";
}

if ($viaje_id > 0) {
    $sql .= " AND v.id = ?";

    $parametros[] = $viaje_id;
    $tipos .= "i";
}

if ($fecha_inicio !== "") {
    $sql .= " AND DATE(pp.fecha_pago) >= ?";

    $parametros[] = $fecha_inicio;
    $tipos .= "s";
}

if ($fecha_fin !== "") {
    $sql .= " AND DATE(pp.fecha_pago) <= ?";

    $parametros[] = $fecha_fin;
    $tipos .= "s";
}

$sql .= " ORDER BY pp.fecha_pago DESC, pp.id DESC";

$stmt = $conexion->prepare($sql);

if (!empty($parametros)) {
    $stmt->bind_param($tipos, ...$parametros);
}

$stmt->execute();

$pagos = $stmt->get_result();

/* =====================================================
   RESUMEN DE PAGOS FILTRADOS
===================================================== */

$total_recibido = 0;
$cantidad_pagos = 0;

while ($fila = $pagos->fetch_assoc()) {
    $total_recibido += (float)$fila["valor"];
    $cantidad_pagos++;
}

$pagos->data_seek(0);

?>

<!DOCTYPE html>
<html lang="es">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Historial general de pagos</title>

<link rel="stylesheet" href="../../assets/css/estilos.css">

<style>

.resumen-pagos {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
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

.filtros {
    background: white;
    padding: 22px;
    border-radius: 12px;
    margin-top: 20px;
}

.formulario-filtros {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 15px;
    align-items: end;
}

.campo label {
    display: block;
    font-size: 13px;
    font-weight: 600;
    color: #334155;
    margin-bottom: 7px;
}

.campo input,
.campo select {
    width: 100%;
    padding: 11px;
    border: 1px solid #dbe1e8;
    border-radius: 7px;
    box-sizing: border-box;
}

.boton {
    display: inline-block;
    padding: 11px 17px;
    border-radius: 7px;
    text-decoration: none;
    font-weight: 600;
    border: none;
    cursor: pointer;
    text-align: center;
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
    background: white;
    border-radius: 12px;
    overflow-x: auto;
    margin-top: 20px;
}

.tabla-contenedor table {
    width: 100%;
    border-collapse: collapse;
    min-width: 950px;
}

.tabla-contenedor th,
.tabla-contenedor td {
    padding: 14px;
    text-align: left;
    border-bottom: 1px solid #e5e7eb;
}

.tabla-contenedor th {
    background: #f3f6fa;
    color: #334155;
    font-size: 13px;
}

.tabla-contenedor td {
    color: #475569;
    font-size: 13px;
}

.valor-pago {
    color: #15803d !important;
    font-weight: 700;
}

.enlace-pasajero {
    color: #2563eb;
    font-weight: 600;
    text-decoration: none;
}

.enlace-pasajero:hover {
    text-decoration: underline;
}

.sin-pagos {
    padding: 35px;
    text-align: center;
    color: #64748b;
}

@media(max-width: 1000px) {
    .formulario-filtros {
        grid-template-columns: repeat(2, 1fr);
    }
}

@media(max-width: 600px) {
    .resumen-pagos,
    .formulario-filtros {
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

            <h2>Historial general de pagos</h2>

            <span>
                <?php echo htmlspecialchars($_SESSION["nombre"] ?? "Usuario"); ?>
            </span>

        </header>

        <section class="seccion">

            <h2>Movimientos de pasajeros</h2>

            <p style="color:#64748b;">
                Consulta los abonos registrados en todos los viajes.
            </p>

            <!-- RESUMEN -->

            <div class="resumen-pagos">

                <div class="tarjeta-pago">

                    <span>Total recibido según los filtros</span>

                    <h2 style="color:#15803d;">
                        $<?php echo number_format($total_recibido, 0, ",", "."); ?>
                    </h2>

                </div>

                <div class="tarjeta-pago">

                    <span>Cantidad de movimientos</span>

                    <h2>
                        <?php echo $cantidad_pagos; ?>
                    </h2>

                </div>

            </div>

            <!-- FILTROS -->

            <div class="filtros">

                <h3>Filtrar movimientos</h3>

                <form method="GET" class="formulario-filtros">

                    <div class="campo">

                        <label>Buscar pasajero o referencia</label>

                        <input
                            type="text"
                            name="buscar"
                            placeholder="Nombre, cédula o referencia"
                            value="<?php echo htmlspecialchars($buscar); ?>"
                        >

                    </div>

                    <div class="campo">

                        <label>Viaje</label>

                        <select name="viaje_id">

                            <option value="0">Todos los viajes</option>

                            <?php while ($viaje = $resultado_viajes->fetch_assoc()): ?>

                                <option
                                    value="<?php echo $viaje["id"]; ?>"
                                    <?php echo $viaje_id === (int)$viaje["id"] ? "selected" : ""; ?>
                                >
                                    <?php echo htmlspecialchars($viaje["destino"]); ?>
                                </option>

                            <?php endwhile; ?>

                        </select>

                    </div>

                    <div class="campo">

                        <label>Desde</label>

                        <input
                            type="date"
                            name="fecha_inicio"
                            value="<?php echo htmlspecialchars($fecha_inicio); ?>"
                        >

                    </div>

                    <div class="campo">

                        <label>Hasta</label>

                        <input
                            type="date"
                            name="fecha_fin"
                            value="<?php echo htmlspecialchars($fecha_fin); ?>"
                        >

                    </div>

                    <div>

                        <button type="submit" class="boton boton-principal">
                            Buscar
                        </button>

                        <a href="historial_general.php" class="boton boton-secundario">
                            Limpiar
                        </a>

                    </div>

                </form>

            </div>

            <!-- TABLA -->

            <div class="tabla-contenedor">

                <?php if ($pagos->num_rows > 0): ?>

                    <table>

                        <thead>

                            <tr>
                                <th>#</th>
                                <th>Fecha</th>
                                <th>Pasajero</th>
                                <th>Documento</th>
                                <th>Viaje</th>
                                <th>Cuenta</th>
                                <th>Valor recibido</th>
                                <th>Referencia</th>
                                <th>Detalle</th>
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
                                        <?php echo htmlspecialchars($pago["pasajero"]); ?>
                                    </td>

                                    <td>
                                        <?php echo htmlspecialchars($pago["cedula"] ?: "-"); ?>
                                    </td>

                                    <td>
                                        <?php echo htmlspecialchars($pago["destino"]); ?>
                                    </td>

                                    <td>
                                        <?php echo htmlspecialchars($pago["cuenta"]); ?>
                                    </td>

                                    <td class="valor-pago">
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
                        <h3>No se encontraron pagos</h3>
                        <p>No hay movimientos registrados con los filtros seleccionados.</p>
                    </div>

                <?php endif; ?>

            </div>

        </section>

    </main>

</div>

</body>
</html>

<?php
$stmt->close();
$conexion->close();
?>
