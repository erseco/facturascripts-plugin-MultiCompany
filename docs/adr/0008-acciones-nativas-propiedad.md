# ADR 0008: acciones nativas y validación por propiedad

Sustituye la lista exhaustiva de acciones del ADR 0004 y el ADR 0006.

## Contexto

La versión 0.3 mantenía una lista de acciones permitidas por controlador e
insertaba un contexto firmado en cada formulario POST. La lista nunca podía
estar completa: borrar un borrador, crear un abono, renumerar asientos o
guardar un filtro devolvían 403 incluso a administradores (issue #1). El
contexto de formulario necesitaba reescribir el HTML de salida e interceptar
`fetch` y `XMLHttpRequest` desde JavaScript.

## Decisión

- Los permisos de rol nativos deciden qué puede hacer cada usuario.
- Los controladores del núcleo y de este plugin conservan todas sus acciones
  nativas. Los de terceros reciben las acciones genéricas de los controladores
  base y las que declaren en `multicompany.json`.
- La biblioteca global de archivos (`add-file`, `delete-file`…) sigue
  reservada a administradores.
- En los controladores de empresa, la petición se valida por propiedad antes
  de ejecutarse: `idempresa` debe ser la empresa activa, `codejercicio` y
  `exercise` deben ser ejercicios suyos, `idformat` un formato suyo y el
  registro abierto con `code` debe pertenecerle.
- Las escrituras siguen pasando por `CompanyWriteGuard`, que valida la
  propiedad persistida y las referencias.
- Se elimina el contexto de formulario: un formulario obsoleto de otra empresa
  envía el `idempresa`, el ejercicio o el registro de esa empresa y se rechaza
  por propiedad.

## Consecuencias

- Las acciones nativas nuevas del núcleo funcionan sin cambiar el plugin.
- Menos código: desaparecen `FormContextInjector`, la reescritura del HTML y la
  interceptación de peticiones en JavaScript.
- Un formulario sin ningún dato de empresa (por ejemplo, el de un modelo
  compartido) se puede enviar tras cambiar de empresa, porque sus datos son
  globales.
