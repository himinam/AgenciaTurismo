<?php
// HU-04: Módulo de Cotizaciones
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Cotizaciones - Agencia Turismo</title>
</head>
<body>
    <h2>Generar Cotización (HU-04)</h2>
    <form method="POST" action="">
        <label>Cliente:</label><br>
        <input type="text" name="cliente" required><br><br>
        <label>Proveedor Asociado:</label><br>
        <input type="text" name="proveedor" required><br><br>
        <label>Valor del Servicio ($):</label><br>
        <input type="number" name="valor" required><br><br>
        <button type="submit">Calcular Cotización</button>
    </form>
    <?php
    if ($_SERVER["REQUEST_METHOD"] == "POST") {
        $total = floatval($_POST['valor']);
        echo "<p><strong>Cotización generada para:</strong> " . htmlspecialchars($_POST['cliente']) . " | <strong>Total:</strong> $" . number_format($total, 2) . "</p>";
    }
    ?>
</body>
</html>