
<?php

require_once __DIR__ . "/../../includes/seguridad.php";
require_once __DIR__ . "/../../conexion.php";

verificar_sesion();

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$error = "";

$ciudad_id = 0;
$nombre = "";
$modalidad = "";
$descripcion = "";
$dias = 1;
$noches = 0;
$precio_venta_persona = 0;

/* =========================================
   REGISTRAR PLAN
========================================= */

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $ciudad_id = (int)($_POST["ciudad_id"] ?? 0);
    $nombre = trim($_POST["nombre"] ?? "");
    $modalidad = trim($_POST["modalidad"] ?? "");
    $descripcion = trim($_POST["descripcion"] ?? "");
    $dias = filter_var($_POST["dias"] ?? 0, FILTER_VALIDATE_INT);
    $noches = filter_var($_POST["noches"] ?? 0, FILTER_VALIDATE_INT);
    $precio_venta_persona = trim($_POST["precio_venta_persona"] ?? "");

    if ($dias === false) {
        $dias = 0;
    }

    if ($noches === false) {
        $noches = -1;
    }

    if (!is_numeric($precio_venta_persona)) {
        $precio_venta_persona = -1;
    } else {
        $precio_venta_persona = (float)$precio_venta_persona;
    }

    /* VALIDACIONES */

    if ($ciudad_id <= 0) {

        $error = "Selecciona una ciudad.";

    } elseif ($nombre === "") {

        $error = "Escribe el nombre del plan.";

    } elseif (function_exists("mb_strlen") ? mb_strlen($nombre) > 180 : strlen($nombre) > 180) {

        $error = "El nombre del plan no puede superar los 180 caracteres.";

    } elseif (function_exists("mb_strlen") ? mb_strlen($modalidad) > 100 : strlen($modalidad) > 100) {

        $error = "La modalidad no puede superar los 100 caracteres.";

    } elseif ($dias < 1) {

        $error = "La duración debe ser de mínimo un día.";

    } elseif ($noches < 0 || $noches > $dias) {

        $error = "La cantidad de noches no puede ser negativa ni superar los días.";

    } elseif ($precio_venta_persona < 0) {

        $error = "El precio de referencia no puede ser negativo.";

    } else {

        /* VERIFICAR CIUDAD ACTIVA */

        $stmt = $conexion->prepare("
            SELECT id
            FROM ciudades
            WHERE id = ?
              AND estado = 'activa'
            LIMIT 1
        ");

        $stmt->bind_param("i", $ciudad_id);
        $stmt->execute();

        $ciudad = $stmt->get_result()->fetch_assoc();

        $stmt->close();

        if (!$ciudad) {

            $error = "La ciudad seleccionada no está disponible.";

        } else {

            try {

                /* GUARDAR PLAN */

                $stmt = $conexion->prepare("
                    INSERT INTO planes_viaje (
                        ciudad_id,
                        nombre,
                        modalidad,
                        descripcion,
                        dias,
                        noches,
                        precio_venta_persona
                    )
                    VALUES (?, ?, ?, ?, ?, ?, ?)
                ");

                $stmt->bind_param(
                    "isssiid",
                    $ciudad_id,
                    $nombre,
                    $modalidad,
                    $descripcion,
                    $dias,
                    $noches,
                    $precio_venta_persona
                );

                $stmt->execute();

                $plan_id = $conexion->insert_id;

                $stmt->close();

                /* CONTINUAR CON LOS SERVICIOS DEL PLAN */

                header("Location: agregar_servicios.php?plan_id=" . $plan_id);
                exit;

            } catch (Throwable $e) {

                $error = "No fue posible guardar el plan. Verifica los datos e inténtalo nuevamente.";

            }
        }
    }
}

/* =========================================
   CONSULTAR CIUDADES ACTIVAS
========================================= */

$ciudades = $conexion->query("
    SELECT id, nombre
    FROM ciudades
    WHERE estado = 'activa'
    ORDER BY nombre ASC
");

?>

<!DOCTYPE html>
<html lang="es">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Crear plan de viaje</title>

    <link rel="stylesheet" href="../../assets/css/estilos.css">

    <style>

        .contenedor-formulario {
            background: white;
            padding: 25px;
            border-radius: 12px;
            max-width: 750px;
            margin: 25px auto;
            box-shadow: 0 3px 12px rgba(0,0,0,0.05);
        }

        .contenedor-formulario h2 {
            color: #10213b;
            margin-top: 0;
        }

        .grupo {
            margin-bottom: 20px;
        }

        .grupo label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: #334155;
        }

        .grupo input,
        .grupo select,
        .grupo textarea {
            width: 100%;
            padding: 12px;
            border: 1px solid #cbd5e1;
            border-radius: 7px;
            font-size: 14px;
            box-sizing: border-box;
        }

        .grupo input:focus,
        .grupo select:focus,
        .grupo textarea:focus {
            outline: none;
            border-color: #2563eb;
        }

        .grupo textarea {
            min-height: 110px;
            resize: vertical;
        }

        .ayuda {
            display: block;
            margin-top: 6px;
            color: #64748b;
            font-size: 12px;
            line-height: 1.5;
        }

        .fila {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 15px;
        }

        .botones {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }

        .btn-guardar {
            background: #10213b;
            color: white;
            border: none;
            padding: 12px 20px;
            border-radius: 7px;
            cursor: pointer;
            font-weight: 600;
        }

        .btn-volver {
            background: #e2e8f0;
            color: #334155;
            padding: 12px 20px;
            border-radius: 7px;
            text-decoration: none;
        }

        .error {
            background: #fee2e2;
            color: #991b1b;
            padding: 12px;
            border-radius: 7px;
            margin-bottom: 18px;
        }

        @media (max-width: 600px) {

            .contenedor-formulario {
                padding: 18px;
            }

            .fila {
                grid-template-columns: 1fr;
                gap: 0;
            }

            .botones {
                flex-direction: column;
            }

            .botones button,
            .botones a {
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

            <h3>Crear plan de viaje</h3>

            <span>
                <?= htmlspecialchars($_SESSION["nombre"] ?? "Usuario", ENT_QUOTES, "UTF-8"); ?>
            </span>

        </header>

        <section class="seccion">

            <div class="contenedor-formulario">

                <h2>Nuevo plan de viaje</h2>

                <p>
                    Registra una opción de viaje para una ciudad,
                    indicando su duración y modalidad. Después podrás
                    seleccionar los proveedores y servicios disponibles
                    para ese destino.
                </p>

                <?php if ($error !== ""): ?>

                    <div class="error">
                        <?= htmlspecialchars($error, ENT_QUOTES, "UTF-8"); ?>
                    </div>

                <?php endif; ?>

                <form method="POST">

                    <div class="grupo">

                        <label for="ciudad_id">Ciudad del plan *</label>

                        <select name="ciudad_id" id="ciudad_id" required>

                            <option value="">Seleccionar ciudad</option>

                            <?php while ($ciudad = $ciudades->fetch_assoc()): ?>

                                <option
                                    value="<?= (int)$ciudad["id"]; ?>"
                                    <?= $ciudad_id === (int)$ciudad["id"] ? "selected" : ""; ?>
                                >
                                    <?= htmlspecialchars($ciudad["nombre"], ENT_QUOTES, "UTF-8"); ?>
                                </option>

                            <?php endwhile; ?>

                        </select>

                    </div>

                    <div class="grupo">

                        <label for="nombre">Nombre del plan *</label>

                        <input
                            type="text"
                            id="nombre"
                            name="nombre"
                            maxlength="180"
                            placeholder="Ejemplo: Guatapé - Pasadía"
                            value="<?= htmlspecialchars($nombre, ENT_QUOTES, "UTF-8"); ?>"
                            required
                        >

                    </div>

                    <div class="grupo">

                        <label for="modalidad">Modalidad</label>

                        <input
                            type="text"
                            id="modalidad"
                            name="modalidad"
                            maxlength="100"
                            placeholder="Ejemplo: Pasadía, familiar, grupal"
                            value="<?= htmlspecialchars($modalidad, ENT_QUOTES, "UTF-8"); ?>"
                        >

                    </div>

                    <div class="fila">

                        <div class="grupo">

                            <label for="dias">Duración en días *</label>

                            <input
                                type="number"
                                id="dias"
                                name="dias"
                                min="1"
                                value="<?= (int)$dias; ?>"
                                required
                            >

                        </div>

                        <div class="grupo">

                            <label for="noches">Cantidad de noches *</label>

                            <input
                                type="number"
                                id="noches"
                                name="noches"
                                min="0"
                                value="<?= (int)$noches; ?>"
                                required
                            >

                        </div>

                    </div>

                    <div class="grupo">

                        <label for="precio_venta_persona">
                            Precio de referencia por persona
                        </label>

                        <input
                            type="number"
                            id="precio_venta_persona"
                            name="precio_venta_persona"
                            min="0"
                            step="0.01"
                            value="<?= htmlspecialchars((string)$precio_venta_persona, ENT_QUOTES, "UTF-8"); ?>"
                            required
                        >

                        <small class="ayuda">
                            Este valor sirve como referencia inicial.
                            El precio definitivo se ajustará al organizar
                            cada viaje, teniendo en cuenta los servicios
                            y costos contratados.
                        </small>

                    </div>

                    <div class="grupo">

                        <label for="descripcion">Descripción</label>

                        <textarea
                            id="descripcion"
                            name="descripcion"
                            placeholder="Describe brevemente el plan, sus actividades o características..."
                        ><?= htmlspecialchars($descripcion, ENT_QUOTES, "UTF-8"); ?></textarea>

                    </div>

                    <div class="botones">

                        <button type="submit" class="btn-guardar">
                            Guardar y agregar servicios
                        </button>

                        <a href="listar.php" class="btn-volver">
                            Volver
                        </a>

                    </div>

                </form>

            </div>

        </section>

    </main>

</div>

</body>
</html>

<?php
$conexion->close();
?>
