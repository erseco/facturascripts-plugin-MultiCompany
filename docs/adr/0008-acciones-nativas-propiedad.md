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
- Quedan reservadas a administradores, y su botón se oculta al resto, las
  acciones nativas que trabajan sobre todas las empresas a la vez y que un
  plugin no puede acotar sin reescribirlas:
  - la biblioteca global de archivos (`add-file`, `delete-file`…);
  - `look-for-gaps` (huecos de numeración de facturas): recorre las
    secuencias de todas las empresas;
  - `generate-accounting-entries` (contabilizar en bloque): contabiliza las
    facturas pendientes de todas las empresas;
  - `update-docs-address` (ficha de cliente): reescribe la dirección de los
    documentos editables del cliente en todas las empresas.

  Si un administrador las ejecuta con una empresa seleccionada, la guarda de
  escritura sigue impidiendo tocar documentos de otra empresa.
- `DocumentStitcher` (agrupar o partir documentos) es una pantalla de empresa:
  cada código recibido en `codes` o `newcodes` debe ser un documento de la
  empresa activa.
- En los controladores de empresa, la petición se valida por propiedad antes
  de ejecutarse: `idempresa` debe ser la empresa activa, `codejercicio` y
  `exercise` deben ser ejercicios suyos, `idformat` un formato suyo y el
  registro abierto con `code` debe pertenecerle.
- Las escrituras siguen pasando por `CompanyWriteGuard`, que valida la
  propiedad persistida y las referencias.
- Se elimina el contexto de formulario: un formulario obsoleto de otra
  empresa envía el `idempresa`, el ejercicio o el registro de esa empresa y se
  rechaza por propiedad.

## Consecuencias

- Las acciones nativas nuevas del núcleo funcionan sin cambiar el plugin.
- Menos código: desaparecen `FormContextInjector`, la reescritura del HTML y la
  interceptación de peticiones en JavaScript.
- Un formulario sin ningún dato de empresa (por ejemplo, el de un modelo
  compartido) se puede enviar tras cambiar de empresa, porque sus datos son
  globales.
- La prueba `NativeActionScopeHttpTest` cubre estas excepciones con
  peticiones HTTP reales.
