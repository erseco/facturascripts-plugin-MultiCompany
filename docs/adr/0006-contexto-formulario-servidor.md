# ADR 0006: contexto de formulario emitido por el servidor

Estado: sustituido por el ADR 0008 en la versión 0.4.

## Contexto

La primera versión añadía un campo oculto con JavaScript y aceptaba su
ausencia. JavaScript no es una frontera de seguridad y una pestaña abierta en
otra empresa podía enviar el formulario después del cambio.

## Decisión

- `FormContextInjector` inserta en cada `<form method="post">` de la respuesta
  HTML un valor firmado `f1|empresa|generación|HMAC`.
- La generación es el nonce de la selección actual: volver a la misma empresa
  tras un cambio invalida los formularios de la selección anterior.
- `CompanyWritePolicy` exige y valida el campo cuando la petición es un POST de
  navegador con token CSRF.
- La validación CSRF nativa se conserva.
- Las operaciones CLI y de fondo no tienen sesión de navegador y no se ven
  afectadas.

## Consecuencias

- Un formulario obsoleto se rechaza con un mensaje claro antes de escribir.
- Los formularios generados dinámicamente por el servidor también reciben el
  campo.
- Los plugins que hagan POST con token CSRF desde fuera de una página del
  plugin deben incluir el campo o declarar su operación como contexto de fondo.
