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

MultiCompany añade una capa de autorización por empresa sobre FacturaScripts.
Sus garantías principales:

- La empresa activa procede de un token firmado con la `logkey` del usuario y
  se revalida contra la base de datos en cada petición.
- Los no administradores siguen una política de denegación por defecto.
- La selección de empresa se valida en el servidor; un identificador enviado
  por el navegador nunca se acepta sin comprobar la asignación.
- Las escrituras pasan por guardas de modelo que comprueban la empresa del
  registro, el ejercicio contable, el asiento y el documento padre.
- Las peticiones de la API de usuarios no administradores se rechazan porque
  la API del núcleo no ofrece contexto de empresa.

## Limitaciones

MultiCompany **no** es un sistema de aislamiento multi-tenant completo:

- Los datos maestros (clientes, proveedores, productos, series, impuestos,
  divisas) son compartidos, igual que en el núcleo.
- Los archivos adjuntos viven en una biblioteca global sin empresa asociada.
- Las tareas CLI y de cron no tienen contexto de empresa.
- Algunos controladores globales se bloquean para no administradores en lugar
  de acotarse.
- El aislamiento depende de que el plugin permanezca activo.

Para inquilinos mutuamente no confiables se recomienda una instalación
independiente por inquilino.

## Desactivación

Si se desactiva MultiCompany, las guardas, filtros y restricciones dejan de
aplicarse. Los datos de asignación y branding se conservan en la base de datos.
No se deben borrar los volúmenes ni la configuración si se quiere restaurar el
comportamiento al reactivarlo.
