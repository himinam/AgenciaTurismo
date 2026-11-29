
<?php

require_once __DIR__ . "/../../includes/seguridad.php";
require_once __DIR__ . "/../../conexion.php";

verificar_sesion();

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$error = "";
$transaccion_activa = false;

/* =====================================================
   DATOS INICIALES
===================================================== */

$viaje_id = (int)($_GET["viaje_id"] ?? $_POST["viaje_id"] ?? 0);

$nombre = "";
$cedula = "";
$telefono = "";

$cantidad_ninos = "0";
$cantidad_ninos_mayores = "0";
$valor_seguro_nino = "0";

$observaciones = "";
$precio_seleccionado = "";

/* =====================================================
   CONSULTAR VIAJES Y PRECIO DEL PLAN ASIGNADO
===================================================== */

$sql_viajes = "
    SELECT
        v.id,
        v.destino,
        v.fecha_salida,
        (
            SELECT p.precio_venta_persona
            FROM viaje_planes vp
            INNER JOIN planes_viaje p
                ON p.id = vp.plan_id
            WHERE vp.viaje_id = v.id
            ORDER BY vp.id DESC
            LIMIT 1
        ) AS precio_plan
    FROM viajes v
    WHERE v.estado IN ('planeado', 'abierto')
    ORDER BY v.fecha_salida ASC
";

$resultado_viajes = $conexion->query($sql_viajes);

$viajes = [];

while ($fila = $resultado_viajes->fetch_assoc()) {
    $viajes[] = $fila;
}

