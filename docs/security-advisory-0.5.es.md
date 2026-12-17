# Aviso de seguridad de MultiCompany 0.5

**Publicado por:** Ernesto Serrano
**Versiones afectadas:** 0.1, 0.2 y 0.4
**Versión corregida:** 0.5
**Gravedad:** media, puntuación base CVSS 3.1 de 4,3
(`CVSS:3.1/AV:N/AC:L/PR:L/UI:N/S:U/C:L/I:N/A:N`). Se publicó como «baja» y se
revisó en la 0.6 (consulta [Gravedad](#gravedad)).
**Debilidad:** CWE-863 (autorización incorrecta)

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

## Gravedad

La puntuación sigue el impacto demostrado:

- **Vector y complejidad (AV:N/AC:L):** una petición web normal a una página
  que el rol del usuario ya permite.
- **Privilegios e interacción (PR:L/UI:N):** un usuario autenticado con un rol
  de pocos privilegios; no hace falta que nadie más haga nada.
- **Alcance (S:U):** los datos son de la misma instalación de FacturaScripts en
  la que entra el usuario.
- **Confidencialidad (C:L):** el asunto y el destinatario de un correo pueden
  contener información confidencial de negocio o personal (un número de
  documento y el nombre de una empresa, la dirección de correo de una persona).
  El atacante no elige qué correos existen, y no se exponen el cuerpo, los
  adjuntos ni los importes: la exposición es limitada, no total.
- **Integridad y disponibilidad (I:N/A:N):** ninguna.

La 0.5 lo publicó como «baja» al leerlo como «solo metadatos». Como el asunto y
el destinatario pueden ser confidenciales por sí mismos, la 0.6 lo revisa con
CVSS como media. La corrección y las versiones afectadas no cambian.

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
