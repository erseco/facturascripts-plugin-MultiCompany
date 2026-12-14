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

1. Crea una rama desde `main`.
2. Añade pruebas y ejecuta `make test` y `make lint`.
3. Describe el motivo del cambio, el impacto de seguridad y las limitaciones.
4. No incluyas credenciales, volcados de base de datos ni artefactos.