/* =====================================================
   REGISTRAR PASAJERO Y GENERAR COTIZACIÓN
===================================================== */

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $viaje_id = (int)($_POST["viaje_id"] ?? 0);

    $nombre = trim($_POST["nombre"] ?? "");
    $cedula = trim($_POST["cedula"] ?? "");
    $telefono = trim($_POST["telefono"] ?? "");

    $cantidad_ninos = trim($_POST["cantidad_ninos"] ?? "0");
    $cantidad_ninos_mayores = trim($_POST["cantidad_ninos_mayores"] ?? "0");
    $valor_seguro_nino = trim($_POST["valor_seguro_nino"] ?? "0");

    $observaciones = trim($_POST["observaciones"] ?? "");

    /* =============================================
       VALIDACIONES INICIALES
    ============================================= */

    if (
        $viaje_id <= 0 ||
        $nombre === "" ||
        $cantidad_ninos === "" ||
        $cantidad_ninos_mayores === "" ||
        $valor_seguro_nino === ""
    ) {

        $error = "Completa los campos obligatorios.";

    } elseif (
        !ctype_digit($cantidad_ninos) ||
        !ctype_digit($cantidad_ninos_mayores) ||
        !is_numeric($valor_seguro_nino) ||
        !is_finite((float)$valor_seguro_nino) ||
        (float)$valor_seguro_nino < 0
    ) {

        $error = "Verifica las cantidades y los valores ingresados.";

    } elseif (
        (int)$cantidad_ninos > 0 &&
        (float)$valor_seguro_nino <= 0
    ) {

        $error = "Ingresa el valor del seguro de los niños menores de 5 años.";

    } elseif (
        strlen($nombre) > 150 ||
        strlen($cedula) > 30 ||
        strlen($telefono) > 30
    ) {

        $error = "Verifica la longitud de los datos ingresados.";

    } else {

        try {

            /* =============================================
               INICIAR TRANSACCIÓN
            ============================================= */

            $conexion->begin_transaction();
            $transaccion_activa = true;

            /* =============================================
               CONSULTAR VIAJE Y PLAN ASIGNADO
            ============================================= */

            $sql = "
                SELECT
                    v.id,
                    v.destino,
                    v.fecha_salida,
                    v.fecha_regreso,
                    p.id AS plan_id,
                    p.nombre AS nombre_plan,
                    p.ciudad_id,
                    p.modalidad,
                    p.precio_venta_persona,
                    c.nombre AS ciudad
                FROM viajes v
                INNER JOIN viaje_planes vp
                    ON vp.viaje_id = v.id
                INNER JOIN planes_viaje p
                    ON p.id = vp.plan_id
                INNER JOIN ciudades c
                    ON c.id = p.ciudad_id
                WHERE v.id = ?
                  AND v.estado IN ('planeado', 'abierto')
                ORDER BY vp.id DESC
                LIMIT 1
                FOR UPDATE
            ";

            $stmt = $conexion->prepare($sql);
            $stmt->bind_param("i", $viaje_id);
            $stmt->execute();

            $viaje = $stmt->get_result()->fetch_assoc();

            $stmt->close();

            if (!$viaje) {
                throw new Exception(
                    "El viaje no está disponible o no tiene un plan asignado."
                );
            }

            if (
                !is_numeric($viaje["precio_venta_persona"]) ||
                !is_finite((float)$viaje["precio_venta_persona"]) ||
                (float)$viaje["precio_venta_persona"] <= 0
            ) {
                throw new Exception(
                    "El precio de venta del plan no es válido."
                );
            }

                        if ($cedula !== "") {

                $sql_duplicado = "
                    SELECT id
                    FROM pasajeros
                    WHERE viaje_id = ?
                      AND TRIM(cedula) = ?
                      AND estado = 'inscrito'
                    LIMIT 1
                ";

                $stmt = $conexion->prepare($sql_duplicado);
                $stmt->bind_param("is", $viaje_id, $cedula);
                $stmt->execute();

                $pasajero_existente = $stmt->get_result()->fetch_assoc();

                $stmt->close();

                if ($pasajero_existente) {
                    throw new Exception(
                        "Esta cédula ya está registrada en el viaje seleccionado."
                    );
                }
            }

            /* =============================================
               CALCULAR VALORES

               Adulto responsable:
               Paga un cupo completo.

               Niños menores de 5 años:
               Pagan únicamente seguro.

               Niños de 5 años o más:
               Pagan un cupo completo.
            ============================================= */

            $precio_cupo = (float)$viaje["precio_venta_persona"];

            $cantidad_ninos = (int)$cantidad_ninos;
            $cantidad_ninos_mayores = (int)$cantidad_ninos_mayores;

            $valor_seguro_nino = (float)$valor_seguro_nino;

            // Niños menores de 5 años: únicamente seguro.
            $total_seguro_ninos =
                $cantidad_ninos * $valor_seguro_nino;

            // Adulto responsable + niños de 5 años o más.
            $cantidad_cupos = 1 + $cantidad_ninos_mayores;

            // Total de cupos completos.
            $total_cupos = $cantidad_cupos * $precio_cupo;

            // Total que debe pagar la familia.
            $precio_venta = $total_cupos + $total_seguro_ninos;

            // Adulto responsable + todos los niños.
            $cantidad_personas =
                1 + $cantidad_ninos + $cantidad_ninos_mayores;

            if (
                !is_finite($precio_venta) ||
                !is_finite($total_seguro_ninos) ||
                $precio_venta <= 0
            ) {
                throw new Exception(
                    "No fue posible calcular correctamente el valor del pasajero."
                );
            }

            /* =============================================
               REGISTRAR PASAJERO
            ============================================= */

            $sql_pasajero = "
                INSERT INTO pasajeros (
                    viaje_id,
                    nombre,
                    cedula,
                    telefono,
                    precio_venta,
                    precio_cupo,
                    cantidad_ninos,
                    cantidad_ninos_mayores,
                    valor_seguro_nino,
                    total_seguro_ninos,
                    observaciones
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ";

            $stmt = $conexion->prepare($sql_pasajero);

            $stmt->bind_param(
                "isssddiidds",
                $viaje_id,
                $nombre,
                $cedula,
                $telefono,
                $precio_venta,
                $precio_cupo,
                $cantidad_ninos,
                $cantidad_ninos_mayores,
                $valor_seguro_nino,
                $total_seguro_ninos,
                $observaciones
            );

            $stmt->execute();
            $stmt->close();

            /* =============================================
               GENERAR CÓDIGO DE COTIZACIÓN
            ============================================= */

            $fecha_hoy = date("Y-m-d");
            $fecha_codigo = date("Ymd");

            $stmt = $conexion->prepare("
                SELECT COUNT(*) AS cantidad
                FROM cotizaciones
                WHERE DATE(fecha_cotizacion) = ?
            ");

            $stmt->bind_param("s", $fecha_hoy);
            $stmt->execute();

            $resultado_codigo = $stmt->get_result()->fetch_assoc();

            $cantidad_cotizaciones = (int)$resultado_codigo["cantidad"];

            $stmt->close();

            $codigo = "COT-" . $fecha_codigo . "-" .
                str_pad(
                    $cantidad_cotizaciones + 1,
                    4,
                    "0",
                    STR_PAD_LEFT
                );

            /* =============================================
               DATOS DE LA COTIZACIÓN
            ============================================= */

            $titulo = "Cotización - " . $viaje["destino"];

            $cliente = $nombre;
            $telefono_cliente = $telefono;
            $correo_cliente = null;

            $modalidad = ucfirst(
                strtolower(trim($viaje["modalidad"] ?? "Grupal"))
            );

            if (!in_array($modalidad, ["Grupal", "Privada"], true)) {
                $modalidad = "Grupal";
            }

            $fecha_salida = $viaje["fecha_salida"];

            $fecha_regreso = !empty($viaje["fecha_regreso"])
                ? $viaje["fecha_regreso"]
                : null;

            $fecha_cotizacion = $fecha_hoy;

            $fecha_vencimiento = date(
                "Y-m-d",
                strtotime("+15 days")
            );

            $descripcion = "Cotización generada automáticamente al registrar al pasajero.";

            $itinerario = "Viaje a " . $viaje["destino"] .
                ". Plan seleccionado: " . $viaje["nombre_plan"];

            $incluye = "Servicios correspondientes al plan asignado.";

            $no_incluye = "Conceptos no especificados en el plan.";

            $estado = "borrador";

            $observaciones_cotizacion =
                "Viaje ID: " . $viaje_id .
                ". Plan ID: " . $viaje["plan_id"] .
                ". Adultos que pagan cupo: 1." .
                ". Niños menores de 5 años: " . $cantidad_ninos .
                ". Niños de 5 años o más: " . $cantidad_ninos_mayores .
                ". " . $observaciones;

            /* =============================================
               INSERTAR COTIZACIÓN
            ============================================= */

            $sql_cotizacion = "
                INSERT INTO cotizaciones (
                    codigo,
                    ciudad_id,
                    titulo,
                    cliente,
                    telefono_cliente,
                    correo_cliente,
                    modalidad,
                    cantidad_personas,
                    fecha_salida,
                    fecha_regreso,
                    fecha_cotizacion,
                    fecha_vencimiento,
                    descripcion,
                    itinerario,
                    incluye,
                    no_incluye,
                    total,
                    estado,
                    observaciones
                ) VALUES (
                    ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?
                )
            ";

            $stmt = $conexion->prepare($sql_cotizacion);

            $ciudad_id = (int)$viaje["ciudad_id"];

            $stmt->bind_param(
                "sisssssissssssssdss",
                $codigo,
                $ciudad_id,
                $titulo,
                $cliente,
                $telefono_cliente,
                $correo_cliente,
                $modalidad,
                $cantidad_personas,
                $fecha_salida,
                $fecha_regreso,
                $fecha_cotizacion,
                $fecha_vencimiento,
                $descripcion,
                $itinerario,
                $incluye,
                $no_incluye,
                $precio_venta,
                $estado,
                $observaciones_cotizacion
            );

            $stmt->execute();

            $cotizacion_id = $conexion->insert_id;

            $stmt->close();

            /* =============================================
               CONSULTA PARA INSERTAR DETALLES
            ============================================= */

            $sql_detalle = "
                INSERT INTO detalle_cotizaciones (
                    cotizacion_id,
                    concepto,
                    descripcion,
                    cantidad,
                    valor_unitario,
                    subtotal
                ) VALUES (?, ?, ?, ?, ?, ?)
            ";

            /* =============================================
               DETALLE: CUPOS COMPLETOS
            ============================================= */

            $concepto = "Plan turístico: " . $viaje["nombre_plan"];

            $descripcion_detalle =
                "Cupo del adulto responsable y de los niños de 5 años o más.";

            $cantidad = $cantidad_cupos;
            $valor_unitario = $precio_cupo;
            $subtotal = $total_cupos;

            $stmt = $conexion->prepare($sql_detalle);

            $stmt->bind_param(
                "issidd",
                $cotizacion_id,
                $concepto,
                $descripcion_detalle,
                $cantidad,
                $valor_unitario,
                $subtotal
            );

            $stmt->execute();
            $stmt->close();

            /* =============================================
               DETALLE: SEGUROS DE NIÑOS MENORES DE 5 AÑOS
            ============================================= */

            if ($cantidad_ninos > 0) {

                $concepto = "Seguro de niños menores de 5 años";

                $descripcion_detalle =
                    "Seguro individual. Estos niños no pagan cupo.";

                $cantidad = $cantidad_ninos;
                $valor_unitario = $valor_seguro_nino;
                $subtotal = $total_seguro_ninos;

                $stmt = $conexion->prepare($sql_detalle);

                $stmt->bind_param(
                    "issidd",
                    $cotizacion_id,
                    $concepto,
                    $descripcion_detalle,
                    $cantidad,
                    $valor_unitario,
                    $subtotal
                );

                $stmt->execute();
                $stmt->close();
            }

            /* =============================================
               CONFIRMAR REGISTROS
            ============================================= */

            $conexion->commit();
            $transaccion_activa = false;

            $_SESSION["mensaje_pasajero"] =
                "Pasajero registrado y cotización " .
                $codigo . " generada correctamente.";

            $_SESSION["tipo_mensaje_pasajero"] = "success";

            header("Location: listar.php?viaje_id=" . $viaje_id);
            exit;

        } catch (Throwable $e) {

            if ($transaccion_activa) {

                try {
                    $conexion->rollback();
                } catch (Throwable $errorRollback) {
                    // Se conserva el error original.
                }

                $transaccion_activa = false;
            }

            $error = "No fue posible registrar el pasajero y generar la cotización: " .
                $e->getMessage();
        }
    }
}

/* =====================================================
   FORMATO DE DINERO
===================================================== */

function dineroRegistrar($valor) {
    return "$" . number_format((float)$valor, 0, ",", ".");
}

/* =====================================================
   PRECIO DEL VIAJE SELECCIONADO
===================================================== */

foreach ($viajes as $viaje) {

    if ((int)$viaje["id"] === $viaje_id) {

        $precio_seleccionado = $viaje["precio_plan"] !== null
            ? (float)$viaje["precio_plan"]
            : "";

        break;
    }
}

?>

<!DOCTYPE html>
<html lang="es">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Registrar pasajero</title>

    <link rel="stylesheet" href="../../assets/css/estilos.css">

    <style>

/* =====================================================
   DISEÑO PROFESIONAL - REGISTRAR PASAJERO
===================================================== */

:root {
    --pasajero-primary: #17365d;
    --pasajero-primary-dark: #102746;
    --pasajero-text: #26364d;
    --pasajero-muted: #718096;
    --pasajero-border: #e2e8f0;
    --pasajero-background: #f7f9fc;
    --pasajero-white: #ffffff;
    --pasajero-blue-light: #eff6ff;
    --pasajero-green: #16845b;
}

.contenido {
    min-width: 0;
}

.seccion {
    padding: 25px;
}

.seccion > h2 {
    color: var(--pasajero-text);
    font-size: 23px;
    font-weight: 700;
    margin-bottom: 8px;
}

.seccion > p {
    color: var(--pasajero-muted);
    font-size: 14px;
    margin-bottom: 25px;
    line-height: 1.6;
}

.formulario-contenedor {
    width: 100%;
    max-width: 1050px;
    background: var(--pasajero-white);
    padding: 32px;
    border: 1px solid var(--pasajero-border);
    border-radius: 15px;
    box-shadow: 0 5px 20px rgba(15, 35, 65, 0.05);
    box-sizing: border-box;
}

.formulario-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 22px;
}

