
<?php

require_once __DIR__ . "/../../includes/seguridad.php";
require_once __DIR__ . "/../../conexion.php";

verificar_sesion();

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

/* =====================================================
   MENSAJES
===================================================== */

$mensaje = $_SESSION["mensaje_gasto"] ?? "";
$tipo_mensaje = $_SESSION["tipo_mensaje_gasto"] ?? "";

unset($_SESSION["mensaje_gasto"], $_SESSION["tipo_mensaje_gasto"]);

/* =====================================================
   FUNCIONES
===================================================== */

function escaparGasto($valor) {
    return htmlspecialchars((string)($valor ?? ""), ENT_QUOTES, "UTF-8");
}

function dineroGastos($valor) {
    return "$" . number_format((float)$valor, 0, ",", ".");
}

/* =====================================================
   FILTROS
===================================================== */

$viaje_id = filter_input(INPUT_GET, "viaje_id", FILTER_VALIDATE_INT);

if (!$viaje_id || $viaje_id <= 0) {
    $viaje_id = 0;
}

$buscar = trim($_GET["buscar"] ?? "");

/* =====================================================
   CONSULTAR VIAJES
===================================================== */

$sql_viajes = "
    SELECT id, destino, fecha_salida
    FROM viajes
    ORDER BY fecha_salida DESC
";

$resultado_viajes = $conexion->query($sql_viajes);

$viajes = [];

while ($viaje = $resultado_viajes->fetch_assoc()) {
    $viajes[] = $viaje;
}

/* =====================================================
   CONSULTAR GASTOS Y PAGOS
===================================================== */

$sql = "
    SELECT
        g.id,
        g.viaje_id,
        g.concepto,
        g.tipo,
        g.unidad_cobro,
        g.precio,
        g.cantidad,
        g.personas,
        g.valor_total,

        v.destino,
        v.fecha_salida,

        pr.nombre AS proveedor,

        COALESCE(pagos.total_pagado, 0) AS total_pagado

    FROM gastos_viaje g

    INNER JOIN viajes v
        ON v.id = g.viaje_id

    LEFT JOIN proveedores pr
        ON pr.id = g.proveedor_id

    LEFT JOIN (
        SELECT
            gasto_id,
            SUM(valor) AS total_pagado
        FROM pagos_proveedores
        GROUP BY gasto_id
    ) pagos
        ON pagos.gasto_id = g.id

    WHERE 1 = 1
";

$tipos = "";
$parametros = [];

if ($viaje_id > 0) {

    $sql .= " AND g.viaje_id = ?";

    $tipos .= "i";
    $parametros[] = $viaje_id;
}

if ($buscar !== "") {

    $sql .= "
        AND (
            g.concepto LIKE ?
            OR g.tipo LIKE ?
            OR pr.nombre LIKE ?
            OR v.destino LIKE ?
        )
    ";

    $texto = "%" . $buscar . "%";

    $tipos .= "ssss";

    $parametros[] = $texto;
    $parametros[] = $texto;
    $parametros[] = $texto;
    $parametros[] = $texto;
}

$sql .= "
    ORDER BY v.fecha_salida DESC, g.id DESC
";

$stmt = $conexion->prepare($sql);

if (!empty($parametros)) {
    $stmt->bind_param($tipos, ...$parametros);
}

$stmt->execute();

$resultado_gastos = $stmt->get_result();

/* =====================================================
   RESUMEN
===================================================== */

$total_gastos = 0;
$total_pagado = 0;
$total_registros = 0;

$filas = [];

while ($gasto = $resultado_gastos->fetch_assoc()) {

    $filas[] = $gasto;

    $total_gastos += (float)$gasto["valor_total"];
    $total_pagado += (float)$gasto["total_pagado"];

    $total_registros++;
}

$stmt->close();

$total_pendiente = max(0, $total_gastos - $total_pagado);

?>

<!DOCTYPE html>
<html lang="es">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Gastos | Agencia Turismo</title>

<link rel="stylesheet" href="../../assets/css/estilos.css">

<style>

