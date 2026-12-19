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
| Formulario obsoleto tras cambiar de empresa | Documentos, asientos y fichas de catálogo conservan la empresa de apertura. Los demás controles dependen de la propiedad del registro y de las referencias recibidas |
| Desvinculación y baja de productos | La baja de la asociación conserva la ficha. Las operaciones que eliminarían stock de otra empresa se detienen en los modelos cubiertos |
| Enlace a un registro de otra empresa asignada | Confirmación para cambiar de empresa (solo GET y solo empresas asignadas); POST y empresas no asignadas reciben 403 sin revelar datos |
| Acción nativa global que se detiene a medias | Se rechaza antes de ejecutarse si tocaría documentos de otra empresa |
| API sin contexto de empresa | Se rechazan claves de API de no administradores |
| Asignación de empresas por el propio usuario | El modelo de asignaciones exige sesión de administrador |
| Revocación de permisos con sesión abierta | Se consulta la asignación en cada petición |
| Open redirect tras el login | `SafeRedirect` solo acepta rutas internas y controladores autorizados |
| CSRF en la selección/cambio | Tokens `multireqtoken` nativos verificados en el servidor |
| Color/logo maliciosos | Validación de formato y MIME, rechazo de SVG y copia pública controlada |
| Aprovisionamiento de demo sobre datos reales | Registro `multicompany_demo`; nunca se reutilizan registros no registrados |
| XSS | Twig escapa; el color se valida como `#rrggbb` |

## Secretos y criptografía

- [Clave de selección y rotación](../SECURITY.md#secretos).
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
- El filtro de catálogo facilita el trabajo diario. El catálogo completo se
  consulta con los permisos nativos y las fichas se comparten. Las consultas
  propias de otros complementos y los totales globales requieren revisión.
  Los administradores pueden ver totales etiquetados como globales.
- La consola y el cron carecen de selección interactiva. Las tareas de
  confianza pueden establecer un contexto explícito por empresa.
- Informes contables globales bloqueados a no administradores.
- API solo para administradores.
- Plugins de terceros deben declarar sus modelos y acciones propias; sin
  declaración sus páginas no se muestran a usuarios restringidos. La deducción
  de `EditFoo`/`ListFoo` solo cubre las vistas estándar de los controladores
  nativos: las consultas, acciones y datos propios de un plugin son
  responsabilidad suya y deben revisarse.
- Las acciones globales nativas (contabilizar en bloque, actualizar la
  dirección de los documentos) se comprueban antes de ejecutarse, pero el
  núcleo no las ejecuta en una transacción: un documento creado entre la
  comprobación y la ejecución no se vuelve a comprobar. La propuesta al núcleo
  es ejecutarlas en una transacción.
- El rotulado de datos comunes y globales es una ayuda visual; la protección
  está en los filtros previos a la consulta y en las guardas de escritura.

## Recomendaciones de despliegue

- HTTPS obligatorio.
- Mantener el plugin activo si se usan sus restricciones.
- Revisar periódicamente las asignaciones usuario-empresa.
- Copias de seguridad de la base de datos y de `MyFiles` y copia separada de la configuración privada.
- Para inquilinos no confiables, una instalación por inquilino.
