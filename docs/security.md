# Seguridad de MultiCompany

## Modelo de amenazas

| Amenaza | Control |
|---|---|
| Acceso a la aplicación sin seleccionar empresa | `CompanyGate` redirige toda petición web autenticada sin selección válida |
| Manipulación de la cookie de empresa | HMAC-SHA256 con la `logkey` del usuario, caducidad y revalidación en servidor |
| Reutilización de una selección antigua | La `logkey` rota en login/logout; el token deja de validar |
| Salto de la pantalla de selección por URL directa | La puerta actúa antes del despacho del controlador |
| Acceso a otra empresa por ID (IDOR) | Filtro en fichas, listados y guardas de escritura |
| Escritura cruzada de registros | `CompanyWritePolicy` valida empresa, ejercicio, asiento y documento padre |
| Formulario obsoleto tras cambiar de empresa | Campo de contexto oculto añadido al renderizar y validado al guardar |
| API sin contexto de empresa | Claves de API de no administradores rechazadas |
| Asignación de empresas por el propio usuario | El modelo de asignaciones exige sesión de administrador |
| Duplicados de asignación | Índice único y validación del modelo |
| Revocación de permisos con sesión abierta | Se consulta la asignación en cada petición |
| Open redirect tras el login | `SafeRedirect` solo acepta rutas internas y controladores autorizados |
| CSRF en la selección/cambio | Tokens `multireqtoken` nativos y verificación en el servidor |
| Color/logo maliciosos | Validación de formato, tipo MIME real y rechazo de SVG en uploads |
| XSS | Todo el branding sale por Twig escapado; el color se valida como `#rrggbb` |

## Decisiones de seguridad

1. **La selección no se persiste en el usuario.** Se guarda en una cookie de
   sesión firmada. `User::idempresa` se modifica solo en memoria.
2. **Denegación por defecto.** Un no administrador sin asignación no puede
   acceder a ninguna empresa, aunque tenga rol para la página.
3. **Fail closed donde no se puede acotar.** API de no administradores,
   biblioteca global de archivos y controladores globales se bloquean para
   usuarios restringidos.
4. **Validación en servidor.** Ocultar un menú o un botón no es un control de
   seguridad; todas las comprobaciones se repiten al procesar la petición.
5. **Sin modificar el núcleo.** Se usan los puntos de extensión oficiales. Las
   limitaciones se documentan en lugar de asumir garantías que el núcleo no
   ofrece.

## Limitaciones conocidas

- Los archivos adjuntos son globales. La biblioteca se restringe a no
  administradores, pero no se puede atribuir un archivo a una empresa.
- Los datos maestros compartidos no se separan.
- Los procesos CLI/cron no tienen contexto de empresa.
- Los informes contables globales se bloquean a no administradores en lugar
  de acotarse.
- La API del núcleo no admite contexto de empresa; solo se permite a
  administradores.

## Recomendaciones de despliegue

- HTTPS obligatorio.
- Mantener el plugin activo si se usan sus restricciones.
- Revisar periódicamente las asignaciones usuario-empresa.
- Desactivar el acceso a la API a usuarios no administradores si no se
  necesita.
- Para inquilinos no confiables, una instalación por inquilino.
