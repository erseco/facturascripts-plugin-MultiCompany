# Arquitectura de MultiCompany 1.0

El plugin añade dos relaciones a FacturaScripts. La de usuario y empresa
controla el acceso. La de empresa y ficha determina qué clientes,
proveedores y productos aparecen en el trabajo diario. Un permiso de página
del núcleo sigue siendo necesario para abrir o modificar cada ficha.

Se han contrastado los ZIP oficiales 2026.7 y 2026.8, la etiqueta 2026.9 y
el desarrollo 2026.91 en [`5073ee9`](https://github.com/NeoRazorX/facturascripts/tree/5073ee9d89385ad42649558cd465b500fdf58db7).
Las [revisiones exactas y pruebas](desarrollo-1.0.md) incluyen la variante
experimental de SQLite. La distribución funciona con el núcleo oficial.

## Una petición de principio a fin

1. **Despliegue.** `Plugins::deploy()` genera las clases de `Dinamic`. El
   plugin usa la clase de `Core` como base de una sustitución y la de
   `Dinamic` para crear modelos de negocio. Editar el código generado
   perdería el cambio en el siguiente despliegue.
2. **Registro.** `Init` instala extensiones de controladores y modelos,
   los modificadores de cabecera de AjaxForms, las funciones Twig y la
   comprobación previa del generador de documentos. El registro se hace
   una vez. `CompanyGate` se ejecuta en cada petición web.
3. **Selección.** `CompanyContext` resuelve la sesión nativa, valida la
   selección y vuelve a comprobar la asignación. Guarda el resultado solo
   para esta petición. `CompanyCatalog` alimenta la interfaz con las
   empresas disponibles. `Catalog` se ocupa exclusivamente de las fichas.
4. **Ruta.** `ControllerPolicy` clasifica la página. `ActionPolicy`
   restringe acciones y comprueba por separado los datos de URL y formulario.
   Una apertura por GET de un documento de otra empresa asignada lleva al
   selector. Se valida el destino interno y se requiere confirmación. Un
   POST de escritura jamás se reenvía a otra empresa.
5. **Usuario y opciones.** El usuario conserva su empresa preferida en la
   base de datos. `Model/User` aplica la activa en memoria. En nuevos
   documentos, `CompanyDefaults` vuelve a comprobar el almacén del autor
   y la forma de pago del titular después de las llamadas nativas.
6. **Lectura.** Las extensiones de `ListController` y `EditController`
   preparan las condiciones antes de consultar. `CompanyScope` usa
   `OwnershipRegistry` para determinar la propiedad y aplica los filtros
   de catálogo por separado. Tras la carga verifica fichas y vistas que
   reemplazan sus condiciones. Los permisos nativos siguen vigentes.
7. **Escritura.** `CompanyWriteGuard` llama a `CompanyWritePolicy` en los
   eventos de los modelos protegidos. Comprueba el propietario persistido,
   el nuevo valor, el padre y las referencias relevantes. El origen de una
   transformación se valida antes de que el generador copie sus líneas.

## Selección, formularios y tareas

El token de selección v2 usa una clave de instalación, caducidad, un valor
aleatorio y las huellas del usuario y de su sesión. La duración predeterminada
es de 30 días. `FS_MULTICOMPANY_SELECTION_TTL` permite ajustarla en segundos.
Al cambiar la sesión, la selección anterior deja de servir. Consulta la
[configuración de la clave](../SECURITY.md#secretos).

El cambio de empresa emplea `multireqtoken` del núcleo. En páginas de
plantilla sin semilla previa, `CompanySwitchForm` la inicializa con el
usuario y limpia únicamente la que creó. La empresa indicada en el formulario
se compara con la selección vigente para detectar pestañas antiguas. Es una
ayuda frente a errores. La autorización se decide con la sesión, los permisos
y los datos persistidos. El JavaScript avisa de cambios sin guardar y la barra
y el título identifican la empresa actual.

El cron web, igual que la consola, trabaja sin selección interactiva.
Una tarea que conoce el propietario puede usar
[`CompanyContext::runFor()`](multicompany-json.md#tareas-programadas)
en código de servidor de confianza. Cada tarea debe filtrar sus consultas y
restaurar el contexto previo, incluso si hay una excepción. Una clave API de
administrador conserva el alcance global del núcleo.

## Almacenamiento y actualización

| Recurso | Decisión |
|---|---|
| `multicompany_user_company` | Unicidad por usuario y empresa. Una cuenta ordinaria sin asignación no entra. |
| `multicompany_catalog` | Una empresa y una clave de cliente, proveedor o producto. Cada par es único. Los vínculos siguen las actualizaciones y bajas de la clave nativa. |
| `empresas` | La extensión XML añade la identidad visual. El logotipo de aplicación se almacena separado del logotipo de documentos. |
| `multicompany_demo` | Solo en desarrollo y Playground. El ZIP de producción excluye la tabla, los controladores y el aprovisionamiento. |

`Init::update()` invalida los datos y campos de empresa en caché, comprueba
ambas tablas, migra la clave antigua, diagnostica declaraciones y rellena
fechas de asignación pendientes. Al instalar, inicializa los modelos nativos de
contactos y stock antes de la primera alta. Así la creación de tablas no
interrumpe la transacción de la primera ficha en MySQL o MariaDB.

`CatalogRecord` guarda la ficha y su vínculo en una sola transacción.
Si la transacción ya existía, el llamador debe deshacerla al recibir un
fallo. La actualización conserva las fichas sin asignar hasta que una persona
las vincula. La desinstalación conserva los datos. Véase la
[decisión sobre el catálogo](adr/0010-catalogo-por-empresa.md).

## Por qué se mantienen estas adaptaciones

La decisión de retirar cada una depende de la versión mínima instalada y de
que pase su prueba de regresión contra el núcleo sin esa adaptación.

| Punto | Comportamiento que sigue requiriendo la adaptación | Qué comprobar antes de retirarla |
|---|---|---|
| `Model/User`, `Model/Empresa` | La empresa guardada en el perfil puede persistirse en un guardado ajeno al cambio de empresa. Al dar de alta otra empresa, el núcleo crea su almacén y su forma de pago en la misma operación. | `UserCompanyContextTest`, `EmpresaBrandingTest`, `Issue1RegressionTest` |
| Ocho clases de documento con `CompanyDefaults` | El núcleo usa preferencias generales en `clear()` y puede sobrescribirlas al aplicar autor o titular. La lógica común está en un solo trait. | `CompanyOptionsTest`, `InvoiceAccountingTest`, ventas y compras en navegador |
| `CompanyScope` y vistas editables | Las listas deben acotarse antes de contar y exportar. Algunas pestañas de edición reemplazan el filtro al cargarse y conservan el cursor previo si el resultado queda vacío. | `CompanyScopeTest`, `NativeControllerAuditHttpTest`, `NativeWorkflowHttpTest` |
| Retirada de botones y `MenuManager` | La navegación nativa solo conoce roles. El núcleo carece de una retirada por acción que cubra grupos y pies de página. La reflexión se limita al árbol de botones. El servidor comprueba la acción aparte. | Botones agrupados en `CompanyScopeTest`, menú y CommandPalette en Chromium |
| `CodeModel`, `CatalogSearch` y `Join/VarianteProducto` | Hay consultas por tabla, por nombre de modelo y por unión. Algunos selectores llaman al modelo directamente. Limitar todo `all()` rompería la búsqueda de duplicados y la recuperación de fichas. | `CodeModelScopeTest`, `CatalogTest`, catálogo completo y alta nativa |
| Controladores y modales de AjaxForms | Las versiones examinadas instancian el modal del núcleo y consultan artículos sin admitir condiciones externas. Los selectores iniciales de 2026.7 y las listas parciales posteriores recorren rutas distintas. | `CatalogTest` y pruebas de compra y venta. El [PR 2113](https://github.com/NeoRazorX/facturascripts/pull/2113) permitiría retirar parte de la adaptación cuando se distribuya. |
| `WidgetSubcuenta` y `ExportManager` | La lista de ejercicios y formatos se obtiene por vías distintas de la vista. Buscar una subcuenta o elegir un formato exige validar la empresa. | `NativeControllerAuditHttpTest`, `CompanyOptionsTest` |
| `CompanyFormBinding`, `DocumentConversionGuard` | Un documento nuevo carece de propietario persistido. Una transformación lee el origen antes de guardar el destino. Se usan los modificadores y eventos nativos. | `CompanyFormBindingTest`, `StaleFormHttpTest`, `DocumentConversionGuardTest`, `RefundHttpTest` |
| `ActionPolicy`, productos y variantes | Las acciones masivas y las bajas de stock pueden operar sin llamar a cada modelo. El control previo comprueba su alcance. Las acciones masivas del núcleo no son atómicas. | `GlobalActionPreflightTest`, `CatalogTest`, `NativeActionScopeHttpTest` |
| `PluginDeclarations` y `OwnershipRegistry` | Los permisos nativos no describen relaciones de terceros. La versión 1 admite hasta dos saltos a un padre con empresa o ejercicio. Las consultas SQL propias necesitan su condición de empresa. | `PluginDeclarationsTest`, `CompanyWritePolicyTest` y las pruebas de cada complemento |

## Al actualizar FacturaScripts

Revisa cambios en las firmas y los lugares que construyen las clases de
`Dinamic`, las consultas nativas y las vistas secundarias. Comprueba la
[matriz de datos](data-isolation.md), repite la
[prueba HTTP](native-audit.md) y revisa la política de cada controlador
nuevo. La [lista de propuestas](upstream-proposals.md) separa las mejoras
del núcleo de las garantías que ofrece la versión distribuida.
