# ADR 0005: demo separada y registrada

## Contexto

La primera versión del aprovisionamiento de demo reutilizaba la empresa
predeterminada y usuarios con nombres habituales (`contable`, `restringido`),
pudiendo sobrescribir datos legales y permisos de registros reales.

## Decisión

- La demo solo reutiliza registros anotados en la tabla `multicompany_demo`.
- Nunca busca ni modifica empresas, usuarios, roles o adjuntos por nombre.
- Ante una colisión de nombres, crea un registro nuevo con sufijo.
- Usuarios de demo con prefijo `mc_demo_`, correo `@multicompany.demo`, rol
  propio y adjuntos `mc-demo-*`.
- Todo el aprovisionamiento va en una transacción; los fallos revierten y se
  informan.
- El controlador, la vista, el aprovisionador, el modelo de registro y la tabla
  se excluyen del ZIP de producción. El Playground carga el archivo completo
  del repositorio.
- La demo se habilita con `MultiCompany.demo_enabled`, no solo con un diálogo
  ni con el modo debug.

## Consecuencias

- Un administrador puede crear la demo en un entorno de desarrollo sin tocar
  datos reales.
- Una instalación de producción desde el ZIP no contiene el inicializador.
- La demo del Playground sigue disponible porque carga el repositorio, no el
  ZIP.
