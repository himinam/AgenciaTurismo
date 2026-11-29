
<?php

require_once __DIR__ . "/../../includes/seguridad.php";
require_once __DIR__ . "/../../conexion.php";

verificar_sesion();

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$error = "";
$viaje_seleccionado = (int)($_POST["viaje_id"] ?? 0);

function escapar($valor) {
    return htmlspecialchars((string)($valor ?? ""), ENT_QUOTES, "UTF-8");
}

function pesos($valor) {
    return "$" . number_format((float)$valor, 0, ",", ".");
}

/* =========================================
   VALIDAR PLAN
========================================= */

$plan_id = (int)($_GET["plan_id"] ?? $_POST["plan_id"] ?? 0);

if ($plan_id <= 0) {
    header("Location: listar.php");
    exit;
}

$stmt = $conexion->prepare("
    SELECT
        p.id,
        p.nombre,
        p.ciudad_id,
        p.estado,
        p.dias,
        p.noches,
        p.precio_venta_persona,
        c.nombre AS ciudad
    FROM planes_viaje p
    INNER JOIN ciudades c
        ON c.id = p.ciudad_id
    WHERE p.id = ?
    LIMIT 1
");

$stmt->bind_param("i", $plan_id);
$stmt->execute();

$plan = $stmt->get_result()->fetch_assoc();

$stmt->close();

if (!$plan || $plan["estado"] !== "activo") {
    header("Location: listar.php");
    exit;
}

/* =========================================
   CONSULTAR SERVICIOS DEL PLAN
========================================= */

$stmt = $conexion->prepare("
    SELECT COUNT(*) AS cantidad
    FROM plan_servicios
    WHERE plan_id = ?
");

$stmt->bind_param("i", $plan_id);
$stmt->execute();

$cantidad_servicios = (int)$stmt->get_result()->fetch_assoc()["cantidad"];

$stmt->close();

/* =========================================
   ACTIVAR PLAN EN EL VIAJE
========================================= */

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $viaje_id = (int)($_POST["viaje_id"] ?? 0);

    if ($viaje_id <= 0) {

        $error = "Selecciona un viaje.";

    } elseif ($cantidad_servicios <= 0) {

        $error = "Este plan no tiene servicios registrados.";

    } else {

        $transaccion = false;

        try {

            $conexion->begin_transaction();
            $transaccion = true;

            /* =================================
               VALIDAR QUE EL PLAN SIGA ACTIVO
            ================================= */

            $stmt = $conexion->prepare("
                SELECT id
                FROM planes_viaje
                WHERE id = ?
                  AND estado = 'activo'
                FOR UPDATE
            ");

            $stmt->bind_param("i", $plan_id);
            $stmt->execute();

            $plan_valido = $stmt->get_result()->fetch_assoc();

            $stmt->close();

            if (!$plan_valido) {
                throw new Exception("El plan ya no está disponible.");
            }

            /* =================================
               VALIDAR VIAJE Y CIUDAD
            ================================= */

            $stmt = $conexion->prepare("
                SELECT
                    id,
                    ciudad_id,
                    estado
                FROM viajes
                WHERE id = ?
                  AND ciudad_id = ?
                  AND estado IN ('planeado', 'abierto', 'en_curso')
                FOR UPDATE
            ");

            $stmt->bind_param(
                "ii",
                $viaje_id,
                $plan["ciudad_id"]
            );

            $stmt->execute();

            $viaje = $stmt->get_result()->fetch_assoc();

            $stmt->close();

            if (!$viaje) {
                throw new Exception(
                    "El viaje no pertenece a esta ciudad o no está disponible."
                );
            }

            /* =================================
               EVITAR ACTIVAR EL MISMO PLAN DOS VECES
            ================================= */

            $stmt = $conexion->prepare("
                SELECT id
                FROM viaje_planes
                WHERE viaje_id = ?
                  AND plan_id = ?
                LIMIT 1
            ");

            $stmt->bind_param("ii", $viaje_id, $plan_id);
            $stmt->execute();

            $ya_activado = $stmt->get_result()->num_rows > 0;

            $stmt->close();

            if ($ya_activado) {
                throw new Exception(
                    "Este plan ya fue activado en el viaje seleccionado."
                );
            }

            /* =================================
               CONSULTAR SERVICIOS DEL PLAN
            ================================= */

            $stmt = $conexion->prepare("
                SELECT
                    proveedor_id,
                    nombre_servicio,
                    unidad_cobro,
                    tipo,
                    precio,
                    cantidad,
                    personas,
                    observaciones
                FROM plan_servicios
                WHERE plan_id = ?
                ORDER BY id ASC
            ");

            $stmt->bind_param("i", $plan_id);
            $stmt->execute();

            $servicios = $stmt->get_result();

            if ($servicios->num_rows === 0) {

                $stmt->close();

                throw new Exception(
                    "El plan no tiene servicios para copiar."
                );
            }

            /* =================================
               REGISTRAR PLAN EN EL VIAJE
            ================================= */

            $stmt_registro = $conexion->prepare("
                INSERT INTO viaje_planes (
                    viaje_id,
                    plan_id
                )
                VALUES (?, ?)
            ");

            $stmt_registro->bind_param(
                "ii",
                $viaje_id,
                $plan_id
            );

            $stmt_registro->execute();

            $viaje_plan_id = $conexion->insert_id;

            $stmt_registro->close();

            /* =================================
               PREPARAR REGISTRO DE GASTOS
            ================================= */

            $stmt_gasto = $conexion->prepare("
                INSERT INTO gastos_viaje (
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
                    observaciones,
                    viaje_plan_id
                )
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");

            /* =================================
               COPIAR SERVICIOS A LOS GASTOS
            ================================= */

            while ($servicio = $servicios->fetch_assoc()) {

                $proveedor_id = (int)$servicio["proveedor_id"];

                $concepto = trim($servicio["nombre_servicio"]);
                $tipo = trim($servicio["tipo"] ?? "");
                $unidad_cobro = strtolower(
                    trim($servicio["unidad_cobro"] ?? "")
                );

                $precio = (float)$servicio["precio"];
                $cantidad = (int)$servicio["cantidad"];
                $personas = (int)$servicio["personas"];

                $observaciones = $servicio["observaciones"] ?? "";

                /* Validar datos del servicio */

                if (
                    $precio < 0 ||
                    $cantidad < 1 ||
                    $personas < 1 ||
                    $concepto === ""
                ) {
                    throw new Exception(
                        "Uno de los servicios del plan tiene datos inválidos."
                    );
                }

                /* =================================
                   CALCULAR VALOR TOTAL
                ================================= */

                if (
                    in_array(
                        $unidad_cobro,
                        ["persona", "persona_noche"],
                        true
                    )
                ) {

                    $valor_total = $precio * $cantidad * $personas;

                } else {

                    $valor_total = $precio * $cantidad;
                }

                /*
                 * No se divide automáticamente el valor
                 * de todos los servicios entre pasajeros.
                 *
                 * El costo del bus se dividirá entre adultos
                 * en el cálculo general del viaje.
                 *
                 * Los servicios por persona se calcularán
                 * según su unidad de cobro.
                 */

                $costo_por_persona = 0;

                $stmt_gasto->bind_param(
                    "iisssdiiddsi",
                    $viaje_id,
                    $proveedor_id,
                    $concepto,
                    $tipo,
                    $unidad_cobro,
                    $precio,
                    $cantidad,
                    $personas,
                    $costo_por_persona,
                    $valor_total,
                    $observaciones,
                    $viaje_plan_id
                );

                $stmt_gasto->execute();
            }

            $stmt->close();
            $stmt_gasto->close();

            /* =================================
               CONFIRMAR TRANSACCIÓN
            ================================= */

            $conexion->commit();
            $transaccion = false;

            header(
                "Location: ../viajes/gastos.php?viaje_id=" .
                $viaje_id . "&plan_activado=1"
            );

            exit;

        } catch (Throwable $e) {

            if ($transaccion) {
                $conexion->rollback();
            }

            error_log(
                "Error al activar plan {$plan_id}: " . $e->getMessage()
            );

            if ($e instanceof mysqli_sql_exception) {

                $error = "No se pudo activar el plan. Verifica los datos e inténtalo nuevamente.";

            } else {

                $error = $e->getMessage();
            }
        }
    }
}

/* =========================================
   CONSULTAR VIAJES DISPONIBLES
========================================= */

$stmt = $conexion->prepare("
    SELECT
        id,
        destino,
        fecha_salida
    FROM viajes
    WHERE ciudad_id = ?
      AND estado IN ('planeado', 'abierto', 'en_curso')
    ORDER BY fecha_salida DESC
");

$stmt->bind_param("i", $plan["ciudad_id"]);
$stmt->execute();

$viajes = $stmt->get_result();

?>

<!DOCTYPE html>
<html lang="es">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Activar plan en viaje</title>

    <link rel="stylesheet" href="../../assets/css/estilos.css">

    <style>

        .contenedor-activar {
            background: white;
            padding: 25px;
            border-radius: 12px;
            margin-top: 20px;
            max-width: 750px;
            box-sizing: border-box;
        }

        .informacion {
            background: #10213b;
            color: white;
            padding: 22px;
            border-radius: 10px;
            margin-bottom: 22px;
        }

        .informacion h2 {
            margin-top: 0;
        }

        .informacion p {
            color: #dbeafe;
            margin: 8px 0;
        }

        .formulario {
            background: #f8fafc;
            padding: 20px;
            border-radius: 10px;
        }

        .grupo {
            margin-bottom: 18px;
        }

        .grupo label {
            display: block;
            font-weight: 600;
            margin-bottom: 7px;
            color: #334155;
        }

        .grupo select {
            width: 100%;
            padding: 12px;
            border: 1px solid #cbd5e1;
            border-radius: 7px;
            box-sizing: border-box;
            background: white;
        }

        .btn {
            display: inline-block;
            padding: 11px 16px;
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

        .alerta {
            padding: 13px;
            border-radius: 7px;
            margin-bottom: 18px;
            line-height: 1.5;
        }

        .alerta-error {
            background: #fee2e2;
            color: #991b1b;
        }

        .datos-plan {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 12px;
            margin-top: 15px;
        }

        .dato-plan {
            background: rgba(255,255,255,0.10);
            padding: 12px;
            border-radius: 8px;
        }

        .dato-plan strong {
            display: block;
            margin-bottom: 5px;
        }

        @media (max-width: 700px) {

            .contenedor-activar {
                padding: 15px;
            }

            .datos-plan {
                grid-template-columns: 1fr;
            }

            .formulario {
                padding: 15px;
            }

            .btn-principal,
            .btn-volver {
                text-align: center;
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

            <h3>Activar plan en viaje</h3>

            <span>
                <?= escapar($_SESSION["nombre"] ?? "Usuario"); ?>
            </span>

        </header>

        <section class="seccion">

            <div class="contenedor-activar">

                <div class="informacion">

                    <h2><?= escapar($plan["nombre"]); ?></h2>

                    <p>
                        <strong>Ciudad:</strong>
                        <?= escapar($plan["ciudad"]); ?>
                    </p>

                    <div class="datos-plan">

                        <div class="dato-plan">

                            <strong>Duración</strong>

                            <?= (int)$plan["dias"]; ?>
                            <?= (int)$plan["dias"] === 1 ? "día" : "días"; ?>

                            /
                            <?= (int)$plan["noches"]; ?>
                            <?= (int)$plan["noches"] === 1 ? "noche" : "noches"; ?>

                        </div>

                        <div class="dato-plan">

                            <strong>Precio de venta por persona</strong>

                            <?= pesos($plan["precio_venta_persona"]); ?>

                        </div>

                    </div>

                </div>

                <?php if ($error !== ""): ?>

                    <div class="alerta alerta-error">
                        <?= escapar($error); ?>
                    </div>

                <?php endif; ?>

                <?php if ($cantidad_servicios > 0): ?>

                    <div class="formulario">

                        <h2>Seleccionar viaje</h2>

                        <p>
                            Selecciona el viaje de esta ciudad al que deseas
                            agregar los servicios del plan.
                        </p>

                        <?php if ($viajes->num_rows > 0): ?>

                            <form method="POST">

                                <input
                                    type="hidden"
                                    name="plan_id"
                                    value="<?= $plan_id; ?>"
                                >

                                <div class="grupo">

                                    <label for="viaje_id">Viaje *</label>

                                    <select
                                        name="viaje_id"
                                        id="viaje_id"
                                        required
                                    >

                                        <option value="">
                                            Seleccionar viaje
                                        </option>

                                        <?php while ($viaje = $viajes->fetch_assoc()): ?>

                                            <option
                                                value="<?= (int)$viaje["id"]; ?>"
                                                <?= $viaje_seleccionado === (int)$viaje["id"] ? "selected" : ""; ?>
                                            >

                                                <?= escapar(
                                                    $viaje["destino"] .
                                                    " - " .
                                                    $viaje["fecha_salida"]
                                                ); ?>

                                            </option>

                                        <?php endwhile; ?>

                                    </select>

                                </div>

                                <button
                                    type="submit"
                                    class="btn btn-principal"
                                    onclick="return confirm('¿Activar este plan y copiar sus servicios a los gastos del viaje?');"
                                >
                                    Activar plan
                                </button>

                            </form>

                        <?php else: ?>

                            <div class="alerta alerta-error">
                                No hay viajes disponibles para esta ciudad.
                                Primero debes registrar un viaje para este destino.
                            </div>

                        <?php endif; ?>

                    </div>

                <?php else: ?>

                    <div class="alerta alerta-error">
                        Este plan no tiene servicios registrados.
                        Primero debes agregar los servicios de sus proveedores.
                    </div>

                <?php endif; ?>

                <br>

                <a href="listar.php" class="btn btn-volver">
                    Volver a planes
                </a>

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
