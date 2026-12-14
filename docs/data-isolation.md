# Inventario de aislamiento de datos

Este documento clasifica los recursos de FacturaScripts que MultiCompany
conoce y el tratamiento que aplica. «Protegido» significa que se aplica el
contexto de empresa en el servidor; «compartido» que el esquema del núcleo no
tiene empresa y no se puede separar sin modificar el núcleo.

## Propiedad directa de empresa (`idempresa` en la tabla)

| Tabla | Protección |
|---|---|
| `albaranescli`, `albaranesprov` | Filtro de listado/ficha + guarda de escritura |
| `almacenes` | Filtro de listado/ficha + guarda de escritura |
| `asientos` | Filtro de listado/ficha + guarda de escritura |
| `cuentasbanco` | Filtro de listado/ficha + guarda de escritura |
| `ejercicios` | Filtro de listado/ficha + guarda de escritura |
| `empresas` | Administrativo: exento del filtro (es la propia empresa) |
| `facturascli`, `facturasprov` | Filtro de listado/ficha + guarda de escritura |
| `formaspago` | Filtro de listado/ficha + guarda de escritura |
| `formatos_documentos` | Filtro de listado/ficha + guarda de escritura |
| `pedidoscli`, `pedidosprov` | Filtro de listado/ficha + guarda de escritura |
| `presupuestoscli`, `presupuestosprov` | Filtro de listado/ficha + guarda de escritura |
| `recibospagoscli`, `recibospagosprov` | Filtro de listado/ficha + guarda de escritura |
| `regularizacionimpuestos` | Filtro de listado/ficha + guarda de escritura |
| `secuencias_documentos` | Filtro de listado/ficha + guarda de escritura |
| `users` | Administrativo: `idempresa` es la empresa predeterminada nativa, no propiedad |

## Propiedad indirecta

| Recurso | Relación | Protección |
|---|---|---|
| Líneas de documentos de venta/compra | `idfactura`, `idalbaran`, `idpedido`, `idpresupuesto` | Guarda valida el documento padre |
| Partidas y pagos | `idasiento` | Guarda valida el asiento y su ejercicio |
| Cuentas y subcuentas | `codejercicio` | Guarda valida el ejercicio |
| Facturas y asientos | `codejercicio` | Guarda valida el ejercicio |
| Recibos | Documento relacionado / empresa directa | Filtro/guarda |
| Stock (`Join\StockProducto`) | `codalmacen` → almacén | Limitado a los almacenes de la empresa activa |

## Datos maestros compartidos

| Tabla | Motivo |
|---|---|
| `clientes`, `proveedores`, `contactos` | Sin `idempresa` en el esquema del núcleo |
| `productos`, `variantes`, `familias`, `fabricantes` | Catálogo global |
| `impuestos`, `divisas`, `paises`, `provincias`, `ciudades` | Catálogo global |
| `series`, `diarios` | Configuración global del núcleo |
| `estados_documentos` | Catálogo global |
| `roles`, `roles_access`, `roles_users` | Autorización nativa de FacturaScripts |

Se muestran a todas las empresas. No se duplican registros ni se añade
`idempresa` a tablas del núcleo.

## Archivos adjuntos y PDFs

| Recurso | Comportamiento |
|---|---|
| `attached_files` | Biblioteca global; se bloquea su controlador y la búsqueda/subida desde widgets para no administradores |
| `/MyFiles/*` | Servido por el núcleo con token de aplicación; no se puede atribuir a una empresa |
| PDFs generados | Se generan desde el documento acotado; el archivo resultante no lleva empresa |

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
