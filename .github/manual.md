# Manual de MultiCompany 1.0

## Instalación y actualización

1. Se necesitan FacturaScripts 2026.7 o posterior y PHP 8.1 o posterior.
   En una instalación nueva, completa el asistente de FacturaScripts. Al
   finalizar se preparan las tablas necesarias para numerar los documentos.
   Si vas a actualizar, haz una copia de la base de datos, de `MyFiles` y
   de la configuración privada. Actualiza primero el núcleo si es anterior.
2. En **Administración → Plugins**, sube `MultiCompany-1.0.zip` y activa o
   actualiza MultiCompany. Usa el ZIP distribuido como plugin. El código
   fuente de la demostración incluye datos y cuentas de prueba.
3. En producción, usa HTTPS y configura la clave del servidor indicada al
   final de esta guía. Si vienes de 0.1, retira la clave anterior y vuelve
   a seleccionar empresa.
4. En **Administración → Empresas**, comprueba el almacén, la forma de pago,
   el ejercicio abierto y el plan contable. Puedes elegir un color, un nombre
   corto y un logotipo de aplicación para reconocer cada empresa.
5. En **Administración → Usuarios**, abre la pestaña **Empresas** de cada
   usuario. Los administradores disponen de todas las empresas. Los demás
   necesitan una asignación y los permisos nativos de su rol.

**Si actualizas desde una versión anterior, revisa el catálogo antes de
facturar.** El primer listado puede estar vacío. Los registros anteriores se
conservan sin asignarlos a una empresa por el mero hecho de tener facturas o
existencias. Sus documentos conservan las referencias originales.

## Configurar los catálogos

1. Selecciona la empresa desde la barra. Abre el listado de clientes,
   proveedores o productos y pulsa **Ver catálogo completo**.
2. Busca y abre la ficha. Pulsa **Vincular a esta empresa** y confirma.
   Necesitas permiso de edición. Repite en las demás empresas que la usen.
3. Pulsa **Volver a mi empresa** en el listado para ver el catálogo de
   trabajo. Si una ficha falta al preparar una factura, comprueba su vínculo.
4. Crea nuevas fichas desde la empresa que las utilizará. Para dejar de ver
   una ficha, pulsa **Desvincular de esta empresa**. Se conservan el registro,
   los vínculos restantes, el inventario y los documentos.

Cada ficha compartida es única. Los cambios en sus datos, incluidas las
cuentas bancarias de los clientes y proveedores, afectan a todas las empresas
que la utilizan. Para verificar existencias, consulta el stock por almacén.
El plugin impide las bajas que eliminarían inventario de otra empresa.

## Cambiar de empresa

Al entrar, elige una empresa. Comprueba el nombre en la barra y el título de
la pestaña. Para cambiar, guarda antes el trabajo pendiente. Si aparece el
aviso, puedes cancelar el cambio. Al abrir un enlace de otra empresa asignada
se pide confirmación. Un cambio de empresa nunca repite un guardado.

Las pestañas comparten la selección. Recarga las que estuvieran abiertas.
Si un documento o una ficha de catálogo conserva la empresa anterior, su
envío se rechaza. Antes de reanudar la actividad, prueba con un usuario
que tenga acceso a dos empresas. Comprueba las facturas, los almacenes y
los catálogos al elegir cada una. Verifica también que una empresa sin
asignar no aparezca en el selector.

## Facturación y contabilidad

El rol de contabilidad necesita permisos nativos para listar y editar facturas,
recibos y asientos, además de consultar cuentas y exportar el mayor desde la
subcuenta. Las asignaciones de empresa limitan esos permisos.

1. Comprueba el ejercicio abierto, el plan contable, el almacén activo y la forma de pago.
2. En **Ventas → Facturas**, elige el cliente, añade una línea y guarda el borrador.
   El núcleo puede generar el asiento y el recibo al guardar. Cambia el estado a
   **Emitida** y registra el cobro desde el botón de pago.
