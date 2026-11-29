
<?php

require_once __DIR__ . "/../../includes/seguridad.php";
require_once __DIR__ . "/../../conexion.php";

verificar_sesion();

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$error = "";
$mensaje = "";

function escapar($valor) {
    return htmlspecialchars((string)($valor ?? ""), ENT_QUOTES, "UTF-8");
}

function pesos($valor) {
    return "$" . number_format((float)$valor, 0, ",", ".");
}

function calcularSubtotal($precio, $cantidad, $personas, $unidad) {

    $precio = (float)$precio;
    $cantidad = (int)$cantidad;
    $personas = (int)$personas;
    $unidad = strtolower(trim((string)$unidad));

    switch ($unidad) {

        case "persona":
        case "persona_noche":
            return $precio * $cantidad * $personas;

        default:
            return $precio * $cantidad;
    }
}

function nombreUnidad($unidad) {

    $unidades = [
        "persona" => "Por persona",
        "noche" => "Por noche",
        "habitacion" => "Por habitación",
        "persona_noche" => "Por persona y noche",
        "grupo" => "Por grupo",
        "vehiculo" => "Por vehículo",
        "servicio" => "Por servicio",
        "unidad" => "Por unidad"
    ];

    return $unidades[$unidad] ?? ucfirst(str_replace("_", " ", $unidad));
}

/* =========================================
   CONSULTAR PLAN
========================================= */

$plan_id = (int)($_GET["plan_id"] ?? $_POST["plan_id"] ?? 0);

if ($plan_id <= 0) {
    header("Location: listar.php");
    exit;
}

