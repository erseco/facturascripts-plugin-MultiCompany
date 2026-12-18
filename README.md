# MultiCompany para FacturaScripts

[![codecov](https://codecov.io/gh/erseco/facturascripts-plugin-MultiCompany/branch/main/graph/badge.svg)](https://codecov.io/gh/erseco/facturascripts-plugin-MultiCompany)

Un plugin de contexto de empresa y productividad para quienes trabajan con
varias empresas en una sola instalación de FacturaScripts. Ayuda a no
equivocarse de empresa:

- deja siempre a la vista la empresa activa (nombre, color y logotipo);
- filtra los datos de trabajo por esa empresa;
- aplica los valores por defecto de cada empresa;
- guía el cambio de empresa cuando abres un registro de otra;
- impide escrituras cruzadas entre empresas por descuido.

Está pensado para asesorías, administradores y equipos de una misma
organización. No es un sistema multi-inquilino: si las empresas no confían entre
sí, usa una instalación de FacturaScripts para cada una.

> **Si usas MultiCompany 0.5 o anterior**, actualiza primero FacturaScripts
> a la última versión estable compatible, como mínimo 2026.7. Actualiza después
> el plugin a 0.6 o posterior. Consulta la [matriz de versiones y medidas
> de actualización](SECURITY.md).

<a href="https://erseco.github.io/facturascripts-playground/?blueprint=https%3A%2F%2Fraw.githubusercontent.com%2Ferseco%2Ffacturascripts-plugin-MultiCompany%2Frefs%2Fheads%2Fmain%2Fblueprint.json">
  <img src="https://raw.githubusercontent.com/erseco/facturascripts-playground/main/ogimage.png" alt="Probar MultiCompany en FacturaScripts Playground" width="220">
</a><br>
<small><a href="https://erseco.github.io/facturascripts-playground/?blueprint=https%3A%2F%2Fraw.githubusercontent.com%2Ferseco%2Ffacturascripts-plugin-MultiCompany%2Frefs%2Fheads%2Fmain%2Fblueprint.json">Probar en FacturaScripts Playground</a></small>

![Selección obligatoria de empresa](.github/screenshot-select-company.png)

## Qué aporta

FacturaScripts ya permite tener varias empresas y asignar una empresa
predeterminada a cada usuario. MultiCompany convierte esas piezas nativas en un
flujo de trabajo seguro:

- **Selección obligatoria tras autenticarse**, incluso para administradores y
  aunque el usuario solo tenga una empresa.
- **Permisos explícitos usuario-empresa** con política de denegación por
  defecto para los no administradores.
- **Selector global de empresa** en la barra de navegación, sin cerrar sesión.
- **Colores y logotipos por empresa**, aplicados de inmediato al cambiar.
- **Contexto de empresa por sesión de navegador**, sin depender de la
  preferencia guardada en el usuario.
- **Filtrado y autorización en el servidor** de listados, fichas y escrituras.
- **Cambio guiado**: al abrir un enlace a un registro de otra empresa asignada,
  se pregunta si quieres cambiar a esa empresa y abrirlo.
- **Empresa visible en los formularios** de ventas, compras y asientos, y en el
  título de la pestaña del navegador.

## Selección obligatoria de empresa

Después de cada autenticación, la primera pantalla es la selección de empresa:

```
Login → Seleccionar empresa → Aplicación FacturaScripts
```

- Se muestra siempre tras una sesión nueva, también al administrador.
- No se preselecciona la empresa anterior ni la predeterminada.
- La selección se conserva durante la navegación normal de esa sesión.
- Al cerrar sesión (o al caducar la sesión) se pierde: el token de selección se
  firma con un secreto de instalación exclusivo del servidor y se vincula a la
  `logkey` del usuario, que FacturaScripts renueva en cada login y logout.
- La firma usa una clave privada fuera de la raíz web. Consulta la
  [configuración y rotación de la clave](SECURITY.md#secretos).
- La validez por defecto es de 30 días y se puede ajustar con
  `FS_MULTICOMPANY_SELECTION_TTL` en `config.php`.
- Un acceso directo por URL antes de seleccionar se redirige a la pantalla de
  selección; el destino seguro se conserva.
- Los usuarios sin ninguna empresa autorizada ven un mensaje claro y pueden
  cerrar sesión. Nunca se les concede acceso a todas las empresas como
  solución de emergencia.

![Selector de empresa en la barra de navegación](.github/screenshot-switcher.png)

## Permisos usuario-empresa

La relación muchos-a-muchos se guarda en la tabla
`multicompany_user_company` (clave única `nick + idempresa`, claves foráneas
con borrado en cascada).

| Usuario | Atlántico | Teide | Norte |
|---|---|---|---|
| Administrador | Sí | Sí | Sí |
| Contable | Sí | Sí | No |
| Usuario restringido | No | No | Sí |
| Usuario sin empresa | No | No | No |

- Los administradores conservan el privilegio global nativo.
- Los demás usuarios solo ven las empresas asignadas explícitamente.
- Una asignación no concede permisos de rol adicionales: los permisos de
  página de FacturaScripts siguen aplicándose.
- Los permisos se revalidan en cada petición: una revocación surte efecto sin
  que el usuario tenga que volver a iniciar sesión.
- Solo los administradores pueden crear, modificar o eliminar asignaciones.

Desde **Administración → Usuarios → (usuario)** se añade la pestaña
**Empresas**, con las asignaciones actuales y un botón para asignar todas las
empresas existentes en ese momento. Las empresas creadas después no se asignan
automáticamente. **Administración → Asignaciones usuario-empresa** ofrece la
visión centralizada.

![Asignaciones usuario-empresa](.github/screenshot-user-companies.png)

## Selector global de empresa

Una vez seleccionada, la empresa activa aparece en la barra de navegación con
su logotipo (o inicial y color), su etiqueta y un punto de color. El desplegable
permite:

- Cambiar a otra empresa autorizada.
- Volver a la pantalla completa de selección.
- Ir al inicio de la empresa activa.

El cambio se hace mediante una petición POST autenticada y protegida con el
token CSRF nativo. El identificador de empresa enviado por el navegador se
valida siempre en el servidor.

## Política de controladores y acciones

No se usa el prefijo del nombre (`Edit*`, `List*`) como frontera de
autorización. Cada controlador se clasifica explícitamente como público,
compartido, de empresa, administrativo o no soportado:

- Un controlador de empresa se acota por la empresa activa.
- Las fichas compartidas conservan los permisos nativos. Los listados de
  clientes, proveedores y productos muestran el catálogo de la empresa activa.
- Un controlador administrativo queda sujeto a los permisos nativos; para no
  administradores se aplica mínimo privilegio (salvo las páginas de autoservicio
  del propio usuario).
- Un controlador desconocido se deniega a usuarios no administradores.

Las acciones de los controladores del núcleo y de MultiCompany quedan sujetas a
los permisos nativos; en los controladores de empresa se comprueba además que
la empresa, el ejercicio y el registro de la petición sean de la empresa
activa. Los controladores de otros plugins tienen las acciones genéricas de los
controladores base y las que declaren.

### Integración con otros plugins: `multicompany.json`

Los plugins compatibles declaran en un archivo `multicompany.json`, en su raíz,
de quién son sus datos, qué páginas funcionan dentro de una empresa y qué
acciones propias tienen. El archivo no crea ninguna dependencia: sin
MultiCompany se ignora.

```json
{
    "version": 1,
    "models": {
        "Foo": "company",
        "FooLine": { "parent": "Foo", "key": "idfoo" },
        "Bar": "shared"
    },
    "controllers": { "FooDashboard": "company" },
    "actions": { "EditFoo": ["custom-action"] }
}
```

La especificación completa (tipos de propiedad, deducción de controladores,
acciones, consultas propias, tareas programadas, declaraciones inválidas y
conflictos) está en [docs/multicompany-json.md](docs/multicompany-json.md), con
su [JSON Schema](docs/multicompany.schema.json). Puntos clave:

- La deducción solo cubre las vistas estándar de las páginas `EditFoo`/`ListFoo`
  nativas. Las consultas propias, las acciones propias y cualquier dato
  adicional que muestre un plugin son responsabilidad de ese plugin:
  MultiCompany no garantiza el aislamiento de cualquier plugin de terceros.
- Una declaración inválida, contradictoria o de una versión desconocida deja el
  modelo o la página sin soporte. Nunca produce una consulta sin filtro, y nunca
  hace que gane la declaración más permisiva de otro plugin. Los administradores
  ven el motivo en la página de inicio de MultiCompany.
- Un plugin no puede reclasificar los modelos ni los controladores del núcleo.
- Una declaración expresa lo que afirma el autor del plugin: revisa sus
  consultas y permisos antes de confiar en ella. Las escrituras SQL directas no
  pasan por los controles de los formularios.

## Datos de demostración

La demo (tres empresas ficticias, usuarios, ejercicios, almacenes, asientos y
facturas) es código de desarrollo. Se separa de la funcionalidad de producción:

- Se excluye del ZIP de producción (controlador, vista, aprovisionador, modelo
  de registro y tabla de demo).
- Solo se habilita con la configuración explícita `MultiCompany.demo_enabled`
  y, en el Playground, desde la pantalla de selección.
- Nunca reutiliza ni modifica empresas, usuarios, roles o adjuntos reales: cada
  registro que crea queda registrado en `multicompany_demo` y se identifica por
  su nombre o prefijo.
- Es idempotente: ejecutarla de nuevo reutiliza sus propios registros y no
  duplica datos.
- Si hay colisiones de nombres crea registros nuevos con sufijo, nunca toca los
  existentes.
- Cualquier fallo revierte la transacción y se informa; no se ignoran errores.

## Identidad visual por empresa

En **Administración → Empresas → (empresa)** se añade la sección
**Identidad visual de la aplicación**:

- Nombre de aplicación y etiqueta corta opcionales.
- Color primario (selector de color nativo, validado en el servidor).
- Logotipo de aplicación público. Usa PNG, JPEG, GIF o WebP de hasta 2 MiB
  y 2048 píxeles por lado. Se publica una copia PNG y se conserva el original.
- Botón para restablecer la identidad.

El color se aplica con variables CSS de Bootstrap (`--bs-primary`,
`--bs-primary-rgb`), y el texto de la barra se ajusta según el contraste WCAG.
Si no hay color configurado se usa el color por defecto; si no hay logotipo de
aplicación se reutiliza el logotipo nativo de la empresa.

![Identidad visual de empresa](.github/screenshot-branding.png)

### Capturas del flujo

<p>
  <img src=".github/screenshot-company-atlantico.png" alt="Empresa Atlántico en azul" width="360">
  <img src=".github/screenshot-company-teide.png" alt="Empresa Teide en verde" width="360">
  <img src=".github/screenshot-company-list.png" alt="Listado acotado a la empresa activa" width="360">
</p>

El logotipo de aplicación usa una columna propia (`mc_idlogo`) y **no**
sustituye a `Empresa::idlogo`, que es el que usan las facturas y documentos
legales. Cambiar el branding no altera los PDF legales.

## Empresas y contexto contable

Cada empresa mantiene su propio contexto:

- Ejercicios, asientos, cuentas, subcuentas y partidas.
- Facturas, albaranes, pedidos y presupuestos de cliente y proveedor.
- Pagos, recibos, cuentas bancarias, formas de pago y secuencias de documentos.
- Almacenes, series documentales (globales en el esquema del núcleo) y
  numeración por ejercicio/empresa.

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
El balance de comprobación y el resumen de impuestos se describen en
[Informes contables por empresa](#informes-contables-por-empresa).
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
siguen compartidos. Al crear un documento de compra o venta, el selector
ofrece los almacenes activos de la empresa seleccionada. El servidor comprueba
el almacén al guardar. Para trabajar en otra empresa, cambia primero desde la
barra y abre un documento nuevo. Si envías un formulario anterior al cambio,
se rechaza y debes revisarlo en su empresa de origen.

![Ventas de la empresa activa](.github/screenshot-sales.png)

![Diario con facturas y cobros](.github/screenshot-journal.png)

## Informes contables por empresa

En **Contabilidad** se añaden dos informes acotados a la empresa activa y
al ejercicio seleccionado:

- **Balance de comprobación**: saldo inicial, debe, haber y saldo final por
  subcuenta. Por defecto excluye los asientos de regularización y de cierre,
  para ver los saldos antes del cierre del ejercicio; una casilla permite
  incluirlos.
- **Resumen de impuestos**: IVA/IGIC repercutido y soportado por empresa, con
  recargo, retenciones y diferencia de gestión. Los totales son los guardados
  en cada factura y el desglose por tipo lo calcula el `Calculator` nativo
  (descuentos globales, suplidos y recargo incluidos). Si una factura antigua
  ya no cuadra con sus líneas, se avisa y queda fuera del desglose.

Cada informe permite elegir ejercicio y rango de fechas; sin fechas se usa el
ejercicio completo. La exportación a PDF o CSV lleva las mismas columnas que la
pantalla y el periodo en el título, y se rechaza si el periodo pedido no es
válido. Los ejercicios de otra empresa no se pueden solicitar por URL: el
servidor valida el ejercicio contra la empresa activa.

Son **resúmenes de gestión**, no cuentas anuales oficiales ni declaraciones
fiscales. Los informes de balance de situación y pérdidas y ganancias se han
retirado porque la clasificación por el primer dígito de la cuenta no es
correcta según el Plan General Contable español. La presentación de impuestos,
la conciliación bancaria avanzada y el cierre/apertura de ejercicios siguen
fuera del flujo validado y documentados como limitaciones.

## Clientes, proveedores y productos

Las altas realizadas con una empresa activa se añaden a su catálogo. Para
usar una ficha existente, abre **Ver catálogo completo** en el listado,
busca la ficha y pulsa **Vincular a esta empresa**. Comprueba el nombre de
la empresa en la barra superior antes de confirmar. La opción requiere
permiso de edición sobre la ficha. **Volver a mi empresa** restaura el
listado habitual.

La ficha es única. Los cambios de nombre, dirección o descripción se ven en
todas las empresas que la usan. **Desvincular de esta empresa** solo quita
la asociación actual. La ficha y los documentos anteriores se conservan.
Si otra empresa tiene la ficha vinculada, el plugin impide borrarla desde
la empresa activa.

Los selectores de venta y compra buscan en el catálogo activo. Si falta
una ficha, vincúlala desde su listado antes de volver al documento.
La consulta de artículos vendidos a un cliente muestra el último precio
facturado por esa empresa. Los importes de compra asociados al proveedor
y los datos de la ficha del producto siguen siendo compartidos.

## Datos compartidos y aislamiento

FacturaScripts no aísla todas las tablas por empresa. MultiCompany filtra lo
que el esquema del núcleo permite filtrar y documenta el resto:

| Tipo de dato | Ejemplos | Comportamiento |
|---|---|---|
| Propiedad directa de empresa | `facturascli`, `facturasprov`, `asientos`, `ejercicios`, `almacenes`, `cuentasbanco`, `recibospagos*` | Filtrar por `idempresa` y validar en escritura |
| Propiedad indirecta | líneas de documentos, partidas, subcuentas | Validar por el padre (`idfactura`, `idasiento`, `codejercicio`) |
| Catálogo por empresa | `clientes`, `proveedores`, `productos` | Una ficha compartida con vínculos explícitos. El catálogo completo sigue disponible según los permisos nativos |
| Datos comunes | `familias`, `impuestos`, `divisas`, `series` | Compartidos entre empresas, como en el núcleo |
| Configuración global | `settings`, `pages`, `roles`, `attached_files` | Administrativa, no se filtra |
| Archivos adjuntos | biblioteca global de archivos | Restringida para no administradores; ver limitaciones |

El detalle completo está en [`docs/data-isolation.md`](docs/data-isolation.md).

### Qué garantiza cada capa

| Capa | Qué hace | Qué no hace |
|---|---|---|
| Contexto de trabajo | La empresa activa filtra listados y fija valores por defecto | No limita por sí solo el acceso a otras empresas asignadas |
| Asignaciones usuario-empresa | El servidor rechaza activar o abrir registros de empresas no asignadas | No decide qué acciones puede ejecutar cada usuario |
| Permisos de rol nativos | Deciden qué páginas y acciones puede usar cada usuario | No saben de empresas |
| Guardas de escritura | Impiden crear o mover registros a otra empresa y mezclar documentos, asientos, almacenes, formas de pago o ejercicios de empresas distintas | No sustituyen las reglas de negocio del núcleo |
| Operaciones globales | Se detienen antes de empezar si tocarían otra empresa, o quedan para administradores | No se reescriben para una sola empresa |
| Datos maestros comunes | Se comparten como en el núcleo y se rotulan como comunes | No se aíslan por empresa |
| Rotulado y filtrado visual | Ayudan a no equivocarse | No son una barrera de seguridad por sí solos |

### Nativo, MultiCompany y multi-tenant

- **Nativo de FacturaScripts**: varias empresas, una empresa predeterminada por
  usuario y datos con `idempresa` en las tablas que lo soportan. No hay
  autorización por empresa ni selección obligatoria.
- **MultiCompany**: añade autorización por empresa, contexto de sesión,
  selección obligatoria, branding y filtrado/validación sobre los puntos de
  extensión soportados.
- **Multi-tenant completo**: exigiría aislar también datos maestros, archivos,
  API, tareas de fondo y todas las consultas del núcleo. MultiCompany **no**
  garantiza esa separación completa; para inquilinos que no confían entre sí
  sigue siendo recomendable una instalación independiente por inquilino.

## Aviso al desactivar el plugin

> **Importante**: las restricciones de acceso por empresa las aporta
> MultiCompany. Si desactivas el plugin, los usuarios vuelven al comportamiento
> nativo de FacturaScripts y pueden ver los datos de todas las empresas que su
> rol permita. Los datos de asignación y branding se conservan, pero dejan de
> aplicarse. No desactives el plugin si dependes de sus restricciones en un
> entorno con usuarios no confiables.

## Requisitos

- FacturaScripts 2026.7 o superior. Se comprueban versiones concretas en Docker y CI.
  Desde la 2026.7 el núcleo firma las consultas de los autocompletados y
  desplegables (`autocomplete`, `select`, `datalist`). En versiones anteriores,
  cualquier usuario con acceso a una ficha puede consultar cualquier tabla con
  ellas, también datos de otras empresas y de administración. MultiCompany no
  puede impedirlo por su cuenta, así que desde la 0.6 no se activa en esas
  versiones.
- PHP 8.1 o superior (matriz de CI: 8.1, 8.2, 8.3, 8.4 y 8.5).
- MySQL o MariaDB (verificado) y SQLite (verificado en CI contra la rama de
  soporte SQLite del núcleo, que es la que usa el Playground).

## Instalación

1. Descarga el ZIP desde la forja de plugins de FacturaScripts o desde las
   releases de GitHub.
2. En FacturaScripts, ve a **Administración → Plugins**, sube el ZIP y activa
   **MultiCompany**.
3. El despliegue crea la tabla `multicompany_user_company` y añade las columnas
   de branding a `empresas` de forma idempotente.

## Configuración inicial

1. Entra como administrador. La primera vez se te pedirá seleccionar empresa;
   como administrador puedes seguir accediendo a **Empresas** y **Usuarios**
   antes de seleccionar, para configurar el sistema. Puedes ir a
   **Administración → Empresas** para crear las que necesites.
2. Crea o revisa los usuarios en **Administración → Usuarios**.
3. En la pestaña **Empresas** de cada usuario asigna las empresas permitidas.
   Los administradores no necesitan asignaciones.
4. En la ficha de cada empresa configura color, logotipo y nombre de
   aplicación.
5. Cierra sesión y comprueba el flujo completo con cada usuario.

## Migración, recuperación y copias de seguridad

Al actualizar desde 0.6 o antes, la tabla de vínculos comienza vacía. Si
faltan fichas en el listado, entra en **Ver catálogo completo** y vincula
las que utilices en esa empresa. Repite el proceso en las demás. No se
deducen asociaciones del historial de facturas ni de las existencias. Los
documentos siguen apuntando a los mismos códigos. Incluye la tabla
`multicompany_catalog` en la copia de seguridad.

- **Actualización desde 0.1**: las asignaciones, el branding y los registros
  contables se conservan. La migración elimina `MyFiles/multicompany.secret`,
  rota la clave de firma y rechaza los tokens emitidos con la clave expuesta:
  cada usuario deberá elegir empresa una vez. Purga la caché del proxy para esa
  URL y no copies la clave antigua a `FS_MULTICOMPANY_SECRET`. Ver el aviso de
  seguridad de 0.2.
- **Migración de permisos**: en una instalación existente, los no
  administradores empiezan sin asignaciones (denegación por defecto). Un
  administrador debe asignarles empresas. Los administradores conservan el
  acceso global.
- **Recuperación**: un administrador puede entrar en Empresas y Usuarios antes
  de seleccionar empresa. Si la tabla de autorización no se puede consultar, el
  plugin responde 503 en lugar de desactivar las restricciones; revisa el log,
  ejecuta `make deploy` (o el despliegue desde el panel) y vuelve a intentarlo.
- **Copias de seguridad**. Guarda la base de datos, los adjuntos de `MyFiles`
  y, por separado, la configuración privada. Si cambia la clave, los usuarios
  tendrán que volver a seleccionar empresa.
- **Desactivar el plugin**: deja de aplicar sus restricciones y vuelve el
  comportamiento nativo. No borres los datos si quieres recuperarlas al
  reactivarlo.

El Playground y el entorno de desarrollo muestran las
[cuentas de demostración](https://github.com/erseco/facturascripts-plugin-MultiCompany/blob/main/docs/demo.md).
Cada acceso inicia una sesión de FacturaScripts con los permisos de esa cuenta.
El ZIP de producción excluye las credenciales y los datos de prueba.

## Desarrollo

```bash
make up          # arranca FacturaScripts + MariaDB (http://localhost:8080)
make upd         # igual, en segundo plano
make down        # para los contenedores
make clean       # para y elimina los volúmenes del entorno aislado
make fresh       # limpia y vuelve a arrancar
make shell       # shell dentro del contenedor
make logs        # logs en directo
make lint        # PHP CodeSniffer
make format      # PHP CS Fixer
make test        # PHPUnit dentro del contenedor
make test-e2e    # Playwright contra el entorno en marcha
make deploy      # redespliega plugins y reconstruye Dinamic
make package VERSION=0.2   # genera dist/MultiCompany-0.2.zip
```

La compatibilidad con SQLite se comprueba en CI con un commit fijado de la rama
de soporte SQLite del núcleo, hasta que esa funcionalidad esté en la rama
principal upstream.

## Pruebas

- Pruebas unitarias de validación de color, contraste, tokens de selección,
  secreto de instalación, política de controladores y redirecciones seguras.
- Pruebas de integración contra una instalación real de FacturaScripts:
  permisos, revocación, contexto de sesión, filtrado de listados, IDOR,
  guardas de escritura de empresa cruzada, formularios obsoletos y
  aprovisionamiento seguro de la demo.
- Pruebas HTTP de seguridad con cookies y peticiones reales contra el servidor
  en marcha (login, selección, manipulación de cookie, logout, denegaciones,
  API, contexto de formulario).
- Suite de navegador con Playwright (`make test-e2e`): autenticación, selección
  obligatoria, tarjetas, branding, selector global, configuraciones de
  administrador, formularios obsoletos entre pestañas, ventas, compras,
  cobros, pagos, diario, mayor CSV, cierre de sesión y móvil.
- Cobertura mínima aplicada en CI sobre la lógica de seguridad (`Lib`, `Model`
  e `Init`), con un umbral del 90 %.

## Empaquetado y release

`make package VERSION=0.2` genera un ZIP con un directorio superior
`MultiCompany/` y sin archivos de desarrollo. Las etiquetas de versión válidas
para FacturaScripts son enteras o con un decimal (`1`, `1.2`). Antes de
publicar nada, el workflow de release comprueba:

- que la etiqueta está en `main`;
- que `facturascripts.ini` ya lleva esa versión (no la corrige);
- que el commit pasó la CI;
- que existen las credenciales de la forja;
- que no hay ya un ZIP publicado para esa etiqueta.

Después crea la release de GitHub con `MultiCompany-VERSION.zip`, publica el
mismo ZIP en la forja y comprueba ambos destinos. El resumen del workflow dice
qué paso se completó. El procedimiento completo, y qué hacer si una publicación
queda a medias, está en [CONTRIBUTING.md](CONTRIBUTING.md#publicar-una-versión).
Un push a `main` solo ejecuta las comprobaciones.

## Playground

![Playground de FacturaScripts con MultiCompany](.github/screenshot-playground.png)

El [blueprint](blueprint.json) carga el plugin desde la rama `main`. El
Playground no permite crear empresas ni usuarios desde el esquema del
blueprint, así que tras el login automático el administrador llega a la
pantalla de selección de empresa y puede crear los datos de demostración
(Atlántico, Teide y Norte) desde el botón **Datos de demostración**. Es un paso
explícito: no se crean datos de demostración automáticamente. El Playground
carga el archivo del repositorio, que sí incluye el código de demo; el ZIP de
producción no lo incluye.

Un segundo blueprint, **experimental**,
[blueprint-ecosystem.json](blueprint-ecosystem.json), carga además
ServiceRenewals, ModelosIGIC, QuickCreate y CommandPalette desde sus ramas
`main`. No es un entorno integrado validado: esas ramas aún no incluyen su
integración con MultiCompany, y ServiceRenewals, ModelosIGIC y QuickCreate
todavía no se ciñen a la empresa activa. Sirve para explorar, no como
demostración de una versión:
[probar con los plugins hermanos (experimental)](https://erseco.github.io/facturascripts-playground/?blueprint=https%3A%2F%2Fraw.githubusercontent.com%2Ferseco%2Ffacturascripts-plugin-MultiCompany%2Frefs%2Fheads%2Fmain%2Fblueprint-ecosystem.json).

## Limitaciones conocidas

- La API del núcleo no tiene parámetro de contexto de empresa: las claves API
  de usuarios no administradores se rechazan mientras MultiCompany está activo.
- La biblioteca global de archivos adjuntos no está aislada por empresa; se
  restringe para no administradores. Los logotipos de branding se copian a una
  carpeta pública propia y nunca se sirven con un token permanente de la
  biblioteca, pero una URL de archivo de negocio ya conocida sigue siendo una
  limitación del núcleo.
- Buscar huecos en la numeración de facturas, contabilizar facturas en bloque
  y actualizar la dirección de los documentos desde la ficha del cliente
  trabajan en el núcleo sobre todas las empresas a la vez: quedan reservadas a
  administradores y su botón se oculta al resto. Contabilizar en bloque y
  actualizar direcciones se detienen además antes de empezar si tocarían
  documentos de otra empresa; entonces hay que hacerlo documento a documento
  desde la empresa de cada uno.
- La búsqueda global del núcleo (`MegaSearch`) es una pantalla de
  administración: muestra a los administradores resultados de todas las
  empresas, como el resto de la administración global, y no está disponible
  para los demás usuarios.
- Las tareas programadas de otros plugins (por ejemplo, las renovaciones) se
  ejecutan sin empresa seleccionada y crean sus documentos en la empresa
  predeterminada, como en el núcleo.
- Los controladores no incluidos en la política explícita se bloquean a no
  administradores. Los plugins de terceros pueden declarar sus modelos,
  controladores y acciones en un archivo `multicompany.json`.
- Los controladores globales (por ejemplo el panel de inicio o los informes
  contables agregados) no están acotados por empresa; para usuarios no
  administradores se redirigen a una página segura.
- Las tareas de cron y los procesos CLI no tienen sesión de navegador: operan
  globalmente, como en el núcleo.
- El núcleo mantiene una única `logkey` por usuario: iniciar sesión en otro
  navegador invalida la sesión anterior. MultiCompany respeta ese
  comportamiento y no comparte la selección entre sesiones.
- No sustituye a una instalación independiente por inquilino cuando se
  necesita aislamiento completo.

## Licencia

LGPL-3.0-or-later. Consulta [LICENSE](LICENSE).
