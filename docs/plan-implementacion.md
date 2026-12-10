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
| Excel/CSV | `maatwebsite/excel` | Importación de pacientes con validación por fila y exportación del listado de cerrados |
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
  pdf/                     # hc-tamiz, hc-voz, certificado-empresa
routes/web.php             # única fuente de rutas
tests/Unit/Domain/         # casos clínicos reales anonimizados como fixtures
tests/Feature/             # flujos Livewire, permisos, portal
```

### 3.3 Rutas y seguridad por rol (sin API)

Todo vive en `routes/web.php`, con sesión y CSRF de Laravel:

| Grupo | Prefijo | Roles | Contenido |
| --- | --- | --- | --- |
| Interno | `/` | Registrador, Doctora | Registro, agenda, pendientes, buscador, HC (solo Doctora), reportes |
| Administración | `/admin` | Super admin | Usuarios, equipos, catálogos editables, publicación de plantillas |
| Portal | `/portal` | Empresa | Solo certificados de sus trabajadores |
| Archivos | `/archivos/{...}` | Según Policy | Descarga de PDF, fotos y firmas desde disco privado |

- El Registrador registra y agenda, pero **no abre la HC clínica** (Policy `ExamenPolicy::verClinico`). El Super admin tampoco: solo administra usuarios, catálogos y auditoría.
- El usuario Empresa busca a sus trabajadores **por cédula** y descarga sus certificados.
- El usuario Empresa tiene `empresa_id`; un *global scope* en sus consultas y la `CertificadoPolicy` garantizan que solo vea lo suyo. Se prueba con un test que intenta leer el certificado de otra empresa.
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
- **Tabla de umbrales**: celdas con `wire:model.blur`, pasos de 5 dB entre −10 y 120, Tab avanza por frecuencia, selector de modo (masking / no respuesta). Al salir de cada celda el servidor recalcula PTA, escalas y sugerencias, y re-renderiza el componente `<x-audiograma>` (SVG). No hay librería de gráficas en JavaScript.
- **Sugerencias clínicas**: se muestran como "Sugerido: X" junto al campo; si la profesional elige otro valor, se guarda `sugerido` y `elegido` para trazabilidad.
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
- Dos salidas por examen: **HC completa** (trabajador y archivo) y **certificado para la empresa** (resultado, recomendaciones, remisiones; sin antecedentes ni detalle clínico).
- Firmas: la del trabajador se captura en el consentimiento y en el cierre si aplica; la de la profesional está registrada en su perfil. PDF con sello de tiempo y hash al pie.

## 4. Modelo de datos

Lo calculable o comparable en el tiempo va en tablas propias; el resto de respuestas va en `examenes.respuestas` (`jsonb`), validado contra la versión de la plantilla.

| Tabla | Contenido principal | Relación |
| --- | --- | --- |
| `pacientes` | Tipo y número de documento (único), identificación completa, foto, EPS/ARL/AFP | 1 : N órdenes |
| `empresas` | NIT, razón social, actividad económica, contacto | Convenio y usuaria por orden |
| `ordenes` | Consecutivo, fecha, tipo de evaluación, énfasis, modalidad, cargo, descripción, área, turno, rango salarial, fuente de exposición, `empresa_convenio_id`, `empresa_usuaria_id` | 1 : N exámenes |
| `tipos_examen` | Especialidad y examen (Tamiz, Voz) | 1 : N plantillas |
| `plantillas_examen` | Clave, versión, definición JSON, publicada en | Inmutable |
| `examenes` | Orden, tipo, plantilla (versión), profesional, estado, respuestas `jsonb`, equipo, cerrado en, ruta y hash del PDF | Pertenece a orden |
| `citas` | Examen, inicio, duración, profesional, estado de la cita | 1 : 1 examen |
| `audiometria_umbrales` | Examen, oído, vía, frecuencia, dB, masking, no respuesta | N por examen (lista para vía ósea) |
| `audiometria_base` | Paciente, examen de referencia, vigente desde, reemplazada por | 1 vigente por paciente |
| `vhi10_respuestas` | Examen, ítem 1–10, dominio, puntaje 0–4 | 10 por examen |
| `diagnosticos` | Examen, CIE-11 y CIE-10 (codificación dual mientras dure la transición), tipo, origen, estado del origen, observaciones | N por examen |
| `sugerencias_clinicas` | Examen, regla, valor sugerido, valor elegido | Trazabilidad de GATISST/CUAT/CUAP/VHI |
| `recomendaciones` y `remisiones` | Catálogo por tipo de examen (activo/inactivo) + selección por examen con observación | N por examen |
| `consentimientos` | Orden, versión del texto, firma, fecha | Por orden |
| `equipos` | Audiómetro, serie, fecha de calibración, vence en | N exámenes |
| `notas_aclaratorias` | Examen, usuario, motivo, texto, fecha | Correcciones post-cierre |
| `users` | Rol, firma, registro profesional, `empresa_id` (portal) | Roles vía spatie |
| `auditoria` | Tabla de `owen-it/laravel-auditing` (configurada con ese nombre) | Sobre todas las entidades |
| Catálogos de referencia | `cie11`, `cie10`, `cuoc`, `cuoc_denominaciones`, `eps`, `arl`, `afp`, `tipos_evaluacion`, `enfasis` | Oficiales: CSV + `manifiesto.json`, cargados por `CatalogosOficialesSeeder` |

### 4.1 Convenciones de PostgreSQL

- PostgreSQL 16+ en local, pruebas, staging y producción. Las pruebas no usan SQLite.
- `examenes.respuestas` y `plantillas_examen.definicion` son `jsonb`; índice GIN si se filtra por claves.
- `timestampTz` en todas las fechas; zona de la app `America/Bogota`.
- Unicidad en la base: documento del paciente, una base vigente por paciente (índice único parcial), un VHI-10 por ítem y examen.
- Estados como `string` + enum de PHP + `CHECK` en los críticos.
- Sin borrado en cascada sobre datos clínicos.
- Extensión `unaccent` para buscar nombres sin tildes; consecutivo de órdenes con secuencia o `lockForUpdate`.

## 5. Alcance del piloto

### Módulo 1. Registro
- Paciente: búsqueda por documento antes de crear (sin duplicados), todos los campos de identificación, foto por cámara web (Alpine + `getUserMedia` → subida Livewire), edad calculada.
- Empresas convenio y usuaria.
- Orden: consecutivo, datos de evaluación e información laboral, exámenes solicitados (Tamiz, Voz o ambos) con su cita.
- Consentimiento y autorización de datos con texto versionado y firma en pantalla.
- Importación CSV/Excel de pacientes con reporte de filas rechazadas.

### Módulo 2. Agenda y captura de HC
- Vista día/semana con tarjetas (hora, estado, examen, trabajador, No. orden, convenio); clic abre la HC.
- Pendientes de 180 días (Asignados / En proceso / Incumplidos) y buscador con filtros; ambos con paginación y filtros en la URL (`#[Url]` de Livewire) para poder compartir el enlace.
- Formularios Tamiz y Voz sobre el motor de plantillas, con todo lo descrito en 3.5.
- Historial de cambios por examen (desde la auditoría).

