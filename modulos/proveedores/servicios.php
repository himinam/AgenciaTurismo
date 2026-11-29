
<?php

require_once __DIR__ . "/../../includes/seguridad.php";
require_once __DIR__ . "/../../conexion.php";

verificar_sesion();

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

/* =====================================================
   FUNCIONES
===================================================== */

function escapar($valor) {
    return htmlspecialchars((string)$valor, ENT_QUOTES, "UTF-8");
}

function pesos($valor) {
    return "$" . number_format((float)$valor, 0, ",", ".");
}

/* =====================================================
   LISTA TEMPORAL DE SERVICIOS PARA LA COTIZACIÓN
===================================================== */

if (!isset($_SESSION["servicios_cotizacion"]) ||
    !is_array($_SESSION["servicios_cotizacion"])) {
    $_SESSION["servicios_cotizacion"] = [];
}

/* =====================================================
   VALIDAR PROVEEDOR
===================================================== */

$proveedor_id = filter_input(INPUT_GET, "proveedor_id", FILTER_VALIDATE_INT);

if (!$proveedor_id || $proveedor_id <= 0) {
    die("Proveedor no válido.");
}

/* =====================================================
   CONSULTAR PROVEEDOR
===================================================== */

$stmt = $conexion->prepare("
    SELECT id, nombre
    FROM proveedores
    WHERE id = ?
    LIMIT 1
");

$stmt->bind_param("i", $proveedor_id);
$stmt->execute();

$proveedor = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$proveedor) {
    die("El proveedor no existe.");
}

/* =====================================================
   PROCESAR SELECCIÓN DE SERVICIOS
===================================================== */

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $accion = $_POST["accion"] ?? "";

    /* AGREGAR SERVICIOS */

    if ($accion === "agregar") {

        $seleccionados = $_POST["servicios"] ?? [];
        $cantidades = $_POST["cantidades"] ?? [];

        if (!is_array($seleccionados) || empty($seleccionados)) {

            $_SESSION["mensaje_servicios"] =
                "Selecciona al menos un servicio.";

        } else {

            $agregados = 0;

            $stmt = $conexion->prepare("
                SELECT
                    ps.id,
                    ps.proveedor_id,
                    ps.nombre_servicio,
                    ps.unidad_cobro,
                    ps.precio,
                    p.nombre AS nombre_proveedor
                FROM proveedor_servicios ps
                INNER JOIN proveedores p
                    ON p.id = ps.proveedor_id
                WHERE ps.id = ?
                  AND ps.proveedor_id = ?
                  AND ps.estado = 'activo'
                LIMIT 1
            ");

            foreach ($seleccionados as $id_servicio) {

                $id_servicio = (int)$id_servicio;

                if ($id_servicio <= 0) {
                    continue;
                }

                $cantidad = (int)($cantidades[$id_servicio] ?? 1);

                if ($cantidad <= 0) {
                    $cantidad = 1;
                }

                $stmt->bind_param(
                    "ii",
                    $id_servicio,
                    $proveedor_id
                );

                $stmt->execute();

                $servicio = $stmt->get_result()->fetch_assoc();

                if (!$servicio) {
                    continue;
                }

                /*
                 * Se guarda una copia de los datos del servicio
                 * en la sesión para conservar la selección.
                 */

                if (isset($_SESSION["servicios_cotizacion"][$id_servicio])) {

                    $_SESSION["servicios_cotizacion"][$id_servicio]["cantidad"] += $cantidad;

                } else {

                    $_SESSION["servicios_cotizacion"][$id_servicio] = [
                        "proveedor_servicio_id" => (int)$servicio["id"],
                        "proveedor_id" => (int)$servicio["proveedor_id"],
                        "proveedor" => $servicio["nombre_proveedor"],
                        "concepto" => $servicio["nombre_servicio"],
                        "descripcion" => "Proveedor: " . $servicio["nombre_proveedor"],
                        "unidad_cobro" => $servicio["unidad_cobro"],
                        "cantidad" => $cantidad,
                        "valor_unitario" => (float)$servicio["precio"]
                    ];
                }

                $agregados++;
            }

            $stmt->close();

            if ($agregados > 0) {
                $_SESSION["mensaje_servicios"] =
                    "Los servicios seleccionados se agregaron a la cotización.";
            } else {
                $_SESSION["mensaje_servicios"] =
                    "No se pudieron agregar los servicios seleccionados.";
            }
        }
    }

    /* QUITAR UN SERVICIO */

    if ($accion === "quitar") {

        $id_servicio = (int)($_POST["servicio_id"] ?? 0);

        if (isset($_SESSION["servicios_cotizacion"][$id_servicio])) {
            unset($_SESSION["servicios_cotizacion"][$id_servicio]);

            $_SESSION["mensaje_servicios"] =
                "Servicio retirado de la cotización.";
        }
    }

    /* VACIAR SELECCIÓN */

    if ($accion === "vaciar") {

        $_SESSION["servicios_cotizacion"] = [];

        $_SESSION["mensaje_servicios"] =
            "Se retiraron todos los servicios seleccionados.";
    }

    header("Location: servicios.php?proveedor_id=" . $proveedor_id);
    exit;
}

