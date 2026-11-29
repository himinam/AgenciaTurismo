
<?php

require_once __DIR__ . "/../../includes/seguridad.php";
require_once __DIR__ . "/../../conexion.php";

verificar_sesion();

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

/* =========================================
   FUNCIONES
========================================= */

function escapar($valor) {
    return htmlspecialchars((string)($valor ?? ""), ENT_QUOTES, "UTF-8");
}

function formato_pesos($valor) {
    return "$ " . number_format((float)$valor, 0, ",", ".");
}

function nombre_mes($fecha) {

    $meses = [
        1 => "Enero",
        2 => "Febrero",
        3 => "Marzo",
        4 => "Abril",
        5 => "Mayo",
        6 => "Junio",
        7 => "Julio",
        8 => "Agosto",
        9 => "Septiembre",
        10 => "Octubre",
        11 => "Noviembre",
        12 => "Diciembre"
    ];

    $marca = strtotime($fecha);

    if (!$marca) {
        return "Sin fecha";
    }

    return $meses[(int)date("n", $marca)] . " " . date("Y", $marca);
}

/* =========================================
   CIUDAD OBLIGATORIA
========================================= */

$ciudad_id = (int)($_GET["ciudad"] ?? 0);

if ($ciudad_id <= 0) {
    header("Location: ../proveedores/listar.php");
    exit;
}

/* =========================================
   VALIDAR QUE EXISTA LA CIUDAD
========================================= */

$stmt_ciudad = $conexion->prepare("
    SELECT id, nombre
    FROM ciudades
    WHERE id = ?
    LIMIT 1
");

$stmt_ciudad->bind_param("i", $ciudad_id);
$stmt_ciudad->execute();

$ciudad_actual = $stmt_ciudad->get_result()->fetch_assoc();

$stmt_ciudad->close();

if (!$ciudad_actual) {
    header("Location: ../proveedores/listar.php");
    exit;
}

$nombre_ciudad = $ciudad_actual["nombre"];

/* =========================================
   FILTROS
========================================= */

$busqueda = trim($_GET["buscar"] ?? "");
$estado = trim($_GET["estado"] ?? "");
$mes = trim($_GET["mes"] ?? "");

$estados_validos = [
    "borrador",
    "enviada",
    "aprobada",
    "rechazada",
    "vencida"
];

if ($mes !== "" && !preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $mes)) {
    $mes = "";
}

if (!in_array($estado, $estados_validos, true)) {
    $estado = "";
}

/* =========================================
   CONSULTAR MESES DISPONIBLES
   SOLAMENTE DE LA CIUDAD SELECCIONADA
========================================= */

$meses_disponibles = [];

