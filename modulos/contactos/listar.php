
<?php

require_once __DIR__ . "/../../includes/seguridad.php";
require_once __DIR__ . "/../../conexion.php";

verificar_sesion();

/* =========================================
   VALIDAR CIUDAD
========================================= */

$ciudad_id = filter_input(INPUT_GET, "ciudad_id", FILTER_VALIDATE_INT);

if (!$ciudad_id || $ciudad_id <= 0) {
    header("Location: ../ciudades/listar.php");
    exit;
}

$stmt = $conexion->prepare("
    SELECT id, nombre, departamento
    FROM ciudades
    WHERE id = ?
    LIMIT 1
");

$stmt->bind_param("i", $ciudad_id);
$stmt->execute();

$ciudad = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$ciudad) {
    header("Location: ../ciudades/listar.php");
    exit;
}

/* =========================================
   BUSCAR CONTACTOS
========================================= */

$busqueda = trim($_GET["buscar"] ?? "");

$sql = "
    SELECT id, nombre, telefono, whatsapp, correo
    FROM contactos_ciudad
    WHERE ciudad_id = ?
";

$tipos = "i";
$parametros = [$ciudad_id];

if ($busqueda !== "") {

    $sql .= "
        AND (
            nombre LIKE ?
            OR telefono LIKE ?
            OR whatsapp LIKE ?
            OR correo LIKE ?
        )
    ";

    $buscar = "%" . $busqueda . "%";

    $tipos .= "ssss";

    for ($i = 0; $i < 4; $i++) {
        $parametros[] = $buscar;
    }
}

$sql .= " ORDER BY nombre ASC";

$stmt = $conexion->prepare($sql);
$stmt->bind_param($tipos, ...$parametros);
$stmt->execute();

$resultado = $stmt->get_result();

$contactos = [];

while ($fila = $resultado->fetch_assoc()) {
    $contactos[] = $fila;
}

$stmt->close();

?>

<!DOCTYPE html>
<html lang="es">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Contactos | Agencia de Turismo</title>

    <link rel="stylesheet" href="../../assets/css/estilos.css">

   
<style>
    .contenido-principal {
        min-width: 0;
        width: calc(100% - 260px);
        margin-left: 260px;
        box-sizing: border-box;
        overflow-x: hidden;
    }

    .contenido-contactos {
        width: 100%;
        max-width: 1400px;
        margin: 0 auto;
        padding: 30px;
        box-sizing: border-box;
    }

    .encabezado-contactos {
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 15px;
        margin-bottom: 25px;
    }

    .encabezado-contactos h1 {
        margin: 0 0 7px;
        color: #1e293b;
        font-size: 25px;
    }

    .encabezado-contactos p {
        margin: 0;
        color: #64748b;
        font-size: 14px;
    }

    .acciones-contactos {
        display: flex;
        gap: 10px;
        flex-wrap: wrap;
    }

    .btn-contacto {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        padding: 11px 16px;
        border-radius: 8px;
        text-decoration: none;
        font-size: 14px;
        font-weight: 600;
        white-space: nowrap;
    }

    .btn-nuevo {
        background: #2563eb;
        color: white;
    }

    .btn-volver {
        background: #e2e8f0;
        color: #334155;
    }

    .busqueda-contactos {
        display: flex;
        gap: 10px;
        width: 100%;
        margin-bottom: 20px;
        box-sizing: border-box;
    }

    .busqueda-contactos input {
        flex: 1;
        min-width: 0;
        padding: 12px;
        border: 1px solid #dbe2ea;
        border-radius: 8px;
        box-sizing: border-box;
    }

    .busqueda-contactos button {
        padding: 11px 20px;
        border: none;
        border-radius: 8px;
        background: #2563eb;
        color: white;
        cursor: pointer;
        white-space: nowrap;
    }

    .tabla-contenedor {
        width: 100%;
        max-width: 100%;
        overflow-x: auto;
        background: white;
        border: 1px solid #e5eaf1;
        border-radius: 12px;
        box-sizing: border-box;
    }

    .tabla-contactos {
        width: 100%;
        min-width: 700px;
        border-collapse: collapse;
    }

    .tabla-contactos th,
    .tabla-contactos td {
        padding: 14px 12px;
        border-bottom: 1px solid #edf0f4;
        text-align: left;
        font-size: 13px;
        overflow-wrap: anywhere;
    }

    .tabla-contactos th {
        background: #f8fafc;
        color: #64748b;
        white-space: nowrap;
    }

    .tabla-contactos td {
        color: #475569;
    }

    .nombre-contacto {
        color: #1e293b;
        font-weight: 600;
    }

    .btn-editar,
    .btn-eliminar {
        display: inline-block;
        padding: 7px 10px;
        margin: 2px;
        border-radius: 6px;
        text-decoration: none;
        font-weight: 600;
        white-space: nowrap;
    }

    .btn-editar {
        background: #eff6ff;
        color: #1d4ed8;
    }

    .btn-eliminar {
        background: #fee2e2;
        color: #991b1b;
    }

    .sin-resultados {
        padding: 30px !important;
        text-align: center !important;
        color: #64748b !important;
    }

    @media (max-width: 900px) {
        .contenido-principal {
            width: 100%;
            margin-left: 0;
        }

        .contenido-contactos {
            padding: 22px 16px;
        }
    }

    @media (max-width: 600px) {
        .contenido-contactos {
            padding: 18px 12px;
        }

        .encabezado-contactos {
            align-items: flex-start;
        }

        .acciones-contactos {
            width: 100%;
        }

        .busqueda-contactos {
            flex-direction: column;
        }

        .busqueda-contactos button {
            width: 100%;
        }
    }
