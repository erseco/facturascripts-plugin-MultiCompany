# ADR 0002: acotar con extensiones y guardas de modelo, sin tocar el núcleo

## Contexto

El núcleo no ofrece un middleware global ni un filtro de filas por empresa en
el ORM. Modificar `Controller`, `ModelClass` o las consultas del núcleo haría
el plugin incompatible con cada actualización.

## Decisión

1. La puerta de entrada se ejecuta desde `InitClass::init()`, antes del
   despacho del kernel.
2. Los listados y fichas se acotan desde las extensiones oficiales
   `Extension\Controller\ListController` y `EditController`.
3. Las escrituras se validan con una extensión de modelo adjuntada a todas las
   clases desplegadas en `Dinamic/Model`.
4. Los selectores se acotan sobrescribiendo el modelo `CodeModel` del plugin.
5. Donde no hay punto de extensión seguro se deniega y se documenta.

## Consecuencias

- Sin cambios en el núcleo ni en los archivos `Dinamic` generados.
- El filtrado de lecturas depende de que el controlador use las extensiones
  nativas; los controladores no cubiertos se bloquean para no administradores.
- Las guardas de modelo cubren cualquier vía de escritura (controladores, API,
  importaciones y otros plugins), porque se ejecutan en el propio modelo.
- La cobertura funcional es la que permite el esquema real: los datos maestros
  compartidos siguen compartidos.
