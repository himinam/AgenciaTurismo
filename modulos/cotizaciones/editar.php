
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

$error = "";

$estados = [
    "borrador",
    "enviada",
    "aprobada",
    "rechazada",
    "vencida"
];

$stmt = $conexion->prepare("
    SELECT *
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

$detalles = [];

$stmt = $conexion->prepare("
    SELECT *
    FROM detalle_cotizaciones
    WHERE cotizacion_id = ?
    ORDER BY id ASC
");

$stmt->bind_param("i", $id);
$stmt->execute();

$resultado_detalles = $stmt->get_result();

while ($fila = $resultado_detalles->fetch_assoc()) {
    $detalles[] = $fila;
}

$stmt->close();

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $ciudad_id = (int)($_POST["ciudad_id"] ?? 0);
    $titulo = trim($_POST["titulo"] ?? "");
    $cliente = trim($_POST["cliente"] ?? "");
    $telefono = trim($_POST["telefono_cliente"] ?? "");
    $correo = trim($_POST["correo_cliente"] ?? "");
    $modalidad = trim($_POST["modalidad"] ?? "");
    $cantidad_personas = (int)($_POST["cantidad_personas"] ?? 1);

    $fecha_salida = $_POST["fecha_salida"] ?? "";
    $fecha_regreso = $_POST["fecha_regreso"] ?? "";
    $fecha_cotizacion = $_POST["fecha_cotizacion"] ?? "";
    $fecha_vencimiento = $_POST["fecha_vencimiento"] ?? "";

    $descripcion = trim($_POST["descripcion"] ?? "");
    $itinerario = trim($_POST["itinerario"] ?? "");
    $incluye = trim($_POST["incluye"] ?? "");
    $no_incluye = trim($_POST["no_incluye"] ?? "");
    $observaciones = trim($_POST["observaciones"] ?? "");

    $estado = $_POST["estado"] ?? "borrador";

    $conceptos = $_POST["concepto"] ?? [];
    $descripciones = $_POST["descripcion_detalle"] ?? [];
    $cantidades = $_POST["cantidad"] ?? [];
    $precios = $_POST["valor_unitario"] ?? [];

    if ($ciudad_id <= 0) {
        $error = "Selecciona una ciudad.";
    } elseif ($titulo === "") {
        $error = "El nombre de la cotización es obligatorio.";
    } elseif ($cantidad_personas < 1) {
        $error = "La cantidad de personas debe ser mínimo 1.";
    } elseif (!in_array($estado, $estados, true)) {
        $error = "El estado seleccionado no es válido.";
    } elseif (
        $fecha_salida !== "" &&
        $fecha_regreso !== "" &&
        $fecha_regreso < $fecha_salida
    ) {
        $error = "La fecha de regreso no puede ser anterior a la salida.";
    } else {

        $stmt = $conexion->prepare("
            SELECT id
            FROM ciudades
            WHERE id = ? AND estado = 'activa'
            LIMIT 1
        ");

        $stmt->bind_param("i", $ciudad_id);
        $stmt->execute();

        if (!$stmt->get_result()->fetch_assoc()) {
            $error = "La ciudad seleccionada no está disponible.";
        }

        $stmt->close();
    }

    $nuevos_detalles = [];
    $total = 0;

    if ($error === "") {

        foreach ($conceptos as $i => $concepto) {

            $concepto = trim($concepto);
            $detalle_descripcion = trim($descripciones[$i] ?? "");
            $cantidad = (int)($cantidades[$i] ?? 1);
            $valor_unitario = $precios[$i] ?? 0;

            if ($concepto === "") {
                continue;
            }

            if (
                $cantidad < 1 ||
                !is_numeric($valor_unitario) ||
                (float)$valor_unitario < 0
            ) {
                $error = "Revisa las cantidades y los precios.";
                break;
            }

            $valor_unitario = (float)$valor_unitario;
            $subtotal = $cantidad * $valor_unitario;

            $nuevos_detalles[] = [
                "concepto" => $concepto,
                "descripcion" => $detalle_descripcion,
                "cantidad" => $cantidad,
                "valor_unitario" => $valor_unitario,
                "subtotal" => $subtotal
            ];

            $total += $subtotal;
        }

        if (count($nuevos_detalles) === 0 && $error === "") {
            $error = "Agrega por lo menos un concepto.";
        }
    }

    if ($error === "") {

        try {

            $conexion->begin_transaction();

            $fecha_salida = $fecha_salida !== "" ? $fecha_salida : null;
            $fecha_regreso = $fecha_regreso !== "" ? $fecha_regreso : null;
            $fecha_vencimiento = $fecha_vencimiento !== "" ? $fecha_vencimiento : null;

            $stmt = $conexion->prepare("
                UPDATE cotizaciones SET
                    ciudad_id = ?,
                    titulo = ?,
                    cliente = ?,
                    telefono_cliente = ?,
                    correo_cliente = ?,
                    modalidad = ?,
                    cantidad_personas = ?,
                    fecha_salida = ?,
                    fecha_regreso = ?,
                    fecha_cotizacion = ?,
                    fecha_vencimiento = ?,
                    descripcion = ?,
                    itinerario = ?,
                    incluye = ?,
                    no_incluye = ?,
                    total = ?,
                    estado = ?,
                    observaciones = ?
                WHERE id = ?
            ");

            $stmt->bind_param(
                "isssssisssssss dsssi",
                $ciudad_id,
                $titulo,
                $cliente,
                $telefono,
                $correo,
                $modalidad,
                $cantidad_personas,
                $fecha_salida,
                $fecha_regreso,
                $fecha_cotizacion,
                $fecha_vencimiento,
                $descripcion,
                $itinerario,
                $incluye,
                $no_incluye,
                $total,
                $estado,
                $observaciones,
                $id
            );

            // Tipos corregidos para los valores enviados a MySQL.
            $stmt->close();

            $stmt = $conexion->prepare("
                UPDATE cotizaciones SET
                    ciudad_id = ?,
                    titulo = ?,
                    cliente = ?,
                    telefono_cliente = ?,
                    correo_cliente = ?,
                    modalidad = ?,
                    cantidad_personas = ?,
                    fecha_salida = ?,
                    fecha_regreso = ?,
                    fecha_cotizacion = ?,
                    fecha_vencimiento = ?,
                    descripcion = ?,
                    itinerario = ?,
                    incluye = ?,
                    no_incluye = ?,
                    total = ?,
                    estado = ?,
                    observaciones = ?
                WHERE id = ?
            ");

            $tipos = "isssssisssssss" . "d" . "ssi";

            $stmt->bind_param(
                $tipos,
                $ciudad_id,
                $titulo,
                $cliente,
                $telefono,
                $correo,
                $modalidad,
                $cantidad_personas,
                $fecha_salida,
                $fecha_regreso,
                $fecha_cotizacion,
                $fecha_vencimiento,
                $descripcion,
                $itinerario,
                $incluye,
                $no_incluye,
                $total,
                $estado,
                $observaciones,
                $id
            );

            $stmt->execute();
            $stmt->close();

            $stmt = $conexion->prepare("
                DELETE FROM detalle_cotizaciones
                WHERE cotizacion_id = ?
            ");

            $stmt->bind_param("i", $id);
            $stmt->execute();
            $stmt->close();

            $stmt = $conexion->prepare("
                INSERT INTO detalle_cotizaciones (
                    cotizacion_id,
                    concepto,
                    descripcion,
                    cantidad,
                    valor_unitario,
                    subtotal
                ) VALUES (?, ?, ?, ?, ?, ?)
            ");

            foreach ($nuevos_detalles as $detalle) {

                $concepto = $detalle["concepto"];
                $detalle_descripcion = $detalle["descripcion"];
                $cantidad = $detalle["cantidad"];
                $valor_unitario = $detalle["valor_unitario"];
                $subtotal = $detalle["subtotal"];

                $stmt->bind_param(
                    "issidd",
                    $id,
                    $concepto,
                    $detalle_descripcion,
                    $cantidad,
                    $valor_unitario,
                    $subtotal
                );

                $stmt->execute();
            }

            $stmt->close();

            $conexion->commit();

            header("Location: ver.php?id=" . $id . "&actualizada=1");
            exit;

        } catch (Throwable $e) {

            $conexion->rollback();

            $error = "No se pudieron guardar los cambios. Verifica la información e inténtalo nuevamente.";
        }
    }

    $cotizacion = array_merge($cotizacion, [
        "ciudad_id" => $ciudad_id,
        "titulo" => $titulo,
        "cliente" => $cliente,
        "telefono_cliente" => $telefono,
        "correo_cliente" => $correo,
        "modalidad" => $modalidad,
        "cantidad_personas" => $cantidad_personas,
        "fecha_salida" => $fecha_salida,
        "fecha_regreso" => $fecha_regreso,
        "fecha_cotizacion" => $fecha_cotizacion,
        "fecha_vencimiento" => $fecha_vencimiento,
        "descripcion" => $descripcion,
        "itinerario" => $itinerario,
        "incluye" => $incluye,
        "no_incluye" => $no_incluye,
        "observaciones" => $observaciones,
        "estado" => $estado
    ]);

    $detalles = $nuevos_detalles;
}

?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Editar cotización</title>
    <link rel="stylesheet" href="../../assets/css/estilos.css">

    <style>
        .contenido-editar {
            max-width: 1150px;
            margin: auto;
            padding: 25px;
        }

        .tarjeta-editar {
            background: white;
            padding: 25px;
            border-radius: 14px;
            box-shadow: 0 3px 15px rgba(0,0,0,.06);
        }

        .rejilla {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 16px;
        }

        .campo {
            display: flex;
            flex-direction: column;
            gap: 7px;
        }

        .campo.completo {
            grid-column: 1 / -1;
        }

        .campo label {
            font-weight: 600;
        }

        .campo input,
        .campo select,
        .campo textarea {
            width: 100%;
            padding: 11px;
            border: 1px solid #d1d5db;
            border-radius: 8px;
            box-sizing: border-box;
            font: inherit;
        }

        .campo textarea {
            min-height: 90px;
        }

        .seccion {
            margin-bottom: 28px;
        }

        .seccion h3 {
            border-bottom: 1px solid #e5e7eb;
            padding-bottom: 10px;
        }

        .tabla-contenedor {
            overflow-x: auto;
        }

        .tabla-detalles {
            width: 100%;
            min-width: 650px;
            border-collapse: collapse;
        }

        .tabla-detalles th,
        .tabla-detalles td {
            padding: 10px;
            border-bottom: 1px solid #e5e7eb;
            text-align: left;
        }

        .tabla-detalles input {
            width: 100%;
            padding: 9px;
            border: 1px solid #d1d5db;
            border-radius: 7px;
            box-sizing: border-box;
        }

        .boton {
            display: inline-block;
            border: none;
            padding: 11px 16px;
            border-radius: 8px;
            cursor: pointer;
            text-decoration: none;
            font-weight: 600;
        }

        .guardar {
            background: #2563eb;
            color: white;
        }

        .cancelar {
            background: #e5e7eb;
            color: #374151;
        }

        .eliminar-fila {
            background: #fee2e2;
            color: #991b1b;
        }

        .total {
            text-align: right;
            font-size: 23px;
            font-weight: bold;
            margin-top: 20px;
        }

        .error {
            padding: 13px;
            border-radius: 8px;
            background: #fee2e2;
            color: #991b1b;
            margin-bottom: 18px;
        }

        @media(max-width: 700px) {
            .rejilla {
                grid-template-columns: 1fr;
            }

            .campo.completo {
                grid-column: auto;
            }

            .contenido-editar {
                padding: 14px;
            }
        }
    </style>
</head>

<body>

<?php require_once __DIR__ . "/../../includes/sidebar.php"; ?>

<main class="contenido-editar">

    <h1>Editar cotización</h1>
    <p>Modifica la información y los conceptos de esta propuesta.</p>

    <?php if ($error !== ""): ?>
        <div class="error"><?= escapar($error) ?></div>
    <?php endif; ?>

    <form method="POST" class="tarjeta-editar">

        <section class="seccion">

            <h3>Información general</h3>

            <div class="rejilla">

                <div class="campo">
                    <label>Ciudad *</label>

                    <select name="ciudad_id" required>
                        <option value="">Seleccionar ciudad</option>

                        <?php foreach ($ciudades as $ciudad): ?>
                            <option
                                value="<?= (int)$ciudad["id"] ?>"
                                <?= (int)$cotizacion["ciudad_id"] === (int)$ciudad["id"] ? "selected" : "" ?>
                            >
                                <?= escapar($ciudad["nombre"]) ?>
                                <?= $ciudad["departamento"] ? " - " . escapar($ciudad["departamento"]) : "" ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="campo">
                    <label>Nombre de la cotización *</label>
                    <input type="text" name="titulo" required maxlength="180"
                        value="<?= escapar($cotizacion["titulo"]) ?>">
                </div>

                <div class="campo">
                    <label>Cliente</label>
                    <input type="text" name="cliente"
                        value="<?= escapar($cotizacion["cliente"]) ?>">
                </div>

                <div class="campo">
                    <label>Teléfono</label>
                    <input type="text" name="telefono_cliente"
                        value="<?= escapar($cotizacion["telefono_cliente"]) ?>">
                </div>

                <div class="campo">
                    <label>Correo</label>
                    <input type="email" name="correo_cliente"
                        value="<?= escapar($cotizacion["correo_cliente"]) ?>">
                </div>

                <div class="campo">
                    <label>Modalidad</label>
                    <input type="text" name="modalidad"
                        value="<?= escapar($cotizacion["modalidad"]) ?>">
                </div>

                <div class="campo">
                    <label>Cantidad de personas *</label>
                    <input type="number" name="cantidad_personas" min="1" required
                        value="<?= (int)$cotizacion["cantidad_personas"] ?>">
                </div>

                <div class="campo">
                    <label>Estado *</label>
                    <select name="estado" required>
                        <?php foreach ($estados as $estado): ?>
                            <option value="<?= escapar($estado) ?>"
                                <?= $cotizacion["estado"] === $estado ? "selected" : "" ?>>
                                <?= ucfirst(escapar($estado)) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="campo">
                    <label>Fecha de cotización *</label>
                    <input type="date" name="fecha_cotizacion" required
                        value="<?= escapar($cotizacion["fecha_cotizacion"]) ?>">
                </div>

                <div class="campo">
                    <label>Fecha de salida</label>
                    <input type="date" name="fecha_salida"
                        value="<?= escapar($cotizacion["fecha_salida"] ?? "") ?>">
                </div>

                <div class="campo">
                    <label>Fecha de regreso</label>
                    <input type="date" name="fecha_regreso"
                        value="<?= escapar($cotizacion["fecha_regreso"] ?? "") ?>">
                </div>

                <div class="campo">
                    <label>Válida hasta</label>
                    <input type="date" name="fecha_vencimiento"
                        value="<?= escapar($cotizacion["fecha_vencimiento"] ?? "") ?>">
                </div>

            </div>

        </section>

        <section class="seccion">

            <h3>Conceptos y precios</h3>

            <div class="tabla-contenedor">

                <table class="tabla-detalles">

                    <thead>
                        <tr>
                            <th>Concepto</th>
                            <th>Descripción</th>
                            <th>Cantidad</th>
                            <th>Valor unitario</th>
                            <th>Subtotal</th>
                            <th></th>
                        </tr>
                    </thead>

                    <tbody id="filas-detalles">

                        <?php foreach ($detalles as $detalle): ?>

                            <tr>
                                <td>
                                    <input type="text" name="concepto[]" required
                                        value="<?= escapar($detalle["concepto"]) ?>">
                                </td>

                                <td>
                                    <input type="text" name="descripcion_detalle[]"
                                        value="<?= escapar($detalle["descripcion"]) ?>">
                                </td>

                                <td>
                                    <input type="number" name="cantidad[]" min="1" required
                                        value="<?= (int)$detalle["cantidad"] ?>"
                                        oninput="calcularTotal()">
                                </td>

                                <td>
                                    <input type="number" name="valor_unitario[]" min="0"
                                        step="0.01" required
                                        value="<?= escapar($detalle["valor_unitario"]) ?>"
                                        oninput="calcularTotal()">
                                </td>

                                <td class="subtotal-fila">
                                    $<?= number_format((float)$detalle["subtotal"], 0, ",", ".") ?>
                                </td>

                                <td>
                                    <button type="button" class="boton eliminar-fila"
                                        onclick="eliminarFila(this)">X</button>
                                </td>
                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            </div>

            <br>

            <button type="button" class="boton cancelar" onclick="agregarFila()">
                + Agregar concepto
            </button>

            <div class="total">
                Total: <span id="total-cotizacion">$0</span>
            </div>

        </section>

        <section class="seccion">

            <h3>Descripción de la propuesta</h3>

            <div class="rejilla">

                <div class="campo completo">
                    <label>Descripción general</label>
                    <textarea name="descripcion"><?= escapar($cotizacion["descripcion"]) ?></textarea>
                </div>

                <div class="campo completo">
                    <label>Itinerario</label>
                    <textarea name="itinerario"><?= escapar($cotizacion["itinerario"]) ?></textarea>
                </div>

                <div class="campo">
                    <label>Incluye</label>
                    <textarea name="incluye"><?= escapar($cotizacion["incluye"]) ?></textarea>
                </div>

                <div class="campo">
                    <label>No incluye</label>
                    <textarea name="no_incluye"><?= escapar($cotizacion["no_incluye"]) ?></textarea>
                </div>

                <div class="campo completo">
                    <label>Observaciones</label>
                    <textarea name="observaciones"><?= escapar($cotizacion["observaciones"]) ?></textarea>
                </div>

            </div>

        </section>

        <button type="submit" class="boton guardar">
            Guardar cambios
        </button>

        <a href="ver.php?id=<?= (int)$id ?>" class="boton cancelar">
            Cancelar
        </a>

    </form>

</main>

<script>

function formatoPesos(valor) {
    return "$" + Math.round(valor).toLocaleString("es-CO");
}

function calcularTotal() {

    let total = 0;

    document.querySelectorAll("#filas-detalles tr").forEach(fila => {

        const cantidad = parseFloat(
            fila.querySelector('[name="cantidad[]"]').value
        ) || 0;

        const precio = parseFloat(
            fila.querySelector('[name="valor_unitario[]"]').value
        ) || 0;

        const subtotal = cantidad * precio;

        fila.querySelector(".subtotal-fila").textContent =
            formatoPesos(subtotal);

        total += subtotal;
    });

    document.getElementById("total-cotizacion").textContent =
        formatoPesos(total);
}

function agregarFila() {

    const fila = document.createElement("tr");

    fila.innerHTML = `
        <td><input type="text" name="concepto[]" required></td>
        <td><input type="text" name="descripcion_detalle[]"></td>
        <td><input type="number" name="cantidad[]" min="1" value="1"
            required oninput="calcularTotal()"></td>
        <td><input type="number" name="valor_unitario[]" min="0" step="0.01"
            value="0" required oninput="calcularTotal()"></td>
        <td class="subtotal-fila">$0</td>
        <td><button type="button" class="boton eliminar-fila"
            onclick="eliminarFila(this)">X</button></td>
    `;

    document.getElementById("filas-detalles").appendChild(fila);

    calcularTotal();
}

function eliminarFila(boton) {

    const filas = document.querySelectorAll("#filas-detalles tr");

    if (filas.length <= 1) {
        alert("Debe quedar por lo menos un concepto.");
        return;
    }

    boton.closest("tr").remove();

    calcularTotal();
}

calcularTotal();

</script>

</body>
</html>
