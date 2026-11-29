
<?php

require_once __DIR__ . "/../../includes/seguridad.php";
require_once __DIR__ . "/../../conexion.php";

verificar_sesion();

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$error = "";

$id = (int)($_GET["id"] ?? $_POST["id"] ?? 0);

if ($id <= 0) {
    header("Location: listar.php");
    exit;
}

/* =====================================================
   FUNCIONES
===================================================== */

function escaparGastoEditar($valor) {
    return htmlspecialchars(
        (string)($valor ?? ""),
        ENT_QUOTES,
        "UTF-8"
    );
}

function esGastoBusEditar($concepto, $unidad) {

    $texto = mb_strtolower(
        trim($concepto . " " . $unidad),
        "UTF-8"
    );

    return preg_match(
        '/\b(bus|buses|buseta|busetas|autobus|autobús)\b|transporte terrestre/u',
        $texto
    ) === 1;
}

function dineroGastoEditar($valor) {
    return "$" . number_format((float)$valor, 0, ",", ".");
}

/* =====================================================
   CONSULTAR GASTO Y PAGOS
===================================================== */

$sql = "
    SELECT
        g.*,
        COALESCE(pagos.total_pagado, 0) AS total_pagado
    FROM gastos_viaje g
    LEFT JOIN (
        SELECT
            gasto_id,
            SUM(valor) AS total_pagado
        FROM pagos_proveedores
        GROUP BY gasto_id
    ) pagos
        ON pagos.gasto_id = g.id
    WHERE g.id = ?
    LIMIT 1
";

$stmt = $conexion->prepare($sql);
$stmt->bind_param("i", $id);
$stmt->execute();

$gasto = $stmt->get_result()->fetch_assoc();

$stmt->close();

if (!$gasto) {
    header("Location: listar.php");
    exit;
}

/* =====================================================
   VALORES INICIALES
===================================================== */

$viaje_original = (int)$gasto["viaje_id"];
$proveedor_original = (int)($gasto["proveedor_id"] ?? 0);

$viaje_id = $viaje_original;
$proveedor_id = $proveedor_original;

$concepto = $gasto["concepto"];
$tipo = $gasto["tipo"];
$unidad_cobro = $gasto["unidad_cobro"] ?? "servicio";

$precio = (string)$gasto["precio"];
$cantidad = (string)$gasto["cantidad"];
$personas = (string)$gasto["personas"];

$observaciones = $gasto["observaciones"] ?? "";

$total_pagado = (float)$gasto["total_pagado"];

/* =====================================================
   CONSULTAR VIAJES
===================================================== */

$sql = "
    SELECT
        id,
        destino,
        fecha_salida,
        estado,
        ciudad_id
    FROM viajes
    WHERE estado NOT IN ('cancelado', 'finalizado')
       OR id = ?
    ORDER BY fecha_salida DESC
";

$stmt = $conexion->prepare($sql);
$stmt->bind_param("i", $viaje_original);
$stmt->execute();

$resultado_viajes = $stmt->get_result();

$viajes = [];

while ($viaje = $resultado_viajes->fetch_assoc()) {
    $viajes[] = $viaje;
}

$stmt->close();

/* =====================================================
   CONSULTAR PROVEEDORES
===================================================== */

$sql = "
    SELECT
        id,
        nombre,
        estado
    FROM proveedores
    WHERE estado = 1
       OR id = ?
    ORDER BY nombre ASC
";

$stmt = $conexion->prepare($sql);
$stmt->bind_param("i", $proveedor_original);
$stmt->execute();

$resultado_proveedores = $stmt->get_result();

$proveedores = [];

while ($proveedor = $resultado_proveedores->fetch_assoc()) {
    $proveedores[] = $proveedor;
}

$stmt->close();

