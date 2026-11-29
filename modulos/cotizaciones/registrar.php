
<?php

require_once __DIR__ . "/../../includes/seguridad.php";
require_once __DIR__ . "/../../conexion.php";

verificar_sesion();

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

function escapar($valor) {
    return htmlspecialchars((string)($valor ?? ""), ENT_QUOTES, "UTF-8");
}

/* =========================================
   SERVICIOS SELECCIONADOS DESDE PROVEEDORES
========================================= */

if (
    !isset($_SESSION["servicios_cotizacion"]) ||
    !is_array($_SESSION["servicios_cotizacion"])
) {
    $_SESSION["servicios_cotizacion"] = [];
}

$servicios_seleccionados = $_SESSION["servicios_cotizacion"];

/* =========================================
   CIUDADES DISPONIBLES
========================================= */

$ciudades = [];

$resultado_ciudades = $conexion->query("
    SELECT id, nombre
    FROM ciudades
    WHERE estado = 1
    ORDER BY nombre ASC
");

while ($fila = $resultado_ciudades->fetch_assoc()) {
    $ciudades[] = $fila;
}

/* =========================================
   DATOS INICIALES
========================================= */

$error = "";

$datos = [
    "ciudad_id" => "",
    "titulo" => "",
    "cliente" => "",
    "telefono_cliente" => "",
    "correo_cliente" => "",
    "modalidad" => "",
    "cantidad_personas" => "1",
    "fecha_salida" => "",
    "fecha_regreso" => "",
    "fecha_cotizacion" => date("Y-m-d"),
    "fecha_vencimiento" => "",
    "descripcion" => "",
    "itinerario" => "",
    "incluye" => "",
    "no_incluye" => "",
    "observaciones" => ""
];

/* =========================================
   CARGAR SERVICIOS SELECCIONADOS
   COMO CONCEPTOS INICIALES
========================================= */

$detalles = [];

foreach ($servicios_seleccionados as $servicio) {

    $detalles[] = [
        "concepto" => $servicio["concepto"] ?? "",
        "descripcion" => $servicio["descripcion"] ?? "",
        "cantidad" => (string)($servicio["cantidad"] ?? 1),
        "valor_unitario" => (string)($servicio["valor_unitario"] ?? 0)
    ];
}

/* Si no hay servicios, dejar una fila vacía */

if (empty($detalles)) {
    $detalles[] = [
        "concepto" => "",
        "descripcion" => "",
        "cantidad" => "1",
        "valor_unitario" => ""
    ];
}

/* =========================================
   PROCESAR FORMULARIO
========================================= */

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    foreach ($datos as $campo => $valor) {

        $dato_recibido = $_POST[$campo] ?? $valor;

        $datos[$campo] = is_scalar($dato_recibido)
            ? trim((string)$dato_recibido)
            : $valor;
    }

    $conceptos = $_POST["concepto"] ?? [];
    $descripciones = $_POST["descripcion_detalle"] ?? [];
    $cantidades = $_POST["cantidad"] ?? [];
    $valores = $_POST["valor_unitario"] ?? [];

    $conceptos = is_array($conceptos) ? $conceptos : [];
    $descripciones = is_array($descripciones) ? $descripciones : [];
    $cantidades = is_array($cantidades) ? $cantidades : [];
    $valores = is_array($valores) ? $valores : [];

    $cantidad_filas = max(
        count($conceptos),
        count($descripciones),
        count($cantidades),
        count($valores)
    );

    $detalles = [];

    for ($i = 0; $i < $cantidad_filas; $i++) {

        $detalles[] = [
            "concepto" => trim((string)($conceptos[$i] ?? "")),
            "descripcion" => trim((string)($descripciones[$i] ?? "")),
            "cantidad" => trim((string)($cantidades[$i] ?? "1")),
            "valor_unitario" => trim((string)($valores[$i] ?? ""))
        ];
    }

    if (empty($detalles)) {
        $detalles[] = [
            "concepto" => "",
            "descripcion" => "",
            "cantidad" => "1",
            "valor_unitario" => ""
        ];
    }

    /* =====================================
       VALIDACIONES GENERALES
    ===================================== */

    $ciudad_id = (int)$datos["ciudad_id"];
    $cantidad_personas = (int)$datos["cantidad_personas"];

    if ($ciudad_id <= 0) {

        $error = "Selecciona una ciudad.";

    } elseif ($datos["titulo"] === "") {

        $error = "Ingresa el título de la cotización.";

    } elseif ($cantidad_personas < 1) {

        $error = "La cantidad de personas debe ser como mínimo 1.";

    } elseif (
        $datos["fecha_salida"] !== "" &&
        $datos["fecha_regreso"] !== "" &&
        $datos["fecha_regreso"] < $datos["fecha_salida"]
    ) {

        $error = "La fecha de regreso no puede ser anterior a la fecha de salida.";

    } elseif (
        $datos["fecha_vencimiento"] !== "" &&
        $datos["fecha_cotizacion"] !== "" &&
        $datos["fecha_vencimiento"] < $datos["fecha_cotizacion"]
    ) {

        $error = "La fecha de vencimiento no puede ser anterior a la fecha de cotización.";

    } elseif (
        $datos["correo_cliente"] !== "" &&
        !filter_var($datos["correo_cliente"], FILTER_VALIDATE_EMAIL)
    ) {

        $error = "Ingresa un correo electrónico válido.";

    } elseif (
        $datos["modalidad"] !== "" &&
        !in_array($datos["modalidad"], ["Grupal", "Privada"], true)
    ) {

        $error = "Selecciona una modalidad válida.";
    }

    /* =====================================
       VALIDAR CIUDAD
    ===================================== */

    if ($error === "") {

        $stmt_ciudad = $conexion->prepare("
            SELECT id
            FROM ciudades
            WHERE id = ? AND estado = 1
            LIMIT 1
        ");

        $stmt_ciudad->bind_param("i", $ciudad_id);
        $stmt_ciudad->execute();

        $ciudad_valida = $stmt_ciudad->get_result()->num_rows > 0;

        $stmt_ciudad->close();

        if (!$ciudad_valida) {
            $error = "La ciudad seleccionada no está disponible.";
        }
    }

    /* =====================================
       VALIDAR CONCEPTOS Y CALCULAR TOTAL
    ===================================== */

    $detalles_validos = [];
    $total = 0;

    if ($error === "") {

        foreach ($detalles as $detalle) {

            $concepto = $detalle["concepto"];
            $descripcion_detalle = $detalle["descripcion"];
            $cantidad = $detalle["cantidad"];
            $valor_unitario = $detalle["valor_unitario"];

            if (
                $concepto === "" &&
                $descripcion_detalle === "" &&
                $valor_unitario === ""
            ) {
                continue;
            }

            if ($concepto === "") {
                $error = "Todos los conceptos deben tener un nombre.";
                break;
            }

            if (
                !is_numeric($cantidad) ||
                (float)$cantidad < 1 ||
                (float)$cantidad != (int)$cantidad
            ) {
                $error = "La cantidad debe ser un número entero mayor o igual a 1.";
                break;
            }

            if (
                $valor_unitario === "" ||
                !is_numeric($valor_unitario) ||
                (float)$valor_unitario < 0
            ) {
                $error = "Ingresa un valor unitario válido.";
                break;
            }

            $cantidad = (int)$cantidad;
            $valor_unitario = (float)$valor_unitario;
            $subtotal = $cantidad * $valor_unitario;

            $detalles_validos[] = [
                "concepto" => $concepto,
                "descripcion" => $descripcion_detalle,
                "cantidad" => $cantidad,
                "valor_unitario" => $valor_unitario,
                "subtotal" => $subtotal
            ];

            $total += $subtotal;
        }

        if ($error === "" && empty($detalles_validos)) {
            $error = "Agrega al menos un concepto a la cotización.";
        }
    }

    /* =====================================
       GUARDAR COTIZACIÓN
    ===================================== */

    if ($error === "") {

        $transaccion_iniciada = false;

        try {

            $conexion->begin_transaction();
            $transaccion_iniciada = true;

            $fecha_codigo = date("Ymd");

            $stmt_codigo = $conexion->prepare("
                SELECT COUNT(*) AS cantidad
                FROM cotizaciones
                WHERE DATE(fecha_creacion) = CURDATE()
            ");

            $stmt_codigo->execute();

            $resultado_codigo = $stmt_codigo->get_result()->fetch_assoc();

            $stmt_codigo->close();

            $consecutivo = (int)($resultado_codigo["cantidad"] ?? 0) + 1;

            $codigo = "COT-" . $fecha_codigo . "-" . str_pad(
                (string)$consecutivo,
                4,
                "0",
                STR_PAD_LEFT
            );

            $fecha_salida = $datos["fecha_salida"] !== ""
                ? $datos["fecha_salida"]
                : null;

            $fecha_regreso = $datos["fecha_regreso"] !== ""
                ? $datos["fecha_regreso"]
                : null;

            $fecha_cotizacion = $datos["fecha_cotizacion"] !== ""
                ? $datos["fecha_cotizacion"]
                : date("Y-m-d");

            $fecha_vencimiento = $datos["fecha_vencimiento"] !== ""
                ? $datos["fecha_vencimiento"]
                : null;

            $estado = "borrador";

            $stmt = $conexion->prepare("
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
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");

            $stmt->bind_param(
                "sisssssissssssssdss",
                $codigo,
                $ciudad_id,
                $datos["titulo"],
                $datos["cliente"],
                $datos["telefono_cliente"],
                $datos["correo_cliente"],
                $datos["modalidad"],
                $cantidad_personas,
                $fecha_salida,
                $fecha_regreso,
                $fecha_cotizacion,
                $fecha_vencimiento,
                $datos["descripcion"],
                $datos["itinerario"],
                $datos["incluye"],
                $datos["no_incluye"],
                $total,
                $estado,
                $datos["observaciones"]
            );

            $stmt->execute();

            $cotizacion_id = $conexion->insert_id;

            $stmt->close();

            /* =================================
               GUARDAR DETALLES DE LA COTIZACIÓN
            ================================= */

            $stmt_detalle = $conexion->prepare("
                INSERT INTO detalle_cotizaciones (
                    cotizacion_id,
                    concepto,
                    descripcion,
                    cantidad,
                    valor_unitario,
                    subtotal
                ) VALUES (?, ?, ?, ?, ?, ?)
            ");

            foreach ($detalles_validos as $detalle) {

                $concepto = $detalle["concepto"];
                $descripcion_detalle = $detalle["descripcion"];
                $cantidad = $detalle["cantidad"];
                $valor_unitario = $detalle["valor_unitario"];
                $subtotal = $detalle["subtotal"];

                $stmt_detalle->bind_param(
                    "issidd",
                    $cotizacion_id,
                    $concepto,
                    $descripcion_detalle,
                    $cantidad,
                    $valor_unitario,
                    $subtotal
                );

                $stmt_detalle->execute();
            }

            $stmt_detalle->close();

            $conexion->commit();
            $transaccion_iniciada = false;

            /* =================================
               LIMPIAR SERVICIOS SELECCIONADOS
               SOLO DESPUÉS DE GUARDAR
            ================================= */

            $_SESSION["servicios_cotizacion"] = [];

            header("Location: ver.php?id=" . $cotizacion_id . "&creada=1");
            exit;

        } catch (Throwable $e) {

            if ($transaccion_iniciada) {
                $conexion->rollback();
            }

            $error = "No fue posible guardar la cotización. Verifica los datos e inténtalo nuevamente.";
        }
    }
}

?>

<!DOCTYPE html>
<html lang="es">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Registrar cotización | Agencia Turismo</title>

    <link rel="stylesheet" href="../../assets/css/estilos.css">

    <style>

        * {
            box-sizing: border-box;
        }

        .contenedor {
            display: flex;
            width: 100%;
            min-height: 100vh;
        }

        .contenido {
            flex: 1;
            min-width: 0;
            width: 0;
            padding: 25px;
            overflow-x: hidden;
        }

        .contenido-cotizacion {
            width: 100%;
            max-width: 1450px;
            min-width: 0;
            margin: 0 auto;
        }

        .encabezado-cotizacion {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
            margin-bottom: 22px;
        }

        .encabezado-cotizacion h1 {
            margin: 0 0 7px;
            color: #1e293b;
            font-size: 26px;
        }

        .encabezado-cotizacion p {
            margin: 0;
            color: #64748b;
            font-size: 14px;
        }

        .btn-volver-cotizacion {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 11px 16px;
            background: #f1f5f9;
            color: #475569;
            border-radius: 8px;
            text-decoration: none;
            font-size: 13px;
            font-weight: 700;
            white-space: nowrap;
        }

        .seccion-cotizacion {
            width: 100%;
            min-width: 0;
            padding: 22px;
            margin-bottom: 20px;
            background: white;
            border: 1px solid #e5eaf1;
            border-radius: 11px;
        }

        .seccion-cotizacion h2 {
            margin: 0 0 20px;
            color: #1e293b;
            font-size: 17px;
        }

        .form-grid-cotizacion {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 17px;
        }

        .campo-cotizacion {
            display: flex;
            flex-direction: column;
            gap: 7px;
            min-width: 0;
            margin-bottom: 15px;
        }

        .campo-cotizacion label {
            color: #475569;
            font-size: 13px;
            font-weight: 700;
        }

        .campo-cotizacion input,
        .campo-cotizacion select,
        .campo-cotizacion textarea,
        .tabla-detalles-cotizacion input {
            width: 100%;
            min-width: 0;
            padding: 11px 12px;
            border: 1px solid #dbe2ea;
            border-radius: 7px;
            font-family: inherit;
            font-size: 13px;
        }

        .campo-cotizacion textarea {
            resize: vertical;
        }

        .campo-cotizacion input:focus,
        .campo-cotizacion select:focus,
        .campo-cotizacion textarea:focus,
        .tabla-detalles-cotizacion input:focus {
            outline: none;
            border-color: #2563eb;
        }

        .titulo-detalles-cotizacion {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 12px;
            margin-bottom: 16px;
        }

        .titulo-detalles-cotizacion h2 {
            margin: 0;
        }

        .btn-agregar-detalle {
            padding: 10px 15px;
            border: none;
            border-radius: 7px;
            background: #2563eb;
            color: white;
            font-size: 13px;
            font-weight: 700;
            cursor: pointer;
        }

        .tabla-contenedor-cotizacion {
            width: 100%;
            max-width: 100%;
            overflow-x: auto;
            overflow-y: hidden;
            -webkit-overflow-scrolling: touch;
        }

        .tabla-detalles-cotizacion {
            width: 100%;
            min-width: 800px;
            border-collapse: collapse;
        }

        .tabla-detalles-cotizacion th {
            padding: 12px 10px;
            background: #f8fafc;
            color: #64748b;
            font-size: 11px;
            text-align: left;
            text-transform: uppercase;
            white-space: nowrap;
        }

        .tabla-detalles-cotizacion td {
            padding: 10px;
            border-bottom: 1px solid #edf0f4;
            vertical-align: middle;
        }

        .tabla-detalles-cotizacion input {
            background: white;
        }

        .subtotal-detalle {
            color: #166534;
            font-size: 13px;
            font-weight: 700;
            white-space: nowrap;
        }

        .btn-eliminar-detalle {
            width: 32px;
            height: 32px;
            border: none;
            border-radius: 6px;
            background: #fee2e2;
            color: #991b1b;
            font-size: 19px;
            cursor: pointer;
        }

        .total-cotizacion {
            display: flex;
            justify-content: flex-end;
            align-items: center;
            gap: 20px;
            margin-top: 18px;
            padding: 16px;
            background: #f8fafc;
            border-radius: 8px;
        }

        .total-cotizacion span {
            color: #475569;
            font-size: 14px;
            font-weight: 600;
        }

        .total-cotizacion strong {
            color: #166534;
            font-size: 21px;
        }

        .acciones-cotizacion {
            display: flex;
            justify-content: flex-end;
            margin: 20px 0 35px;
        }

        .btn-guardar-cotizacion {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 43px;
            padding: 11px 19px;
            border: none;
            border-radius: 7px;
            background: #2563eb;
            color: white;
            font-size: 13px;
            font-weight: 700;
            cursor: pointer;
        }

        .mensaje-error-cotizacion {
            padding: 13px 16px;
            margin-bottom: 20px;
            border: 1px solid #fecaca;
            border-radius: 8px;
            background: #fee2e2;
            color: #991b1b;
            font-size: 14px;
        }

        .aviso-servicios {
            padding: 14px 16px;
            margin-bottom: 20px;
            border: 1px solid #bbf7d0;
            border-radius: 8px;
            background: #f0fdf4;
            color: #166534;
            font-size: 13px;
        }

        .aviso-servicios strong {
            display: block;
            margin-bottom: 5px;
        }

        @media (max-width: 1100px) {
            .contenido {
                padding: 20px;
            }
        }

        @media (max-width: 650px) {

            .contenido {
                padding: 18px 12px;
            }

            .encabezado-cotizacion {
                align-items: stretch;
            }

            .encabezado-cotizacion h1 {
                font-size: 22px;
            }

            .btn-volver-cotizacion {
                width: 100%;
            }

            .form-grid-cotizacion {
                grid-template-columns: 1fr;
                gap: 0;
            }

            .seccion-cotizacion {
                padding: 16px;
            }

            .titulo-detalles-cotizacion {
                align-items: stretch;
                flex-direction: column;
            }

            .btn-agregar-detalle {
                width: 100%;
            }

            .total-cotizacion {
                justify-content: space-between;
                gap: 10px;
            }

            .acciones-cotizacion {
                justify-content: stretch;
            }

            .acciones-cotizacion button {
                width: 100%;
            }
        }

    </style>

</head>

<body>

<div class="contenedor">

    <?php require_once __DIR__ . "/../../includes/sidebar.php"; ?>

    <main class="contenido">

        <div class="contenido-cotizacion">

            <div class="encabezado-cotizacion">

                <div>
                    <h1>Registrar cotización</h1>
                    <p>Registra la propuesta comercial para el destino seleccionado.</p>
                </div>

                <a href="../proveedores/listar.php" class="btn-volver-cotizacion">
                    ← Volver a proveedores
                </a>

            </div>

            <?php if ($error !== ""): ?>

                <div class="mensaje-error-cotizacion">
                    <?= escapar($error) ?>
                </div>

            <?php endif; ?>

            <?php if (!empty($servicios_seleccionados)): ?>

                <div class="aviso-servicios">

                    <strong>
                        <i class="fa-solid fa-check-circle"></i>
                        Servicios cargados desde proveedores
                    </strong>

                    Se cargaron <?= count($servicios_seleccionados) ?>
                    servicios seleccionados. Puedes modificar cantidades,
                    precios, descripciones o agregar otros conceptos antes de guardar.

                </div>

            <?php endif; ?>

            <form method="POST" id="formCotizacion">

                <!-- INFORMACIÓN GENERAL -->

                <section class="seccion-cotizacion">

                    <h2>Información general</h2>

                    <div class="form-grid-cotizacion">

                        <div class="campo-cotizacion">

                            <label for="ciudad_id">Ciudad *</label>

                            <select name="ciudad_id" id="ciudad_id" required>

                                <option value="">Seleccionar ciudad</option>

                                <?php foreach ($ciudades as $ciudad): ?>

                                    <option
                                        value="<?= (int)$ciudad["id"] ?>"
                                        <?= (string)$datos["ciudad_id"] === (string)$ciudad["id"] ? "selected" : "" ?>
                                    >
                                        <?= escapar($ciudad["nombre"]) ?>
                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>

                        <div class="campo-cotizacion">

                            <label for="titulo">Título de la cotización *</label>

                            <input
                                type="text"
                                name="titulo"
                                id="titulo"
                                value="<?= escapar($datos["titulo"]) ?>"
                                required
                            >

                        </div>

                        <div class="campo-cotizacion">

                            <label for="cliente">Nombre del cliente</label>

                            <input
                                type="text"
                                name="cliente"
                                id="cliente"
                                value="<?= escapar($datos["cliente"]) ?>"
                            >

                        </div>

                        <div class="campo-cotizacion">

                            <label for="telefono_cliente">Teléfono del cliente</label>

                            <input
                                type="text"
                                name="telefono_cliente"
                                id="telefono_cliente"
                                value="<?= escapar($datos["telefono_cliente"]) ?>"
                            >

                        </div>

                        <div class="campo-cotizacion">

                            <label for="correo_cliente">Correo del cliente</label>

                            <input
                                type="email"
                                name="correo_cliente"
                                id="correo_cliente"
                                value="<?= escapar($datos["correo_cliente"]) ?>"
                            >

                        </div>

                        <div class="campo-cotizacion">

                            <label for="modalidad">Modalidad</label>

                            <select name="modalidad" id="modalidad">

                                <option value="">Seleccionar modalidad</option>

                                <option
                                    value="Grupal"
                                    <?= $datos["modalidad"] === "Grupal" ? "selected" : "" ?>
                                >
                                    Grupal
                                </option>

                                <option
                                    value="Privada"
                                    <?= $datos["modalidad"] === "Privada" ? "selected" : "" ?>
                                >
                                    Privada
                                </option>

                            </select>

                        </div>

                        <div class="campo-cotizacion">

                            <label for="cantidad_personas">Cantidad de personas *</label>

                            <input
                                type="number"
                                name="cantidad_personas"
                                id="cantidad_personas"
                                min="1"
                                value="<?= escapar($datos["cantidad_personas"]) ?>"
                                required
                            >

                        </div>

                    </div>

                </section>

                <!-- FECHAS -->

                <section class="seccion-cotizacion">

                    <h2>Fechas</h2>

                    <div class="form-grid-cotizacion">

                        <div class="campo-cotizacion">

                            <label for="fecha_salida">Fecha de salida</label>

                            <input
                                type="date"
                                name="fecha_salida"
                                id="fecha_salida"
                                value="<?= escapar($datos["fecha_salida"]) ?>"
                            >

                        </div>

                        <div class="campo-cotizacion">

                            <label for="fecha_regreso">Fecha de regreso</label>

                            <input
                                type="date"
                                name="fecha_regreso"
                                id="fecha_regreso"
                                value="<?= escapar($datos["fecha_regreso"]) ?>"
                            >

                        </div>

                        <div class="campo-cotizacion">

                            <label for="fecha_cotizacion">Fecha de cotización *</label>

                            <input
                                type="date"
                                name="fecha_cotizacion"
                                id="fecha_cotizacion"
                                value="<?= escapar($datos["fecha_cotizacion"]) ?>"
                                required
                            >

                        </div>

                        <div class="campo-cotizacion">

                            <label for="fecha_vencimiento">Fecha de vencimiento</label>

                            <input
                                type="date"
                                name="fecha_vencimiento"
                                id="fecha_vencimiento"
                                value="<?= escapar($datos["fecha_vencimiento"]) ?>"
                            >

                        </div>

                    </div>

                </section>

                <!-- CONCEPTOS -->

                <section class="seccion-cotizacion">

                    <div class="titulo-detalles-cotizacion">

                        <h2>Conceptos de la cotización</h2>

                        <button
                            type="button"
                            class="btn-agregar-detalle"
                            id="agregarDetalle"
                        >
                            + Agregar concepto
                        </button>

                    </div>

                    <div class="tabla-contenedor-cotizacion">

                        <table class="tabla-detalles-cotizacion">

                            <thead>

                                <tr>
                                    <th>Concepto *</th>
                                    <th>Descripción</th>
                                    <th>Cantidad *</th>
                                    <th>Valor unitario *</th>
                                    <th>Subtotal</th>
                                    <th></th>
                                </tr>

                            </thead>

                            <tbody id="contenedorDetalles">

                                <?php foreach ($detalles as $detalle): ?>

                                    <tr class="fila-detalle">

                                        <td>

                                            <input
                                                type="text"
                                                name="concepto[]"
                                                value="<?= escapar($detalle["concepto"]) ?>"
                                                placeholder="Ej. Transporte"
                                                required
                                            >

                                        </td>

                                        <td>

                                            <input
                                                type="text"
                                                name="descripcion_detalle[]"
                                                value="<?= escapar($detalle["descripcion"]) ?>"
                                                placeholder="Descripción"
                                            >

                                        </td>

                                        <td>

                                            <input
                                                type="number"
                                                name="cantidad[]"
                                                min="1"
                                                step="1"
                                                value="<?= escapar($detalle["cantidad"]) ?>"
                                                class="cantidad"
                                                required
                                            >

                                        </td>

                                        <td>

                                            <input
                                                type="number"
                                                name="valor_unitario[]"
                                                min="0"
                                                step="0.01"
                                                value="<?= escapar($detalle["valor_unitario"]) ?>"
                                                class="valor-unitario"
                                                placeholder="0"
                                                required
                                            >

                                        </td>

                                        <td class="subtotal-detalle">$0</td>

                                        <td>

                                            <button
                                                type="button"
                                                class="btn-eliminar-detalle"
                                                title="Eliminar concepto"
                                            >
                                                ×
                                            </button>

                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            </tbody>

                        </table>

                    </div>

                    <div class="total-cotizacion">

                        <span>Total de la cotización</span>

                        <strong id="totalCotizacion">$0</strong>

                    </div>

                </section>

                <!-- DESCRIPCIÓN DE LA PROPUESTA -->

                <section class="seccion-cotizacion">

                    <h2>Descripción de la propuesta</h2>

                    <div class="campo-cotizacion">

                        <label for="descripcion">Descripción</label>

                        <textarea
                            name="descripcion"
                            id="descripcion"
                            rows="3"
                        ><?= escapar($datos["descripcion"]) ?></textarea>

                    </div>

                    <div class="campo-cotizacion">

                        <label for="itinerario">Itinerario</label>

                        <textarea
                            name="itinerario"
                            id="itinerario"
                            rows="4"
                        ><?= escapar($datos["itinerario"]) ?></textarea>

                    </div>

                    <div class="form-grid-cotizacion">

                        <div class="campo-cotizacion">

                            <label for="incluye">¿Qué incluye?</label>

                            <textarea
                                name="incluye"
                                id="incluye"
                                rows="4"
                            ><?= escapar($datos["incluye"]) ?></textarea>

                        </div>

                        <div class="campo-cotizacion">

                            <label for="no_incluye">¿Qué no incluye?</label>

                            <textarea
                                name="no_incluye"
                                id="no_incluye"
                                rows="4"
                            ><?= escapar($datos["no_incluye"]) ?></textarea>

                        </div>

                    </div>

                    <div class="campo-cotizacion">

                        <label for="observaciones">Observaciones</label>

                        <textarea
                            name="observaciones"
                            id="observaciones"
                            rows="3"
                        ><?= escapar($datos["observaciones"]) ?></textarea>

                    </div>

                </section>

                <div class="acciones-cotizacion">

                    <button
                        type="submit"
                        class="btn-guardar-cotizacion"
                    >
                        Guardar cotización
                    </button>

                </div>

            </form>

        </div>

    </main>

</div>

<script>

const contenedorDetalles = document.getElementById("contenedorDetalles");
const botonAgregar = document.getElementById("agregarDetalle");
const totalCotizacion = document.getElementById("totalCotizacion");

function formatoPesos(valor) {
    return "$ " + Math.round(valor).toLocaleString("es-CO");
}

function calcularTotal() {

    let total = 0;

    document.querySelectorAll(".fila-detalle").forEach(fila => {

        const cantidad = parseFloat(
            fila.querySelector(".cantidad").value
        ) || 0;

        const valor = parseFloat(
            fila.querySelector(".valor-unitario").value
        ) || 0;

        const subtotal = cantidad * valor;

        fila.querySelector(".subtotal-detalle").textContent =
            formatoPesos(subtotal);

        total += subtotal;
    });

    totalCotizacion.textContent = formatoPesos(total);
}

function agregarDetalle() {

    const fila = document.createElement("tr");

    fila.className = "fila-detalle";

    fila.innerHTML = `
        <td>
            <input
                type="text"
                name="concepto[]"
                placeholder="Ej. Transporte"
                required
            >
        </td>

        <td>
            <input
                type="text"
                name="descripcion_detalle[]"
                placeholder="Descripción"
            >
        </td>

        <td>
            <input
                type="number"
                name="cantidad[]"
                min="1"
                step="1"
                value="1"
                class="cantidad"
                required
            >
        </td>

        <td>
            <input
                type="number"
                name="valor_unitario[]"
                min="0"
                step="0.01"
                class="valor-unitario"
                placeholder="0"
                required
            >
        </td>

        <td class="subtotal-detalle">$0</td>

        <td>
            <button
                type="button"
                class="btn-eliminar-detalle"
                title="Eliminar concepto"
            >×</button>
        </td>
    `;

    contenedorDetalles.appendChild(fila);

    calcularTotal();
}

botonAgregar.addEventListener("click", agregarDetalle);

contenedorDetalles.addEventListener("input", function(evento) {

    if (
        evento.target.classList.contains("cantidad") ||
        evento.target.classList.contains("valor-unitario")
    ) {
        calcularTotal();
    }

});

contenedorDetalles.addEventListener("click", function(evento) {

    if (evento.target.classList.contains("btn-eliminar-detalle")) {

        const filas = contenedorDetalles.querySelectorAll(".fila-detalle");

        if (filas.length > 1) {

            evento.target.closest("tr").remove();
            calcularTotal();

        } else {

            alert("Debe existir al menos un concepto.");
        }
    }

});

calcularTotal();

</script>

</body>
</html>
