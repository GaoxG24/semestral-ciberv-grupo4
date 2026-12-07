async function cargarCatalogoMariaDB() {
    const respuesta = await fetch(
        'api/productos.php',
        { cache: 'no-store' }
    );

    if (!respuesta.ok) {
        throw new Error('Error al consultar el catalogo');
    }

    const productos = await respuesta.json();

    if (!Array.isArray(productos)) {
        throw new Error('Catalogo no disponible');
    }

    const precios = new Map();

    productos.forEach(function (producto) {
        const precio = Number(producto.precio);

        if (!Number.isFinite(precio) || precio < 0) {
            throw new Error('Precio invalido');
        }

        precios.set(String(producto.id), precio);
    });

    MESTIZA_MENU = MESTIZA_MENU.filter(function (dish) {
        return precios.has(String(dish.id));
    });

    MESTIZA_MENU.forEach(function (dish) {
        dish.priceMXN = precios.get(String(dish.id));
    });
}
