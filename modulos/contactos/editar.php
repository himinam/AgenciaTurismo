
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
   CONSULTAR CONTACTO
========================================= */

$stmt = $conexion->prepare("
    SELECT *
    FROM contactos_ciudad
    WHERE id = ?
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
   CONSULTAR CIUDAD
========================================= */

$stmt = $conexion->prepare("
    SELECT nombre, departamento
    FROM ciudades
    WHERE id = ?
    LIMIT 1
");

$stmt->bind_param("i", $ciudad_id);
$stmt->execute();

$ciudad = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$ciudad) {
    die("La ciudad asociada al contacto no existe.");
}

/* =========================================
   VARIABLES
========================================= */

$error = "";

$nombre = $contacto["nombre"] ?? "";
$telefono = $contacto["telefono"] ?? "";
$whatsapp = $contacto["whatsapp"] ?? "";
$correo = $contacto["correo"] ?? "";

/* =========================================
   ACTUALIZAR CONTACTO
========================================= */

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
            UPDATE contactos_ciudad
            SET
                nombre = ?,
                telefono = ?,
                whatsapp = ?,
                correo = ?
            WHERE id = ? AND ciudad_id = ?
        ");

        $stmt->bind_param(
            "ssssii",
            $nombre,
            $telefono,
            $whatsapp,
            $correo,
            $id,
            $ciudad_id
        );

        $stmt->execute();
        $stmt->close();

        header("Location: listar.php?ciudad_id=" . $ciudad_id . "&actualizado=1");
        exit;
    }
}

?>

<!DOCTYPE html>
<html lang="es">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Editar contacto | Agencia Turismo</title>

    <link rel="stylesheet" href="../../assets/css/estilos.css">

    <style>

        .contenido-formulario-contacto {
            width: 100%;
            max-width: 850px;
            margin: auto;
            padding: 30px;
            box-sizing: border-box;
        }

        .encabezado-formulario {
            margin-bottom: 25px;
        }

        .encabezado-formulario h1 {
            margin: 0 0 8px;
            color: #1e293b;
            font-size: 27px;
        }

        .encabezado-formulario p {
            color: #64748b;
            font-size: 14px;
        }

        .panel-formulario {
            padding: 28px;
            background: white;
            border: 1px solid #e5eaf1;
            border-radius: 13px;
            box-shadow: 0 3px 12px rgba(15,23,42,.04);
        }

        .informacion-ciudad {
            padding: 15px 18px;
            margin-bottom: 25px;
            background: #eff6ff;
            color: #1d4ed8;
            border-radius: 9px;
            font-weight: 700;
        }

        .campos-formulario {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 18px;
        }

        .campo {
            display: flex;
            flex-direction: column;
            gap: 7px;
        }

        .campo label {
            color: #475569;
            font-size: 13px;
            font-weight: 700;
        }

        .campo input {
            width: 100%;
            padding: 12px 14px;
            border: 1px solid #dbe2ea;
            border-radius: 8px;
            box-sizing: border-box;
            font-size: 14px;
            outline: none;
        }

        .campo input:focus {
            border-color: #2563eb;
            box-shadow: 0 0 0 3px rgba(37,99,235,.08);
        }

        .mensaje-error {
            padding: 13px 16px;
            margin-bottom: 20px;
            border-radius: 8px;
            background: #fee2e2;
            color: #991b1b;
            font-size: 14px;
        }

        .botones-formulario {
            display: flex;
            justify-content: flex-end;
            gap: 12px;
            margin-top: 25px;
            padding-top: 20px;
            border-top: 1px solid #e5eaf1;
        }

        .btn-guardar,
        .btn-cancelar {
            display: inline-flex;
            justify-content: center;
            align-items: center;
            padding: 12px 20px;
            border: none;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 700;
            text-decoration: none;
            cursor: pointer;
        }

        .btn-guardar {
            background: #2563eb;
            color: white;
        }

        .btn-cancelar {
            background: #f1f5f9;
            color: #475569;
        }

        @media (max-width: 650px) {

            .contenido-formulario-contacto {
                padding: 20px 14px;
            }

            .panel-formulario {
                padding: 18px;
            }

            .campos-formulario {
                grid-template-columns: 1fr;
            }

            .botones-formulario {
                flex-direction: column;
            }

            .botones-formulario a,
            .botones-formulario button {
                width: 100%;
                box-sizing: border-box;
            }

        }

    </style>

</head>

<body>

<?php require_once __DIR__ . "/../../includes/sidebar.php"; ?>

<main class="contenido-principal">

    <div class="contenido-formulario-contacto">

        <div class="encabezado-formulario">
            <h1>✏️ Editar contacto</h1>
            <p>Actualiza los datos de la persona de contacto.</p>
        </div>

        <div class="panel-formulario">

            <div class="informacion-ciudad">
                📍 Ciudad: <?= htmlspecialchars($ciudad["nombre"]) ?>
                <?= !empty($ciudad["departamento"]) ? " - " . htmlspecialchars($ciudad["departamento"]) : "" ?>
            </div>

            <?php if ($error !== ""): ?>
                <div class="mensaje-error">
                    <?= htmlspecialchars($error) ?>
                </div>
            <?php endif; ?>

            <form method="POST">

                <input type="hidden" name="id" value="<?= $id ?>">

                <div class="campos-formulario">

                    <div class="campo">
                        <label>Nombre del contacto *</label>

                        <input
                            type="text"
                            name="nombre"
                            maxlength="150"
                            value="<?= htmlspecialchars($nombre) ?>"
                            required
                        >
                    </div>

                    <div class="campo">
                        <label>Teléfono</label>

                        <input
                            type="text"
                            name="telefono"
                            maxlength="30"
                            value="<?= htmlspecialchars($telefono) ?>"
                        >
                    </div>

                    <div class="campo">
                        <label>WhatsApp</label>

                        <input
                            type="text"
                            name="whatsapp"
                            maxlength="30"
                            value="<?= htmlspecialchars($whatsapp) ?>"
                        >
                    </div>

                    <div class="campo">
                        <label>Correo electrónico</label>

                        <input
                            type="email"
                            name="correo"
                            maxlength="150"
                            value="<?= htmlspecialchars($correo) ?>"
                        >
                    </div>

                </div>

                <div class="botones-formulario">

                    <a
                        href="listar.php?ciudad_id=<?= $ciudad_id ?>"
                        class="btn-cancelar"
                    >
                        Cancelar
                    </a>

                    <button type="submit" class="btn-guardar">
                        💾 Guardar cambios
                    </button>

                </div>

            </form>

        </div>

    </div>

</main>

</body>
</html>
