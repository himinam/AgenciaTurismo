<?php
require_once __DIR__ . "/../../includes/seguridad.php";
require_once __DIR__ . "/../../conexion.php";

verificar_sesion();

function escapar($valor) {
    return htmlspecialchars((string)$valor, ENT_QUOTES, "UTF-8");
}

$id = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT);

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $id = filter_input(INPUT_POST, "id", FILTER_VALIDATE_INT);
}

if (!$id || $id <= 0) {
    header("Location: listar.php");
    exit;
}

$stmt = $conexion->prepare("
    SELECT id, codigo, nombre
    FROM paquetes_turisticos
    WHERE id = ?
    LIMIT 1
");

$stmt->bind_param("i", $id);
$stmt->execute();
$paquete = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$paquete) {
    header("Location: listar.php");
    exit;
}

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (($_POST["confirmacion"] ?? "") !== "eliminar") {
        $error = "La confirmación no es válida.";
    } else {
        try {
            $stmt = $conexion->prepare("
                DELETE FROM paquetes_turisticos
                WHERE id = ?
            ");

            $stmt->bind_param("i", $id);
            $stmt->execute();

            $eliminado = $stmt->affected_rows;
            $stmt->close();

            if ($eliminado === 1) {
                header("Location: listar.php?eliminado=1");
                exit;
            }

            $error = "No se encontró el paquete para eliminar.";
        } catch (Throwable $e) {
            if (isset($stmt) && $stmt instanceof mysqli_stmt) {
                $stmt->close();
            }

            $error = "No se pudo eliminar el paquete porque puede estar relacionado con otros registros.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Eliminar paquete turístico</title>
    <link rel="stylesheet" href="../../assets/css/estilos.css">

    <style>
        .contenido {
            flex: 1;
            min-width: 0;
            padding: 25px;
            box-sizing: border-box;
        }

        .contenido-eliminar {
            max-width: 700px;
            margin: 30px auto;
        }

        .tarjeta-eliminar {
            background: white;
            padding: 28px;
            border-radius: 12px;
            box-shadow: 0 2px 12px rgba(0,0,0,.05);
            text-align: center;
        }

        .informacion-paquete {
            background: #f8fafc;
            padding: 16px;
            border-radius: 9px;
            margin: 20px 0;
            text-align: left;
        }

        .informacion-paquete p {
            margin: 8px 0;
        }

        .advertencia {
            color: #991b1b;
            font-size: 14px;
        }

        .error {
            background: #fee2e2;
            color: #991b1b;
            padding: 12px;
            border-radius: 8px;
            margin: 15px 0;
        }

        .acciones {
            display: flex;
            justify-content: center;
            gap: 10px;
            flex-wrap: wrap;
            margin-top: 22px;
        }

        .boton {
            display: inline-block;
            padding: 11px 18px;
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

        @media(max-width: 650px) {
            .contenido {
                padding: 16px;
            }

            .tarjeta-eliminar {
                padding: 20px;
            }
        }
    </style>
</head>

<body>
<div class="contenedor">

    <?php require_once __DIR__ . "/../../includes/sidebar.php"; ?>

    <main class="contenido">
        <div class="contenido-eliminar">

            <div class="tarjeta-eliminar">
                <div style="font-size:42px;">⚠️</div>

                <h1>Eliminar paquete turístico</h1>
                <p>¿Estás segura de que deseas eliminar este paquete?</p>

                <div class="informacion-paquete">
                    <p><strong>Código:</strong> <?= escapar($paquete["codigo"]) ?></p>
                    <p><strong>Nombre:</strong> <?= escapar($paquete["nombre"]) ?></p>
                </div>

                <p class="advertencia">Esta acción no se puede deshacer.</p>

                <?php if ($error !== ""): ?>
                    <div class="error"><?= escapar($error) ?></div>
                <?php endif; ?>

                <form method="POST">
                    <input type="hidden" name="id" value="<?= (int)$id ?>">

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
                            Sí, eliminar paquete
                        </button>
                    </div>
                </form>
            </div>

        </div>
    </main>
</div>
</body>
</html>