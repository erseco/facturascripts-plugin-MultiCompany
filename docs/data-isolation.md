# Inventario de aislamiento de datos

La fuente de verdad es `Lib/OwnershipRegistry.php`. Clasifica cada modelo como
propiedad directa, indirecta, dato maestro compartido, administración global o
no soportado. Ningún recurso se considera seguro por el mero hecho de no tener
columna `idempresa`.

## Matriz de compatibilidad y aislamiento

| Recurso | Propiedad | Protección lectura | Protección escritura | Limitaciones |
|---|---|---|---|---|
| Facturas, albaranes, pedidos y presupuestos de cliente/proveedor | Directa (`idempresa`) | Filtro antes de la consulta + ficha | Guarda de empresa y referencias | Totales por empresa; PDFs se generan del documento acotado |
| Líneas de documentos | Indirecta (documento padre) | Filtro por padre | Guarda del padre y de la empresa | El padre debe existir y ser de la empresa |
| Ejercicios | Directa | Filtro + ficha | Guarda de empresa | Series son globales en el núcleo |
| Asientos | Directa | Filtro + ficha | Guarda de empresa + ejercicio | Datos contables heredados del ejercicio |
| Partidas | Indirecta (`idasiento`) | Filtro por asiento | Se comprueban el asiento y su ejercicio | Sin `idempresa` propio |
| Pagos de cliente y proveedor | Indirecta (`idrecibo`) | Filtro por recibo | Se comprueban recibo y forma de pago | El recibo determina la empresa |
| Cuentas y subcuentas | Indirecta (`codejercicio`) | Filtro por ejercicios de la empresa | Guarda del ejercicio | Plan contable por ejercicio |
| Recibos | Directa | Filtro + ficha | Guarda + referencias | `idfactura` se valida |
| Cuentas bancarias, formas de pago, formatos y secuencias | Directa | Filtro + ficha | Guarda de empresa | Configuración por empresa |
| Almacenes | Directa | Filtro + ficha | Guarda de empresa | - |
| Stock (`Join\StockProducto`) | Indirecta (almacén) | Limitado a almacenes de la empresa | Sin escritura desde la vista | El join no tiene `idempresa` |
| Clientes y proveedores | Ficha compartida | Catálogo de empresa en los listados ordinarios y sus selectores | Rol nativo y comprobación de la empresa al vincular | Una misma ficha puede figurar en varias empresas |
| Contactos y cuentas de terceros | Compartido | Las pestañas de los listados de clientes y proveedores se acotan por el titular | Permisos nativos | Los cambios se reflejan en la ficha común |
| Productos y variantes | Ficha compartida | Catálogo por producto. La variante sigue al producto | Se comprueban los vínculos al borrar la ficha y los almacenes antes de eliminar stock | Precio de ficha y referencias de compra comunes |
| Familias, fabricantes, tarifas | Compartido | Catálogos nativos | Permisos nativos | Comunes a la instalación |
| Impuestos, divisas, países, provincias, ciudades, series, diarios, estados | Compartido | Sin filtro (núcleo) | Permisos nativos | Configuración global |
| Usuarios, empresas, roles, páginas, ajustes, API keys | Administración | Permisos nativos | Permisos nativos + mínimo privilegio | `EditUser` de otro usuario se deniega a restringidos |
| Archivos adjuntos (`attached_files`) | Administración/global | Biblioteca restringida | Permisos nativos | Sin empresa asociada |
| Logotipos de branding | Copia pública controlada | Públicos por diseño | Solo administradores | Separados de los adjuntos de negocio |

## Propiedad directa de empresa

| Tabla | Protección |
|---|---|
| `albaranescli`, `albaranesprov` | Filtro de listado/ficha + guarda de escritura |
| `almacenes` | Filtro de listado/ficha + guarda de escritura |
| `asientos` | Filtro de listado/ficha + guarda de escritura |
| `cuentasbanco` | Filtro de listado/ficha + guarda de escritura |
| `ejercicios` | Filtro de listado/ficha + guarda de escritura |
| `empresas` | Global en la administración; en las pantallas de negocio la lista solo ofrece la empresa activa |
| `facturascli`, `facturasprov` | Filtro de listado/ficha + guarda de escritura |
| `formaspago` | Filtro de listado/ficha + guarda de escritura |
| `formatos_documentos` | Filtro de listado/ficha + guarda de escritura |
| `pedidoscli`, `pedidosprov` | Filtro de listado/ficha + guarda de escritura |
| `presupuestoscli`, `presupuestosprov` | Filtro de listado/ficha + guarda de escritura |
| `recibospagoscli`, `recibospagosprov` | Filtro de listado/ficha + guarda de escritura |
| `regularizacionimpuestos` | Filtro de listado/ficha + guarda de escritura |
| `secuencias_documentos` | Filtro de listado/ficha + guarda de escritura |
| `users` | Administrativo: `idempresa` es la empresa predeterminada nativa |

