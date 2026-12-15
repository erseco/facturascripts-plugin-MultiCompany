# ADR 0001: contexto de empresa en una cookie de sesión firmada

## Contexto

FacturaScripts resuelve la empresa activa leyendo `User::idempresa` de la base
de datos. Es un valor persistente y compartido por todas las sesiones de un
mismo usuario. MultiCompany necesita que la empresa se elija explícitamente en
cada autenticación, sin que una preferencia anterior cuente como selección y
sin que dos pestañas o sesiones se pisen.

La primera versión firmaba el token con la `logkey` del usuario. Esa `logkey`
también se envía al navegador en la cookie `fsLogkey`, así que no es un secreto
exclusivo del servidor.

## Decisión

La empresa activa viaja en una cookie de sesión `fsMultiCompany` con un token
`v2|empresa|expiración|nonce|hash(nick)|hash(logkey)|HMAC`. El HMAC usa un
secreto de instalación generado aleatoriamente y guardado en
`MyFiles/multicompany.secret` (0600, extensión no servible). La `logkey` solo se
incluye hasheada para vincular el token a la sesión autenticada.

En memoria, la extensión del modelo `User` sustituye `idempresa` por la empresa
del token y restaura el valor de base de datos antes de cualquier
`save()`/`update()`.

## Consecuencias

- Robar la `logkey` no permite firmar una selección nueva.
- La selección caduca sola al rotar la `logkey` (login/logout).
- No se modifica la preferencia del usuario ni se comparten selecciones entre
  sesiones.
- Si se borra la cookie o el secreto, se vuelve a pedir la selección.
- Los tokens `v1` se rechazan: tras actualizar se pide una selección nueva.
- Las tareas CLI no tienen cookie y mantienen el comportamiento global.
- El núcleo mantiene una sola `logkey` por usuario; no se prometen sesiones
  simultáneas independientes.
