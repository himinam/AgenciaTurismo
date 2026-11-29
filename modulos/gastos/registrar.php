<?php

require_once __DIR__ . "/../../includes/seguridad.php";
require_once __DIR__ . "/../../conexion.php";

verificar_sesion();

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$error = "";

$viaje_id = (int)($_GET["viaje_id"] ?? $_POST["viaje_id"] ?? 0);
$proveedor_id = (int)($_POST["proveedor_id"] ?? 0);
$servicio_id = (int)($_POST["servicio_id"] ?? 0);

$concepto = trim($_POST["concepto"] ?? "");
$tipo = trim($_POST["tipo"] ?? "");
$precio = trim($_POST["precio"] ?? "");
$cantidad = trim($_POST["cantidad"] ?? "1");
$personas = trim($_POST["personas"] ?? "1");
$observaciones = trim($_POST["observaciones"] ?? "");

$unidad_cobro = "servicio";

$viaje_seleccionado = null;
$ciudad_id = null;

$cantidad_adultos = 0;
$cantidad_ninos_mayores = 0;
$cantidad_cupos_completos = 0;

/* =====================================================
   FUNCIONES
===================================================== */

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

function h($valor) {
    return htmlspecialchars(
        (string)($valor ?? ""),
        ENT_QUOTES,
        "UTF-8"
    );
}

function pesos($valor) {
    return "$" . number_format((float)$valor, 0, ",", ".");
}

/* =====================================================
   CONSULTAR VIAJES DISPONIBLES
===================================================== */

