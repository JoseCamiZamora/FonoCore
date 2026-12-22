# FonoCore – Plan de implementación del piloto (Laravel monolítico)

> Versión 2 del plan, adaptada a la arquitectura definitiva: **una sola aplicación Laravel en PHP**, con interfaz renderizada en el servidor (Blade + Livewire). **No hay API REST ni frontend separado.** El análisis funcional de SIMEON (pantallas, campos de Tamiz y Voz, hallazgos) está en [analisis-referencia-simeon.md](analisis-referencia-simeon.md) y es la fuente para construir las plantillas.

## 1. Resumen ejecutivo

El piloto sale en unas 10 semanas (~186 h) con tres módulos: **Registro** (paciente, empresa, orden, consentimiento), **Agenda y captura de HC** (Tamiz y Voz) y **Reportes** (PDF de HC, certificado para la empresa y portal de empresa).

Tres principios funcionales (sin cambios respecto al análisis):

1. **Capturar una sola vez lo común.** Identificación e información laboral viven en la orden; los exámenes las heredan.
2. **Calcular lo que hoy se interpreta a mano.** PTA, SAL, ELI, Larsen, sugerencia GATISST, comparación con la base (CUAT/CUAP) y VHI-10 se calculan en el servidor; la profesional confirma.
3. **Exámenes como plantillas versionadas** sobre un núcleo común, para sumar audiometría completa u otras especialidades sin rehacer el sistema.

Y tres principios técnicos nuevos:

4. **Un solo código, un solo despliegue.** Laravel sirve las pantallas (Blade + Livewire), la lógica, los PDF y el portal. Sin `routes/api.php`, sin tokens, sin CORS, sin un segundo proyecto de frontend.
5. **La lógica clínica es PHP puro y probado.** Los cálculos viven en clases de dominio sin dependencias de la interfaz, con pruebas automáticas alimentadas por casos reales anonimizados.
6. **Una sola fuente para pantalla y PDF.** El audiograma es un componente Blade que genera SVG en el servidor; el mismo componente se usa en la captura y en el PDF, así lo que ve la profesional es exactamente lo que se imprime.

## 2. Stack tecnológico

| Capa | Elección | Por qué |
| --- | --- | --- |
| Lenguaje y framework | PHP 8.4+ y Laravel (última versión estable al iniciar F0) | Igual que Integra 360; un solo lenguaje para todo |
| Interfaz | Blade + **Livewire** + Alpine.js + Tailwind CSS (compilados con Vite) | Formularios reactivos, guardado automático y validación sin escribir una API ni un SPA |
| Punto de partida | Starter kit oficial de Laravel con Livewire (login, perfil, layout) | Autenticación por sesión lista desde el día 1 |
| Base de datos | PostgreSQL (Laravel Cloud) | `jsonb` indexable para las respuestas de plantillas; integridad referencial fuerte |
| Roles y permisos | `spatie/laravel-permission` + Policies de Laravel | Roles Super admin, Registrador, Doctora (profesional), Empresa; reglas por registro en Policies |
| Auditoría | `owen-it/laravel-auditing` | Guarda usuario, fecha, valor anterior y nuevo por modelo |
| PDF | `barryvdh/laravel-dompdf` (PHP puro) | Funciona en Laravel Cloud sin Chromium. Se valida con un spike en F0 (ver riesgos) |
| Excel/CSV | `maatwebsite/excel` 4.x (PhpSpreadsheet 5; la 3.1 no admite PHP 8.5) | Importación de pacientes con validación por fila y exportación del listado de cerrados |
| Firma en pantalla | `signature_pad` (npm) dentro de un componente Alpine | Envía la firma como imagen a Livewire |
| Colas | Driver `database` + worker de Laravel Cloud | Generación de PDF e importaciones fuera de la petición |
| Archivos | Disco privado (object storage de Laravel Cloud) | Fotos, firmas y PDF nunca públicos; se sirven por ruta con Policy |
| Calidad | Pest, Larastan, Laravel Pint | Pruebas de dominio, de Livewire y de permisos; análisis estático; estilo |
| Configuración regional | `APP_LOCALE=es`, zona horaria `America/Bogota` | Fechas, validaciones y mensajes en español |

**Qué NO se usa:** Sanctum/Passport, `routes/api.php`, Vue/React/Inertia, un frontend en otro repositorio.

## 3. Arquitectura

### 3.1 Vista general

```mermaid
flowchart TB
    subgraph Navegador
        UI[Blade + Livewire + Alpine<br/>cámara, firma, atajos de teclado]
    end
    subgraph "Aplicación Laravel (Laravel Cloud)"
        R[routes/web.php<br/>grupos por rol + middleware]
        LW[Componentes Livewire<br/>Registro · Agenda · Examen · Portal]
        ACT[Acciones<br/>CrearOrden · CerrarExamen · GenerarPdf...]
        DOM[Dominio PHP puro<br/>Audiometría · Voz · Motor de plantillas]
        PDF[Vistas PDF Blade + dompdf]
        Q[Cola: PDF e importaciones]
    end
    DB[(PostgreSQL)]
    S3[(Almacenamiento privado<br/>fotos, firmas, PDF)]

    UI <-->|peticiones Livewire| R --> LW --> ACT --> DOM
    ACT --> DB
    ACT --> Q --> PDF --> S3
```

Reglas de capas:

- **Componentes Livewire**: solo estado de pantalla, autorización (`$this->authorize`) y llamadas a Acciones. No contienen cálculos clínicos ni reglas de negocio.
- **Acciones** (`app/Actions`): una clase por caso de uso (`CrearOrden`, `IniciarExamen`, `GuardarBorrador`, `CerrarExamen`, `AgregarNotaAclaratoria`, `GenerarPdfHc`...). Manejan transacciones y transiciones de estado.
- **Dominio** (`app/Domain`): cálculos y reglas puras (entra un arreglo, sale un resultado). Sin Eloquent, sin peticiones. Es lo que más pruebas tiene.

### 3.2 Estructura de carpetas propuesta

