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
        p.*,
        c.nombre AS ciudad,
        c.departamento
    FROM paquetes_turisticos p
    INNER JOIN ciudades c ON c.id = p.ciudad_id
    WHERE p.id = ?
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

$creado = ($_GET["creado"] ?? "") === "1";
$actualizado = ($_GET["actualizado"] ?? "") === "1";
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Detalle del paquete turístico</title>
    <link rel="stylesheet" href="../../assets/css/estilos.css">

    <style>
        .contenido {
            flex: 1;
            min-width: 0;
            padding: 25px;
            box-sizing: border-box;
        }

        .contenido-detalle {
            max-width: 1100px;
            margin: auto;
        }

        .encabezado-detalle {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            flex-wrap: wrap;
            margin-bottom: 22px;
        }

        .encabezado-detalle h1 {
            margin: 0 0 8px;
        }

        .encabezado-detalle p {
            color: #6b7280;
            margin: 0;
        }

        .acciones-detalle {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }

        .boton {
            display: inline-block;
            padding: 11px 17px;
            border-radius: 8px;
            text-decoration: none;
            font-weight: 600;
            font-size: 14px;
        }

        .boton-volver {
            background: #e5e7eb;
            color: #374151;
        }

        .boton-editar {
            background: #2563eb;
            color: white;
        }

        .mensaje-exito {
            background: #dcfce7;
            color: #166534;
            padding: 13px;
            border-radius: 8px;
            margin-bottom: 18px;
        }

        .tarjeta-detalle {
            background: white;
            padding: 23px;
            border-radius: 12px;
            box-shadow: 0 2px 12px rgba(0,0,0,.05);
            margin-bottom: 18px;
        }

        .tarjeta-detalle h2 {
            font-size: 17px;
            margin: 0 0 18px;
            padding-bottom: 12px;
            border-bottom: 1px solid #e5e7eb;
        }

        .datos-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 20px;
        }

        .dato {
            min-width: 0;
        }

        .dato span {
            display: block;
            color: #6b7280;
            font-size: 13px;
            margin-bottom: 7px;
        }

        .dato strong {
            font-size: 15px;
            color: #1f2937;
            overflow-wrap: anywhere;
        }

        .texto-detalle {
            line-height: 1.7;
            color: #374151;
            white-space: pre-line;
            overflow-wrap: anywhere;
        }

        .estado-paquete {
            display: inline-block;
            padding: 6px 11px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 700;
        }

        .estado-activo {
            background: #dcfce7;
            color: #166534;
        }

        .estado-inactivo {
            background: #fee2e2;
            color: #991b1b;
        }

        @media(max-width: 750px) {
            .contenido {
                padding: 16px;
            }

            .datos-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media(max-width: 480px) {
            .datos-grid {
                grid-template-columns: 1fr;
            }

            .tarjeta-detalle {
                padding: 18px;
            }
        }
    </style>
</head>

<body>
<div class="contenedor">

    <?php require_once __DIR__ . "/../../includes/sidebar.php"; ?>

    <main class="contenido">
        <div class="contenido-detalle">

            <div class="encabezado-detalle">
                <div>
                    <h1><?= escapar($paquete["nombre"]) ?></h1>
                    <p>Código: <?= escapar($paquete["codigo"]) ?></p>
                </div>

                <div class="acciones-detalle">
                    <a href="listar.php" class="boton boton-volver">Volver</a>
                    <a href="editar.php?id=<?= (int)$paquete["id"] ?>" class="boton boton-editar">
                        Editar paquete
                    </a>
                </div>
            </div>

            <?php if ($creado): ?>
                <div class="mensaje-exito">
                    El paquete turístico se registró correctamente.
                </div>
            <?php endif; ?>

            <?php if ($actualizado): ?>
                <div class="mensaje-exito">
                    Los datos del paquete se actualizaron correctamente.
                </div>
            <?php endif; ?>

            <section class="tarjeta-detalle">
                <h2>Información general</h2>

                <div class="datos-grid">
                    <div class="dato">
                        <span>Destino</span>
                        <strong><?= escapar($paquete["ciudad"]) ?></strong>
                    </div>

                    <div class="dato">
                        <span>Departamento</span>
                        <strong><?= escapar($paquete["departamento"] ?: "No especificado") ?></strong>
                    </div>

                    <div class="dato">
                        <span>Modalidad</span>
                        <strong><?= escapar($paquete["modalidad"] ?: "No definida") ?></strong>
                    </div>

                    <div class="dato">
                        <span>Duración</span>
                        <strong>
                            <?= (int)$paquete["duracion_dias"] ?> días /
                            <?= (int)$paquete["duracion_noches"] ?> noches
                        </strong>
                    </div>

                    <div class="dato">
                        <span>Estado</span>
                        <strong>
                            <span class="estado-paquete estado-<?= escapar($paquete["estado"]) ?>">
                                <?= ucfirst(escapar($paquete["estado"])) ?>
                            </span>
                        </strong>
                    </div>

                    <div class="dato">
                        <span>Fecha de registro</span>
                        <strong><?= date("d/m/Y", strtotime($paquete["fecha_creacion"])) ?></strong>
                    </div>
                </div>
            </section>

            <section class="tarjeta-detalle">
                <h2>Precios y capacidad</h2>

                <div class="datos-grid">
                    <div class="dato">
                        <span>Precio por persona</span>
                        <strong><?= pesos($paquete["precio_persona"]) ?></strong>
                    </div>

                    <div class="dato">
                        <span>Precio por grupo</span>
                        <strong>
                            <?= (float)$paquete["precio_grupo"] > 0
                                ? pesos($paquete["precio_grupo"])
                                : "No definido" ?>
                        </strong>
                    </div>

                    <div class="dato">
                        <span>Personas mínimas</span>
                        <strong><?= (int)$paquete["cantidad_minima"] ?></strong>
                    </div>

                    <div class="dato">
                        <span>Personas máximas</span>
                        <strong>
                            <?= $paquete["cantidad_maxima"] !== null
                                ? (int)$paquete["cantidad_maxima"]
                                : "Sin límite" ?>
                        </strong>
                    </div>
                </div>
            </section>

            <section class="tarjeta-detalle">
                <h2>Descripción</h2>
                <div class="texto-detalle">
                    <?= escapar($paquete["descripcion"] ?: "No se ha registrado una descripción.") ?>
                </div>
            </section>

            <section class="tarjeta-detalle">
                <h2>Itinerario</h2>
                <div class="texto-detalle">
                    <?= escapar($paquete["itinerario"] ?: "No se ha registrado un itinerario.") ?>
                </div>
            </section>

            <section class="tarjeta-detalle">
                <h2>Servicios incluidos</h2>
                <div class="texto-detalle">
                    <?= escapar($paquete["incluye"] ?: "No se han registrado servicios incluidos.") ?>
                </div>
            </section>

            <section class="tarjeta-detalle">
                <h2>Servicios no incluidos</h2>
                <div class="texto-detalle">
                    <?= escapar($paquete["no_incluye"] ?: "No se han registrado servicios no incluidos.") ?>
                </div>
            </section>

        </div>
    </main>
</div>
</body>
</html>