### Módulo 3. Reportes
- PDF de HC por examen y certificado para la empresa.
- Portal de empresa con descarga de sus certificados.
- Listado de exámenes cerrados por fecha, convenio y empresa, exportable a Excel.

**Fuera del piloto:** estadísticas y tableros, audiometría completa (el modelo ya la soporta), extramural y telesalud, facturación, RIPS, interoperabilidad, otras especialidades.

## 6. Plan por fases

Unas 188 horas a 20 h/semana con el agente de Claude y tu rol como arquitecto; salida a producción el **22 de febrero de 2027**. F1 dura dos semanas por las fiestas.

| Fase | Entregables | Horas | Criterio de éxito |
| --- | --- | --- | --- |
| **F0 Fundaciones** | Proyecto Laravel + starter kit Livewire, PostgreSQL, roles y Policies base, auditoría, catálogos por seeder, layout en español, CLAUDE.md. **Spike**: PDF con dompdf de un audiograma SVG de prueba. *(Laravel Cloud pasó a F5.5, decisión del 10 dic 2026)* | 20 | Login por rol funciona, cada cambio queda auditado y el PDF de prueba se ve correcto en local |
| **F1 Registro** | Pacientes (foto, sin duplicados), empresas, órdenes con exámenes y citas, consentimiento con firma, importación CSV | 30 | Registrar trabajador y orden con 2 exámenes en menos de 3 minutos |
| **F2 Agenda** | Vista día/semana, estados y transiciones, pendientes 180 días, buscador, apertura de la HC | 20 | La agenda muestra las citas del día con estado correcto y abre el examen |
| **F3 Motor + Tamiz** | Motor de plantillas, `plantillas:publicar`, encabezado heredado, formulario genérico, widgets (umbrales, filas dinámicas, diagnóstico, catálogo), `<x-audiograma>`, clases de dominio de audiometría, base y CUAT/CUAP, guardado automático, cierre inmutable, notas aclaratorias | 42 | Los 10 casos reales pasan como pruebas automáticas con resultados idénticos a los de la profesional |
| **F4 Voz** | Plantilla Voz en JSON, widget VHI-10, remisiones y recomendaciones | 18 | Voz sale sin tocar el motor; VHI-10 validado con 5 casos |
| **F5 Reportes y portal** | PDF de HC Tamiz y Voz, certificado, firmas, hash, portal `/portal`, listado exportable | 32 | La empresa descarga solo sus certificados (probado); PDF aprobado por la profesional |
| **F5.5 Despliegue** | Laravel Cloud (staging y producción): región y cifrado según la Ley 1581, PostgreSQL gestionado, worker de colas, disco privado, copias diarias, variables de entorno. Revisión del PDF del audiograma en staging | 6 | La app corre en staging con los datos de prueba, el PDF del audiograma se ve correcto allí y producción está lista para F6 |
| **F6 Validación** | Pruebas con datos reales, ajustes de UX, copias de seguridad verificadas, manual corto, capacitación | 20 | Una jornada completa atendida sin usar SIMEON |
| **Total** | | **188** | |

