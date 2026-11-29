
<?php

require_once __DIR__ . "/../../includes/seguridad.php";
require_once __DIR__ . "/../../conexion.php";

verificar_sesion();

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

/* =========================================
   VALIDAR CONTACTO
========================================= */

$id = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT);

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $id = filter_input(INPUT_POST, "id", FILTER_VALIDATE_INT);
}

if (!$id || $id <= 0) {
    die("Contacto no válido.");
}

/* =========================================
   CONSULTAR CONTACTO Y CIUDAD
========================================= */

$stmt = $conexion->prepare("
    SELECT
        c.id,
        c.ciudad_id,
        c.nombre,
        c.telefono,
        c.whatsapp,
        c.correo,
        ci.nombre AS ciudad,
        ci.departamento
    FROM contactos_ciudad c
    INNER JOIN ciudades ci ON ci.id = c.ciudad_id
    WHERE c.id = ?
    LIMIT 1
");

$stmt->bind_param("i", $id);
$stmt->execute();

$contacto = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$contacto) {
    die("El contacto no existe.");
}

$ciudad_id = (int)$contacto["ciudad_id"];

/* =========================================
   ELIMINAR CONTACTO
========================================= */

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $stmt = $conexion->prepare("
        DELETE FROM contactos_ciudad
        WHERE id = ? AND ciudad_id = ?
    ");

    $stmt->bind_param("ii", $id, $ciudad_id);
    $stmt->execute();

    $eliminado = $stmt->affected_rows;
    $stmt->close();

    if ($eliminado > 0) {
        header("Location: listar.php?ciudad_id=" . $ciudad_id . "&eliminado=1");
        exit;
    }

    die("No fue posible eliminar el contacto.");
}

?>

<!DOCTYPE html>
<html lang="es">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Eliminar contacto | Agencia Turismo</title>

    <link rel="stylesheet" href="../../assets/css/estilos.css">

    <style>

        .contenido-eliminar {
            width: 100%;
            max-width: 650px;
            margin: auto;
            padding: 40px 25px;
            box-sizing: border-box;
        }

        .panel-eliminar {
            padding: 35px;
            background: white;
            border: 1px solid #e5eaf1;
            border-radius: 14px;
            box-shadow: 0 4px 15px rgba(15,23,42,.05);
            text-align: center;
        }

        .icono-eliminar {
            font-size: 50px;
            margin-bottom: 15px;
        }

        .panel-eliminar h1 {
            margin: 0 0 12px;
            color: #1e293b;
            font-size: 25px;
        }

        .panel-eliminar p {
            color: #64748b;
            line-height: 1.6;
        }

        .datos-contacto {
            padding: 18px;
            margin: 22px 0;
            background: #f8fafc;
            border: 1px solid #e5eaf1;
            border-radius: 9px;
            text-align: left;
        }

        .datos-contacto p {
            margin: 8px 0;
            font-size: 14px;
        }

        .botones-eliminar {
            display: flex;
            justify-content: center;
            gap: 12px;
            margin-top: 25px;
        }

        .btn-eliminar,
        .btn-cancelar {
            padding: 12px 20px;
            border: none;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 700;
            text-decoration: none;
            cursor: pointer;
        }

        .btn-eliminar {
            background: #dc2626;
            color: white;
        }

        .btn-cancelar {
            background: #f1f5f9;
            color: #475569;
        }

        @media (max-width: 550px) {

            .contenido-eliminar {
                padding: 20px 14px;
            }

            .panel-eliminar {
                padding: 22px;
            }

            .botones-eliminar {
                flex-direction: column;
            }

        }

    </style>

</head>

<body>

<?php require_once __DIR__ . "/../../includes/sidebar.php"; ?>

<main class="contenido-principal">

    <div class="contenido-eliminar">

        <div class="panel-eliminar">

            <div class="icono-eliminar">⚠️</div>

            <h1>Eliminar contacto</h1>

            <p>
                ¿Estás segura de que deseas eliminar este contacto?
                Esta acción no se puede deshacer.
            </p>

            <div class="datos-contacto">

                <p>
                    <strong>Nombre:</strong>
                    <?= htmlspecialchars($contacto["nombre"]) ?>
                </p>

                <p>
                    <strong>Ciudad:</strong>
                    <?= htmlspecialchars($contacto["ciudad"]) ?>
                    <?= !empty($contacto["departamento"]) ? " - " . htmlspecialchars($contacto["departamento"]) : "" ?>
                </p>

                <p>
                    <strong>Teléfono:</strong>
                    <?= htmlspecialchars($contacto["telefono"] ?: "No registrado") ?>
                </p>

                <p>
                    <strong>WhatsApp:</strong>
                    <?= htmlspecialchars($contacto["whatsapp"] ?: "No registrado") ?>
                </p>

                <p>
                    <strong>Correo:</strong>
                    <?= htmlspecialchars($contacto["correo"] ?: "No registrado") ?>
                </p>

            </div>

            <form method="POST">

                <input type="hidden" name="id" value="<?= $id ?>">

                <div class="botones-eliminar">

                    <a
                        href="listar.php?ciudad_id=<?= $ciudad_id ?>"
                        class="btn-cancelar"
                    >
                        Cancelar
                    </a>

                    <button type="submit" class="btn-eliminar">
                        Sí, eliminar contacto
                    </button>

                </div>

            </form>

        </div>

    </div>

</main>

</body>
</html>
