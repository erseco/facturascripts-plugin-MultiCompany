# Seguridad de MultiCompany

## Modelo de amenazas

| Amenaza | Control |
|---|---|
| Acceso a la aplicación sin seleccionar empresa | `CompanyGate` redirige toda petición web autenticada sin selección válida |
| Falsificación de la cookie de empresa | HMAC-SHA256 con un secreto de instalación exclusivo del servidor, caducidad y revalidación |
| Reutilización de una selección antigua | La selección se vincula al hash de la `logkey`; login y logout la rotan |
| Robo de la `logkey` | No es el secreto de firma: conocerla no permite firmar una selección nueva |
| Salto de la pantalla por URL directa | La puerta actúa antes del despacho del controlador |
| Controlador de terceros con prefijo `Edit`/`List` | Registro explícito; lo desconocido se deniega a no administradores |
| Acción no verificada | Lista explícita de acciones nativas + declaraciones de plugins |
| IDOR en fichas y listados | Filtro antes de la consulta, comprobación de la ficha cargada y guardas de escritura |
| Cambio de empresa de un registro existente | Se comparan los valores persistidos originales con los actuales |
| Escritura cruzada | Se validan empresa, ejercicio, asiento y documento padre |
| Formulario obsoleto tras cambiar de empresa | Contexto firmado por el servidor en cada formulario POST y generación de selección |
| API sin contexto de empresa | Se rechazan claves de API de no administradores |
| Asignación de empresas por el propio usuario | El modelo de asignaciones exige sesión de administrador |
| Revocación de permisos con sesión abierta | Se consulta la asignación en cada petición |
| Open redirect tras el login | `SafeRedirect` solo acepta rutas internas y controladores autorizados |
| CSRF en la selección/cambio | Tokens `multireqtoken` nativos verificados en el servidor |
| Color/logo maliciosos | Validación de formato y MIME, rechazo de SVG y copia pública controlada |
| Aprovisionamiento de demo sobre datos reales | Registro `multicompany_demo`; nunca se reutilizan registros no registrados |
| XSS | Twig escapa; el color se valida como `#rrggbb`; el contexto de formulario es un valor firmado |

## Secretos y criptografía

- Secreto de selección: `MyFiles/multicompany.secret`, 32 bytes aleatorios,
  `0600`, extensión no servible, creación con `flock`.
- Firma: `hash_hmac('sha256', propósito . '|' . payload, secreto)`.
- Comparación: `hash_equals`.
- La `logkey` solo se usa como hash dentro del payload, no como clave.

## Fallo seguro

`PluginState` distingue `ready`, `missing` y `error`:

- `missing` (tabla aún no creada): se intenta crear; si no es posible, solo se
  permiten recursos públicos y la recuperación mínima del administrador.
- `error` (base de datos no consultable): 503 para todo salvo login, recursos
  estáticos, deploy, updater y cron.
- Si el contexto de empresa no se puede resolver, se registra un error crítico
  y se responde 503 sin exponer datos de negocio.

## Decisiones

1. La selección no se persiste en el usuario: cookie de sesión firmada y
   sustitución de `User::idempresa` solo en memoria.
2. Denegación por defecto para no administradores.
3. Fail closed donde no se puede acotar con seguridad.
4. Validación en el servidor: ocultar un menú no es un control.
5. Sin modificar el núcleo; las limitaciones se documentan.

## Limitaciones conocidas

- Archivos adjuntos de negocio globales. El branding se copia a una carpeta
  pública controlada.
- Datos maestros compartidos: los saldos e historiales globales de clientes y
  proveedores siguen siendo una limitación del núcleo.
- Procesos CLI/cron sin contexto.
- Informes contables globales bloqueados a no administradores.
- API solo para administradores.
- Plugins de terceros deben declarar sus controladores y acciones.

## Recomendaciones de despliegue

- HTTPS obligatorio.
- Mantener el plugin activo si se usan sus restricciones.
- Revisar periódicamente las asignaciones usuario-empresa.
- Copias de seguridad de la base de datos y de `MyFiles` (incluido el secreto).
- Para inquilinos no confiables, una instalación por inquilino.
