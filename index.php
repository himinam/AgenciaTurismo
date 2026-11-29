
<?php

require_once "includes/seguridad.php";
require_once "conexion.php";

verificar_sesion();

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

/* =========================================
   DATOS DEL USUARIO
========================================= */

$nombre = $_SESSION["nombre"] ?? "Usuario";
$rol = $_SESSION["rol"] ?? "empleado";

$inicial = strtoupper(substr($nombre, 0, 1));

/* =========================================
   FORMATO DE DINERO
========================================= */

function dinero($valor) {
    return "$" . number_format((float)$valor, 0, ",", ".");
}

/* =========================================
   ESTADÍSTICAS GENERALES
========================================= */

$sql_estadisticas = "
    SELECT
        (SELECT COUNT(*)
         FROM viajes) AS total_viajes,

        (SELECT COUNT(*)
         FROM viajes
         WHERE estado = 'en_curso') AS viajes_en_curso,

        (SELECT COALESCE(SUM(pp.valor), 0)
         FROM pagos_pasajeros pp
         INNER JOIN pasajeros p
            ON p.id = pp.pasajero_id
         WHERE p.estado = 'inscrito') AS ingresos_recibidos,

        (SELECT COALESCE(SUM(g.valor_total), 0)
         FROM gastos_viaje g
         INNER JOIN viajes v
            ON v.id = g.viaje_id
         WHERE v.estado <> 'cancelado') AS total_gastos,

        (SELECT COALESCE(SUM(p.precio_venta), 0)
         FROM pasajeros p
         INNER JOIN viajes v
            ON v.id = p.viaje_id
         WHERE p.estado = 'inscrito'
           AND v.estado <> 'cancelado') AS total_ventas
";

$resultado_estadisticas = $conexion->query($sql_estadisticas);
$estadisticas = $resultado_estadisticas->fetch_assoc();

$total_viajes = (int)$estadisticas["total_viajes"];
$viajes_en_curso = (int)$estadisticas["viajes_en_curso"];

$ingresos_recibidos = (float)$estadisticas["ingresos_recibidos"];
$total_gastos = (float)$estadisticas["total_gastos"];
$total_ventas = (float)$estadisticas["total_ventas"];

$ganancia_proyectada = $total_ventas - $total_gastos;

/* =========================================
   VIAJES RECIENTES
========================================= */

$sql_viajes = "
    SELECT
        v.id,
        v.destino,
        v.fecha_salida,
        v.modalidad,
        v.estado,

        (
            SELECT COUNT(*)
            FROM pasajeros p
            WHERE p.viaje_id = v.id
              AND p.estado = 'inscrito'
        ) AS total_pasajeros

    FROM viajes v
    ORDER BY v.fecha_creacion DESC, v.id DESC
    LIMIT 5
";

$resultado_viajes = $conexion->query($sql_viajes);

/* =========================================
   NOMBRE DE LOS ESTADOS
========================================= */

function nombreEstado($estado) {

    $estados = [
        "planeado" => "Planeado",
        "abierto" => "Abierto",
        "en_curso" => "En curso",
        "finalizado" => "Finalizado",
        "cancelado" => "Cancelado"
    ];

    return $estados[$estado] ?? ucfirst($estado);
}

?>

<!DOCTYPE html>
<html lang="es">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Panel principal | Agencia Turismo</title>

<link rel="stylesheet" href="assets/css/estilos.css">

<style>

.estado-dashboard {
    display: inline-block;
    padding: 5px 9px;
    border-radius: 15px;
    font-size: 11px;
    font-weight: 600;
    background: #e2e8f0;
    color: #334155;
}

.estado-planeado {
    background: #fef3c7;
    color: #92400e;
}

.estado-abierto {
    background: #dcfce7;
    color: #166534;
}

.estado-en_curso {
    background: #dbeafe;
    color: #1d4ed8;
}

.estado-finalizado {
    background: #ede9fe;
    color: #6d28d9;
}

.estado-cancelado {
    background: #fee2e2;
    color: #991b1b;
}

.tarjeta h2 {
    font-size: 23px;
}

.seccion-cabecera a {
    text-decoration: none;
}

.tabla-contenedor {
    overflow-x: auto;
}

.tabla-contenedor table {
    min-width: 650px;
    width: 100%;
}

