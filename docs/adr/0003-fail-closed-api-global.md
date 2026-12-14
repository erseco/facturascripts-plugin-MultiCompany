# ADR 0003: fail closed en API y controladores globales

## Contexto

Algunas funcionalidades del núcleo no aceptan un contexto de empresa: la API
autentica una clave y trabaja globalmente, y varios controladores agregan datos
de todas las empresas. Fingir que están acotados sería peor que bloquearlos.

## Decisión

- Las claves de API de usuarios no administradores se rechazan con 403.
- Los controladores globales no acotados se redirigen a la página segura de la
  empresa para usuarios no administradores.
- La biblioteca global de archivos se restringe en controladores y widgets.
- Los administradores conservan el acceso global nativo.

## Consecuencias

- Un usuario restringido conserva las páginas de listado y edición acotadas,
  que son la mayoría del trabajo diario.
- Las integraciones API y los informes globales quedan reservados a
  administradores mientras el plugin esté activo.
- La limitación es explícita y comprobable, en lugar de una falsa sensación de
  aislamiento.
