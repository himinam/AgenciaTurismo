
<?php

require_once __DIR__ . "/../../includes/seguridad.php";
require_once __DIR__ . "/../../conexion.php";

verificar_sesion();

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

/* =====================================================
   FILTRO POR VIAJE
===================================================== */

$viaje_id = filter_input(INPUT_GET, "viaje_id", FILTER_VALIDATE_INT);

if (!$viaje_id || $viaje_id < 0) {
    $viaje_id = 0;
}

/* =====================================================
   CONSULTAR VIAJES
===================================================== */

$sql_viajes = "
    SELECT id, destino, fecha_salida
    FROM viajes
    WHERE estado <> 'cancelado'
    ORDER BY fecha_salida DESC
";

$resultado_viajes = $conexion->query($sql_viajes);

$viajes = [];

while ($fila = $resultado_viajes->fetch_assoc()) {
    $viajes[] = $fila;
}

/* =====================================================
   CONSULTAR PASAJEROS Y PAGOS
===================================================== */

$sql = "
    SELECT
        p.id,
        p.nombre,
        p.cedula,
        p.telefono,
        p.precio_venta,
        p.precio_cupo,
        p.cantidad_ninos,
        p.cantidad_ninos_mayores,
        p.valor_seguro_nino,
        p.total_seguro_ninos,
        p.estado,

        v.id AS viaje_id,
        v.destino,
        v.fecha_salida,

        COALESCE(pagos.total_pagado, 0) AS total_pagado

    FROM pasajeros p

    INNER JOIN viajes v
        ON v.id = p.viaje_id

    LEFT JOIN (
        SELECT
            pasajero_id,
            SUM(valor) AS total_pagado
        FROM pagos_pasajeros
        GROUP BY pasajero_id
    ) pagos
        ON pagos.pasajero_id = p.id
";

if ($viaje_id > 0) {
    $sql .= " WHERE p.viaje_id = ?";
}

$sql .= " ORDER BY p.nombre ASC";

$stmt = $conexion->prepare($sql);

if ($viaje_id > 0) {
    $stmt->bind_param("i", $viaje_id);
}

$stmt->execute();

$pasajeros = $stmt->get_result();

/* =====================================================
   MENSAJES
===================================================== */

$mensaje = $_SESSION["mensaje_pasajero"] ?? "";
$tipo_mensaje = $_SESSION["tipo_mensaje_pasajero"] ?? "";

unset(
    $_SESSION["mensaje_pasajero"],
    $_SESSION["tipo_mensaje_pasajero"]
);

/* =====================================================
   FUNCIONES
===================================================== */

function escaparPasajero($valor) {
    return htmlspecialchars(
        (string)($valor ?? ""),
        ENT_QUOTES,
        "UTF-8"
    );
}

function dineroPasajeros($valor) {
    return "$" . number_format(
        (float)$valor,
        0,
        ",",
        "."
    );
}

?>

<!DOCTYPE html>
<html lang="es">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Pasajeros | Agencia Turismo</title>

<link rel="stylesheet" href="../../assets/css/estilos.css">

<style>

.encabezado-pasajeros {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 15px;
    margin-bottom: 25px;
}

.encabezado-pasajeros h2 {
    color: #10213b;
    margin: 0 0 7px;
}

.encabezado-pasajeros p {
    color: #64748b;
    margin: 0;
    font-size: 14px;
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
}

.campo-filtro label {
    color: #334155;
    font-size: 13px;
    font-weight: 600;
}

.campo-filtro select {
    min-width: 260px;
    padding: 11px 13px;
    border: 1px solid #dce2ea;
    border-radius: 7px;
    background: white;
    color: #334155;
    outline: none;
}

.campo-filtro select:focus {
    border-color: #2563eb;
}

.btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    padding: 10px 15px;
    border: none;
    border-radius: 7px;
    text-decoration: none;
    font-size: 13px;
    font-weight: 600;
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

.btn-abono {
    background: #dcfce7;
    color: #166534;
}

