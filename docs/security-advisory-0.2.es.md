# Aviso de seguridad de MultiCompany 0.2

**Publicado por:** Ernesto Serrano
**Versiones afectadas:** 0.1
**Versión corregida:** 0.2
**Gravedad:** Alta (salto de autorización para usuarios autenticados)

## Resumen

La versión 0.1 guardaba el secreto de firma del token de selección de empresa
en `MyFiles/multicompany.secret`, dentro de la raíz web. En el despliegue
Docker, el servidor web servía ese archivo por HTTP sin autenticación.

Un atacante que conozca el secreto y tenga cualquier cuenta autenticada en
FacturaScripts puede falsificar el token de selección de esa cuenta y elegir
una empresa a la que no está asignada. Esto anula la autorización por empresa
de MultiCompany. Por sí solo no revela contraseñas ni registros contables: el
atacante necesita una cuenta y sigue limitado por los permisos de rol de
FacturaScripts de esa cuenta.

## Impacto

- Acceso entre empresas para usuarios autenticados, incluidas empresas a las
  que no están asignados.
- El mismo secreto firma el contexto de formulario que protege frente a
  formularios obsoletos, por lo que esa protección también puede eludirse.
- Los registros se pueden leer o modificar solo dentro de los permisos de la
  cuenta comprometida. El acceso a una empresa no concede permisos de rol
  adicionales.
- No hay evidencia en el repositorio de explotación, y este aviso no afirma que
  se hayan comprometido credenciales ni datos contables. Cada administrador
  debe revisar su instalación.

El secreto expuesto debe considerarse comprometido aunque no se detecte
actividad sospechosa.

## Prueba de la exposición

En un despliegue Docker de 0.1, una petición a:

```
GET /MyFiles/multicompany.secret
```

devolvía el contenido del archivo con HTTP 200. La versión 0.2 elimina el
archivo y la URL devuelve 404.

## Mitigación inmediata (antes de actualizar)

- Restringe `/MyFiles/multicompany.secret` en el servidor web o desactiva el
  plugin hasta actualizar.
- No confíes solo en borrar el archivo: 0.1 lo vuelve a generar cuando lo
  necesita.
- Revisa el log de acceso del servidor web por si se ha descargado esa URL.

## Actualización a 0.2

1. Haz copia de seguridad de la base de datos y de `MyFiles`. No restaures
   después el secreto antiguo.
2. Instala el ZIP de 0.2 y deja que FacturaScripts despliegue y actualice el
   plugin.
3. Comprueba que `MyFiles/multicompany.secret` ya no existe. La migración de
   0.2 lo elimina. Si sigue ahí, bórralo manualmente.
4. Si tienes `FS_MULTICOMPANY_SECRET` en `config.php`, asegúrate de que es un
   valor hexadecimal de 64 caracteres nuevo y aleatorio. Nunca copies el
   contenido del archivo antiguo. La migración se detiene si detecta que se ha
   reutilizado el valor antiguo.
5. Purga las cachés del proxy inverso y de la CDN para
   `/MyFiles/multicompany.secret`.
6. Reinicia los procesos PHP para que opcache recargue el plugin.
7. Se pedirá a los usuarios que vuelvan a seleccionar empresa. Las cookies de
   autenticación no se firman con este secreto y no se invalidan con la
   rotación; pide a los usuarios que cierren y abran sesión si quieres
   invalidarlas también.
8. Revisa las asignaciones de empresa y, si sospechas un abuso, rota las
   contraseñas/`logkey` de los usuarios y revisa los logs de acceso.

## Rotación del secreto

0.2 genera un secreto nuevo automáticamente en un directorio privado fuera de
la raíz web. En instalaciones con varias réplicas, configura el mismo
`FS_MULTICOMPANY_SECRET` nuevo (64 caracteres hexadecimales en minúsculas,
generados con `bin2hex(random_bytes(32))`) en todos los nodos mediante
configuración privada.

No reutilices nunca el valor de 0.1. Perder el secreto nuevo solo invalida las
selecciones de empresa activas; los datos de negocio no se ven afectados.

## Invalidación de sesiones

- Tokens de selección de empresa: invalidados por la rotación del secreto.
- Contextos de formulario: invalidados por la rotación del secreto.
- Cookies de autenticación: no afectadas por este secreto. Para invalidarlas,
  cierra las sesiones de los usuarios o rota su `logkey`.

## Verificación

- `curl -I https://tu-instalacion/MyFiles/multicompany.secret` devuelve 404.
- Tras el login se muestra la pantalla de selección de empresa.
- Las asignaciones, el branding y los registros contables existentes siguen
  intactos.
- Un usuario restringido solo ve las empresas que tiene asignadas.

## Comunicación de vulnerabilidades

Comunica los problemas de seguridad en privado a `info@ernesto.es`. No abras un
issue público con detalles explotables. Incluye la versión de MultiCompany, la
de FacturaScripts y los pasos de reproducción.

Este documento es un borrador de aviso. No se ha publicado ningún GitHub
Security Advisory sin la autorización explícita del mantenedor.
