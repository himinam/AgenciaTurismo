
<?php

require_once __DIR__ . "/../../includes/seguridad.php";
require_once __DIR__ . "/../../conexion.php";

verificar_sesion();

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

/* FUNCIONES */

function escapar($valor) {
    return htmlspecialchars((string)$valor, ENT_QUOTES, "UTF-8");
}

/* IDENTIFICAR PROVEEDOR */

$proveedor_id = filter_input(INPUT_GET, "proveedor_id", FILTER_VALIDATE_INT);

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $proveedor_id = filter_input(INPUT_POST, "proveedor_id", FILTER_VALIDATE_INT);
}

if (!$proveedor_id || $proveedor_id <= 0) {
    die("Proveedor no válido.");
}

/* CONSULTAR PROVEEDOR */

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

/* VALORES DEL FORMULARIO */

$nombre_servicio = "";
$unidad_cobro = "servicio";
$precio = "";
$error = "";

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

/* GUARDAR SERVICIO */

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $nombre_servicio = trim($_POST["nombre_servicio"] ?? "");
    $unidad_cobro = trim($_POST["unidad_cobro"] ?? "");
    $precio = trim($_POST["precio"] ?? "");

    if ($nombre_servicio === "") {

        $error = "Escribe el nombre del servicio.";

    } elseif (!isset($unidades[$unidad_cobro])) {

        $error = "Selecciona una unidad de cobro válida.";

    } elseif (
        $precio === "" ||
        !is_numeric($precio) ||
        (float)$precio < 0
    ) {

        $error = "Escribe un precio válido.";

    } else {

        $precio = (float)$precio;

        $descripcion = "";
        $estado = "activo";

        $stmt = $conexion->prepare("
            INSERT INTO proveedor_servicios
            (
                proveedor_id,
                nombre_servicio,
                unidad_cobro,
                precio,
                descripcion,
                estado
            )
            VALUES (?, ?, ?, ?, ?, ?)
        ");

        $stmt->bind_param(
            "issdss",
            $proveedor_id,
            $nombre_servicio,
            $unidad_cobro,
            $precio,
            $descripcion,
            $estado
        );

        $stmt->execute();
        $stmt->close();

        $conexion->close();

        header("Location: servicios.php?proveedor_id=" . $proveedor_id);
        exit;
    }
}

$conexion->close();

?>

<!DOCTYPE html>
<html lang="es">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Registrar servicio | Agencia Turismo</title>

    <link rel="stylesheet" href="../../assets/css/estilos.css">

    <style>

        /* CONTENIDO PRINCIPAL */

        .contenido-registro-servicio {
            width: 100%;
            max-width: 1450px;
            margin: 0 auto;
            padding: 28px;
            box-sizing: border-box;
            min-width: 0;
        }

        /* ENCABEZADO */

        .encabezado {
            margin-bottom: 25px;
        }

        .encabezado h1 {
            margin: 0 0 8px;
            color: #172033;
        }

        .encabezado p {
            margin: 0;
            color: #64748b;
        }

        /* FORMULARIO */

        .formulario {
            width: 100%;
            max-width: 850px;
            background: white;
            padding: 28px;
            border-radius: 15px;
            border: 1px solid #e5e7eb;
            box-sizing: border-box;
        }

        .grupo {
            margin-bottom: 20px;
            min-width: 0;
        }

        .grupo label {
            display: block;
            margin-bottom: 8px;
            color: #334155;
            font-weight: 600;
            font-size: 14px;
        }

        .grupo input,
        .grupo select {
            width: 100%;
            padding: 12px 13px;
            border: 1px solid #cbd5e1;
            border-radius: 9px;
            font-size: 14px;
            box-sizing: border-box;
            outline: none;
        }

        .grupo input:focus,
        .grupo select:focus {
            border-color: #2563eb;
        }

        /* CAMPOS EN DOS COLUMNAS */

        .fila {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 18px;
        }

        /* BOTONES */

        .botones {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            margin-top: 25px;
        }

        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 12px 19px;
            border-radius: 9px;
            border: none;
            text-decoration: none;
            cursor: pointer;
            font-weight: 600;
            font-size: 14px;
        }

        .btn-guardar {
            background: #2563eb;
            color: white;
        }

        .btn-cancelar {
            background: #e2e8f0;
            color: #334155;
        }

        /* ERROR */

        .error {
            background: #fee2e2;
            color: #991b1b;
            padding: 13px;
            border-radius: 9px;
            margin-bottom: 20px;
            font-size: 14px;
        }

        /* RESPONSIVE */

        @media (max-width: 650px) {

            .contenido-registro-servicio {
                padding: 20px 14px;
            }

            .formulario {
                padding: 19px;
            }

            .fila {
                grid-template-columns: 1fr;
                gap: 0;
            }

            .botones {
                flex-direction: column;
            }

            .botones .btn {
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

        <div class="contenido-registro-servicio">

            <!-- ENCABEZADO -->

            <div class="encabezado">

                <h1>Registrar servicio y precio</h1>

                <p>
                    Proveedor:
                    <strong><?= escapar($proveedor["nombre"]) ?></strong>
                </p>

            </div>

            <!-- FORMULARIO -->

            <form method="POST" class="formulario">

                <input
                    type="hidden"
                    name="proveedor_id"
                    value="<?= (int)$proveedor_id ?>"
                >

                <?php if ($error !== ""): ?>

                    <div class="error">
                        <?= escapar($error) ?>
                    </div>

                <?php endif; ?>

                <!-- NOMBRE DEL SERVICIO -->

                <div class="grupo">

                    <label for="nombre_servicio">
                        Nombre del servicio *
                    </label>

                    <input
                        type="text"
                        id="nombre_servicio"
                        name="nombre_servicio"
                        value="<?= escapar($nombre_servicio) ?>"
                        placeholder="Ej: Habitación doble, desayuno, transporte..."
                        maxlength="180"
                        required
                    >

                </div>

                <!-- UNIDAD Y PRECIO -->

                <div class="fila">

                    <div class="grupo">

                        <label for="unidad_cobro">
                            Unidad de cobro *
                        </label>

                        <select
                            name="unidad_cobro"
                            id="unidad_cobro"
                            required
                        >

                            <?php foreach ($unidades as $valor => $etiqueta): ?>

                                <option
                                    value="<?= escapar($valor) ?>"
                                    <?= $unidad_cobro === $valor ? "selected" : "" ?>
                                >
                                    <?= escapar($etiqueta) ?>
                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    <div class="grupo">

                        <label for="precio">
                            Precio *
                        </label>

                        <input
                            type="number"
                            id="precio"
                            name="precio"
                            min="0"
                            step="0.01"
                            value="<?= escapar($precio) ?>"
                            placeholder="Ej: 120000"
                            required
                        >

                    </div>

                </div>

                <!-- BOTONES -->

                <div class="botones">

                    <button type="submit" class="btn btn-guardar">
                        Guardar servicio
                    </button>

                    <a
                        href="servicios.php?proveedor_id=<?= (int)$proveedor_id ?>"
                        class="btn btn-cancelar"
                    >
                        Cancelar
                    </a>

                </div>

            </form>

        </div><!-- Fin contenido-registro-servicio -->

    </main>

</div><!-- Fin contenedor -->

</body>
</html>
