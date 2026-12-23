# MultiCompany para FacturaScripts

[![Probar en Playground](https://img.shields.io/badge/Playground-Probar%20ahora-007bff)](https://erseco.github.io/facturascripts-playground/?blueprint=https%3A%2F%2Fraw.githubusercontent.com%2Ferseco%2Ffacturascripts-plugin-MultiCompany%2Frefs%2Fheads%2Fmain%2Fblueprint.json)
[![Versión](https://img.shields.io/github/v/release/erseco/facturascripts-plugin-MultiCompany?label=versi%C3%B3n)](https://github.com/erseco/facturascripts-plugin-MultiCompany/releases/latest)
[![CI](https://github.com/erseco/facturascripts-plugin-MultiCompany/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/erseco/facturascripts-plugin-MultiCompany/actions/workflows/ci.yml)
[![Cobertura](https://codecov.io/gh/erseco/facturascripts-plugin-MultiCompany/branch/main/graph/badge.svg)](https://codecov.io/gh/erseco/facturascripts-plugin-MultiCompany)
[![FacturaScripts mínimo](https://img.shields.io/badge/dynamic/regex?url=https%3A%2F%2Fraw.githubusercontent.com%2Ferseco%2Ffacturascripts-plugin-MultiCompany%2Fmain%2Ffacturascripts.ini&search=min_version%5Cs*%3D%5Cs*(%5B%5Cd.%5D%2B)&replace=%E2%89%A5%20%241&label=FacturaScripts&color=007bff)](https://facturascripts.com)

Trabaja con varias empresas en una misma instalación de FacturaScripts.
Elige una al entrar y verás su nombre en la barra y en la pestaña del
navegador. Al cambiar de empresa cambian los documentos, los almacenes,
la contabilidad y las fichas que aparecen en los listados habituales.

Está pensado para asesorías y equipos que comparten una instalación y
confían entre sí. Si dos organizaciones necesitan confidencialidad total,
usa instalaciones independientes.

[Probar las dos demos y consultar las versiones](https://github.com/erseco/facturascripts-plugin-MultiCompany/blob/main/docs/demo.md)
· [Instalar y actualizar](#instalar-y-actualizar)
· [Recuperar fichas existentes](#clientes-proveedores-y-productos)
· [Seguridad](SECURITY.md)

![Selección de empresa con las tarjetas de las empresas autorizadas](https://raw.githubusercontent.com/erseco/facturascripts-plugin-MultiCompany/main/.github/screenshot-select-company.png)

## Instalar y actualizar

Se requiere **FacturaScripts 2026.7 o posterior** y **PHP 8.1 o posterior**.
Se han probado los paquetes oficiales 2026.7 y 2026.8, la etiqueta 2026.9 y
el desarrollo 2026.91. La CI incluye PHP 8.1 a 8.5, MySQL y MariaDB. El
soporte de SQLite de las demos procede de una revisión experimental del núcleo.

1. En una instalación nueva, termina el asistente de FacturaScripts antes
   de activar el plugin. Su último paso prepara las tablas que se usan al
   guardar la primera factura. Si vas a actualizar, haz una copia de la base de
   datos, de `MyFiles` y de la configuración privada. Si usas MultiCompany
   0.5 o anterior, actualiza primero el núcleo.
   Consulta la [matriz de actualización](SECURITY.md#actualización-desde-un-núcleo-antiguo).
2. Descarga el ZIP de la versión elegida de la forja o de la
   [publicación de GitHub](https://github.com/erseco/facturascripts-plugin-MultiCompany/releases).
   Comprueba su SHA-256 cuando esté disponible. Usa el archivo adjunto del
   plugin, por ejemplo `MultiCompany-1.0.zip` para la versión 1.0. Los
   archivos automáticos de código fuente contienen la demostración.
3. En **Administración → Plugins**, sube el ZIP y activa o actualiza
   **MultiCompany**. El despliegue prepara las asignaciones, los vínculos
   de catálogo y los campos de identidad visual de cada empresa.
4. En producción, usa HTTPS y configura la [clave de selección](SECURITY.md#secretos)
   en el servidor. Todas las réplicas deben usar la misma clave.
5. Comprueba las asignaciones y abre una empresa de prueba. Si vienes de
   una versión sin catálogo, sigue el paso de recuperación que se explica
   más abajo antes de introducir documentos.

**Al actualizar, las fichas anteriores siguen en la base de datos.** Si aún
no tienen vínculos, el primer listado por empresa estará vacío. El plugin
conserva los códigos y las referencias de los documentos históricos.
No deduce la empresa de una ficha por el stock o las facturas antiguas.

## Configurar empresas y usuarios

Un administrador puede abrir **Administración → Empresas** y **Usuarios**
incluso antes de seleccionar una empresa. Comprueba que cada empresa tenga
un almacén activo, forma de pago, ejercicio abierto y el plan contable que
necesita.

En **Administración → Usuarios → usuario → Empresas**, asigna las empresas
que corresponden a cada persona. **Asignar todas** incluye solo las que
existen en ese momento. Puedes revisar el conjunto en **Administración →
Asignaciones usuario-empresa**.

| Quién entra | Empresas disponibles |
|---|---|
| Administrador | Todas, con selección obligatoria para trabajar |
| Usuario con asignaciones | Las asignadas, con los permisos de página de su rol |
| Usuario sin asignaciones | Ninguna. Puede cerrar sesión y pedir acceso |

Los permisos se vuelven a comprobar en cada petición. Solo un administrador
puede cambiar las asignaciones. Si retira una empresa, el usuario pierde el
acceso aunque mantenga la sesión abierta.

En la ficha de empresa, **Identidad visual de la aplicación** permite
cambiar el nombre, la etiqueta corta, el color y el logotipo. Admite PNG,
JPEG, GIF o WebP de hasta 2 MiB y 2048 píxeles por lado. La aplicación
muestra una copia pública en PNG. El logotipo de facturas y otros documentos
se conserva por separado.

## Cambiar de empresa

Cada inicio de sesión exige elegir empresa, aunque solo tengas una asignada.
Usa el menú de la barra superior para cambiar, volver a la pantalla de
selección o ir al inicio de la empresa. El cambio conserva las preferencias
guardadas en tu perfil.

- Si has escrito en un formulario, puedes cancelar el cambio para conservar
  lo que llevas hecho. Guarda antes de abandonar la página.
- Las pestañas comparten la selección. Si cambias en una y vuelves a la
  otra, recarga la página antes de seguir trabajando. Un envío que conserva
  la empresa anterior se rechaza. Revisa los datos en su empresa de origen.
- Si abres un enlace a un documento de otra empresa autorizada, confirma
  el cambio para verlo. El cambio nunca repite un guardado ni un borrado.
- Al iniciar sesión en otro navegador, FacturaScripts puede invalidar la
  sesión anterior. La selección caduca también al cerrar sesión.

## Clientes, proveedores y productos

| Quieres… | Qué hacer |
|---|---|
| Crear una ficha | Créala con la empresa activa. Se añade a su catálogo. |
| Recuperar una ficha anterior o usar una de otra empresa | Abre **Ver catálogo completo**, búscala y abre la ficha. Pulsa **Vincular a esta empresa** y confirma el nombre en la barra. Repite en cada empresa que la use. |
| Dejar de verla en una empresa | Pulsa **Desvincular de esta empresa**. El registro, sus documentos y sus vínculos con otras empresas se conservan. |
| Volver a la lista habitual | Pulsa **Volver a mi empresa**. |

**Catálogo de esta empresa** es la vista habitual. Sus búsquedas y
exportaciones usan los vínculos. **Catálogo completo** permite recuperar
fichas según los permisos nativos. Se necesita permiso de edición para
vincular y desvincular. Si una ficha falta en un selector de venta o compra,
vincúlala desde el listado antes de volver al documento.

**Ficha compartida** significa que existe un solo registro. Los cambios
de nombre, dirección, precio de ficha o cuenta bancaria del titular se
reflejan en todas las empresas que lo usan. Los documentos siguen siendo
de su empresa. La consulta del último precio de venta a un cliente toma
las facturas de la empresa activa.

No se puede borrar una ficha vinculada a otra empresa. Si una operación
de borrado o la opción **Sin stock** eliminaría existencias de otra empresa,
se detiene. Desvincular el producto no mueve el inventario. Revisa el
stock por almacén en **Productos → Stock**.

## Facturación y contabilidad

1. Comprueba la empresa de la barra. En **Ventas → Facturas**, elige el
   cliente, añade una línea y guarda el borrador. El núcleo puede generar
   el asiento y el recibo al guardar. Cambia a **Emitida** y registra el cobro.
2. En **Compras → Facturas**, registra la factura del proveedor y su pago.
3. Revisa **Contabilidad → Asientos**. Para consultar el mayor, abre una
   subcuenta con movimientos y elige **Imprimir → Archivo CSV**.

Al crear documentos se aplican los valores compatibles con la empresa.
Si existe una única opción válida, se selecciona. Si hay varias, indica
en `config.php` los códigos de cada empresa. Este ejemplo usa la empresa
con identificador 2 y requiere sustituir los códigos por los reales.

```php
define('FS_MULTICOMPANY_CODALMACEN_2', 'AL2');
define('FS_MULTICOMPANY_CODPAGO_2', 'TR2');
```

La preferencia de almacén del usuario y la forma de pago del cliente o
proveedor solo se aplican cuando pertenecen a la empresa activa. Si falta
una opción válida, revisa la configuración antes de guardar. Las series
son comunes. Las secuencias, ejercicios y almacenes pertenecen a la empresa.

### Informes de gestión

En **Contabilidad**, elige un ejercicio y, si lo necesitas, un intervalo de
fechas. Sin fechas se usa el ejercicio completo. El PDF y el CSV mantienen
el periodo y las columnas de pantalla.

- El **Balance de comprobación** muestra saldo inicial, debe, haber y saldo
  final por subcuenta. Una casilla permite incluir los asientos de
  regularización y cierre, excluidos por defecto.
- El **Resumen de impuestos** muestra IVA o IGIC repercutido y soportado,
  recargo, retenciones y diferencia. Conserva los totales guardados y usa el
  cálculo nativo para el desglose. Si las líneas de una factura antigua ya
  no cuadran, avisa y excluye esa factura del desglose.

Estos informes sirven para revisar la gestión. Las cuentas anuales, la
presentación de impuestos, la conciliación bancaria y la apertura y cierre
de ejercicios quedan fuera de estos informes.

## Alcance y límites

| Capa | Alcance |
|---|---|
| Visibilidad | Listados, búsquedas, selectores y exportaciones compatibles se acotan a la empresa activa. Los administradores pueden ver totales globales identificados como tales. |
| Prevención de errores | Los valores por defecto, la confirmación del cambio y las comprobaciones de formularios reducen los cruces accidentales. |
| Autorización en el servidor | Se comprueban asignaciones, roles nativos, propiedad persistida y referencias de los modelos protegidos. |
| Confidencialidad | El catálogo completo, las fichas compartidas y los recursos globales impiden ofrecer aislamiento estricto entre organizaciones. |

La biblioteca de adjuntos y la API sin contexto de empresa se restringen
a administradores. Los permisos del plugin no protegen por sí solos una URL
de archivo ya conocida. La administración y la búsqueda global del núcleo
pueden abarcar varias empresas. Si una operación masiva de dirección o
contabilización alcanzaría documentos de otra empresa, trabaja documento
a documento en su empresa.

El cron y la consola carecen de selección de navegador. Cada tarea debe
determinar su empresa. Los complementos de terceros pueden declarar
`multicompany.json`, pero sus consultas y acciones personalizadas requieren
revisión propia. Consulta [el contrato de integración](https://github.com/erseco/facturascripts-plugin-MultiCompany/blob/main/docs/multicompany-json.md)
y la [matriz de propiedad de datos](https://github.com/erseco/facturascripts-plugin-MultiCompany/blob/main/docs/data-isolation.md).

## Recuperación

La copia de seguridad debe incluir `multicompany_user_company` y
`multicompany_catalog`. Si el estado de autorización no puede consultarse,
revisa los registros del servidor y vuelve a desplegar desde el panel de
plugins. Si has cambiado de clave, cada usuario debe volver a elegir empresa.

**Desactivar MultiCompany suspende sus restricciones.** Las asignaciones,
los vínculos y la identidad visual permanecen en la base de datos. Las
reglas de acceso vuelven a ser las nativas de FacturaScripts.

## Desarrollo y licencia

[Configuración, pruebas y publicación](https://github.com/erseco/facturascripts-plugin-MultiCompany/blob/main/CONTRIBUTING.md)
· [Arquitectura](https://github.com/erseco/facturascripts-plugin-MultiCompany/blob/main/docs/architecture.md)
· [Cambios](CHANGELOG.md)
· [Licencia LGPL-3.0-or-later](LICENSE)