/* =====================================================
   ACTUALIZAR GASTO
===================================================== */

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $viaje_id = (int)($_POST["viaje_id"] ?? 0);
    $proveedor_id = (int)($_POST["proveedor_id"] ?? 0);

    $concepto = trim($_POST["concepto"] ?? "");
    $tipo = trim($_POST["tipo"] ?? "");

    $precio = trim($_POST["precio"] ?? "");
    $cantidad = trim($_POST["cantidad"] ?? "");
    $personas = trim($_POST["personas"] ?? "");

    $observaciones = trim($_POST["observaciones"] ?? "");

    $precio_numero = is_numeric($precio)
        ? (float)$precio
        : -1;

    $cantidad_numero = filter_var(
        $cantidad,
        FILTER_VALIDATE_INT
    );

    $personas_numero = filter_var(
        $personas,
        FILTER_VALIDATE_INT
    );

    /* =============================================
       VALIDACIONES
    ============================================= */

    if ($viaje_id <= 0) {

        $error = "Debes seleccionar un viaje.";

    } elseif ($concepto === "") {

        $error = "El concepto del gasto es obligatorio.";

    } elseif ($precio === "" || !is_numeric($precio) || $precio_numero < 0) {

        $error = "Ingresa un precio válido.";

    } elseif ($cantidad_numero === false || $cantidad_numero <= 0) {

        $error = "La cantidad debe ser mayor que cero.";

    } elseif ($personas_numero === false || $personas_numero <= 0) {

        $error = "El número de personas debe ser mayor que cero.";

    } else {

        /* =============================================
           VERIFICAR VIAJE
        ============================================= */

        $stmt = $conexion->prepare(
            "SELECT id, ciudad_id, estado
             FROM viajes
             WHERE id = ?
             LIMIT 1"
        );

        $stmt->bind_param("i", $viaje_id);
        $stmt->execute();

        $viaje_seleccionado = $stmt->get_result()->fetch_assoc();

        $stmt->close();

        $viaje_valido = false;

        if ($viaje_seleccionado) {

            $es_viaje_original = (
                $viaje_id === $viaje_original
            );

            $esta_disponible = !in_array(
                $viaje_seleccionado["estado"],
                ["cancelado", "finalizado"],
                true
            );

            $viaje_valido = $esta_disponible || $es_viaje_original;
        }

        /* =============================================
           VERIFICAR PROVEEDOR
        ============================================= */

        $proveedor_valido = true;

        if ($proveedor_id > 0 && $viaje_valido) {

            $ciudad_id = $viaje_seleccionado["ciudad_id"];

            $es_proveedor_original_mismo_viaje = (
                $proveedor_id === $proveedor_original &&
                $viaje_id === $viaje_original
            );

            if ($es_proveedor_original_mismo_viaje) {

                $stmt = $conexion->prepare(
                    "SELECT id
                     FROM proveedores
                     WHERE id = ?
                     LIMIT 1"
                );

                $stmt->bind_param("i", $proveedor_id);

            } elseif ($ciudad_id !== null) {

                $stmt = $conexion->prepare(
                    "SELECT p.id
                     FROM proveedores p
                     INNER JOIN proveedor_ciudad pc
                        ON pc.proveedor_id = p.id
                     WHERE p.id = ?
                     AND p.estado = 1
                     AND pc.ciudad_id = ?
                     LIMIT 1"
                );

                $ciudad_id = (int)$ciudad_id;

                $stmt->bind_param(
                    "ii",
                    $proveedor_id,
                    $ciudad_id
                );

            } else {

                $stmt = $conexion->prepare(
                    "SELECT id
                     FROM proveedores
                     WHERE id = ?
                     AND estado = 1
                     LIMIT 1"
                );

                $stmt->bind_param("i", $proveedor_id);
            }

            $stmt->execute();

            $proveedor_valido = (
                $stmt->get_result()->num_rows > 0
            );

            $stmt->close();
        }

        /* =============================================
           CALCULAR VALOR TOTAL
        ============================================= */

        if (!$viaje_valido) {

            $error = "El viaje seleccionado no está disponible.";

        } elseif (!$proveedor_valido) {

            $error = "El proveedor no pertenece a la ciudad del viaje o no está disponible.";

        } else {

            $es_bus = esGastoBusEditar(
                $concepto,
                $unidad_cobro
            );

            /*
             * BUS:
             * Precio x cantidad.
             *
             * PERSONA / PERSONA_NOCHE:
             * Precio x cantidad x personas.
             *
             * OTROS:
             * Precio x cantidad.
             */

            if ($es_bus) {

                $valor_total =
                    $precio_numero * $cantidad_numero;

            } elseif (in_array(
                $unidad_cobro,
                ["persona", "persona_noche"],
                true
            )) {

                $valor_total =
                    $precio_numero *
                    $cantidad_numero *
                    $personas_numero;

            } else {

                $valor_total =
                    $precio_numero * $cantidad_numero;
            }

            /* =============================================
               CONSULTAR ADULTOS RESPONSABLES INSCRITOS
            ============================================= */

            $cantidad_adultos = 0;

            if ($es_bus) {

                $stmt = $conexion->prepare(
                    "SELECT COUNT(*) AS adultos
                     FROM pasajeros
                     WHERE viaje_id = ?
                     AND estado = 'inscrito'"
                );

                $stmt->bind_param("i", $viaje_id);
                $stmt->execute();

                $resultado_adultos = $stmt->get_result()->fetch_assoc();

                $cantidad_adultos = (int)$resultado_adultos["adultos"];

                $stmt->close();
            }

            /*
             * SOLO EL BUS SE DISTRIBUYE ENTRE
             * ADULTOS RESPONSABLES INSCRITOS.
             *
             * Los niños no se incluyen en el divisor.
             * Los demás gastos no se dividen entre pasajeros.
             */

            if ($es_bus && $cantidad_adultos > 0) {

                $costo_por_persona =
                    $valor_total / $cantidad_adultos;

            } else {

                $costo_por_persona = 0;
            }

            /* =============================================
               VALIDAR PAGOS EXISTENTES
            ============================================= */

            if ($valor_total < $total_pagado) {

                $error = "El nuevo valor total no puede ser inferior a lo que ya se ha pagado: " .
                    dineroGastoEditar($total_pagado);

            } else {

                /* =============================================
                   GUARDAR CAMBIOS CON TRANSACCIÓN
                ============================================= */

                try {

                    $conexion->begin_transaction();

                    // Bloquear el gasto para evitar cambios simultáneos.
                    $stmt = $conexion->prepare(
                        "SELECT id
                         FROM gastos_viaje
                         WHERE id = ?
                         FOR UPDATE"
                    );

                    $stmt->bind_param("i", $id);
                    $stmt->execute();

                    $existe_gasto = $stmt->get_result()->fetch_assoc();

                    $stmt->close();

                    if (!$existe_gasto) {
                        throw new Exception("El gasto ya no existe.");
                    }

                    // Volver a consultar pagos dentro de la transacción.
                    $stmt = $conexion->prepare(
                        "SELECT COALESCE(SUM(valor), 0) AS total_pagado
                         FROM pagos_proveedores
                         WHERE gasto_id = ?"
                    );

                    $stmt->bind_param("i", $id);
                    $stmt->execute();

                    $pagos_actuales = $stmt->get_result()->fetch_assoc();

                    $stmt->close();

                    $pagado_actual = (float)$pagos_actuales["total_pagado"];

                    if ($valor_total < $pagado_actual) {

                        throw new Exception(
                            "El nuevo valor no puede ser inferior al total pagado: " .
                            dineroGastoEditar($pagado_actual)
                        );
                    }

                    $proveedor_db = $proveedor_id > 0
                        ? $proveedor_id
                        : null;

                    $sql = "
                        UPDATE gastos_viaje
                        SET
                            viaje_id = ?,
                            proveedor_id = ?,
                            concepto = ?,
                            tipo = ?,
                            precio = ?,
                            cantidad = ?,
                            personas = ?,
                            costo_por_persona = ?,
                            valor_total = ?,
                            observaciones = ?
                        WHERE id = ?
                    ";

                    $stmt = $conexion->prepare($sql);

                    $stmt->bind_param(
                        "iissdiiddsi",
                        $viaje_id,
                        $proveedor_db,
                        $concepto,
                        $tipo,
                        $precio_numero,
                        $cantidad_numero,
                        $personas_numero,
                        $costo_por_persona,
                        $valor_total,
                        $observaciones,
                        $id
                    );

                    $stmt->execute();

                    $stmt->close();

                    $conexion->commit();

                    $_SESSION["mensaje_gasto"] =
                        "Gasto actualizado correctamente.";

                    $_SESSION["tipo_mensaje_gasto"] = "success";

                    header("Location: listar.php?viaje_id=" . $viaje_id);
                    exit;

                } catch (Throwable $e) {

                    $conexion->rollback();

                    $error = $e->getMessage();
                }
            }
        }
    }
}

