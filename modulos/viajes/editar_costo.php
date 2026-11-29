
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

function escapar($valor) {
    return htmlspecialchars((string)$valor, ENT_QUOTES, "UTF-8");
}

function dinero($valor) {
    return "$" . number_format((float)$valor, 0, ",", ".");
}

/* CONSULTAR SERVICIO */

$stmt = $conexion->prepare("
    SELECT *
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

/* ACTUALIZAR SERVICIO */

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $precio = filter_var($_POST["precio"] ?? null, FILTER_VALIDATE_FLOAT);
    $cantidad = filter_var($_POST["cantidad"] ?? null, FILTER_VALIDATE_FLOAT);
    $observaciones = trim($_POST["observaciones"] ?? "");

    if ($precio === false || $precio < 0) {
        $error = "Ingresa un precio válido.";
    } elseif ($cantidad === false || $cantidad <= 0) {
        $error = "La cantidad debe ser mayor que cero.";
    } else {

        $subtotal = $precio * $cantidad;

        $stmt = $conexion->prepare("
            UPDATE viaje_servicios
            SET precio_unitario = ?,
                cantidad = ?,
                subtotal = ?,
                observaciones = ?
            WHERE id = ? AND viaje_id = ?
        ");

        $stmt->bind_param(
            "ddd sii",
            $precio,
            $cantidad,
            $subtotal,
            $observaciones,
            $servicio_id,
            $viaje_id
        );

        $stmt->execute();
        $stmt->close();

        header("Location: costos.php?id=" . $viaje_id . "&actualizado=1");
        exit;
    }

    $servicio["precio_unitario"] = $precio !== false ? $precio : $servicio["precio_unitario"];
    $servicio["cantidad"] = $cantidad !== false ? $cantidad : $servicio["cantidad"];
    $servicio["observaciones"] = $observaciones;
}

?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Editar costo</title>
    <link rel="stylesheet" href="../../assets/css/estilos.css">

    <style>
        .formulario-costo {
            max-width: 650px;
            background: white;
            padding: 25px;
            border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0,0,0,.06);
        }

        .campo {
            margin-bottom: 18px;
        }

        .campo label {
            display: block;
            margin-bottom: 7px;
            font-weight: 600;
        }

        .campo input,
        .campo textarea {
            width: 100%;
            padding: 11px;
            border: 1px solid #cbd5e1;
            border-radius: 7px;
            box-sizing: border-box;
        }

        .botones {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }

        .btn-guardar {
            background: #2563eb;
            color: white;
            border: none;
            padding: 11px 18px;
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

        .error {
            background: #fee2e2;
            color: #991b1b;
            padding: 12px;
            border-radius: 7px;
            margin-bottom: 15px;
        }
    </style>
</head>

<body>

<div class="contenedor">

    <?php require_once __DIR__ . "/../../includes/sidebar.php"; ?>

    <main class="contenido">

        <header class="topbar">
            <h2>Editar costo del viaje</h2>
            <span><?= escapar($_SESSION["nombre"] ?? "") ?></span>
        </header>

        <section class="formulario-costo">

            <h2><?= escapar($servicio["nombre_servicio"]) ?></h2>

            <p>
                Proveedor: <?= escapar($servicio["proveedor_nombre"]) ?>
            </p>

            <p>
                Unidad: <?= escapar($servicio["unidad_cobro"]) ?>
            </p>

            <?php if ($error !== ""): ?>
                <div class="error">
                    <?= escapar($error) ?>
                </div>
            <?php endif; ?>

            <form method="POST">

                <div class="campo">
                    <label>Precio unitario</label>
                    <input
                        type="number"
                        name="precio"
                        min="0"
                        step="0.01"
                        value="<?= escapar($servicio["precio_unitario"]) ?>"
                        required
                    >
                </div>

                <div class="campo">
                    <label>Cantidad</label>
                    <input
                        type="number"
                        name="cantidad"
                        min="0.01"
                        step="0.01"
                        value="<?= escapar($servicio["cantidad"]) ?>"
                        required
                    >
                </div>

                <div class="campo">
                    <label>Observaciones</label>
                    <textarea name="observaciones" rows="4"><?= escapar($servicio["observaciones"]) ?></textarea>
                </div>

                <p>
                    Subtotal actual:
                    <strong><?= dinero($servicio["precio_unitario"] * $servicio["cantidad"]) ?></strong>
                </p>

                <div class="botones">
                    <button type="submit" class="btn-guardar">
                        Guardar cambios
                    </button>

                    <a href="costos.php?id=<?= $viaje_id ?>" class="btn-cancelar">
                        Cancelar
                    </a>
                </div>

            </form>

        </section>

    </main>

</div>

</body>
</html>