.encabezado-gastos {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 15px;
    margin-bottom: 25px;
}

.encabezado-gastos h2 {
    color: #10213b;
    margin: 0 0 7px;
}

.encabezado-gastos p {
    color: #64748b;
    margin: 0;
    font-size: 14px;
}

.resumen {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 16px;
    margin: 25px 0;
}

.tarjeta-resumen {
    display: flex;
    align-items: center;
    gap: 14px;
    background: white;
    border: 1px solid #e5eaf0;
    border-radius: 10px;
    padding: 20px;
}

.icono-resumen {
    width: 46px;
    height: 46px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 10px;
    font-size: 21px;
    flex-shrink: 0;
}

.icono-total {
    background: #e0edff;
}

.icono-pagado {
    background: #dcfce7;
}

.icono-pendiente {
    background: #fee2e2;
}

.info-resumen span {
    display: block;
    color: #64748b;
    font-size: 12px;
    margin-bottom: 6px;
}

.info-resumen h3 {
    color: #10213b;
    font-size: 21px;
    margin: 0;
    font-weight: 700;
}

.info-resumen .verde {
    color: #15803d;
}

.info-resumen .rojo {
    color: #dc2626;
}

.filtros {
    display: flex;
    align-items: end;
    flex-wrap: wrap;
    gap: 12px;
    padding: 18px;
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    margin-bottom: 22px;
}

.campo-filtro {
    display: flex;
    flex-direction: column;
    gap: 7px;
    flex: 1;
    min-width: 200px;
}

.campo-filtro label {
    color: #334155;
    font-size: 13px;
    font-weight: 600;
}

.campo-filtro input,
.campo-filtro select {
    width: 100%;
    box-sizing: border-box;
    padding: 11px 13px;
    border: 1px solid #dce2ea;
    border-radius: 7px;
    background: white;
    color: #334155;
    outline: none;
}

.campo-filtro input:focus,
.campo-filtro select:focus {
    border-color: #2563eb;
}

.btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    padding: 10px 14px;
    border-radius: 7px;
    text-decoration: none;
    font-size: 13px;
    font-weight: 600;
    border: none;
    cursor: pointer;
    transition: 0.2s;
    white-space: nowrap;
}

.btn:hover {
    opacity: 0.88;
    transform: translateY(-1px);
}

.btn-principal {
    background: #10213b;
    color: white;
}

.btn-filtrar {
    background: #2563eb;
    color: white;
}

.btn-limpiar {
    background: #e2e8f0;
    color: #334155;
}

.btn-editar {
    background: #e0edff;
    color: #1d4ed8;
}

.btn-pago {
    background: #dcfce7;
    color: #166534;
}

.tabla-contenedor {
    width: 100%;
    overflow-x: auto;
    background: white;
    border: 1px solid #e5eaf0;
    border-radius: 10px;
}

.tabla-contenedor table {
    width: 100%;
    min-width: 1100px;
    border-collapse: collapse;
}

.tabla-contenedor th {
    padding: 15px 13px;
    background: #f1f5f9;
    color: #334155;
    font-size: 12px;
    font-weight: 700;
    text-align: left;
    white-space: nowrap;
    text-transform: uppercase;
}

.tabla-contenedor td {
    padding: 14px 13px;
    border-bottom: 1px solid #edf0f4;
    color: #475569;
    font-size: 13px;
    vertical-align: middle;
}

.tabla-contenedor tbody tr:hover {
    background: #f8fafc;
}

.tabla-contenedor tbody tr:last-child td {
    border-bottom: none;
}

.numero-gasto {
    color: #94a3b8;
    font-weight: 600;
}

.nombre-concepto {
    color: #10213b;
    font-weight: 700;
}

.dato-secundario {
    display: block;
    margin-top: 4px;
    color: #94a3b8;
    font-size: 11px;
}

.valor-total,
.valor-pagado,
.valor-pendiente {
    font-weight: 700;
    white-space: nowrap;
}

.valor-total {
    color: #334155;
}

.valor-pagado {
    color: #15803d;
}