.campo {
    display: flex;
    flex-direction: column;
    gap: 9px;
    min-width: 0;
}

.campo.completo {
    grid-column: 1 / -1;
}

.campo label {
    color: var(--pasajero-text);
    font-size: 13px;
    font-weight: 700;
}

.campo input,
.campo select,
.campo textarea {
    width: 100%;
    box-sizing: border-box;
    min-height: 46px;
    padding: 12px 14px;
    background: #ffffff;
    border: 1px solid #d9e1ec;
    border-radius: 8px;
    color: #243247;
    font-family: inherit;
    font-size: 14px;
    outline: none;
    transition: border-color 0.2s, box-shadow 0.2s;
}

.campo input:hover,
.campo select:hover,
.campo textarea:hover {
    border-color: #aabbd0;
}

.campo input:focus,
.campo select:focus,
.campo textarea:focus {
    border-color: #315f91;
    box-shadow: 0 0 0 3px rgba(49, 95, 145, 0.11);
}

.campo input[readonly] {
    background: #f0f5fb;
    color: var(--pasajero-primary);
    font-weight: 700;
    border-color: #dce7f5;
    cursor: default;
}

.campo textarea {
    min-height: 110px;
    resize: vertical;
    line-height: 1.5;
}

.campo input::placeholder,
.campo textarea::placeholder {
    color: #a0aabb;
}

