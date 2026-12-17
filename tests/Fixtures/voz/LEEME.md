# Casos de voz (VHI-10)

`tests/Feature/Examenes/CasosVozTest.php` lee todos los `casos-*.json` de esta carpeta y comprueba que el puntaje
del VHI-10 dé lo mismo que dice cada caso. `respuestas` va en el orden de las preguntas, de la 1 a la 10.

- `casos-simulados.json`: **inventados** (15 de diciembre de 2026), con el corte provisional. No son referencia clínica.
- `casos-reales.json` (pendiente): los 5 casos de la profesional, **sin ningún dato que identifique a alguien**.

## Cuando lleguen el corte y los casos reales

1. Cambie `corte` en `config/clinico.php` (`vhi10`) y ponga `'simulados' => false`.
2. Agregue `casos-reales.json` y borre `casos-simulados.json`.
3. Actualice la última prueba de `CasosVozTest.php`.
4. Si cambia la redacción de las preguntas, va en la versión siguiente de `plantillas/voz`.
5. Si un caso real no da lo mismo, se revisa la regla con la profesional; no se ajusta el caso.
