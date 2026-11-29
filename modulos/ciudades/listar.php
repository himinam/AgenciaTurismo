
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

/* =========================================
   FILTROS
========================================= */

$busqueda = trim($_GET["buscar"] ?? "");
$estado = trim($_GET["estado"] ?? "");

/* =========================================
   CONSULTAR CIUDADES
========================================= */

$sql = "
    SELECT
        c.id,
        c.nombre,
        c.departamento,
        c.estado,
        c.fecha_creacion,
        COUNT(DISTINCT v.id) AS cantidad_viajes
    FROM ciudades c
    LEFT JOIN viajes v ON v.ciudad_id = c.id
    WHERE 1=1
";

$tipos = "";
$parametros = [];

if ($busqueda !== "") {

    $sql .= " AND (c.nombre LIKE ? OR c.departamento LIKE ?)";

    $buscar = "%" . $busqueda . "%";

    $tipos .= "ss";
    $parametros[] = $buscar;
    $parametros[] = $buscar;
}

if (in_array($estado, ["activa", "inactiva"], true)) {

    $sql .= " AND c.estado = ?";

    $tipos .= "s";
    $parametros[] = $estado;
}

$sql .= "
    GROUP BY
        c.id,
        c.nombre,
        c.departamento,
        c.estado,
        c.fecha_creacion
    ORDER BY c.nombre ASC
";

$stmt = $conexion->prepare($sql);

if ($tipos !== "") {
    $stmt->bind_param($tipos, ...$parametros);
}

$stmt->execute();

$resultado = $stmt->get_result();

$ciudades = [];

while ($fila = $resultado->fetch_assoc()) {
    $ciudades[] = $fila;
}

$stmt->close();

/* =========================================
   RESUMEN MENSUAL POR CIUDAD

   - Viajes realizados.
   - Total de personas.
   - Total de niños.
========================================= */

$sql_mensual = "
    SELECT
        v.ciudad_id,

        DATE_FORMAT(v.fecha_salida, '%Y-%m') AS mes_clave,

        COUNT(DISTINCT v.id) AS total_viajes,

        (
            COUNT(p.id)
            + COALESCE(SUM(p.cantidad_ninos), 0)
            + COALESCE(SUM(p.cantidad_ninos_mayores), 0)
        ) AS total_personas,

        (
            COALESCE(SUM(p.cantidad_ninos), 0)
            + COALESCE(SUM(p.cantidad_ninos_mayores), 0)
        ) AS total_ninos

    FROM viajes v

    LEFT JOIN pasajeros p
        ON p.viaje_id = v.id
        AND p.estado = 'inscrito'

    WHERE v.fecha_salida IS NOT NULL

    GROUP BY
        v.ciudad_id,
        YEAR(v.fecha_salida),
        MONTH(v.fecha_salida),
        DATE_FORMAT(v.fecha_salida, '%Y-%m')

    ORDER BY v.fecha_salida DESC
";

$resultado_mensual = $conexion->query($sql_mensual);

$resumen_mensual = [];

while ($fila = $resultado_mensual->fetch_assoc()) {

    $ciudad_id = (int)$fila["ciudad_id"];

    if (!isset($resumen_mensual[$ciudad_id])) {
        $resumen_mensual[$ciudad_id] = [];
    }

    $resumen_mensual[$ciudad_id][] = $fila;
}

/* =========================================
   NOMBRES DE LOS MESES
========================================= */

$meses = [
    "01" => "Enero",
    "02" => "Febrero",
    "03" => "Marzo",
    "04" => "Abril",
    "05" => "Mayo",
    "06" => "Junio",
    "07" => "Julio",
    "08" => "Agosto",
    "09" => "Septiembre",
    "10" => "Octubre",
    "11" => "Noviembre",
    "12" => "Diciembre"
];

/* =========================================
   RESUMEN GENERAL
========================================= */

