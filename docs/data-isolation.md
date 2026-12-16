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
| Partidas y pagos | Indirecta (`idasiento`) | Filtro por subconsulta al asiento | Guarda del asiento y su ejercicio | Sin `idempresa` propio |
| Cuentas y subcuentas | Indirecta (`codejercicio`) | Filtro por ejercicios de la empresa | Guarda del ejercicio | Plan contable por ejercicio |
| Recibos | Directa | Filtro + ficha | Guarda + referencias | `idfactura` se valida |
| Cuentas bancarias, formas de pago, formatos y secuencias | Directa | Filtro + ficha | Guarda de empresa | Configuración por empresa |
| Almacenes | Directa | Filtro + ficha | Guarda de empresa | - |
| Stock (`Join\StockProducto`) | Indirecta (almacén) | Limitado a almacenes de la empresa | Sin escritura desde la vista | El join no tiene `idempresa` |
| Clientes, proveedores, contactos | Compartido | Sin filtro (núcleo) | Permisos nativos | Saldos e historiales globales |
| Productos, variantes, familias, fabricantes, tarifas | Compartido | Sin filtro (núcleo) | Permisos nativos | Stock acotado en las vistas de empresa |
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
| Partidas y pagos | `idasiento` | Guarda valida el asiento y su ejercicio |
| Cuentas y subcuentas | `codejercicio` | Guarda valida el ejercicio |
| Facturas y asientos | `codejercicio` | Guarda valida el ejercicio |
| Stock | `codalmacen` | Vistas limitadas a almacenes de la empresa |

## Datos maestros compartidos

| Tabla | Motivo |
|---|---|
| `clientes`, `proveedores`, `contactos` | Sin `idempresa` en el esquema del núcleo |
| `productos`, `variantes`, `familias`, `fabricantes` | Catálogo global |
| `impuestos`, `divisas`, `paises`, `provincias`, `ciudades` | Catálogo global |
| `series`, `diarios` | Configuración global del núcleo |
| `estados_documentos` | Catálogo global |
| `roles`, `roles_access`, `roles_users` | Autorización nativa |

Se muestran a todas las empresas. No se duplican registros ni se añade
`idempresa` a tablas del núcleo.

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
| Tareas CLI/cron | Sin contexto de usuario; operan globalmente como en el núcleo |

## Nunca se hace

- Reasignar registros contables existentes a otra empresa.
- Duplicar tablas maestras por empresa.
- Añadir `idempresa` indiscriminadamente a tablas del núcleo.
- Modificar los archivos `Dinamic` generados.
- Afirmar aislamiento completo cuando el esquema no lo permite.
