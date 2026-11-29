
<?php

require_once __DIR__ . "/../../includes/seguridad.php";
require_once __DIR__ . "/../../conexion.php";

verificar_sesion();

function escapar($valor) {
    return htmlspecialchars((string)$valor, ENT_QUOTES, "UTF-8");
}

function pesos($valor) {
    return "$" . number_format((float)$valor, 0, ",", ".");
}

$id = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT);

if (!$id || $id <= 0) {
    header("Location: listar.php");
    exit;
}

$stmt = $conexion->prepare("
    SELECT
        c.*,
        ci.nombre AS ciudad,
        ci.departamento
    FROM cotizaciones c
    INNER JOIN ciudades ci ON ci.id = c.ciudad_id
    WHERE c.id = ?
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

$stmt = $conexion->prepare("
    SELECT
        id,
        concepto,
        descripcion,
        cantidad,
        valor_unitario,
        subtotal
    FROM detalle_cotizaciones
    WHERE cotizacion_id = ?
    ORDER BY id ASC
");

$stmt->bind_param("i", $id);
$stmt->execute();

$resultado_detalles = $stmt->get_result();

$detalles = [];

while ($fila = $resultado_detalles->fetch_assoc()) {
    $detalles[] = $fila;
}

$stmt->close();

$estados = [
    "borrador" => "Borrador",
    "enviada" => "Enviada",
    "aprobada" => "Aprobada",
    "rechazada" => "Rechazada",
    "vencida" => "Vencida"
];

$estado_texto = $estados[$cotizacion["estado"]] ?? $cotizacion["estado"];

$mensaje_creada = isset($_GET["creada"]) && $_GET["creada"] == "1";

?>

<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Detalle de cotización</title>

    <link rel="stylesheet" href="../../assets/css/estilos.css">

    <style>
        .contenido-ver {
            max-width: 1150px;
            margin: auto;
            padding: 25px;
        }

        .encabezado-ver {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            flex-wrap: wrap;
            margin-bottom: 25px;
        }

        .encabezado-ver h1 {
            margin: 0 0 7px;
        }

        .acciones-ver {
            display: flex;
            gap: 9px;
            flex-wrap: wrap;
        }

        .btn-ver {
            display: inline-block;
            padding: 10px 15px;
            border-radius: 8px;
            text-decoration: none;
            font-weight: 600;
            border: none;
            cursor: pointer;
        }

        .btn-volver {
            background: #e5e7eb;
            color: #374151;
        }

        .btn-editar {
            background: #2563eb;
            color: white;
        }

        .tarjeta-ver {
            background: white;
            border-radius: 13px;
            padding: 22px;
            margin-bottom: 20px;
            box-shadow: 0 3px 14px rgba(0,0,0,.05);
        }

        .tarjeta-ver h3 {
            margin-top: 0;
            margin-bottom: 18px;
            padding-bottom: 10px;
            border-bottom: 1px solid #e5e7eb;
        }

        .rejilla-datos {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 20px;
        }

        .dato small {
            display: block;
            color: #6b7280;
            margin-bottom: 5px;
        }

        .dato strong {
            color: #111827;
            overflow-wrap: anywhere;
        }

        .estado-ver {
            display: inline-block;
            padding: 6px 11px;
            border-radius: 20px;
            background: #dbeafe;
            color: #1d4ed8;
            font-size: 13px;
            font-weight: 700;
        }

        .tabla-ver {
            width: 100%;
            border-collapse: collapse;
            min-width: 650px;
        }

        .tabla-ver th,
        .tabla-ver td {
            text-align: left;
            padding: 12px;
            border-bottom: 1px solid #e5e7eb;
        }

        .tabla-ver th {
            background: #f9fafb;
        }

        .tabla-responsive {
            overflow-x: auto;
        }

        .total-ver {
            text-align: right;
            font-size: 24px;
            font-weight: bold;
            margin-top: 20px;
        }

        .texto-largo {
            white-space: pre-line;
            line-height: 1.6;
            color: #374151;
        }

        .mensaje-exito {
            padding: 13px;
            border-radius: 8px;
            background: #dcfce7;
            color: #166534;
            margin-bottom: 20px;
        }

        .sin-datos {
            color: #9ca3af;
        }

        @media(max-width: 750px) {
            .rejilla-datos {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .contenido-ver {
                padding: 14px;
            }
        }

        @media(max-width: 480px) {
            .rejilla-datos {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>

<body>

<?php require_once __DIR__ . "/../../includes/sidebar.php"; ?>

<main class="contenido-ver">

    <div class="encabezado-ver">

        <div>
            <h1><?= escapar($cotizacion["titulo"]) ?></h1>

            <p>
                Cotización <?= escapar($cotizacion["codigo"]) ?>
            </p>
        </div>

        <div class="acciones-ver">

            <a href="listar.php" class="btn-ver btn-volver">
                ← Volver
            </a>

            <a href="editar.php?id=<?= (int)$id ?>" class="btn-ver btn-editar">
                ✏️ Editar cotización
            </a>

        </div>

    </div>

    <?php if ($mensaje_creada): ?>
        <div class="mensaje-exito">
            La cotización fue registrada correctamente.
        </div>
    <?php endif; ?>

    <section class="tarjeta-ver">

        <h3>Información general</h3>

        <div class="rejilla-datos">

            <div class="dato">
                <small>Código</small>
                <strong><?= escapar($cotizacion["codigo"]) ?></strong>
            </div>

            <div class="dato">
                <small>Ciudad</small>
                <strong>
                    <?= escapar($cotizacion["ciudad"]) ?>
                    <?= $cotizacion["departamento"] ? " - " . escapar($cotizacion["departamento"]) : "" ?>
                </strong>
            </div>

            <div class="dato">
                <small>Estado</small>
                <span class="estado-ver"><?= escapar($estado_texto) ?></span>
            </div>

            <div class="dato">
                <small>Modalidad</small>
                <strong><?= escapar($cotizacion["modalidad"] ?: "No especificada") ?></strong>
            </div>

            <div class="dato">
                <small>Cantidad de personas</small>
                <strong><?= (int)$cotizacion["cantidad_personas"] ?></strong>
            </div>

            <div class="dato">
                <small>Fecha de cotización</small>
                <strong><?= escapar($cotizacion["fecha_cotizacion"]) ?></strong>
            </div>

            <div class="dato">
                <small>Fecha de salida</small>
                <strong><?= escapar($cotizacion["fecha_salida"] ?: "No definida") ?></strong>
            </div>

            <div class="dato">
                <small>Fecha de regreso</small>
                <strong><?= escapar($cotizacion["fecha_regreso"] ?: "No definida") ?></strong>
            </div>

            <div class="dato">
                <small>Válida hasta</small>
                <strong><?= escapar($cotizacion["fecha_vencimiento"] ?: "Sin fecha límite") ?></strong>
            </div>

        </div>

    </section>

    <section class="tarjeta-ver">

        <h3>Información del cliente</h3>

        <div class="rejilla-datos">

            <div class="dato">
                <small>Nombre</small>
                <strong><?= escapar($cotizacion["cliente"] ?: "No registrado") ?></strong>
            </div>

            <div class="dato">
                <small>Teléfono</small>
                <strong><?= escapar($cotizacion["telefono_cliente"] ?: "No registrado") ?></strong>
            </div>

            <div class="dato">
                <small>Correo</small>
                <strong><?= escapar($cotizacion["correo_cliente"] ?: "No registrado") ?></strong>
            </div>

        </div>

    </section>

    <section class="tarjeta-ver">

        <h3>Conceptos y precios</h3>

        <div class="tabla-responsive">

            <table class="tabla-ver">

                <thead>
                    <tr>
                        <th>Concepto</th>
                        <th>Descripción</th>
                        <th>Cantidad</th>
                        <th>Valor unitario</th>
                        <th>Subtotal</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if (count($detalles) > 0): ?>

                        <?php foreach ($detalles as $detalle): ?>

                            <tr>
                                <td><?= escapar($detalle["concepto"]) ?></td>

                                <td><?= escapar($detalle["descripcion"] ?: "-") ?></td>

                                <td><?= (int)$detalle["cantidad"] ?></td>

                                <td><?= pesos($detalle["valor_unitario"]) ?></td>

                                <td><?= pesos($detalle["subtotal"]) ?></td>
                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="5" class="sin-datos">
                                No hay conceptos registrados.
                            </td>
                        </tr>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>

        <div class="total-ver">
            Total: <?= pesos($cotizacion["total"]) ?>
        </div>

    </section>

    <section class="tarjeta-ver">

        <h3>Descripción de la propuesta</h3>

        <div class="texto-largo">
            <?= escapar($cotizacion["descripcion"] ?: "No se registró una descripción.") ?>
        </div>

    </section>

    <section class="tarjeta-ver">

        <h3>Itinerario</h3>

        <div class="texto-largo">
            <?= escapar($cotizacion["itinerario"] ?: "No se registró un itinerario.") ?>
        </div>

    </section>

    <section class="tarjeta-ver">

        <h3>Servicios incluidos</h3>

        <div class="texto-largo">
            <?= escapar($cotizacion["incluye"] ?: "No especificados.") ?>
        </div>

    </section>

    <section class="tarjeta-ver">

        <h3>Servicios no incluidos</h3>

        <div class="texto-largo">
            <?= escapar($cotizacion["no_incluye"] ?: "No especificados.") ?>
        </div>

    </section>

    <section class="tarjeta-ver">

        <h3>Observaciones</h3>

        <div class="texto-largo">
            <?= escapar($cotizacion["observaciones"] ?: "Sin observaciones.") ?>
        </div>

    </section>

</main>

</body>
</html>