$resumen = $conexion->query("
    SELECT
        COUNT(*) AS total,
        COALESCE(SUM(estado = 'activa'), 0) AS activas,
        COALESCE(SUM(estado = 'inactiva'), 0) AS inactivas
    FROM ciudades
");

$datos_resumen = $resumen->fetch_assoc();

$total_ciudades = (int)$datos_resumen["total"];
$total_activas = (int)$datos_resumen["activas"];
$total_inactivas = (int)$datos_resumen["inactivas"];

?>

<!DOCTYPE html>
<html lang="es">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Ciudades y destinos | Agencia Turismo</title>

<link rel="stylesheet" href="../../assets/css/estilos.css">

<style>

.contenido-ciudades {
    width: 100%;
    max-width: 1550px;
    margin: 0 auto;
    padding: 28px;
    box-sizing: border-box;
}

/* ENCABEZADO */

.encabezado-ciudades {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 20px;
    margin-bottom: 25px;
    flex-wrap: wrap;
}

.encabezado-ciudades h1 {
    margin: 0 0 7px;
    color: #172554;
    font-size: 25px;
}

.encabezado-ciudades p {
    margin: 0;
    color: #64748b;
    font-size: 14px;
}

.btn-ciudad {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 11px 17px;
    border-radius: 8px;
    background: #1e40af;
    color: white;
    font-size: 13px;
    font-weight: 600;
    text-decoration: none;
    transition: .2s;
}

.btn-ciudad:hover {
    background: #1e3a8a;
}

/* RESUMEN GENERAL */

.resumen-ciudades {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 17px;
    margin-bottom: 23px;
}

.tarjeta-resumen {
    display: flex;
    align-items: center;
    gap: 15px;
    padding: 20px;
    background: #fff;
    border: 1px solid #e2e8f0;
    border-radius: 11px;
}

.icono-resumen {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 45px;
    height: 45px;
    border-radius: 10px;
    background: #eff6ff;
    font-size: 21px;
    flex-shrink: 0;
}

.tarjeta-resumen p {
    margin: 0 0 5px;
    color: #64748b;
    font-size: 13px;
}

.tarjeta-resumen strong {
    color: #172554;
    font-size: 24px;
}

/* FILTROS */

.panel-filtros {
    padding: 19px;
    margin-bottom: 22px;
    background: white;
    border: 1px solid #e2e8f0;
    border-radius: 11px;
}

.panel-filtros h3 {
    margin: 0 0 15px;
    color: #334155;
    font-size: 15px;
}

.filtros-ciudades {
    display: grid;
    grid-template-columns: minmax(200px, 1fr) 200px auto auto;
    gap: 10px;
}

.filtros-ciudades input,
.filtros-ciudades select {
    width: 100%;
    min-width: 0;
    padding: 11px 13px;
    border: 1px solid #cbd5e1;
    border-radius: 7px;
    background: white;
    font-size: 13px;
    box-sizing: border-box;
}

.filtros-ciudades input:focus,
.filtros-ciudades select:focus {
    outline: none;
    border-color: #2563eb;
}

.btn-buscar,
.btn-limpiar {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 11px 17px;
    border: none;
    border-radius: 7px;
    font-size: 13px;
    font-weight: 600;
    text-decoration: none;
    cursor: pointer;
}

.btn-buscar {
    background: #1e40af;
    color: white;
}

.btn-buscar:hover {
    background: #1e3a8a;
}

.btn-limpiar {
    background: #f1f5f9;
    color: #475569;
}

/* TABLA */

.panel-tabla {
    background: white;
    border: 1px solid #e2e8f0;
    border-radius: 11px;
    overflow: hidden;
}

.cabecera-tabla {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
    padding: 19px 21px;
    border-bottom: 1px solid #e2e8f0;
}

.cabecera-tabla h2 {
    margin: 0;
    color: #172554;
    font-size: 16px;
}

.contador {
    color: #64748b;
    font-size: 12px;
}

.tabla-contenedor {
    width: 100%;
    overflow-x: auto;
}

.tabla-ciudades {
    width: 100%;
    min-width: 1000px;
    border-collapse: collapse;
}

.tabla-ciudades th {
    padding: 14px 16px;
    background: #f8fafc;
    color: #64748b;
    font-size: 11px;
    font-weight: 700;
    text-align: left;
    white-space: nowrap;
}

.tabla-ciudades td {
    padding: 15px 16px;
    border-bottom: 1px solid #edf0f4;
    color: #475569;
    font-size: 13px;
    vertical-align: top;
}

.tabla-ciudades tbody tr:hover {
    background: #f8fafc;
}

.tabla-ciudades tbody tr:last-child td {
    border-bottom: none;
}

.nombre-ciudad {
    color: #1e293b;
    font-weight: 700;
}

.cantidad-viajes {
    display: inline-block;
    min-width: 25px;
    padding: 5px 9px;
    background: #eff6ff;
    color: #1d4ed8;
    border-radius: 6px;
    font-weight: 700;
    text-align: center;
}

.estado-ciudad {
    display: inline-block;
    padding: 6px 10px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: 700;
    text-transform: capitalize;
}

.estado-ciudad.activa {
    background: #dcfce7;
    color: #166534;
}

.estado-ciudad.inactiva {
    background: #fee2e2;
    color: #991b1b;
}

/* RESUMEN MENSUAL */

.columna-mensual {
    min-width: 330px;
}

.resumen-mes {
    padding: 11px;
    margin-bottom: 8px;
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 8px;
}

.resumen-mes:last-child {
    margin-bottom: 0;
}

.nombre-mes {
    display: block;
    margin-bottom: 9px;
    color: #1e3a8a;
    font-size: 12px;
    font-weight: 700;
}

.datos-mes {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 7px;
}

.dato-mes {
    padding: 7px 5px;
    background: white;
    border: 1px solid #e2e8f0;
    border-radius: 6px;
    text-align: center;
}

.dato-mes span {
    display: block;
    margin-bottom: 4px;
    color: #64748b;
    font-size: 10px;
}

.dato-mes strong {
    color: #172554;
    font-size: 15px;
}

/* CONTACTOS */

.accion-contactos {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 8px 12px;
    border-radius: 6px;
    background: #e0f2fe;
    color: #0369a1;
    font-size: 12px;
    font-weight: 600;
    text-decoration: none;
    white-space: nowrap;
}

.accion-contactos:hover {
    background: #bae6fd;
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
}

.sin-resultados p {
    margin: 0;
    color: #94a3b8;
}

/* RESPONSIVE */

@media (max-width: 900px) {

    .filtros-ciudades {
        grid-template-columns: 1fr 1fr;
    }

}

@media (max-width: 650px) {

    .contenido-ciudades {
        padding: 20px 14px;
    }

    .encabezado-ciudades {
        align-items: stretch;
    }

    .btn-ciudad {
        width: 100%;
        box-sizing: border-box;
    }

    .resumen-ciudades {
        grid-template-columns: 1fr;
        gap: 10px;
    }

    .filtros-ciudades {
        grid-template-columns: 1fr;
    }

    .btn-buscar,
    .btn-limpiar {
        width: 100%;
        box-sizing: border-box;
    }

    .cabecera-tabla {
        padding: 15px;
    }

}

</style>

</head>

<body>

<div class="contenedor">

    <?php require_once __DIR__ . "/../../includes/sidebar.php"; ?>

    <main class="contenido">

        <div class="contenido-ciudades">

            <!-- ENCABEZADO -->

            <div class="encabezado-ciudades">

                <div>
                    <h1>Ciudades y destinos</h1>
                    <p>Consulta los destinos turísticos y sus movimientos mensuales.</p>
                </div>

                <a href="crear.php" class="btn-ciudad">
                    + Nueva ciudad
                </a>

            </div>

            <!-- RESUMEN GENERAL -->

            <section class="resumen-ciudades">

                <div class="tarjeta-resumen">

                    <div class="icono-resumen">🌎</div>

                    <div>
                        <p>Total de ciudades</p>
                        <strong><?= $total_ciudades ?></strong>
                    </div>

                </div>

                <div class="tarjeta-resumen">

                    <div class="icono-resumen">✅</div>

                    <div>
                        <p>Ciudades activas</p>
                        <strong><?= $total_activas ?></strong>
                    </div>

                </div>

                <div class="tarjeta-resumen">

                    <div class="icono-resumen">⏸</div>

                    <div>
                        <p>Ciudades inactivas</p>
                        <strong><?= $total_inactivas ?></strong>
                    </div>

                </div>

            </section>

            <!-- FILTROS -->

            <section class="panel-filtros">

                <h3>Buscar ciudades</h3>

                <form method="GET" class="filtros-ciudades">

                    <input
                        type="text"
                        name="buscar"
                        placeholder="Nombre de ciudad o departamento"
                        value="<?= escapar($busqueda) ?>"
                    >

                    <select name="estado">

                        <option value="">Todos los estados</option>

                        <option value="activa" <?= $estado === "activa" ? "selected" : "" ?>>
                            Activas
                        </option>

                        <option value="inactiva" <?= $estado === "inactiva" ? "selected" : "" ?>>
                            Inactivas
                        </option>

                    </select>

                    <button type="submit" class="btn-buscar">
                        Buscar
                    </button>

                    <a href="listar.php" class="btn-limpiar">
                        Limpiar
                    </a>

                </form>

            </section>

            <!-- LISTADO DE CIUDADES -->

            <section class="panel-tabla">

                <div class="cabecera-tabla">

                    <h2>Listado de destinos y resumen mensual</h2>

                    <span class="contador">
                        <?= count($ciudades) ?> resultado(s)
                    </span>

                </div>

                <div class="tabla-contenedor">

                    <table class="tabla-ciudades">

                        <thead>

                            <tr>
                                <th>Ciudad</th>
                                <th>Departamento</th>
                                <th>Viajes</th>
                                <th>Estado</th>
                                <th>Resumen mensual</th>
                                <th>Fecha de creación</th>
                                <th>Contactos</th>
                            </tr>

                        </thead>

                        <tbody>

                        <?php if (!empty($ciudades)): ?>

                            <?php foreach ($ciudades as $ciudad): ?>

                                <?php
                                $ciudad_id = (int)$ciudad["id"];
                                $meses_ciudad = $resumen_mensual[$ciudad_id] ?? [];
                                ?>

                                <tr>

                                    <td>
                                        <span class="nombre-ciudad">
                                            <?= escapar($ciudad["nombre"]) ?>
                                        </span>
                                    </td>

                                    <td>
                                        <?= escapar($ciudad["departamento"] ?: "No especificado") ?>
                                    </td>

                                    <td>
                                        <span class="cantidad-viajes">
                                            <?= (int)$ciudad["cantidad_viajes"] ?>
                                        </span>
                                    </td>

                                    <td>

                                        <span class="estado-ciudad <?= escapar($ciudad["estado"]) ?>">
                                            <?= ucfirst(escapar($ciudad["estado"])) ?>
                                        </span>

                                    </td>

                                    <!-- RESUMEN MES A MES -->

                                    <td class="columna-mensual">

                                        <?php if (!empty($meses_ciudad)): ?>

                                            <?php foreach ($meses_ciudad as $mes): ?>

                                                <?php
                                                $partes_mes = explode("-", $mes["mes_clave"]);
                                                $numero_mes = $partes_mes[1] ?? "";
                                                $anio = $partes_mes[0] ?? "";

                                                $nombre_mes = $meses[$numero_mes] ?? $numero_mes;
                                                ?>

                                                <div class="resumen-mes">

                                                    <span class="nombre-mes">
                                                        <?= escapar($nombre_mes . " " . $anio) ?>
                                                    </span>

                                                    <div class="datos-mes">

                                                        <div class="dato-mes">
                                                            <span>Viajes</span>
                                                            <strong>
                                                                <?= (int)$mes["total_viajes"] ?>
                                                            </strong>
                                                        </div>

                                                        <div class="dato-mes">
                                                            <span>Personas</span>
                                                            <strong>
                                                                <?= (int)$mes["total_personas"] ?>
                                                            </strong>
                                                        </div>

                                                        <div class="dato-mes">
                                                            <span>Niños</span>
                                                            <strong>
                                                                <?= (int)$mes["total_ninos"] ?>
                                                            </strong>
                                                        </div>

                                                    </div>

                                                </div>

                                            <?php endforeach; ?>

                                        <?php else: ?>

                                            <span style="color:#94a3b8;font-size:12px;">
                                                Todavía no hay viajes registrados.
                                            </span>

                                        <?php endif; ?>

                                    </td>

                                    <td>
                                        <?= !empty($ciudad["fecha_creacion"])
                                            ? date("d/m/Y", strtotime($ciudad["fecha_creacion"]))
                                            : "—" ?>
                                    </td>

                                    <!-- ÚNICA ACCIÓN -->

                                    <td>

                                        <a
                                            href="../contactos/listar.php?ciudad_id=<?= $ciudad_id ?>"
                                            class="accion-contactos"
                                        >
                                            Ver contactos
                                        </a>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php else: ?>

                            <tr>

                                <td colspan="7" class="sin-resultados">

                                    <strong>No se encontraron ciudades</strong>

                                    <p>
                                        No hay destinos que coincidan con los filtros seleccionados.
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