.valor-pendiente {
    color: #dc2626;
}

.acciones {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 7px;
    min-width: 190px;
}

.mensaje {
    padding: 13px 16px;
    border-radius: 8px;
    margin-bottom: 20px;
    font-size: 14px;
}

.mensaje.success {
    background: #dcfce7;
    color: #166534;
    border: 1px solid #bbf7d0;
}

.mensaje.error {
    background: #fee2e2;
    color: #991b1b;
    border: 1px solid #fecaca;
}

.sin-registros {
    text-align: center !important;
    padding: 45px 20px !important;
    color: #64748b !important;
}

.sin-registros strong {
    display: block;
    color: #334155;
    font-size: 15px;
    margin-bottom: 8px;
}

@media(max-width: 850px) {
    .resumen {
        grid-template-columns: 1fr;
    }
}

@media(max-width: 550px) {

    .filtros {
        flex-direction: column;
        align-items: stretch;
    }

    .campo-filtro {
        min-width: 0;
    }

    .filtros .btn {
        width: 100%;
        box-sizing: border-box;
    }

    .encabezado-gastos {
        align-items: flex-start;
    }

    .encabezado-gastos > a {
        width: 100%;
        box-sizing: border-box;
    }
}

</style>

</head>

<body>

<div class="contenedor">

    <?php require_once __DIR__ . "/../../includes/sidebar.php"; ?>

    <main class="contenido">

        <header class="topbar">

            <h2>Gastos de viajes</h2>

            <span>
                <?php echo escaparGasto($_SESSION["nombre"] ?? "Usuario"); ?>
            </span>

        </header>

        <section class="seccion">

            <div class="encabezado-gastos">

                <div>

                    <h2>Control de gastos</h2>

                    <p>
                        Consulta los costos, pagos realizados y saldos pendientes de cada viaje.
                    </p>

                </div>

                <a
                    href="registrar.php<?php echo $viaje_id > 0 ? '?viaje_id=' . $viaje_id : ''; ?>"
                    class="btn btn-principal"
                >
                    + Registrar gasto
                </a>

            </div>

            <?php if ($mensaje !== ""): ?>

                <div class="mensaje <?php echo $tipo_mensaje === "success" ? "success" : "error"; ?>">
                    <?php echo escaparGasto($mensaje); ?>
                </div>

            <?php endif; ?>

            <div class="resumen">

                <div class="tarjeta-resumen">

                    <div class="icono-resumen icono-total">
                        🧾
                    </div>

                    <div class="info-resumen">

                        <span>Total de gastos</span>

                        <h3>
                            <?php echo dineroGastos($total_gastos); ?>
                        </h3>

                    </div>

                </div>

                <div class="tarjeta-resumen">

                    <div class="icono-resumen icono-pagado">
                        ✓
                    </div>

                    <div class="info-resumen">

                        <span>Total pagado</span>

                        <h3 class="verde">
                            <?php echo dineroGastos($total_pagado); ?>
                        </h3>

                    </div>

                </div>

                <div class="tarjeta-resumen">

                    <div class="icono-resumen icono-pendiente">
                        !
                    </div>

                    <div class="info-resumen">

                        <span>Total pendiente</span>

                        <h3 class="rojo">
                            <?php echo dineroGastos($total_pendiente); ?>
                        </h3>

                    </div>

                </div>

            </div>

            <form method="GET" class="filtros">

                <div class="campo-filtro">

                    <label for="viaje_id">Filtrar por viaje</label>

                    <select name="viaje_id" id="viaje_id">

                        <option value="0">Todos los viajes</option>

                        <?php foreach ($viajes as $viaje): ?>

                            <option
                                value="<?php echo (int)$viaje["id"]; ?>"
                                <?php echo $viaje_id === (int)$viaje["id"] ? "selected" : ""; ?>
                            >
                                <?php
                                echo escaparGasto(
                                    $viaje["destino"] . " - " .
                                    date("d/m/Y", strtotime($viaje["fecha_salida"]))
                                );
                                ?>
                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>

                <div class="campo-filtro">

                    <label for="buscar">Buscar gasto</label>

                    <input
                        type="text"
                        id="buscar"
                        name="buscar"
                        placeholder="Concepto, tipo, proveedor o viaje..."
                        value="<?php echo escaparGasto($buscar); ?>"
                    >

                </div>

                <button type="submit" class="btn btn-filtrar">
                    Buscar
                </button>

                <a href="listar.php" class="btn btn-limpiar">
                    Limpiar
                </a>

            </form>

            <p style="color:#64748b;font-size:13px;margin-bottom:15px;">

                Se encontraron
                <strong><?php echo $total_registros; ?></strong>
                gastos.

            </p>

            <div class="tabla-contenedor">

                <table>

                    <thead>

                        <tr>
                            <th>#</th>
                            <th>Viaje</th>
                            <th>Concepto</th>
                            <th>Tipo</th>
                            <th>Proveedor</th>
                            <th>Unidad</th>
                            <th>Cantidad</th>
                            <th>Personas</th>
                            <th>Valor total</th>
                            <th>Pagado</th>
                            <th>Pendiente</th>
                            <th>Acciones</th>
                        </tr>

                    </thead>

                    <tbody>

                        <?php if (!empty($filas)): ?>

                            <?php $numero = 1; ?>

                            <?php foreach ($filas as $gasto): ?>

                                <?php

                                $total = (float)$gasto["valor_total"];
                                $pagado = (float)$gasto["total_pagado"];
                                $pendiente = max(0, $total - $pagado);

                                ?>

                                <tr>

                                    <td class="numero-gasto">
                                        <?php echo $numero++; ?>
                                    </td>

                                    <td>

                                        <strong>
                                            <?php echo escaparGasto($gasto["destino"]); ?>
                                        </strong>

                                        <span class="dato-secundario">
                                            <?php echo date("d/m/Y", strtotime($gasto["fecha_salida"])); ?>
                                        </span>

                                    </td>

                                    <td>
                                        <span class="nombre-concepto">
                                            <?php echo escaparGasto($gasto["concepto"]); ?>
                                        </span>
                                    </td>

                                    <td>
                                        <?php echo escaparGasto($gasto["tipo"] ?: "-"); ?>
                                    </td>

                                    <td>
                                        <?php echo escaparGasto($gasto["proveedor"] ?: "Sin proveedor"); ?>
                                    </td>

                                    <td>
                                        <?php echo escaparGasto($gasto["unidad_cobro"] ?: "-"); ?>
                                    </td>

                                    <td>
                                        <?php echo (int)$gasto["cantidad"]; ?>
                                    </td>

                                    <td>
                                        <?php echo (int)$gasto["personas"]; ?>
                                    </td>

                                    <td class="valor-total">
                                        <?php echo dineroGastos($total); ?>
                                    </td>

                                    <td class="valor-pagado">
                                        <?php echo dineroGastos($pagado); ?>
                                    </td>

                                    <td class="valor-pendiente">
                                        <?php echo dineroGastos($pendiente); ?>
                                    </td>

                                    <td>

                                        <div class="acciones">

                                            <a
                                                href="editar.php?id=<?php echo (int)$gasto["id"]; ?>"
                                                class="btn btn-editar"
                                            >
                                                ✏ Editar
                                            </a>

                                            <?php if ($pendiente > 0): ?>

                                                <a
                                                    href="pagos.php?gasto_id=<?php echo (int)$gasto["id"]; ?>"
                                                    class="btn btn-pago"
                                                >
                                                    + Registrar pago
                                                </a>

                                            <?php else: ?>

                                                <span style="color:#15803d;font-size:12px;font-weight:600;">
                                                    ✓ Pagado
                                                </span>

                                            <?php endif; ?>

                                        </div>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php else: ?>

                            <tr>

                                <td colspan="12" class="sin-registros">

                                    <strong>No hay gastos registrados.</strong>

                                    No se encontraron gastos para los filtros seleccionados.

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

<?php
$conexion->close();
?>