/* =====================================================
   TIPOS DE GASTO
===================================================== */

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

$es_bus_actual = esGastoBusEditar(
    $concepto,
    $unidad_cobro
);

?>

<!DOCTYPE html>
<html lang="es">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Editar gasto</title>

<link rel="stylesheet" href="../../assets/css/estilos.css">

<style>

.formulario {
    background: white;
    padding: 25px;
    border-radius: 12px;
    max-width: 850px;
}

.grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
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
    min-height: 90px;
}

.campo small {
    color: #64748b;
    font-size: 12px;
}

.resumen {
    background: #f3f6fa;
    padding: 17px;
    border-radius: 8px;
    margin-bottom: 20px;
    color: #26364d;
}

.resumen p {
    margin: 8px 0;
}

.resumen strong {
    color: #10213b;
}

.info-calculo {
    background: #eff6ff;
    color: #1e40af;
    padding: 13px;
    border-radius: 8px;
    margin-top: 12px;
    font-size: 13px;
    line-height: 1.6;
}

.botones {
    display: flex;
    gap: 12px;
    margin-top: 25px;
    flex-wrap: wrap;
}

.btn {
    padding: 12px 20px;
    border: none;
    border-radius: 7px;
    text-decoration: none;
    cursor: pointer;
    font-weight: 600;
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
    padding: 12px;
    border-radius: 7px;
    margin-bottom: 20px;
}