$resultado_viajes = $conexion->query("
    SELECT
        id,
        destino,
        ciudad_id,
        fecha_salida
    FROM viajes
    WHERE estado NOT IN ('cancelado', 'finalizado')
    ORDER BY fecha_salida DESC
");

$viajes = [];

while ($fila = $resultado_viajes->fetch_assoc()) {
    $viajes[] = $fila;
}

/* =====================================================
   IDENTIFICAR VIAJE Y CIUDAD
===================================================== */

if ($viaje_id > 0) {

    $stmt = $conexion->prepare("
        SELECT id, ciudad_id
        FROM viajes
        WHERE id = ?
          AND estado NOT IN ('cancelado', 'finalizado')
        LIMIT 1
    ");

    $stmt->bind_param("i", $viaje_id);
    $stmt->execute();

    $viaje_seleccionado = $stmt->get_result()->fetch_assoc();

    $stmt->close();

    if ($viaje_seleccionado) {
        $ciudad_id = $viaje_seleccionado["ciudad_id"] !== null
            ? (int)$viaje_seleccionado["ciudad_id"]
            : null;
    }
}

/* =====================================================
   CONTAR ADULTOS Y CUPOS COMPLETOS

   Cada registro de pasajero representa un adulto.
   Los cupos completos son adultos + niños de 5 años
   en adelante.
   Los menores de 5 años no se incluyen.
===================================================== */

if ($viaje_seleccionado) {

    $stmt = $conexion->prepare("
        SELECT
            COUNT(*) AS adultos,
            COALESCE(SUM(cantidad_ninos_mayores), 0) AS ninos_mayores
        FROM pasajeros
        WHERE viaje_id = ?
          AND estado = 'inscrito'
    ");

    $stmt->bind_param("i", $viaje_id);
    $stmt->execute();

    $datos = $stmt->get_result()->fetch_assoc();

    $stmt->close();

    $cantidad_adultos = (int)$datos["adultos"];
    $cantidad_ninos_mayores = (int)$datos["ninos_mayores"];

    $cantidad_cupos_completos =
        $cantidad_adultos + $cantidad_ninos_mayores;
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    $personas = (string)max(1, $cantidad_cupos_completos);
}

/* =====================================================
   CONSULTAR PROVEEDORES DE LA CIUDAD
===================================================== */

$proveedores = [];

if ($ciudad_id !== null) {

    $stmt = $conexion->prepare("
        SELECT DISTINCT
            p.id,
            p.nombre,
            p.tipo
        FROM proveedores p
        INNER JOIN proveedor_ciudad pc
            ON pc.proveedor_id = p.id
        WHERE p.estado = 1
          AND pc.ciudad_id = ?
        ORDER BY p.nombre ASC
    ");

    $stmt->bind_param("i", $ciudad_id);
    $stmt->execute();

    $resultado_proveedores = $stmt->get_result();

} else {

    $resultado_proveedores = $conexion->query("
        SELECT id, nombre, tipo
        FROM proveedores
        WHERE estado = 1
        ORDER BY nombre ASC
    ");
}

while ($fila = $resultado_proveedores->fetch_assoc()) {
    $proveedores[] = $fila;
}

if (isset($stmt) && $stmt instanceof mysqli_stmt) {
    $stmt->close();
}

/* =====================================================
   CONSULTAR SERVICIOS DISPONIBLES
===================================================== */

$servicios = [];

if ($ciudad_id !== null) {

    $stmt = $conexion->prepare("
        SELECT
            ps.id,
            ps.proveedor_id,
            ps.nombre_servicio,
            ps.unidad_cobro,
            ps.precio,
            p.tipo
        FROM proveedor_servicios ps
        INNER JOIN proveedores p
            ON p.id = ps.proveedor_id
        INNER JOIN proveedor_ciudad pc
            ON pc.proveedor_id = p.id
        WHERE p.estado = 1
          AND ps.estado = 'activo'
          AND pc.ciudad_id = ?
        ORDER BY p.nombre ASC, ps.nombre_servicio ASC
    ");

    $stmt->bind_param("i", $ciudad_id);
    $stmt->execute();

    $resultado_servicios = $stmt->get_result();

} else {

    $resultado_servicios = $conexion->query("
        SELECT
            ps.id,
            ps.proveedor_id,
            ps.nombre_servicio,
            ps.unidad_cobro,
            ps.precio,
            p.tipo
        FROM proveedor_servicios ps
        INNER JOIN proveedores p
            ON p.id = ps.proveedor_id
        WHERE p.estado = 1
          AND ps.estado = 'activo'
        ORDER BY p.nombre ASC, ps.nombre_servicio ASC
    ");
}

while ($fila = $resultado_servicios->fetch_assoc()) {
    $servicios[] = $fila;
}

if (isset($stmt) && $stmt instanceof mysqli_stmt) {
    $stmt->close();
}

/* =====================================================
   REGISTRAR GASTO
===================================================== */

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $precio_numero = is_numeric($precio)
        ? (float)$precio
        : 0;

    $cantidad_numero = filter_var(
        $cantidad,
        FILTER_VALIDATE_INT
    );

    $personas_numero = filter_var(
        $personas,
        FILTER_VALIDATE_INT
    );

    if ($viaje_id <= 0) {

        $error = "Debes seleccionar un viaje.";

    } elseif (!$viaje_seleccionado) {

        $error = "El viaje seleccionado no está disponible.";

    } elseif (
        $cantidad_numero === false ||
        $cantidad_numero <= 0
    ) {

        $error = "La cantidad debe ser mayor que cero.";

    } else {

        /* =============================================
           VALIDAR PROVEEDOR
        ============================================= */

        $proveedor_valido = false;

        if ($proveedor_id > 0) {

            if ($ciudad_id !== null) {

                $stmt = $conexion->prepare("
                    SELECT p.id
                    FROM proveedores p
                    INNER JOIN proveedor_ciudad pc
                        ON pc.proveedor_id = p.id
                    WHERE p.id = ?
                      AND p.estado = 1
                      AND pc.ciudad_id = ?
                    LIMIT 1
                ");

                $stmt->bind_param(
                    "ii",
                    $proveedor_id,
                    $ciudad_id
                );

            } else {

                $stmt = $conexion->prepare("
                    SELECT id
                    FROM proveedores
                    WHERE id = ?
                      AND estado = 1
                    LIMIT 1
                ");

                $stmt->bind_param("i", $proveedor_id);
            }

            $stmt->execute();

            $proveedor_valido =
                $stmt->get_result()->num_rows > 0;

            $stmt->close();

        } else {

            $proveedor_valido = true;
        }

        if (!$proveedor_valido) {

            $error = "El proveedor no pertenece a la ciudad del viaje o no está disponible.";

        } else {

            /* =============================================
               CARGAR SERVICIO SELECCIONADO
            ============================================= */

            if ($servicio_id > 0) {

                if ($proveedor_id <= 0) {

                    $error = "Debes seleccionar el proveedor del servicio.";

                } else {

                    if ($ciudad_id !== null) {

                        $stmt = $conexion->prepare("
                            SELECT
                                ps.nombre_servicio,
                                ps.precio,
                                ps.unidad_cobro,
                                p.tipo
                            FROM proveedor_servicios ps
                            INNER JOIN proveedores p
                                ON p.id = ps.proveedor_id
                            INNER JOIN proveedor_ciudad pc
                                ON pc.proveedor_id = p.id
                            WHERE ps.id = ?
                              AND ps.proveedor_id = ?
                              AND ps.estado = 'activo'
                              AND p.estado = 1
                              AND pc.ciudad_id = ?
                            LIMIT 1
                        ");

                        $stmt->bind_param(
                            "iii",
                            $servicio_id,
                            $proveedor_id,
                            $ciudad_id
                        );

                    } else {

                        $stmt = $conexion->prepare("
                            SELECT
                                ps.nombre_servicio,
                                ps.precio,
                                ps.unidad_cobro,
                                p.tipo
                            FROM proveedor_servicios ps
                            INNER JOIN proveedores p
                                ON p.id = ps.proveedor_id
                            WHERE ps.id = ?
                              AND ps.proveedor_id = ?
                              AND ps.estado = 'activo'
                              AND p.estado = 1
                            LIMIT 1
                        ");

                        $stmt->bind_param(
                            "ii",
                            $servicio_id,
                            $proveedor_id
                        );
                    }

                    $stmt->execute();

                    $servicio_seleccionado =
                        $stmt->get_result()->fetch_assoc();

                    $stmt->close();

                    if (!$servicio_seleccionado) {

                        $error = "El servicio seleccionado no está disponible para este proveedor.";

                    } else {

                        $concepto =
                            $servicio_seleccionado["nombre_servicio"];

                        $precio_numero =
                            (float)$servicio_seleccionado["precio"];

                        $unidad_cobro =
                            $servicio_seleccionado["unidad_cobro"];

                        $tipo =
                            $servicio_seleccionado["tipo"] ?? $tipo;
                    }
                }
            }

            /* =============================================
               VALIDAR DATOS DEL GASTO
            ============================================= */

            if ($error === "") {

                if ($concepto === "") {

                    $error = "Debes ingresar el concepto del gasto.";

                } elseif (
                    $precio === "" &&
                    $servicio_id <= 0
                ) {

                    $error = "Debes ingresar el precio.";

                } elseif (
                    $servicio_id <= 0 &&
                    (!is_numeric($precio) || $precio_numero < 0)
                ) {

                    $error = "Ingresa un precio válido.";

                } elseif ($precio_numero < 0) {

                    $error = "El precio no puede ser negativo.";
                }
            }

            /* =============================================
               CALCULAR EL VALOR DEL GASTO
            ============================================= */

            if ($error === "") {

                $es_bus = esGastoBus($concepto, $tipo);

                $es_por_persona = in_array(
                    $unidad_cobro,
                    ["persona", "persona_noche"],
                    true
                );

                $valor_total = 0;
                $personas_guardadas = 0;
                $costo_por_persona = 0;

                /*
                 * BUS:
                 * Precio x cantidad.
                 * Se divide únicamente entre adultos.
                 */

                if ($es_bus) {

                    $valor_total =
                        $precio_numero * $cantidad_numero;

                    $personas_guardadas = $cantidad_adultos;

                    $costo_por_persona = $cantidad_adultos > 0
                        ? $valor_total / $cantidad_adultos
                        : 0;

                /*
                 * SERVICIOS POR PERSONA:
                 * Precio x cantidad x cupos completos.
                 * No se guarda como reparto del gasto.
                 */

                } elseif ($es_por_persona) {

                    if (
                        $personas_numero === false ||
                        $personas_numero <= 0
                    ) {

                        $error = "Ingresa la cantidad de cupos completos para este servicio.";

                    } else {

                        $valor_total =
                            $precio_numero *
                            $cantidad_numero *
                            $personas_numero;

                        $personas_guardadas = $personas_numero;

                        // Solo el bus se divide entre pasajeros.
                        $costo_por_persona = 0;
                    }

                /*
                 * OTROS GASTOS:
                 * Precio x cantidad.
                 * No se reparten entre pasajeros.
                 */

                } else {

                    $valor_total =
                        $precio_numero * $cantidad_numero;

                    $personas_guardadas = 0;
                    $costo_por_persona = 0;
                }

                /* =============================================
                   GUARDAR GASTO
                ============================================= */

                if ($error === "") {

                    $proveedor_db = $proveedor_id > 0
                        ? $proveedor_id
                        : null;

                    $sql = "
                        INSERT INTO gastos_viaje
                        (
                            viaje_id,
                            proveedor_id,
                            concepto,
                            tipo,
                            unidad_cobro,
                            precio,
                            cantidad,
                            personas,
                            costo_por_persona,
                            valor_total,
                            observaciones
                        )
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                    ";

                    $stmt = $conexion->prepare($sql);

                    $stmt->bind_param(
                        "iisssdiidds",
                        $viaje_id,
                        $proveedor_db,
                        $concepto,
                        $tipo,
                        $unidad_cobro,
                        $precio_numero,
                        $cantidad_numero,
                        $personas_guardadas,
                        $costo_por_persona,
                        $valor_total,
                        $observaciones
                    );

                    $stmt->execute();
                    $stmt->close();

                    $_SESSION["mensaje_gasto"] =
                        "Gasto registrado correctamente.";

                    $_SESSION["tipo_mensaje_gasto"] = "success";

                    header(
                        "Location: listar.php?viaje_id=" . $viaje_id
                    );

                    exit;
                }
            }
        }
    }
}

?>

<!DOCTYPE html>
<html lang="es">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Registrar gasto</title>

<link rel="stylesheet" href="../../assets/css/estilos.css">

<style>

.formulario {
    background: white;
    padding: 25px;
    border-radius: 12px;
    max-width: 850px;
}

.descripcion-formulario {
    color: #64748b;
    font-size: 14px;
    margin-bottom: 22px;
}

.grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 18px;
}

.campo {
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.completo {
    grid-column: 1 / -1;
}

.campo label {
    font-weight: 600;
    color: #26364d;
}

.campo input,
.campo select,
.campo textarea {
    padding: 12px;
    border: 1px solid #dce2ea;
    border-radius: 7px;
    font-size: 14px;
    width: 100%;
    box-sizing: border-box;
}

.campo textarea {
    min-height: 85px;
    resize: vertical;
}

.campo small {
    color: #64748b;
    font-size: 12px;
    line-height: 1.5;
}

.resultado {
    background: #f3f6fa;
    padding: 18px;
    border-radius: 9px;
    margin-top: 22px;
}

.resultado p {
    margin: 7px 0;
    color: #475569;
}

.resultado strong {
    color: #10213b;
}

.info-calculo {
    background: #eff6ff;
    color: #1e40af;
    padding: 13px;
    border-radius: 8px;
    margin-top: 15px;
    font-size: 13px;
    line-height: 1.6;
}

.botones {
    display: flex;
    gap: 12px;
    margin-top: 22px;
    flex-wrap: wrap;
}

.btn {
    padding: 12px 20px;
    border: none;
    border-radius: 7px;
    text-decoration: none;
    cursor: pointer;
    font-weight: 600;
    font-size: 14px;
}

.guardar {
    background: #10213b;
    color: white;
}

.volver {
    background: #e9edf3;
    color: #26364d;
}

.error {
    background: #fee2e2;
    color: #991b1b;
    padding: 13px;
    border-radius: 7px;
    margin-bottom: 20px;
}

.info-proveedores {
    background: #eff6ff;
    color: #1e40af;
    padding: 12px;
    border-radius: 7px;
    font-size: 13px;
    margin-top: 5px;
}

.sin-proveedores {
    background: #fff7ed;
    color: #9a3412;
    padding: 12px;
    border-radius: 7px;
    font-size: 13px;
    margin-top: 5px;
}

@media(max-width:650px) {

    .grid {
        grid-template-columns: 1fr;
    }

    .completo {
        grid-column: auto;
    }

    .formulario {
        padding: 17px;
    }
}

</style>

</head>

<body>

<div class="contenedor">

    <?php require_once __DIR__ . "/../../includes/sidebar.php"; ?>

    <main class="contenido">

        <header class="topbar">

            <h2>Registrar gasto</h2>

            <span><?= h($_SESSION["nombre"] ?? ""); ?></span>

        </header>

        <section class="seccion">

            <h2>Nuevo gasto del viaje</h2>

            <p class="descripcion-formulario">
                Selecciona el viaje y registra el servicio o gasto que se contrató.
            </p>

            <div class="formulario">

                <?php if ($error !== ""): ?>

                    <div class="error">
                        <?= h($error); ?>
                    </div>

                <?php endif; ?>

                <form method="POST" id="formGasto">

                    <div class="grid">

                        <div class="campo completo">

                            <label>Viaje *</label>

                            <select
                                name="viaje_id"
                                required
                                onchange="window.location.href='registrar.php?viaje_id='+this.value"
                            >

                                <option value="">Seleccionar viaje</option>

                                <?php foreach ($viajes as $opcion_viaje): ?>

                                    <option
                                        value="<?= (int)$opcion_viaje["id"]; ?>"
                                        <?= $viaje_id === (int)$opcion_viaje["id"] ? "selected" : ""; ?>
                                    >

                                        <?= h($opcion_viaje["destino"]); ?>
                                        -
                                        <?= $opcion_viaje["fecha_salida"]
                                            ? date("d/m/Y", strtotime($opcion_viaje["fecha_salida"]))
                                            : "Sin fecha"; ?>

                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>

                        <?php if ($viaje_seleccionado): ?>

                            <div class="campo completo">

                                <label>Personas registradas</label>

                                <input
                                    type="text"
                                    value="<?= $cantidad_adultos; ?> adultos y <?= $cantidad_ninos_mayores; ?> niños de 5 años en adelante"
                                    readonly
                                >

                                <small>
                                    Para servicios por persona se utilizan
                                    <?= $cantidad_cupos_completos; ?> cupos completos.
                                    Los menores de 5 años no se incluyen.
                                </small>

                            </div>

                        <?php endif; ?>

                        <div class="campo">

                            <label>Proveedor</label>

                            <select name="proveedor_id" id="proveedor_id">

                                <option value="0">Sin proveedor</option>

                                <?php foreach ($proveedores as $proveedor): ?>

                                    <option
                                        value="<?= (int)$proveedor["id"]; ?>"
                                        <?= $proveedor_id === (int)$proveedor["id"] ? "selected" : ""; ?>
                                    >
                                        <?= h($proveedor["nombre"]); ?>
                                        <?= !empty($proveedor["tipo"])
                                            ? " - " . h($proveedor["tipo"])
                                            : ""; ?>
                                    </option>

                                <?php endforeach; ?>

                            </select>

                            <?php if ($ciudad_id !== null && count($proveedores) > 0): ?>

                                <div class="info-proveedores">
                                    Proveedores disponibles para la ciudad del viaje.
                                </div>

                            <?php elseif ($ciudad_id !== null): ?>

                                <div class="sin-proveedores">
                                    No hay proveedores asignados a esta ciudad.
                                </div>

                            <?php endif; ?>

                        </div>

                        <div class="campo">

                            <label>Servicio registrado del proveedor</label>

                            <select name="servicio_id" id="servicio_id">

                                <option value="0">Seleccionar servicio</option>

                                <?php foreach ($servicios as $servicio): ?>

                                    <option
                                        value="<?= (int)$servicio["id"]; ?>"
                                        data-proveedor="<?= (int)$servicio["proveedor_id"]; ?>"
                                        data-precio="<?= h($servicio["precio"]); ?>"
                                        data-nombre="<?= h($servicio["nombre_servicio"]); ?>"
                                        data-tipo="<?= h($servicio["tipo"]); ?>"
                                        data-unidad="<?= h($servicio["unidad_cobro"]); ?>"
                                        <?= $servicio_id === (int)$servicio["id"] ? "selected" : ""; ?>
                                    >
                                        <?= h($servicio["nombre_servicio"]); ?>
                                        - <?= pesos($servicio["precio"]); ?>
                                        (<?= h($servicio["unidad_cobro"]); ?>)
                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>

                        <div class="campo completo">

                            <label>Concepto del gasto *</label>

                            <input
                                type="text"
                                name="concepto"
                                id="concepto"
                                maxlength="150"
                                placeholder="Ejemplo: Bus, hospedaje, almuerzo o paseo en lancha"
                                value="<?= h($concepto); ?>"
                                required
                            >

                        </div>

                        <div class="campo">

                            <label>Tipo de gasto</label>

                            <select name="tipo" id="tipo">

                                <option value="">Seleccionar</option>

                                <?php
                                $tipos_gasto = [
                                    "Hotel",
                                    "Transporte",
                                    "Alimentación",
                                    "Entradas",
                                    "Actividades",
                                    "Guía turístico",
                                    "Seguro de viaje",
                                    "Otros"
                                ];

                                foreach ($tipos_gasto as $opcion):
                                ?>

                                    <option
                                        value="<?= h($opcion); ?>"
                                        <?= $tipo === $opcion ? "selected" : ""; ?>
                                    >
                                        <?= h($opcion); ?>
                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>

                        <div class="campo">

                            <label>Precio unitario *</label>

                            <input
                                type="number"
                                id="precio"
                                name="precio"
                                min="0"
                                step="0.01"
                                value="<?= h($precio); ?>"
                                placeholder="Ejemplo: 150000"
                                required
                            >

                        </div>

                        <div class="campo">

                            <label>Cantidad *</label>

                            <input
                                type="number"
                                id="cantidad"
                                name="cantidad"
                                min="1"
                                step="1"
                                value="<?= h($cantidad); ?>"
                                required
                            >

                            <small>
                                Cantidad de servicios o unidades contratadas.
                            </small>

                        </div>

                        <div class="campo" id="campoPersonas">

                            <label id="labelPersonas">Cupos completos</label>

                            <input
                                type="number"
                                id="personas"
                                name="personas"
                                min="1"
                                step="1"
                                value="<?= h($personas); ?>"
                            >

                            <small id="ayudaPersonas">
                                Se utiliza únicamente cuando el servicio se cobra por persona.
                            </small>

                        </div>

                        <div class="campo completo">

                            <label>Observaciones</label>

                            <textarea
                                name="observaciones"
                                placeholder="Detalles adicionales del gasto..."
                            ><?= h($observaciones); ?></textarea>

                        </div>

                    </div>

                    <div class="resultado">

                        <p>
                            <strong>Valor total del gasto:</strong>
                            <span id="valorTotal">$0</span>
                        </p>

                        <p>
                            <strong id="tituloDistribucion">Distribución:</strong>
                            <span id="valorDistribucion">No aplica</span>
                        </p>

                        <div class="info-calculo" id="infoCalculo">
                            Selecciona un servicio o registra el concepto y el precio para ver el cálculo.
                        </div>

                    </div>

                    <div class="botones">

                        <button type="submit" class="btn guardar">
                            Guardar gasto
                        </button>

                        <a
                            href="listar.php<?= $viaje_id > 0 ? '?viaje_id=' . $viaje_id : ''; ?>"
                            class="btn volver"
                        >
                            Cancelar
                        </a>

                    </div>

                </form>

            </div>

        </section>

    </main>

</div>

<script>

const proveedorSelect = document.getElementById("proveedor_id");
const servicioSelect = document.getElementById("servicio_id");

const conceptoInput = document.getElementById("concepto");
const tipoSelect = document.getElementById("tipo");
const precioInput = document.getElementById("precio");
const cantidadInput = document.getElementById("cantidad");
const personasInput = document.getElementById("personas");

const cantidadAdultos = <?= (int)$cantidad_adultos; ?>;

let unidadCobro = "servicio";

function esBus() {

    const texto = (
        conceptoInput.value + " " + tipoSelect.value
    ).toLowerCase();

    return /(^|[^a-záéíóúñ])(bus|buses|buseta|autobus|autobús|transporte terrestre)([^a-záéíóúñ]|$)/i.test(texto);
}

function esServicioPorPersona() {

    return (
        unidadCobro === "persona" ||
        unidadCobro === "persona_noche"
    );
}

/* FILTRAR SERVICIOS SEGÚN PROVEEDOR */

function filtrarServicios() {

    const proveedorId = proveedorSelect.value;
    const servicioActual = servicioSelect.value;

    let servicioDisponible = false;

    Array.from(servicioSelect.options).forEach((opcion, indice) => {

        if (indice === 0) {
            opcion.hidden = false;
            return;
        }

        const pertenece =
            opcion.dataset.proveedor === proveedorId;

        opcion.hidden = !pertenece;

        if (
            opcion.value === servicioActual &&
            pertenece
        ) {
            servicioDisponible = true;
        }
    });

    if (!servicioDisponible || proveedorId === "0") {
        servicioSelect.value = "0";
        unidadCobro = "servicio";
    }
}

/* CARGAR DATOS DEL SERVICIO */

function cargarServicio() {

    const opcion =
        servicioSelect.options[servicioSelect.selectedIndex];

    if (!opcion || servicioSelect.value === "0") {
        unidadCobro = "servicio";
        calcularGasto();
        return;
    }

    if (opcion.dataset.proveedor !== proveedorSelect.value) {
        servicioSelect.value = "0";
        unidadCobro = "servicio";
        calcularGasto();
        return;
    }

    conceptoInput.value = opcion.dataset.nombre || "";
    precioInput.value = opcion.dataset.precio || "0";

    unidadCobro = opcion.dataset.unidad || "servicio";

    const tipoServicio = opcion.dataset.tipo || "";

    const existeTipo = Array.from(tipoSelect.options).some(
        opcionTipo => opcionTipo.value === tipoServicio
    );

    if (tipoServicio !== "" && existeTipo) {
        tipoSelect.value = tipoServicio;
    }

    calcularGasto();
}

/* CALCULAR GASTO */

function calcularGasto() {

    const precio = Math.max(
        0,
        parseFloat(precioInput.value) || 0
    );

    const cantidad = Math.max(
        0,
        parseInt(cantidadInput.value) || 0
    );

    const personas = Math.max(
        0,
        parseInt(personasInput.value) || 0
    );

    let total = precio * cantidad;
    let distribucion = "No aplica";
    let tituloDistribucion = "Distribución:";
    let informacion = "";

    const bus = esBus();
    const servicioPersona = esServicioPorPersona();

    if (bus) {

        total = precio * cantidad;

        tituloDistribucion = "Costo del bus por adulto:";

        distribucion = cantidadAdultos > 0
            ? total / cantidadAdultos
            : 0;

        informacion =
            "El costo total del bus se divide únicamente entre " +
            cantidadAdultos +
            " adultos responsables. Los niños no se incluyen en esta división.";

        document.getElementById("campoPersonas").style.display = "none";

    } else if (servicioPersona) {

        total = precio * cantidad * personas;

        tituloDistribucion = "Distribución:";

        distribucion = "No se divide automáticamente";

        informacion =
            "Cálculo: precio × cantidad × cupos completos. " +
            "Se incluyen los adultos y niños de 5 años en adelante. " +
            "Los menores de 5 años no se incluyen. Este gasto no se reparte entre pasajeros.";

        document.getElementById("campoPersonas").style.display = "flex";

    } else {

        total = precio * cantidad;

        tituloDistribucion = "Distribución:";
        distribucion = "No se divide";

        informacion =
            "Cálculo: precio × cantidad. Este gasto se registra en su valor total y no se reparte automáticamente entre pasajeros.";

        document.getElementById("campoPersonas").style.display = "none";
    }

    document.getElementById("valorTotal").textContent =
        "$" + total.toLocaleString("es-CO", {
            maximumFractionDigits: 2
        });

    document.getElementById("tituloDistribucion").textContent =
        tituloDistribucion;

    document.getElementById("valorDistribucion").textContent =
        typeof distribucion === "number"
            ? "$" + distribucion.toLocaleString("es-CO", {
                maximumFractionDigits: 2
            })
            : distribucion;

    document.getElementById("infoCalculo").textContent =
        informacion;
}

/* EVENTOS */

proveedorSelect.addEventListener("change", function() {
    filtrarServicios();
    calcularGasto();
});

servicioSelect.addEventListener("change", cargarServicio);

conceptoInput.addEventListener("input", calcularGasto);
tipoSelect.addEventListener("change", calcularGasto);
precioInput.addEventListener("input", calcularGasto);
cantidadInput.addEventListener("input", calcularGasto);
personasInput.addEventListener("input", calcularGasto);

/* INICIALIZAR */

filtrarServicios();

const servicioInicial =
    servicioSelect.options[servicioSelect.selectedIndex];

if (servicioInicial && servicioSelect.value !== "0") {
    unidadCobro = servicioInicial.dataset.unidad || "servicio";
}

calcularGasto();

</script>

</body>
</html>

<?php
$conexion->close();
?>