.ayuda-precio {
    color: var(--pasajero-muted);
    font-size: 12px;
    line-height: 1.5;
    margin: 0;
}

.seccion-ninos {
    grid-column: 1 / -1;
    padding: 25px;
    background: #f8fafd;
    border: 1px solid #e1e8f1;
    border-radius: 12px;
}

.seccion-ninos > h3 {
    color: var(--pasajero-primary);
    font-size: 17px;
    font-weight: 700;
    margin: 0 0 9px;
}

.seccion-ninos > p {
    color: var(--pasajero-muted);
    font-size: 13px;
    line-height: 1.6;
    margin: 0 0 22px;
}

.grupo-ninos {
    padding: 20px;
    background: #ffffff;
    border: 1px solid var(--pasajero-border);
    border-radius: 10px;
    margin-top: 18px;
}

.grupo-ninos:first-of-type {
    margin-top: 0;
}

.grupo-ninos h4 {
    color: var(--pasajero-text);
    font-size: 14px;
    font-weight: 700;
    margin: 0 0 17px;
}

.grupo-ninos .formulario-grid {
    gap: 18px;
}

.seccion-ninos hr {
    border: 0;
    border-top: 1px solid #e6ebf2;
    margin: 25px 0;
}

.aviso-plan {
    background: #fff8e8;
    color: #966316;
    border: 1px solid #f1dfb8;
    border-radius: 8px;
    padding: 13px 15px;
    font-size: 13px;
    line-height: 1.5;
    margin-top: 5px;
}

