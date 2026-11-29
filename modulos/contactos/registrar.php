
<?php

require_once __DIR__ . "/../../includes/seguridad.php";
require_once __DIR__ . "/../../conexion.php";

verificar_sesion();

$ciudad_id = filter_input(INPUT_GET, "ciudad_id", FILTER_VALIDATE_INT);

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $ciudad_id = filter_input(INPUT_POST, "ciudad_id", FILTER_VALIDATE_INT);
}

if (!$ciudad_id || $ciudad_id <= 0) {
    header("Location: ../ciudades/listar.php");
    exit;
}

$stmt = $conexion->prepare("
    SELECT id, nombre, departamento
    FROM ciudades
    WHERE id = ?
    LIMIT 1
");

$stmt->bind_param("i", $ciudad_id);
$stmt->execute();

$ciudad = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$ciudad) {
    header("Location: ../ciudades/listar.php");
    exit;
}

$error = "";

$nombre = "";
$telefono = "";
$whatsapp = "";
$correo = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $nombre = trim($_POST["nombre"] ?? "");
    $telefono = trim($_POST["telefono"] ?? "");
    $whatsapp = trim($_POST["whatsapp"] ?? "");
    $correo = trim($_POST["correo"] ?? "");

    if ($nombre === "") {

        $error = "El nombre del contacto es obligatorio.";

    } elseif ($correo !== "" && !filter_var($correo, FILTER_VALIDATE_EMAIL)) {

        $error = "Escribe un correo electrónico válido.";

    } else {

        $stmt = $conexion->prepare("
            INSERT INTO contactos_ciudad (
                ciudad_id,
                categoria,
                nombre,
                telefono,
                whatsapp,
                correo,
                estado
            ) VALUES (?, 'Otros', ?, ?, ?, ?, 'activo')
        ");

        $stmt->bind_param(
            "issss",
            $ciudad_id,
            $nombre,
            $telefono,
            $whatsapp,
            $correo
        );

        $stmt->execute();
        $stmt->close();

        header("Location: listar.php?ciudad_id=" . $ciudad_id);
        exit;
    }
}

?>

<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Registrar contacto</title>
    <link rel="stylesheet" href="../../assets/css/estilos.css">

    <style>
        .contenido-contacto {
            max-width: 750px;
            margin: auto;
            padding: 30px;
            box-sizing: border-box;
        }

        .formulario-contacto {
            padding: 25px;
            background: white;
            border-radius: 12px;
            box-shadow: 0 3px 12px rgba(0,0,0,.05);
        }

        .formulario-contacto h1 {
            margin: 0 0 10px;
            color: #1e293b;
            font-size: 24px;
        }

        .ciudad-contacto {
            margin-bottom: 22px;
            color: #64748b;
            font-size: 14px;
        }

        .campo {
            margin-bottom: 18px;
        }

        .campo label {
            display: block;
            margin-bottom: 7px;
            color: #475569;
            font-size: 14px;
            font-weight: 600;
        }

        .campo input {
            width: 100%;
            padding: 12px;
            border: 1px solid #dbe2ea;
            border-radius: 8px;
            box-sizing: border-box;
            font-size: 14px;
        }

        .error-contacto {
            padding: 12px;
            margin-bottom: 18px;
            border-radius: 8px;
            background: #fee2e2;
            color: #991b1b;
        }

        .acciones {
            display: flex;
            justify-content: flex-end;
            gap: 10px;
            margin-top: 25px;
        }

        .btn-contacto {
            padding: 11px 18px;
            border: none;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
        }

        .btn-guardar {
            background: #2563eb;
            color: white;
        }

        .btn-cancelar {
            background: #e2e8f0;
            color: #334155;
        }

        @media (max-width: 600px) {
            .contenido-contacto {
                padding: 15px;
            }

            .acciones {
                flex-direction: column-reverse;
            }

            .btn-contacto {
                text-align: center;
            }
        }
    </style>
</head>

<body>

<?php require_once __DIR__ . "/../../includes/sidebar.php"; ?>

<main class="contenido-principal">

    <div class="contenido-contacto">

        <form method="POST" class="formulario-contacto">

            <h1>Registrar contacto</h1>

            <p class="ciudad-contacto">
                Ciudad: <?= htmlspecialchars($ciudad["nombre"]) ?>
                <?= !empty($ciudad["departamento"]) ? " - " . htmlspecialchars($ciudad["departamento"]) : "" ?>
            </p>

            <?php if ($error !== ""): ?>
                <div class="error-contacto">
                    <?= htmlspecialchars($error) ?>
                </div>
            <?php endif; ?>

            <input type="hidden" name="ciudad_id" value="<?= $ciudad_id ?>">

            <div class="campo">
                <label for="nombre">Nombre del contacto *</label>
                <input
                    type="text"
                    id="nombre"
                    name="nombre"
                    maxlength="150"
                    value="<?= htmlspecialchars($nombre) ?>"
                    required
                >
            </div>

            <div class="campo">
                <label for="telefono">Teléfono</label>
                <input
                    type="text"
                    id="telefono"
                    name="telefono"
                    maxlength="30"
                    value="<?= htmlspecialchars($telefono) ?>"
                >
            </div>

            <div class="campo">
                <label for="whatsapp">WhatsApp</label>
                <input
                    type="text"
                    id="whatsapp"
                    name="whatsapp"
                    maxlength="30"
                    value="<?= htmlspecialchars($whatsapp) ?>"
                >
            </div>

            <div class="campo">
                <label for="correo">Correo electrónico</label>
                <input
                    type="email"
                    id="correo"
                    name="correo"
                    maxlength="150"
                    value="<?= htmlspecialchars($correo) ?>"
                >
            </div>

            <div class="acciones">

                <a
                    href="listar.php?ciudad_id=<?= $ciudad_id ?>"
                    class="btn-contacto btn-cancelar"
                >
                    Cancelar
                </a>

                <button type="submit" class="btn-contacto btn-guardar">
                    Guardar contacto
                </button>

            </div>

        </form>

    </div>

</main>

</body>
</html>
