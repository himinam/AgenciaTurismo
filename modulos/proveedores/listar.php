
<?php
require_once __DIR__ . "/../../includes/seguridad.php";
require_once __DIR__ . "/../../conexion.php";

verificar_sesion();

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

/* =========================================
   MENSAJES
========================================= */

$mensaje = $_SESSION["mensaje_proveedor"] ?? "";
$tipo_mensaje = $_SESSION["tipo_mensaje_proveedor"] ?? "";

unset(
    $_SESSION["mensaje_proveedor"],
    $_SESSION["tipo_mensaje_proveedor"]
);

/* =========================================
   FILTROS PRINCIPALES
========================================= */

$ciudad_filtro = (int)($_GET["ciudad"] ?? 0);
$buscar = trim($_GET["buscar"] ?? "");

/* =========================================
   CONSULTAR CIUDADES
========================================= */

$ciudades = [];

$resultado_ciudades = $conexion->query("
    SELECT id, nombre, departamento
    FROM ciudades
    ORDER BY nombre ASC
");

while ($fila = $resultado_ciudades->fetch_assoc()) {
    $ciudades[] = $fila;
}

$resultado_ciudades->free();

/* =========================================
   CONSULTAR PROVEEDORES
   SOLO CUANDO SE SELECCIONA UNA CIUDAD
========================================= */

$proveedores = null;
$total_proveedores = 0;
$stmt = null;

if ($ciudad_filtro > 0) {

    $sql = "
        SELECT
            p.id,
            p.nombre,
            p.tipo,
            p.telefono,
            p.correo,
            p.estado,

            COALESCE(
                GROUP_CONCAT(
                    DISTINCT c.nombre
                    ORDER BY c.nombre
                    SEPARATOR ', '
                ),
                ''
            ) AS ciudades

        FROM proveedores p

        INNER JOIN proveedor_ciudad pc_filtro
            ON pc_filtro.proveedor_id = p.id
            AND pc_filtro.ciudad_id = ?

        LEFT JOIN proveedor_ciudad pc
            ON pc.proveedor_id = p.id

        LEFT JOIN ciudades c
            ON c.id = pc.ciudad_id

        WHERE 1 = 1
    ";

    $tipos_parametros = "i";
    $parametros = [$ciudad_filtro];

    if ($buscar !== "") {

        $sql .= "
            AND (
                p.nombre LIKE ?
                OR p.tipo LIKE ?
                OR p.telefono LIKE ?
                OR p.correo LIKE ?
            )
        ";

        $busqueda = "%" . $buscar . "%";

        $tipos_parametros .= "ssss";

        $parametros[] = $busqueda;
        $parametros[] = $busqueda;
        $parametros[] = $busqueda;
        $parametros[] = $busqueda;
    }

    $sql .= "
        GROUP BY
            p.id,
            p.nombre,
            p.tipo,
            p.telefono,
            p.correo,
            p.estado

        ORDER BY
            p.estado DESC,
            p.nombre ASC
    ";

    $stmt = $conexion->prepare($sql);
    $stmt->bind_param($tipos_parametros, ...$parametros);
    $stmt->execute();

    $proveedores = $stmt->get_result();
    $total_proveedores = $proveedores->num_rows;
}

/* =========================================
   NOMBRE DE LA CIUDAD SELECCIONADA
========================================= */

$nombre_ciudad = "";

foreach ($ciudades as $ciudad) {

    if ((int)$ciudad["id"] === $ciudad_filtro) {

        $nombre_ciudad = $ciudad["nombre"];

        if (!empty($ciudad["departamento"])) {
            $nombre_ciudad .= " - " . $ciudad["departamento"];
        }

        break;
    }
}

?>

<!DOCTYPE html>
<html lang="es">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Proveedores | Agencia Turismo</title>

    <link rel="stylesheet" href="../../assets/css/estilos.css">

    <style>

        .contenido-proveedores {
            width: 100%;
            max-width: 1450px;
            margin: 0 auto;
            padding: 28px;
            box-sizing: border-box;
            min-width: 0;
        }

        /* ENCABEZADO */

        .encabezado-proveedores {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
            margin-bottom: 25px;
        }

        .encabezado-proveedores h2 {
            margin: 0 0 7px;
            color: #10213b;
            font-size: 25px;
        }

        .encabezado-proveedores p {
            margin: 0;
            color: #64748b;
            font-size: 14px;
        }

        .acciones-encabezado {
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 9px;
        }

        /* BOTONES */

        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 10px 14px;
            border: none;
            border-radius: 7px;
            text-decoration: none;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            white-space: nowrap;
            transition: .2s;
        }

        .btn:hover {
            opacity: .88;
            transform: translateY(-1px);
        }

        .btn-principal {
            background: #10213b;
            color: white;
        }

        .btn-historial {
            background: #e0edff;
            color: #1d4ed8;
            border: 1px solid #bfdbfe;
        }

        .btn-cotizar {
            background: #e0edff;
            color: #1d4ed8;
        }

        .btn-editar {
            background: #f1f5f9;
            color: #334155;
        }

        .btn-desactivar {
            background: #fee2e2;
            color: #991b1b;
        }

        .btn-activar {
            background: #dcfce7;
            color: #166534;
        }

        /* MENSAJES */

        .mensaje {
            padding: 13px 16px;
            margin-bottom: 20px;
            border-radius: 8px;
            font-size: 14px;
        }

        .mensaje.success {
            background: #dcfce7;
            color: #166534;
        }

        .mensaje.error {
            background: #fee2e2;
            color: #991b1b;
        }

        /* SELECCIÓN DE CIUDAD */

        .selector-ciudad {
            padding: 23px;
            margin-bottom: 22px;
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            box-shadow: 0 3px 12px rgba(15, 23, 42, .04);
        }

        .selector-ciudad h3 {
            margin: 0 0 7px;
            color: #10213b;
            font-size: 17px;
        }

        .selector-ciudad p {
            margin: 0 0 17px;
            color: #64748b;
            font-size: 13px;
        }

        .form-ciudad {
            display: flex;
            align-items: end;
            gap: 12px;
            flex-wrap: wrap;
        }

        .campo-ciudad {
            flex: 1;
            min-width: 230px;
        }

        .campo-ciudad label {
            display: block;
            margin-bottom: 7px;
            color: #334155;
            font-size: 13px;
            font-weight: 600;
        }

        .campo-ciudad select,
        .campo-busqueda input {
            width: 100%;
            min-height: 43px;
            padding: 10px 12px;
            box-sizing: border-box;
            border: 1px solid #dce2ea;
            border-radius: 7px;
            background: #fff;
            color: #334155;
            font-size: 14px;
        }

        .btn-seleccionar {
            min-height: 43px;
            background: #2563eb;
            color: white;
        }

        /* BARRA DE PROVEEDORES */

        .barra-proveedores {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
            margin-bottom: 16px;
        }

        .titulo-listado h3 {
            margin: 0 0 5px;
            color: #10213b;
            font-size: 18px;
        }

        .titulo-listado p {
            margin: 0;
            color: #64748b;
            font-size: 13px;
        }

        .contador-proveedores {
            display: inline-flex;
            align-items: center;
            padding: 7px 12px;
            border-radius: 20px;
            background: #e0edff;
            color: #1d4ed8;
            font-size: 12px;
            font-weight: 700;
        }

        /* BUSCADOR */

        .buscador-proveedores {
            display: flex;
            align-items: center;
            gap: 9px;
            width: 100%;
            max-width: 430px;
        }

        .campo-busqueda {
            flex: 1;
            min-width: 0;
        }

        .btn-buscar {
            background: #10213b;
            color: white;
        }

        .btn-limpiar {
            background: #f1f5f9;
            color: #334155;
        }

        /* TABLA */

        .tabla-contenedor {
            width: 100%;
            overflow-x: auto;
            background: white;
            border: 1px solid #e5eaf0;
            border-radius: 10px;
            box-sizing: border-box;
        }

        .tabla-contenedor table {
            width: 100%;
            min-width: 850px;
            border-collapse: collapse;
        }

        .tabla-contenedor th {
            padding: 14px 13px;
            background: #f8fafc;
            color: #475569;
            font-size: 12px;
            text-align: left;
            white-space: nowrap;
            border-bottom: 1px solid #e2e8f0;
        }

        .tabla-contenedor td {
            padding: 15px 13px;
            border-bottom: 1px solid #edf0f4;
            color: #475569;
            font-size: 13px;
            vertical-align: middle;
        }

        .tabla-contenedor tbody tr:hover {
            background: #fafcff;
        }

        .tabla-contenedor tbody tr:last-child td {
            border-bottom: none;
        }

        .nombre-proveedor {
            display: block;
            color: #10213b;
            font-weight: 700;
            margin-bottom: 4px;
        }

        .tipo-proveedor {
            color: #64748b;
            font-size: 12px;
        }

        /* ESTADOS */

        .estado-proveedor {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 700;
        }

        .estado-activo {
            background: #dcfce7;
            color: #15803d;
        }

        .estado-inactivo {
            background: #fee2e2;
            color: #b91c1c;
        }

        /* ACCIONES */

        .acciones {
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 7px;
        }

        .acciones form {
            margin: 0;
        }

        .acciones button,
        .acciones a {
            font-size: 12px;
            padding: 9px 11px;
        }

        /* SIN RESULTADOS */

        .sin-registros {
            padding: 45px 20px !important;
            text-align: center;
            color: #64748b !important;
        }

        .sin-registros strong {
            display: block;
            margin-bottom: 8px;
            color: #334155;
            font-size: 15px;
        }

        .sin-ciudad {
            padding: 45px 20px;
            text-align: center;
            background: #fff;
            border: 1px dashed #cbd5e1;
            border-radius: 10px;
        }

        .sin-ciudad h3 {
            margin: 0 0 8px;
            color: #10213b;
            font-size: 17px;
        }

        .sin-ciudad p {
            margin: 0;
            color: #64748b;
            font-size: 13px;
        }

        @media (max-width: 700px) {

            .contenido-proveedores {
                padding: 20px 14px;
            }

            .encabezado-proveedores {
                align-items: stretch;
                flex-direction: column;
            }

            .acciones-encabezado {
                width: 100%;
                flex-direction: column;
                align-items: stretch;
            }

            .acciones-encabezado a {
                width: 100%;
                box-sizing: border-box;
            }

            .selector-ciudad {
                padding: 18px;
            }

            .form-ciudad {
                flex-direction: column;
                align-items: stretch;
            }

            .campo-ciudad {
                width: 100%;
            }

            .form-ciudad button {
                width: 100%;
            }

            .barra-proveedores {
                align-items: stretch;
                flex-direction: column;
            }

            .buscador-proveedores {
                max-width: none;
            }

        }

    </style>

