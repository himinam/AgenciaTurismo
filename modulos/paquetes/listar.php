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

$buscar = trim($_GET["buscar"] ?? "");
$ciudad_id = (int)($_GET["ciudad_id"] ?? 0);
$estado = trim($_GET["estado"] ?? "");

if (!in_array($estado, ["activo", "inactivo"], true)) {
    $estado = "";
}

/* CIUDADES */

$ciudades = [];

$resultado_ciudades = $conexion->query("
    SELECT id, nombre, departamento
    FROM ciudades
    ORDER BY nombre ASC
");

while ($fila = $resultado_ciudades->fetch_assoc()) {
    $ciudades[] = $fila;
}

/* PAQUETES */

$sql = "
    SELECT
        p.id,
        p.codigo,
        p.nombre,
        p.modalidad,
        p.duracion_dias,
        p.duracion_noches,
        p.precio_persona,
        p.estado,
        c.nombre AS ciudad
    FROM paquetes_turisticos p
    INNER JOIN ciudades c ON c.id = p.ciudad_id
    WHERE 1 = 1
";

$parametros = [];
$tipos = "";

if ($buscar !== "") {
    $sql .= "
        AND (
            p.codigo LIKE ?
            OR p.nombre LIKE ?
            OR c.nombre LIKE ?
        )
    ";

    $texto = "%" . $buscar . "%";

    $parametros[] = $texto;
    $parametros[] = $texto;
    $parametros[] = $texto;

    $tipos .= "sss";
}

if ($ciudad_id > 0) {
    $sql .= " AND p.ciudad_id = ?";
    $parametros[] = $ciudad_id;
    $tipos .= "i";
}

if ($estado !== "") {
    $sql .= " AND p.estado = ?";
    $parametros[] = $estado;
    $tipos .= "s";
}

$sql .= " ORDER BY p.fecha_creacion DESC, p.id DESC";

$stmt = $conexion->prepare($sql);

if (!empty($parametros)) {
    $stmt->bind_param($tipos, ...$parametros);
}

$stmt->execute();
$resultado = $stmt->get_result();
$paquetes = $resultado->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$eliminado = ($_GET["eliminado"] ?? "") === "1";
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Paquetes turísticos</title>
    <link rel="stylesheet" href="../../assets/css/estilos.css">

    <style>
        .contenido {
            flex: 1;
            min-width: 0;
            width: 100%;
            padding: 25px;
            box-sizing: border-box;
        }

        .encabezado-paquetes {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
            margin-bottom: 22px;
        }

        .encabezado-paquetes h1 {
            margin: 0 0 6px;
            color: #1e293b;
            font-size: 25px;
        }

        .encabezado-paquetes p {
            margin: 0;
            color: #64748b;
            font-size: 14px;
        }

        .btn-nuevo {
            display: inline-block;
            padding: 11px 17px;
            background: #2563eb;
            color: white;
            border-radius: 8px;
            text-decoration: none;
            font-weight: 600;
            font-size: 14px;
        }

        .filtros-paquetes {
            display: grid;
            grid-template-columns: minmax(180px, 1fr) minmax(160px, 220px) minmax(140px, 180px) auto auto;
            gap: 10px;
            margin-bottom: 20px;
            padding: 16px;
            background: white;
            border: 1px solid #e5e7eb;
            border-radius: 10px;
            box-sizing: border-box;
        }

        .filtros-paquetes input,
        .filtros-paquetes select {
            width: 100%;
            min-width: 0;
            padding: 11px;
            border: 1px solid #cbd5e1;
            border-radius: 7px;
            box-sizing: border-box;
            font-size: 14px;
        }

        .btn-filtrar,
        .btn-limpiar {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 11px 15px;
            border: none;
            border-radius: 7px;
            text-decoration: none;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            white-space: nowrap;
        }

        .btn-filtrar {
            background: #2563eb;
            color: white;
        }

        .btn-limpiar {
            background: #e2e8f0;
            color: #334155;
        }

        .mensaje-exito {
            background: #dcfce7;
            color: #166534;
            padding: 12px 15px;
            border-radius: 8px;
            margin-bottom: 18px;
        }

        .tabla-contenedor {
            width: 100%;
            min-width: 0;
            background: white;
            border: 1px solid #e5e7eb;
            border-radius: 10px;
            overflow: hidden;
        }

        .encabezado-tabla {
            padding: 16px 20px;
            border-bottom: 1px solid #e5e7eb;
        }

        .encabezado-tabla h2 {
            margin: 0;
            font-size: 17px;
            color: #1e293b;
        }

        .tabla-scroll {
            width: 100%;
            overflow-x: auto;
        }

        .tabla-paquetes {
            width: 100%;
            min-width: 850px;
            border-collapse: collapse;
        }

        .tabla-paquetes th,
        .tabla-paquetes td {
            padding: 13px 15px;
            text-align: left;
            border-bottom: 1px solid #edf0f4;
            font-size: 13px;
        }

        .tabla-paquetes th {
            background: #f8fafc;
            color: #64748b;
            font-size: 12px;
            text-transform: uppercase;
            white-space: nowrap;
        }

        .tabla-paquetes td {
            color: #475569;
        }

        .tabla-paquetes tbody tr:last-child td {
            border-bottom: none;
        }

        .codigo-paquete {
            font-weight: 600;
        }

        .nombre-paquete {
            font-weight: 700;
            color: #1e293b;
        }

        .precio-paquete {
            color: #166534;
            font-weight: 700;
            white-space: nowrap;
        }

        .estado-paquete {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
        }

        .estado-activo {
            background: #dcfce7;
            color: #166534;
        }

        .estado-inactivo {
            background: #fee2e2;
            color: #991b1b;
        }

        .acciones {
            display: flex;
            gap: 7px;
            flex-wrap: wrap;
        }

        .acciones a {
            display: inline-block;
            padding: 7px 10px;
            border-radius: 6px;
            text-decoration: none;
            font-size: 12px;
            font-weight: 600;
            white-space: nowrap;
        }

        .btn-ver {
            background: #eff6ff;
            color: #1d4ed8;
        }

        .btn-eliminar {
            background: #fee2e2;
            color: #b91c1c;
        }

        .sin-resultados {
            padding: 35px 15px !important;
            text-align: center !important;
            color: #64748b !important;
        }

        @media(max-width: 1000px) {
            .filtros-paquetes {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media(max-width: 650px) {
            .contenido {
                padding: 16px;
            }

            .encabezado-paquetes {
                align-items: stretch;
            }

            .btn-nuevo {
                text-align: center;
            }

            .filtros-paquetes {
                grid-template-columns: 1fr;
                padding: 13px;
            }

            .btn-filtrar,
            .btn-limpiar {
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

        <div class="encabezado-paquetes">
            <div>
                <h1>Paquetes turísticos</h1>
                <p>Administra los paquetes comerciales de cada destino.</p>
            </div>

            <a href="registrar.php" class="btn-nuevo">
                + Registrar paquete
            </a>
        </div>

        <?php if ($eliminado): ?>
            <div class="mensaje-exito">
                El paquete se eliminó correctamente.
            </div>
        <?php endif; ?>

        <form method="GET" class="filtros-paquetes">

            <input
                type="text"
                name="buscar"
                placeholder="Buscar paquete, código o destino..."
                value="<?= escapar($buscar) ?>"
            >

            <select name="ciudad_id">
                <option value="">Todas las ciudades</option>

                <?php foreach ($ciudades as $ciudad): ?>
                    <option
                        value="<?= (int)$ciudad["id"] ?>"
                        <?= $ciudad_id === (int)$ciudad["id"] ? "selected" : "" ?>
                    >
                        <?= escapar($ciudad["nombre"]) ?>
                        <?= $ciudad["departamento"] ? " - " . escapar($ciudad["departamento"]) : "" ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <select name="estado">
                <option value="">Todos los estados</option>
                <option value="activo" <?= $estado === "activo" ? "selected" : "" ?>>
                    Activos
                </option>
                <option value="inactivo" <?= $estado === "inactivo" ? "selected" : "" ?>>
                    Inactivos
                </option>
            </select>

            <button type="submit" class="btn-filtrar">Buscar</button>
            <a href="listar.php" class="btn-limpiar">Limpiar</a>
        </form>

        <div class="tabla-contenedor">

            <div class="encabezado-tabla">
                <h2>Paquetes registrados (<?= count($paquetes) ?>)</h2>
            </div>

            <div class="tabla-scroll">
                <table class="tabla-paquetes">
                    <thead>
                        <tr>
                            <th>Código</th>
                            <th>Paquete</th>
                            <th>Destino</th>
                            <th>Modalidad</th>
                            <th>Duración</th>
                            <th>Precio por persona</th>
                            <th>Estado</th>
                            <th>Acciones</th>
                        </tr>
                    </thead>

                    <tbody>
                        <?php if (empty($paquetes)): ?>
                            <tr>
                                <td colspan="8" class="sin-resultados">
                                    No hay paquetes turísticos registrados.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($paquetes as $paquete): ?>
                                <tr>
                                    <td>
                                        <span class="codigo-paquete">
                                            <?= escapar($paquete["codigo"]) ?>
                                        </span>
                                    </td>

                                    <td>
                                        <span class="nombre-paquete">
                                            <?= escapar($paquete["nombre"]) ?>
                                        </span>
                                    </td>

                                    <td><?= escapar($paquete["ciudad"]) ?></td>

                                    <td>
                                        <?= escapar($paquete["modalidad"] ?: "No definida") ?>
                                    </td>

                                    <td>
                                        <?= (int)$paquete["duracion_dias"] ?> días /
                                        <?= (int)$paquete["duracion_noches"] ?> noches
                                    </td>

                                    <td class="precio-paquete">
                                        <?= pesos($paquete["precio_persona"]) ?>
                                    </td>

                                    <td>
                                        <span class="estado-paquete estado-<?= escapar($paquete["estado"]) ?>">
                                            <?= ucfirst(escapar($paquete["estado"])) ?>
                                        </span>
                                    </td>

                                    <td>
                                        <div class="acciones">
                                            <a
                                                href="ver.php?id=<?= (int)$paquete["id"] ?>"
                                                class="btn-ver"
                                            >
                                                Ver
                                            </a>

                                            <a
                                                href="eliminar.php?id=<?= (int)$paquete["id"] ?>"
                                                class="btn-eliminar"
                                            >
                                                Eliminar
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

        </div>
    </main>
</div>
</body>
</html>