```
app/
  Actions/                 # casos de uso (Registro, Agenda, Examenes, Reportes)
  Domain/
    Audiometria/           # Pta, EscalasSalEliLarsen, ClasificadorGatisst, ComparadorBase
    Voz/                   # CalculadoraVhi10
    Plantillas/            # LectorPlantilla, ReglasValidacion, ContratoWidget
  Enums/                   # EstadoExamen, TipoEvaluacion, Modalidad, Oido, Via...
  Livewire/
    Registro/  Agenda/  Examen/  Examen/Widgets/  Portal/  Admin/
  Models/
  Policies/
plantillas/                # JSON de plantillas versionadas en git (tamiz/v1.json, voz/v1.json)
database/seeders/catalogos/ # CSV oficiales (CIE-11, CIE-10, CUOC) + manifiesto.json
resources/views/
  components/audiograma.blade.php   # SVG compartido pantalla/PDF
  pdf/                     # historia, certificado y un widget por componente
routes/web.php             # única fuente de rutas
tests/Unit/Domain/         # casos clínicos reales anonimizados como fixtures
tests/Feature/             # flujos Livewire, permisos, portal
```

### 3.3 Rutas y seguridad por rol (sin API)

Todo vive en `routes/web.php`, con sesión y CSRF de Laravel:

| Grupo | Prefijo | Roles | Contenido |
| --- | --- | --- | --- |
| Interno | `/` | Registrador, Doctora | Registro, agenda, pendientes, buscador, HC (solo Doctora), reportes |
| Administración | `/admin` | Super admin | Configuración: usuarios, profesionales, empresas, catálogos editables (activar/desactivar y ver inactivos), equipos, publicación de plantillas |
| Portal | `/portal` | Empresa | Solo certificados de sus trabajadores |
| Archivos | `/archivos/{...}` | Según Policy | Descarga de PDF, fotos, firmas y certificados de discapacidad desde disco privado |

- El Registrador registra y agenda, pero **no abre la HC clínica** (Policy `ExamenPolicy::verClinico`). El Super admin tampoco: solo administra la configuración y consulta la auditoría.
- Un usuario puede tener **varios roles** y recibe la suma de sus permisos: una Doctora puede tener también el rol Super admin si se requiere (decisión del 10 dic 2026). Se sigue autorizando por permiso, sin `Gate::before`.
- El usuario Empresa busca a sus trabajadores **por cédula** y descarga sus certificados.
- El usuario Empresa tiene `empresa_id`; un *global scope* sobre `documentos_examen` (`CertificadosDeSuEmpresa`) y `DocumentoExamenPolicy::descargarEnPortal` garantizan que solo vea lo suyo. Se prueba con un test que intenta leer el certificado de otra empresa. El certificado de una orden lo ve la **empresa convenio** de esa orden (la que pidió y pagó el examen; en una temporal es el empleador legal), **nunca** la empresa actual del paciente: si el trabajador cambia de empleo, la empresa nueva no ve los certificados de la anterior.
- **Policies base (F0):** `UserPolicy` (usuarios), `CatalogoPolicy` (una sola, registrada sobre la clase base `Catalogo`) y `AuditoriaPolicy`. Usuarios, códigos de catálogo y registros de auditoría nunca se borran. No hay `Gate::before` que conceda todo al Super admin.
- **Cada modelo nace con su Policy:** `tests/Feature/Autorizacion/PoliciesTest.php` falla si un modelo de `app/Models` no tiene Policy, o si algún código pregunta por el nombre del rol. Las Policies de `Paciente`, `Orden`, `Examen` (`verClinico`) y `Certificado` se crean en F1, F3 y F5, junto con sus modelos.

### 3.4 Motor de plantillas

```mermaid
flowchart LR
    G[plantillas/tamiz/v1.json<br/>en git] -->|php artisan plantillas:publicar| P[(plantillas_examen<br/>versión inmutable)]
    P --> F[Livewire FormularioExamen]
    F -->|tipo de campo simple| C[Campos genéricos<br/>opción, casillas, texto, número, fecha]
    F -->|tipo widget| W[Widgets especializados<br/>TablaUmbrales · Vhi10 · FilasDinamicas · Diagnostico]
    F --> V[ReglasValidacion<br/>reglas Laravel desde la plantilla]
```

- **Las plantillas se escriben en JSON dentro del repositorio** y se revisan como código. El comando `plantillas:publicar` las carga a la base como una versión nueva; una versión publicada no se modifica nunca.
- Cada examen guarda `plantilla_id` (versión exacta). Cambiar la plantilla no altera historias pasadas.
- Un campo de la plantilla es **simple** (lo pinta el formulario genérico) o **widget** (componente Livewire propio con su lógica). Sumar un examen nuevo = escribir un JSON y, solo si hace falta, un widget nuevo.
- Las reglas de validación (obligatorio, rango, longitud) se generan desde la plantilla. Hay dos niveles: *borrador* (solo tipos y rangos, nunca bloquea) y *cierre* (obligatorios completos).
- Los **catálogos editables** (recomendaciones, remisiones) no van en el JSON: la plantilla referencia el catálogo por clave y el Admin lo edita desde `/admin`.
- **Implementado en HC-F3-03:** un bloque lleva un componente propio con `"widget"` (`equipo`, `umbrales`, `resultados_audiometria`, `comparacion_base`; enum `App\Domain\Plantillas\Widget`), cuyos datos no van en `respuestas` sino en sus tablas (`examenes.equipo_id`, `audiometria_umbrales`). Un campo de opción con `"sugerencia"` (enum `Sugerencia`) recibe lo que propone el sistema; sus opciones deben ser exactamente los valores de la regla. Las filas dinámicas son el tipo de campo `filas`. Formato en `plantillas/LEEME.md`.

Ejemplo mínimo de un fragmento de plantilla:

```json
{
  "clave": "tamiz", "version": 1,
  "secciones": [
    { "clave": "otoscopia", "titulo": "Otoscopia", "campos": [
      { "clave": "od_estado", "tipo": "opcion", "opciones": ["normal", "anormal"], "obligatorio": true },
      { "clave": "od_comentario", "tipo": "texto", "max": 500 }
    ]},
    { "clave": "umbrales", "titulo": "Resumen de frecuencias",
      "widget": "tabla_umbrales", "config": { "vias": ["aerea"], "frecuencias": [250,500,1000,2000,3000,4000,6000,8000] } },
    { "clave": "recomendaciones", "titulo": "Recomendaciones",
      "widget": "catalogo_seleccion", "config": { "catalogo": "recomendaciones_tamiz", "observaciones": true } }
  ]
}
```

