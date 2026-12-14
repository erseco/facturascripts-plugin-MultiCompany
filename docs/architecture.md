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
  ├── adjunta CompanyWriteGuard a todos los modelos desplegados
  ├── registra funciones Twig de branding y catálogo
  └── ejecuta CompanyGate antes del despacho del controlador

Lib/
  ├── CompanyContext       contexto de empresa de la petición (cookie firmada)
  ├── SelectionToken       firma/validación con la logkey del usuario
  ├── CompanyAccessManager política usuario-empresa
  ├── CompanyCatalog       empresas autorizadas listas para Twig
  ├── CompanyBranding      color, logo y nombres de la empresa
  ├── CompanyScope         filtrado de listados y fichas
  ├── CompanyWritePolicy   validación de escrituras y relaciones
  ├── CompanyWriteGuard    extensión de modelo
  ├── CompanyGate          puerta de entrada y bloques fail-closed
  ├── ColorHelper          validación y contraste WCAG
  ├── SafeRedirect         destinos internos sin open redirect
  ├── ControllerAccessTrait acceso mínimo a páginas propias
  └── DemoData             datos ficticios idempotentes
```

## Flujo de una petición web

1. `Plugins::init()` carga las extensiones del plugin.
2. `CompanyGate::handle()` (desde `Init::init()`):
   - deja pasar recursos públicos, login, logout, deploy, cron, API y manteni-
     miento;
   - resuelve el contexto de empresa de la sesión;
   - si hay usuario autenticado y no hay selección, redirige a `SelectCompany`;
   - si la selección existe, comprueba que la empresa siga autorizada;
   - para usuarios no administradores, limita los controladores no acotados.
3. El kernel ejecuta el controlador de FacturaScripts.
4. `Controller::privateCore()` carga el usuario y aplica `User::idempresa` en
   memoria mediante la extensión de `Model\User`.
5. Las extensiones de listado/ficha aplican el filtro de empresa.
6. Las guardas de modelo validan cualquier escritura.

## Selección de empresa

El token de selección:

```
v1|<idempresa>|<expira>|<HMAC-SHA256(payload + nick, logkey)>
```

- Se guarda en una cookie de sesión (`fsMultiCompany`), `HttpOnly`,
  `SameSite=Lax` y `Secure` bajo HTTPS.
- La clave es la `logkey` del usuario, que el núcleo rota en login y logout.
- No se escribe en `User::idempresa`: el modelo `User` del plugin aplica la
  empresa solo en memoria y restaura el valor de base de datos antes de
  guardar.
- La comprobación incluye que el usuario esté activo y que la empresa exista y
  esté asignada (o que el usuario sea administrador).

## Filtrado y autorización

| Capa | Qué hace |
|---|---|
| `CompanyGate` | Impide navegar sin selección y bloquea controladores globales para restringidos |
| Extensión `EditController` | Verifica que la ficha abierta pertenece a la empresa activa |
| Extensión `ListController` | Añade `idempresa` a las consultas de listado |
| `Model\CodeModel` | Filtra autocompletados y selectores de tablas con empresa |
| `CompanyWriteGuard` | Impide guardar/borrar registros de otra empresa y relaciones cruzadas |
| `Model\User` | Contexto de empresa sin persistencia |
| `Model\MultiCompanyUserCompany` | Validación y autorización de asignaciones |

## Puntos de extensión usados

- `InitClass::loadExtension()` con `Extension\Controller\EditController`,
  `ListController`, `EditUser` y `EditEmpresa`.
- `ExtensionsTrait` (`createViews`, `loadData`, `execPreviousAction`).
- `ModelClass::addExtension()` para las guardas.
- `Extension/Table/empresas.xml` para las columnas de branding.
- `Extension/XMLView/EditUser.xml` y `EditEmpresa.xml`.
- `Extension/View/MenuTemplate_*` para CSS, selector global y JS.
- `Html::addFunction()` para funciones Twig del plugin.

## Ciclo de vida

- `init()`: se ejecuta en cada petición; es idempotente y silencioso.
- `update()`: limpia cachés del esquema de `empresas` y rellena
  `created_at` nulos en las asignaciones.
- `uninstall()`: no borra datos para no perder asignaciones ni branding.
