# Arquitectura de MultiCompany

## Resumen

MultiCompany es un plugin nativo de FacturaScripts:

- Sin modificar el núcleo.
- Sin dependencias de pago ni de otros plugins.
- Usando `InitClass`, extensiones de modelos y controladores, XMLViews,
  plantillas Twig de extensión y la API de modelos del núcleo.

## Componentes

```
Init.php
  ├── registra extensiones de controlador (Edit*, List*, EditUser, EditEmpresa)
  ├── adjunta CompanyWriteGuard a los modelos de OwnershipRegistry
  ├── registra funciones Twig de branding y catálogo
  └── ejecuta CompanyGate antes del despacho del controlador

Lib/
  ├── CompanyContext        contexto de empresa de la petición
  ├── SelectionToken        token v2 firmado y contexto de formulario
  ├── SelectionSecret       secreto de instalación exclusivo del servidor
  ├── CompanyAccessManager  política usuario-empresa
  ├── CompanyCatalog        empresas autorizadas para Twig
  ├── CompanyBranding       color, logo y nombres de la empresa
  ├── CompanyLogoStorage    copia pública controlada del logo de branding
  ├── CompanyScope          acotado de vistas antes y después de la consulta
  ├── CompanyWritePolicy    propiedad persistida, referencias y formularios
  ├── CompanyWriteGuard     extensión de modelo (save/update/delete)
  ├── CompanyGate           puerta de entrada y política de rutas
  ├── ControllerPolicy      registro explícito de controladores
  ├── ActionPolicy          acciones permitidas y declaraciones de plugins
  ├── PluginState           estado ready/missing/error
  ├── OwnershipRegistry     clasificación única de propiedad de datos
  ├── FormContextInjector   contexto firmado en formularios POST
  ├── ColorHelper           validación y contraste WCAG
  ├── SafeRedirect          destinos internos sin open redirect
  ├── ControllerAccessTrait acceso mínimo a páginas propias
  └── DemoData              datos ficticios idempotentes (solo desarrollo)
```

## Flujo de una petición web

1. `Plugins::init()` carga las extensiones del plugin.
2. `CompanyGate::handle()` (desde `Init::init()`):
   - comprueba el estado de la tabla de autorización (`ready`, `missing`,
     `error`);
   - deja pasar recursos públicos, login, logout, deploy, cron, API y
     mantenimiento;
   - resuelve el contexto de empresa de la sesión;
   - si hay usuario autenticado y no hay selección, redirige a `SelectCompany`;
   - si la selección existe, revalida la empresa y aplica `ControllerPolicy`
     (y `ActionPolicy` en peticiones no GET);
   - para usuarios no administradores, limita los controladores no acotados.
3. El kernel ejecuta el controlador de FacturaScripts.
4. `Controller::privateCore()` carga el usuario y aplica `User::idempresa` en
   memoria mediante la extensión de `Model\User`.
5. `createViews()` añade el filtro de empresa a las vistas antes de que el
   controlador consulte los datos.
6. Las guardas de modelo validan cualquier escritura y `FormContextInjector`
   añade el contexto firmado a los formularios de la respuesta.

## Selección de empresa

```
v2|<idempresa>|<expira>|<nonce>|<hash nick>|<hash logkey>|<HMAC>
```

- El HMAC usa `MyFiles/multicompany.secret`, generado aleatoriamente y nunca
  accesible al navegador.
- El nonce identifica la generación de la selección: un formulario de una
  selección anterior deja de ser válido aunque se vuelva a la misma empresa.
- La `logkey` solo interviene como hash: no es el secreto de firma.
- El núcleo mantiene una única `logkey` por usuario, por lo que no se promete
  soporte de sesiones simultáneas independientes: un nuevo login invalida las
  anteriores, y MultiCompany respeta ese comportamiento.

## Filtrado y autorización

| Capa | Qué hace |
|---|---|
| `CompanyGate` | Impide navegar sin selección y aplica la política de rutas |
| `ControllerPolicy` | Clasifica controladores; lo desconocido se deniega |
| `ActionPolicy` | Lista explícita de acciones para usuarios restringidos |
| Extensión `EditController` | Verifica la ficha abierta y prepara vistas |
| Extensión `ListController` | Añade condiciones de empresa antes de cargar |
| `Model\CodeModel` | Filtra autocompletados y selectores de negocio |
| `CompanyWriteGuard` | Guarda `saveBefore`, `updateBefore` y `deleteBefore` |
| `Model\User` | Contexto de empresa sin persistencia |
| `Model\MultiCompanyUserCompany` | Validación y autorización de asignaciones |
| `FormContextInjector` | Contexto firmado por el servidor en formularios POST |

## Puntos de extensión usados

- `InitClass::loadExtension()` con `Extension\Controller\EditController`,
  `ListController`, `EditUser` y `EditEmpresa`.
- `ExtensionsTrait` (`createViews`, `loadData`, `execPreviousAction`).
- `ModelClass::addExtension()` para las guardas de los modelos del registro.
- `Extension/Table/empresas.xml` para las columnas de branding.
- `Extension/XMLView/EditUser.xml` y `EditEmpresa.xml`.
- `Extension/View/MenuTemplate_*` para CSS, selector global y JS.
- `Html::addFunction()` para funciones Twig del plugin.

## Declaraciones de terceros

Los plugins compatibles pueden añadir `multicompany.json` en su raíz:

```json
{
  "controllers": { "EditFoo": "company", "ListBar": "shared" },
  "actions": { "EditFoo": ["custom-action"], "*": ["shared-action"] }
}
```

`ControllerPolicy` y `ActionPolicy` leen estas declaraciones de los plugins
activos. Un controlador o una acción no declarados se consideran no
soportados para usuarios restringidos.

## Ciclo de vida

- `init()`: se ejecuta en cada petición; es idempotente y silencioso.
- `update()`: limpia cachés del esquema de `empresas` y rellena
  `created_at` nulos en las asignaciones.
- `uninstall()`: no borra datos para no perder asignaciones ni branding.
