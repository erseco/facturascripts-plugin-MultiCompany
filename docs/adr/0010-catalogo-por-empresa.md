# 0010. Catálogo por empresa y fichas compartidas

## Contexto

En FacturaScripts 2026.7, 2026.8, 2026.9 y el desarrollo f45623a las tablas
`clientes`, `proveedores` y `productos` carecen de `idempresa`. El historial de
un cliente nuevo está vacío. Un producto agotado puede seguir a la venta y
una factura antigua puede corresponder a un artículo descatalogado. Usar esos
datos para decidir la visibilidad produciría omisiones y altas arbitrarias.

## Decisión

Mantener una ficha nativa. Cada fila de `multicompany_catalog` contiene una
empresa y una sola clave de ficha. La API solo admite las tres claves
conocidas, usa la empresa activa y no acepta un identificador de empresa del
formulario. Las claves externas conservan la integridad y los índices únicos
impiden duplicados. El borrado en cascada va de la ficha al vínculo.

En un alta con contexto, el guardado y la primera asociación comparten
transacción. Si el llamador ya abrió la transacción, debe deshacerla al
recibir un fallo de guardado, igual que con los modelos nativos. Un proceso
sin contexto deja la ficha sin asociar. Al instalar o actualizar se conserva
el catálogo existente sin inferir vínculos. La instalación prepara `Contacto`
y `Stock` con sus dependencias nativas. Así la primera alta de un contacto
o una variante evita crear tablas dentro de la transacción de la ficha.

Las listas normales, las búsquedas y el CSV se filtran antes del recuento y
de la paginación. La opción explícita de catálogo completo solo afecta a la
vista principal. El usuario puede recuperar y vincular fichas con permiso de
edición. Desvincular nunca elimina la ficha. El borrado nativo de una ficha
vinculada a otra empresa se detiene mientras hay empresa activa.

Las existencias pertenecen al almacén incluso si el producto ya no tiene
un vínculo con su empresa. Antes de borrar un producto o variante o de
desactivar su control de stock, se comprueban los almacenes afectados.
El núcleo puede eliminar las filas en cascada o durante la validación del
producto sin pasar por la extensión del modelo de stock.

## Consecuencias

El catálogo es una ayuda para el trabajo diario. Los permisos del núcleo
siguen determinando el acceso a la ficha compartida. Sus campos y las
relaciones históricas siguen siendo comunes. Las consultas SQL propias y
`Model::all()` de otros plugins no adquieren automáticamente ese filtro.
Los datos que requieren confidencialidad entre equipos independientes deben
mantenerse en instalaciones separadas.

`CatalogTest` comprueba las altas, las fichas anteriores a la instalación,
la selección por tabla y por modelo, dos empresas, la exportación, los
permisos de acción, la conservación de existencias y el cambio de empresa
con una ficha abierta.