@media(max-width:650px) {

    .grid {
        grid-template-columns: 1fr;
    }

    .completo {
        grid-column: auto;
    }

}

</style>

</head>

<body>

<div class="contenedor">

    <?php require_once __DIR__ . "/../../includes/sidebar.php"; ?>

    <main class="contenido">

        <header class="topbar">

            <h2>Editar gasto</h2>

            <span>
                <?php echo escaparGastoEditar($_SESSION["nombre"] ?? "Usuario"); ?>
            </span>

        </header>

        <section class="seccion">

            <h2>Modificar información del gasto</h2>

            <div class="formulario">

                <div class="resumen">

                    <p>
                        <strong>Total pagado al proveedor:</strong>

                        <span style="color:#15803d;font-weight:700;">
                            <?php echo dineroGastoEditar($total_pagado); ?>
                        </span>
                    </p>

                    <p>
                        <strong>Unidad de cobro:</strong>
                        <?php echo escaparGastoEditar($unidad_cobro); ?>
                    </p>

                </div>

                <?php if ($error !== ""): ?>

                    <div class="error">
                        <?php echo escaparGastoEditar($error); ?>
                    </div>

                <?php endif; ?>

                <form method="POST">

                    <input
                        type="hidden"
                        name="id"
                        value="<?php echo $id; ?>"
                    >

                    <div class="grid">

                        <div class="campo completo">

                            <label>Viaje *</label>

                            <select name="viaje_id" required>

                                <?php foreach ($viajes as $viaje): ?>

                                    <option
                                        value="<?php echo (int)$viaje["id"]; ?>"
                                        <?php echo $viaje_id === (int)$viaje["id"] ? "selected" : ""; ?>
                                    >

                                        <?php
                                        echo escaparGastoEditar(
                                            $viaje["destino"] . " - " .
                                            date("d/m/Y", strtotime($viaje["fecha_salida"]))
                                        );
                                        ?>

                                        <?php if (in_array($viaje["estado"], ["finalizado", "cancelado"], true)): ?>
                                            (<?php echo escaparGastoEditar($viaje["estado"]); ?>)
                                        <?php endif; ?>

                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>

                        <div class="campo completo">

                            <label>Concepto *</label>

                            <input
                                type="text"
                                name="concepto"
                                maxlength="150"
                                value="<?php echo escaparGastoEditar($concepto); ?>"
                                required
                            >

                        </div>

                        <div class="campo">

                            <label>Tipo de gasto</label>

                            <select name="tipo">

                                <option value="">Seleccionar</option>

                                <?php foreach ($tipos_gasto as $opcion): ?>

                                    <option
                                        value="<?php echo escaparGastoEditar($opcion); ?>"
                                        <?php echo $tipo === $opcion ? "selected" : ""; ?>
                                    >
                                        <?php echo escaparGastoEditar($opcion); ?>
                                    </option>

                                <?php endforeach; ?>

                                <?php if ($tipo !== "" && !in_array($tipo, $tipos_gasto, true)): ?>

                                    <option value="<?php echo escaparGastoEditar($tipo); ?>" selected>
                                        <?php echo escaparGastoEditar($tipo); ?>
                                    </option>

                                <?php endif; ?>

                            </select>

                        </div>

                        <div class="campo">

                            <label>Proveedor</label>

                            <select name="proveedor_id">

                                <option value="0">Sin proveedor</option>

                                <?php foreach ($proveedores as $proveedor): ?>

                                    <option
                                        value="<?php echo (int)$proveedor["id"]; ?>"
                                        <?php echo $proveedor_id === (int)$proveedor["id"] ? "selected" : ""; ?>
                                    >

                                        <?php echo escaparGastoEditar($proveedor["nombre"]); ?>

                                        <?php if ((int)$proveedor["estado"] === 0): ?>
                                            (Inactivo)
                                        <?php endif; ?>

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
                                value="<?php echo escaparGastoEditar($precio); ?>"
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
                                value="<?php echo escaparGastoEditar($cantidad); ?>"
                                required
                            >

                        </div>

                        <div class="campo">

                            <label>Personas *</label>

                            <input
                                type="number"
                                id="personas"
                                name="personas"
                                min="1"
                                step="1"
                                value="<?php echo escaparGastoEditar($personas); ?>"
                                required
                            >

                            <small>
                                Se utiliza cuando la unidad de cobro es por persona.
                            </small>

                        </div>

                        <div class="campo completo">

                            <label>Observaciones</label>

                            <textarea name="observaciones"><?php echo escaparGastoEditar($observaciones); ?></textarea>

                        </div>

                    </div>

                    <div class="resumen">

                        <p>
                            <strong>Nuevo valor total:</strong>
                            <span id="valorTotal">$0</span>
                        </p>

                        <div class="info-calculo" id="infoCalculo"></div>

                    </div>

                    <div class="botones">

                        <button type="submit" class="btn guardar">
                            Guardar cambios
                        </button>

                        <a
                            href="listar.php?viaje_id=<?php echo $viaje_original; ?>"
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

