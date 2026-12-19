# Changelog

Todas las novedades relevantes de este proyecto se documentan aquí. El formato
sigue [Keep a Changelog](https://keepachangelog.com/es-ES/1.1.0/) y el proyecto
usa versiones compatibles con FacturaScripts (enteras o con un decimal).

## [1.0]

### Instalación y actualización

- En una instalación nueva, completa el asistente de FacturaScripts antes
  de activar MultiCompany. Este paso prepara la numeración de documentos.
- Si actualizas, haz una copia de la base de datos, de `MyFiles` y de la configuración.
  Se mantienen FacturaScripts 2026.7 y PHP 8.1 como mínimos. Si el núcleo es
  anterior, actualízalo primero.
- **Las fichas existentes se conservan sin asignarlas automáticamente.**
  En cada empresa, abre **Ver catálogo completo** en los listados de clientes,
  proveedores y productos. Abre cada ficha que necesites y pulsa **Vincular
  a esta empresa**. Se requiere permiso de edición. Revisa los almacenes y
  las formas de pago antes de empezar a facturar.

### Trabajo diario

- Cada empresa tiene su catálogo. Las altas se vinculan a la empresa activa.
  Una misma ficha puede usarse en varias empresas. Desvincularla conserva
  los documentos anteriores y las demás asociaciones.
- Los listados, las búsquedas, las exportaciones y los selectores habituales
  de ventas y compras toman en cuenta esos vínculos. La pestaña de existencias
  muestra el stock de los almacenes de la empresa activa.
- La barra muestra la empresa también en móvil. Si la cambias en otra pestaña,
  vuelve a abrir las fichas antes de guardar. Se comprueba la empresa de
  apertura en los formularios principales del catálogo.
- Se impide que una baja o un cambio del control de stock elimine existencias
  de otra empresa. Para retirar una ficha del catálogo usa **Desvincular de
  esta empresa**.

### Alcance e integración

- Los datos de una ficha compartida se modifican para todas las empresas que
  la usan. El catálogo completo respeta los permisos nativos. Para equipos
  que exijan confidencialidad entre sí, usa instalaciones independientes.
- Se conserva el contrato `multicompany.json` v1. Consulta las
  [revisiones probadas con los cuatro complementos](https://github.com/erseco/facturascripts-plugin-MultiCompany/blob/main/docs/demo.md).
  Los complementos son opcionales.
- Instala el ZIP adjunto. El código de la demostración, sus cuentas, las
  pruebas y las herramientas de desarrollo quedan fuera del paquete.

## [0.6] - 2026-12-18

Integración con el ecosistema de plugins, consolidación de seguridad y
compatibilidad nativa.

### Seguridad

- Un usuario restringido podía consultar, con el buscador de subcuentas de las
  fichas compartidas (familias, productos, impuestos, retenciones), las
  subcuentas y sus saldos de un ejercicio de otra empresa. Afecta a la 0.4 y la
  0.5. Las páginas compartidas comprueban ahora el ejercicio, el formato y los
  demás registros de empresa de la petición, y el selector de subcuentas solo
  ofrece y busca en los ejercicios de la empresa activa.
- Los filtros de los listados (almacén, forma de pago, ejercicio, empresa), el
  selector de ejercicios de las subcuentas y el de formatos de impresión
  mostraban los nombres de esos registros de todas las empresas, también de las
  no asignadas. Ahora solo ofrecen los de la empresa activa, y un formato de
  otra empresa no se aplica al imprimir.
- Requiere FacturaScripts 2026.7 o superior. En versiones anteriores del núcleo,
  los autocompletados y desplegables no van firmados y un usuario restringido
  podía consultar con ellos datos de otras empresas y de administración.
- La comprobación de los registros de empresa que nombra la petición
  (ejercicio, formato de impresión) revisa por separado la URL y el formulario.
  Antes revisaba una mezcla en la que ganaba el formulario, y una página que
  leyese el valor de la URL podía usar uno sin comprobar.
- Las acciones globales de administración ven también la pestaña enviada en la
  URL, igual que el núcleo.

### Añadido

- Contrato de integración `multicompany.json` versionado (versión 1), con
  especificación, JSON Schema, comprobación en la CI y diagnóstico para el
  administrador de las declaraciones que no se pueden aceptar
  ([docs/multicompany-json.md](docs/multicompany-json.md)).
- `CompanyContext::runFor()`: las tareas programadas pueden ejecutarse en una
  empresa concreta, con las guardas de la web.
- Auditoría automatizada de todos los controladores nativos con un usuario
  restringido.

### Corregido

- El cron llamado desde un navegador con una empresa seleccionada se ejecutaba
  dentro de esa empresa. Ahora se ejecuta siempre sin empresa, como desde la
  línea de órdenes.
- `multicompany.json`: una lista vacía (`[]`) ya no se acepta donde el
  contrato pide un objeto, `1.0` es la versión 1 como en el JSON Schema, y dos
  plugins que declaran el mismo padre con las propiedades en otro orden ya no
  se anulan entre sí.
- El workflow de release se detiene sin publicar nada si no puede saber si la
  release existe, si `facturascripts.ini` no lleva la versión de la etiqueta,
  si el commit no pasó la CI o si faltan las credenciales de la forja.

## [0.5] - 2026-12-17

MultiCompany se plantea como un plugin de contexto de empresa para personas de
confianza que trabajan con varias empresas: separa a qué empresas puede acceder
un usuario de con cuál está trabajando (ADR 0009).

### Seguridad

- Hasta la 0.4, un usuario restringido que pudiera abrir las fichas de clientes,
  proveedores, agentes o contactos veía y podía exportar el asunto, el
  destinatario y la fecha de los correos enviados, también los de documentos de
  otras empresas (nunca el cuerpo ni los adjuntos). Los listados de datos de
  administración solo los ven ahora los administradores; el único formulario
  de administración que abre un usuario restringido es su propio perfil.
  Consulta `docs/security-advisory-0.5.md` y `docs/security-advisory-0.5.es.md`.

### Añadido

- Al abrir un enlace a un registro de otra empresa asignada, en lugar de un 403
  se pregunta si quieres cambiar a esa empresa y abrirlo, seguir en la actual o
  volver al listado. Los registros de empresas no asignadas siguen rechazándose
  sin revelar nada.
- Los formularios de ventas, compras y asientos muestran la empresa en la que
  se está escribiendo.
- Los datos maestros comunes (clientes, proveedores, productos…) se rotulan
  como «comunes a todas las empresas».
- `multicompany.json` admite una sección `models` para que los plugins declaren
  de quién son sus datos; sus listados se filtran por empresa y sus páginas
  `EditFoo`/`ListFoo` ya no necesitan declararse una a una.

### Corregido

- Actualizar la dirección de los documentos de un cliente desde su ficha podía
  quedarse a medias: un administrador actualizaba los documentos de su empresa
  y la acción se detenía en los de otra. Esa acción y contabilizar en bloque se
  detienen ahora antes de empezar si tocarían otra empresa, con una explicación.
- Las declaraciones de `multicompany.json` se validan: el modelo padre debe
  tener él mismo la empresa o el ejercicio, una declaración repetida en dos
  plugins ya no se pierde, y las páginas `EditFoo`/`ListFoo` solo toman la
  política de su modelo si usan los controladores nativos de listado y edición.
  También se comprueba que existan el modelo hijo y su clave, un registro con
  empresa y ejercicio debe ser de la empresa activa por ambos, una declaración
  contradictoria de una página nunca se sustituye por la deducción a partir de
  su nombre, y los controladores del núcleo no se pueden redeclarar.

## [0.4] - 2026-12-16

Resuelve la [issue #1](https://github.com/erseco/facturascripts-plugin-MultiCompany/issues/1):
se recupera el funcionamiento nativo y se simplifica el plugin.

### Cambiado

- Las acciones de los controladores del núcleo ya no pasan por una lista
  cerrada: deciden los permisos nativos y MultiCompany comprueba que la
  empresa, el ejercicio, el formato y el registro de la petición sean de la
  empresa activa (ADR 0008). Los administradores vuelven a poder borrar
  borradores, crear abonos, renumerar, importar y exportar la contabilidad,
  guardar filtros, etc.
- Se retira el contexto firmado de los formularios (`FormContextInjector`) y la
  interceptación de peticiones en JavaScript: un formulario de otra empresa se
  rechaza por propiedad de los datos que envía.
- Las fichas de cliente, proveedor y producto y el listado de países vuelven a
  estar disponibles para usuarios restringidos. Las pestañas que no se pueden
  acotar se ocultan y no se pueden abrir por URL; los totales globales se
  ocultan a los restringidos y se rotulan como «todas las empresas» para los
  administradores.
- El balance de comprobación excluye por defecto los asientos de
  regularización y de cierre, con una casilla para incluirlos.
- El desglose por tipo del resumen de impuestos usa `Calculator::getSubtotals`
  del núcleo: respeta descuentos globales, suplidos y recargo de equivalencia.
- La exportación del resumen de impuestos incluye documentos, base, cuota,
  recargo, retenciones, total y el desglose por tipo, y la del informe lleva el
  periodo en el título.
- El listado de asignaciones abre la pestaña de empresas de cada usuario, ya
  no ofrece un botón «Nuevo» sin destino y permite ordenar por columnas.
- Un único manifiesto (`bin/package-exclude.txt`) define qué queda fuera del
  ZIP y `bin/check-package.sh` lo comprueba al empaquetar, en CI y en la
  publicación.

### Corregido

- Las cuentas bancarias de clientes y proveedores se trataban como cuentas de
  la empresa y su alta devolvía 403.
- Las existencias de un producto en almacenes de otra empresa se mostraban al
  abrir una pestaña filtrada sin resultados.
- Editar un usuario borraba su empresa predeterminada; un usuario restringido
  ya no puede elegir una empresa que no tiene asignada.
- Al volver de la selección de empresa se perdían los parámetros de la URL; se
  conservan sin acciones ni tokens.
- Sin fechas, los informes usan el ejercicio completo sin avisar de un periodo
  no válido; se rechaza exportar un periodo no válido.
- `DemoLogin` ya no se incluye en el paquete de producción.
- Buscar huecos en la numeración de facturas mostraba las series de todas las
  empresas a un usuario restringido. Esa acción, contabilizar en bloque y
  actualizar la dirección de los documentos del cliente trabajan sobre todas
  las empresas: quedan reservadas a administradores y su botón se oculta.
- Agrupar documentos (`DocumentStitcher`) estaba vetado a los usuarios
  restringidos; ahora pueden usarlo con documentos de su empresa activa.
- Un formulario de documento o asiento abierto en una empresa ya no se guarda
  en otra tras cambiar de empresa en otra pestaña; al volver a la empresa del
  formulario funciona de nuevo.
- En las pantallas de negocio la lista de empresas solo ofrece la activa y un
  registro nuevo empieza en ella; antes una secuencia nueva proponía la empresa
  predeterminada y se rechazaba al guardar.
- Crear un ejercicio nuevo desde su ficha devolvía 403.
- Tras guardar un documento, las acciones de la página (por ejemplo, marcar un
  recibo como pagado) devolvían 403 porque la URL conserva `action=save-ok`.
- En la demo, «Entrar como» no cambiaba de usuario antes de elegir empresa.

## [0.3] - Sin publicar

### Añadido

- Balance de comprobación por empresa con saldo inicial, movimientos del
  periodo y saldo final, y resumen de impuestos (IVA/IGIC según la
  configuración), ambos con selección de ejercicio y rango de fechas,
  exportación a PDF y CSV y acotado por la empresa activa.
- El plan contable de los ejercicios de demostración se importa con el servicio
  nativo y se generan asientos equilibrados y facturas de venta ficticias.
- Pruebas de regresión para editar un borrador de factura existente desde la
  interfaz y para ocultar los totales globales de riesgo en las fichas y
  listados de clientes compartidos.

### Eliminado

- Los informes de balance de situación y pérdidas y ganancias propios: su
  clasificación por el primer dígito de la cuenta no representa el Plan
  General Contable español. Se retiran hasta contar con una implementación
  nativa o existente fiable. El balance de comprobación y el resumen de
  impuestos no se presentan como estados contables oficiales.

### Corregido

- El balance de comprobación calcula saldo inicial, debe, haber y saldo final
  del periodo, no solo la suma de movimientos del intervalo.
- La exportación del balance de comprobación usa las columnas reales del
  informe (saldo inicial, debe, haber y saldo final) e incluye totales; el CSV
  usa números sin separador de miles aptos para hoja de cálculo.
- La validación de fechas es estricta: rechaza fechas de calendario imposibles
  y, si el periodo queda fuera del ejercicio, vuelve al rango completo del
  ejercicio en lugar de generar un intervalo invertido.
- Se permite cambiar de ejercicio dentro de la misma empresa en registros
  existentes; los cambios a ejercicios de otra empresa siguen bloqueados.
- El resumen de impuestos excluye borradores, convierte a la moneda de la
  empresa, separa recargo y retenciones, y no equipara impuesto soportado con
  impuesto deducible.

- La exportación de listados e informes de empresa ya no se rechaza por la
  regla de exportación de documentos.
- Los administradores pueden volver a abrir las fichas de cliente y producto;
  los usuarios restringidos ven ocultos los totales globales en lugar de perder
  toda la pantalla.

## [0.2] - Unreleased

Beta de seguridad y compatibilidad. Sustituye a 0.1, que debe actualizarse.

### Seguridad

- **0.1 → 0.2**: en 0.1 el secreto de firma de la selección de empresa se
  guardaba en `MyFiles/multicompany.secret`, dentro de la raíz web, y el
  despliegue Docker lo servía por HTTP. 0.2 elimina el archivo, rota la clave y
  rechaza los tokens emitidos con la clave expuesta. Consulta el aviso de
  seguridad en `docs/security-advisory-0.2.md` y
  `docs/security-advisory-0.2.es.md`.
- El token de selección de empresa usa un secreto de instalación exclusivo del
  servidor fuera de la raíz web en lugar de la `logkey` que también
  conoce el navegador. Los tokens `v1` se rechazan.
- La selección se vincula al usuario, al hash de su `logkey` y a una generación
  única; la caducidad por defecto pasa a 30 días configurables.
- Política explícita de controladores y acciones: un prefijo `Edit`/`List` ya no
  concede acceso. Los plugins pueden declararse en `multicompany.json`.
- El estado de autorización distingue `ready`, `missing` y `error`; los fallos
  producen 503 o denegación, nunca desactivación de las restricciones.
- Las guardas de escritura validan la propiedad persistida original, rechazan
  reasignaciones de empresa y verifican el ejercicio, el asiento y las subcuentas.
- El contexto de formulario lo emite el servidor (firmado y por generación de
  selección), no JavaScript.
- Los logotipos de branding se copian a una carpeta pública controlada y ya no
  se sirven con tokens permanentes de la biblioteca de adjuntos.
- El aprovisionamiento de demo usa registros propios registrados en
  `multicompany_demo`, nunca reutiliza empresas, usuarios, roles o adjuntos
  reales, y se excluye del ZIP de producción.

### Añadido

- Suite HTTP de seguridad con cookies y peticiones reales.
- Suite de navegador Playwright (`make test-e2e`).
- Compatibilidad SQLite en CI.
- Documentación de matriz de aislamiento, secretos y política de controladores.
- Migración desde 0.1: se elimina `MyFiles/multicompany.secret` y se rota la
  clave de firma; las asignaciones, el branding y la contabilidad no cambian.
- Compatibilidad verificada con MariaDB/MySQL y SQLite.

## [0.1] - 2026-12-15

### Añadido

- Selección obligatoria de empresa tras autenticarse, con token de sesión
  firmado y sin persistir la empresa en el usuario.
- Permisos muchos-a-muchos usuario-empresa con denegación por defecto y
  revalidación en cada petición.
- Pestaña de asignaciones en la ficha de usuario, botón de asignar todas las
  empresas y listado centralizado de asignaciones.
- Selector global de empresa en la barra de navegación.
- Branding por empresa (color, logotipo de aplicación, etiqueta y nombre) con
  validación, contraste accesible y previsualización.
- Filtrado de listados y fichas por empresa; guardas de escritura de empresa
  cruzada, ejercicio, asiento y documento padre.
- Acotado de autocompletados y selectores mediante `CodeModel`.
- Protección frente a formularios obsoletos tras cambiar de empresa.
- API restringida a claves de administrador y bloqueo fail-closed de páginas
  globales para usuarios restringidos.
- Entorno Docker de desarrollo, datos de demostración idempotentes, blueprint
  del Playground, workflows de CI, previsualización y release.
- Documentación de arquitectura, seguridad y aislamiento de datos.
