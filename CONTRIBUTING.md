# Contribuir a MultiCompany

## Entorno

```bash
make up
make test
make lint
make format
```

El entorno Docker es aislado de otros proyectos. No ejecutes `make clean`
sobre volúmenes que no pertenezcan a este repositorio.

## Análisis estático

Desde el directorio raíz de una copia de desarrollo de FacturaScripts, con
las dependencias de desarrollo instaladas, el plugin en
`Plugins/MultiCompany` y las clases de `Dinamic` ya desplegadas, ejecuta

```bash
vendor/bin/phpstan analyse -c Plugins/MultiCompany/Test/phpstan.neon --no-progress --memory-limit=512M
```

La CI usa el analizador del núcleo en nivel 3, sin fichero de excepciones.
Incluye `Init.php`, los controladores, las bibliotecas y los modelos. Las
extensiones se prueban en ejecución porque el núcleo enlaza sus cierres a
una instancia distinta. Ejecuta `make test-e2e` para comprobar el resultado
en Chromium con el entorno de demostración.

## Convenciones

- PHP, identificadores, comentarios y docblocks en inglés.
- JavaScript y comentarios en inglés; textos de interfaz traducidos en
  `Translation/en_EN.json` y `Translation/es_ES.json`.
- PSR-12 según `phpcs.xml`, indentación de cuatro espacios.
- Sin modificar el núcleo de FacturaScripts ni los archivos `Dinamic`
  generados.
- Los cambios de comportamiento se acompañan de pruebas en `Test/main/`.
- Documenta las decisiones que afecten a seguridad, compatibilidad o
  actualización en `docs/adr/`.

## Pull requests

1. Crea una rama desde `main` con nombre en inglés y prefijo `feature/` o `hotfix/`.
2. Añade pruebas y ejecuta `make test` y `make lint`.
3. Describe el motivo del cambio, el impacto de seguridad y las limitaciones.
4. No incluyas credenciales, volcados de base de datos ni artefactos.

## Publicar una versión

1. La versión ya está en `facturascripts.ini` y en `CHANGELOG.md`, y el PR está
   mezclado en `main`.
2. La CI del commit resultante en `main` ha terminado en verde.
3. Se crea la etiqueta en ese commit (`git tag 0.6 <sha>` y
   `git push origin 0.6`). Las versiones `0.x` se publican como *prerelease* en
   GitHub y como *beta* en la forja.
4. El workflow `Release` se detiene sin publicar nada si falta algo:
   - la etiqueta no está en `main`;
   - `facturascripts.ini` lleva otra versión;
   - la CI no ha pasado;
   - faltan `FS_FORJA_USER` o `FS_FORJA_PASSWORD`;
   - GitHub no permite saber si la release existe (credenciales, permisos, red);
   - ya hay un ZIP publicado.
5. Comprueba el resumen del workflow: la release de GitHub, su ZIP, la build de
   la forja y su estado.

Nunca se mueve ni se borra una etiqueta publicada, ni se sustituye un ZIP ya
publicado. Si algo está mal en lo publicado, se corrige con una versión nueva.

### Publicación a medias

El resumen del workflow indica el último paso completado.

- **Falló antes de la release de GitHub** (comprobaciones, credenciales,
  empaquetado): no se publicó nada. Corrige la causa y vuelve a lanzar el
  workflow de la misma etiqueta (*Re-run jobs*). Si el problema estaba en el
  código o en `facturascripts.ini`, no muevas la etiqueta: publica una versión
  nueva.
- **La release de GitHub existe sin ZIP:** vuelve a lanzar el workflow. La
  comprobación previa admite una release con los metadatos esperados y sin ZIP,
  y solo añade el ZIP.
- **La release de GitHub tiene el ZIP pero falló la verificación o la forja:**
  no relances el workflow (se detendrá para no sustituir el ZIP). Descarga el
  ZIP de la release de GitHub y comprueba que es el que se construyó en el
  workflow (`sha256sum`). Después súbelo a mano a la forja con la misma versión
  y estado *beta*, o lanza la acción `erseco/action-facturascripts-publicar-forja`
  en un workflow manual con ese ZIP. Antes, comprueba en la pestaña de
  administración del plugin en la forja que no existe ya una build de esa
  versión.
- **La forja tiene la build pero falló su verificación:** revisa en la forja la
  versión y el estado de la build, y corrígelos a mano. No subas otra build.