**Definición de terminado para cualquier fase:** pruebas Pest en verde contra PostgreSQL, Larastan sin errores, Pint aplicado y revisado por la profesional cuando toca algo clínico. Desde F5.5, además, desplegado en staging.

### Prompts para el agente

Guardar en `prompts/` del repositorio (`prompts/HC-F0-01.md`...), uno por entrega, en este orden. Formato y plantilla en `prompts/README.md`:

| Prompt | Contenido |
| --- | --- |
| `HC-F0-01` | Crear proyecto, stack de la sección 2, estructura de 3.2 |
| `HC-F0-02` | Roles, Policies, auditoría, catálogos por seeder, spike de PDF |
| `HC-F1-01` | Catálogos de registro: tipos de documento, municipios (DIVIPOLA), países, actividad económica (CIIU), tipos de examen y listas cerradas |
| `HC-F1-02` | Pacientes: búsqueda por documento antes de crear, sin duplicados, edad calculada, foto por cámara |
| `HC-F1-03` | Empresas convenio y usuaria (NIT con dígito de verificación, actividad económica) |
| `HC-F1-04` | Órdenes con consecutivo, información laboral, exámenes y citas (en una transacción) |
| `HC-F1-05` | Consentimiento y autorización de datos con texto versionado y firma en pantalla |
| `HC-F1-06` | Importación CSV/Excel de pacientes con reporte de filas rechazadas |
| `HC-F1-07` | Cierre de F1: flujo completo, medición de los 3 minutos con la profesional y ajustes |
| `HC-F2-01` | Agenda, estados, pendientes y buscador |
| `HC-F3-01` | Motor de plantillas, formulario genérico, guardado y cierre |
| `HC-F3-02` | Dominio de audiometría con pruebas de los 10 casos |
| `HC-F3-03` | Plantilla Tamiz, tabla de umbrales y audiograma |
| `HC-F4-01` | Plantilla Voz y VHI-10 |
| `HC-F5-01` | PDF de HC y certificado |
| `HC-F5-02` | Portal de empresa y listado exportable |
| `HC-F5.5-01` | Despliegue a Laravel Cloud (staging y producción) |

Cada prompt debe citar la sección de este plan que implementa, los archivos esperados y las pruebas que deben pasar.

## 7. Riesgos y decisiones pendientes

Lo marcado **antes de F3** bloquea el motor de plantillas o los cálculos.