### 3.5 Captura de la HC en Livewire

- **Un componente `FormularioExamen`** por examen abierto. El encabezado heredado (orden + paciente) se muestra en solo lectura con botón "Editar" que abre un modal y guarda en la orden/paciente (queda auditado).
- **Guardado automático**: los campos usan `wire:model` diferido; un temporizador Alpine llama `$wire.guardarBorrador()` cada 30 s, al cambiar de sección y antes de salir. Indicador "Guardado hace X s".
- **Índice de secciones** fijo a un lado con el conteo de obligatorios pendientes por sección.
- **Tabla de umbrales**: celdas con `wire:model.live.blur` (en Livewire 4, `.blur` solo no va al servidor), pasos de 5 dB entre −10 y 120, Tab avanza por frecuencia, selector de modo (masking / no respuesta). Al salir de cada celda el servidor recalcula PTA, escalas y sugerencias, y re-renderiza el componente `<x-audiograma>` (SVG). No hay librería de gráficas en JavaScript.
- **Decisiones del 14 dic 2026:** sin consentimiento firmado se agenda, pero no se abre la historia; una calibración vencida avisa, deja seguir y queda anotada; las recomendaciones no son obligatorias para cerrar; la primera vez se sugiere CUAT, y CUAP solo si una segunda audiometría confirma el cambio.
- **Decisión del 16 dic 2026:** en los antecedentes, un botón marca Negativo en los que siguen sin responder, para agilizar el registro; nunca cambia lo ya respondido. Reemplaza la del 14 dic, que pedía responderlos uno por uno.
- **Decisión del 16 dic 2026:** si faltan datos, «Guardar y seguir después» deja la historia En proceso y lleva a Pendientes, donde se retoma con «Continuar». Una historia cerrada sigue sin reabrirse (regla 1).
- **Sugerencias clínicas**: se muestran como "Sugerido" junto a la opción, con el porqué; un botón acepta las del bloque. Al cerrar, `sugerencias_clinicas` guarda por regla lo sugerido, lo elegido, el porqué y si los cortes eran simulados (HC-F3-03).
- **Voz (HC-F4-01, decisiones del 15 dic 2026):** el VHI-10 sugiere solo su propia interpretación, y solo con las 10 respuestas; el resultado de la evaluación lo decide la profesional. Remitir no es obligatorio, pero cada remisión exige su motivo para cerrar. El certificado de la empresa muestra a quién se remite, nunca el motivo.
- **Audiometría base (HC-F3-03):** la profesional decide en cada cierre si el examen pasa a ser la base (sugerido: sí cuando no hay base o cuando la confirmación mantiene el cambio). Es audiometría de confirmación si la última historia cerrada después de la base quedó con CUAT. `CambiarAudiometriaBase` deja la anterior reemplazada, nunca la borra. Los cálculos se guardan al cerrar en `examenes.calculos`, porque los cortes pueden cambiar después.
- **Cierre**: botón "Confirmar y cerrar" → validación de cierre → la Acción `CerrarExamen` en transacción: cambia estado, sella `cerrado_en`, encola el PDF, calcula su hash SHA-256. Desde ahí el examen es inmutable.

### 3.6 Estados del examen

```mermaid
stateDiagram-v2
    [*] --> Asignado
    Asignado --> EnProceso: abrir HC
    Asignado --> NoSePresento
    Asignado --> Cancelado
    Asignado --> Aplazado
    Aplazado --> Asignado: nueva fecha
    NoSePresento --> Asignado: nueva cita
    Aplazado --> Cancelado
    NoSePresento --> Cancelado
    EnProceso --> Cerrado: confirmar y cerrar
    EnProceso --> Cancelado
    Cerrado --> [*]
```

- `EstadoExamen` es un *enum* de PHP con el método `puedeTransicionarA()`. Ninguna parte del código cambia el estado directamente: solo las Acciones.
- **Inmutabilidad**: el modelo `Examen` rechaza `update` si está cerrado (evento `updating`), además de la Policy. Las correcciones van a `notas_aclaratorias` (fecha, usuario, motivo, texto) y aparecen en el PDF regenerado como anexo.

### 3.7 Cálculos clínicos (dominio)

| Clase | Entrada | Salida |
| --- | --- | --- |
| `Pta` | umbrales de un oído | promedio 500/1000/2000/3000 Hz |
| `EscalasSalEliLarsen` | umbrales por oído | SAL (500/1000/2000), ELI (4000 Hz), Larsen |
| `ClasificadorGatisst` | umbrales por oído + reglas configuradas | clasificación por oído + interpretación bilateral |
| `ComparadorBase` | examen actual + base vigente | sin cambios / CUAT / CUAP (≥15 dB) / no se compara; propone nueva base |
| `CalculadoraVhi10` | 10 respuestas 0–4 | puntaje 0–40 por dominio y total + interpretación según puntos de corte configurados |

- Los puntos de corte y umbrales de las reglas (GATISST, VHI-10, 15 dB) se leen de configuración (`config/clinico.php` o tabla de parámetros editable por Admin), **nunca quemados** en el código.
- Cada clase se prueba con los 10 casos de audiometría y los 5 de voz que entregue la profesional, guardados anonimizados en `tests/Fixtures/`. Ese es el criterio de salida de F3 y F4.

### 3.8 PDF y portal

