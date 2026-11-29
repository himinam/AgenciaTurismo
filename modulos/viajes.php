<?php
// HU-05: Módulo de Programación de Viajes
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Programación de Viajes - Agencia Turismo</title>
</head>
<body>
    <h2>Programación y Seguimiento de Viajes (HU-05)</h2>
    <form method="POST" action="">
        <label>Ciudad de Origen:</label><br>
        <input type="text" name="origen" required><br><br>
        <label>Ciudad de Destino:</label><br>
        <input type="text" name="destino" required><br><br>
        <label>Fecha de Salida:</label><br>
        <input type="date" name="fecha" required><br><br>
        <label>Estado:</label><br>
        <select name="estado">
            <option value="Programado">Programado</option>
            <option value="En curso">En curso</option>
            <option value="Finalizado">Finalizado</option>
        </select><br><br>
        <button type="submit">Registrar Viaje</button>
    </form>
    <?php
    if ($_SERVER["REQUEST_METHOD"] == "POST") {
        echo "<p><strong>Viaje guardado:</strong> " . htmlspecialchars($_POST['origen']) . " -> " . htmlspecialchars($_POST['destino']) . " (" . htmlspecialchars($_POST['estado']) . ")</p>";
    }
    ?>
</body>
</html>