<?php
// HU-03: Módulo de Gestión de Proveedores
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Gestión de Proveedores - Agencia Turismo</title>
</head>
<body>
    <h2>Registro de Proveedores (HU-03)</h2>
    <form method="POST" action="">
        <label>Nombre del Proveedor:</label><br>
        <input type="text" name="nombre" required><br><br>
        <label>NIT / Identificación:</label><br>
        <input type="text" name="nit" required><br><br>
        <label>Teléfono:</label><br>
        <input type="text" name="telefono" required><br><br>
        <label>Tipo de Servicio:</label><br>
        <select name="servicio">
            <option value="Transporte">Transporte</option>
            <option value="Alojamiento">Alojamiento</option>
            <option value="Tours">Tours y Guías</option>
        </select><br><br>
        <button type="submit">Guardar Proveedor</button>
    </form>
    <?php
    if ($_SERVER["REQUEST_METHOD"] == "POST") {
        echo "<p><strong>Proveedor registrado:</strong> " . htmlspecialchars($_POST['nombre']) . " (" . htmlspecialchars($_POST['servicio']) . ")</p>";
    }
    ?>
</body>
</html>