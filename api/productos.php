<?php
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

try {
    require '/opt/lampp/mestiza_privado/conexion.php';

    $consulta = $pdo->query(
        "SELECT id, nombre, precio
         FROM productos
         WHERE activo = 1
         ORDER BY id"
    );

    echo json_encode(
        $consulta->fetchAll(),
        JSON_UNESCAPED_UNICODE
    );

} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'error' => 'Servicio no disponible'
    ]);
}
