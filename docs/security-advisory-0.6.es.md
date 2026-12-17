# Aviso de seguridad de MultiCompany 0.6

**Estado:** corregido en la 0.6.

**Versiones distribuidas.** Las versiones afectadas son las *prereleases* de
GitHub 0.1, 0.2, 0.4 y 0.5 (la 0.3 nunca se publicó). También se subieron a la
forja de FacturaScripts como builds *beta*; el 17 de diciembre de 2026 la forja
aún muestra el plugin pendiente de revisión, no disponible para descargar. Las
ramas de desarrollo no cuentan como versiones publicadas.

**Publicado por:** Ernesto Serrano

La 0.6 recorrió con un usuario restringido todos los controladores nativos de
FacturaScripts, con registros marcados en dos empresas
(`NativeControllerAuditHttpTest`). Encontró dos exposiciones que no se evitaban
con ocultar botones.

## 1. Subcuentas y saldos de otra empresa

**Versiones afectadas:** 0.5 (demostrado) y, por análisis del código (mismas
reglas de la puerta y de las acciones), 0.4 y 0.1. La 0.2 no está afectada: su
lista de acciones permitidas denegaba la búsqueda.
**Gravedad:** media, puntuación base CVSS 3.1 de 6,5
(`CVSS:3.1/AV:N/AC:L/PR:L/UI:N/S:U/C:H/I:N/A:N`).
**Debilidad:** CWE-639 (autorización eludida mediante una clave controlada por
el usuario).

**Qué pasaba.** Algunas fichas compartidas (familias, productos, impuestos y
retenciones) tienen un selector de subcuentas. Su búsqueda envía el ejercicio en
el que buscar. MultiCompany solo comprobaba el ejercicio pedido en las páginas
de empresa, no en las compartidas. Un usuario restringido que pudiera abrir una
de esas fichas podía buscar, por tanto, las subcuentas de un ejercicio de
cualquier empresa, también de una que no tuviera asignada. Los resultados
incluyen el código, el nombre y el **saldo** de cada subcuenta.

**Requisitos:**

- un usuario autenticado que no sea administrador;
- un rol nativo que permita una ficha compartida con un campo de subcuenta;
- el código de un ejercicio de la otra empresa. Esos códigos son cortos, y el
  problema 2 los mostraba.

**Gravedad.** Los saldos de todas las subcuentas de otra empresa describen su
situación financiera. Es un impacto serio en la confidencialidad (C:H). No hay
acceso de escritura (I:N/A:N).

**Corrección.** Las páginas compartidas comprueban ahora que el ejercicio, el
formato de impresión y los demás registros de empresa que nombra la petición
sean de la empresa activa. El selector solo ofrece y busca en los ejercicios de
la empresa activa, y descarta la subcuenta seleccionada si es de otra empresa.

## 2. Nombres de registros de otras empresas en las listas de opciones

**Versiones afectadas:** de la 0.1 a la 0.5.
**Gravedad:** media, puntuación base CVSS 3.1 de 4,3
(`CVSS:3.1/AV:N/AC:L/PR:L/UI:N/S:U/C:L/I:N/A:N`).
**Debilidad:** CWE-200 (exposición de información sensible a un actor no
autorizado).

**Qué pasaba.** Algunas listas de páginas que un usuario restringido puede
abrir mostraban los registros de todas las empresas:

- los filtros de los listados (almacén, forma de pago, ejercicio, empresa);
- el selector de ejercicios del selector de subcuentas, agrupado por el nombre
  de la empresa;
- el menú de formatos de impresión.

Esas listas se alimentan de las fuentes de datos en caché del núcleo, no de las
consultas acotadas. Un usuario restringido podía ver, de empresas que no tenía
asignadas:

- los nombres de sus almacenes, formas de pago, ejercicios y formatos de
  impresión;
- los nombres de las propias empresas.

Al imprimir una ficha compartida también se podía aplicar un formato de otra
empresa (su título, el texto del pie y el logotipo).

**Gravedad.** Solo nombres: ni documentos, ni importes, ni asientos
(C:L, I:N, A:N).

**Corrección.**

- **Opciones:** los filtros, el selector de ejercicios y el menú de formatos
  solo ofrecen los registros de la empresa activa.
- **Impresión:** un formato de otra empresa se ignora.
- **Páginas de administración:** conservan sus listas globales.

## Recomendación

Actualiza a la 0.6. Requiere FacturaScripts 2026.7 o superior: antes de la
2026.7 el núcleo no firma los autocompletados ni los desplegables, y cualquier
usuario que pueda abrir una ficha puede consultar con ellos cualquier tabla,
también datos de otras empresas. Actualiza antes el núcleo.

Si todavía no puedes actualizar, quitar de los roles de los usuarios
restringidos las fichas compartidas con un campo de subcuenta elimina el
problema 1.

## Notificación

Comunica los problemas de seguridad de forma privada a `info@ernesto.es`. No
abras una incidencia pública con detalles explotables.
