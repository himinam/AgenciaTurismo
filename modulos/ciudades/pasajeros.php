
<?php

require_once __DIR__ . "/../../includes/seguridad.php";
require_once __DIR__ . "/../../conexion.php";

verificar_sesion();

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

/* VALIDAR CIUDAD */

$ciudad_id = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT);

if (!$ciudad_id || $ciudad_id <= 0) {
    die("Ciudad no válida.");
}

$stmt = $conexion->prepare("
    SELECT id, nombre
    FROM ciudades
    WHERE id = ?
    LIMIT 1
");

$stmt->bind_param("i", $ciudad_id);
$stmt->execute();
$ciudad = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$ciudad) {
    die("La ciudad no existe.");
}

/* RESUMEN FINANCIERO */

$sql_resumen = "
    SELECT
        COUNT(p.id) AS cantidad_pasajeros,
        COALESCE(SUM(p.precio_venta), 0) AS total_ventas,
        COALESCE(SUM(pp.total_pagado), 0) AS total_recibido
    FROM pasajeros p
    INNER JOIN viajes v ON v.id = p.viaje_id
    LEFT JOIN (
        SELECT pasajero_id, SUM(valor) AS total_pagado
        FROM pagos_pasajeros
        GROUP BY pasajero_id
    ) pp ON pp.pasajero_id = p.id
    WHERE v.ciudad_id = ?
      AND p.estado = 'inscrito'
";

$stmt = $conexion->prepare($sql_resumen);
$stmt->bind_param("i", $ciudad_id);
$stmt->execute();

$resumen = $stmt->get_result()->fetch_assoc();
$stmt->close();

$cantidad_pasajeros = (int)$resumen["cantidad_pasajeros"];
$total_ventas = (float)$resumen["total_ventas"];
$total_recibido = (float)$resumen["total_recibido"];
$total_pendiente = max(0, $total_ventas - $total_recibido);

/* FILTROS */

$buscar = trim($_GET["buscar"] ?? "");
$estado_pago = $_GET["estado_pago"] ?? "";

if (!in_array($estado_pago, ["", "pagado", "pendiente"], true)) {
    $estado_pago = "";
}

/* CONSULTAR PASAJEROS */

$sql = "
    SELECT
        p.id,
        p.nombre,
        p.cedula,
        p.telefono,
        p.precio_venta,
        v.destino,
        v.fecha_salida,
        COALESCE(pp.total_pagado, 0) AS total_pagado
    FROM pasajeros p
    INNER JOIN viajes v ON v.id = p.viaje_id
    LEFT JOIN (
        SELECT pasajero_id, SUM(valor) AS total_pagado
        FROM pagos_pasajeros
        GROUP BY pasajero_id
    ) pp ON pp.pasajero_id = p.id
    WHERE v.ciudad_id = ?
      AND p.estado = 'inscrito'
";

$parametros = [$ciudad_id];
$tipos = "i";

if ($buscar !== "") {
    $sql .= "
        AND (
            p.nombre LIKE ?
            OR p.cedula LIKE ?
            OR p.telefono LIKE ?
            OR v.destino LIKE ?
        )
    ";

    $texto = "%" . $buscar . "%";

    $parametros = array_merge($parametros, [
        $texto,
        $texto,
        $texto,
        $texto
    ]);

    $tipos .= "ssss";
}

if ($estado_pago === "pagado") {
    $sql .= " AND COALESCE(pp.total_pagado, 0) >= p.precio_venta";
} elseif ($estado_pago === "pendiente") {
    $sql .= " AND COALESCE(pp.total_pagado, 0) < p.precio_venta";
}

$sql .= " ORDER BY v.fecha_salida DESC, p.nombre ASC";

$stmt_pasajeros = $conexion->prepare($sql);
$stmt_pasajeros->bind_param($tipos, ...$parametros);
$stmt_pasajeros->execute();

$pasajeros = $stmt_pasajeros->get_result();

/* FORMATO */

function monedaPasajero($valor) {
    return "$" . number_format((float)$valor, 0, ",", ".");
}