</head>

<body>

<div class="contenedor">

    <?php require_once __DIR__ . "/../../includes/sidebar.php"; ?>

    <main class="contenido">

        <div class="contenido-proveedores">

            <!-- ENCABEZADO -->

            <div class="encabezado-proveedores">

                <div>
                    <h2>Proveedores</h2>

                    <p>
                        Selecciona una ciudad para consultar sus proveedores y gestionar sus servicios.
                    </p>
                </div>

                <div class="acciones-encabezado">

                    <?php if ($ciudad_filtro > 0 && $nombre_ciudad !== ""): ?>

                        <a
                            href="../cotizaciones/listar.php?ciudad=<?php echo $ciudad_filtro; ?>"
                            class="btn btn-historial"
                        >
                            Historial de cotizaciones
                        </a>

                    <?php endif; ?>

                    <a href="registrar.php" class="btn btn-principal">
                        + Nuevo proveedor
                    </a>

                </div>

            </div>

            <!-- MENSAJES -->

            <?php if ($mensaje !== ""): ?>

                <div class="mensaje <?php echo $tipo_mensaje === "success" ? "success" : "error"; ?>">
                    <?php echo htmlspecialchars($mensaje, ENT_QUOTES, "UTF-8"); ?>
                </div>

            <?php endif; ?>

            <!-- SELECCIONAR CIUDAD -->

            <section class="selector-ciudad">

                <h3>¿En qué ciudad necesitas consultar proveedores?</h3>

                <p>
                    Selecciona una ciudad y aparecerán los proveedores que trabajan en ese destino.
                </p>

                <form method="GET" class="form-ciudad">

                    <div class="campo-ciudad">

                        <label for="ciudad">
                            Ciudad
                        </label>

                        <select name="ciudad" id="ciudad" required>

                            <option value="">
                                Selecciona una ciudad
                            </option>

                            <?php foreach ($ciudades as $ciudad): ?>

                                <option
                                    value="<?php echo (int)$ciudad["id"]; ?>"
                                    <?php echo $ciudad_filtro === (int)$ciudad["id"] ? "selected" : ""; ?>
                                >

                                    <?php
                                    echo htmlspecialchars($ciudad["nombre"], ENT_QUOTES, "UTF-8");

                                    if (!empty($ciudad["departamento"])) {
                                        echo " - " . htmlspecialchars($ciudad["departamento"], ENT_QUOTES, "UTF-8");
                                    }
                                    ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    <button type="submit" class="btn btn-seleccionar">
                        Consultar proveedores
                    </button>

                </form>

            </section>

            <!-- RESULTADOS -->

            <?php if ($ciudad_filtro <= 0): ?>

                <div class="sin-ciudad">

                    <h3>Selecciona una ciudad para comenzar</h3>

                    <p>
                        Aquí aparecerá el listado de proveedores disponibles para la ciudad seleccionada.
                    </p>

                </div>

            <?php else: ?>

                <div class="barra-proveedores">

                    <div class="titulo-listado">

                        <h3>
                            Proveedores de <?php echo htmlspecialchars($nombre_ciudad, ENT_QUOTES, "UTF-8"); ?>
                        </h3>

                        <p>
                            Consulta sus datos y accede a sus servicios para preparar cotizaciones.
                        </p>

                    </div>

                    <span class="contador-proveedores">
                        <?php echo $total_proveedores; ?>
                        <?php echo $total_proveedores === 1 ? " proveedor" : " proveedores"; ?>
                    </span>

                </div>

                <!-- BUSCAR DENTRO DE LA CIUDAD -->

                <form method="GET" class="barra-proveedores">

                    <input
                        type="hidden"
                        name="ciudad"
                        value="<?php echo $ciudad_filtro; ?>"
                    >

                    <div class="buscador-proveedores">

                        <div class="campo-busqueda">

                            <input
                                type="text"
                                name="buscar"
                                placeholder="Buscar proveedor por nombre, tipo o teléfono..."
                                value="<?php echo htmlspecialchars($buscar, ENT_QUOTES, "UTF-8"); ?>"
                            >

                        </div>

                        <button type="submit" class="btn btn-buscar">
                            Buscar
                        </button>

                        <?php if ($buscar !== ""): ?>

                            <a
                                href="listar.php?ciudad=<?php echo $ciudad_filtro; ?>"
                                class="btn btn-limpiar"
                            >
                                Limpiar
                            </a>

                        <?php endif; ?>

                    </div>

                </form>

                <!-- TABLA DE PROVEEDORES -->

                <div class="tabla-contenedor">

                    <table>

                        <thead>

                            <tr>
                                <th>#</th>
                                <th>Proveedor</th>
                                <th>Teléfono</th>
                                <th>Correo</th>
                                <th>Estado</th>
                                <th>Acciones</th>
                            </tr>

                        </thead>

                        <tbody>

                            <?php if ($proveedores && $proveedores->num_rows > 0): ?>

                                <?php $numero = 1; ?>

                                <?php while ($p = $proveedores->fetch_assoc()): ?>

                                    <tr>

                                        <td>
                                            <?php echo $numero++; ?>
                                        </td>

                                        <td>

                                            <span class="nombre-proveedor">
                                                <?php echo htmlspecialchars($p["nombre"], ENT_QUOTES, "UTF-8"); ?>
                                            </span>

                                            <span class="tipo-proveedor">
                                                <?php echo htmlspecialchars($p["tipo"] ?: "Sin tipo", ENT_QUOTES, "UTF-8"); ?>
                                            </span>

                                        </td>

                                        <td>
                                            <?php echo htmlspecialchars($p["telefono"] ?: "-", ENT_QUOTES, "UTF-8"); ?>
                                        </td>

                                        <td>
                                            <?php echo htmlspecialchars($p["correo"] ?: "-", ENT_QUOTES, "UTF-8"); ?>
                                        </td>

                                        <td>

                                            <?php if ((int)$p["estado"] === 1): ?>

                                                <span class="estado-proveedor estado-activo">
                                                    Activo
                                                </span>

                                            <?php else: ?>

                                                <span class="estado-proveedor estado-inactivo">
                                                    Inactivo
                                                </span>

                                            <?php endif; ?>

                                        </td>

                                        <td>

                                            <div class="acciones">

                                                <a
                                                    href="servicios.php?proveedor_id=<?php echo (int)$p["id"]; ?>"
                                                    class="btn btn-cotizar"
                                                >
                                                    Ver servicios / Cotizar
                                                </a>

                                                <a
                                                    href="editar.php?id=<?php echo (int)$p["id"]; ?>"
                                                    class="btn btn-editar"
                                                >
                                                    Editar
                                                </a>

                                                <form
                                                    method="POST"
                                                    action="cambiar_estado.php"
                                                    onsubmit="return confirm('¿Deseas cambiar el estado de este proveedor?');"
                                                >

                                                    <input
                                                        type="hidden"
                                                        name="id"
                                                        value="<?php echo (int)$p["id"]; ?>"
                                                    >

                                                    <button
                                                        type="submit"
                                                        class="btn <?php echo (int)$p["estado"] === 1 ? "btn-desactivar" : "btn-activar"; ?>"
                                                    >

                                                        <?php
                                                        echo (int)$p["estado"] === 1
                                                            ? "Desactivar"
                                                            : "Activar";
                                                        ?>

                                                    </button>

                                                </form>

                                            </div>

                                        </td>

                                    </tr>

                                <?php endwhile; ?>

                            <?php else: ?>

                                <tr>

                                    <td colspan="6" class="sin-registros">

                                        <strong>No hay proveedores para mostrar</strong>

                                        <?php if ($buscar !== ""): ?>

                                            No encontramos proveedores que coincidan con tu búsqueda.

                                        <?php else: ?>

                                            Todavía no hay proveedores asociados a esta ciudad.

                                        <?php endif; ?>

                                    </td>

                                </tr>

                            <?php endif; ?>

                        </tbody>

                    </table>

                </div>

            <?php endif; ?>

        </div>

    </main>

</div>

</body>

</html>

<?php

if (isset($stmt)) {
    $stmt->close();
}

$conexion->close();

?>