.btn-historial {
    background: #e0e7ff;
    color: #3730a3;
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
    min-width: 1350px;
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

.nombre-pasajero {
    color: #10213b;
    font-weight: 700;
}

.dato-secundario {
    display: block;
    margin-top: 4px;
    color: #94a3b8;
    font-size: 11px;
}

.valor-dinero {
    font-weight: 600;
    color: #334155;
    white-space: nowrap;
}

.valor-pendiente {
    color: #dc2626;
    font-weight: 700;
    white-space: nowrap;
}

.etiqueta-estado {
    display: inline-block;
    padding: 5px 10px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: 700;
}

.etiqueta-inscrito {
    background: #dcfce7;
    color: #15803d;
}

.etiqueta-cancelado {
    background: #fee2e2;
    color: #b91c1c;
}

.acciones {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 6px;
    min-width: 260px;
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

@media(max-width: 650px) {

    .filtros {
        flex-direction: column;
        align-items: stretch;
    }

    .campo-filtro select {
        width: 100%;
        min-width: 0;
        box-sizing: border-box;
    }

    .filtros .btn {
        width: 100%;
        box-sizing: border-box;
    }

    .encabezado-pasajeros {
        align-items: flex-start;
    }

}

</style>

</head>

<body>

<div class="contenedor">

    <?php require_once __DIR__ . "/../../includes/sidebar.php"; ?>

    <main class="contenido">

        <header class="topbar">

            <h2>Pasajeros</h2>

            <span>
                <?php echo escaparPasajero($_SESSION["nombre"] ?? "Usuario"); ?>
            </span>

        </header>

        <section class="seccion">

            <div class="encabezado-pasajeros">

                <div>

                    <h2>Administración de pasajeros</h2>

                    <p>
                        Consulta los pasajeros, los niños registrados y sus pagos.
                    </p>

                </div>

                <a
                    href="registrar.php<?php echo $viaje_id > 0 ? '?viaje_id=' . $viaje_id : ''; ?>"
                    class="btn btn-principal"
                >
                    + Registrar pasajero
                </a>

            </div>

            <?php if ($mensaje !== ""): ?>

                <div class="mensaje <?php echo $tipo_mensaje === "success" ? "success" : "error"; ?>">
                    <?php echo escaparPasajero($mensaje); ?>
                </div>

            <?php endif; ?>

            <?php if (($_GET["accion"] ?? "") === "pagar"): ?>

                <div class="mensaje success">
                    Selecciona el pasajero al que deseas registrar un abono.
                    También puedes consultar su historial de pagos.
                </div>

            <?php endif; ?>

            <form method="GET" class="filtros">

                <div class="campo-filtro">

                    <label for="viaje_id">Filtrar por viaje</label>

                    <select name="viaje_id" id="viaje_id">

                        <option value="0">Todos los viajes</option>

                        <?php foreach ($viajes as $viaje): ?>

                            <option
                                value="<?php echo (int)$viaje["id"]; ?>"
                                <?php echo ($viaje_id == $viaje["id"]) ? "selected" : ""; ?>
                            >
                                <?php
                                echo escaparPasajero(
                                    $viaje["destino"] . " - " .
                                    date("d/m/Y", strtotime($viaje["fecha_salida"]))
                                );
                                ?>
                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>

                <button type="submit" class="btn btn-filtrar">
                    ⌕ Filtrar
                </button>

                <a href="listar.php" class="btn btn-limpiar">
                    Limpiar filtro
                </a>

            </form>

            <div class="tabla-contenedor">

                <table>

                    <thead>

                        <tr>
                            <th>Adulto responsable</th>
                            <th>Documento</th>
                            <th>Teléfono</th>
                            <th>Viaje</th>
                            <th>Niños menores de 5 años</th>
                            <th>Niños de 5 años o más</th>
                            <th>Precio por cupo</th>
                            <th>Total seguros</th>
                            <th>Total familia</th>
                            <th>Pagado</th>
                            <th>Saldo pendiente</th>
                            <th>Estado</th>
                            <th>Acciones</th>
                        </tr>

                    </thead>

                    <tbody>

                    <?php if ($pasajeros->num_rows > 0): ?>

                        <?php while ($p = $pasajeros->fetch_assoc()): ?>

                            <?php

                            $pagado = (float)$p["total_pagado"];

                            $precio = (float)$p["precio_venta"];

                            $cantidad_ninos = (int)$p["cantidad_ninos"];

                            $cantidad_ninos_mayores = (int)$p["cantidad_ninos_mayores"];

                            $valor_seguro_nino = (float)$p["valor_seguro_nino"];

                            $total_seguro_ninos = (float)$p["total_seguro_ninos"];

                            $precio_cupo = (float)$p["precio_cupo"];

                            // Compatibilidad con registros antiguos.
                            if ($precio_cupo <= 0) {

                                if ($cantidad_ninos === 0 && $cantidad_ninos_mayores === 0) {
                                    $precio_cupo = $precio;
                                } else {
                                    $cantidad_cupos_registrados = 1 + $cantidad_ninos_mayores;

                                    if ($cantidad_cupos_registrados > 0) {
                                        $precio_cupo = max(
                                            0,
                                            ($precio - $total_seguro_ninos) / $cantidad_cupos_registrados
                                        );
                                    }
                                }
                            }

                            // El seguro se calcula por cada niño menor de 5 años.
                            $total_seguro_calculado = $cantidad_ninos * $valor_seguro_nino;

                            // Se utiliza el cálculo actual para evitar diferencias.
                            $total_seguro_ninos = $total_seguro_calculado;

                            // Adulto responsable + niños de 5 años o más.
                            $cantidad_cupos = 1 + $cantidad_ninos_mayores;

                            $total_cupos = $precio_cupo * $cantidad_cupos;

                            // Total pendiente.
                            $pendiente = max(0, $precio - $pagado);

                            ?>

                            <tr>

                                <td>
                                    <span class="nombre-pasajero">
                                        <?php echo escaparPasajero($p["nombre"]); ?>
                                    </span>
                                </td>

                                <td>
                                    <?php echo escaparPasajero($p["cedula"]); ?>
                                </td>

                                <td>
                                    <?php echo escaparPasajero($p["telefono"]); ?>
                                </td>

                                <td>

                                    <strong>
                                        <?php echo escaparPasajero($p["destino"]); ?>
                                    </strong>

                                    <span class="dato-secundario">
                                        <?php echo date("d/m/Y", strtotime($p["fecha_salida"])); ?>
                                    </span>

                                </td>

                                <td>

                                    <?php if ($cantidad_ninos > 0): ?>

                                        <strong>
                                            <?php echo $cantidad_ninos; ?>
                                            <?php echo $cantidad_ninos === 1 ? " niño" : " niños"; ?>
                                        </strong>

                                        <span class="dato-secundario">
                                            Solamente seguro
                                        </span>

                                        <span class="dato-secundario">
                                            Seguro individual:
                                            <?php echo dineroPasajeros($valor_seguro_nino); ?>
                                        </span>

                                    <?php else: ?>

                                        0 niños

                                    <?php endif; ?>

                                </td>

                                <td>

                                    <?php if ($cantidad_ninos_mayores > 0): ?>

                                        <strong>
                                            <?php echo $cantidad_ninos_mayores; ?>
                                            <?php echo $cantidad_ninos_mayores === 1 ? " niño" : " niños"; ?>
                                        </strong>

                                        <span class="dato-secundario">
                                            Pagan cupo completo
                                        </span>

                                    <?php else: ?>

                                        0 niños

                                    <?php endif; ?>

                                </td>

                                <td class="valor-dinero">

                                    <?php echo dineroPasajeros($precio_cupo); ?>

                                    <span class="dato-secundario">
                                        <?php echo $cantidad_cupos; ?>
                                        <?php echo $cantidad_cupos === 1 ? " cupo cobrado" : " cupos cobrados"; ?>
                                    </span>

                                    <span class="dato-secundario">
                                        Total: <?php echo dineroPasajeros($total_cupos); ?>
                                    </span>

                                </td>

                                <td class="valor-dinero">
                                    <?php echo dineroPasajeros($total_seguro_ninos); ?>
                                </td>

                                <td class="valor-dinero">
                                    <?php echo dineroPasajeros($precio); ?>
                                </td>

                                <td style="color:#15803d;font-weight:600;">
                                    <?php echo dineroPasajeros($pagado); ?>
                                </td>

                                <td class="valor-pendiente">
                                    <?php echo dineroPasajeros($pendiente); ?>
                                </td>

                                <td>

                                    <?php if ($p["estado"] === "inscrito"): ?>

                                        <span class="etiqueta-estado etiqueta-inscrito">
                                            Inscrito
                                        </span>

                                    <?php else: ?>

                                        <span class="etiqueta-estado etiqueta-cancelado">
                                            Cancelado
                                        </span>

                                    <?php endif; ?>

                                </td>

                                <td>

                                    <div class="acciones">

                                        <a
                                            href="editar.php?id=<?php echo (int)$p["id"]; ?>"
                                            class="btn btn-editar"
                                        >
                                            ✏ Editar
                                        </a>

                                        <?php if ($p["estado"] === "inscrito" && $pendiente > 0): ?>

                                            <a
                                                href="../pagos/registrar_pasajero.php?pasajero_id=<?php echo (int)$p["id"]; ?>"
                                                class="btn btn-abono"
                                            >
                                                + Abono
                                            </a>

                                        <?php endif; ?>

                                        <a
                                            href="../pagos/historial_pasajero.php?pasajero_id=<?php echo (int)$p["id"]; ?>"
                                            class="btn btn-historial"
                                        >
                                            Ver pagos
                                        </a>

                                    </div>

                                </td>

                            </tr>

                        <?php endwhile; ?>

                    <?php else: ?>

                        <tr>

                            <td colspan="13" class="sin-registros">

                                <strong>No hay pasajeros registrados.</strong>

                                Cuando registres pasajeros, aparecerán aquí.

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

$stmt->close();
$conexion->close();

?>
