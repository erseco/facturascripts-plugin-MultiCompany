# Auditoría de los controladores nativos

`Test/main/NativeControllerAuditHttpTest.php` recorre todos los controladores
del núcleo de FacturaScripts con un usuario restringido. Pide cada página con
el servidor HTTP real y busca en las respuestas datos que ese usuario no
debería recibir.

## Montaje

- **Usuario:** con todos los permisos nativos de rol, asignado solo a la empresa
  Atlántico.
- **Registros marcados en Atlántico (`MCAUDITOWN`), en Norte (`MCAUDITFOREIGN`)
  y administrativos (`MCAUDITADMIN`):**
  - almacén, forma de pago, cuenta bancaria y formato de impresión;
  - un ejercicio con cuenta y subcuenta, y un asiento;
  - facturas, recibos, presupuestos, pedidos y facturas de proveedor;
  - registros de log, correos enviados, claves API, roles y el correo de otro
    usuario.
- **Excluidos:** `Cron`, `Deploy`, `Installer`, `Login`, `Updater`, `Wizard` y
  la API, porque no son pantallas de un usuario autenticado.
- **Peticiones de cada página:**
  - la página base y, en las fichas, el código propio, el ajeno y el
    compartido;
  - cada pestaña, con su exportación a CSV y XLS (salvo los datos
    geográficos, demasiado grandes);
  - `action=export`;
  - `autocomplete` y `select` sobre 15 tablas;
  - la búsqueda del selector de subcuentas con un ejercicio de la otra
    empresa.
- **Importes:** los documentos de cada empresa tienen un importe propio
  (24.680,13 en Atlántico, 97.531,86 en Norte), que se busca en cualquier
  formato numérico (`97531.86`, `97.531,86`, `97,531.86`). Así se detectan
  también saldos y totales, no solo textos.
- **Exportaciones XLS:** son ficheros XLSX (un ZIP comprimido). La auditoría
  los descomprime y busca en su contenido. Hasta esta corrección los buscaba
  en el ZIP, donde ningún marcador es legible: las exportaciones XLS de la
  matriz anterior no estaban comprobadas de verdad.
- **Resultado.** La prueba falla si:
  - aparece `MCAUDITFOREIGN`, `MCAUDITADMIN` o el importe de Norte (fuga);
  - una petición responde 5xx o muestra un error de PHP o de base de datos
    (`Fatal error`, `Uncaught`, `SQLSTATE[`, `Undefined array key`…);
  - una página de empresa o compartida no abre (200), o una de administración
    o no soportada abre en lugar de denegarse (302 o 403);
  - la ficha de un registro de Norte abre (200) en lugar de denegarse.

  Además exige que el dato propio aparezca en `ListAlmacen`,
  `ListFacturaCliente`, `ListAsiento`, `ListFormaPago` y `EditCliente`, y que
  el importe propio aparezca en `ListFacturaCliente` y en sus exportaciones CSV
  y XLS. Así una página vacía o una exportación rota no pasan por seguras.
- **Valores contradictorios:** `testConflictingQueryAndFormValuesAreRefused`
  envía el ejercicio (`codejercicio`, `exercise`) y el formato (`idformat`) a
  la vez en la URL y en el formulario, con valores distintos, a una página de
  empresa y a una compartida. Un valor de otra empresa en cualquiera de los dos
  se deniega (403); el propio en ambos abre.

### Resultado con el núcleo 2026.91

