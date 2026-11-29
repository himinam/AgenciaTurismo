
<?php

require_once __DIR__ . "/../../includes/seguridad.php";
require_once __DIR__ . "/../../conexion.php";

verificar_sesion();

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

function escapar($valor) {
    return htmlspecialchars((string)($valor ?? ""), ENT_QUOTES, "UTF-8");
}

/* =========================================
   CANCELAR VIAJE
========================================= */

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["cancelar_viaje"])) {

    if (($_SESSION["rol"] ?? "") !== "administrador") {
        $_SESSION["mensaje_viaje"] = "No tienes permisos para cancelar viajes.";
        $_SESSION["tipo_mensaje"] = "error";
    } else {

        $id_cancelar = filter_input(INPUT_POST, "id", FILTER_VALIDATE_INT);

        if (!$id_cancelar || $id_cancelar <= 0) {

            $_SESSION["mensaje_viaje"] = "El viaje seleccionado no es válido.";
            $_SESSION["tipo_mensaje"] = "error";

        } else {

            try {

                $stmt = $conexion->prepare("
                    UPDATE viajes
                    SET estado = 'cancelado'
                    WHERE id = ?
                    AND estado IN ('planeado', 'abierto', 'en_curso')
                ");

                $stmt->bind_param("i", $id_cancelar);
                $stmt->execute();

                if ($stmt->affected_rows > 0) {
                    $_SESSION["mensaje_viaje"] = "El viaje fue cancelado correctamente. Sus pasajeros y movimientos se conservaron.";
                    $_SESSION["tipo_mensaje"] = "success";
                } else {
                    $_SESSION["mensaje_viaje"] = "No se pudo cancelar. Verifica que el viaje exista y no esté finalizado o cancelado.";
                    $_SESSION["tipo_mensaje"] = "error";
                }

                $stmt->close();

            } catch (Throwable $e) {

                $_SESSION["mensaje_viaje"] = "No fue posible cancelar el viaje.";
                $_SESSION["tipo_mensaje"] = "error";
            }
        }
    }

    header("Location: listar.php");
    exit;
}

/* =========================================
   FILTROS
========================================= */

$busqueda = trim($_GET["buscar"] ?? "");
$estado = trim($_GET["estado"] ?? "");

$estados = [
    "planeado" => "Planeado",
    "abierto" => "Inscripciones abiertas",
    "en_curso" => "En curso",
    "finalizado" => "Finalizado",
    "cancelado" => "Cancelado"
];

if (!array_key_exists($estado, $estados)) {
    $estado = "";
}

/* =========================================
   CONSULTAR VIAJES Y REGISTROS
========================================= */

$sql = "
    SELECT
        v.*,
        COALESCE(p.total_adultos, 0) AS total_adultos,
        COALESCE(p.total_ninos, 0) AS total_ninos,
        COALESCE(p.total_puestos, 0) AS total_puestos,
        COALESCE(g.total_gastos, 0) AS total_gastos

    FROM viajes v

    LEFT JOIN (
        SELECT
            viaje_id,
            COUNT(*) AS total_adultos,
            COALESCE(SUM(cantidad_ninos), 0) AS total_ninos,
            COUNT(*) + COALESCE(SUM(cantidad_ninos), 0) AS total_puestos
        FROM pasajeros
        WHERE estado = 'inscrito'
        GROUP BY viaje_id
    ) p ON p.viaje_id = v.id

    LEFT JOIN (
        SELECT
            viaje_id,
            COUNT(*) AS total_gastos
        FROM gastos_viaje
        GROUP BY viaje_id
    ) g ON g.viaje_id = v.id

    WHERE 1 = 1
";

$tipos = "";
$parametros = [];

if ($busqueda !== "") {
    $sql .= " AND v.destino LIKE ?";
    $tipos .= "s";
    $parametros[] = "%" . $busqueda . "%";
}

if ($estado !== "") {
    $sql .= " AND v.estado = ?";
    $tipos .= "s";
    $parametros[] = $estado;
}

$sql .= " ORDER BY v.fecha_salida DESC, v.id DESC";

$stmt = $conexion->prepare($sql);

if ($tipos !== "") {
    $stmt->bind_param($tipos, ...$parametros);
}

$stmt->execute();
$resultado = $stmt->get_result();
$viajes = $resultado->fetch_all(MYSQLI_ASSOC);
$stmt->close();

/* =========================================
   MENSAJES
========================================= */

$mensaje = $_SESSION["mensaje_viaje"] ?? "";
$tipo_mensaje = $_SESSION["tipo_mensaje"] ?? "success";

unset($_SESSION["mensaje_viaje"], $_SESSION["tipo_mensaje"]);

if (!in_array($tipo_mensaje, ["success", "error"], true)) {
    $tipo_mensaje = "success";
}

/* =========================================
   MESES
========================================= */

$meses = [
    1 => "ENERO",
    2 => "FEBRERO",
    3 => "MARZO",
    4 => "ABRIL",
    5 => "MAYO",
    6 => "JUNIO",
    7 => "JULIO",
    8 => "AGOSTO",
    9 => "SEPTIEMBRE",
    10 => "OCTUBRE",
    11 => "NOVIEMBRE",
    12 => "DICIEMBRE"
];

?>

<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Gestión de viajes | Agencia Turismo</title>

    <link rel="stylesheet" href="../../assets/css/estilos.css">

    <style>
        .pagina-cabecera {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            margin-bottom: 25px;
        }

        .pagina-cabecera h1 {
            font-size: 25px;
            margin-bottom: 7px;
        }

        .pagina-cabecera p {
            color: #64748b;
            font-size: 13px;
        }

        .btn-principal {
            background: #172554;
            color: white;
            padding: 12px 18px;
            border-radius: 7px;
            text-decoration: none;
            font-size: 13px;
            font-weight: 600;
            white-space: nowrap;
        }

        .btn-principal:hover {
            background: #1e40af;
        }

        .filtros-viajes {
            display: flex;
            gap: 10px;
            margin-bottom: 20px;
            flex-wrap: wrap;
        }

        .filtros-viajes input,
        .filtros-viajes select {
            padding: 12px;
            border: 1px solid #cbd5e1;
            border-radius: 7px;
            background: white;
            box-sizing: border-box;
        }

        .filtros-viajes input {
            flex: 1;
            min-width: 180px;
        }

        .btn-buscar-viajes,
        .btn-limpiar-viajes {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 12px 18px;
            border: none;
            border-radius: 7px;
            font-size: 12px;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
            white-space: nowrap;
        }

        .btn-buscar-viajes {
            background: #2563eb;
            color: white;
        }

        .btn-limpiar-viajes {
            background: #e2e8f0;
            color: #334155;
        }

        .acciones-viaje {
            display: flex;
            gap: 7px;
            align-items: center;
            flex-wrap: wrap;
            min-width: 360px;
        }

        .acciones-viaje form {
            margin: 0;
        }

        .btn-accion-viaje {
            display: inline-block;
            padding: 8px 10px;
            border: none;
            border-radius: 5px;
            text-decoration: none;
            font-size: 11px;
            font-weight: 600;
            cursor: pointer;
            white-space: nowrap;
        }

        .btn-control-viaje {
            background: #172554;
            color: white;
        }

        .btn-control-viaje:hover {
            background: #1e40af;
        }

        .btn-editar-viaje {
            background: #dbeafe;
            color: #1d4ed8;
        }

        .btn-eliminar-viaje {
            background: #fee2e2;
            color: #b91c1c;
        }

        .btn-finanzas-viaje {
            background: #dcfce7;
            color: #166534;
        }

        .btn-ingresos-viaje {
            background: #dbeafe;
            color: #1d4ed8;
        }

        .btn-gastos-viaje {
            background: #fee2e2;
            color: #b91c1c;
        }

        .btn-movimientos-viaje {
            background: #ede9fe;
            color: #6d28d9;
        }

        .btn-cancelar-viaje {
            background: #fff7ed;
            color: #c2410c;
        }

        .aviso-no-eliminar {
            display: inline-block;
            color: #64748b;
            font-size: 10px;
            max-width: 130px;
        }

        .mensaje-viaje {
            padding: 13px;
            border-radius: 7px;
            margin-bottom: 18px;
            font-size: 13px;
        }

        .mensaje-viaje.success {
            background: #dcfce7;
            color: #166534;
        }

        .mensaje-viaje.error {
            background: #fee2e2;
            color: #991b1b;
        }

        .sin-datos-viajes {
            text-align: center;
            padding: 45px 15px;
            color: #64748b;
        }

        .estado-cancelado {
            background: #fee2e2;
            color: #b91c1c;
        }

        .estado-finalizado {
            background: #f1f5f9;
            color: #475569;
        }

        .estado-curso {
            background: #ffedd5;
            color: #c2410c;
        }

        .mes-separador td {
            background: #eaf0f8;
            color: #172554;
            font-weight: 700;
            padding: 13px 15px;
            font-size: 13px;
            letter-spacing: 0.5px;
        }

        .dato-cupo {
            font-size: 12px;
            line-height: 1.7;
            white-space: nowrap;
        }

        .cupo-disponible {
            color: #15803d;
            font-weight: 700;
        }

        .cupo-lleno {
            color: #b45309;
            font-weight: 700;
        }

        .cupo-excedido {
            color: #b91c1c;
            font-weight: 700;
        }

        .cupo-sin-capacidad {
            color: #64748b;
            font-size: 11px;
        }

        @media (max-width: 700px) {
            .pagina-cabecera {
                align-items: flex-start;
                flex-direction: column;
            }

            .filtros-viajes {
                flex-direction: column;
            }

            .filtros-viajes input,
            .filtros-viajes select,
            .btn-buscar-viajes,
            .btn-limpiar-viajes {
                width: 100%;
            }

            .acciones-viaje {
                align-items: flex-start;
                min-width: 300px;
            }
        }
    </style>
</head>

<body>

<div class="contenedor">

    <?php require_once __DIR__ . "/../../includes/sidebar.php"; ?>

    <main class="contenido">

        <header class="topbar">

            <h3>Gestión de viajes</h3>

            <div class="usuario-info">

                <div class="avatar">
                    <?= escapar(strtoupper(substr($_SESSION["nombre"] ?? "U", 0, 1))) ?>
                </div>

                <div>
                    <strong><?= escapar($_SESSION["nombre"] ?? "") ?></strong>
                    <small><?= escapar(ucfirst($_SESSION["rol"] ?? "")) ?></small>
                </div>

            </div>

        </header>

        <div class="pagina-cabecera">

            <div>
                <h1>Viajes</h1>
                <p>Administra los destinos y viajes de tu agencia.</p>
            </div>

            <a href="registrar.php" class="btn-principal">
                + Registrar viaje
            </a>

        </div>

        <?php if ($mensaje !== ""): ?>
            <div class="mensaje-viaje <?= escapar($tipo_mensaje) ?>">
                <?= escapar($mensaje) ?>
            </div>
        <?php endif; ?>

        <section class="seccion">

            <form method="GET" class="filtros-viajes">

                <input
                    type="text"
                    name="buscar"
                    placeholder="Buscar por destino..."
                    value="<?= escapar($busqueda) ?>"
                >

                <select name="estado">
                    <option value="">Todos los estados</option>

                    <?php foreach ($estados as $valor => $nombre): ?>
                        <option
                            value="<?= escapar($valor) ?>"
                            <?= $estado === $valor ? "selected" : "" ?>
                        >
                            <?= escapar($nombre) ?>
                        </option>
                    <?php endforeach; ?>

                </select>

                <button type="submit" class="btn-buscar-viajes">
                    Buscar
                </button>

                <a href="listar.php" class="btn-limpiar-viajes">
                    Limpiar
                </a>

            </form>

            <div class="seccion-cabecera">
                <h3>Listado de viajes</h3>
                <span><?= count($viajes) ?> registros</span>
            </div>

            <div class="tabla-contenedor">

                <table>

                    <thead>
                        <tr>
                            <th>DESTINO</th>
                            <th>FECHA SALIDA</th>
                            <th>FECHA REGRESO</th>
                            <th>MODALIDAD</th>
                            <th>ADULTOS</th>
                            <th>NIÑOS</th>
                            <th>OCUPACIÓN DEL BUS</th>
                            <th>CUPOS DISPONIBLES</th>
                            <th>ESTADO</th>
                            <th>ACCIONES</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if (!empty($viajes)): ?>

                        <?php
                        $ultimo_mes = "";

                        foreach ($viajes as $viaje):

                            $estado_actual = $viaje["estado"] ?? "";

                            $clases_estado = [
                                "abierto" => "estado-abierto",
                                "planeado" => "estado-planeado",
                                "en_curso" => "estado-curso",
                                "finalizado" => "estado-finalizado",
                                "cancelado" => "estado-cancelado"
                            ];

                            $clase_estado = $clases_estado[$estado_actual] ?? "";
                            $nombre_estado = $estados[$estado_actual] ?? $estado_actual;

                            $adultos = (int)$viaje["total_adultos"];
                            $ninos = (int)$viaje["total_ninos"];
                            $ocupados = (int)$viaje["total_puestos"];
                            $total_gastos = (int)$viaje["total_gastos"];

                            $capacidad = $viaje["capacidad_bus"] !== null
                                ? (int)$viaje["capacidad_bus"]
                                : null;

                            $mes_actual = "";

                            if (!empty($viaje["fecha_salida"])) {
                                $fecha_objeto = new DateTime($viaje["fecha_salida"]);
                                $numero_mes = (int)$fecha_objeto->format("n");
                                $anio = $fecha_objeto->format("Y");
                                $mes_actual = $meses[$numero_mes] . " " . $anio;
                            }

                            // Solo permitir mostrar eliminar si no hay pasajeros inscritos ni gastos.
                            $puede_eliminar = ($adultos === 0 && $total_gastos === 0);

                            ?>

                            <?php if ($mes_actual !== $ultimo_mes): ?>
                                <tr class="mes-separador">
                                    <td colspan="10">
                                        <?= escapar($mes_actual) ?>
                                    </td>
                                </tr>
                                <?php $ultimo_mes = $mes_actual; ?>
                            <?php endif; ?>

                            <tr>

                                <td>
                                    <strong><?= escapar($viaje["destino"]) ?></strong>
                                </td>

                                <td>
                                    <?= !empty($viaje["fecha_salida"])
                                        ? date("d/m/Y", strtotime($viaje["fecha_salida"]))
                                        : "—" ?>
                                </td>

                                <td>
                                    <?= !empty($viaje["fecha_regreso"])
                                        ? date("d/m/Y", strtotime($viaje["fecha_regreso"]))
                                        : "No registrada" ?>
                                </td>

                                <td>
                                    <?= escapar($viaje["modalidad"] ?? "No especificada") ?>
                                </td>

                                <td><?= $adultos ?></td>

                                <td><?= $ninos ?></td>

                                <td>
                                    <div class="dato-cupo">

                                        <?php if ($capacidad !== null && $capacidad > 0): ?>
                                            <strong><?= $ocupados ?> / <?= $capacidad ?></strong>
                                            <div><?= $ocupados ?> puestos ocupados</div>
                                        <?php else: ?>
                                            <span class="cupo-sin-capacidad">
                                                Sin capacidad registrada
                                            </span>
                                            <div><?= $ocupados ?> puestos ocupados</div>
                                        <?php endif; ?>

                                    </div>
                                </td>

                                <td>

                                    <?php if ($capacidad !== null && $capacidad > 0): ?>

                                        <?php $disponibles = $capacidad - $ocupados; ?>

                                        <?php if ($disponibles > 0): ?>
                                            <span class="cupo-disponible">
                                                <?= $disponibles ?> disponibles
                                            </span>
                                        <?php elseif ($disponibles === 0): ?>
                                            <span class="cupo-lleno">Bus completo</span>
                                        <?php else: ?>
                                            <span class="cupo-excedido">
                                                Exceso de <?= abs($disponibles) ?>
                                            </span>
                                        <?php endif; ?>

                                    <?php else: ?>
                                        <span class="cupo-sin-capacidad">
                                            No calculado
                                        </span>
                                    <?php endif; ?>

                                </td>

                                <td>
                                    <span class="estado <?= escapar($clase_estado) ?>">
                                        <?= escapar($nombre_estado) ?>
                                    </span>
                                </td>

                                <td>

                                    <div class="acciones-viaje">

                                        <a
                                            href="control.php?id=<?= (int)$viaje["id"] ?>"
                                            class="btn-accion-viaje btn-control-viaje"
                                        >
                                            Control
                                        </a>

                                        <a
                                            href="finanzas.php?viaje_id=<?= (int)$viaje["id"] ?>"
                                            class="btn-accion-viaje btn-finanzas-viaje"
                                        >
                                            Finanzas
                                        </a>

                                        <a
                                            href="ingresos.php?viaje_id=<?= (int)$viaje["id"] ?>"
                                            class="btn-accion-viaje btn-ingresos-viaje"
                                        >
                                            Ingresos
                                        </a>

                                        <a
                                            href="gastos.php?viaje_id=<?= (int)$viaje["id"] ?>"
                                            class="btn-accion-viaje btn-gastos-viaje"
                                        >
                                            Gastos
                                        </a>

                                        <a
                                            href="movimientos.php?viaje_id=<?= (int)$viaje["id"] ?>"
                                            class="btn-accion-viaje btn-movimientos-viaje"
                                        >
                                            Movimientos
                                        </a>

                                        <a
                                            href="editar.php?id=<?= (int)$viaje["id"] ?>"
                                            class="btn-accion-viaje btn-editar-viaje"
                                        >
                                            Editar
                                        </a>

                                        <?php if (($_SESSION["rol"] ?? "") === "administrador"): ?>

                                            <?php if (
                                                !in_array($estado_actual, ["cancelado", "finalizado"], true)
                                            ): ?>

                                                <form
                                                    method="POST"
                                                    action="listar.php"
                                                    onsubmit="return confirm('¿Deseas cancelar este viaje? Se conservarán sus pasajeros, gastos y pagos.');"
                                                >

                                                    <input
                                                        type="hidden"
                                                        name="id"
                                                        value="<?= (int)$viaje["id"] ?>"
                                                    >

                                                    <button
                                                        type="submit"
                                                        name="cancelar_viaje"
                                                        value="1"
                                                        class="btn-accion-viaje btn-cancelar-viaje"
                                                    >
                                                        Cancelar
                                                    </button>

                                                </form>

                                            <?php endif; ?>

                                            <?php if ($puede_eliminar): ?>

                                                <form
                                                    method="POST"
                                                    action="eliminar.php"
                                                    onsubmit="return confirm('¿Estás seguro de eliminar definitivamente este viaje? Esta acción no se puede deshacer.');"
                                                >

                                                    <input
                                                        type="hidden"
                                                        name="id"
                                                        value="<?= (int)$viaje["id"] ?>"
                                                    >

                                                    <button
                                                        type="submit"
                                                        class="btn-accion-viaje btn-eliminar-viaje"
                                                    >
                                                        Eliminar
                                                    </button>

                                                </form>

                                            <?php else: ?>

                                                <span class="aviso-no-eliminar">
                                                    Tiene pasajeros o gastos. Puedes cancelarlo.
                                                </span>

                                            <?php endif; ?>

                                        <?php endif; ?>

                                    </div>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="10">

                                <div class="sin-datos-viajes">

                                    <div style="font-size:40px; margin-bottom:12px;">
                                        ✈
                                    </div>

                                    <strong>No hay viajes registrados</strong>

                                    <p style="margin-top:8px; font-size:12px;">
                                        No se encontraron viajes con esos criterios.
                                    </p>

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
$conexion->close();
?>
