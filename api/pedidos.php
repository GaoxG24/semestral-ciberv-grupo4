<?php
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    echo json_encode(['error' => 'Metodo no permitido']);
    exit;
}

try {
    require '/opt/lampp/mestiza_privado/conexion.php';

    $datos = json_decode(
        file_get_contents('php://input', false, null, 0, 32768),
        true
    );

    if (!is_array($datos)) {
        throw new InvalidArgumentException();
    }

    $nombre = trim((string)($datos['nombre'] ?? ''));
    $telefono = trim((string)($datos['telefono'] ?? ''));
    $items = $datos['items'] ?? [];
    $modalidad = $datos['modalidad'] ?? 'pickup';

    if ($nombre === '' || mb_strlen($nombre) > 150 ||
        mb_strlen($telefono) > 30 ||
        !is_array($items) || count($items) === 0 ||
        count($items) > 50) {
        throw new InvalidArgumentException();
    }

    if (!in_array($modalidad, ['delivery', 'dinein', 'pickup'], true)) {
        throw new InvalidArgumentException();
    }

    $propinaPct = filter_var(
        $datos['propina'] ?? 15,
        FILTER_VALIDATE_INT
    );

    if (!in_array($propinaPct, [0, 10, 15, 20], true)) {
        throw new InvalidArgumentException();
    }

    $cupon = $datos['cupon'] ?? '';

    // Los descuentos requieren autorizacion adicional.
    if ($cupon !== '') {
        throw new InvalidArgumentException();
    }

    $pdo->beginTransaction();

    $consulta = $pdo->prepare(
        'SELECT id, precio FROM productos
         WHERE id = ? AND activo = 1'
    );

    $subtotal = 0;
    $detalles = [];

    foreach ($items as $item) {
        $id = filter_var(
            $item['dishId'] ?? null,
            FILTER_VALIDATE_INT
        );

        $cantidad = filter_var(
            $item['quantity'] ?? null,
            FILTER_VALIDATE_INT
        );

        if ($id === false || $id < 1 ||
            $cantidad === false ||
            $cantidad < 1 || $cantidad > 50) {
            throw new InvalidArgumentException();
        }

        $consulta->execute([$id]);
        $producto = $consulta->fetch();

        if (!$producto) {
            throw new InvalidArgumentException();
        }

        $precio = (int) round($producto['precio'] * 100);
        $subtotal += $precio * $cantidad;

        $detalles[] = [$id, $cantidad, $precio / 100];
    }

    $descuento = 0;

    $envio = ($modalidad === 'delivery' &&
              $subtotal < 80000) ? 6500 : 0;

    $propina = (int) round($subtotal * $propinaPct / 100);
    $iva = (int) round($subtotal * 16 / 116);

    $total = $subtotal - $descuento + $envio + $propina;

    $cliente = $pdo->prepare(
        'INSERT INTO clientes (nombre, telefono)
         VALUES (?, ?)'
    );

    $cliente->execute([$nombre, $telefono]);
    $clienteId = $pdo->lastInsertId();

    $pedido = $pdo->prepare(
        'INSERT INTO pedidos
        (cliente_id, total, subtotal, iva, envio,
         descuento, propina, modalidad)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    );

    $pedido->execute([
        $clienteId,
        $total / 100,
        $subtotal / 100,
        $iva / 100,
        $envio / 100,
        $descuento / 100,
        $propina / 100,
        $modalidad
    ]);

    $pedidoId = $pdo->lastInsertId();

    $detalle = $pdo->prepare(
        'INSERT INTO detalle_pedidos
        (pedido_id, producto_id, cantidad, precio_unitario)
        VALUES (?, ?, ?, ?)'
    );

    foreach ($detalles as $item) {
        $detalle->execute([
            $pedidoId, $item[0], $item[1], $item[2]
        ]);
    }

    $pdo->commit();

    http_response_code(201);

    echo json_encode([
        'exito' => true,
        'pedido_id' => $pedidoId,
        'subtotal' => $subtotal / 100,
        'total' => $total / 100,
        'estado' => 'pendiente'
    ]);

} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    http_response_code(
        $e instanceof InvalidArgumentException ? 400 : 500
    );

    echo json_encode([
        'error' => 'No se pudo registrar el pedido'
    ]);
}
