# Aviso de seguridad de MultiCompany 0.5

**Publicado por:** Ernesto Serrano
**Versiones afectadas:** 0.1, 0.2 y 0.4
**Versión corregida:** 0.5
**Gravedad:** Baja (exposición limitada de metadatos de correos a usuarios autenticados)

## Resumen

Las fichas de clientes, proveedores, agentes y contactos de FacturaScripts
incluyen una pestaña de correos enviados. MultiCompany clasifica los correos
enviados como datos de administración, pero hasta la 0.4 solo ocultaba a los
usuarios restringidos los datos sin soporte, no los de administración. Un
usuario restringido que pudiera abrir esas fichas veía los correos enviados a
ese cliente, proveedor, agente o contacto, incluidos los de documentos de
empresas que no tiene asignadas.

## Impacto

Demostrado con el código de la 0.4 y un usuario restringido asignado a una
sola empresa:

| Dato | Expuesto antes de la 0.5 |
|---|---|
| Asunto, destinatario, fecha, usuario que lo envió, marcas de abierto y adjunto | Sí, en la pestaña |
| Esas mismas columnas exportadas a CSV/XLS/PDF desde la pestaña | Sí |
| Cuerpo del mensaje y adjuntos | No (la página del correo ya estaba denegada) |
| Escritura o acceso a registros de otra empresa | No |

El asunto del correo de un documento puede incluir su número y el nombre de la
empresa que lo envía. No se exponían importes, líneas ni adjuntos.

Requisitos: un usuario autenticado, no administrador, cuyo rol nativo le
permita abrir fichas de clientes, proveedores, agentes o contactos. Los
administradores no están afectados: ven todas las empresas por diseño.

## Corrección

La 0.5 oculta a los usuarios restringidos los listados de datos de
administración (correos enviados, registros, ajustes, usuarios…) en todas las
pestañas de todas las páginas, y rechaza las peticiones para abrirlos o
exportarlos. El único formulario de administración que puede abrir un usuario
restringido es su propio perfil.

## Recomendación

Actualizar a la 0.5. En versiones anteriores no hay más alternativa que quitar
las fichas de clientes, proveedores, agentes y contactos de los roles de los
usuarios restringidos.

## Notificación

Comunica los problemas de seguridad en privado a `info@ernesto.es`. No abras
una issue pública con detalles explotables.