</style>


</head>

<body>

<?php require_once __DIR__ . "/../../includes/sidebar.php"; ?>

<main class="contenido-principal">

    <div class="contenido-contactos">

        <div class="encabezado-contactos">

            <div>
                <h1>Contactos de <?= htmlspecialchars($ciudad["nombre"]) ?></h1>

                <p>
                    <?= htmlspecialchars($ciudad["departamento"] ?? "") ?>
                </p>
            </div>

            <div class="acciones-contactos">

                <a href="../ciudades/listar.php" class="btn-contacto btn-volver">
                    Volver
                </a>

                <a
                    href="registrar.php?ciudad_id=<?= $ciudad_id ?>"
                    class="btn-contacto btn-nuevo"
                >
                    + Nuevo contacto
                </a>

            </div>

        </div>

        <form method="GET" class="busqueda-contactos">

            <input type="hidden" name="ciudad_id" value="<?= $ciudad_id ?>">

            <input
                type="text"
                name="buscar"
                placeholder="Buscar por nombre, teléfono o correo..."
                value="<?= htmlspecialchars($busqueda) ?>"
            >

            <button type="submit">Buscar</button>

        </form>

        <div class="tabla-contenedor">

            <table class="tabla-contactos">

                <thead>
                    <tr>
                        <th>Nombre</th>
                        <th>Teléfono</th>
                        <th>WhatsApp</th>
                        <th>Correo</th>
                        <th>Acciones</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if (count($contactos) > 0): ?>

                        <?php foreach ($contactos as $contacto): ?>

                            <tr>

                                <td class="nombre-contacto">
                                    <?= htmlspecialchars($contacto["nombre"]) ?>
                                </td>

                                <td>
                                    <?= htmlspecialchars($contacto["telefono"] ?: "—") ?>
                                </td>

                                <td>
                                    <?= htmlspecialchars($contacto["whatsapp"] ?: "—") ?>
                                </td>

                                <td>
                                    <?= htmlspecialchars($contacto["correo"] ?: "—") ?>
                                </td>

                                <td>

                                    <a
                                        href="editar.php?id=<?= (int)$contacto["id"] ?>"
                                        class="btn-editar"
                                    >
                                        Editar
                                    </a>

                                    <a
                                        href="eliminar.php?id=<?= (int)$contacto["id"] ?>"
                                        class="btn-eliminar"
                                        onclick="return confirm('¿Deseas eliminar este contacto?')"
                                    >
                                        Eliminar
                                    </a>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="5" class="sin-resultados">
                                No hay contactos registrados para esta ciudad.
                            </td>
                        </tr>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>

    </div>

</main>

</body>
</html>
