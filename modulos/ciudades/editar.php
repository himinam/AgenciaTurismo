
<?php

require_once __DIR__ . "/../../includes/seguridad.php";
require_once __DIR__ . "/../../conexion.php";

verificar_sesion();

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$error = "";

/* =========================================
   IDENTIFICAR CIUDAD
========================================= */

$id = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT);

if (!$id || $id <= 0) {
    header("Location: listar.php");
    exit;
}

/* =========================================
   CONSULTAR CIUDAD
========================================= */

$stmt = $conexion->prepare("
    SELECT
        id,
        nombre,
        departamento,
        estado
    FROM ciudades
    WHERE id = ?
    LIMIT 1
");

$stmt->bind_param("i", $id);
$stmt->execute();

$ciudad = $stmt->get_result()->fetch_assoc();

$stmt->close();

if (!$ciudad) {
    header("Location: listar.php");
    exit;
}

$nombre = $ciudad["nombre"];
$departamento = $ciudad["departamento"] ?? "";
$estado = $ciudad["estado"];

/* =========================================
   ACTUALIZAR CIUDAD
========================================= */

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $nombre = trim($_POST["nombre"] ?? "");
    $departamento = trim($_POST["departamento"] ?? "");
    $estado = $_POST["estado"] ?? "";

    if ($nombre === "") {

        $error = "El nombre de la ciudad es obligatorio.";

    } elseif (!in_array($estado, ["activa", "inactiva"], true)) {

        $error = "El estado seleccionado no es válido.";

    } else {

        /* EVITAR DUPLICADOS */

        $consulta = $conexion->prepare("
            SELECT id
            FROM ciudades
            WHERE UPPER(TRIM(nombre)) = UPPER(TRIM(?))
              AND UPPER(TRIM(COALESCE(departamento, ''))) =
                  UPPER(TRIM(COALESCE(?, '')))
              AND id <> ?
            LIMIT 1
        ");

        $consulta->bind_param(
            "ssi",
            $nombre,
            $departamento,
            $id
        );

        $consulta->execute();

        $existe = $consulta->get_result()->num_rows > 0;

        $consulta->close();

        if ($existe) {

            $error = "Ya existe otra ciudad con ese nombre y departamento.";

        } else {

            /* GUARDAR CAMBIOS */

            $actualizar = $conexion->prepare("
                UPDATE ciudades
                SET
                    nombre = ?,
                    departamento = NULLIF(?, ''),
                    estado = ?
                WHERE id = ?
            ");

            $actualizar->bind_param(
                "sssi",
                $nombre,
                $departamento,
                $estado,
                $id
            );

            $actualizar->execute();
            $actualizar->close();

            header("Location: listar.php?mensaje=actualizada");
            exit;
        }
    }
}

?>

<!DOCTYPE html>
<html lang="es">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Editar ciudad | Agencia Turismo</title>

<link rel="stylesheet" href="../../assets/css/estilos.css">

<style>

.contenido-editar-ciudad {
    min-width: 0;
    padding-bottom: 30px;
}

.formulario-ciudad {
    width: 100%;
    max-width: 650px;
    margin: 25px auto;
    padding: 28px;
    background: white;
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    box-shadow: 0 4px 15px rgba(0, 0, 0, .05);
    box-sizing: border-box;
}

.formulario-ciudad h1 {
    margin: 0 0 8px;
    color: #1e293b;
    font-size: 24px;
}

.descripcion-ciudad {
    margin: 0 0 25px;
    color: #64748b;
    font-size: 14px;
    line-height: 1.5;
}

.campo-ciudad {
    margin-bottom: 20px;
}

.campo-ciudad label {
    display: block;
    font-weight: 600;
    margin-bottom: 8px;
    color: #334155;
    font-size: 14px;
}

.campo-ciudad input,
.campo-ciudad select {
    width: 100%;
    padding: 12px;
    border: 1px solid #cbd5e1;
    border-radius: 8px;
    box-sizing: border-box;
    font-size: 14px;
    background: white;
}

.campo-ciudad input:focus,
.campo-ciudad select:focus {
    outline: none;
    border-color: #2563eb;
    box-shadow: 0 0 0 3px rgba(37, 99, 235, .10);
}

.acciones-ciudad {
    display: flex;
    justify-content: flex-end;
    gap: 10px;
    flex-wrap: wrap;
    margin-top: 28px;
}

.btn-guardar,
.btn-cancelar {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 11px 18px;
    border: none;
    border-radius: 8px;
    font-size: 14px;
    font-weight: 600;
    text-decoration: none;
    cursor: pointer;
    transition: .2s;
}

.btn-guardar {
    background: #2563eb;
    color: white;
}

.btn-guardar:hover {
    background: #1d4ed8;
}

.btn-cancelar {
    background: #f1f5f9;
    color: #334155;
}

.btn-cancelar:hover {
    background: #e2e8f0;
}

.error-ciudad {
    padding: 12px;
    background: #fee2e2;
    border: 1px solid #fecaca;
    color: #991b1b;
    border-radius: 8px;
    margin-bottom: 18px;
    font-size: 14px;
}

@media(max-width: 600px) {

    .formulario-ciudad {
        margin: 15px auto;
        padding: 20px;
    }

    .acciones-ciudad {
        flex-direction: column-reverse;
    }

    .btn-guardar,
    .btn-cancelar {
        width: 100%;
        box-sizing: border-box;
    }

}

</style>

</head>

<body>

<div class="contenedor">

    <?php require_once __DIR__ . "/../../includes/sidebar.php"; ?>

    <main class="contenido contenido-editar-ciudad">

        <div class="formulario-ciudad">

            <h1>Editar ciudad</h1>

            <p class="descripcion-ciudad">
                Modifica la información del destino turístico registrado.
            </p>

            <?php if ($error !== ""): ?>

                <div class="error-ciudad">
                    <?= htmlspecialchars($error, ENT_QUOTES, "UTF-8") ?>
                </div>

            <?php endif; ?>

            <form method="POST">

                <div class="campo-ciudad">

                    <label for="nombre">Nombre de la ciudad *</label>

                    <input
                        type="text"
                        id="nombre"
                        name="nombre"
                        maxlength="150"
                        value="<?= htmlspecialchars($nombre, ENT_QUOTES, "UTF-8") ?>"
                        required
                    >

                </div>

                <div class="campo-ciudad">

                    <label for="departamento">Departamento</label>

                    <input
                        type="text"
                        id="departamento"
                        name="departamento"
                        maxlength="150"
                        value="<?= htmlspecialchars($departamento, ENT_QUOTES, "UTF-8") ?>"
                    >

                </div>

                <div class="campo-ciudad">

                    <label for="estado">Estado</label>

                    <select id="estado" name="estado" required>

                        <option value="activa" <?= $estado === "activa" ? "selected" : "" ?>>
                            Activa
                        </option>

                        <option value="inactiva" <?= $estado === "inactiva" ? "selected" : "" ?>>
                            Inactiva
                        </option>

                    </select>

                </div>

                <div class="acciones-ciudad">

                    <a href="listar.php" class="btn-cancelar">
                        Cancelar
                    </a>

                    <button type="submit" class="btn-guardar">
                        Guardar cambios
                    </button>

                </div>

            </form>

        </div>

    </main>

</div>

</body>

</html>

<?php
$conexion->close();
?>
