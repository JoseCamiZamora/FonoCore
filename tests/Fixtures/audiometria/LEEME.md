# Casos de audiometría

La prueba `tests/Feature/Examenes/CasosAudiometriaTest.php` lee todos los `casos-*.json` de esta carpeta y
comprueba que los cálculos den lo mismo que dice cada caso.

- `casos-simulados.json`: **inventados** (decisión del 15 de diciembre de 2026), para probar el motor mientras
  llegan los reales. No son referencia clínica. Se generan con `python tests/Fixtures/audiometria/generar-casos-simulados.py`,
  que calcula los resultados aparte, con las reglas simuladas de `config/clinico.php`.
- `casos-simeon.json`: los umbrales y resultados de un informe impreso de SIMEON (HC-F4-02). Un solo caso, normal: confirma
  las fórmulas, no los cortes, que siguen simulados. Se conserva cuando lleguen los reales.
- `casos-reales.json` (pendiente): los 10 casos de la profesional, **sin nombres, documentos ni otro dato que
  identifique a alguien**, con los resultados que ella obtuvo. Mismo formato que los simulados.

## Cuando lleguen las reglas y los casos reales

1. Cambie los cortes en `config/clinico.php` (`audiometria`) y ponga `'simulados' => false`.
2. Agregue `casos-reales.json` y borre `casos-simulados.json` y su generador.
3. Actualice la última prueba de `CasosAudiometriaTest.php`, que hoy exige que sigan marcados como simulados.
4. Si un caso real no da lo mismo, se revisa la regla con la profesional; no se ajusta el caso.