?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Pasajeros por ciudad | Agencia Turismo</title>

    <link rel="stylesheet" href="../../assets/css/estilos.css">

    <style>
        .contenido-pasajeros {
            min-width: 0;
            padding-bottom: 30px;
        }

        .cabecera-pasajeros {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
            margin: 25px 0;
        }

        .cabecera-pasajeros h1 {
            color: #172554;
            font-size: 24px;
            margin-bottom: 6px;
        }

        .cabecera-pasajeros p {
            color: #64748b;
            font-size: 13px;
        }

        .btn-volver,
        .btn-limpiar {
            display: inline-block;
            padding: 10px 14px;
            border-radius: 7px;
            background: #e2e8f0;
            color: #334155;
            text-decoration: none;
            font-size: 12px;
            font-weight: 600;
        }

        .resumen-pasajeros {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 14px;
            margin-bottom: 22px;
        }

        .tarjeta-pasajero {
            min-width: 0;
            padding: 18px;
            background: white;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
        }

        .tarjeta-pasajero span {
            display: block;
            margin-bottom: 10px;
            color: #64748b;
            font-size: 11px;
            font-weight: 600;
        }

        .tarjeta-pasajero strong {
            display: block;
            color: #172554;
            font-size: 21px;
            overflow-wrap: anywhere;
        }

        .color-azul strong { color: #1d4ed8; }
        .color-verde strong { color: #15803d; }
        .color-rojo strong { color: #b91c1c; }

        .bloque-pasajeros {
            min-width: 0;
            padding: 20px;
            background: white;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
        }

        .filtros-pasajeros {
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 10px;
            margin-bottom: 18px;
        }

        .filtros-pasajeros input,
        .filtros-pasajeros select {
            min-width: 180px;
            padding: 10px;
            border: 1px solid #cbd5e1;
            border-radius: 7px;
            font-size: 12px;
        }

        .btn-filtrar {
            padding: 10px 17px;
            border: none;
            border-radius: 7px;
            background: #172554;
            color: white;
            font-weight: 600;
            cursor: pointer;
        }

        .tabla-scroll {
            width: 100%;
            overflow-x: auto;
        }

        .tabla-scroll table {
            width: 100%;
            min-width: 950px;
            border-collapse: collapse;
        }

        .tabla-scroll th,
        .tabla-scroll td {
            padding: 12px 10px;
            text-align: left;
            border-bottom: 1px solid #e2e8f0;
            font-size: 12px;
        }

        .tabla-scroll th {
            background: #f8fafc;
            color: #64748b;
            font-size: 10px;
        }

        .pagado {
            color: #15803d;
            font-weight: 600;
        }

        .pendiente {
            color: #b91c1c;
            font-weight: 600;
        }

        .acciones-pasajero {
            display: flex;
            gap: 6px;
            flex-wrap: wrap;
        }

        .acciones-pasajero a {
            padding: 7px 9px;
            border-radius: 5px;
            background: #dbeafe;
            color: #1d4ed8;
            text-decoration: none;
            font-size: 10px;
            font-weight: 600;
        }

        .sin-registros {
            padding: 30px;
            text-align: center;
            color: #64748b;
        }

        @media(max-width: 1000px) {
            .resumen-pasajeros {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media(max-width: 650px) {
            .resumen-pasajeros {
                grid-template-columns: 1fr;
            }

            .cabecera-pasajeros {
                align-items: flex-start;
                flex-direction: column;
            }

            .filtros-pasajeros {
                align-items: stretch;
                flex-direction: column;
            }

            .filtros-pasajeros input,
            .filtros-pasajeros select {
                width: 100%;
                box-sizing: border-box;
            }
        }

        @media print {
            .sidebar,
            .topbar,
            .btn-volver,
            .filtros-pasajeros,
            .acciones-pasajero {
                display: none !important;
            }
        }
    </style>
</head>

<body>

<div class="contenedor">

    <?php require_once __DIR__ . "/../../includes/sidebar.php"; ?>

    <main class="contenido contenido-pasajeros">

        <header class="topbar">
            <h3>Pasajeros por ciudad</h3>

            <div class="usuario-info">
                <strong>
                    <?= htmlspecialchars($_SESSION["nombre"] ?? "Usuario") ?>
                </strong>
            </div>
        </header>

        <div class="cabecera-pasajeros">
            <div>
                <h1>
                    Pasajeros de <?= htmlspecialchars($ciudad["nombre"]) ?>
                </h1>

                <p>
                    Consulta los pagos y saldos pendientes de los viajes de esta ciudad.
                </p>
            </div>

            <a href="finanzas.php?id=<?= $ciudad_id ?>" class="btn-volver">
                ← Volver a finanzas
            </a>
        </div>

        <section class="resumen-pasajeros">

            <article class="tarjeta-pasajero color-azul">
                <span>PASAJEROS INSCRITOS</span>
                <strong><?= $cantidad_pasajeros ?></strong>
            </article>

            <article class="tarjeta-pasajero">
                <span>VENTAS TOTALES</span>
                <strong><?= monedaPasajero($total_ventas) ?></strong>
            </article>

            <article class="tarjeta-pasajero color-verde">
                <span>DINERO RECIBIDO</span>
                <strong><?= monedaPasajero($total_recibido) ?></strong>
            </article>

            <article class="tarjeta-pasajero color-rojo">
                <span>PENDIENTE POR COBRAR</span>
                <strong><?= monedaPasajero($total_pendiente) ?></strong>
            </article>

        </section>

        <section class="bloque-pasajeros">

            <form method="GET" class="filtros-pasajeros">

                <input type="hidden" name="id" value="<?= $ciudad_id ?>">

                <input
                    type="text"
                    name="buscar"
                    placeholder="Buscar pasajero, cédula, teléfono o viaje..."
                    value="<?= htmlspecialchars($buscar) ?>"
                >

                <select name="estado_pago">
                    <option value="">Todos los pagos</option>
                    <option value="pagado" <?= $estado_pago === "pagado" ? "selected" : "" ?>>
                        Pagados
                    </option>
                    <option value="pendiente" <?= $estado_pago === "pendiente" ? "selected" : "" ?>>
                        Pendientes
                    </option>
                </select>

                <button type="submit" class="btn-filtrar">
                    Buscar
                </button>

                <a href="pasajeros.php?id=<?= $ciudad_id ?>" class="btn-limpiar">
                    Limpiar
                </a>

            </form>

            <div class="tabla-scroll">

                <table>
                    <thead>
                        <tr>
                            <th>PASAJERO</th>
                            <th>CÉDULA</th>
                            <th>TELÉFONO</th>
                            <th>VIAJE</th>
                            <th>SALIDA</th>
                            <th>PRECIO VENTA</th>
                            <th>RECIBIDO</th>
                            <th>POR COBRAR</th>
                            <th>ACCIONES</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if ($pasajeros->num_rows > 0): ?>

                        <?php while ($pasajero = $pasajeros->fetch_assoc()): ?>

                            <?php
                                $precio = (float)$pasajero["precio_venta"];
                                $abonado = (float)$pasajero["total_pagado"];
                                $pendiente = max(0, $precio - $abonado);
                            ?>

                            <tr>
                                <td>
                                    <strong><?= htmlspecialchars($pasajero["nombre"]) ?></strong>
                                </td>

                                <td><?= htmlspecialchars($pasajero["cedula"] ?: "-") ?></td>

                                <td><?= htmlspecialchars($pasajero["telefono"] ?: "-") ?></td>

                                <td><?= htmlspecialchars($pasajero["destino"]) ?></td>

                                <td>
                                    <?= $pasajero["fecha_salida"] ? date("d/m/Y", strtotime($pasajero["fecha_salida"])) : "-" ?>
                                </td>

                                <td><?= monedaPasajero($precio) ?></td>

                                <td class="pagado"><?= monedaPasajero($abonado) ?></td>

                                <td class="<?= $pendiente > 0 ? 'pendiente' : 'pagado' ?>">
                                    <?= monedaPasajero($pendiente) ?>
                                </td>

                                <td>
                                    <div class="acciones-pasajero">
                                        <a href="../pagos/registrar_pasajero.php?pasajero_id=<?= (int)$pasajero["id"] ?>">
                                            Registrar abono
                                        </a>

                                        <a href="../pagos/historial_pasajero.php?pasajero_id=<?= (int)$pasajero["id"] ?>">
                                            Historial
                                        </a>
                                    </div>
                                </td>
                            </tr>

                        <?php endwhile; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="9">
                                <div class="sin-registros">
                                    No se encontraron pasajeros para esta ciudad con los filtros seleccionados.
                                </div>
                            </td>
                        </tr>

                    <?php endif; ?>

                    </tbody>
                </table>

            </div>

        </section>

    </main>

</div>

</body>
</html>

<?php
$stmt_pasajeros->close();
$conexion->close();
?>
