
<?php

require_once __DIR__ . "/../../includes/seguridad.php";
require_once __DIR__ . "/../../conexion.php";

verificar_sesion();

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$servicio_id = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT);

if (!$servicio_id || $servicio_id <= 0) {
    header("Location: listar.php");
    exit;
}

/* CONSULTAR SERVICIO */

$stmt = $conexion->prepare("
    SELECT id, viaje_id, proveedor_nombre, nombre_servicio
    FROM viaje_servicios
    WHERE id = ?
    LIMIT 1
");

$stmt->bind_param("i", $servicio_id);
$stmt->execute();

$servicio = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$servicio) {
    header("Location: listar.php");
    exit;
}

$viaje_id = (int)$servicio["viaje_id"];

$error = "";

/* ELIMINAR SERVICIO */

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $stmt = $conexion->prepare("
        DELETE FROM viaje_servicios
        WHERE id = ? AND viaje_id = ?
    ");

    $stmt->bind_param("ii", $servicio_id, $viaje_id);
    $stmt->execute();
    $stmt->close();

    header("Location: costos.php?id=" . $viaje_id . "&eliminado=1");
    exit;
}

function escapar($valor) {
    return htmlspecialchars((string)$valor, ENT_QUOTES, "UTF-8");
}

?>

<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Eliminar costo | Agencia Turismo</title>

    <link rel="stylesheet" href="../../assets/css/estilos.css">

    <style>
        .confirmacion {
            max-width: 600px;
            background: white;
            padding: 25px;
            border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0,0,0,.06);
        }

        .advertencia {
            background: #fee2e2;
            color: #991b1b;
            padding: 15px;
            border-radius: 8px;
            margin: 20px 0;
        }

        .botones {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }

        .btn-eliminar {
            background: #dc2626;
            color: white;
            padding: 11px 18px;
            border: none;
            border-radius: 7px;
            cursor: pointer;
        }

        .btn-cancelar {
            background: #e2e8f0;
            color: #334155;
            padding: 11px 18px;
            border-radius: 7px;
            text-decoration: none;
        }
    </style>
</head>

<body>

<div class="contenedor">

    <?php require_once __DIR__ . "/../../includes/sidebar.php"; ?>

    <main class="contenido">

        <header class="topbar">
            <h2>Eliminar costo</h2>
            <span><?= escapar($_SESSION["nombre"] ?? "") ?></span>
        </header>

        <section class="confirmacion">

            <h2>¿Eliminar este servicio?</h2>

            <div class="advertencia">
                Esta acción eliminará el servicio de los costos planificados de este viaje.
                No eliminará al proveedor ni su tarifa registrada.
            </div>

            <p>
                <strong>Proveedor:</strong>
                <?= escapar($servicio["proveedor_nombre"]) ?>
            </p>

            <p>
                <strong>Servicio:</strong>
                <?= escapar($servicio["nombre_servicio"]) ?>
            </p>

            <form method="POST" class="botones">

                <button type="submit" class="btn-eliminar">
                    Sí, eliminar
                </button>

                <a href="costos.php?id=<?= $viaje_id ?>" class="btn-cancelar">
                    Cancelar
                </a>

            </form>

        </section>

    </main>

</div>

</body>
</html>