- Vistas Blade en `resources/views/pdf/` con dompdf. El PDF se genera **al cerrar** (en cola), se guarda en disco privado y se registra su hash; descargas posteriores sirven ese mismo archivo, no lo regeneran.
- Dos salidas por examen: **HC completa** (trabajador y archivo) y **certificado para la empresa** (resultado, recomendaciones y a quién se remite, sin el motivo; sin antecedentes ni detalle clínico).
- Firmas: la del trabajador se captura en el consentimiento y en el cierre si aplica; la de la profesional está registrada en su perfil. PDF con sello de tiempo y código de verificación al pie; su SHA-256 queda en `documentos_examen` (un archivo no puede llevar impreso su propio hash).
- **Decisiones del 15 dic 2026 (HC-F5-04):** la empresa puede descargar en un ZIP los certificados de un periodo de hasta 3 meses, confirmando con su contraseña; la pantalla dice cuántos hay, no de quién; al inicio trae solo los que la empresa no ha descargado, incluidos los corregidos; cada uno queda registrado.
- **Decisiones del 15 dic 2026 (HC-F5-02):** el portal busca por el documento completo, sin lista ni búsqueda por nombre; los certificados «Sin validez» no salen en producción; cada descarga queda registrada; el listado de exámenes cerrados es para el Registrador y la Doctora, sin resultados; una nota aclaratoria puede corregir el resultado y las restricciones del certificado, y la empresa ve solo la versión vigente.
- **Decisiones del 15 dic 2026 (HC-F5-01):** en Tamiz la empresa lee «Normal» solo con interpretación normal bilateral, y «Anormal» con cualquier descenso (lo dice la plantilla, por confirmar con la profesional); campo «Restricciones» en las dos plantillas; el Super admin marca qué recomendaciones salen en el certificado, y el texto libre nunca sale; una remisión a «Otra» pide a quién; cada nota aclaratoria genera una versión nueva del PDF de la historia y la anterior se conserva.

## 4. Modelo de datos

Lo calculable o comparable en el tiempo va en tablas propias; el resto de respuestas va en `examenes.respuestas` (`jsonb`), validado contra la versión de la plantilla.

| Tabla | Contenido principal | Relación |
| --- | --- | --- |
| `pacientes` | Tipo y número de documento (único), identificación completa (ver §4.2), foto, EPS/ARL/AFP, certificado de discapacidad (archivo), `empresa_id` (empresa actual, `NULL` si es independiente) y `es_independiente`, `registro_completo` | 1 : N órdenes |
| `empresas` | Razón social, NIT (único), representante legal, teléfono, dirección, `activo` | Empresa actual del paciente; convenio y usuaria por orden |
| `ordenes` | Consecutivo (secuencia `ordenes_consecutivo_seq`), fecha, tipo de evaluación, modalidad (solo intramural en el piloto), cargo, descripción, área, turno, rango salarial, fuente de exposición, `empresa_convenio_id`, `empresa_usuaria_id` (igual a la convenio por defecto; ambas `NULL` si el trabajador es independiente), acompañante y, si es otra persona, responsable | 1 : N exámenes |
| `tipos_examen` | Especialidad y examen (Tamiz, Voz) | 1 : N plantillas |
| `plantillas_examen` | Clave, versión, definición JSON, publicada en | Inmutable |
| `examenes` | Orden, tipo, énfasis (por examen: Tamiz → Sistema Auditivo, Voz → Sistema Fonatorio), plantilla (versión), profesional, estado, respuestas `jsonb`, `revision` (evita que dos ventanas se pisen), `encabezado` `jsonb` (datos heredados como estaban al cerrar, con el audiómetro y su calibración), equipo, `calculos` `jsonb` (PTA, SAL, ELI y Larsen como salieron al cerrar), `cita_id` (nulo hasta agendar), cerrado en, ruta y hash del PDF | Pertenece a orden |
| `profesionales` | `usuario_id` (único), registro profesional, especialidad, firma (archivo), `activo` | 1 : 1 usuario; N disponibilidades, citas y exámenes |
| `disponibilidades` | Profesional, inicio, fin, duración del bloque (40 min por defecto, `config/clinico.php`). Dos espacios de la misma profesional no se cruzan (restricción de exclusión) | La Doctora publica sus espacios; el Registrador o ella agendan dentro de ellos |
| `citas` | Orden, profesional, inicio, fin, estado (programada, cancelada o incumplida) y motivo de cancelación. Dos citas programadas de la misma profesional no se cruzan (restricción de exclusión) | 1 : N exámenes de la misma orden (Tamiz y Voz pueden ir en el mismo bloque) |
| `audiometria_umbrales` | Examen, oído, vía, frecuencia, dB, masking, no respuesta | N por examen (lista para vía ósea) |
| `audiometria_base` | Paciente, examen de referencia, vigente desde, reemplazada por | 1 vigente por paciente |
| `vhi10_respuestas` | Examen, ítem 1–10, dominio, puntaje 0–4 | 10 por examen |
| `diagnosticos` | Examen, CIE-11 y CIE-10 (codificación dual mientras dure la transición), tipo, origen, estado del origen, observaciones | N por examen |
| `sugerencias_clinicas` | Examen, regla, valor sugerido, valor elegido | Trazabilidad de GATISST/CUAT/CUAP/VHI |
| `descargas_certificado` | Quién de la empresa descargó cada certificado y cuándo | N por certificado |
| `documentos_examen` | PDF generados: tipo (historia o certificado), versión, código de verificación, ruta y SHA-256 | N por examen |
| `recomendaciones` y `remisiones` | Catálogo por tipo de examen (activo/inactivo) + selección por examen con observación | N por examen |
| `consentimientos` | Orden o paciente (firma única; la orden guarda una copia con `origen_id`), tipo (consentimiento del examen o autorización de datos), versión exacta del texto (`texto_legal_id`), quién firmó (paciente o acompañante), firma PNG con SHA-256, fecha y quién la registró | 2 por orden y 2 por paciente en cada versión del texto; no se editan |
| `textos_legales` | Tipo, versión, título, texto, SHA-256, borrador, publicado en. Se publican desde `resources/textos-legales/{tipo}/v{n}.md` con `TextosLegalesSeeder` | Una versión publicada no cambia |
| `equipos` | Audiómetro, serie, fecha de calibración, vence en | N exámenes |
| `notas_aclaratorias` | Examen, usuario, motivo, texto, fecha | Correcciones post-cierre; no se editan |
| `users` | Credenciales, `activo`, `empresa_id` (solo usuarios del portal). Sin datos clínicos ni profesionales: esos van en `profesionales` | Roles vía spatie (uno o varios por usuario) |
| `importaciones_pacientes` | Empresa, quién subió, archivo (se borra al terminar), estado, avance, creados, actualizados, rechazados y `rechazos` (`jsonb`: fila, documento y motivos) | Traza de cada Excel importado (HC-F1-07) |
| `auditoria` | Tabla de `owen-it/laravel-auditing` (configurada con ese nombre) | Sobre todas las entidades |
| Catálogos de referencia | `cie11`, `cie10`, `cuoc`, `cuoc_denominaciones`, `eps`, `arl`, `afp`, `tipos_evaluacion`, `enfasis`; desde F1 también `tipos_documento`, `paises`, `sexos` y `grupos_etnicos` (SISPRO), `departamentos` y `municipios` (DIVIPOLA), `identidades_genero`, `estados_civiles`, `niveles_educativos` y `tipos_examen`; desde HC-F1-05 `turnos`, `rangos_salariales` y `fuentes_exposicion`; la zona es el enum `Zona` (urbana/rural) | Oficiales: CSV + `manifiesto.json`, cargados por `CatalogosOficialesSeeder`. Internos: `CatalogosBaseSeeder` |