const precioInput = document.getElementById("precio");
const cantidadInput = document.getElementById("cantidad");
const personasInput = document.getElementById("personas");
const conceptoInput = document.querySelector('input[name="concepto"]');

const unidadCobro = <?php echo json_encode($unidad_cobro); ?>;

function esBus() {

    const texto = (
        conceptoInput.value + " " + unidadCobro
    ).toLowerCase();

    return /\b(bus|buses|buseta|busetas|autobus|autobús)\b|transporte terrestre/.test(texto);
}

function calcularGasto() {

    const precio = parseFloat(precioInput.value) || 0;
    const cantidad = parseInt(cantidadInput.value) || 0;
    const personas = parseInt(personasInput.value) || 0;

    let total = precio * cantidad;

    if (
        !esBus() &&
        (unidadCobro === "persona" || unidadCobro === "persona_noche")
    ) {

        total = precio * cantidad * personas;
    }

    document.getElementById("valorTotal").textContent =
        "$" + total.toLocaleString("es-CO", {
            maximumFractionDigits: 2
        });

    const info = document.getElementById("infoCalculo");

    if (esBus()) {

        info.textContent =
            "Bus: el valor total se calcula con precio por cantidad. " +
            "En el control financiero se distribuye únicamente entre los adultos responsables inscritos. " +
            "Los niños no participan en esa división.";

    } else if (
        unidadCobro === "persona" ||
        unidadCobro === "persona_noche"
    ) {

        info.textContent =
            "Servicio por persona: precio por cantidad por número de personas. " +
            "Este gasto conserva su valor total y no se divide automáticamente entre adultos.";

    } else {

        info.textContent =
            "Gasto por cantidad: precio por cantidad. " +
            "Se conserva el valor total sin dividirlo entre pasajeros.";
    }
}

precioInput.addEventListener("input", calcularGasto);
cantidadInput.addEventListener("input", calcularGasto);
personasInput.addEventListener("input", calcularGasto);
conceptoInput.addEventListener("input", calcularGasto);

calcularGasto();

</script>

</body>
</html>

<?php
$conexion->close();
?>
