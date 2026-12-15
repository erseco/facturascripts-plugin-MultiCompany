# Manual de MultiCompany

Versión 0.2 (beta de seguridad y compatibilidad). La 1.0 está en desarrollo.

## Actualización desde 0.1

0.1 guardaba la clave de firma de la selección de empresa en
`MyFiles/multicompany.secret`, dentro de la raíz web, y el despliegue Docker la
servía por HTTP. Considera esa clave comprometida.

1. Haz copia de seguridad de la base de datos y de `MyFiles`; no restaures
   después el archivo antiguo.
2. Instala el ZIP de 0.2 y deja que FacturaScripts actualice el plugin.
3. Comprueba que `MyFiles/multicompany.secret` ya no existe. La migración lo
   elimina; si sigue ahí, bórralo.
4. Si usas `FS_MULTICOMPANY_SECRET`, define un valor nuevo de 64 caracteres
   hexadecimales. Nunca copies el valor antiguo.
5. Purga la caché del proxy o CDN para `/MyFiles/multicompany.secret` y
   reinicia los procesos PHP.
6. Tras entrar, selecciona de nuevo la empresa. Las asignaciones, el branding
   y la contabilidad no cambian.

El aviso completo está en `docs/security-advisory-0.2.es.md`.

## Antes de activar el plugin

Necesitas FacturaScripts 2026 o superior y PHP 8.1 o superior. Revisa las integraciones que usan la API. Mientras MultiCompany esté activo, FacturaScripts rechazará las claves de usuarios sin permisos de administrador.

## Instalación y permisos

1. En **Administración → Plugins**, sube el ZIP de MultiCompany y activa el plugin.
2. Entra como administrador y revisa **Administración → Empresas**. Puedes acceder a Empresas y Usuarios antes de elegir una empresa.
3. En **Administración → Usuarios**, abre la ficha de cada usuario y asigna las empresas permitidas en la pestaña **Empresas**. Los administradores tienen acceso a todas. Un usuario sin permisos de administrador ni empresas asignadas no podrá trabajar.
4. Abre la ficha de cada empresa y configura un color, un logotipo y un nombre de aplicación que te ayuden a distinguirla.

## Cuentas de demostración

| Usuario | Contraseña | Empresas |
|---|---|---|
| `admin` | `admin` | Todas |
| `mc_demo_atlantico` | `Demo1234!` | Atlántico |
| `mc_demo_base` | `Demo1234!` | Base |
| `mc_demo_norte` | `Demo1234!` | Norte |
| `mc_demo_teide` | `Demo1234!` | Teide |
| `mc_demo_multiuser` | `Demo1234!` | Atlántico y Norte |
| `mc_demo_restricted` | `Demo1234!` | Ninguna |

Estas cuentas solo existen en el entorno de demostración. La pantalla de
selección permite entrar como cada una de ellas; el acceso usa la contraseña
real y la autorización normal de FacturaScripts.

## Trabajar con varias empresas

Al iniciar sesión, elige una empresa. Este paso se pide también a los administradores y a quienes solo tienen una empresa disponible. Para cambiar de empresa, usa el selector de la barra de navegación. Al cerrar sesión se borra la selección.

Para comprobar la configuración, entra con un usuario que tenga acceso a dos empresas. Abre el listado de facturas, cambia de empresa y comprueba que ves las facturas correspondientes. Verifica también que las empresas sin asignar no aparecen en el selector.

## Qué datos se comparten

Las facturas, los asientos y los almacenes se filtran por empresa. Los clientes, proveedores, productos, impuestos y series se comparten. Un cambio en un dato maestro afecta a todas las empresas.

La biblioteca de adjuntos es global. El acceso está restringido para usuarios sin permisos de administrador, pero una URL conocida de un archivo puede seguir funcionando. Las tareas programadas y los procesos de consola operan sobre toda la instalación.

Al desactivar MultiCompany dejan de aplicarse sus filtros y permisos. Revisa los permisos de FacturaScripts antes de desactivarlo.

## Compatibilidad y privacidad

Se prueba con MariaDB y MySQL. SQLite requiere un núcleo compatible como el del
Playground. El logotipo de aplicación se convierte a PNG y se publica en la web.
Usa un archivo de hasta 2 MiB y 2048 píxeles por lado que puedas compartir.
El logotipo legal de las facturas se mantiene por separado.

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

### Límites de esta versión

El diario y el mayor de una subcuenta se han probado con facturas y cobros.
La opción **Imprimir** de una factura genera el PDF con los datos fiscales de
la empresa del documento. Los formatos avanzados no están habilitados.
El balance de comprobación (saldo inicial, movimientos y saldo final, antes
del cierre salvo que se incluyan los asientos de cierre) y el resumen de
impuestos (desglose por tipo con el `Calculator` nativo) están disponibles en
**Contabilidad** y se acotan a la empresa activa y al ejercicio seleccionado;
se exportan en PDF y CSV. Son resúmenes de gestión, no cuentas anuales
oficiales ni declaraciones fiscales. El balance de situación y las pérdidas y
ganancias no se ofrecen porque no hay una implementación nativa fiable que
respete la clasificación del Plan General Contable español. La presentación
oficial de impuestos es la regularización nativa del núcleo.
Las acciones nativas (borrar borradores, crear abonos, renumerar asientos,
importar o exportar la contabilidad de un ejercicio, guardar filtros…) quedan
sujetas a los permisos de rol del núcleo; MultiCompany solo comprueba que la
empresa, el ejercicio y el registro de la petición sean de la empresa activa.
Los informes añadidos por otros plugins requieren una revisión de sus
consultas.

Las fichas de cliente y producto y sus listados son accesibles a los usuarios
restringidos. Las pestañas de datos de otras empresas que no se pueden acotar
se ocultan y no se pueden abrir por URL. Los totales globales (riesgo del
cliente y existencias del producto) se ocultan a los usuarios restringidos y a
los administradores se les muestran rotulados como «todas las empresas». Los
datos maestros, incluidas las cuentas bancarias de clientes y proveedores,
siguen compartidos. El selector nativo de almacén puede mostrar otras empresas
en un documento nuevo, pero el servidor rechaza guardar un almacén ajeno. Para
trabajar en otra empresa, cambia primero desde la barra y abre un documento
nuevo. Un formulario abierto antes de cambiar de empresa se rechaza al
enviarlo porque sus datos son de la otra empresa.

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