$stmt_meses = $conexion->prepare("
    SELECT DISTINCT
        DATE_FORMAT(
            COALESCE(c.fecha_cotizacion, c.fecha_creacion),
            '%Y-%m'
        ) AS mes

    FROM cotizaciones c

    WHERE c.ciudad_id = ?
      AND COALESCE(c.fecha_cotizacion, c.fecha_creacion) IS NOT NULL

    ORDER BY mes DESC
");

$stmt_meses->bind_param("i", $ciudad_id);
$stmt_meses->execute();

$resultado_meses = $stmt_meses->get_result();

while ($fila = $resultado_meses->fetch_assoc()) {

    if (!empty($fila["mes"])) {
        $meses_disponibles[] = $fila["mes"];
    }
}

$stmt_meses->close();

/* =========================================
   CONSULTAR HISTORIAL
   SIEMPRE FILTRADO POR CIUDAD
========================================= */

$sql = "
    SELECT
        c.id,
        c.codigo,
        c.titulo,
        c.cliente,
        c.cantidad_personas,
        c.fecha_cotizacion,
        c.fecha_creacion,
        c.total,
        c.estado,
        ci.nombre AS ciudad,

        COALESCE(
            c.fecha_cotizacion,
            DATE(c.fecha_creacion)
        ) AS fecha_historial

    FROM cotizaciones c

    INNER JOIN ciudades ci
        ON ci.id = c.ciudad_id

    WHERE c.ciudad_id = ?
";

$tipos = "i";
$parametros = [$ciudad_id];

/* BUSCAR */

if ($busqueda !== "") {

    $sql .= "
        AND (
            c.codigo LIKE ?
            OR c.titulo LIKE ?
            OR c.cliente LIKE ?
        )
    ";

    $buscar = "%" . $busqueda . "%";

    $tipos .= "sss";

    $parametros[] = $buscar;
    $parametros[] = $buscar;
    $parametros[] = $buscar;
}

/* FILTRAR POR MES */

if ($mes !== "") {

    $sql .= "
        AND DATE_FORMAT(
            COALESCE(c.fecha_cotizacion, c.fecha_creacion),
            '%Y-%m'
        ) = ?
    ";

    $tipos .= "s";
    $parametros[] = $mes;
}

/* FILTRAR POR ESTADO */

if ($estado !== "") {

    $sql .= " AND c.estado = ? ";

    $tipos .= "s";
    $parametros[] = $estado;
}

$sql .= "
    ORDER BY
        COALESCE(c.fecha_cotizacion, c.fecha_creacion) DESC,
        c.id DESC
";

$stmt = $conexion->prepare($sql);
$stmt->bind_param($tipos, ...$parametros);
$stmt->execute();

$resultado = $stmt->get_result();

$cotizaciones = $resultado->fetch_all(MYSQLI_ASSOC);

$stmt->close();

/* =========================================
   RESUMEN DEL HISTORIAL
========================================= */

$total_cotizaciones = count($cotizaciones);
$total_borradores = 0;
$total_enviadas = 0;
$total_aprobadas = 0;

foreach ($cotizaciones as $cotizacion) {

    if ($cotizacion["estado"] === "borrador") {
        $total_borradores++;
    }

    if ($cotizacion["estado"] === "enviada") {
        $total_enviadas++;
    }

    if ($cotizacion["estado"] === "aprobada") {
        $total_aprobadas++;
    }
}

/* =========================================
   NOMBRE DEL MES SELECCIONADO
========================================= */

$nombre_mes_seleccionado = "Todos los meses";

if ($mes !== "") {
    $nombre_mes_seleccionado = nombre_mes($mes . "-01");
}

?>

<!DOCTYPE html>
<html lang="es">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Historial de cotizaciones | Agencia Turismo</title>

    <link rel="stylesheet" href="../../assets/css/estilos.css">

    <style>

        * {
            box-sizing: border-box;
        }

        .contenedor {
            display: flex;
            width: 100%;
            min-height: 100vh;
            overflow: hidden;
        }

        .contenido {
            flex: 1;
            min-width: 0;
            width: 0;
            padding: 25px;
            overflow-x: hidden;
        }

        .contenido-cotizaciones {
            width: 100%;
            max-width: 1450px;
            margin: 0 auto;
            min-width: 0;
        }

        /* ENCABEZADO */

        .encabezado-cotizaciones {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
            margin-bottom: 24px;
        }

        .encabezado-cotizaciones h1 {
            margin: 0 0 7px;
            color: #10213b;
            font-size: 25px;
        }

        .encabezado-cotizaciones p {
            margin: 0;
            color: #64748b;
            font-size: 14px;
        }

        .btn-volver {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 11px 16px;
            background: #10213b;
            color: white;
            border-radius: 8px;
            text-decoration: none;
            font-size: 13px;
            font-weight: 700;
        }

        /* CIUDAD ACTUAL */

        .ciudad-historial {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 15px 18px;
            margin-bottom: 20px;
            background: #eff6ff;
            border: 1px solid #dbeafe;
            border-radius: 9px;
            color: #1d4ed8;
            font-size: 14px;
        }

        .ciudad-historial strong {
            color: #10213b;
        }

        /* RESUMEN */

        .resumen-cotizaciones {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 14px;
            margin-bottom: 22px;
        }

        .tarjeta-cotizacion {
            display: flex;
            align-items: center;
            gap: 13px;
            min-width: 0;
            padding: 18px;
            background: white;
            border: 1px solid #e5eaf1;
            border-radius: 10px;
        }

        .icono-cotizacion {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 43px;
            height: 43px;
            flex-shrink: 0;
            border-radius: 10px;
            background: #eff6ff;
            font-size: 20px;
        }

        .tarjeta-cotizacion h3 {
            margin: 0 0 5px;
            color: #64748b;
            font-size: 12px;
            font-weight: 500;
        }

        .tarjeta-cotizacion strong {
            color: #10213b;
            font-size: 23px;
        }

        /* FILTROS */

        .panel-filtros-cotizaciones {
            padding: 20px;
            margin-bottom: 20px;
            background: white;
            border: 1px solid #e5eaf1;
            border-radius: 10px;
        }

        .panel-filtros-cotizaciones h3 {
            margin: 0 0 7px;
            color: #10213b;
            font-size: 16px;
        }

        .panel-filtros-cotizaciones p {
            margin: 0 0 17px;
            color: #64748b;
            font-size: 13px;
        }

        .filtros-cotizaciones {
            display: grid;
            grid-template-columns: minmax(180px, 1.5fr) repeat(2, minmax(140px, 1fr)) auto auto;
            gap: 10px;
            align-items: end;
        }

        .campo-filtro {
            min-width: 0;
        }

        .campo-filtro label {
            display: block;
            margin-bottom: 7px;
            color: #475569;
            font-size: 12px;
            font-weight: 700;
        }

        .campo-filtro input,
        .campo-filtro select {
            width: 100%;
            min-width: 0;
            height: 43px;
            padding: 10px 12px;
            border: 1px solid #dbe2ea;
            border-radius: 7px;
            background: white;
            color: #334155;
            font-size: 13px;
        }

        .btn-buscar,
        .btn-limpiar {
            display: inline-flex;
            justify-content: center;
            align-items: center;
            min-height: 43px;
            padding: 10px 15px;
            border: none;
            border-radius: 7px;
            text-decoration: none;
            font-size: 13px;
            font-weight: 700;
            cursor: pointer;
            white-space: nowrap;
        }

        .btn-buscar {
            background: #2563eb;
            color: white;
        }

        .btn-limpiar {
            background: #f1f5f9;
            color: #475569;
        }

        /* TABLA */

        .panel-tabla-cotizaciones {
            width: 100%;
            min-width: 0;
            background: white;
            border: 1px solid #e5eaf1;
            border-radius: 10px;
            overflow: hidden;
        }

        .encabezado-tabla-cotizaciones {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 10px;
            padding: 18px 20px;
            border-bottom: 1px solid #e5eaf1;
        }

        .encabezado-tabla-cotizaciones h2 {
            margin: 0;
            color: #10213b;
            font-size: 16px;
        }

        .contador-cotizaciones {
            color: #64748b;
            font-size: 13px;
        }

        .tabla-contenedor {
            display: block;
            width: 100%;
            max-width: 100%;
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
        }

        .tabla-cotizaciones {
            width: 100%;
            min-width: 1000px;
            border-collapse: collapse;
        }

        .tabla-cotizaciones th {
            padding: 14px 12px;
            background: #f8fafc;
            color: #64748b;
            font-size: 11px;
            font-weight: 700;
            text-align: left;
            text-transform: uppercase;
            white-space: nowrap;
        }

        .tabla-cotizaciones td {
            padding: 14px 12px;
            border-bottom: 1px solid #edf0f4;
            color: #475569;
            font-size: 13px;
            vertical-align: middle;
        }

        .tabla-cotizaciones tbody tr:hover {
            background: #f8fafc;
        }

        .codigo-cotizacion {
            color: #2563eb;
            font-weight: 800;
            white-space: nowrap;
        }

        .titulo-cotizacion {
            color: #10213b;
            font-weight: 700;
        }

        .valor-cotizacion {
            color: #166534;
            font-weight: 800;
            white-space: nowrap;
        }

        /* SEPARADOR POR MES */

        .fila-mes td {
            padding: 12px 15px;
            background: #eff6ff;
            color: #1d4ed8;
            font-size: 13px;
            font-weight: 800;
            border-bottom: 1px solid #dbeafe;
        }

        /* ESTADOS */

        .estado-cotizacion {
            display: inline-flex;
            padding: 6px 10px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 800;
            white-space: nowrap;
        }

        .estado-cotizacion.borrador {
            background: #f1f5f9;
            color: #475569;
        }

        .estado-cotizacion.enviada {
            background: #dbeafe;
            color: #1d4ed8;
        }

        .estado-cotizacion.aprobada {
            background: #dcfce7;
            color: #166534;
        }

        .estado-cotizacion.rechazada {
            background: #fee2e2;
            color: #991b1b;
        }

        .estado-cotizacion.vencida {
            background: #fef3c7;
            color: #92400e;
        }

        /* ACCIONES */

        .acciones-cotizacion {
            display: flex;
            gap: 7px;
            flex-wrap: nowrap;
        }

        .btn-accion-cotizacion {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 8px 11px;
            border-radius: 7px;
            text-decoration: none;
            font-size: 12px;
            font-weight: 700;
            white-space: nowrap;
        }

        .btn-ver-cotizacion {
            background: #eff6ff;
            color: #1d4ed8;
        }

        .btn-editar-cotizacion {
            background: #f1f5f9;
            color: #475569;
        }

        /* SIN RESULTADOS */

        .sin-resultados {
            padding: 45px 20px !important;
            text-align: center;
        }

        .sin-resultados strong {
            display: block;
            margin-bottom: 7px;
            color: #334155;
            font-size: 15px;
        }

        .sin-resultados p {
            margin: 0;
            color: #94a3b8;
        }

        @media (max-width: 1150px) {

            .filtros-cotizaciones {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .resumen-cotizaciones {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

        }

        @media (max-width: 650px) {

            .contenido {
                padding: 18px 12px;
            }

            .encabezado-cotizaciones {
                align-items: stretch;
                flex-direction: column;
            }

            .encabezado-cotizaciones h1 {
                font-size: 22px;
            }

            .btn-volver {
                width: 100%;
            }

            .resumen-cotizaciones {
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 10px;
            }

            .tarjeta-cotizacion {
                padding: 13px 10px;
                gap: 9px;
            }

            .icono-cotizacion {
                width: 36px;
                height: 36px;
                font-size: 16px;
            }

            .tarjeta-cotizacion h3 {
                font-size: 11px;
            }

            .tarjeta-cotizacion strong {
                font-size: 20px;
            }

            .filtros-cotizaciones {
                grid-template-columns: 1fr;
            }

            .filtros-cotizaciones button,
            .filtros-cotizaciones a {
                width: 100%;
            }

        }

    </style>

</head>

<body>

<div class="contenedor">

    <?php require_once __DIR__ . "/../../includes/sidebar.php"; ?>

    <main class="contenido">

        <div class="contenido-cotizaciones">

            <!-- ENCABEZADO -->

            <div class="encabezado-cotizaciones">

                <div>

                    <h1>Historial de cotizaciones</h1>

                    <p>
                        Consulta las cotizaciones registradas para esta ciudad y revisa su historial por mes.
                    </p>

                </div>

                <a
                    href="../proveedores/listar.php?ciudad=<?= $ciudad_id ?>"
                    class="btn-volver"
                >
                    Volver a proveedores
                </a>

            </div>

            <!-- CIUDAD SELECCIONADA -->

            <div class="ciudad-historial">

                <span>📍</span>

                <span>
                    Historial correspondiente a:
                    <strong><?= escapar($nombre_ciudad) ?></strong>
                </span>

            </div>

            <!-- RESUMEN -->

            <div class="resumen-cotizaciones">

                <div class="tarjeta-cotizacion">

                    <div class="icono-cotizacion">📋</div>

                    <div>
                        <h3>Total encontradas</h3>
                        <strong><?= $total_cotizaciones ?></strong>
                    </div>

                </div>

                <div class="tarjeta-cotizacion">

                    <div class="icono-cotizacion">📝</div>

                    <div>
                        <h3>Borradores</h3>
                        <strong><?= $total_borradores ?></strong>
                    </div>

                </div>

                <div class="tarjeta-cotizacion">

                    <div class="icono-cotizacion">📨</div>

                    <div>
                        <h3>Enviadas</h3>
                        <strong><?= $total_enviadas ?></strong>
                    </div>

                </div>

                <div class="tarjeta-cotizacion">

                    <div class="icono-cotizacion">✅</div>

                    <div>
                        <h3>Aprobadas</h3>
                        <strong><?= $total_aprobadas ?></strong>
                    </div>

                </div>

            </div>

            <!-- FILTROS -->

            <section class="panel-filtros-cotizaciones">

                <h3>Buscar en el historial</h3>

                <p>
                    Filtra las cotizaciones de <?= escapar($nombre_ciudad) ?> por mes, estado o información del cliente.
                </p>

                <form method="GET" class="filtros-cotizaciones">

                    <input
                        type="hidden"
                        name="ciudad"
                        value="<?= $ciudad_id ?>"
                    >

                    <div class="campo-filtro">

                        <label for="buscar">Buscar</label>

                        <input
                            type="text"
                            id="buscar"
                            name="buscar"
                            placeholder="Código, cliente o propuesta"
                            value="<?= escapar($busqueda) ?>"
                        >

                    </div>

                    <div class="campo-filtro">

                        <label for="mes">Mes</label>

                        <select name="mes" id="mes">

                            <option value="">
                                Todos los meses
                            </option>

                            <?php foreach ($meses_disponibles as $mes_opcion): ?>

                                <option
                                    value="<?= escapar($mes_opcion) ?>"
                                    <?= $mes === $mes_opcion ? "selected" : "" ?>
                                >
                                    <?= escapar(nombre_mes($mes_opcion . "-01")) ?>
                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    <div class="campo-filtro">

                        <label for="estado">Estado</label>

                        <select name="estado" id="estado">

                            <option value="">Todos los estados</option>

                            <?php foreach ($estados_validos as $opcion): ?>

                                <option
                                    value="<?= escapar($opcion) ?>"
                                    <?= $estado === $opcion ? "selected" : "" ?>
                                >
                                    <?= ucfirst(escapar($opcion)) ?>
                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    <button type="submit" class="btn-buscar">
                        Buscar
                    </button>

                    <a
                        href="listar.php?ciudad=<?= $ciudad_id ?>"
                        class="btn-limpiar"
                    >
                        Limpiar
                    </a>

                </form>

            </section>

            <!-- LISTADO -->

            <section class="panel-tabla-cotizaciones">

                <div class="encabezado-tabla-cotizaciones">

                    <h2>
                        Cotizaciones de <?= escapar($nombre_mes_seleccionado) ?>
                    </h2>

                    <span class="contador-cotizaciones">
                        <?= $total_cotizaciones ?> resultado(s)
                    </span>

                </div>

                <div class="tabla-contenedor">

                    <table class="tabla-cotizaciones">

                        <thead>

                            <tr>
                                <th>Código</th>
                                <th>Propuesta</th>
                                <th>Ciudad</th>
                                <th>Cliente</th>
                                <th>Personas</th>
                                <th>Valor total</th>
                                <th>Fecha</th>
                                <th>Estado</th>
                                <th>Acciones</th>
                            </tr>

                        </thead>

                        <tbody>

                        <?php if (!empty($cotizaciones)): ?>

                            <?php $mes_actual_mostrado = ""; ?>

                            <?php foreach ($cotizaciones as $cotizacion): ?>

                                <?php

                                $fecha = $cotizacion["fecha_historial"] ?? "";

                                $mes_fila = $fecha !== ""
                                    ? date("Y-m", strtotime($fecha))
                                    : "sin-fecha";

                                if ($mes_fila !== $mes_actual_mostrado):

                                    $mes_actual_mostrado = $mes_fila;

                                ?>

                                    <tr class="fila-mes">

                                        <td colspan="9">

                                            <?= $fecha !== ""
                                                ? escapar(nombre_mes($fecha))
                                                : "Cotizaciones sin fecha" ?>

                                        </td>

                                    </tr>

                                <?php endif; ?>

                                <tr>

                                    <td>
                                        <span class="codigo-cotizacion">
                                            <?= escapar($cotizacion["codigo"]) ?>
                                        </span>
                                    </td>

                                    <td>
                                        <span class="titulo-cotizacion">
                                            <?= escapar($cotizacion["titulo"]) ?>
                                        </span>
                                    </td>

                                    <td>
                                        <?= escapar($cotizacion["ciudad"]) ?>
                                    </td>

                                    <td>
                                        <?= escapar($cotizacion["cliente"] ?: "Sin cliente") ?>
                                    </td>

                                    <td>
                                        <?= (int)$cotizacion["cantidad_personas"] ?>
                                    </td>

                                    <td>
                                        <span class="valor-cotizacion">
                                            <?= formato_pesos($cotizacion["total"]) ?>
                                        </span>
                                    </td>

                                    <td>
                                        <?= $fecha !== ""
                                            ? date("d/m/Y", strtotime($fecha))
                                            : "—" ?>
                                    </td>

                                    <td>

                                        <span class="estado-cotizacion <?= escapar($cotizacion["estado"]) ?>">
                                            <?= ucfirst(escapar($cotizacion["estado"])) ?>
                                        </span>

                                    </td>

                                    <td>

                                        <div class="acciones-cotizacion">

                                            <a
                                                href="ver.php?id=<?= (int)$cotizacion["id"] ?>"
                                                class="btn-accion-cotizacion btn-ver-cotizacion"
                                            >
                                                Ver
                                            </a>

                                            <a
                                                href="editar.php?id=<?= (int)$cotizacion["id"] ?>"
                                                class="btn-accion-cotizacion btn-editar-cotizacion"
                                            >
                                                Editar
                                            </a>

                                        </div>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php else: ?>

                            <tr>

                                <td colspan="9" class="sin-resultados">

                                    <strong>No hay cotizaciones para mostrar</strong>

                                    <p>
                                        No se encontraron cotizaciones para <?= escapar($nombre_ciudad) ?> con los filtros seleccionados.
                                    </p>

                                </td>

                            </tr>

                        <?php endif; ?>

                        </tbody>

                    </table>

                </div>

            </section>

        </div>

    </main>

</div>

</body>

</html>

<?php
$conexion->close();
?>
