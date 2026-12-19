# Seguridad de MultiCompany

## Versiones soportadas

| MultiCompany | Recomendación |
|---|---|
| 1.0 | Requiere FacturaScripts 2026.7 o posterior y PHP 8.1 o posterior |
| 0.6 | Beta publicada con el mismo mínimo de núcleo. Actualiza a 1.0 cuando esté disponible |
| 0.1, 0.2, 0.4 y 0.5 | Versiones afectadas por avisos publicados. Actualiza el núcleo y después el plugin |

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

| Alcance | Versiones publicadas afectadas | Corrección |
|---|---|---|
| [Correos enviados en contactos](https://github.com/erseco/facturascripts-plugin-MultiCompany/security/advisories/GHSA-grm9-cgmw-9746) | Anteriores a 0.5 | 0.5 |
| [Nombres en listas de opciones](https://github.com/erseco/facturascripts-plugin-MultiCompany/security/advisories/GHSA-jx9p-g5pp-2wwq) | Hasta 0.5 incluida | 0.6 |
| [Subcuentas y saldos](https://github.com/erseco/facturascripts-plugin-MultiCompany/security/advisories/GHSA-99rg-wj88-2x8m) | 0.1, 0.4 y 0.5 | 0.6 |

El repositorio conserva los avisos originales en español e inglés.
Incluyen la retirada de la clave de firma de 0.1
([0.2 en español](https://github.com/erseco/facturascripts-plugin-MultiCompany/blob/main/docs/security-advisory-0.2.es.md) · [inglés](https://github.com/erseco/facturascripts-plugin-MultiCompany/blob/main/docs/security-advisory-0.2.md)),
el cambio de los contactos
([0.5 en español](https://github.com/erseco/facturascripts-plugin-MultiCompany/blob/main/docs/security-advisory-0.5.es.md) · [inglés](https://github.com/erseco/facturascripts-plugin-MultiCompany/blob/main/docs/security-advisory-0.5.md))
y el de los selectores
([0.6 en español](https://github.com/erseco/facturascripts-plugin-MultiCompany/blob/main/docs/security-advisory-0.6.es.md) · [inglés](https://github.com/erseco/facturascripts-plugin-MultiCompany/blob/main/docs/security-advisory-0.6.md)).
Para determinar las versiones afectadas usa la tabla anterior, que recoge
los intervalos de los avisos publicados en GitHub.

## Cómo informar de una vulnerabilidad

No abras un issue público con datos explotables. Envía un informe privado a
`info@ernesto.es` indicando versión de FacturaScripts, versión de MultiCompany,
pasos de reproducción e impacto. Se acusará recibo y se coordinará la
corrección y la publicación.

## Modelo de seguridad

La selección se firma con un secreto de instalación y se vincula al usuario
y a su sesión de FacturaScripts. La firma tiene caducidad configurable.
El servidor vuelve a validar la asignación en cada petición. Si no puede
consultar el estado de autorización, deniega el acceso o responde con 503.

- Para un usuario sin privilegios de administración se requiere una página
  admitida, permiso nativo y una empresa asignada para trabajar en ella.
  Un prefijo `Edit` o `List` por sí solo no concede acceso.
- Las guardas de los modelos protegidos comprueban la propiedad persistida
  y las referencias al ejercicio, al asiento y al documento padre.
- Los documentos, asientos y formularios principales de clientes, proveedores
  y productos recuerdan la empresa de apertura. Si cambia, se rechaza el envío.
  Este campo ayuda a evitar errores entre pestañas. Las comprobaciones de
  autorización en el servidor son independientes de ese campo.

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

- Los clientes, proveedores y productos tienen una ficha común con vínculos
  a cada empresa que la usa. El catálogo completo se puede consultar con los
  permisos nativos. Los cambios en una ficha se reflejan en todas las
  empresas que la utilizan. Las series, impuestos y divisas siguen siendo
  compartidos.
- Los archivos adjuntos de negocio viven en una biblioteca global sin empresa
  asociada. Los logotipos de branding se copian a una carpeta pública propia.
- La consola y el cron carecen de selección de navegador. Cada tarea debe
  determinar la empresa a partir de sus propios datos.
- Los informes globales no acotados se bloquean a no administradores.
- La API del núcleo no admite contexto de empresa: solo se permite a
  administradores.
- La cobertura de controladores de plugins de terceros depende de su
  declaración en `multicompany.json`.
- El aislamiento depende de que el plugin permanezca activo.

Si los equipos necesitan confidencialidad entre sí, usa instalaciones
independientes.

## Desactivación

Si se desactiva MultiCompany, las guardas, filtros y restricciones dejan de
aplicarse. Las asignaciones, los vínculos del catálogo y la identidad visual de
cada empresa se conservan en la base de datos.
No se deben borrar los volúmenes ni la configuración si se quiere restaurar el
comportamiento al reactivarlo.