.total-familia {
    grid-column: 1 / -1;
    background: linear-gradient(135deg, #f0f5fc, #f8faff);
    border: 1px solid #dce6f3;
    border-radius: 12px;
    padding: 25px;
}

.total-familia::before {
    content: "RESUMEN DE COBRO";
    display: block;
    color: var(--pasajero-primary);
    font-size: 12px;
    font-weight: 800;
    letter-spacing: 1px;
    margin-bottom: 18px;
}

.total-familia p {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    color: #536176;
    font-size: 14px;
    margin: 0;
    padding: 12px 0;
    border-bottom: 1px solid #e0e8f2;
}

.total-familia strong {
    color: var(--pasajero-text);
    font-weight: 700;
    text-align: right;
}

.total-familia p:last-child {
    border-bottom: none;
    margin-top: 8px;
    padding-top: 19px;
}

.total-familia p:last-child strong {
    color: var(--pasajero-green);
    font-size: 23px;
}

.error {
    background: #fff1f1;
    color: #a12c2c;
    border: 1px solid #f3cccc;
    border-left: 4px solid #dc5252;
    padding: 15px 17px;
    border-radius: 8px;
    margin-bottom: 23px;
    font-size: 14px;
    line-height: 1.5;
}

.botones {
    display: flex;
    justify-content: flex-end;
    align-items: center;
    gap: 12px;
    margin-top: 28px;
    padding-top: 22px;
    border-top: 1px solid #edf0f5;
}

.btn-guardar {
    background: var(--pasajero-primary);
    color: #ffffff;
    border: 1px solid var(--pasajero-primary);
    padding: 13px 25px;
    min-height: 46px;
    border-radius: 8px;
    cursor: pointer;
    font-size: 14px;
    font-weight: 700;
    transition: background 0.2s, transform 0.2s;
}

.btn-guardar:hover:not(:disabled) {
    background: var(--pasajero-primary-dark);
    transform: translateY(-1px);
}

.btn-guardar:disabled {
    background: #9ba9ba;
    border-color: #9ba9ba;
    opacity: 0.7;
    cursor: not-allowed;
}

.btn-volver {
    display: inline-flex;
    justify-content: center;
    align-items: center;
    min-height: 46px;
    box-sizing: border-box;
    background: #ffffff;
    color: #46566c;
    border: 1px solid #dce3ec;
    padding: 12px 22px;
    border-radius: 8px;
    text-decoration: none;
    font-size: 14px;
    font-weight: 600;
    transition: background 0.2s, border-color 0.2s;
}

.btn-volver:hover {
    background: #f4f6f9;
    border-color: #b8c5d5;
}

@media (max-width: 900px) {
    .seccion {
        padding: 18px;
    }

    .formulario-contenedor {
        padding: 24px;
    }
}

@media (max-width: 650px) {
    .formulario-grid {
        grid-template-columns: 1fr;
    }

    .campo.completo,
    .seccion-ninos,
    .total-familia {
        grid-column: 1;
    }

    .formulario-contenedor {
        padding: 17px;
    }

    .seccion-ninos {
        padding: 17px;
    }

    .grupo-ninos {
        padding: 15px;
    }

    .botones {
        flex-direction: column-reverse;
        align-items: stretch;
    }

    .btn-guardar,
    .btn-volver {
        width: 100%;
        text-align: center;
    }

    .total-familia {
        padding: 18px;
    }

    .total-familia p {
        font-size: 13px;
    }

    .total-familia p:last-child strong {
        font-size: 19px;
    }
}

    </style>

</head>

<body>

<div class="contenedor">

    <?php require_once __DIR__ . "/../../includes/sidebar.php"; ?>

    <main class="contenido">

        <header class="topbar">

            <h2>Registrar pasajero</h2>

            <span>
                <?php echo htmlspecialchars($_SESSION["nombre"] ?? "Usuario", ENT_QUOTES, "UTF-8"); ?>
            </span>

        </header>

        <section class="seccion">

            <h2>Información del pasajero</h2>

            <p>
                Registra al adulto responsable y los niños que lleva al viaje.
                El precio del cupo se obtiene automáticamente del plan asignado.
            </p>

            <div class="formulario-contenedor">

                <?php if ($error !== ""): ?>

                    <div class="error">
                        <?php echo htmlspecialchars($error, ENT_QUOTES, "UTF-8"); ?>
                    </div>

                <?php endif; ?>

                <form method="POST">

                    <div class="formulario-grid">

                        <div class="campo completo">

                            <label>Seleccionar viaje *</label>

                            <select
                                name="viaje_id"
                                id="viaje_id"
                                required
                            >

                                <option value="">Selecciona un viaje</option>

                                <?php foreach ($viajes as $viaje): ?>

                                    <option
                                        value="<?php echo (int)$viaje["id"]; ?>"
                                        data-precio="<?php
                                            echo $viaje["precio_plan"] !== null
                                                ? htmlspecialchars((string)$viaje["precio_plan"], ENT_QUOTES, "UTF-8")
                                                : "";
                                        ?>"
                                        <?php echo ($viaje_id == $viaje["id"]) ? "selected" : ""; ?>
                                    >

                                        <?php
                                        echo htmlspecialchars(
                                            $viaje["destino"] . " - " .
                                            date("d/m/Y", strtotime($viaje["fecha_salida"])),
                                            ENT_QUOTES,
                                            "UTF-8"
                                        );
                                        ?>

                                        <?php if ($viaje["precio_plan"] === null): ?>
                                            - Sin plan asignado
                                        <?php endif; ?>

                                    </option>

                                <?php endforeach; ?>

                            </select>

                            <div
                                id="aviso_plan"
                                class="aviso-plan"
                                style="display:none;"
                            >
                                Este viaje no tiene un plan asignado. Debes asignarle uno antes de registrar pasajeros.
                            </div>

                        </div>

                        <div class="campo completo">

                            <label>Nombre del adulto responsable *</label>

                            <input
                                type="text"
                                name="nombre"
                                maxlength="150"
                                placeholder="Nombre y apellidos"
                                value="<?php echo htmlspecialchars($nombre, ENT_QUOTES, "UTF-8"); ?>"
                                required
                            >

                        </div>

                        <div class="campo">

                            <label>Cédula o documento</label>

                            <input
                                type="text"
                                name="cedula"
                                maxlength="30"
                                placeholder="Número de documento"
                                value="<?php echo htmlspecialchars($cedula, ENT_QUOTES, "UTF-8"); ?>"
                            >

                        </div>

                        <div class="campo">

                            <label>Teléfono</label>

                            <input
                                type="text"
                                name="telefono"
                                maxlength="30"
                                placeholder="Número de contacto"
                                value="<?php echo htmlspecialchars($telefono, ENT_QUOTES, "UTF-8"); ?>"
                            >

                        </div>

                        <div class="campo completo">

                            <label>Precio del cupo</label>

                            <input
                                type="text"
                                id="precio_cupo"
                                value="<?php
                                    echo $precio_seleccionado !== ""
                                        ? dineroRegistrar($precio_seleccionado)
                                        : "";
                                ?>"
                                placeholder="Se carga automáticamente al seleccionar el viaje"
                                readonly
                            >

                            <p class="ayuda-precio">
                                Este es el precio que paga el adulto responsable y cada niño de 5 años o más.
                            </p>

                        </div>

                        <div class="seccion-ninos">

                            <h3>Información de los niños</h3>

                            <p>
                                Los niños menores de 5 años pagan únicamente el seguro.
                                Los niños de 5 años o más pagan el precio completo del cupo.
                            </p>

                            <div class="grupo-ninos">

                                <h4>Niños menores de 5 años</h4>

                                <div class="formulario-grid">

                                    <div class="campo">

                                        <label>Cantidad de niños menores de 5 años</label>

                                        <input
                                            type="number"
                                            id="cantidad_ninos"
                                            name="cantidad_ninos"
                                            min="0"
                                            step="1"
                                            value="<?php echo htmlspecialchars($cantidad_ninos, ENT_QUOTES, "UTF-8"); ?>"
                                        >

                                    </div>

                                    <div class="campo">

                                        <label>Seguro por cada niño</label>

                                        <input
                                            type="number"
                                            id="valor_seguro_nino"
                                            name="valor_seguro_nino"
                                            min="0"
                                            step="0.01"
                                            value="<?php echo htmlspecialchars($valor_seguro_nino, ENT_QUOTES, "UTF-8"); ?>"
                                        >

                                    </div>

                                </div>

                            </div>

                            <div class="grupo-ninos">

                                <h4>Niños de 5 años en adelante</h4>

                                <div class="campo">

                                    <label>Cantidad de niños de 5 años o más</label>

                                    <input
                                        type="number"
                                        id="cantidad_ninos_mayores"
                                        name="cantidad_ninos_mayores"
                                        min="0"
                                        step="1"
                                        value="<?php echo htmlspecialchars($cantidad_ninos_mayores, ENT_QUOTES, "UTF-8"); ?>"
                                    >

                                    <p class="ayuda-precio">
                                        Cada uno paga el mismo precio del cupo que el adulto responsable.
                                    </p>

                                </div>

                            </div>

                        </div>

                        <div class="total-familia">

                            <p>
                                Cupos que pagan precio completo:
                                <strong id="mostrar_cantidad_cupos">1</strong>
                            </p>

                            <p>
                                Total de cupos:
                                <strong id="mostrar_cupo">$0</strong>
                            </p>

                            <p>
                                Total de seguros de niños menores de 5 años:
                                <strong id="mostrar_seguros">$0</strong>
                            </p>

                            <p>
                                Total de personas:
                                <strong id="mostrar_personas">1</strong>
                            </p>

                            <p>
                                Total a cobrar a la familia:
                                <strong id="mostrar_total">$0</strong>
                            </p>

                        </div>

                        <div class="campo completo">

                            <label>Observaciones</label>

                            <textarea
                                name="observaciones"
                                placeholder="Información adicional..."
                            ><?php echo htmlspecialchars($observaciones, ENT_QUOTES, "UTF-8"); ?></textarea>

                        </div>

                    </div>

                    <div class="botones">

                        <button
                            type="submit"
                            class="btn-guardar"
                            id="btn_guardar"
                            <?php echo ($precio_seleccionado === "" || $precio_seleccionado <= 0) ? "disabled" : ""; ?>
                        >
                            Guardar pasajero
                        </button>

                        <a
                            href="listar.php<?php echo $viaje_id > 0 ? '?viaje_id=' . $viaje_id : ''; ?>"
                            class="btn-volver"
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

const selectorViaje = document.getElementById("viaje_id");
const campoPrecio = document.getElementById("precio_cupo");
const avisoPlan = document.getElementById("aviso_plan");
const botonGuardar = document.getElementById("btn_guardar");

const campoNinosMenores = document.getElementById("cantidad_ninos");
const campoNinosMayores = document.getElementById("cantidad_ninos_mayores");
const campoSeguro = document.getElementById("valor_seguro_nino");

function formatoDinero(valor) {

    return new Intl.NumberFormat("es-CO", {
        style: "currency",
        currency: "COP",
        maximumFractionDigits: 0
    }).format(valor);

}

function obtenerPrecioSeleccionado() {

    const opcion = selectorViaje.options[selectorViaje.selectedIndex];

    if (!opcion || opcion.dataset.precio === "") {
        return 0;
    }

    const precio = parseFloat(opcion.dataset.precio);

    return Number.isFinite(precio) && precio > 0 ? precio : 0;

}

function actualizarPrecio() {

    const precio = obtenerPrecioSeleccionado();

    if (precio > 0) {

        campoPrecio.value = formatoDinero(precio);

        avisoPlan.style.display = "none";
        botonGuardar.disabled = false;

    } else {

        campoPrecio.value = "";

        avisoPlan.style.display = selectorViaje.value !== ""
            ? "block"
            : "none";

        botonGuardar.disabled = true;
    }

    actualizarTotal();
}

function actualizarTotal() {

    const precio = obtenerPrecioSeleccionado();

    const cantidadMenores = Math.max(
        0,
        parseInt(campoNinosMenores.value, 10) || 0
    );

    const cantidadMayores = Math.max(
        0,
        parseInt(campoNinosMayores.value, 10) || 0
    );

    const seguro = Math.max(
        0,
        parseFloat(campoSeguro.value) || 0
    );

    // Adulto responsable + niños de 5 años o más.
    const cantidadCupos = 1 + cantidadMayores;

    const totalCupos = cantidadCupos * precio;

    // Niños menores de 5 años: solo pagan seguro.
    const totalSeguros = cantidadMenores * seguro;

    // Adulto responsable + todos los niños.
    const totalPersonas = 1 + cantidadMenores + cantidadMayores;

    const total = totalCupos + totalSeguros;

    document.getElementById("mostrar_cantidad_cupos").textContent =
        cantidadCupos;

    document.getElementById("mostrar_cupo").textContent =
        formatoDinero(totalCupos);

    document.getElementById("mostrar_seguros").textContent =
        formatoDinero(totalSeguros);

    document.getElementById("mostrar_personas").textContent =
        totalPersonas;

    document.getElementById("mostrar_total").textContent =
        formatoDinero(total);
}

selectorViaje.addEventListener("change", actualizarPrecio);

campoNinosMenores.addEventListener("input", actualizarTotal);
campoNinosMayores.addEventListener("input", actualizarTotal);
campoSeguro.addEventListener("input", actualizarTotal);

actualizarPrecio();

</script>

</body>
</html>

<?php
$conexion->close();
?>
