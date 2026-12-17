# ADR 0009: contexto de trabajo y autorización

## Contexto

MultiCompany está pensado para personas de confianza (asesorías,
administradores, equipos de una misma organización) que trabajan con varias
empresas en una sola instalación de FacturaScripts. El riesgo principal no es un
usuario hostil, sino trabajar sin querer en la empresa equivocada.

Hasta 0.4 dos ideas distintas se trataban igual:

- **autorización**: a qué empresas puede acceder un usuario (sus asignaciones);
- **contexto de trabajo**: con qué empresa está trabajando ahora.

Abrir un enlace a una factura de otra empresa asignada devolvía el mismo 403
que una factura de una empresa ajena, aunque el usuario pudiera trabajar en las
dos.

## Decisión

Se mantienen los límites de autorización (enfoque A) y se separan los dos
conceptos con estas invariantes:

1. Un usuario solo puede activar una empresa asignada (o cualquiera, si es
   administrador).
2. Los registros de empresa se crean en la empresa activa.
3. Un registro existente nunca cambia de empresa.
4. Documentos, asientos, almacenes, formas de pago, cuentas y ejercicios
   relacionados son de la misma empresa.
5. Los permisos de rol nativos deciden qué acciones puede ejecutar cada usuario.
6. Ninguna operación cruza empresas sin avisar: las acciones nativas globales se
   detienen antes de empezar si tocarían otra empresa.
7. La interfaz distingue los datos de la empresa activa de los comunes y de los
   globales.

Consecuencias en la interfaz:

- Un enlace (GET) a un registro de otra empresa asignada lleva a una
  confirmación: cambiar a esa empresa y abrirlo, seguir en la actual o volver al
  listado. Se usa el formulario de selección existente (token y redirección
  segura), así que nunca se repite una escritura. Los envíos POST y los
  registros de empresas no asignadas siguen recibiendo el mismo 403, sin
  revelar nada.
- La empresa activa aparece en la barra de navegación, en el título de la
  pestaña del navegador y en la cabecera de los formularios de ventas, compras
  y asientos.
- Los datos maestros comunes se rotulan como «comunes a todas las empresas» y
  los totales globales como de «todas las empresas».

## Enfoque B evaluado: política de confianza

Se estudió una política que el administrador pudiera activar para que usuarios
de confianza consultaran páginas globales o no clasificadas con los permisos
nativos. No se implementa en 0.5:

- Necesita una segunda rama en la política de controladores, en el filtrado de
  vistas y en las pruebas, para una ganancia que hoy cubre el propio núcleo: un
  usuario que deba ver todo puede ser administrador, o tener asignadas todas
  las empresas y cambiar de una a otra con la confirmación anterior.
- Con ella las asignaciones dejarían de garantizar la confidencialidad de esas
  páginas, y eso tendría que explicarse en cada instalación que la activara.
- Las declaraciones de modelos de terceros (`multicompany.json`) resuelven la
  causa más frecuente de páginas vacías o bloqueadas sin relajar nada.

Si se retoma, deberá ser una opción explícita, desactivada por defecto, que no
se active sola al actualizar, que no se deduzca de tener asignadas todas las
empresas y que advierta de que afecta a la confidencialidad.

## Alternativas descartadas

- Cambiar de empresa automáticamente al abrir un registro de otra: el usuario
  podría seguir trabajando sin darse cuenta del cambio.
- Contestar 404 en lugar de 403: no aporta nada a un usuario de confianza y
  rompe enlaces que sí puede abrir.
- Deducir la empresa de los modelos de terceros por el nombre de una columna:
  un `idempresa` puede significar otra cosa; se exige una declaración.