| Tema | Riesgo | Propuesta | Decide | Cuándo |
| --- | --- | --- | --- | --- |
| Norma de evaluaciones ocupacionales | La Res. 2346 de 2007 fue [derogada por la Res. 1843 de 2025](https://www.cancilleria.gov.co/normograma/compilacion/docs/resolucion_mtra_1843_2025.htm); contenidos mínimos y reserva pueden haber cambiado | Revisarla con la profesional antes de cerrar plantillas y certificado | Profesional + asesor | Antes de F3 |
| Reglas GATISST y cortes del VHI-10 | Una sugerencia mal calibrada induce error | Parámetros configurables y 10 + 5 casos reales como pruebas automáticas | Profesional | Antes de F3 |
| Reserva de la HC | Entregar la HC completa a la empresa viola la reserva | Portal solo con certificado; test que lo garantiza | Profesional | Antes de F3 |
| Firma no certificada | Validez ante auditoría | Firma registrada + sello de tiempo + hash; firma certificada en fase 2 | Profesional | Antes de F5 |
| Formato de los PDF | Sin plantilla de referencia | Pedir un PDF actual de SIMEON de Tamiz y Voz | Profesional | Antes de F5 |
| PDF con dompdf | Soporte de SVG/CSS limitado; el audiograma podría verse mal | **Resuelto en el spike de F0:** dompdf 3.1 no dibuja `<svg>` en línea, pero sí el SVG como `<img>` con data-URI (vectorial, sin Imagick) dentro de una caja de alto fijo. Comprobar: `php artisan fonocore:spike-pdf` | Arquitecto | F0 |
| Formularios grandes en Livewire | ~250 campos pueden hacer pesadas las peticiones | `wire:model` diferido, secciones como componentes perezosos (`#[Lazy]`), umbrales en su propio componente | Arquitecto | F3 |
| Hosting y datos sensibles | Datos de salud en la nube (Ley 1581 de 2012); si el servidor queda fuera de Colombia es transferencia internacional | Confirmar región de Laravel Cloud, cifrado en reposo y tránsito, copias diarias, aviso de privacidad y autorización que cubra la transferencia | Usuario + asesor | Antes de F5.5 (el texto de la autorización de datos, antes de `HC-F1-02`) |
| Auditoría con datos clínicos | Al auditar exámenes, los valores anterior y nuevo guardan contenido clínico, y el Super admin puede ver la auditoría (`auditoria.ver`) | Excluir o enmascarar los campos clínicos en la auditoría que ve el Super admin; la Doctora ve el historial de cambios de su HC | Arquitecto + Profesional | Antes de F3 |
| Clasificación de diagnósticos | La Res. 1442 de 2024 adoptó la CIE-11; durante la transición (36 meses, Res. 1657 de 2025, hasta ~agosto de 2027) se sigue codificando en CIE-10 y quien adopta la CIE-11 hace codificación dual | **Decidido (10 dic 2026):** CIE-11 (OMS 2026-01) como principal + CIE-10 de SISPRO al lado, elegidas ambas por la profesional. Fecha de fin de la transición parametrizable; después, solo CIE-11 y las HC cerradas conservan los dos códigos | Usuario | Cerrado (pantalla en F3) |
| Clasificación de ocupaciones | SIMEON usa CIUO-08 A.C., pero la vigente es la CUOC (Decreto 654 de 2021) | **Decidido (10 dic 2026):** CUOC 2026 del DANE (682 ocupaciones, 14.366 denominaciones para buscar) | Usuario | Cerrado |
| Énfasis | SIMEON tiene 19 énfasis de varias especialidades | **Decidido (10 dic 2026):** solo Sistema Auditivo (Tamiz) y Sistema Fonatorio (Voz); otro se agrega desde `/admin` | Usuario | Cerrado |
| EPS, ARL y AFP | No se inventan códigos ni NIT | **ARL y AFP resueltas (10 dic 2026):** tablas de referencia de SISPRO (sin NIT; traen entidades históricas, que se inactivan desde `/admin`). **EPS resuelta (10 dic 2026):** listado "EPS vigentes" del Ministerio de Salud (5 jun 2025, 28 entidades con NIT y régimen), una fila por entidad. Revisar si hay versión más reciente tras la reorganización territorial de marzo de 2026 | Usuario | Cerrado (revisar versión antes de producción) |
| Búsqueda de diagnósticos | La búsqueda por fragmento mezcla resultados ("ruido" también encuentra "obstruido") | Ordenar primero las coincidencias por código y por palabra completa en el widget de diagnóstico | Arquitecto | F3 |
| Soporte de Laravel | Laravel 12 deja de recibir parches de seguridad en febrero de 2027, justo en la salida a producción | **Resuelto (10 dic 2026):** migrado a Laravel 13.46.0 antes de F1; `composer audit` sin avisos | Arquitecto | Cerrado |
| Datos del sistema externo | Doble digitación | Formulario + importación CSV; confirmar si el sistema externo exporta | Usuario | F1 |
| Usuarios | ¿Una o varias profesionales? ¿recepción separada? | **Decidido (9 dic 2026):** Super admin, Registrador (registra y agenda), Doctora (única con acceso clínico), Empresa (certificados por cédula) | Usuario | Cerrado |
| Calendario | Fiestas reducen horas | Holgura en F1; salida en febrero de 2027 | Usuario | — |
