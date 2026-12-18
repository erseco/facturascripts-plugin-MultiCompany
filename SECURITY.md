# Seguridad de MultiCompany

## Versiones soportadas

| Versión | Soportada |
|---|---|
| 0.6 | Sí (beta). Requiere FacturaScripts 2026.7 o superior |
| 0.5, 0.4 | No: afectadas por el aviso de seguridad de 0.6; actualizar a 0.6 |
| 0.2 | No: afectada por los avisos de 0.5 y 0.6; actualizar a 0.6 |
| 0.1 | No: afectada por los avisos de 0.2, 0.5 y 0.6; actualizar a 0.6 |
| 1.x | Todavía no publicada |

### Actualización desde un núcleo antiguo

El [aviso del núcleo GHSA-r2vf-58f8-chgr](https://github.com/NeoRazorX/facturascripts/security/advisories/GHSA-r2vf-58f8-chgr)
clasifica el problema de los selectores como grave y sitúa la corrección en
[FacturaScripts 2026.7](https://github.com/NeoRazorX/facturascripts/commit/475d73ab44f7c99c2c3ed74edd7410d999d7ff27).
La versión 0.6 de MultiCompany exige esa corrección. La validación de los
selectores corresponde al núcleo.

| MultiCompany publicado | FacturaScripts hasta 2026.65 | Desde 2026.7 |
|---|---|---|
| 0.1, 0.2, 0.4 y 0.5 | Actualiza con prioridad el núcleo y después el plugin | Actualiza el plugin por sus propios avisos |
| 0.6 | Combinación incompatible | Se cumple el mínimo para esta corrección |

Haz una copia de la base de datos y de los archivos. Actualiza primero
FacturaScripts a una versión estable mantenida y después MultiCompany.
Comprueba los permisos, las asignaciones y los selectores con una cuenta
restringida antes de reabrir el acceso. El mínimo del plugin indica
compatibilidad, no que un núcleo antiguo tenga todas las correcciones posteriores.

### Avisos de MultiCompany

- 0.6, subcuentas y saldos de otra empresa en el selector de
  subcuentas, y nombres de registros de otras empresas en las listas de
  opciones: `docs/security-advisory-0.6.md` (inglés) y
  `docs/security-advisory-0.6.es.md` (español).

- 0.5, correos enviados visibles en las fichas de contactos:
  `docs/security-advisory-0.5.md` (inglés) y `docs/security-advisory-0.5.es.md`
  (español).
- 0.2, secreto de firma expuesto: `docs/security-advisory-0.2.md` (inglés) y
  `docs/security-advisory-0.2.es.md` (español).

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
- **Formularios obsoletos**. Las cabeceras nativas de documentos y asientos
  recuerdan la empresa de apertura. Si cambia, se rechaza el envío. El campo
  ayuda a evitar errores entre pestañas. La autorización se comprueba en el
  servidor mediante las asignaciones, los permisos y la propiedad de los datos.
- **Fallo seguro**: si el estado de autorización no se puede consultar, se
  devuelve 503/denegación en lugar de desactivar las restricciones.

## Secretos

En producción, configura `FS_MULTICOMPANY_SECRET` con 64 caracteres hexadecimales
en minúsculas generados con `bin2hex(random_bytes(32))`. Guarda el valor fuera del
directorio web e inyéctalo desde la configuración privada del servidor. Usa la
misma clave en todas las réplicas. Al rotarla, reinicia los procesos PHP y pide
a los usuarios que vuelvan a seleccionar empresa.

Sin configuración, el plugin genera una clave en una carpeta privada del
directorio temporal del sistema, fuera de la raíz web. Si el sistema limpia
ese directorio, las selecciones caducan. La clave dañada provoca un error.
Sustitúyela por una nueva sin copiar la clave antigua de MyFiles.

En Nginx, Apache y otros servidores, comprueba que ningún alias, volumen o
ruta de descarga publica el directorio temporal, la configuración privada o
las copias de seguridad. La actualización retira `MyFiles/multicompany.secret`
y deja de utilizarlo. Si existía, considera expuesta esa clave, purga la caché
del proxy y verifica que la URL antigua ya no devuelve el archivo.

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