## Propiedad indirecta

| Recurso | Relación | Protección |
|---|---|---|
| Líneas de documentos | `idfactura`, `idalbaran`, `idpedido`, `idpresupuesto` | Guarda valida el documento padre |
| Partidas | `idasiento` | Se validan el asiento y su ejercicio |
| Pagos | `idrecibo` | El recibo debe pertenecer a la empresa activa |
| Cuentas y subcuentas | `codejercicio` | Guarda valida el ejercicio |
| Facturas y asientos | `codejercicio` | Guarda valida el ejercicio |
| Stock | `codalmacen` | Vistas limitadas a almacenes de la empresa |

## Datos maestros compartidos

| Tabla | Motivo |
|---|---|
| `clientes`, `proveedores`, `productos` | Sin `idempresa` nativo. Las asociaciones explícitas deciden su visibilidad cotidiana |
| `variantes`, `contactos` | Las fichas del titular son comunes |
| `familias`, `fabricantes` | Catálogo global |
| `impuestos`, `divisas`, `paises`, `provincias`, `ciudades` | Catálogo global |
| `series`, `diarios` | Configuración global del núcleo |
| `estados_documentos` | Catálogo global |
| `roles`, `roles_access`, `roles_users` | Autorización nativa |

La visibilidad del catálogo es independiente de la propiedad. En los listados
ordinarios, las búsquedas y las exportaciones se añade la condición antes de
contar y paginar. En los diálogos de compra y venta se aplica también a los
resultados de búsqueda. El listado de stock se determina por almacén, de modo
que siguen visibles las unidades reales aunque se quite un vínculo.

**Ver catálogo completo** permite localizar fichas sin vínculo o utilizadas por
otra empresa. Su alcance es la lista principal solicitada. La búsqueda general
y los nuevos documentos no heredan esa opción. Abrir la ficha no la vincula.
Para asociar o desvincular hacen falta permiso nativo de edición, acceso a la
ficha y confirmación con la empresa activa. Un vínculo no concede esos permisos.

La migración conserva las fichas anteriores sin inventar relaciones. Eliminar
el vínculo nunca borra la ficha ni el historial. No se puede borrar una ficha
asociada a otra empresa. Las bajas de producto y variante y el cambio a
**Sin stock** se detienen si retirarían existencias de otra empresa. Consulta
el [motivo de esta decisión](adr/0010-catalogo-por-empresa.md).

## Archivos y branding

| Recurso | Comportamiento |
|---|---|
| `attached_files` | Biblioteca global; controlador y búsqueda/subida de widgets restringidos a no administradores |
| `/MyFiles/*` | Servido por el núcleo con token de instalación; no atribuible a empresa |
| Logos de aplicación | Copiados a `MyFiles/Public/multicompany-branding/` con extensión de imagen validada |
| PDFs generados | Se generan desde el documento acotado; el archivo resultante no lleva empresa |

## Controladores

`ControllerPolicy` clasifica controladores como públicos, compartidos, de
empresa, administrativos o no soportados. Lo desconocido se deniega a usuarios
no administradores. `ActionPolicy` conserva las acciones nativas del núcleo y
de este plugin, da a los plugins de terceros las acciones genéricas y las que
declaren en `multicompany.json`, y en los controladores de empresa exige que
`idempresa`, `codejercicio`/`exercise` e `idformat` sean de la empresa activa
(ADR 0008).

Las cuentas bancarias de clientes (`cuentasbcocli`) y proveedores
(`cuentasbcopro`) son datos maestros compartidos, como sus titulares: no son
cuentas de la empresa (`cuentasbanco`).

## Bloqueado o no soportado para usuarios restringidos

| Funcionalidad | Decisión |
|---|---|
| API (`/api/*`) con clave de no administrador | 403: la API del núcleo no acepta contexto de empresa |
| Panel de inicio global (`Dashboard`) | Redirigido a la página segura de empresa |
| Informes contables globales y búsqueda global | Redirigidos/bloqueados si no están acotados |
| Biblioteca global de archivos | Bloqueada en controladores y widgets |
| Tareas CLI/cron | No heredan la selección del navegador. La tarea puede establecer la empresa de cada registro en el servidor |

## Nunca se hace

- Reasignar registros contables existentes a otra empresa.
- Duplicar tablas maestras por empresa.
- Añadir `idempresa` indiscriminadamente a tablas del núcleo.
- Modificar los archivos `Dinamic` generados.
- Afirmar aislamiento completo cuando el esquema no lo permite.
