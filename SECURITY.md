# Seguridad de MultiCompany

## Versiones soportadas

| Versión | Soportada |
|---|---|
| 1.x | Sí |

## Cómo informar de una vulnerabilidad

No abras un issue público con datos explotables. Envía un informe privado a
`info@ernesto.es` indicando versión de FacturaScripts, versión de MultiCompany,
pasos de reproducción e impacto. Se acusará recibo y se coordinará la
corrección y la publicación.

## Modelo de seguridad

MultiCompany añade una capa de autorización por empresa sobre FacturaScripts:

- **Selección de empresa**: token firmado con un secreto de instalación
  exclusivo del servidor (nunca una credencial que el navegador conozca),
  vinculado al usuario y a un hash de su `logkey`, con caducidad configurable.
- **Autorización**: los no administradores siguen una política de denegación
  por defecto; la asignación se revalida en cada petición.
- **Superficie de controladores**: registro explícito; un prefijo `Edit`/`List`
  no concede acceso.
- **Escrituras**: guardas de modelo que validan la propiedad persistida, no
  solo los valores en memoria, y las referencias a ejercicio, asiento y
  documento padre.
- **Formularios obsoletos**: contexto firmado por el servidor e insertado en
  cada formulario POST; se valida junto al token CSRF nativo.
- **Fallo seguro**: si el estado de autorización no se puede consultar, se
  devuelve 503/denegación en lugar de desactivar las restricciones.

## Secretos

El token de selección se firma con `MyFiles/multicompany.secret`:

- Se genera con `random_bytes(32)` la primera vez que se necesita.
- Se guarda con permisos `0600` y extensión no servible por el controlador
  `Myfiles`.
- La creación está serializada con un bloqueo exclusivo para evitar secretos
  distintos en peticiones concurrentes.
- No se incluye en el ZIP del plugin ni en el repositorio.
- Si se elimina, las selecciones activas dejan de validar y se pide de nuevo la
  empresa (comportamiento seguro).

## Limitaciones

MultiCompany **no** es un sistema de aislamiento multi-tenant completo:

- Los datos maestros (clientes, proveedores, productos, series, impuestos,
  divisas) son compartidos, igual que en el núcleo.
- Los archivos adjuntos de negocio viven en una biblioteca global sin empresa
  asociada. Los logotipos de branding se copian a una carpeta pública propia.
- Las tareas CLI y de cron no tienen contexto de empresa.
- Los informes globales no acotados se bloquean a no administradores.
- La API del núcleo no admite contexto de empresa: solo se permite a
  administradores.
- La cobertura de controladores de plugins de terceros depende de su
  declaración en `multicompany.json`.
- El aislamiento depende de que el plugin permanezca activo.

Para inquilinos mutuamente no confiables se recomienda una instalación
independiente por inquilino.

## Desactivación

Si se desactiva MultiCompany, las guardas, filtros y restricciones dejan de
aplicarse. Los datos de asignación y branding se conservan en la base de datos.
No se deben borrar los volúmenes ni la configuración si se quiere restaurar el
comportamiento al reactivarlo.
