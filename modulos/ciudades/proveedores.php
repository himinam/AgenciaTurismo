
<?php

require_once __DIR__ . "/../../includes/seguridad.php";
require_once __DIR__ . "/../../conexion.php";

verificar_sesion();

$ciudad_id = (int)($_GET["id"] ?? 0);

if ($ciudad_id <= 0) {
    die("Ciudad no válida.");
}

/* CONSULTAR CIUDAD */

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

/* CONSULTAR PROVEEDORES */

$stmt = $conexion->prepare("
    SELECT
        p.id,
        p.nombre,
        p.tipo,
        p.telefono,
        p.correo,
        p.estado
    FROM proveedor_ciudad pc
    INNER JOIN proveedores p ON p.id = pc.proveedor_id
    WHERE pc.ciudad_id = ?
    ORDER BY p.nombre ASC
");

$stmt->bind_param("i", $ciudad_id);
$stmt->execute();

$resultado = $stmt->get_result();

$proveedores = [];
$activos = 0;
$inactivos = 0;

while ($fila = $resultado->fetch_assoc()) {

    $proveedores[] = $fila;

    $estado = strtolower((string)$fila["estado"]);

    if (in_array($estado, ["1", "activo"], true)) {
        $activos++;
    } else {
        $inactivos++;
    }
}

$stmt->close();

$total_proveedores = count($proveedores);

?>

<!DOCTYPE html>
<html lang="es">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Proveedores de <?= htmlspecialchars($ciudad["nombre"]) ?></title>

<link rel="stylesheet" href="../../assets/css/estilos.css">

<style>


.contenido-principal {
    width: calc(100% - 260px);
    margin-left: 260px;
    min-width: 0;
    box-sizing: border-box;
    overflow-x: hidden;
}

.contenido-proveedores {
    width: 100%;
    max-width: 1450px;
    min-width: 0;
    margin: 0 auto;
    padding: 25px;
    box-sizing: border-box;
}

.encabezado {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 15px;
    margin-bottom: 22px;
}

.encabezado h1 {
    margin: 0;
    color: #1e293b;
    font-size: 24px;
}

.btn-volver {
    display: inline-block;
    padding: 10px 15px;
    border-radius: 7px;
    background: #e2e8f0;
    color: #334155;
    text-decoration: none;
    font-size: 12px;
    font-weight: 600;
}

.resumen {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 14px;
    margin-bottom: 22px;
}

.tarjeta {
    min-width: 0;
    padding: 18px;
    background: white;
    border: 1px solid #e5eaf1;
    border-radius: 10px;
    box-sizing: border-box;
}

.tarjeta span {
    display: block;
    margin-bottom: 8px;
    color: #64748b;
    font-size: 12px;
}

.tarjeta strong {
    color: #1e293b;
    font-size: 23px;
}

.panel {
    width: 100%;
    min-width: 0;
    background: white;
    border: 1px solid #e5eaf1;
    border-radius: 10px;
    box-sizing: border-box;
}

.tabla-contenedor {
    width: 100%;
    min-width: 0;
    overflow-x: auto;
}

.tabla-contenedor table {
    width: 100%;
    min-width: 750px;
    border-collapse: collapse;
}

.tabla-contenedor th {
    padding: 13px 12px;
    background: #f8fafc;
    color: #64748b;
    text-align: left;
    font-size: 11px;
    white-space: nowrap;
}

.tabla-contenedor td {
    padding: 13px 12px;
    border-bottom: 1px solid #edf0f4;
    color: #475569;
    font-size: 12px;
}

.tabla-contenedor tr:last-child td {
    border-bottom: none;
}

.nombre {
    color: #1e293b;
    font-weight: 700;
}

.estado {
    display: inline-block;
    padding: 5px 9px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: 700;
    white-space: nowrap;
}

.estado.activo {
    background: #dcfce7;
    color: #166534;
}

.estado.inactivo {
    background: #fee2e2;
    color: #991b1b;
}

.btn-editar {
    display: inline-block;
    padding: 7px 10px;
    background: #eff6ff;
    color: #1d4ed8;
    border-radius: 6px;
    text-decoration: none;
    font-size: 11px;
    font-weight: 600;
    white-space: nowrap;
}

.vacio {
    padding: 35px 20px;
    text-align: center;
    color: #64748b;
}

.vacio strong {
    display: block;
    margin-bottom: 7px;
    color: #334155;
}

@media(max-width: 900px) {
    .contenido-principal {
        width: 100%;
        margin-left: 0;
    }

    .contenido-proveedores {
        padding: 20px;
    }

    .resumen {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media(max-width: 600px) {
    .contenido-proveedores {
        padding: 18px 12px;
    }

    .resumen {
        grid-template-columns: 1fr;
    }

    .encabezado {
        align-items: flex-start;
        flex-direction: column;
    }

    .btn-volver {
        text-align: center;
    }
}

@media print {
    .sidebar,
    .topbar,
    .btn-volver,
    .btn-editar {
        display: none !important;
    }
}

</style>

</head>

<body>

<?php require_once __DIR__ . "/../../includes/sidebar.php"; ?>

<main class="contenido-principal">

    <div class="contenido-proveedores">

        <div class="encabezado">

            <h1>
                Proveedores de <?= htmlspecialchars($ciudad["nombre"]) ?>
            </h1>

            <a href="listar.php" class="btn-volver">
                ← Volver a ciudades
            </a>

        </div>

        <section class="resumen">

            <article class="tarjeta">
                <span>Total de proveedores</span>
                <strong><?= $total_proveedores ?></strong>
            </article>

            <article class="tarjeta">
                <span>Proveedores activos</span>
                <strong><?= $activos ?></strong>
            </article>

            <article class="tarjeta">
                <span>Proveedores inactivos</span>
                <strong><?= $inactivos ?></strong>
            </article>

        </section>

        <section class="panel">

            <div class="tabla-contenedor">

                <table>

                    <thead>
                        <tr>
                            <th>Proveedor</th>
                            <th>Tipo</th>
                            <th>Teléfono</th>
                            <th>Correo</th>
                            <th>Estado</th>
                            <th>Acciones</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if ($total_proveedores > 0): ?>

                        <?php foreach ($proveedores as $proveedor): ?>

                            <?php
                                $estado = strtolower((string)$proveedor["estado"]);
                                $es_activo = in_array($estado, ["1", "activo"], true);
                            ?>

                            <tr>

                                <td>
                                    <span class="nombre">
                                        <?= htmlspecialchars($proveedor["nombre"]) ?>
                                    </span>
                                </td>

                                <td>
                                    <?= htmlspecialchars($proveedor["tipo"] ?? "—") ?>
                                </td>

                                <td>
                                    <?= htmlspecialchars($proveedor["telefono"] ?? "—") ?>
                                </td>

                                <td>
                                    <?= htmlspecialchars($proveedor["correo"] ?? "—") ?>
                                </td>

                                <td>
                                    <?php if ($es_activo): ?>
                                        <span class="estado activo">Activo</span>
                                    <?php else: ?>
                                        <span class="estado inactivo">Inactivo</span>
                                    <?php endif; ?>
                                </td>

                                <td>
                                    <a
                                        href="../proveedores/editar.php?id=<?= (int)$proveedor["id"] ?>"
                                        class="btn-editar"
                                    >
                                        Editar
                                    </a>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="6">
                                <div class="vacio">
                                    <strong>No hay proveedores asignados</strong>
                                    Todavía no hay proveedores asociados a esta ciudad.
                                </div>
                            </td>
                        </tr>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </section>

    </div>

</main>

</body>
</html>
