
<?php

require_once __DIR__ . "/../../includes/seguridad.php";
require_once __DIR__ . "/../../conexion.php";

verificar_sesion();

$id = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT);

if (!$id || $id <= 0) {
    header("Location: listar.php");
    exit;
}

$stmt = $conexion->prepare("
    SELECT id, codigo, titulo, estado
    FROM cotizaciones
    WHERE id = ?
    LIMIT 1
");

$stmt->bind_param("i", $id);
$stmt->execute();

$cotizacion = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$cotizacion) {
    header("Location: listar.php");
    exit;
}

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $confirmacion = $_POST["confirmacion"] ?? "";

    if ($confirmacion !== "eliminar") {

        $error = "Debes confirmar la eliminación.";

    } else {

        try {

            $conexion->begin_transaction();

            // Eliminar primero los conceptos asociados.
            $stmt = $conexion->prepare("
                DELETE FROM detalle_cotizaciones
                WHERE cotizacion_id = ?
            ");

            $stmt->bind_param("i", $id);
            $stmt->execute();
            $stmt->close();

            // Eliminar la cotización.
            $stmt = $conexion->prepare("
                DELETE FROM cotizaciones
                WHERE id = ?
            ");

            $stmt->bind_param("i", $id);
            $stmt->execute();

            if ($stmt->affected_rows !== 1) {
                throw new Exception("No se encontró la cotización.");
            }

            $stmt->close();

            $conexion->commit();

            header("Location: listar.php?eliminada=1");
            exit;

        } catch (Throwable $e) {

            $conexion->rollback();

            $error = "No se pudo eliminar la cotización. Inténtalo nuevamente.";
        }
    }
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

    <title>Eliminar cotización</title>

    <link rel="stylesheet" href="../../assets/css/estilos.css">

    <style>

        .contenido-eliminar {
            max-width: 700px;
            margin: auto;
            padding: 30px 20px;
        }

        .tarjeta-eliminar {
            background: white;
            padding: 30px;
            border-radius: 14px;
            box-shadow: 0 3px 15px rgba(0,0,0,.06);
            text-align: center;
        }

        .icono-advertencia {
            font-size: 48px;
            margin-bottom: 15px;
        }

        .informacion-cotizacion {
            background: #f9fafb;
            padding: 18px;
            border-radius: 10px;
            margin: 22px 0;
            text-align: left;
        }

        .informacion-cotizacion p {
            margin: 9px 0;
        }

        .acciones {
            display: flex;
            justify-content: center;
            gap: 12px;
            flex-wrap: wrap;
            margin-top: 25px;
        }

        .boton {
            display: inline-block;
            padding: 12px 18px;
            border: none;
            border-radius: 8px;
            text-decoration: none;
            cursor: pointer;
            font-weight: 600;
            font-size: 14px;
        }

        .boton-cancelar {
            background: #e5e7eb;
            color: #374151;
        }

        .boton-eliminar {
            background: #dc2626;
            color: white;
        }

        .error {
            background: #fee2e2;
            color: #991b1b;
            padding: 13px;
            border-radius: 8px;
            margin-bottom: 18px;
        }

        .advertencia {
            color: #991b1b;
            font-size: 14px;
            line-height: 1.5;
        }

    </style>

</head>

<body>

<?php require_once __DIR__ . "/../../includes/sidebar.php"; ?>

<main class="contenido-eliminar">

    <div class="tarjeta-eliminar">

        <div class="icono-advertencia">⚠️</div>

        <h1>Eliminar cotización</h1>

        <p>¿Estás seguro de que deseas eliminar esta cotización?</p>

        <div class="informacion-cotizacion">

            <p>
                <strong>Código:</strong>
                <?= escapar($cotizacion["codigo"]) ?>
            </p>

            <p>
                <strong>Nombre:</strong>
                <?= escapar($cotizacion["titulo"]) ?>
            </p>

            <p>
                <strong>Estado:</strong>
                <?= escapar(ucfirst($cotizacion["estado"])) ?>
            </p>

        </div>

        <p class="advertencia">
            Esta acción eliminará también todos los conceptos y precios
            asociados. No se puede deshacer.
        </p>

        <?php if ($error !== ""): ?>
            <div class="error">
                <?= escapar($error) ?>
            </div>
        <?php endif; ?>

        <form method="POST">

            <div class="acciones">

                <a href="ver.php?id=<?= (int)$id ?>" class="boton boton-cancelar">
                    Cancelar
                </a>

                <button
                    type="submit"
                    name="confirmacion"
                    value="eliminar"
                    class="boton boton-eliminar"
                >
                    Sí, eliminar cotización
                </button>

            </div>

        </form>

    </div>

</main>

</body>
</html>
