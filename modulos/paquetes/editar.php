<?php
require_once __DIR__ . "/../../includes/seguridad.php";
require_once __DIR__ . "/../../conexion.php";

verificar_sesion();

function escapar($valor) {
    return htmlspecialchars((string)$valor, ENT_QUOTES, "UTF-8");
}

$id = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT);

if (!$id || $id <= 0) {
    header("Location: listar.php");
    exit;
}

$stmt = $conexion->prepare("
    SELECT *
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

$ciudades = [];

$resultado = $conexion->query("
    SELECT id, nombre, departamento, estado
    FROM ciudades
    ORDER BY nombre ASC
");

while ($fila = $resultado->fetch_assoc()) {
    $ciudades[] = $fila;
}

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $ciudad_id = (int)($_POST["ciudad_id"] ?? 0);
    $nombre = trim($_POST["nombre"] ?? "");
    $modalidad = trim($_POST["modalidad"] ?? "");
    $duracion_dias = (int)($_POST["duracion_dias"] ?? 1);
    $duracion_noches = (int)($_POST["duracion_noches"] ?? 0);

    $precio_persona = str_replace(",", ".", trim($_POST["precio_persona"] ?? "0"));
    $precio_grupo = str_replace(",", ".", trim($_POST["precio_grupo"] ?? "0"));

    $cantidad_minima = (int)($_POST["cantidad_minima"] ?? 1);
    $cantidad_maxima = trim($_POST["cantidad_maxima"] ?? "");

    $descripcion = trim($_POST["descripcion"] ?? "");
    $itinerario = trim($_POST["itinerario"] ?? "");
    $incluye = trim($_POST["incluye"] ?? "");
    $no_incluye = trim($_POST["no_incluye"] ?? "");
    $estado = $_POST["estado"] ?? "";

    $cantidad_maxima_valor = ($cantidad_maxima === "")
        ? null
        : (int)$cantidad_maxima;

    if ($ciudad_id <= 0 || $nombre === "") {
        $error = "Selecciona una ciudad e ingresa el nombre del paquete.";
    } elseif ($duracion_dias < 1 || $duracion_noches < 0) {
        $error = "La duración ingresada no es válida.";
    } elseif (
        !is_numeric($precio_persona) ||
        !is_numeric($precio_grupo) ||
        (float)$precio_persona < 0 ||
        (float)$precio_grupo < 0
    ) {
        $error = "Los precios ingresados no son válidos.";
    } elseif ($cantidad_minima < 1) {
        $error = "La cantidad mínima debe ser al menos una persona.";
    } elseif (
        $cantidad_maxima_valor !== null &&
        ($cantidad_maxima_valor < $cantidad_minima || $cantidad_maxima_valor < 1)
    ) {
        $error = "La cantidad máxima no puede ser menor que la mínima.";
    } elseif (!in_array($estado, ["activo", "inactivo"], true)) {
        $error = "El estado seleccionado no es válido.";
    } else {
        $stmt = $conexion->prepare("
            SELECT id, estado
            FROM ciudades
            WHERE id = ?
            LIMIT 1
        ");
        $stmt->bind_param("i", $ciudad_id);
        $stmt->execute();
        $ciudad = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$ciudad) {
            $error = "La ciudad seleccionada no existe.";
        } elseif (
            $ciudad["estado"] !== "activa" &&
            (int)$ciudad_id !== (int)$paquete["ciudad_id"]
        ) {
            $error = "No puedes asignar el paquete a una ciudad inactiva.";
        } else {
            try {
                $precio_persona_float = (float)$precio_persona;
                $precio_grupo_float = (float)$precio_grupo;

                $stmt = $conexion->prepare("
                    UPDATE paquetes_turisticos
                    SET
                        ciudad_id = ?,
                        nombre = ?,
                        modalidad = ?,
                        duracion_dias = ?,
                        duracion_noches = ?,
                        precio_persona = ?,
                        precio_grupo = ?,
                        cantidad_minima = ?,
                        cantidad_maxima = ?,
                        descripcion = ?,
                        itinerario = ?,
                        incluye = ?,
                        no_incluye = ?,
                        estado = ?
                    WHERE id = ?
                ");

                $stmt->bind_param(
                    "issiiddiisssssi",
                    $ciudad_id,
                    $nombre,
                    $modalidad,
                    $duracion_dias,
                    $duracion_noches,
                    $precio_persona_float,
                    $precio_grupo_float,
                    $cantidad_minima,
                    $cantidad_maxima_valor,
                    $descripcion,
                    $itinerario,
                    $incluye,
                    $no_incluye,
                    $estado,
                    $id
                );

                $stmt->execute();
                $stmt->close();

                header("Location: ver.php?id=" . $id . "&actualizado=1");
                exit;
            } catch (Throwable $e) {
                if (isset($stmt) && $stmt instanceof mysqli_stmt) {
                    $stmt->close();
                }

                $error = "No se pudieron actualizar los datos del paquete.";
            }
        }
    }

    $paquete["ciudad_id"] = $ciudad_id;
    $paquete["nombre"] = $nombre;
    $paquete["modalidad"] = $modalidad;
    $paquete["duracion_dias"] = $duracion_dias;
    $paquete["duracion_noches"] = $duracion_noches;
    $paquete["precio_persona"] = $precio_persona;
    $paquete["precio_grupo"] = $precio_grupo;
    $paquete["cantidad_minima"] = $cantidad_minima;
    $paquete["cantidad_maxima"] = $cantidad_maxima;
    $paquete["descripcion"] = $descripcion;
    $paquete["itinerario"] = $itinerario;
    $paquete["incluye"] = $incluye;
    $paquete["no_incluye"] = $no_incluye;
    $paquete["estado"] = $estado;
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Editar paquete turístico</title>
    <link rel="stylesheet" href="../../assets/css/estilos.css">

    <style>
        .contenido {
            flex: 1;
            min-width: 0;
            padding: 25px;
            box-sizing: border-box;
        }

        .contenido-formulario {
            max-width: 1100px;
            margin: auto;
        }

        .encabezado-formulario {
            margin-bottom: 22px;
        }

        .encabezado-formulario p {
            color: #6b7280;
        }

        .formulario-paquete {
            background: white;
            padding: 25px;
            border-radius: 12px;
            box-shadow: 0 2px 12px rgba(0,0,0,.05);
        }

        .seccion-formulario {
            margin-bottom: 25px;
        }

        .seccion-formulario h3 {
            font-size: 17px;
            border-bottom: 1px solid #e5e7eb;
            padding-bottom: 12px;
            margin-bottom: 18px;
        }

        .campos-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 18px;
        }

        .campo {
            display: flex;
            flex-direction: column;
            gap: 7px;
            min-width: 0;
        }

        .campo.completo {
            grid-column: 1 / -1;
        }

        .campo label {
            font-size: 14px;
            font-weight: 600;
            color: #374151;
        }

        .campo input,
        .campo select,
        .campo textarea {
            width: 100%;
            padding: 11px 12px;
            border: 1px solid #d1d5db;
            border-radius: 8px;
            font-size: 14px;
            box-sizing: border-box;
        }

        .campo textarea {
            min-height: 100px;
            resize: vertical;
        }

        .error-formulario {
            background: #fee2e2;
            color: #991b1b;
            padding: 13px;
            border-radius: 8px;
            margin-bottom: 18px;
        }

        .acciones-formulario {
            display: flex;
            gap: 10px;
            justify-content: flex-end;
            flex-wrap: wrap;
            margin-top: 20px;
        }

        .boton {
            padding: 11px 18px;
            border: none;
            border-radius: 8px;
            text-decoration: none;
            font-weight: 600;
            cursor: pointer;
            font-size: 14px;
        }

        .boton-guardar {
            background: #2563eb;
            color: white;
        }

        .boton-cancelar {
            background: #e5e7eb;
            color: #374151;
        }

        @media(max-width: 700px) {
            .contenido {
                padding: 16px;
            }

            .formulario-paquete {
                padding: 18px;
            }

            .campos-grid {
                grid-template-columns: 1fr;
            }

            .campo.completo {
                grid-column: auto;
            }
        }
    </style>
</head>

<body>
<div class="contenedor">

    <?php require_once __DIR__ . "/../../includes/sidebar.php"; ?>

    <main class="contenido">
        <div class="contenido-formulario">

            <div class="encabezado-formulario">
                <h1>Editar paquete turístico</h1>
                <p>Modifica la información del paquete <?= escapar($paquete["codigo"]) ?>.</p>
            </div>

            <form method="POST" class="formulario-paquete">

                <?php if ($error !== ""): ?>
                    <div class="error-formulario"><?= escapar($error) ?></div>
                <?php endif; ?>

                <section class="seccion-formulario">
                    <h3>Información general</h3>

                    <div class="campos-grid">
                        <div class="campo">
                            <label for="ciudad_id">Ciudad *</label>
                            <select name="ciudad_id" id="ciudad_id" required>
                                <?php foreach ($ciudades as $ciudad): ?>
                                    <option
                                        value="<?= (int)$ciudad["id"] ?>"
                                        <?= (int)$paquete["ciudad_id"] === (int)$ciudad["id"] ? "selected" : "" ?>
                                    >
                                        <?= escapar($ciudad["nombre"]) ?>
                                        <?= $ciudad["departamento"] ? " - " . escapar($ciudad["departamento"]) : "" ?>
                                        <?= $ciudad["estado"] === "inactiva" ? " (Inactiva)" : "" ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="campo">
                            <label for="nombre">Nombre del paquete *</label>
                            <input type="text" name="nombre" id="nombre" maxlength="180"
                                   value="<?= escapar($paquete["nombre"]) ?>" required>
                        </div>

                        <div class="campo">
                            <label for="modalidad">Modalidad</label>
                            <input type="text" name="modalidad" id="modalidad"
                                   value="<?= escapar($paquete["modalidad"]) ?>">
                        </div>

                        <div class="campo">
                            <label for="estado">Estado</label>
                            <select name="estado" id="estado">
                                <option value="activo" <?= $paquete["estado"] === "activo" ? "selected" : "" ?>>Activo</option>
                                <option value="inactivo" <?= $paquete["estado"] === "inactivo" ? "selected" : "" ?>>Inactivo</option>
                            </select>
                        </div>
                    </div>
                </section>

                <section class="seccion-formulario">
                    <h3>Duración y precios</h3>

                    <div class="campos-grid">
                        <div class="campo">
                            <label for="duracion_dias">Duración en días *</label>
                            <input type="number" name="duracion_dias" id="duracion_dias"
                                   min="1" value="<?= (int)$paquete["duracion_dias"] ?>" required>
                        </div>

                        <div class="campo">
                            <label for="duracion_noches">Duración en noches</label>
                            <input type="number" name="duracion_noches" id="duracion_noches"
                                   min="0" value="<?= (int)$paquete["duracion_noches"] ?>">
                        </div>

                        <div class="campo">
                            <label for="precio_persona">Precio por persona *</label>
                            <input type="number" name="precio_persona" id="precio_persona"
                                   min="0" step="0.01" value="<?= escapar($paquete["precio_persona"]) ?>" required>
                        </div>

                        <div class="campo">
                            <label for="precio_grupo">Precio por grupo</label>
                            <input type="number" name="precio_grupo" id="precio_grupo"
                                   min="0" step="0.01" value="<?= escapar($paquete["precio_grupo"]) ?>">
                        </div>

                        <div class="campo">
                            <label for="cantidad_minima">Cantidad mínima de personas</label>
                            <input type="number" name="cantidad_minima" id="cantidad_minima"
                                   min="1" value="<?= (int)$paquete["cantidad_minima"] ?>">
                        </div>

                        <div class="campo">
                            <label for="cantidad_maxima">Cantidad máxima de personas</label>
                            <input type="number" name="cantidad_maxima" id="cantidad_maxima"
                                   min="1" value="<?= escapar($paquete["cantidad_maxima"]) ?>"
                                   placeholder="Sin límite">
                        </div>
                    </div>
                </section>

                <section class="seccion-formulario">
                    <h3>Descripción del paquete</h3>

                    <div class="campos-grid">
                        <div class="campo completo">
                            <label for="descripcion">Descripción</label>
                            <textarea name="descripcion" id="descripcion"><?= escapar($paquete["descripcion"]) ?></textarea>
                        </div>

                        <div class="campo completo">
                            <label for="itinerario">Itinerario</label>
                            <textarea name="itinerario" id="itinerario"><?= escapar($paquete["itinerario"]) ?></textarea>
                        </div>

                        <div class="campo">
                            <label for="incluye">Servicios incluidos</label>
                            <textarea name="incluye" id="incluye"><?= escapar($paquete["incluye"]) ?></textarea>
                        </div>

                        <div class="campo">
                            <label for="no_incluye">Servicios no incluidos</label>
                            <textarea name="no_incluye" id="no_incluye"><?= escapar($paquete["no_incluye"]) ?></textarea>
                        </div>
                    </div>
                </section>

                <div class="acciones-formulario">
                    <a href="ver.php?id=<?= (int)$id ?>" class="boton boton-cancelar">Cancelar</a>
                    <button type="submit" class="boton boton-guardar">Guardar cambios</button>
                </div>

            </form>
        </div>
    </main>
</div>
</body>
</html>