### 4.1 Convenciones de PostgreSQL

- PostgreSQL 16+ en local, pruebas, staging y producción. Las pruebas no usan SQLite.
- `examenes.respuestas` y `plantillas_examen.definicion` son `jsonb`; índice GIN si se filtra por claves.
- `timestampTz` en todas las fechas; zona de la app `America/Bogota`.
- Unicidad en la base: documento del paciente, una base vigente por paciente (índice único parcial), un VHI-10 por ítem y examen.
- Estados como `string` + enum de PHP + `CHECK` en los críticos.
- Sin borrado en cascada sobre datos clínicos.
- Extensión `unaccent` para buscar nombres sin tildes; consecutivo de órdenes con secuencia o `lockForUpdate`.

### 4.2 Campos del paciente (decisión del 10 dic 2026)

| Tipo | Campos |
| --- | --- |
| **Obligatorios** | Foto (cámara web o archivo); tipo y número de documento; nombres y apellidos; sexo biológico; nacionalidad (solo si el tipo de documento no es colombiano; con CC, TI, RC, CN o NV es Colombia, lista en `config/registro.php`); fecha de nacimiento (la edad se calcula en pantalla); ciudad (municipio DIVIPOLA), dirección y zona (urbana/rural); teléfono (al menos uno); EPS |
| **Opcionales** | Identidad de género; grupo étnico; estado civil; composición familiar (texto); nivel educativo; ocupación (CUOC); correo; discapacidad (interruptor, "No" por defecto) y su certificado; ARL y AFP |
| **Condicionales** | Acompañante y responsable: se guardan en la **orden**, porque cambian en cada atención. Obligatorios si el paciente es menor de edad (se calcula con la fecha de nacimiento) o si el Registrador marca que lo requiere (adulto mayor dependiente, por ejemplo) |
| **Eliminados** | Hora de nacimiento, estrato, localidad y comuna |

- **EPS:** lista oficial más dos filas propias, **"No recuerda"** y **"Magisterio"**, marcadas como opción del sistema para que `catalogos:importar --desactivar-ausentes` no las desactive. **ARL y AFP** llevan una, **"Régimen de excepción"** (decisión del 17 dic 2026); son opcionales y pueden quedar vacías.
- **Vinculación laboral:** todo paciente tiene una empresa actual o queda marcado como **Independiente** (`CHECK` en la base: una de las dos cosas).
- **Registro incompleto:** los pacientes que entran por la importación de Excel pueden llegar sin foto ni todos los obligatorios; quedan con `registro_completo = false` y se completan en la sede antes de abrirles una orden.
- **Archivos:** la foto se comprime al subirla; la foto y el certificado de discapacidad van al disco privado y se sirven por ruta protegida.

### 4.3 Activos, inactivos y conservación

- **Nada se borra.** Catálogos, empresas, usuarios y profesionales tienen `activo` (booleano) y en `/admin` los botones Crear, Editar y Activar/Desactivar. Lo inactivo desaparece de los listados operativos y de los selectores; solo el Super admin lo ve y lo reactiva desde `/admin`.
- Lo inactivo **sigue visible donde ya se usó**: una orden vieja muestra su EPS o su empresa aunque hoy estén inactivas. El filtro de activos se aplica en selectores y listados, no en las relaciones.
- **Pacientes y órdenes no se desactivan.** Las órdenes cerradas, canceladas o incumplidas salen solas de las pantallas de trabajo (agenda y pendientes de 180 días) por su estado y fecha, y siguen en el buscador y en el historial del paciente; la Doctora las consulta cuando quiera.
- La HC se conserva por lo menos 15 años desde la última atención (Res. 1995 de 1999, modificada por la Res. 839 de 2017; confirmar con el asesor). El espacio se controla comprimiendo las fotos y sin regenerar los PDF, no borrando ni desactivando.
- **Observers de Laravel** solo para reglas que deben cumplirse siempre (no editar un examen cerrado, comprimir la foto). Los flujos (crear la orden con sus exámenes, cerrar un examen) van en Acciones.

## 5. Alcance del piloto

### Módulo 1. Registro
- Empresas primero: razón social, NIT, representante legal, teléfono y dirección. Las crean y editan el Registrador, la Doctora y el Super admin; solo el Super admin las desactiva y reactiva. Las mismas pantallas viven en `/empresas` y `/admin/empresas`. Desde el registro del paciente y de la orden se crean con el selector `SelectorEmpresa` (ventana rápida) sin salir del formulario.
- Paciente: búsqueda por documento antes de crear (sin duplicados), campos de §4.2, foto por cámara web (Alpine + `getUserMedia` → subida Livewire), edad calculada, empresa actual o Independiente.
- Orden: consecutivo, datos de evaluación e información laboral, empresa convenio (y usuaria si es otra), acompañante cuando aplique, exámenes solicitados (Tamiz, Voz o ambos) en estado Asignado y **sin cita**: la cita se pone después, dentro de la disponibilidad de la Doctora (Módulo 2).
- Consentimiento y autorización de datos con texto versionado y firma en pantalla. **Decisión del 16 dic 2026:** el paciente firma una sola vez, al registrarse, con una casilla que acepta los dos textos, y sus órdenes heredan la firma. La registra quien registra pacientes (Registrador y Doctora). Las órdenes también las crean los dos (decisión del 21 dic 2026: `ordenes.gestionar` para la Doctora). Vuelve a firmar si se publica otra versión; si la orden requiere acompañante, firma el acompañante en cada una. Falta que el asesor legal confirme que una firma cubre varias evaluaciones.
- Importación por Excel de pacientes de una empresa elegida antes de cargar, con reporte de filas rechazadas.
- Configuración en `/admin`: usuarios (varios roles), profesionales, empresas y catálogos con activar/desactivar.

