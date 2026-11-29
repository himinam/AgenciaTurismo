<?php
require_once __DIR__ . "/../../includes/seguridad.php";
require_once __DIR__ . "/../../conexion.php";

verificar_sesion();

function escapar($valor) {
    return htmlspecialchars((string)$valor, ENT_QUOTES, "UTF-8");
}

$error = "";

$ciudad_id = "";
$nombre = "";
$modalidad = "";
$duracion_dias = 1;
$duracion_noches = 0;
$precio_persona = "0";
$precio_grupo = "0";
$cantidad_minima = 1;
$cantidad_maxima = "";
$descripcion = "";
$itinerario = "";
$incluye = "";
$no_incluye = "";
$estado = "activo";

$ciudades = [];

$resultado = $conexion->query("
    SELECT id, nombre, departamento
    FROM ciudades
    WHERE estado = 'activa'
    ORDER BY nombre ASC
");

while ($fila = $resultado->fetch_assoc()) {
    $ciudades[] = $fila;
}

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
    $estado = $_POST["estado"] ?? "activo";

    $cantidad_maxima_valor = ($cantidad_maxima === "")
        ? null
        : (int)$cantidad_maxima;

    if ($ciudad_id <= 0 || $nombre === "") {
        $error = "Selecciona una ciudad e ingresa el nombre del paquete.";
    } elseif ($duracion_dias < 1 || $duracion_noches < 0) {
        $error = "La duración del paquete no es válida.";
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
            SELECT id
            FROM ciudades
            WHERE id = ? AND estado = 'activa'
            LIMIT 1
        ");

        $stmt->bind_param("i", $ciudad_id);
        $stmt->execute();
        $ciudad_valida = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$ciudad_valida) {
            $error = "La ciudad seleccionada no está disponible.";
        } else {
            try {
                $codigo = "PAQ-" . date("Ymd") . "-" . strtoupper(bin2hex(random_bytes(3)));

                $precio_persona_float = (float)$precio_persona;
                $precio_grupo_float = (float)$precio_grupo;

                $stmt = $conexion->prepare("
                    INSERT INTO paquetes_turisticos (
                        ciudad_id,
                        codigo,
                        nombre,
                        modalidad,
                        duracion_dias,
                        duracion_noches,
                        precio_persona,
                        precio_grupo,
                        cantidad_minima,
                        cantidad_maxima,
                        descripcion,
                        itinerario,
                        incluye,
                        no_incluye,
                        estado
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");

                $stmt->bind_param(
                    "isssiiddiisssss",
                    $ciudad_id,
                    $codigo,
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
                    $estado
                );

                $stmt->execute();
                $nuevo_id = $conexion->insert_id;
                $stmt->close();

                header("Location: ver.php?id=" . $nuevo_id . "&creado=1");
                exit;
            } catch (Throwable $e) {
                if (isset($stmt) && $stmt instanceof mysqli_stmt) {
                    $stmt->close();
                }

                $error = "No se pudo registrar el paquete. Verifica los datos e inténtalo nuevamente.";
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Registrar paquete turístico</title>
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
                <h1>Registrar paquete turístico</h1>
                <p>Crea un nuevo paquete comercial y asígnalo a una ciudad.</p>
            </div>

            <form method="POST" class="formulario-paquete">

                <?php if ($error !== ""): ?>
                    <div class="error-formulario">
                        <?= escapar($error) ?>
                    </div>
                <?php endif; ?>

                <section class="seccion-formulario">
                    <h3>Información general</h3>

                    <div class="campos-grid">
                        <div class="campo">
                            <label for="ciudad_id">Ciudad *</label>
                            <select name="ciudad_id" id="ciudad_id" required>
                                <option value="">Seleccionar ciudad</option>

                                <?php foreach ($ciudades as $ciudad): ?>
                                    <option
                                        value="<?= (int)$ciudad["id"] ?>"
                                        <?= (string)$ciudad_id === (string)$ciudad["id"] ? "selected" : "" ?>
                                    >
                                        <?= escapar($ciudad["nombre"]) ?>
                                        <?= $ciudad["departamento"] ? " - " . escapar($ciudad["departamento"]) : "" ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="campo">
                            <label for="nombre">Nombre del paquete *</label>
                            <input
                                type="text"
                                name="nombre"
                                id="nombre"
                                maxlength="180"
                                value="<?= escapar($nombre) ?>"
                                required
                            >
                        </div>

                        <div class="campo">
                            <label for="modalidad">Modalidad</label>
                            <input
                                type="text"
                                name="modalidad"
                                id="modalidad"
                                value="<?= escapar($modalidad) ?>"
                                placeholder="Terrestre, aéreo, pasadía..."
                            >
                        </div>

                        <div class="campo">
                            <label for="estado">Estado</label>
                            <select name="estado" id="estado">
                                <option value="activo" <?= $estado === "activo" ? "selected" : "" ?>>Activo</option>
                                <option value="inactivo" <?= $estado === "inactivo" ? "selected" : "" ?>>Inactivo</option>
                            </select>
                        </div>
                    </div>
                </section>

                <section class="seccion-formulario">
                    <h3>Duración y precios</h3>

                    <div class="campos-grid">
                        <div class="campo">
                            <label for="duracion_dias">Duración en días *</label>
                            <input type="number" name="duracion_dias" id="duracion_dias" min="1"
                                   value="<?= (int)$duracion_dias ?>" required>
                        </div>

                        <div class="campo">
                            <label for="duracion_noches">Duración en noches</label>
                            <input type="number" name="duracion_noches" id="duracion_noches" min="0"
                                   value="<?= (int)$duracion_noches ?>">
                        </div>

                        <div class="campo">
                            <label for="precio_persona">Precio por persona *</label>
                            <input type="number" name="precio_persona" id="precio_persona"
                                   min="0" step="0.01" value="<?= escapar($precio_persona) ?>" required>
                        </div>

                        <div class="campo">
                            <label for="precio_grupo">Precio por grupo</label>
                            <input type="number" name="precio_grupo" id="precio_grupo"
                                   min="0" step="0.01" value="<?= escapar($precio_grupo) ?>">
                        </div>

                        <div class="campo">
                            <label for="cantidad_minima">Cantidad mínima de personas</label>
                            <input type="number" name="cantidad_minima" id="cantidad_minima"
                                   min="1" value="<?= (int)$cantidad_minima ?>">
                        </div>

                        <div class="campo">
                            <label for="cantidad_maxima">Cantidad máxima de personas</label>
                            <input type="number" name="cantidad_maxima" id="cantidad_maxima"
                                   min="1" value="<?= escapar($cantidad_maxima) ?>"
                                   placeholder="Sin límite">
                        </div>
                    </div>
                </section>

                <section class="seccion-formulario">
                    <h3>Descripción del paquete</h3>

                    <div class="campos-grid">
                        <div class="campo completo">
                            <label for="descripcion">Descripción</label>
                            <textarea name="descripcion" id="descripcion"><?= escapar($descripcion) ?></textarea>
                        </div>

                        <div class="campo completo">
                            <label for="itinerario">Itinerario</label>
                            <textarea name="itinerario" id="itinerario"><?= escapar($itinerario) ?></textarea>
                        </div>

                        <div class="campo">
                            <label for="incluye">Servicios incluidos</label>
                            <textarea name="incluye" id="incluye"><?= escapar($incluye) ?></textarea>
                        </div>

                        <div class="campo">
                            <label for="no_incluye">Servicios no incluidos</label>
                            <textarea name="no_incluye" id="no_incluye"><?= escapar($no_incluye) ?></textarea>
                        </div>
                    </div>
                </section>

                <div class="acciones-formulario">
                    <a href="listar.php" class="boton boton-cancelar">Cancelar</a>
                    <button type="submit" class="boton boton-guardar">Guardar paquete</button>
                </div>

            </form>
        </div>
    </main>
</div>
</body>
</html>