$stmt = $conexion->prepare("
    SELECT
        pl.id,
        pl.nombre,
        pl.modalidad,
        pl.descripcion,
        pl.dias,
        pl.noches,
        pl.precio_venta_persona,
        pl.ciudad_id,
        pl.estado,
        c.nombre AS ciudad
    FROM planes_viaje pl
    INNER JOIN ciudades c
        ON c.id = pl.ciudad_id
    WHERE pl.id = ?
    LIMIT 1
");

$stmt->bind_param("i", $plan_id);
$stmt->execute();

$plan = $stmt->get_result()->fetch_assoc();

$stmt->close();

if (!$plan) {
    header("Location: listar.php");
    exit;
}

/* =========================================
   AGREGAR O ELIMINAR SERVICIO
========================================= */

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if ($plan["estado"] !== "activo") {

        $error = "El plan está inactivo y no permite modificaciones.";

    } else {

        $accion = $_POST["accion"] ?? "";

        /* =================================
           AGREGAR SERVICIO
        ================================= */

        if ($accion === "agregar") {

            $servicio_id = (int)($_POST["servicio_id"] ?? 0);

            $cantidad = filter_var(
                $_POST["cantidad"] ?? null,
                FILTER_VALIDATE_INT
            );

            $personas = filter_var(
                $_POST["personas"] ?? null,
                FILTER_VALIDATE_INT
            );

            if ($servicio_id <= 0) {

                $error = "Selecciona un servicio.";

            } elseif (
                $cantidad === false ||
                $cantidad < 1 ||
                $personas === false ||
                $personas < 1
            ) {

                $error = "La cantidad y el número de personas deben ser mayores que cero.";

            } else {

                /*
                   VERIFICAR QUE EL SERVICIO:
                   - ESTÉ ACTIVO.
                   - PERTENEZCA A UN PROVEEDOR ACTIVO.
                   - ESTÉ ASOCIADO A LA CIUDAD DEL PLAN.
                */

                $stmt = $conexion->prepare("
                    SELECT
                        ps.id,
                        ps.proveedor_id,
                        ps.nombre_servicio,
                        ps.unidad_cobro,
                        ps.precio,
                        pr.nombre AS proveedor,
                        pr.tipo
                    FROM proveedor_servicios ps
                    INNER JOIN proveedores pr
                        ON pr.id = ps.proveedor_id
                    INNER JOIN proveedor_ciudad pc
                        ON pc.proveedor_id = pr.id
                    WHERE ps.id = ?
                      AND pc.ciudad_id = ?
                      AND ps.estado = 'activo'
                      AND pr.estado = 1
                    LIMIT 1
                ");

                $stmt->bind_param(
                    "ii",
                    $servicio_id,
                    $plan["ciudad_id"]
                );

                $stmt->execute();

                $servicio = $stmt->get_result()->fetch_assoc();

                $stmt->close();

                if (!$servicio) {

                    $error = "El servicio no está activo o no pertenece a esta ciudad.";

                } else {

                    /* EVITAR SERVICIOS DUPLICADOS */

                    $stmt = $conexion->prepare("
                        SELECT id
                        FROM plan_servicios
                        WHERE plan_id = ?
                          AND proveedor_servicio_id = ?
                        LIMIT 1
                    ");

                    $stmt->bind_param(
                        "ii",
                        $plan_id,
                        $servicio_id
                    );

                    $stmt->execute();

                    $duplicado = $stmt->get_result()->num_rows > 0;

                    $stmt->close();

                    if ($duplicado) {

                        $error = "Este servicio ya está agregado al plan.";

                    } else {

                        $proveedor_id = (int)$servicio["proveedor_id"];
                        $nombre_servicio = $servicio["nombre_servicio"];
                        $unidad_cobro = $servicio["unidad_cobro"];
                        $precio = (float)$servicio["precio"];
                        $tipo = trim($servicio["tipo"] ?? "");
                        $observaciones = "";

                        if ($tipo === "") {
                            $tipo = "Otro";
                        }

                        try {

                            $conexion->begin_transaction();

                            $stmt = $conexion->prepare("
                                INSERT INTO plan_servicios (
                                    plan_id,
                                    proveedor_servicio_id,
                                    proveedor_id,
                                    nombre_servicio,
                                    unidad_cobro,
                                    tipo,
                                    precio,
                                    cantidad,
                                    personas,
                                    observaciones
                                )
                                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                            ");

                            $stmt->bind_param(
                                "iiisssdiis",
                                $plan_id,
                                $servicio_id,
                                $proveedor_id,
                                $nombre_servicio,
                                $unidad_cobro,
                                $tipo,
                                $precio,
                                $cantidad,
                                $personas,
                                $observaciones
                            );

                            $stmt->execute();
                            $stmt->close();

                            $conexion->commit();

                            header(
                                "Location: agregar_servicios.php?plan_id=" .
                                $plan_id . "&agregado=1"
                            );

                            exit;

                        } catch (Throwable $e) {

                            $conexion->rollback();

                            $error = "No fue posible agregar el servicio. Verifica la información e inténtalo nuevamente.";
                        }
                    }
                }
            }

        /* =================================
           ELIMINAR SERVICIO
        ================================= */

        } elseif ($accion === "eliminar") {

            $servicio_plan_id = (int)(
                $_POST["servicio_plan_id"] ?? 0
            );

            if ($servicio_plan_id <= 0) {

                $error = "El servicio seleccionado no es válido.";

            } else {

                $stmt = $conexion->prepare("
                    DELETE FROM plan_servicios
                    WHERE id = ?
                      AND plan_id = ?
                ");

                $stmt->bind_param(
                    "ii",
                    $servicio_plan_id,
                    $plan_id
                );

                $stmt->execute();

                $eliminado = $stmt->affected_rows;

                $stmt->close();

                if ($eliminado > 0) {

                    header(
                        "Location: agregar_servicios.php?plan_id=" .
                        $plan_id . "&eliminado=1"
                    );

                    exit;

                } else {

                    $error = "No se encontró el servicio seleccionado.";
                }
            }
        }
    }
}

/* =========================================
   MENSAJES
========================================= */

if (isset($_GET["agregado"])) {
    $mensaje = "Servicio agregado correctamente.";
}

if (isset($_GET["eliminado"])) {
    $mensaje = "Servicio eliminado correctamente.";
}

/* =========================================
   PROVEEDORES Y SERVICIOS DE LA CIUDAD
========================================= */

$stmt = $conexion->prepare("
    SELECT
        pr.id AS proveedor_id,
        pr.nombre AS proveedor,
        pr.tipo AS tipo_proveedor,
        ps.id AS servicio_id,
        ps.nombre_servicio,
        ps.unidad_cobro,
        ps.precio
    FROM proveedores pr
    INNER JOIN proveedor_ciudad pc
        ON pc.proveedor_id = pr.id
    INNER JOIN proveedor_servicios ps
        ON ps.proveedor_id = pr.id
    WHERE pc.ciudad_id = ?
      AND pr.estado = 1
      AND ps.estado = 'activo'
    ORDER BY
        pr.tipo ASC,
        pr.nombre ASC,
        ps.nombre_servicio ASC
");

$stmt->bind_param("i", $plan["ciudad_id"]);
$stmt->execute();

$servicios_disponibles = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$stmt->close();

/* =========================================
   ORGANIZAR TIPOS Y PROVEEDORES
========================================= */

$tipos_proveedores = [];
$proveedores_disponibles = [];

foreach ($servicios_disponibles as $servicio) {

    $tipo_proveedor = trim($servicio["tipo_proveedor"] ?? "");

    if ($tipo_proveedor === "") {
        $tipo_proveedor = "Otro";
    }

    $proveedor_id = (int)$servicio["proveedor_id"];

    if (!in_array($tipo_proveedor, $tipos_proveedores, true)) {
        $tipos_proveedores[] = $tipo_proveedor;
    }

    $proveedores_disponibles[$proveedor_id] = [
        "id" => $proveedor_id,
        "nombre" => $servicio["proveedor"],
        "tipo" => $tipo_proveedor
    ];
}

/* =========================================
   SERVICIOS YA AGREGADOS
========================================= */

$stmt = $conexion->prepare("
    SELECT
        ps.id,
        ps.nombre_servicio,
        ps.unidad_cobro,
        ps.precio,
        ps.cantidad,
        ps.personas,
        ps.observaciones,
        ps.tipo,
        pr.id AS proveedor_id,
        pr.nombre AS proveedor
    FROM plan_servicios ps
    INNER JOIN proveedores pr
        ON pr.id = ps.proveedor_id
    WHERE ps.plan_id = ?
    ORDER BY ps.id ASC
");

$stmt->bind_param("i", $plan_id);
$stmt->execute();

$resultado = $stmt->get_result();

$lista_servicios = [];

$total_plan = 0;

while ($fila = $resultado->fetch_assoc()) {

    $subtotal = calcularSubtotal(
        $fila["precio"],
        $fila["cantidad"],
        $fila["personas"],
        $fila["unidad_cobro"]
    );

    $fila["subtotal"] = $subtotal;

    $total_plan += $subtotal;

    $lista_servicios[] = $fila;
}

$stmt->close();

?>

<!DOCTYPE html>
<html lang="es">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Servicios del plan</title>

<link rel="stylesheet" href="../../assets/css/estilos.css">

<style>

.contenedor-plan {
    background: white;
    padding: 25px;
    border-radius: 12px;
    margin: 20px 0;
}

.informacion-plan {
    background: #10213b;
    color: white;
    padding: 22px;
    border-radius: 10px;
    margin-bottom: 22px;
}

.informacion-plan h2 {
    margin-top: 0;
}

.informacion-plan p {
    color: #dbeafe;
    margin-bottom: 7px;
}

.formulario-servicio {
    background: #f8fafc;
    padding: 20px;
    border-radius: 10px;
    margin-bottom: 25px;
}

.grupo {
    margin-bottom: 16px;
}

.grupo label {
    display: block;
    font-weight: 600;
    margin-bottom: 7px;
    color: #334155;
}

.grupo input,
.grupo select {
    width: 100%;
    padding: 11px;
    border: 1px solid #cbd5e1;
    border-radius: 7px;
    box-sizing: border-box;
    background: white;
}

.grupo select:disabled {
    background: #e2e8f0;
    cursor: not-allowed;
}

.ayuda {
    display: block;
    color: #64748b;
    font-size: 12px;
    margin-top: 6px;
    line-height: 1.5;
}

.fila-formulario {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 15px;
}

.btn {
    display: inline-block;
    padding: 10px 15px;
    border: none;
    border-radius: 7px;
    text-decoration: none;
    cursor: pointer;
    font-weight: 600;
    font-size: 13px;
}

.btn-principal {
    background: #10213b;
    color: white;
}

.btn-volver {
    background: #e2e8f0;
    color: #334155;
}

.btn-eliminar {
    background: #fee2e2;
    color: #991b1b;
}

.alerta {
    padding: 13px;
    border-radius: 7px;
    margin-bottom: 18px;
}

.alerta-error {
    background: #fee2e2;
    color: #991b1b;
}

.alerta-ok {
    background: #dcfce7;
    color: #166534;
}

.tabla-responsive {
    overflow-x: auto;
}

.tabla {
    width: 100%;
    min-width: 850px;
    border-collapse: collapse;
}

.tabla th,
.tabla td {
    padding: 12px;
    text-align: left;
    border-bottom: 1px solid #e5e7eb;
}

.tabla th {
    background: #f1f5f9;
    color: #334155;
}

.resumen-costos {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 15px;
    margin-top: 25px;
}

.tarjeta-costo {
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    padding: 18px;
    border-radius: 9px;
}

.tarjeta-costo small {
    display: block;
    color: #64748b;
    margin-bottom: 8px;
}

.tarjeta-costo strong {
    color: #10213b;
    font-size: 21px;
}

.nota {
    background: #eff6ff;
    color: #1e40af;
    padding: 13px;
    border-radius: 7px;
    margin-top: 15px;
    font-size: 13px;
    line-height: 1.5;
}

@media(max-width:700px) {

    .contenedor-plan {
        padding: 15px;
    }

    .fila-formulario,
    .resumen-costos {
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

            <h3>Servicios del plan</h3>

            <span>
                <?= escapar($_SESSION["nombre"] ?? "Usuario"); ?>
            </span>

        </header>

        <section class="seccion">

            <div class="contenedor-plan">

                <!-- INFORMACIÓN DEL PLAN -->

                <div class="informacion-plan">

                    <h2><?= escapar($plan["nombre"]); ?></h2>

                    <p>
                        <strong>Ciudad:</strong>
                        <?= escapar($plan["ciudad"]); ?>
                    </p>

                    <p>
                        <strong>Modalidad:</strong>
                        <?= escapar($plan["modalidad"] ?: "No definida"); ?>
                    </p>

                    <p>
                        <strong>Duración:</strong>
                        <?= (int)$plan["dias"]; ?>
                        <?= (int)$plan["dias"] === 1 ? "día" : "días"; ?>
                        /
                        <?= (int)$plan["noches"]; ?>
                        <?= (int)$plan["noches"] === 1 ? "noche" : "noches"; ?>
                    </p>

                    <p>
                        <strong>Precio de referencia por persona:</strong>
                        <?= pesos($plan["precio_venta_persona"]); ?>
                    </p>

                </div>

                <!-- MENSAJES -->

                <?php if ($error !== ""): ?>

                    <div class="alerta alerta-error">
                        <?= escapar($error); ?>
                    </div>

                <?php endif; ?>

                <?php if ($mensaje !== ""): ?>

                    <div class="alerta alerta-ok">
                        <?= escapar($mensaje); ?>
                    </div>

                <?php endif; ?>

                <!-- AGREGAR SERVICIOS -->

                <?php if ($plan["estado"] === "activo"): ?>

                    <div class="formulario-servicio">

                        <h2>Seleccionar proveedores y servicios</h2>

                        <p>
                            Selecciona un tipo de proveedor, el proveedor
                            y el servicio que deseas incluir en este plan.
                            Puedes agregar varios proveedores y servicios
                            disponibles para la ciudad.
                        </p>

                        <?php if (count($servicios_disponibles) > 0): ?>

                            <form method="POST">

                                <input
                                    type="hidden"
                                    name="plan_id"
                                    value="<?= $plan_id; ?>"
                                >

                                <input
                                    type="hidden"
                                    name="accion"
                                    value="agregar"
                                >

                                <div class="grupo">

                                    <label for="tipo_proveedor">
                                        Tipo de proveedor *
                                    </label>

                                    <select id="tipo_proveedor" required>

                                        <option value="">
                                            Seleccionar tipo de proveedor
                                        </option>

                                        <?php foreach ($tipos_proveedores as $tipo_proveedor): ?>

                                            <option value="<?= escapar($tipo_proveedor); ?>">
                                                <?= escapar($tipo_proveedor); ?>
                                            </option>

                                        <?php endforeach; ?>

                                    </select>

                                </div>

                                <div class="grupo">

                                    <label for="proveedor">
                                        Proveedor *
                                    </label>

                                    <select id="proveedor" disabled required>

                                        <option value="">
                                            Primero selecciona un tipo
                                        </option>

                                        <?php foreach ($proveedores_disponibles as $proveedor): ?>

                                            <option
                                                value="<?= (int)$proveedor["id"]; ?>"
                                                data-tipo="<?= escapar($proveedor["tipo"]); ?>"
                                            >
                                                <?= escapar($proveedor["nombre"]); ?>
                                            </option>

                                        <?php endforeach; ?>

                                    </select>

                                    <small class="ayuda">
                                        Se mostrarán los proveedores registrados
                                        para el tipo seleccionado.
                                    </small>

                                </div>

                                <div class="grupo">

                                    <label for="servicio_id">
                                        Servicio disponible *
                                    </label>

                                    <select
                                        name="servicio_id"
                                        id="servicio_id"
                                        disabled
                                        required
                                    >

                                        <option value="">
                                            Primero selecciona un proveedor
                                        </option>

                                        <?php foreach ($servicios_disponibles as $servicio): ?>

                                            <option
                                                value="<?= (int)$servicio["servicio_id"]; ?>"
                                                data-proveedor="<?= (int)$servicio["proveedor_id"]; ?>"
                                            >
                                                <?= escapar(
                                                    $servicio["nombre_servicio"] .
                                                    " - " .
                                                    pesos($servicio["precio"]) .
                                                    " / " .
                                                    nombreUnidad($servicio["unidad_cobro"])
                                                ); ?>
                                            </option>

                                        <?php endforeach; ?>

                                    </select>

                                </div>

                                <div class="fila-formulario">

                                    <div class="grupo">

                                        <label for="cantidad">
                                            Cantidad *
                                        </label>

                                        <input
                                            type="number"
                                            name="cantidad"
                                            id="cantidad"
                                            min="1"
                                            value="1"
                                            required
                                        >

                                        <small class="ayuda">
                                            Cantidad de unidades o servicios contratados.
                                        </small>

                                    </div>

                                    <div class="grupo">

                                        <label for="personas">
                                            Número de personas *
                                        </label>

                                        <input
                                            type="number"
                                            name="personas"
                                            id="personas"
                                            min="1"
                                            value="1"
                                            required
                                        >

                                        <small class="ayuda">
                                            Se utiliza para servicios cobrados por persona.
                                        </small>

                                    </div>

                                </div>

                                <button
                                    type="submit"
                                    class="btn btn-principal"
                                >
                                    Agregar servicio al plan
                                </button>

                            </form>

                        <?php else: ?>

                            <div class="alerta alerta-error">
                                No hay proveedores con servicios activos
                                registrados para esta ciudad.

                                Primero debes registrar los proveedores,
                                asignarlos a esta ciudad y agregar sus servicios.
                            </div>

                        <?php endif; ?>

                    </div>

                <?php else: ?>

                    <div class="alerta alerta-error">
                        Este plan está inactivo. No se pueden modificar sus servicios.
                    </div>

                <?php endif; ?>

                <!-- SERVICIOS INCLUIDOS -->

                <h2>Servicios incluidos en el plan</h2>

                <div class="tabla-responsive">

                    <table class="tabla">

                        <thead>

                            <tr>
                                <th>Tipo</th>
                                <th>Proveedor</th>
                                <th>Servicio</th>
                                <th>Unidad de cobro</th>
                                <th>Precio unitario</th>
                                <th>Cantidad</th>
                                <th>Personas</th>
                                <th>Costo total</th>
                                <th>Acciones</th>
                            </tr>

                        </thead>

                        <tbody>

                            <?php if (count($lista_servicios) > 0): ?>

                                <?php foreach ($lista_servicios as $servicio): ?>

                                    <tr>

                                        <td>
                                            <?= escapar($servicio["tipo"]); ?>
                                        </td>

                                        <td>
                                            <?= escapar($servicio["proveedor"]); ?>
                                        </td>

                                        <td>
                                            <?= escapar($servicio["nombre_servicio"]); ?>
                                        </td>

                                        <td>
                                            <?= escapar(nombreUnidad($servicio["unidad_cobro"])); ?>
                                        </td>

                                        <td>
                                            <?= pesos($servicio["precio"]); ?>
                                        </td>

                                        <td>
                                            <?= (int)$servicio["cantidad"]; ?>
                                        </td>

                                        <td>
                                            <?= (int)$servicio["personas"]; ?>
                                        </td>

                                        <td>
                                            <strong>
                                                <?= pesos($servicio["subtotal"]); ?>
                                            </strong>
                                        </td>

                                        <td>

                                            <?php if ($plan["estado"] === "activo"): ?>

                                                <form
                                                    method="POST"
                                                    onsubmit="return confirm('¿Eliminar este servicio del plan?');"
                                                >

                                                    <input
                                                        type="hidden"
                                                        name="plan_id"
                                                        value="<?= $plan_id; ?>"
                                                    >

                                                    <input
                                                        type="hidden"
                                                        name="accion"
                                                        value="eliminar"
                                                    >

                                                    <input
                                                        type="hidden"
                                                        name="servicio_plan_id"
                                                        value="<?= (int)$servicio["id"]; ?>"
                                                    >

                                                    <button
                                                        type="submit"
                                                        class="btn btn-eliminar"
                                                    >
                                                        Eliminar
                                                    </button>

                                                </form>

                                            <?php else: ?>

                                                -

                                            <?php endif; ?>

                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            <?php else: ?>

                                <tr>

                                    <td colspan="9" style="text-align:center;">
                                        Todavía no hay servicios agregados a este plan.
                                    </td>

                                </tr>

                            <?php endif; ?>

                        </tbody>

                    </table>

                </div>

                <!-- RESUMEN DE COSTOS -->

                <div class="resumen-costos">

                    <div class="tarjeta-costo">

                        <small>Costo total de los servicios del plan</small>

                        <strong>
                            <?= pesos($total_plan); ?>
                        </strong>

                    </div>

                    <div class="tarjeta-costo">

                        <small>Precio de referencia por persona</small>

                        <strong>
                            <?= pesos($plan["precio_venta_persona"]); ?>
                        </strong>

                    </div>

                </div>

                <div class="nota">

                    <strong>Importante:</strong>

                    Este resumen muestra el costo de los servicios configurados
                    en la plantilla del plan. No representa todavía el costo
                    definitivo ni la ganancia de un viaje.

                    Esos valores se calcularán al organizar el viaje, teniendo
                    en cuenta sus pasajeros, servicios contratados y gastos.
                    El costo del bus se distribuirá entre los adultos, según
                    la regla definida para los viajes.

                </div>

                <br>

                <a href="listar.php" class="btn btn-volver">
                    Volver a planes
                </a>

            </div>

        </section>

    </main>

</div>

<script>

/* =========================================
   FILTRAR PROVEEDORES POR TIPO
========================================= */

const tipoSelect = document.getElementById("tipo_proveedor");
const proveedorSelect = document.getElementById("proveedor");
const servicioSelect = document.getElementById("servicio_id");

if (tipoSelect && proveedorSelect && servicioSelect) {

    const proveedoresOriginales = Array.from(
        proveedorSelect.querySelectorAll("option")
    ).slice(1);

    const serviciosOriginales = Array.from(
        servicioSelect.querySelectorAll("option")
    ).slice(1);

    tipoSelect.addEventListener("change", function () {

        const tipoSeleccionado = this.value;

        proveedorSelect.innerHTML = "";
        servicioSelect.innerHTML = "";

        proveedorSelect.add(
            new Option(
                tipoSeleccionado
                    ? "Seleccionar proveedor"
                    : "Primero selecciona un tipo",
                ""
            )
        );

        servicioSelect.add(
            new Option("Primero selecciona un proveedor", "")
        );

        servicioSelect.disabled = true;
        proveedorSelect.disabled = true;

        if (!tipoSeleccionado) {
            return;
        }

        let cantidadProveedores = 0;

        proveedoresOriginales.forEach(function (opcion) {

            if (opcion.dataset.tipo === tipoSeleccionado) {

                proveedorSelect.add(
                    new Option(opcion.textContent, opcion.value)
                );

                cantidadProveedores++;
            }

        });

        proveedorSelect.disabled = cantidadProveedores === 0;

        if (cantidadProveedores === 0) {

            proveedorSelect.innerHTML = "";

            proveedorSelect.add(
                new Option("No hay proveedores disponibles", "")
            );
        }

    });

    /* =====================================
       CARGAR SERVICIOS DEL PROVEEDOR
    ===================================== */

    function cargarServicios(proveedorSeleccionado) {

        servicioSelect.innerHTML = "";

        servicioSelect.add(
            new Option("Seleccionar servicio", "")
        );

        let cantidadServicios = 0;

        serviciosOriginales.forEach(function (opcion) {

            if (opcion.dataset.proveedor === proveedorSeleccionado) {

                servicioSelect.add(
                    new Option(opcion.textContent, opcion.value)
                );

                cantidadServicios++;
            }

        });

        servicioSelect.disabled = cantidadServicios === 0;

        if (cantidadServicios === 0) {

            servicioSelect.innerHTML = "";

            servicioSelect.add(
                new Option(
                    "Este proveedor no tiene servicios disponibles",
                    ""
                )
            );
        }
    }

    proveedorSelect.addEventListener("change", function () {

        const proveedorSeleccionado = this.value;

        if (!proveedorSeleccionado) {

            servicioSelect.innerHTML = "";

            servicioSelect.add(
                new Option(
                    "Primero selecciona un proveedor",
                    ""
                )
            );

            servicioSelect.disabled = true;

            return;
        }

        cargarServicios(proveedorSeleccionado);

    });

}

</script>

</body>
</html>

<?php
$conexion->close();
?>