### Módulo 2. Agenda y captura de HC
- Disponibilidad: la Doctora publica sus espacios (bloques de 40 min por defecto, parámetro), de a uno o repetidos en los días de la semana que marque hasta una fecha, sin los festivos de Colombia (salvo que pida incluirlos) y saltando los días que ya tienen horas que se cruzan (22 dic 2026); el Registrador (o la misma Doctora) ubica en ellos los exámenes Asignados de una orden. Nada se agenda automáticamente; Tamiz y Voz de la misma orden pueden ir en un solo bloque.
- Vista día/semana con tarjetas (hora, estado, examen, trabajador, No. orden, convenio); clic abre la HC. Muestra también las horas libres: clic en una para agendar (22 dic 2026). Cada Doctora ve su agenda; la arquitectura admite varias profesionales.
- Si el trabajador no se presentó, la misma orden se vuelve a agendar (decisión del 14 dic 2026); la falta queda en la cita incumplida.
- Si se va después de empezar uno de los exámenes de la cita, el otro se pasa a otra fecha o se cancela, con motivo (decisión del 15 dic 2026).
- Pendientes de 180 días (Asignados, con los Aplazados / En proceso / Incumplidos) y buscador con filtros; ambos con paginación y filtros en la URL (`#[Url]` de Livewire) para poder compartir el enlace.
- Formularios Tamiz y Voz sobre el motor de plantillas, con todo lo descrito en 3.5.
- Historial de cambios por examen (desde la auditoría).

### Módulo 3. Reportes
- PDF de HC por examen y certificado para la empresa.
- Portal de empresa con descarga de sus certificados.
- Listado de exámenes cerrados por fecha, convenio y empresa, exportable a Excel.

**Fuera del piloto:** estadísticas y tableros, audiometría completa (el modelo ya la soporta), extramural y telesalud, facturación, RIPS, interoperabilidad, otras especialidades.

## 6. Plan por fases

Unas 194 horas a 20 h/semana con el agente de Claude y tu rol como arquitecto; salida a producción el **22 de febrero de 2027**. F1 dura dos semanas por las fiestas. *(10 dic 2026: F1 suma la configuración en `/admin` y F2 la disponibilidad de la Doctora; +6 h que salen de la holgura.)*

| Fase | Entregables | Horas | Criterio de éxito |
| --- | --- | --- | --- |
| **F0 Fundaciones** | Proyecto Laravel + starter kit Livewire, PostgreSQL, roles y Policies base, auditoría, catálogos por seeder, layout en español, CLAUDE.md. **Spike**: PDF con dompdf de un audiograma SVG de prueba. *(Laravel Cloud pasó a F5.5, decisión del 10 dic 2026)* | 20 | Login por rol funciona, cada cambio queda auditado y el PDF de prueba se ve correcto en local |
| **F1 Registro** | Catálogos de registro, empresas, configuración en `/admin` (usuarios, profesionales, activar/desactivar), pacientes (foto, sin duplicados), órdenes con exámenes sin cita, consentimiento con firma, importación por Excel | 34 | Registrar trabajador y orden con 2 exámenes en menos de 3 minutos |
| **F2 Agenda** | Disponibilidad de la Doctora y citas, vista día/semana, estados y transiciones, pendientes 180 días, buscador, apertura de la HC | 22 | La agenda muestra las citas del día con estado correcto y abre el examen |
| **F3 Motor + Tamiz** | Motor de plantillas, `plantillas:publicar`, encabezado heredado, formulario genérico, widgets (umbrales, filas dinámicas, diagnóstico, catálogo), `<x-audiograma>`, clases de dominio de audiometría, base y CUAT/CUAP, guardado automático, cierre inmutable, notas aclaratorias | 42 | Los 10 casos reales pasan como pruebas automáticas con resultados idénticos a los de la profesional |
| **F4 Voz** | Plantilla Voz en JSON, widget VHI-10, remisiones y recomendaciones | 18 | Voz sale sin tocar el motor; VHI-10 validado con 5 casos |
| **F5 Reportes y portal** | PDF de HC Tamiz y Voz, certificado, firmas, hash, portal `/portal`, listado exportable | 32 | La empresa descarga solo sus certificados (probado); PDF aprobado por la profesional |
| **F5.5 Despliegue** | Laravel Cloud (staging y producción): región y cifrado según la Ley 1581, PostgreSQL gestionado, worker de colas, disco privado, copias diarias, variables de entorno. Revisión del PDF del audiograma en staging | 6 | La app corre en staging con los datos de prueba, el PDF del audiograma se ve correcto allí y producción está lista para F6 |
| **F6 Validación** | Pruebas con datos reales, ajustes de UX, copias de seguridad verificadas, manual corto, capacitación | 20 | Una jornada completa atendida sin usar SIMEON |
| **Total** | | **194** | |

**Definición de terminado para cualquier fase:** pruebas Pest en verde contra PostgreSQL, Larastan sin errores, Pint aplicado y revisado por la profesional cuando toca algo clínico. Desde F5.5, además, desplegado en staging.

### Prompts para el agente

Guardar en `prompts/` del repositorio (`prompts/HC-F0-01.md`...), uno por entrega, en este orden. Formato y plantilla en `prompts/README.md`:

| Prompt | Contenido |
| --- | --- |
| `HC-F0-01` | Crear proyecto, stack de la sección 2, estructura de 3.2 |
| `HC-F0-02` | Roles, Policies, auditoría, catálogos por seeder, spike de PDF |
| `HC-F1-01` | Catálogos de registro: tipos de documento, países, municipios (DIVIPOLA), listas cerradas del paciente, tipos de examen y la opción "No recuerda" de EPS |
| `HC-F1-02` | Empresas (5 campos, activar/desactivar) y modal de creación rápida |
| `HC-F1-03` | Configuración en `/admin`: usuarios con varios roles, profesionales, catálogos y registros inactivos |
| `HC-F1-04` | Pacientes: búsqueda por documento antes de crear, campos de §4.2, edad calculada, foto por cámara, empresa o Independiente |
| `HC-F1-05` | Órdenes con consecutivo, información laboral, convenio y usuaria, acompañante y exámenes sin cita (en una transacción) |
| `HC-F1-06` | Consentimiento y autorización de datos con texto versionado y firma en pantalla |
| `HC-F1-07` | Importación por Excel de pacientes de una empresa, con reporte de filas rechazadas |
| `HC-F1-08` | Cierre de F1: flujo completo, medición de los 3 minutos con la profesional y ajustes |
| `HC-F2-01` | Disponibilidad de la Doctora y citas |
| `HC-F2-02` | Agenda, estados, pendientes y buscador |
| `HC-F3-01` | Motor de plantillas, formulario genérico, guardado y cierre |
| `HC-F3-02` | Dominio de audiometría con pruebas de los 10 casos |
| `HC-F3-03` | Plantilla Tamiz v2: audiómetro con calibración, tabla de umbrales, audiograma, cálculos y sugerencias, audiometría base (CUAT/CUAP) |
| `HC-F3-04` | Diagnóstico CIE-11 y CIE-10 con equivalencias propias, recomendaciones y datos laborales editables desde la historia (remisiones: F4) |
| `HC-F4-01` | Plantilla Voz, VHI-10 y remisiones con motivo |
| `HC-F4-02` | Ajustes con los informes impresos de SIMEON: preguntas del VHI-10 y un caso de audiometría |
| `HC-F5-01` | PDF de HC y certificado |
| `HC-F5-02` | Portal de empresa, corrección del certificado y listado exportable |
| `HC-F5-03` | Ingreso, logo y modo claro por defecto |
| `HC-F5-04` | Descargar varios certificados desde el portal |
| `HC-F5-05` | Correcciones del recorrido completo en el navegador y presentación del PDF |
| `HC-F5-06` | Inicio por rol y consulta de la auditoría para el Super admin |
| `HC-F5-07` | Revisión general antes de la entrega: navegador con los cuatro roles, seguridad, volumen y manual corto |
| `HC-F5-08` | Consulta más rápida: traer antecedentes de la última historia, marcar Normal, frases guardadas y qué sigue al cerrar |
| `HC-F5.5-01` | Despliegue a Laravel Cloud (staging y producción) |

Cada prompt debe citar la sección de este plan que implementa, los archivos esperados y las pruebas que deben pasar.

## 7. Riesgos y decisiones pendientes

Lo marcado **antes de F3** bloquea el motor de plantillas o los cálculos.

