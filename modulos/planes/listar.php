
<?php

require_once __DIR__ . "/../../includes/seguridad.php";
require_once __DIR__ . "/../../conexion.php";

verificar_sesion();

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

function escapar($valor) {
    return htmlspecialchars((string)($valor ?? ""), ENT_QUOTES, "UTF-8");
}

function pesos($valor) {
    return "$" . number_format((float)$valor, 0, ",", ".");
}

/* =========================================
   FILTROS
========================================= */

$buscar = trim($_GET["buscar"] ?? "");
$ciudad_id = (int)($_GET["ciudad_id"] ?? 0);
$estado = trim($_GET["estado"] ?? "");

/* =========================================
   CONSULTAR CIUDADES
========================================= */

$ciudades = $conexion->query("
    SELECT id, nombre
    FROM ciudades
    ORDER BY nombre ASC
");

/* =========================================
   CONSULTAR PLANES
========================================= */

$sql = "
    SELECT
        p.id,
        p.nombre,
        p.modalidad,
        p.descripcion,
        p.dias,
        p.noches,
        p.precio_venta_persona,
        p.estado,
        p.fecha_creacion,
        c.nombre AS ciudad,

        (
            SELECT COUNT(*)
            FROM plan_servicios ps
            WHERE ps.plan_id = p.id
        ) AS cantidad_servicios

    FROM planes_viaje p

    INNER JOIN ciudades c
        ON c.id = p.ciudad_id

    WHERE 1 = 1
";

$tipos = "";
$parametros = [];

if ($buscar !== "") {

    $sql .= "
        AND (
            p.nombre LIKE ?
            OR c.nombre LIKE ?
        )
    ";

    $valor_busqueda = "%" . $buscar . "%";

    $tipos .= "ss";
    $parametros[] = $valor_busqueda;
    $parametros[] = $valor_busqueda;
}

if ($ciudad_id > 0) {

    $sql .= " AND p.ciudad_id = ?";

    $tipos .= "i";
    $parametros[] = $ciudad_id;
}

if (
    $estado !== "" &&
    in_array($estado, ["activo", "inactivo"], true)
) {

    $sql .= " AND p.estado = ?";

    $tipos .= "s";
    $parametros[] = $estado;
}

$sql .= "
    ORDER BY p.id DESC
";

$stmt = $conexion->prepare($sql);

if ($tipos !== "") {
    $stmt->bind_param($tipos, ...$parametros);
}

$stmt->execute();

$planes = $stmt->get_result();

$total_planes = $planes->num_rows;

?>

<!DOCTYPE html>
<html lang="es">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Planes de viaje</title>

<link rel="stylesheet" href="../../assets/css/estilos.css">

<style>

.contenedor-planes {
    background: white;
    padding: 25px;
    border-radius: 12px;
    margin-top: 20px;
}

.encabezado-planes {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 12px;
    margin-bottom: 20px;
}

.encabezado-planes h2 {
    margin: 0 0 8px;
    color: #10213b;
}

.encabezado-planes p {
    margin: 0;
    color: #64748b;
    font-size: 14px;
}

.filtros {
    display: flex;
    flex-wrap: wrap;
    gap: 12px;
    margin-bottom: 22px;
}

.filtros input,
.filtros select {
    padding: 10px;
    border: 1px solid #cbd5e1;
    border-radius: 7px;
    min-width: 170px;
    box-sizing: border-box;
}

.btn {
    display: inline-block;
    padding: 9px 12px;
    border: none;
    border-radius: 7px;
    text-decoration: none;
    cursor: pointer;
    font-size: 13px;
    font-weight: 600;
    text-align: center;
}

.btn-principal {
    background: #10213b;
    color: white;
}

.btn-secundario {
    background: #e2e8f0;
    color: #334155;
}

.btn-servicios {
    background: #dbeafe;
    color: #1d4ed8;
}

.btn-activar {
    background: #dcfce7;
    color: #166534;
}

.tabla-responsive {
    overflow-x: auto;
}

.tabla {
    width: 100%;
    min-width: 950px;
    border-collapse: collapse;
}

.tabla th,
.tabla td {
    padding: 13px;
    border-bottom: 1px solid #e5e7eb;
    text-align: left;
    vertical-align: middle;
}

.tabla th {
    background: #f1f5f9;
    color: #334155;
    white-space: nowrap;
}

.estado {
    display: inline-block;
    padding: 5px 10px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: bold;
}

.estado-activo {
    background: #dcfce7;
    color: #166534;
}

.estado-inactivo {
    background: #fee2e2;
    color: #991b1b;
}

.resumen {
    margin-bottom: 20px;
    color: #475569;
}

.acciones {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
}

.duracion {
    white-space: nowrap;
}

.sin-datos {
    color: #94a3b8;
}

@media(max-width:700px) {

    .contenedor-planes {
        padding: 15px;
    }

    .filtros {
        flex-direction: column;
    }

    .filtros input,
    .filtros select,
    .filtros button,
    .filtros a {
        width: 100%;
        box-sizing: border-box;
    }

}

</style>

</head>

<body>

<div class="contenedor">

    <?php require_once __DIR__ . "/../../includes/sidebar.php"; ?>

    <main class="contenido">

        <header class="topbar">

            <h3>Planes de viaje</h3>

            <span>
                <?= escapar($_SESSION["nombre"] ?? "Usuario"); ?>
            </span>

        </header>

        <section class="seccion">

            <div class="contenedor-planes">

                <div class="encabezado-planes">

                    <div>

                        <h2>Planes guardados</h2>

                        <p>
                            Consulta los planes organizados por ciudad,
                            duración y servicios disponibles.
                        </p>

                    </div>

                    <a href="crear.php" class="btn btn-principal">
                        + Crear nuevo plan
                    </a>

                </div>

                <div class="resumen">

                    Planes encontrados:
                    <strong><?= (int)$total_planes; ?></strong>

                </div>

                <form method="GET" class="filtros">

                    <input
                        type="text"
                        name="buscar"
                        placeholder="Buscar plan o ciudad"
                        value="<?= escapar($buscar); ?>"
                    >

                    <select name="ciudad_id">

                        <option value="0">
                            Todas las ciudades
                        </option>

                        <?php while ($ciudad = $ciudades->fetch_assoc()): ?>

                            <option
                                value="<?= (int)$ciudad["id"]; ?>"
                                <?= $ciudad_id === (int)$ciudad["id"] ? "selected" : ""; ?>
                            >
                                <?= escapar($ciudad["nombre"]); ?>
                            </option>

                        <?php endwhile; ?>

                    </select>

                    <select name="estado">

                        <option value="">
                            Todos los estados
                        </option>

                        <option
                            value="activo"
                            <?= $estado === "activo" ? "selected" : ""; ?>
                        >
                            Activos
                        </option>

                        <option
                            value="inactivo"
                            <?= $estado === "inactivo" ? "selected" : ""; ?>
                        >
                            Inactivos
                        </option>

                    </select>

                    <button type="submit" class="btn btn-principal">
                        Buscar
                    </button>

                    <a href="listar.php" class="btn btn-secundario">
                        Limpiar
                    </a>

                </form>

                <div class="tabla-responsive">

                    <table class="tabla">

                        <thead>

                            <tr>
                                <th>Plan</th>
                                <th>Ciudad</th>
                                <th>Modalidad</th>
                                <th>Duración</th>
                                <th>Servicios</th>
                                <th>Precio de referencia</th>
                                <th>Estado</th>
                                <th>Acciones</th>
                            </tr>

                        </thead>

                        <tbody>

                            <?php if ($planes->num_rows > 0): ?>

                                <?php while ($plan = $planes->fetch_assoc()): ?>

                                    <tr>

                                        <td>
                                            <strong>
                                                <?= escapar($plan["nombre"]); ?>
                                            </strong>
                                        </td>

                                        <td>
                                            <?= escapar($plan["ciudad"]); ?>
                                        </td>

                                        <td>
                                            <?= escapar($plan["modalidad"] ?: "No definida"); ?>
                                        </td>

                                        <td class="duracion">

                                            <?= (int)$plan["dias"]; ?>

                                            <?= (int)$plan["dias"] === 1 ? "día" : "días"; ?>

                                            /

                                            <?= (int)$plan["noches"]; ?>

                                            <?= (int)$plan["noches"] === 1 ? "noche" : "noches"; ?>

                                        </td>

                                        <td>
                                            <?= (int)$plan["cantidad_servicios"]; ?>
                                        </td>

                                        <td>
                                            <?= pesos($plan["precio_venta_persona"]); ?>
                                        </td>

                                        <td>

                                            <span class="estado estado-<?= escapar($plan["estado"]); ?>">
                                                <?= ucfirst(escapar($plan["estado"])); ?>
                                            </span>

                                        </td>

                                        <td>

                                            <div class="acciones">

                                                <a
                                                    href="agregar_servicios.php?plan_id=<?= (int)$plan["id"]; ?>"
                                                    class="btn btn-servicios"
                                                >
                                                    Servicios
                                                </a>

                                                <?php if ($plan["estado"] === "activo"): ?>

                                                    <a
                                                        href="activar.php?plan_id=<?= (int)$plan["id"]; ?>"
                                                        class="btn btn-activar"
                                                    >
                                                        Usar en viaje
                                                    </a>

                                                <?php endif; ?>

                                            </div>

                                        </td>

                                    </tr>

                                <?php endwhile; ?>

                            <?php else: ?>

                                <tr>

                                    <td colspan="8" style="text-align:center; padding:25px;">

                                        No se encontraron planes registrados.

                                    </td>

                                </tr>

                            <?php endif; ?>

                        </tbody>

                    </table>

                </div>

                <p style="margin-top:18px; color:#64748b; font-size:13px;">
                    El precio mostrado es de referencia. El valor definitivo
                    y la ganancia se calculan para cada viaje según sus
                    servicios, costos y pasajeros.
                </p>

            </div>

        </section>

    </main>

</div>

</body>
</html>

<?php

$stmt->close();
$conexion->close();

?>
