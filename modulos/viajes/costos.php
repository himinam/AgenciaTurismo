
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

/* =========================================
   VALIDAR VIAJE
========================================= */

$viaje_id = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT);

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $viaje_id = filter_input(INPUT_POST, "viaje_id", FILTER_VALIDATE_INT);
}

if (!$viaje_id || $viaje_id <= 0) {
    die("Viaje no válido.");
}

/* =========================================
   CONSULTAR VIAJE
========================================= */

$stmt = $conexion->prepare("
    SELECT
        id,
        destino,
        ciudad_id,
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

if (!$viaje || empty($viaje["ciudad_id"])) {
    die("El viaje no existe o no tiene una ciudad asociada.");
}

$ciudad_id = (int)$viaje["ciudad_id"];

/* =========================================
   CONSULTAR SERVICIOS DISPONIBLES
========================================= */

$stmt = $conexion->prepare("
    SELECT
        ps.id,
        ps.nombre_servicio,
        ps.unidad_cobro,
        ps.precio,
        p.id AS proveedor_id,
        p.nombre AS proveedor_nombre
    FROM proveedor_servicios ps
    INNER JOIN proveedores p
        ON p.id = ps.proveedor_id
    INNER JOIN proveedor_ciudad pc
        ON pc.proveedor_id = p.id
    WHERE pc.ciudad_id = ?
      AND ps.estado = 'activo'
      AND p.estado = 'activo'
    ORDER BY p.nombre ASC, ps.nombre_servicio ASC
");

$stmt->bind_param("i", $ciudad_id);
$stmt->execute();

$servicios = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$stmt->close();

/* =========================================
   GUARDAR SERVICIO EN EL VIAJE
========================================= */

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $servicio_id = filter_input(INPUT_POST, "servicio_id", FILTER_VALIDATE_INT);
    $cantidad_texto = trim($_POST["cantidad"] ?? "");
    $observaciones = trim($_POST["observaciones"] ?? "");

    if (!$servicio_id || $servicio_id <= 0) {

        $error = "Selecciona un servicio.";

    } elseif (
        !is_numeric($cantidad_texto) ||
        (float)$cantidad_texto <= 0
    ) {

        $error = "La cantidad debe ser mayor que cero.";

    } else {

        $cantidad = (float)$cantidad_texto;

        $stmt = $conexion->prepare("
            SELECT
                ps.id,
                ps.nombre_servicio,
                ps.unidad_cobro,
                ps.precio,
                p.id AS proveedor_id,
                p.nombre AS proveedor_nombre
            FROM proveedor_servicios ps
            INNER JOIN proveedores p
                ON p.id = ps.proveedor_id
            INNER JOIN proveedor_ciudad pc
                ON pc.proveedor_id = p.id
            WHERE ps.id = ?
              AND pc.ciudad_id = ?
              AND ps.estado = 'activo'
              AND p.estado = 'activo'
            LIMIT 1
        ");

        $stmt->bind_param("ii", $servicio_id, $ciudad_id);
        $stmt->execute();

        $servicio = $stmt->get_result()->fetch_assoc();

        $stmt->close();

        if (!$servicio) {

            $error = "El servicio seleccionado no está disponible para esta ciudad.";

        } else {

            $precio = (float)$servicio["precio"];
            $subtotal = $precio * $cantidad;

            $proveedor_id = (int)$servicio["proveedor_id"];
            $proveedor_nombre = $servicio["proveedor_nombre"];
            $nombre_servicio = $servicio["nombre_servicio"];
            $unidad_cobro = $servicio["unidad_cobro"];

            $stmt = $conexion->prepare("
                INSERT INTO viaje_servicios (
                    viaje_id,
                    ciudad_id,
                    proveedor_id,
                    proveedor_servicio_id,
                    proveedor_nombre,
                    nombre_servicio,
                    unidad_cobro,
                    precio_unitario,
                    cantidad,
                    subtotal,
                    observaciones
                )
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");

            $stmt->bind_param(
                "iiiisssddds",
                $viaje_id,
                $ciudad_id,
                $proveedor_id,
                $servicio_id,
                $proveedor_nombre,
                $nombre_servicio,
                $unidad_cobro,
                $precio,
                $cantidad,
                $subtotal,
                $observaciones
            );

            $stmt->execute();
            $stmt->close();

            header("Location: costos.php?id=" . $viaje_id . "&agregado=1");
            exit;
        }
    }
}

/* =========================================
   CONSULTAR SERVICIOS AGREGADOS
========================================= */

$stmt = $conexion->prepare("
    SELECT *
    FROM viaje_servicios
    WHERE viaje_id = ?
    ORDER BY id DESC
");

$stmt->bind_param("i", $viaje_id);
$stmt->execute();

$costos = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$stmt->close();

/* =========================================
   CALCULAR TOTALES
========================================= */

$total_costos = 0;
$total_pendiente_convertir = 0;
$total_convertido = 0;

$cantidad_convertidos = 0;
$cantidad_pendientes = 0;

foreach ($costos as $costo) {

    $subtotal = (float)$costo["subtotal"];

    $total_costos += $subtotal;

    if (!empty($costo["gasto_id"])) {

        $total_convertido += $subtotal;
        $cantidad_convertidos++;

    } else {

        $total_pendiente_convertir += $subtotal;
        $cantidad_pendientes++;
    }
}

/* =========================================
   UNIDADES
========================================= */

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

?>

<!DOCTYPE html>
<html lang="es">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Costos del viaje</title>

<link rel="stylesheet" href="../../assets/css/estilos.css">

<style>

.contenido-principal {
    padding: 30px;
}

.encabezado {
    margin-bottom: 25px;
}

.encabezado h1 {
    color: #172033;
    margin-bottom: 7px;
}

.encabezado p {
    color: #64748b;
}

.tarjeta {
    background: white;
    padding: 25px;
    border: 1px solid #e5e7eb;
    border-radius: 13px;
    margin-bottom: 22px;
}

.formulario-grid {
    display: grid;
    grid-template-columns: 2fr 1fr;
    gap: 18px;
}

.campo {
    display: flex;
    flex-direction: column;
    gap: 8px;
    margin-bottom: 17px;
}

.campo label {
    font-weight: 600;
    color: #334155;
}

.campo input,
.campo select,
.campo textarea {
    padding: 12px;
    border: 1px solid #cbd5e1;
    border-radius: 8px;
    font-size: 14px;
    width: 100%;
    box-sizing: border-box;
}

.campo textarea {
    min-height: 75px;
}

.precio-preview {
    padding: 15px;
    background: #eff6ff;
    border-radius: 9px;
    margin-bottom: 18px;
    color: #1e40af;
}

.precio-preview strong {
    font-size: 21px;
    display: block;
    margin-top: 5px;
}

.resumen-costos {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 15px;
    margin-bottom: 22px;
}

.resumen-item {
    background: #f8fafc;
    padding: 18px;
    border-radius: 10px;
    border: 1px solid #e2e8f0;
}

.resumen-item span {
    display: block;
    color: #64748b;
    font-size: 13px;
    margin-bottom: 8px;
}

.resumen-item strong {
    font-size: 19px;
    color: #172033;
}

.btn {
    display: inline-block;
    border: none;
    padding: 9px 13px;
    border-radius: 7px;
    text-decoration: none;
    cursor: pointer;
    font-weight: 600;
    font-size: 13px;
}

.btn-guardar {
    background: #2563eb;
    color: white;
}

.btn-volver {
    background: #e2e8f0;
    color: #334155;
}

.btn-editar {
    background: #dbeafe;
    color: #1d4ed8;
}

.btn-eliminar {
    background: #fee2e2;
    color: #b91c1c;
}

.btn-convertir {
    background: #dcfce7;
    color: #166534;
}

.acciones {
    display: flex;
    gap: 7px;
    flex-wrap: wrap;
    align-items: center;
}

.acciones form {
    margin: 0;
}

.estado-convertido {
    display: inline-block;
    padding: 6px 9px;
    border-radius: 6px;
    background: #dcfce7;
    color: #166534;
    font-weight: 700;
    font-size: 12px;
}

.estado-pendiente {
    display: inline-block;
    padding: 6px 9px;
    border-radius: 6px;
    background: #fef3c7;
    color: #92400e;
    font-weight: 700;
    font-size: 12px;
}

.tabla-contenedor {
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 1050px;
}

th, td {
    text-align: left;
    padding: 13px;
    border-bottom: 1px solid #e5e7eb;
    font-size: 14px;
}

th {
    background: #f8fafc;
    color: #475569;
}

.total {
    text-align: right;
    font-size: 21px;
    font-weight: 700;
    color: #15803d;
    margin-top: 20px;
}

.error {
    background: #fee2e2;
    color: #991b1b;
    padding: 13px;
    border-radius: 8px;
    margin-bottom: 18px;
}

.exito {
    background: #dcfce7;
    color: #166534;
    padding: 13px;
    border-radius: 8px;
    margin-bottom: 18px;
}

@media(max-width: 900px) {

    .resumen-costos {
        grid-template-columns: 1fr;
    }
}

@media(max-width: 700px) {

    .contenido-principal {
        padding: 16px;
    }

    .formulario-grid {
        grid-template-columns: 1fr;
        gap: 0;
    }
}

</style>

</head>

<body>

<?php require_once __DIR__ . "/../../includes/sidebar.php"; ?>

<main class="contenido-principal">

    <div class="encabezado">

        <h1>Costos del viaje</h1>

        <p>
            Destino:
            <strong><?= escapar($viaje["destino"]) ?></strong>
            | Viaje #<?= (int)$viaje["id"] ?>
        </p>

    </div>

    <!-- MENSAJES -->

    <?php if (isset($_GET["agregado"])): ?>
        <div class="exito">
            El servicio se agregó correctamente al viaje.
        </div>
    <?php endif; ?>

    <?php if (isset($_GET["actualizado"])): ?>
        <div class="exito">
            El costo se actualizó correctamente.
        </div>
    <?php endif; ?>

    <?php if (isset($_GET["eliminado"])): ?>
        <div class="exito">
            El servicio se eliminó correctamente del viaje.
        </div>
    <?php endif; ?>

    <?php if (isset($_GET["convertido"])): ?>
        <div class="exito">
            El servicio se convirtió en un gasto correctamente.
        </div>
    <?php endif; ?>

    <?php if (!empty($_SESSION["error_costos"])): ?>

        <div class="error">
            <?= escapar($_SESSION["error_costos"]) ?>
        </div>

        <?php unset($_SESSION["error_costos"]); ?>

    <?php endif; ?>

    <?php if ($error !== ""): ?>
        <div class="error">
            <?= escapar($error) ?>
        </div>
    <?php endif; ?>

    <!-- RESUMEN -->

    <section class="resumen-costos">

        <div class="resumen-item">
            <span>Costo total planeado</span>
            <strong><?= pesos($total_costos) ?></strong>
        </div>

        <div class="resumen-item">
            <span>Pendiente de convertir</span>
            <strong><?= pesos($total_pendiente_convertir) ?></strong>
        </div>

        <div class="resumen-item">
            <span>Convertido en gastos</span>
            <strong><?= pesos($total_convertido) ?></strong>
        </div>

    </section>

    <!-- AGREGAR SERVICIO -->

    <section class="tarjeta">

        <h2>Agregar proveedor o servicio</h2>

        <p>
            Selecciona uno de los servicios registrados para esta ciudad.
        </p>

        <?php if (empty($servicios)): ?>

            <div class="error">
                No hay servicios activos disponibles para esta ciudad.
                Primero registra proveedores, asígnalos a la ciudad y agrega sus precios.
            </div>

        <?php else: ?>

            <form method="POST">

                <input
                    type="hidden"
                    name="viaje_id"
                    value="<?= (int)$viaje_id ?>"
                >

                <div class="formulario-grid">

                    <div class="campo">

                        <label>Proveedor y servicio *</label>

                        <select name="servicio_id" id="servicio_id" required>

                            <option value="">Seleccionar servicio</option>

                            <?php foreach ($servicios as $servicio): ?>

                                <option
                                    value="<?= (int)$servicio["id"] ?>"
                                    data-precio="<?= escapar($servicio["precio"]) ?>"
                                    data-unidad="<?= escapar($unidades[$servicio["unidad_cobro"]] ?? $servicio["unidad_cobro"]) ?>"
                                >
                                    <?= escapar($servicio["proveedor_nombre"]) ?>
                                    -
                                    <?= escapar($servicio["nombre_servicio"]) ?>
                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    <div class="campo">

                        <label>Cantidad *</label>

                        <input
                            type="number"
                            name="cantidad"
                            id="cantidad"
                            min="0.01"
                            step="0.01"
                            value="1"
                            required
                        >

                    </div>

                </div>

                <div class="precio-preview">

                    <span>Precio unitario</span>

                    <strong id="precio_unitario">$0</strong>

                    <small id="unidad_texto">
                        Selecciona un servicio
                    </small>

                </div>

                <div class="precio-preview">

                    <span>Subtotal calculado</span>

                    <strong id="subtotal">$0</strong>

                </div>

                <div class="campo">

                    <label>Observaciones</label>

                    <textarea
                        name="observaciones"
                        placeholder="Detalles adicionales..."
                    ></textarea>

                </div>

                <button type="submit" class="btn btn-guardar">
                    + Agregar al viaje
                </button>

            </form>

        <?php endif; ?>

    </section>

    <!-- SERVICIOS AGREGADOS -->

    <section class="tarjeta">

        <h2>Servicios agregados</h2>

        <?php if (empty($costos)): ?>

            <p>
                Todavía no has agregado servicios a este viaje.
            </p>

        <?php else: ?>

            <div class="tabla-contenedor">

                <table>

                    <thead>

                        <tr>
                            <th>Proveedor</th>
                            <th>Servicio</th>
                            <th>Unidad</th>
                            <th>Precio unitario</th>
                            <th>Cantidad</th>
                            <th>Subtotal</th>
                            <th>Estado</th>
                            <th>Acciones</th>
                        </tr>

                    </thead>

                    <tbody>

                        <?php foreach ($costos as $costo): ?>

                            <tr>

                                <td>
                                    <?= escapar($costo["proveedor_nombre"]) ?>
                                </td>

                                <td>
                                    <?= escapar($costo["nombre_servicio"]) ?>
                                </td>

                                <td>
                                    <?= escapar(
                                        $unidades[$costo["unidad_cobro"]]
                                        ?? $costo["unidad_cobro"]
                                    ) ?>
                                </td>

                                <td>
                                    <?= pesos($costo["precio_unitario"]) ?>
                                </td>

                                <td>
                                    <?= escapar($costo["cantidad"]) ?>
                                </td>

                                <td>
                                    <strong>
                                        <?= pesos($costo["subtotal"]) ?>
                                    </strong>
                                </td>

                                <td>

                                    <?php if (!empty($costo["gasto_id"])): ?>

                                        <span class="estado-convertido">
                                            ✓ Convertido en gasto
                                        </span>

                                    <?php else: ?>

                                        <span class="estado-pendiente">
                                            Pendiente de convertir
                                        </span>

                                    <?php endif; ?>

                                </td>

                                <td>

                                    <div class="acciones">

                                        <?php if (empty($costo["gasto_id"])): ?>

                                            <form
                                                method="POST"
                                                action="convertir_gasto.php"
                                                onsubmit="return confirm('¿Deseas convertir este servicio en un gasto real del viaje?');"
                                            >

                                                <input
                                                    type="hidden"
                                                    name="servicio_id"
                                                    value="<?= (int)$costo["id"] ?>"
                                                >

                                                <button
                                                    type="submit"
                                                    class="btn btn-convertir"
                                                >
                                                    Convertir en gasto
                                                </button>

                                            </form>

                                            <a
                                                href="editar_costo.php?id=<?= (int)$costo["id"] ?>"
                                                class="btn btn-editar"
                                            >
                                                ✏️ Editar
                                            </a>

                                            <a
                                                href="eliminar_costo.php?id=<?= (int)$costo["id"] ?>"
                                                class="btn btn-eliminar"
                                            >
                                                🗑️ Eliminar
                                            </a>

                                        <?php else: ?>

                                            <span class="estado-convertido">
                                                Gasto #<?= (int)$costo["gasto_id"] ?>
                                            </span>

                                        <?php endif; ?>

                                    </div>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            </div>

        <?php endif; ?>

        <div class="total">
            Costo total: <?= pesos($total_costos) ?>
        </div>

    </section>

    <a href="listar.php" class="btn btn-volver">
        ← Volver a viajes
    </a>

</main>

<script>

const selector = document.getElementById("servicio_id");
const cantidad = document.getElementById("cantidad");

const precioTexto = document.getElementById("precio_unitario");
const subtotalTexto = document.getElementById("subtotal");
const unidadTexto = document.getElementById("unidad_texto");

function formatoPesos(valor) {

    return "$" + Number(valor).toLocaleString("es-CO", {
        maximumFractionDigits: 0
    });

}

function calcularCosto() {

    if (!selector || !cantidad) {
        return;
    }

    const opcion = selector.options[selector.selectedIndex];

    const precio = Number(opcion.dataset.precio || 0);
    const unidades = Number(cantidad.value || 0);

    const subtotal = precio * unidades;

    precioTexto.textContent = formatoPesos(precio);

    subtotalTexto.textContent = formatoPesos(subtotal);

    unidadTexto.textContent =
        opcion.dataset.unidad || "Selecciona un servicio";

}

if (selector && cantidad) {

    selector.addEventListener("change", calcularCosto);

    cantidad.addEventListener("input", calcularCosto);

}

</script>

</body>
</html>