.acciones-dashboard {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
}

.acciones-dashboard a {
    color: #2563eb;
    text-decoration: none;
    font-size: 12px;
    font-weight: 600;
}

</style>

</head>

<body>

<div class="contenedor">

    <?php require "includes/sidebar.php"; ?>

    <main class="contenido">

        <header class="topbar">

            <h3>Panel administrativo</h3>

            <div class="usuario-info">

                <div class="avatar">
                    <?= htmlspecialchars($inicial) ?>
                </div>

                <div>

                    <strong>
                        <?= htmlspecialchars($nombre) ?>
                    </strong>

                    <small>
                        <?= htmlspecialchars(ucfirst($rol)) ?>
                    </small>

                </div>

            </div>

        </header>

        <section class="bienvenida">

            <h1>
                ¡Bienvenido, <?= htmlspecialchars($nombre) ?>!
            </h1>

            <p>
                Aquí puedes administrar los viajes, pasajeros y movimientos
                financieros de tu agencia.
            </p>

        </section>

        <!-- ESTADÍSTICAS -->

        <section class="estadisticas">

            <div class="tarjeta">

                <div class="icono azul">✈</div>

                <p>Total de viajes</p>

                <h2>
                    <?= number_format($total_viajes) ?>
                </h2>

                <small>
                    <?= $viajes_en_curso ?> viajes en curso
                </small>

            </div>

            <div class="tarjeta">

                <div class="icono verde">💰</div>

                <p>Ingresos recibidos</p>

                <h2>
                    <?= dinero($ingresos_recibidos) ?>
                </h2>

                <small>
                    Pagos registrados de pasajeros
                </small>

            </div>

            <div class="tarjeta">

                <div class="icono naranja">🧾</div>

                <p>Total de gastos</p>

                <h2>
                    <?= dinero($total_gastos) ?>
                </h2>

                <small>
                    Gastos de viajes no cancelados
                </small>

            </div>

            <div class="tarjeta">

                <div class="icono morado">📈</div>

                <p>Ganancia proyectada</p>

                <h2 style="color: <?= $ganancia_proyectada >= 0 ? '#15803d' : '#dc2626' ?>">
                    <?= dinero($ganancia_proyectada) ?>
                </h2>

                <small>
                    Total vendido menos gastos
                </small>

            </div>

        </section>

        <!-- VIAJES RECIENTES -->

        <section class="seccion">

            <div class="seccion-cabecera">

                <h3>Viajes recientes</h3>

                <a href="modulos/viajes/listar.php">
                    Ver todos
                </a>

            </div>

            <div class="tabla-contenedor">

                <table>

                    <thead>

                        <tr>
                            <th>DESTINO</th>
                            <th>FECHA</th>
                            <th>MODALIDAD</th>
                            <th>PASAJEROS</th>
                            <th>ESTADO</th>
                            <th>ACCIONES</th>
                        </tr>

                    </thead>

                    <tbody>

                    <?php if ($resultado_viajes->num_rows > 0): ?>

                        <?php while ($viaje = $resultado_viajes->fetch_assoc()): ?>

                            <tr>

                                <td>
                                    <strong>
                                        <?= htmlspecialchars($viaje["destino"]) ?>
                                    </strong>
                                </td>

                                <td>
                                    <?= date("d/m/Y", strtotime($viaje["fecha_salida"])) ?>
                                </td>

                                <td>
                                    <?= htmlspecialchars($viaje["modalidad"] ?? "No definida") ?>
                                </td>

                                <td>
                                    <?= (int)$viaje["total_pasajeros"] ?>
                                </td>

                                <td>

                                    <span class="estado-dashboard estado-<?= htmlspecialchars($viaje["estado"]) ?>">
                                        <?= htmlspecialchars(nombreEstado($viaje["estado"])) ?>
                                    </span>

                                </td>

                                <td>

                                    <div class="acciones-dashboard">

                                        <a href="modulos/viajes/finanzas.php?viaje_id=<?= (int)$viaje["id"] ?>">
                                            Ver finanzas
                                        </a>

                                    </div>

                                </td>

                            </tr>

                        <?php endwhile; ?>

                    <?php else: ?>

                        <tr>

                            <td colspan="6" style="text-align:center;padding:35px;color:#94a3b8">
                                Todavía no hay viajes registrados.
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
