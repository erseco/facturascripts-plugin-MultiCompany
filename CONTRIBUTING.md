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

## Preparar y publicar una versión

La distribución se construye a partir del commit etiquetado. Escribe la
versión en `facturascripts.ini` y añade una sección `## [1.0]` o equivalente
en `CHANGELOG.md`. El título puede llevar la fecha tras el corchete. Solo
el contenido de esa sección pasa a las notas de GitHub, junto con la huella
SHA-256 del archivo.

Desde una copia limpia de la revisión candidata se puede ensayar el proceso
sin publicar nada.

```bash
version="$(sed -n 's/^version = //p' facturascripts.ini)"
make package VERSION="$version"
bash Test/release/check-package-test.sh "$version"
Test/release/release-check-test.sh
bin/release-check.sh notes "$version" "dist/MultiCompany-$version.zip"
bin/release-status.sh "$version"
```

La prueba del paquete introduce errores a propósito en copias del ZIP.
Debe aceptar el original y descartar todas las copias. Las comprobaciones
de la publicación utilizan un repositorio temporal y un cliente simulado.

Tras la aprobación del mantenedor y la integración del PR, espera a que pase
la CI del *push* a `main`. Comprueba en esa ejecución la huella del paquete y
las pruebas de actualización. Crea la etiqueta solo sobre ese commit aprobado
y súbela al repositorio de MultiCompany. El flujo `Release` admite etiquetas
numéricas con un decimal opcional y prefijo `v` opcional. Se usa una sola
etiqueta por versión.

| Versión | GitHub | Forja |
|---|---|---|
| 0.x | Preliminar | `beta` |
| 1.0 y posteriores | Estable | `stable` |

El flujo valida la etiqueta, su pertenencia a `main`, la versión del INI,
la última CI de ese commit en `main` y la disponibilidad de las credenciales
de la forja. Interrumpe la publicación si no puede consultar GitHub o si ya hay
un ZIP publicado. Descarga el archivo de GitHub y lo compara byte a byte con
el original antes de enviarlo a la forja. Revisa el resumen de la ejecución y
el estado y versión devueltos por la forja. Una columna numérica puede mostrar
`1.0` como `1`. No se da por verificado el contenido de una descarga de la
forja solo con esos metadatos.

### Si la publicación queda a medias

| Último estado confirmado | Recuperación |
|---|---|
| Fallo antes de crear la versión en GitHub | Corrige los permisos o las credenciales y repite el flujo para la misma etiqueta. Si hace falta cambiar un archivo del commit, prepara otra versión. |
| Versión en GitHub sin ZIP | Comprueba la versión y el estado. Si coinciden y la versión no es un borrador, abre **Actions → Release → Run workflow** en `main` e indica la etiqueta original. Se empaqueta ese commit, se adjunta el archivo sin cambiar las notas y se publica en la forja. |
| ZIP en GitHub y publicación de la forja incompleta | Descarga ese ZIP, coteja su SHA-256 con la publicada y comprueba primero si la forja ya tiene esa versión. Solo si falta, sube el mismo archivo con el estado de la tabla. |
| La versión está en la forja con estado incorrecto | Revisa la versión y corrige su estado en la administración de la forja sin crear otra entrada. |

Conserva las etiquetas y archivos ya publicados. Nunca reconstruyas un ZIP
para sustituir un archivo distribuido.