/* =====================================================
   MENSAJE
===================================================== */

$mensaje = $_SESSION["mensaje_servicios"] ?? "";
unset($_SESSION["mensaje_servicios"]);

/* =====================================================
   CONSULTAR SERVICIOS DEL PROVEEDOR
===================================================== */

$stmt = $conexion->prepare("
    SELECT id, nombre_servicio, unidad_cobro, precio, estado
    FROM proveedor_servicios
    WHERE proveedor_id = ?
    ORDER BY nombre_servicio ASC
");

$stmt->bind_param("i", $proveedor_id);
$stmt->execute();

$servicios = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

/* =====================================================
   SERVICIOS SELECCIONADOS PARA LA COTIZACIÓN
===================================================== */

$carrito = $_SESSION["servicios_cotizacion"];
$total_cotizacion = 0;

foreach ($carrito as $item) {
    $total_cotizacion +=
        (int)$item["cantidad"] * (float)$item["valor_unitario"];
}

$total_servicios = count($carrito);

/* =====================================================
   UNIDADES DE COBRO
===================================================== */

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

$conexion->close();

?>

<!DOCTYPE html>
<html lang="es">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Servicios del proveedor | Agencia Turismo</title>

    <link rel="stylesheet" href="../../assets/css/estilos.css">

    <style>

        .contenido-servicios {
            width: 100%;
            max-width: 1450px;
            margin: 0 auto;
            padding: 28px;
            box-sizing: border-box;
            min-width: 0;
        }

        .encabezado-servicios {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            flex-wrap: wrap;
            margin-bottom: 25px;
        }

        .encabezado-servicios h1 {
            margin: 0 0 7px;
            color: #172033;
        }

        .encabezado-servicios p {
            margin: 0;
            color: #64748b;
        }

        .botones-superiores {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }

        .btn-servicio {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 11px 17px;
            border: none;
            border-radius: 9px;
            text-decoration: none;
            font-weight: 600;
            font-size: 14px;
            background: #2563eb;
            color: white;
            cursor: pointer;
            white-space: nowrap;
        }

        .btn-volver {
            background: #e2e8f0;
            color: #334155;
        }

        .btn-cotizacion {
            background: #15803d;
        }

        .btn-quitar {
            background: #fee2e2;
            color: #991b1b;
            padding: 7px 10px;
            font-size: 12px;
        }

        .btn-vaciar {
            background: #64748b;
        }

        .tabla-contenedor {
            width: 100%;
            max-width: 100%;
            background: white;
            border: 1px solid #e5e7eb;
            border-radius: 13px;
            overflow-x: auto;
            box-sizing: border-box;
            margin-bottom: 25px;
        }

        .tabla-servicios {
            width: 100%;
            min-width: 650px;
            border-collapse: collapse;
        }

        .tabla-servicios th,
        .tabla-servicios td {
            padding: 15px;
            text-align: left;
            border-bottom: 1px solid #edf0f4;
        }

        .tabla-servicios th {
            background: #f8fafc;
            color: #475569;
            font-size: 12px;
            text-transform: uppercase;
        }

        .tabla-servicios td {
            color: #334155;
            font-size: 14px;
        }

        .tabla-servicios tbody tr:last-child td {
            border-bottom: none;
        }

        .precio-servicio {
            font-weight: 700;
            color: #15803d !important;
        }

        .estado-servicio {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
        }

        .estado-activo {
            background: #dcfce7;
            color: #166534;
        }

        .estado-inactivo {
            background: #fee2e2;
            color: #991b1b;
        }

        .sin-servicios {
            text-align: center;
            padding: 45px 20px;
            color: #64748b;
        }

        .sin-servicios h3 {
            color: #172033;
            margin-top: 0;
        }

        .mensaje {
            padding: 13px 16px;
            border-radius: 9px;
            margin-bottom: 20px;
            background: #eff6ff;
            color: #1d4ed8;
            border: 1px solid #bfdbfe;
        }

        .seccion-titulo {
            margin: 30px 0 15px;
            color: #172033;
        }

        .cantidad-input {
            width: 75px;
            padding: 8px;
            border: 1px solid #cbd5e1;
            border-radius: 7px;
        }

        .resumen-cotizacion {
            background: white;
            border: 1px solid #e5e7eb;
            border-radius: 13px;
            padding: 20px;
            margin-bottom: 25px;
        }

        .resumen-superior {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 12px;
            margin-bottom: 15px;
        }

        .resumen-superior h2 {
            margin: 0;
            color: #172033;
        }

        .total-cotizacion {
            font-size: 20px;
            font-weight: 700;
            color: #15803d;
        }

        .acciones-carrito {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            margin-top: 15px;
        }

        .acciones-carrito form {
            margin: 0;
        }

        .boton-agregar {
            margin: 15px;
        }

        .ayuda {
            color: #64748b;
            font-size: 13px;
            margin-top: 8px;
        }

        @media (max-width: 650px) {

            .contenido-servicios {
                padding: 20px 14px;
            }

            .encabezado-servicios {
                align-items: stretch;
            }

            .botones-superiores {
                width: 100%;
                flex-direction: column;
            }

            .btn-servicio {
                width: 100%;
                box-sizing: border-box;
            }

            .resumen-superior {
                align-items: flex-start;
                flex-direction: column;
            }
        }

    </style>

</head>

<body>

<div class="contenedor">

    <?php require_once __DIR__ . "/../../includes/sidebar.php"; ?>

    <main class="contenido">

        <div class="contenido-servicios">

            <div class="encabezado-servicios">

                <div>

                    <h1>Servicios y precios</h1>

                    <p>
                        Proveedor:
                        <strong><?= escapar($proveedor["nombre"]) ?></strong>
                    </p>

                </div>

                <div class="botones-superiores">

                    <a href="listar.php" class="btn-servicio btn-volver">
                        ← Volver a proveedores
                    </a>

                    <a
                        href="registrar_servicio.php?proveedor_id=<?= (int)$proveedor_id ?>"
                        class="btn-servicio"
                    >
                        + Agregar servicio
                    </a>

                </div>

            </div>

            <?php if ($mensaje): ?>

                <div class="mensaje">
                    <?= escapar($mensaje) ?>
                </div>

            <?php endif; ?>

            <!-- SERVICIOS DEL PROVEEDOR -->

            <h2 class="seccion-titulo">Seleccionar servicios</h2>

            <p class="ayuda">
                Puedes seleccionar varios servicios y agregarlos a la misma cotización.
                Después puedes entrar a otro proveedor y continuar agregando servicios.
            </p>

            <div class="tabla-contenedor">

                <?php if (empty($servicios)): ?>

                    <div class="sin-servicios">

                        <h3>Este proveedor todavía no tiene servicios</h3>

                        <p>
                            Agrega sus servicios y precios para poder incluirlos
                            en una cotización.
                        </p>

                    </div>

                <?php else: ?>

                    <form method="POST">

                        <input type="hidden" name="accion" value="agregar">

                        <table class="tabla-servicios">

                            <thead>

                                <tr>
                                    <th>Seleccionar</th>
                                    <th>Servicio</th>
                                    <th>Unidad de cobro</th>
                                    <th>Precio</th>
                                    <th>Cantidad</th>
                                    <th>Estado</th>
                                </tr>

                            </thead>

                            <tbody>

                                <?php foreach ($servicios as $servicio): ?>

                                    <?php
                                    $id = (int)$servicio["id"];
                                    $activo = ($servicio["estado"] === "activo");
                                    ?>

                                    <tr>

                                        <td>

                                            <?php if ($activo): ?>

                                                <input
                                                    type="checkbox"
                                                    name="servicios[]"
                                                    value="<?= $id ?>"
                                                >

                                            <?php else: ?>

                                                —

                                            <?php endif; ?>

                                        </td>

                                        <td>
                                            <strong>
                                                <?= escapar($servicio["nombre_servicio"]) ?>
                                            </strong>
                                        </td>

                                        <td>
                                            <?= escapar(
                                                $unidades[$servicio["unidad_cobro"]]
                                                ?? $servicio["unidad_cobro"]
                                            ) ?>
                                        </td>

                                        <td class="precio-servicio">
                                            <?= pesos($servicio["precio"]) ?>
                                        </td>

                                        <td>

                                            <?php if ($activo): ?>

                                                <input
                                                    type="number"
                                                    class="cantidad-input"
                                                    name="cantidades[<?= $id ?>]"
                                                    value="1"
                                                    min="1"
                                                    step="1"
                                                >

                                            <?php else: ?>

                                                —

                                            <?php endif; ?>

                                        </td>

                                        <td>

                                            <?php if ($activo): ?>

                                                <span class="estado-servicio estado-activo">
                                                    Activo
                                                </span>

                                            <?php else: ?>

                                                <span class="estado-servicio estado-inactivo">
                                                    Inactivo
                                                </span>

                                            <?php endif; ?>

                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            </tbody>

                        </table>

                        <button
                            type="submit"
                            class="btn-servicio boton-agregar"
                        >
                            + Agregar seleccionados a la cotización
                        </button>

                    </form>

                <?php endif; ?>

            </div>

            <!-- RESUMEN DE SERVICIOS SELECCIONADOS -->

            <div class="resumen-cotizacion">

                <div class="resumen-superior">

                    <h2>
                        Servicios seleccionados
                        (<?= $total_servicios ?>)
                    </h2>

                    <div class="total-cotizacion">
                        Total: <?= pesos($total_cotizacion) ?>
                    </div>

                </div>

                <?php if (empty($carrito)): ?>

                    <div class="sin-servicios">
                        <h3>Aún no has seleccionado servicios</h3>

                        <p>
                            Selecciona los servicios que necesitas para la cotización.
                        </p>
                    </div>

                <?php else: ?>

                    <div class="tabla-contenedor">

                        <table class="tabla-servicios">

                            <thead>

                                <tr>
                                    <th>Proveedor</th>
                                    <th>Servicio</th>
                                    <th>Cantidad</th>
                                    <th>Valor unitario</th>
                                    <th>Subtotal</th>
                                    <th>Acción</th>
                                </tr>

                            </thead>

                            <tbody>

                                <?php foreach ($carrito as $id => $item): ?>

                                    <?php
                                    $subtotal =
                                        (int)$item["cantidad"] *
                                        (float)$item["valor_unitario"];
                                    ?>

                                    <tr>

                                        <td>
                                            <?= escapar($item["proveedor"]) ?>
                                        </td>

                                        <td>
                                            <?= escapar($item["concepto"]) ?>
                                        </td>

                                        <td>
                                            <?= (int)$item["cantidad"] ?>
                                        </td>

                                        <td>
                                            <?= pesos($item["valor_unitario"]) ?>
                                        </td>

                                        <td class="precio-servicio">
                                            <?= pesos($subtotal) ?>
                                        </td>

                                        <td>

                                            <form method="POST">

                                                <input
                                                    type="hidden"
                                                    name="accion"
                                                    value="quitar"
                                                >

                                                <input
                                                    type="hidden"
                                                    name="servicio_id"
                                                    value="<?= (int)$id ?>"
                                                >

                                                <button
                                                    type="submit"
                                                    class="btn-servicio btn-quitar"
                                                >
                                                    Quitar
                                                </button>

                                            </form>

                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            </tbody>

                        </table>

                    </div>

                    <div class="acciones-carrito">

                        <form method="POST">

                            <input
                                type="hidden"
                                name="accion"
                                value="vaciar"
                            >

                            <button
                                type="submit"
                                class="btn-servicio btn-vaciar"
                                onclick="return confirm('¿Deseas retirar todos los servicios seleccionados?')"
                            >
                                Vaciar selección
                            </button>

                        </form>

                        <a
                            href="listar.php"
                            class="btn-servicio btn-volver"
                        >
                            Agregar servicios de otro proveedor
                        </a>

                        <a
                            href="../cotizaciones/registrar.php"
                            class="btn-servicio btn-cotizacion"
                        >
                            Continuar con la cotización →
                        </a>

                    </div>

                <?php endif; ?>

            </div>

        </div>

    </main>

</div>

</body>
</html>
