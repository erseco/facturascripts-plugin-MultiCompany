# ADR 0001: contexto de empresa en una cookie de sesión firmada

## Contexto

FacturaScripts resuelve la empresa activa leyendo `User::idempresa` de la base
de datos. Es un valor persistente y compartido por todas las sesiones de un
mismo usuario. MultiCompany necesita que la empresa se elija explícitamente en
cada autenticación, sin que una preferencia anterior cuente como selección y
sin que dos pestañas o sesiones se pisen.

## Decisión

La empresa activa viaja en una cookie de sesión `fsMultiCompany` con un token
`v1|empresa|expiración|HMAC`, firmado con la `logkey` del usuario. En memoria,
la extensión del modelo `User` sustituye `idempresa` por la empresa del token y
restaura el valor de base de datos antes de cualquier `save()`/`update()`.

## Consecuencias

- La selección caduca sola al rotar la `logkey` (login/logout).
- No se modifica la preferencia del usuario ni se comparten selecciones entre
  sesiones.
- Si se borra la cookie, se vuelve a pedir la selección.
- Las tareas CLI no tienen cookie y mantienen el comportamiento global.
