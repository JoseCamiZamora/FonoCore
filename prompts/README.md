# Prompts de implementación

Cada entrega del piloto se pide al agente de IA con un prompt guardado aquí, uno por archivo:
`prompts/HC-F<fase>-<nn>.md` (por ejemplo `HC-F1-02.md`). El orden y el alcance de cada prompt
están en la tabla "Prompts para el agente" de [`docs/plan-implementacion.md`](../docs/plan-implementacion.md) §6.

## Reglas

- **Una tarea a la vez:** un prompt = una rama `feature/*` creada desde `develop` = un PR hacia `develop`.
- Cada prompt cita la sección del plan que implementa, los archivos esperados y las pruebas que deben pasar.
- Lo que no está en el prompt no se hace: nada de adelantar módulos de fases posteriores.
- Antes de programar pantallas nuevas, su diseño se aprueba fuera del repositorio.
- Al terminar, el prompt se actualiza con su **estado** y su **resultado** (commits, PR y decisiones tomadas).
  Así esta carpeta queda como bitácora de cómo se construyó el sistema.

## Estados

| Estado | Significado |
| --- | --- |
| Borrador | Redactado, falta aprobarlo o faltan decisiones que lo bloquean |
| Aprobado | Listo para ejecutar |
| En curso | Hay una rama abierta |
| Ejecutado | Fusionado en `develop` |

## Plantilla

Copie [`_plantilla.md`](_plantilla.md) y complete cada sección.