El 18 de diciembre de 2026 se repitió el recorrido en una instalación
desechable con PHP 8.3, MariaDB y
[`5073ee9`](https://github.com/NeoRazorX/facturascripts/tree/5073ee9d89385ad42649558cd465b500fdf58db7).
Con MultiCompany `309df31` se ejecutaron 3.342 peticiones en 95 controladores.
Los recuentos de peticiones y pestañas coinciden con la matriz de abajo.
No se recibieron marcadores ajenos ni errores inesperados. Se registraron
cuatro respuestas de error de exportación descritas a continuación. Este
resultado se limita a las rutas, roles y datos de prueba de ese recorrido.

### Errores conocidos del núcleo

La comprobación de errores encontró un fallo del núcleo, no de MultiCompany.
Exportar a XLS una pestaña de `EditFacturaCliente` o `EditFacturaProveedor`
sin documento (sin `code`) responde 500. El núcleo pasa la descripción del
documento vacío, que es `null`, como nombre de hoja:

```text
TypeError: XLSExport::getSheetName(): Argument #1 ($title) must be of type string, null given
(Core/Lib/Export/XLSExport.php:78)
```

La respuesta falla antes de enviar datos. La auditoría registra esas peticiones
en `knownCoreErrors` en lugar de dar la prueba por fallida, pero solo con ese
mensaje exacto y sin `code`. También busca fugas en ellas. Cualquier otro 500
hace fallar la prueba.

El [PR 2114](https://github.com/NeoRazorX/facturascripts/pull/2114) corrige
el nombre de la hoja en el exportador nativo. En una copia con la corrección
y sin la excepción de la prueba, las 210 peticiones de facturas de cliente,
proveedor y listado de ventas pasaron con 400 aserciones. La excepción sigue
en la matriz del núcleo oficial mientras existan versiones afectadas.
Para exportar usa un documento ya guardado o el listado.

### Qué no cubre

- No se piden `Cron`, `Deploy`, `Installer`, `Login`, `Updater`, `Wizard` ni
  la API (`Api*`). El cron tiene su propia prueba HTTP (`CronHttpTest`) y la
  API rechaza las claves de usuarios no administradores.
- Las exportaciones se piden en CSV y XLS. PDF y las demás opciones no se
  piden: el PDF comprime el texto y no permite buscar marcadores de forma
  fiable. Las tablas geográficas (`ListCiudad`, `ListCodigoPostal`,
  `ListProvincia`, `ListPuntoInteresCiudad`) no se exportan por tamaño.
- Los códigos de documento (`FAC2026A1`) y de subcuenta no se buscan: la
  numeración y el plan contable coinciden entre empresas, y un código igual no
  demuestra una fuga.
- Solo se piden acciones de lectura (páginas, pestañas, exportaciones,
  `autocomplete`, `select` y el buscador de subcuentas). Las escrituras las
  cubren las pruebas de guardas y de flujos nativos.
- Que no aparezca un marcador no demuestra el aislamiento universal: demuestra
  que estos registros no llegan por estas peticiones. Las consultas propias de
  otros plugins, el SQL directo y las plantillas que pintan datos por su cuenta
  quedan fuera (consulta [data-isolation.md](data-isolation.md)).
- La auditoría depende de que el núcleo firme los autocompletados (2026.7 o
  superior). Con un núcleo anterior, `autocomplete` y `select` devuelven
  cualquier tabla.

La matriz se genera con
`MC_AUDIT_OUT=/ruta/audit.json vendor/bin/phpunit --filter NativeControllerAuditHttpTest`.
`MC_AUDIT_ONLY=ListA,EditB` limita los controladores mientras se depura; la CI
nunca lo usa y recorre todos.

## Antes y después

| | Fugas |
|---|---|
| Rama de la 0.6 antes de las correcciones (código de protección igual al de la 0.5) | 362 |
| Rama de la 0.6 con las correcciones | 0 |

Las 362 fugas eran de cinco tipos. El aviso
[security-advisory-0.6.md](security-advisory-0.6.md) los detalla.

| Tipo | Dónde aparecía |
|---|---|
| Nombres de almacenes | Filtros de los listados de documentos, clientes, proveedores y productos (también el filtro de stock `stocks.codalmacen`), y pestañas de clientes, agentes y proveedores |
| Formatos de impresión | Menú de exportación de todas las fichas |
| Ejercicios | Selector de subcuentas de familias, impuestos, productos y retenciones, agrupados por empresa, y filtro de `ListCuenta` |
| Formas de pago | Filtros de clientes y proveedores |
| Subcuentas y saldos | Búsqueda `widget-subcuenta-search` en fichas compartidas con un ejercicio ajeno |

## Clasificación

- **Empresa:** sus registros pertenecen a una empresa y se filtran por la
  empresa activa.
- **Compartido:** registros comunes (clientes, productos, impuestos…); se
  muestran sin los datos de empresa de otras empresas.
- **Autoservicio:** el usuario solo abre su propio perfil.
- **Administración:** se deniega a los usuarios restringidos y no aparece en su
  menú.
- **No soportado:** no se puede acotar por empresa (`ConfigEmail`), así que se
  deniega.
- **Público:** no necesita sesión o no muestra datos de empresa.

«Usuario restringido» es lo que recibe la página base: `abre` (200),
`denegado (redirige)` (302 a la portada o la selección de empresa) o el código
HTTP. `EditUser` sin código devuelve 403 porque el usuario solo puede abrir su
propio perfil. `Files` sin fichero devuelve 404.

Controladores: 95. Peticiones: 3342. Fugas: 0.

| Clasificación | Controladores |
|---|---|
| administración | 20 |
| autoservicio | 1 |
| compartido | 36 |
| empresa | 33 |
| no soportado | 1 |
| público | 4 |

| Controlador | Clasificación | Usuario restringido | Pestañas | Peticiones | Dato propio visible | Fugas |
|---|---|---|---|---|---|---|
| About | público | abre | 0 | 32 | — | 0 |
| AdminPlugins | administración | denegado (redirige) | 0 | 1 | — | 0 |
| ConfigEmail | no soportado | denegado (redirige) | 0 | 1 | — | 0 |
| CopyModel | administración | denegado (redirige) | 0 | 1 | — | 0 |
| Dashboard | administración | denegado (redirige) | 0 | 1 | — | 0 |
| DocumentStitcher | empresa | abre | 0 | 32 | — | 0 |
| EditAgenciaTransporte | compartido | abre | 0 | 32 | — | 0 |
| EditAgente | compartido | abre | 8 | 56 | sí | 0 |
| EditAlbaranCliente | empresa | abre | 1 | 35 | — | 0 |
| EditAlbaranProveedor | empresa | abre | 1 | 35 | — | 0 |
| EditAlmacen | empresa | abre | 0 | 65 | sí | 0 |
| EditApiKey | administración | denegado (redirige) | 0 | 1 | — | 0 |
| EditAsiento | empresa | abre | 1 | 71 | sí | 0 |
| EditAtributo | compartido | abre | 0 | 32 | — | 0 |
| EditAttachedFile | administración | denegado (redirige) | 0 | 1 | — | 0 |
| EditCiudad | compartido | abre | 0 | 32 | — | 0 |
| EditCliente | compartido | abre | 11 | 130 | sí | 0 |
| EditCodigoPostal | compartido | abre | 0 | 32 | — | 0 |
| EditConceptoPartida | compartido | abre | 0 | 32 | — | 0 |
| EditContacto | compartido | abre | 3 | 41 | — | 0 |
| EditCronJob | administración | denegado (redirige) | 0 | 1 | — | 0 |
| EditCuenta | empresa | abre | 2 | 71 | sí | 0 |
| EditCuentaBanco | empresa | abre | 0 | 69 | sí | 0 |
| EditCuentaEspecial | compartido | abre | 0 | 32 | — | 0 |
| EditDiario | compartido | abre | 0 | 32 | — | 0 |
| EditDivisa | compartido | abre | 0 | 64 | sí | 0 |
| EditEjercicio | empresa | abre | 4 | 89 | sí | 0 |
| EditEmailNotification | administración | denegado (redirige) | 0 | 1 | — | 0 |
| EditEmailSent | administración | denegado (redirige) | 0 | 1 | — | 0 |
| EditEmpresa | administración | denegado (redirige) | 0 | 1 | — | 0 |
| EditEstadoDocumento | compartido | abre | 0 | 32 | — | 0 |
| EditFabricante | compartido | abre | 0 | 32 | — | 0 |
| EditFacturaCliente | empresa | abre | 3 | 83 | sí | 0 |
| EditFacturaProveedor | empresa | abre | 3 | 83 | sí | 0 |
| EditFamilia | compartido | abre | 4 | 56 | sí | 0 |
| EditFormaPago | empresa | abre | 0 | 65 | sí | 0 |
| EditFormatoDocumento | empresa | abre | 0 | 65 | sí | 0 |
| EditGrupoClientes | compartido | abre | 0 | 32 | — | 0 |
| EditImpuesto | compartido | abre | 0 | 38 | sí | 0 |
| EditLogMessage | administración | denegado (redirige) | 0 | 1 | — | 0 |
| EditPageOption | administración | denegado (redirige) | 0 | 1 | — | 0 |
| EditPais | compartido | abre | 0 | 64 | sí | 0 |
| EditPedidoCliente | empresa | abre | 1 | 35 | — | 0 |
| EditPedidoProveedor | empresa | abre | 1 | 71 | sí | 0 |
| EditPresupuestoCliente | empresa | abre | 1 | 71 | sí | 0 |
| EditPresupuestoProveedor | empresa | abre | 1 | 35 | — | 0 |
| EditProducto | compartido | abre | 7 | 67 | sí | 0 |
| EditProveedor | compartido | abre | 11 | 130 | sí | 0 |
| EditProvincia | compartido | abre | 0 | 32 | — | 0 |
| EditPuntoInteresCiudad | compartido | abre | 0 | 32 | — | 0 |
| EditReciboCliente | empresa | abre | 0 | 65 | sí | 0 |
| EditReciboProveedor | empresa | abre | 0 | 32 | sí | 0 |
| EditRetencion | compartido | abre | 0 | 34 | sí | 0 |
| EditRole | administración | denegado (redirige) | 0 | 1 | — | 0 |
| EditSecuenciaDocumento | empresa | abre | 0 | 32 | sí | 0 |
| EditSerie | compartido | abre | 0 | 32 | — | 0 |
| EditSettings | administración | denegado (redirige) | 0 | 1 | — | 0 |
| EditSubcuenta | empresa | abre | 0 | 65 | sí | 0 |
| EditTarifa | compartido | abre | 0 | 32 | — | 0 |
| EditUser | autoservicio | denegado (403) | 0 | 1 | — | 0 |
| EditWorkEvent | administración | denegado (redirige) | 0 | 1 | — | 0 |
| Files | público | 404 | 0 | 1 | — | 0 |
| ListAgenciaTransporte | compartido | abre | 1 | 35 | — | 0 |
| ListAgente | compartido | abre | 1 | 35 | — | 0 |
| ListAlbaranCliente | empresa | abre | 2 | 38 | sí | 0 |
| ListAlbaranProveedor | empresa | abre | 2 | 38 | sí | 0 |
| ListAlmacen | empresa | abre | 1 | 35 | sí | 0 |
| ListAsiento | empresa | abre | 3 | 41 | sí | 0 |
| ListAtributo | compartido | abre | 2 | 38 | — | 0 |
| ListAttachedFile | administración | denegado (redirige) | 0 | 1 | — | 0 |
| ListCliente | compartido | abre | 4 | 44 | sí | 0 |
| ListCuenta | empresa | abre | 3 | 41 | sí | 0 |
| ListEjercicio | empresa | abre | 1 | 35 | sí | 0 |
| ListEmpresa | administración | denegado (redirige) | 0 | 1 | — | 0 |
| ListFabricante | compartido | abre | 1 | 35 | — | 0 |
| ListFacturaCliente | empresa | abre | 4 | 44 | sí | 0 |
| ListFacturaProveedor | empresa | abre | 4 | 44 | sí | 0 |
| ListFamilia | compartido | abre | 1 | 35 | — | 0 |
| ListFormaPago | empresa | abre | 2 | 38 | sí | 0 |
| ListImpuesto | compartido | abre | 2 | 38 | — | 0 |
| ListLogMessage | administración | denegado (redirige) | 0 | 1 | — | 0 |
| ListPais | compartido | abre | 6 | 42 | — | 0 |
| ListPedidoCliente | empresa | abre | 2 | 38 | sí | 0 |
| ListPedidoProveedor | empresa | abre | 2 | 38 | sí | 0 |
| ListPresupuestoCliente | empresa | abre | 2 | 38 | sí | 0 |
| ListPresupuestoProveedor | empresa | abre | 2 | 38 | sí | 0 |
| ListProducto | compartido | abre | 3 | 41 | sí | 0 |
| ListProveedor | compartido | abre | 2 | 38 | sí | 0 |
| ListSerie | compartido | abre | 1 | 35 | — | 0 |
| ListTarifa | compartido | abre | 1 | 35 | — | 0 |
| ListUser | administración | denegado (redirige) | 0 | 1 | — | 0 |
| MegaSearch | administración | denegado (redirige) | 0 | 1 | — | 0 |
| Myfiles | público | abre | 0 | 32 | — | 0 |
| Root | público | denegado (redirige) | 0 | 1 | — | 0 |
| SendMail | administración | denegado (redirige) | 0 | 1 | — | 0 |

## Limitaciones

- La auditoría comprueba lo que el servidor envía a un usuario restringido.
  No cubre los plugins que no son del núcleo: cada plugin declara lo suyo en
  `multicompany.json`, y los plugins hermanos tienen sus propias pruebas.
- Los administradores ven todas las empresas por diseño. Solo se audita al
  usuario restringido.