3. En **Compras → Facturas**, registra la factura del proveedor y su pago.
4. Consulta **Contabilidad → Asientos**. Para revisar el mayor, abre una subcuenta
   con movimientos, pulsa **Imprimir** y selecciona **Archivo CSV**.

Al crear documentos, el plugin usa los valores configurados para la empresa.
Acepta la preferencia global solo si pertenece a esa empresa. Si solo existe
una opción válida, la selecciona. Cuando haya varias, configura los códigos en
`config.php`. Por ejemplo, para la empresa con identificador 2, sustituye los
códigos de ejemplo por los reales y conserva las comillas.

```php
define('FS_MULTICOMPANY_CODALMACEN_2', 'AL2');
define('FS_MULTICOMPANY_CODPAGO_2', 'TR2');
```

El almacén del usuario y la forma de pago del cliente o proveedor solo se
aplican si son compatibles. El agente es un dato compartido. Si falta una
opción válida o la selección resulta ambigua, el alta se detiene antes de
guardar. Los cambios de empresa no escriben en los ajustes globales.

### Consultas e informes

En **Contabilidad**, el balance de comprobación y el resumen de impuestos
se acotan a la empresa y el ejercicio seleccionados. Se exportan en PDF y
CSV. Sirven para revisar la gestión. Las cuentas anuales y la presentación
de declaraciones quedan fuera de estos informes.

Al imprimir una factura se emplean los datos de su empresa. Las acciones de
facturación y contabilidad siguen sujetas a los permisos nativos. Si una
operación masiva afecta a documentos de otra empresa, trabaja con ellos
individualmente desde su empresa.

## Privacidad y compatibilidad

- MySQL y MariaDB se prueban con el núcleo oficial. El Playground también usa
  el núcleo oficial con su motor MySQL. Puedes consultar los
  [dos entornos de prueba](https://github.com/erseco/facturascripts-plugin-MultiCompany/blob/main/docs/demo.md).
- Los totales globales de riesgo y existencias se ocultan a los usuarios
  restringidos. El catálogo completo se consulta con los permisos nativos.
  Las series y los impuestos son compartidos.
- La biblioteca de adjuntos es global. Una URL de archivo conocida puede
  seguir funcionando. Usa instalaciones independientes si necesitas
  confidencialidad entre organizaciones.
- El logotipo de aplicación se publica como PNG. Usa un archivo de hasta
  2 MiB y 2048 píxeles por lado. El de las facturas se mantiene por separado.
- Las claves de API requieren un administrador. El cron y la consola carecen
  de selección interactiva. Revisa las consultas de otros complementos.
- Al desactivar MultiCompany dejan de aplicarse sus filtros y comprobaciones.
  Se conservan las asignaciones y los vínculos.

## Clave del servidor

En producción, configura `FS_MULTICOMPANY_SECRET` con 64 caracteres hexadecimales
en minúsculas generados con `bin2hex(random_bytes(32))`. Guarda el valor fuera del
directorio web e inyéctalo desde la configuración privada del servidor. Usa la
misma clave en todas las réplicas. Al rotarla, reinicia los procesos PHP y pide
a los usuarios que vuelvan a seleccionar empresa.

Sin configuración, el plugin genera una clave en una carpeta privada del
directorio temporal del sistema, fuera de la raíz web. Si el sistema limpia
ese directorio, las selecciones caducan. La clave dañada provoca un error.
Sustitúyela por una nueva sin copiar la clave antigua de MyFiles.

En Nginx, Apache y otros servidores, comprueba que ningún alias, volumen o
ruta de descarga publica el directorio temporal, la configuración privada o
las copias de seguridad. La actualización retira `MyFiles/multicompany.secret`
y deja de utilizarlo. Si existía, considera expuesta esa clave, purga la caché
del proxy y verifica que la URL antigua ya no devuelve el archivo.
