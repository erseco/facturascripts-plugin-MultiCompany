# ADR 0007: registro central de propiedad de datos

## Contexto

Las comprobaciones estaban dispersas: `idempresa` en unos sitios,
`codejercicio` en otros y `idasiento` en las guardas. Un recurso sin columna
`idempresa` podía considerarse seguro por omisión.

## Decisión

`OwnershipRegistry` es la única fuente de clasificación:

- Propiedad directa: la tabla tiene `idempresa`.
- Propiedad indirecta: relación documentada (`idfactura`, `idasiento`,
  `codejercicio`, `codalmacen`).
- Compartido: datos maestros del núcleo.
- Administración: usuarios, empresas, roles, páginas, ajustes.
- No soportado: todo lo demás.

Lo usan el filtrado de vistas, las guardas de escritura, `CodeModel` y la
política de controladores. Para propiedad indirecta se generan subconsultas SQL
con los identificadores internos del registro, nunca con entrada del usuario.

## Consecuencias

- Un recurso no clasificado se deniega a no administradores en lugar de
  asumirse seguro.
- Los datos maestros compartidos conservan el comportamiento nativo.
- Añadir un recurso nuevo exige clasificarlo explícitamente.