| Tema | Riesgo | Propuesta | Decide | Cuándo |
| --- | --- | --- | --- | --- |
| Norma de evaluaciones ocupacionales | La Res. 2346 de 2007 fue [derogada por la Res. 1843 de 2025](https://www.cancilleria.gov.co/normograma/compilacion/docs/resolucion_mtra_1843_2025.htm); contenidos mínimos y reserva pueden haber cambiado | Revisarla con la profesional antes de cerrar plantillas y certificado | Profesional + asesor | Antes de F3 |
| Reglas GATISST y cortes del VHI-10 | Una sugerencia mal calibrada induce error | Parámetros configurables y 10 + 5 casos reales como pruebas automáticas. **15 dic 2026:** las de audiometría van simuladas en `config/clinico.php` (`simulados: true`) con 10 casos simulados, hasta recibir las reales; el corte del VHI-10 también es simulado (`clinico.vhi10`, más de 11), con 5 casos simulados | Profesional | Antes de salir a producción |
| Reserva de la HC | Entregar la HC completa a la empresa viola la reserva | Portal solo con certificado; test que lo garantiza. **Hecho (HC-F5-01 y HC-F5-02):** el certificado recibe solo `ContenidoCertificado` y las pruebas de `tests/Feature/Documentos` y `tests/Feature/Portal` comprueban que no lleva antecedentes, respuestas, diagnósticos ni motivos, y que la empresa nunca alcanza la historia | Profesional | Cerrado en el código; falta que la profesional apruebe qué sale en el certificado |
| Firma no certificada | Validez ante auditoría | Firma registrada + sello de tiempo + hash; firma certificada en fase 2. **Hecho (HC-F5-01):** la firma con que se cerró queda en `examenes.firma` y cada PDF guarda su SHA-256 en `documentos_examen`; un archivo alterado no se entrega | Profesional | Cerrado para el piloto; firma certificada en fase 2 |
| Formato de los PDF | Sin plantilla de referencia. **Construidos en HC-F5-01** con la maqueta aprobada por el usuario; falta la aprobación de la profesional | Comparar con un PDF actual de SIMEON de Tamiz y Voz | Profesional | Antes de F5 |
| PDF con dompdf | Soporte de SVG/CSS limitado; el audiograma podría verse mal | **Resuelto en el spike de F0:** dompdf 3.1 no dibuja `<svg>` en línea, pero sí el SVG como `<img>` con data-URI (vectorial, sin Imagick) dentro de una caja de alto fijo. Comprobar: `php artisan fonocore:spike-pdf` | Arquitecto | F0 |
| Formularios grandes en Livewire | ~250 campos pueden hacer pesadas las peticiones | `wire:model` diferido, secciones como componentes perezosos (`#[Lazy]`), umbrales en su propio componente. **Medido (HC-F5-07, 18 dic 2026)** con 8.000 pacientes, 16.000 exámenes y 249.000 filas de auditoría: las pantallas responden en menos de 1 s en local; abrir una historia hacía 183 consultas (el examen se recargaba 24 veces) y quedó en una carga. Concurrencia medida en un contenedor Linux con 2 vCPU y 8 procesos PHP-FPM, con personas que hacen un clic cada 5 a 15 s: 50 a la vez, el 95 % de las respuestas en 0,6 s; 100, en 1,1 s; 150, en 1,9 s; desde 200 se satura (unas 21 peticiones por segundo, el límite es la CPU de PHP). Cero errores de la aplicación. Escala agregando CPU o instancias | Arquitecto | Confirmar en staging (F5.5) |
| Hosting y datos sensibles | Datos de salud en la nube (Ley 1581 de 2012); si el servidor queda fuera de Colombia es transferencia internacional | Confirmar región de Laravel Cloud, cifrado en reposo y tránsito, copias diarias, aviso de privacidad y autorización que cubra la transferencia | Usuario + asesor | Antes de F5.5. El texto del consentimiento y de la autorización de datos sigue pendiente: `HC-F1-06` se construyó con textos de prueba marcados como borrador, que en producción no se pueden firmar (11 dic 2026) |
| Auditoría con datos clínicos | Al auditar exámenes, los valores anterior y nuevo guardan contenido clínico, y el Super admin puede ver la auditoría (`auditoria.ver`) | Excluir o enmascarar los campos clínicos en la auditoría que ve el Super admin; la Doctora ve el historial de cambios de su HC. **Hecho para la discapacidad del paciente (`HC-F1-04`):** se audita como `[dato reservado]` con `DatoReservado`. **Hecho para la consulta (`HC-F5-06`, 17 dic 2026):** `/admin/auditoria` y su Excel ocultan el contenido clínico y los datos personales del paciente con `PresentacionAuditoria`, también en los registros viejos | Arquitecto + Profesional | Cerrado |
| Clasificación de diagnósticos | La Res. 1442 de 2024 adoptó la CIE-11; durante la transición (36 meses, Res. 1657 de 2025, hasta ~agosto de 2027) se sigue codificando en CIE-10 y quien adopta la CIE-11 hace codificación dual | **Decidido (10 dic 2026):** CIE-11 (OMS 2026-01) como principal + CIE-10 de SISPRO al lado, elegidas ambas por la profesional. Fecha de fin de la transición parametrizable (`clinico.cie10_hasta`, provisional 31 ago 2027); después, solo CIE-11 y las HC cerradas conservan los dos códigos. **14 dic 2026:** al elegir la CIE-10 se propone la CIE-11 con equivalencias propias (`equivalencias_cie`), aprendidas de lo que elige la profesional o registradas por el Super admin; no las de la OMS | Usuario | Cerrado (pantalla en F3) |
| Clasificación de ocupaciones | SIMEON usa CIUO-08 A.C., pero la vigente es la CUOC (Decreto 654 de 2021) | **Decidido (10 dic 2026):** CUOC 2026 del DANE (682 ocupaciones, 14.366 denominaciones para buscar) | Usuario | Cerrado |
| Énfasis | SIMEON tiene 19 énfasis de varias especialidades | **Decidido (10 dic 2026):** solo Sistema Auditivo (Tamiz) y Sistema Fonatorio (Voz); otro se agrega desde `/admin` | Usuario | Cerrado |
| EPS, ARL y AFP | No se inventan códigos ni NIT | **ARL y AFP resueltas (10 dic 2026):** tablas de referencia de SISPRO (sin NIT; traen entidades históricas, que se inactivan desde `/admin`). **EPS resuelta (10 dic 2026):** listado "EPS vigentes" del Ministerio de Salud (5 jun 2025, 28 entidades con NIT y régimen), una fila por entidad. Revisar si hay versión más reciente tras la reorganización territorial de marzo de 2026 | Usuario | Cerrado (revisar versión antes de producción) |
| Búsqueda de diagnósticos | La búsqueda por fragmento mezcla resultados ("ruido" también encuentra "obstruido") | **Hecho (HC-F3-04):** `BuscadorCie` ordena código exacto, código que empieza así, palabra completa y fragmento | Arquitecto | Cerrado |
| Soporte de Laravel | Laravel 12 deja de recibir parches de seguridad en febrero de 2027, justo en la salida a producción | **Resuelto (10 dic 2026):** migrado a Laravel 13.46.0 antes de F1; `composer audit` sin avisos | Arquitecto | Cerrado |
| Datos del sistema externo | Doble digitación | Formulario + importación CSV; confirmar si el sistema externo exporta | Usuario | F1 |
| Usuarios | ¿Una o varias profesionales? ¿recepción separada? | **Decidido (9 dic 2026):** Super admin, Registrador (registra y agenda), Doctora (única con acceso clínico), Empresa (certificados por cédula) | Usuario | Cerrado |
| Campos del paciente, empresa y agenda | Exigir de más bloquea la admisión; exigir de menos deja la HC incompleta | **Decidido (10 dic 2026):** campos de §4.2; empresa con 5 campos (sin CIIU ni dígito de verificación); EPS con "No recuerda" (desde el 17 dic 2026, también "Magisterio", y "Régimen de excepción" en ARL y AFP); se mantienen convenio y usuaria (usuaria = convenio por defecto) y el portal muestra el certificado a la convenio; citas sin asignación automática, dentro de la disponibilidad que publica la Doctora (agendan el Registrador y la Doctora); una Doctora puede tener también el rol Super admin | Usuario | Cerrado |
| Pacientes importados sin foto | La foto es obligatoria, pero el Excel no la trae | **Decidido (10 dic 2026):** `registro_completo = false` hasta completar foto y obligatorios en la sede; no se abre orden a un registro incompleto. Si el paciente ya existe, la importación solo llena los campos vacíos | Usuario | Cerrado (`HC-F1-07`) |
| Conservación de la HC | Desactivar o borrar para ahorrar espacio iría contra la conservación obligatoria | **Decidido (10 dic 2026):** las órdenes no se desactivan, salen solas de las pantallas de trabajo; fotos comprimidas. Confirmar el plazo de 15 años (Res. 839 de 2017) con el asesor | Usuario + asesor | Antes de F5.5 |
| Calendario | Fiestas reducen horas | Holgura en F1; salida en febrero de 2027 | Usuario | — |
