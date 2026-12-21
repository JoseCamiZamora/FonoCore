# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

> Responde y documenta en **español**. Código, nombres de clases y tablas del dominio clínico también en español.

## 1. Stack y contexto

- **Proyecto:** FonoCore, piloto de Historia Clínica (HC) de Fonoaudiología Ocupacional: Registro, Agenda/HC de Tamiz y Voz, Reportes PDF y Portal de Empresa.
- **Stack:** PHP 8.4+, **Laravel 13**, **PostgreSQL**, Laravel Cloud (misma base arquitectónica que Integra 360). El despliegue a Laravel Cloud es la fase **F5.5**; hasta entonces todo se prueba en local.
- **Interfaz:** aplicación Laravel monolítica con **Blade + Livewire + Alpine.js + Tailwind** (Vite). **No hay API ni frontend separado:** no crear `routes/api.php`, no instalar Sanctum/Passport, no usar Vue/React/Inertia. Todas las rutas van en `routes/web.php`.
- **Flujo de trabajo:** desarrollo incremental por prompts (`prompts/HC-F0-01.md` en adelante; ver `prompts/README.md`), una tarea a la vez: un prompt, una rama `feature/*` desde `develop` y un PR.
- **Documentos de referencia:**
  - `docs/plan-implementacion.md`: arquitectura, modelo de datos, fases y riesgos. Es la fuente de verdad técnica.
  - `docs/analisis-referencia-simeon.md`: campos y secciones de Tamiz y Voz observados en SIMEON. Es la fuente para escribir las plantillas.
  - `docs/datos-profesional.md`: lo que falta que entregue la profesional y dónde se carga cada dato.
  - `docs/manual-usuario.md`: manual corto por rol. Si cambia una pantalla, se actualiza.

## 2. Reglas inquebrantables (NO romper)

1. **Inmutabilidad de HC cerrada:** una historia en estado `Cerrado` **NUNCA** se edita ni se sobrescribe. Toda corrección posterior se guarda únicamente como **nota aclaratoria** (`notas_aclaratorias`) con usuario, fecha y motivo. Se refuerza en tres capas: Policy, evento `updating` del modelo `Examen` y Acciones.
2. **Versionado de plantillas:** cada examen guarda la versión exacta de `plantillas_examen` con la que se diligenció. Una versión publicada es inmutable; un cambio crea una versión nueva y jamás altera exámenes históricos.
3. **Herencia de datos comunes:** el encabezado de la orden, la identificación del paciente y la información laboral viven en `pacientes` y `ordenes`. Los exámenes los heredan. No duplicar formularios ni columnas en cada examen.
4. **Reserva legal de la HC:** se rige por la Res. 1843 de 2025 (evaluaciones ocupacionales), la Res. 1995 de 1999 (historia clínica) y la Ley 1581 de 2012 (datos personales). El portal de empresa y el certificado laboral **NUNCA** exponen antecedentes, respuestas clínicas ni detalles de la HC; solo muestran el resultado (normal/anormal), las restricciones y las recomendaciones. La HC completa es solo para el trabajador y el archivo.
5. **Auditoría obligatoria:** toda creación, edición, cambio de estado o cierre queda en la tabla `auditoria` (quién, qué, cuándo, valor anterior y nuevo), mediante `owen-it/laravel-auditing` configurado con esa tabla. Los datos sensibles que el Super admin no debe ver se auditan enmascarados con `App\Support\Auditoria\DatoReservado` (`$attributeModifiers` del modelo): queda que cambiaron, no el valor (hoy, la discapacidad del paciente). La contraseña nunca se copia (`$auditExclude`), pero su cambio queda como evento propio (`User::EVENTO_CONTRASENA`, con `App\Support\Auditoria\EventoAuditoria`, igual que los roles).
6. **Control de roles estricto:** cuatro roles (`App\Enums\Rol`), con su matriz de permisos en `Rol::permisos()` y aplicada por `RolesYPermisosSeeder`:
   - **Super admin** (`super_admin`): usuarios, profesionales, catálogos, empresas, auditoría y lo inactivo (único con `inactivos.gestionar`: ve, desactiva y reactiva). Todo en `/admin`. **No ve contenido clínico** de la HC.
   - **Registrador** (`registrador`): registra paciente, empresa, orden y consentimiento, y agenda las citas. No es la doctora y no abre la HC.
   - **Doctora / profesional** (`profesional`): la única que ve, diligencia y cierra la HC. También registra pacientes y su firma del consentimiento, crea o edita empresas, crea órdenes (`ordenes.gestionar`, decisión del 21 dic 2026), publica su disponibilidad (`disponibilidad.gestionar`, cada una la suya) y agenda.
   - **Empresa** (`empresa`): busca a sus trabajadores por cédula y descarga solo sus certificados (global scope por `empresa_id` + Policy + prueba que lo verifica).

   Un usuario puede tener **varios roles** y suma sus permisos (Doctora + Super admin es válido); Empresa va solo y exige `empresa_id`. Los datos que firman la HC (registro, especialidad, firma) viven en `profesionales`, no en `users`. Se autoriza siempre por **permiso** (`App\Enums\Permiso`, Policies o middleware `permission:`), nunca preguntando por el nombre del rol; las Acciones y pantallas tampoco usan el enum `Rol` (reglas como "siempre queda alguien que administre usuarios" se miden por permiso). No hay registro público: los usuarios los crea el Super admin en `/admin/usuarios` con su contraseña (`Password::defaults()`), sin correo de bienvenida (decisión del 18 dic 2026); al editar puede ponerles una nueva. El correo es el usuario de ingreso: solo lo cambia el Super admin, no la persona en Ajustes → Perfil.

   **Policies** (`app/Policies`): **todo modelo nuevo nace con su Policy** (`tests/Feature/Autorizacion/PoliciesTest.php` falla si falta o si algo pregunta por el rol con `hasRole`, `role:` o `@role`). Las Policies no usan el enum `Rol`. No se agrega `Gate::before` que conceda todo al Super admin. Los catálogos comparten `CatalogoPolicy`, registrada sobre la clase base `Catalogo` en `AppServiceProvider`. Usuarios, profesionales, empresas, códigos de catálogo y auditoría nunca se borran: se desactivan. Un usuario inactivo no inicia sesión y pierde la sesión abierta (`AsegurarUsuarioActivo`).
7. **Cálculos clínicos:** el sistema calcula PTA, SAL, ELI, Larsen, la sugerencia GATISST, la comparación contra la audiometría base (CUAT/CUAP ≥ 15 dB) y el VHI-10 (0–40, ítems 1–10), pero **la profesional siempre confirma o ajusta**, y se registra si cambió la sugerencia (`sugerencias_clinicas`). Ningún punto de corte clínico va quemado en el código: todos son parametrizables (`config/clinico.php` o tabla de parámetros). Los de audiometría (`clinico.audiometria`, clases en `app/Domain/Audiometria`) son **simulados** hasta que la profesional entregue los suyos; cómo cambiarlos y cargar sus casos está en `tests/Fixtures/audiometria/LEEME.md`. El corte del VHI-10 (`clinico.vhi10`, clases en `app/Domain/Voz`) también es **simulado**: `tests/Fixtures/voz/LEEME.md`.

## 3. Arquitectura de la aplicación

Capas (ver `docs/plan-implementacion.md` §3):

- **Componentes Livewire** (`app/Livewire/{Registro,Agenda,Examen,Portal,Reportes,Admin}`): estado de pantalla, autorización y llamadas a Acciones. Sin reglas de negocio ni cálculos.
- **Acciones** (`app/Actions`): una clase por caso de uso (`CrearOrden`, `GuardarBorrador`, `CerrarExamen`, `AgregarNotaAclaratoria`, `GenerarPdfHc`...). Son las únicas que cambian el estado de un examen y las que abren transacciones.
- **Dominio** (`app/Domain/{Audiometria,Voz,Plantillas}`): PHP puro, sin Eloquent ni peticiones. Aquí van los cálculos clínicos, probados con casos reales anonimizados en `tests/Fixtures/`.
- **Estados:** el enum `EstadoExamen` define las transiciones permitidas (`puedeTransicionarA()`).
- **Motor de plantillas:** las plantillas se escriben en JSON en `plantillas/{examen}/v{n}.json` (formato en su `LEEME.md`) y se publican con `php artisan plantillas:publicar`; una con `borrador: true` no se puede usar en producción. Los campos simples los pinta el formulario genérico; un bloque puede llevar un componente propio (`"widget"`, enum `App\Domain\Plantillas\Widget`: hoy `equipo`, `umbrales`, `resultados_audiometria`, `comparacion_base`, `diagnostico`, `recomendaciones`, `vhi10`, `resultado_vhi10` y `remisiones`), cuyos datos van en sus tablas y no en `respuestas` (`App\Support\Examenes\WidgetsHistoria`). Un campo de opción con `"sugerencia"` recibe lo que propone el sistema (`CalculosHistoria`). Los componentes de resultados y las sugerencias dicen qué componente necesitan (`necesita()`). Las reglas de validación se generan desde la plantilla en dos niveles: borrador (nunca bloquea) y cierre (exige obligatorios).
- **Audiograma:** un solo componente Blade, `<x-audiograma>` (`app/View/Components/Audiograma.php` + `resources/views/components/audiograma.blade.php`), que genera SVG en el servidor. Se usa en la pantalla y en el PDF. No agregar librerías de gráficas en JS. **En el PDF va como `<img>` con data-URI dentro de una caja de alto fijo:** dompdf no dibuja `<svg>` en línea (resultado del spike de F0).
- **PDF** (HC-F5-01): `barryvdh/laravel-dompdf` con vistas en `resources/views/pdf/` (un archivo por componente en `pdf/widgets/`; un componente nuevo necesita el suyo). `GenerarDocumentosExamenJob` los genera en cola al cerrar y con cada nota aclaratoria (`GenerarDocumentoExamen`): se guardan en disco privado con su SHA-256 en `documentos_examen`, no se regeneran al descargar y cada nota es una versión nueva de la historia. Los que falten: `php artisan documentos:generar`. Sin plantilla aprobada, cortes reales y datos de la IPS (`config/ips.php`, `IPS_*`) salen marcados «Sin validez».
- **Certificado de la empresa** (regla 4): la vista recibe solo `ContenidoCertificado`, que es una lista cerrada; nunca se le pasa el examen. La plantilla dice qué campo da el resultado (`"certificado": "resultado"` con sus `"resultados"`) y cuál las restricciones. Solo salen las recomendaciones con `en_certificado`; de las remisiones, a quién y nunca el motivo. Si se agrega algo, la prueba de reserva de `tests/Feature/Documentos` debe seguir pasando. Una nota aclaratoria puede corregirlo (`certificado_resultado` y `certificado_restricciones` de la nota): sale otra versión y la historia cerrada no cambia.
- **Portal de empresa** (HC-F5-02): se busca por el documento completo, o se descargan en un ZIP los de un periodo corto («Descargar varios», HC-F5-04: `FiltroCertificados`, con la contraseña otra vez); **nunca se muestra una lista de trabajadores**. Qué ve la empresa está en un solo lugar, `DocumentoExamen::filtrarParaEmpresa` (convenio de la orden, versión vigente y sin los «Sin validez», `config/portal.php`); lo aplican el global scope `CertificadosDeSuEmpresa` a todo usuario con `empresa_id`, la Policy `descargarEnPortal` y la pantalla. Cada descarga queda en `descargas_certificado`.
- **Inicio** (HC-F5-06): lo que se ve depende de los permisos, no del rol (`App\Livewire\Inicio`, datos en `App\Support\Inicio\ResumenInicio`). Solo lleva a las pantallas de siempre; no cambia nada por sí misma, salvo abrir una historia con `IniciarExamen`, como la agenda.
- **Auditoría** (HC-F5-06): `/admin/auditoria` y su Excel, con `auditoria.ver`. Junta la tabla `auditoria` y `descargas_certificado` (`FiltroAuditoria`). Nunca muestra contenido clínico ni datos personales del paciente: lo oculta `PresentacionAuditoria` al mostrar, porque la tabla es de solo inserción y guarda registros viejos sin ocultar. Un modelo nuevo con datos clínicos o personales necesita su lugar ahí y su `DatoReservado`. El Excel tiene un tope de renglones (`AuditoriaExport::MAXIMO_RENGLONES`, uno por campo cambiado; unos 8 KB de memoria cada uno): si se pasa, vuelve a la pantalla y pide acotar.
- **Errores de quien usa la aplicación:** las páginas de error son propias (`resources/views/errors/`, sin base de datos ni Vite, siempre con salida). `resources/js/app.js` lleva el aviso de sesión vencida en español, sube la pantalla al primer error tras guardar y el aviso de cambios sin guardar (`x-data="avisoSinGuardar"` en la raíz de un formulario largo; la historia tiene el suyo). Los correos se comparan en minúscula (ingreso incluido) y la cédula se guarda solo con dígitos.
- **Cabeceras de seguridad:** `App\Http\Middleware\CabecerasSeguridad` en toda respuesta (sin marcos de otros sitios, `nosniff`, `Referrer-Policy`, cámara solo propia y HSTS con HTTPS). Ninguna pantalla puede mostrar un PDF ni otra página de FonoCore en un `<iframe>`.
- **Propiedades calculadas de Livewire** (`#[Computed]`): se leen como propiedad (`$this->examen`), declarada con `@property-read` para Larastan, y se sueltan con `unset()` después de cambiarlas. Llamadas como método se consultan de nuevo cada vez.
- **Exámenes cerrados** (HC-F5-02): `/reportes/examenes-cerrados`, para quien tiene `agenda.ver`, sin resultados. La pantalla y el Excel comparten `FiltroExamenesCerrados`.
- **Archivos** (fotos, firmas, PDF): siempre en disco privado, servidos por ruta protegida con Policy.

## 4. Base de datos: PostgreSQL

- **Motor:** PostgreSQL 16 o superior en todos los entornos: local, pruebas, staging y producción (Laravel Cloud). `DB_CONNECTION=pgsql`. **No usar SQLite ni MySQL**, tampoco en pruebas: el código depende de `jsonb`, `ILIKE` e índices propios de Postgres.
- **Núcleo relacional** (consultable/calculable): `pacientes`, `empresas`, `ordenes`, `citas`, `examenes`, `audiometria_umbrales`, `audiometria_base`, `vhi10_respuestas`, `diagnosticos`, `recomendaciones`, `remisiones`, `consentimientos`, `equipos`, `usuarios` (tabla `users` de Laravel: credenciales, `activo`, `empresa_id` y uno o varios roles), `profesionales` (registro profesional y firma, ligada a su usuario), `disponibilidades` y `auditoria`.
- **Activos e inactivos** (plan §4.3): catálogos, empresas, usuarios y profesionales se activan o desactivan, nunca se borran; lo inactivo sale de selectores y listados, pero sigue visible donde ya se usó. Pacientes y órdenes no se desactivan.
- **Tablas de soporte:** `tipos_examen`, `plantillas_examen`, `equivalencias_cie`, `textos_legales`, `importaciones_pacientes`, `notas_aclaratorias`, `sugerencias_clinicas`, y los catálogos de referencia (`cie11`, `cie10`, `cuoc`, `cuoc_denominaciones`, `eps`, `arl`, `afp`, `tipos_documento`, `paises`, `sexos`, `grupos_etnicos`, `departamentos`, `municipios`, `tipos_evaluacion`, `enfasis`, `identidades_genero`, `estados_civiles`, `niveles_educativos`, `turnos`, `rangos_salariales`, `fuentes_exposicion`). La zona del paciente es el enum `Zona` (urbana/rural); la modalidad de la orden, el enum `Modalidad` (solo intramural en el piloto).
- **Catálogos oficiales:** CIE-11 (OMS), CIE-10, ARL, AFP, tipos de documento, países, sexo y grupo étnico (SISPRO), EPS (listado de EPS vigentes del Ministerio de Salud, una fila por entidad, más las opciones del sistema "No recuerda" y "Magisterio"; ARL y AFP llevan "Régimen de excepción": `opcionesDelSistema()` del modelo), CUOC y DIVIPOLA (DANE) van como CSV en `database/seeders/catalogos/`, con `manifiesto.json` (fuente, versión, URL, SHA-256) y `LEEME.md`. `CatalogosOficialesSeeder` los carga en todos los entornos y verifica el SHA-256. **No se editan a mano:** se regeneran con `php artisan catalogos:convertir` desde el archivo de la fuente (convertidores en `app/Support/Catalogos`). Nada se borra: lo que sale de la fuente queda `activo = false`.
- **Diagnósticos: codificación dual.** El diagnóstico principal es CIE-11 (Res. 1442 de 2024); mientras dure la transición (36 meses, Res. 1657 de 2025) cada diagnóstico lleva también su código CIE-10, elegido por la profesional. La fecha de fin de la transición es un parámetro, no va quemada. La CIE-11 conserva código, título y URI de la OMS (licencia CC BY-ND 3.0 IGO); no se usan las tablas de equivalencia CIE-10 ↔ CIE-11 de la OMS (requieren acuerdo aparte). En su lugar hay **equivalencias propias** (`equivalencias_cie`, decisión del 14 dic 2026): se aprenden al cerrar una historia con un par nuevo o las registra el Super admin en `/admin/equivalencias-cie`; al elegir una CIE-10 se propone su CIE-11, que la profesional puede cambiar. Fin de la transición: `clinico.cie10_hasta` (provisional, 31 de agosto de 2027); hasta ese día la CIE-10 es obligatoria para cerrar.
- **Ocupación:** CUOC (Decreto 654 de 2021), no CIUO-08. Se busca por denominación (`cuoc_denominaciones`) y se guarda la ocupación de 5 dígitos.
- **Textos legales** (consentimiento del examen y autorización de datos, HC-F1-06): versionados en `resources/textos-legales/{tipo}/v{n}.md` (ver su `LEEME.md`) y publicados por `TextosLegalesSeeder`. Una versión publicada no se edita: un cambio es el archivo siguiente. Cada consentimiento guarda la versión exacta que se firmó. El paciente firma una sola vez, al registrarse (`paciente_id`), y cada orden hereda una copia (`HeredarConsentimiento`, `origen_id`); vuelve a firmar si cambia la versión, y si la orden requiere acompañante firma él en esa orden. Un texto con `borrador: true` no se puede firmar en producción (`config/consentimientos.php`).
- **Importación de pacientes por Excel** (HC-F1-07): columnas en `App\Support\Pacientes\ColumnasImportacion` (la plantilla y la lectura usan la misma lista); se procesa en cola (`ProcesarImportacionPacientesJob`), así que en local necesita el worker de `composer run dev`. Reglas de cada fila: `DatosPaciente::reglasImportacion`.
- **Agenda** (HC-F2-01 y HC-F2-02): cada profesional ve solo su agenda; `agenda.ver_todas` (Registrador) permite elegir. Las citas solo se ponen en bloques libres de las `disponibilidades` (`App\Support\Agenda\BloquesLibres`). La base impide citas y espacios cruzados de una profesional (restricciones `EXCLUDE`, extensión `btree_gist`). Las citas solo cambian por las Acciones de `app/Actions/Agenda`, que bloquean la fila de la profesional; no se borran, se cancelan con motivo obligatorio (reservado en la auditoría). Si la atención de una cita ya empezó con un examen, el que sigue pendiente en ella se pasa a otra fecha o se cancela solo (`SacarExamenDeCita`). Días de atención (lunes a sábado) y minutos por cita en `config/clinico.php`.
- **Historia clínica** (HC-F3-01): se abre desde la agenda (`IniciarExamen`: la profesional de la cita, desde ese día y con el consentimiento firmado). Solo la cambian las Acciones de `app/Actions/Examenes`. El borrador guarda lo válido y nunca se frena; el cierre exige los obligatorios (`RevisionRespuestas` aplica las mismas reglas en la pantalla y en las Acciones). `examenes.revision` evita que dos ventanas se pisen. Una historia abierta que no se termina la cancela su profesional con motivo (`CancelarHistoria`); es final. Al cerrar, `examenes.encabezado` conserva los datos heredados del paciente y la orden. Rutas `hc.*`, solo con permisos clínicos.
- **Audiometría** (HC-F3-03): la profesional elige un audiómetro activo (`equipos`, en `/admin/equipos`, permiso `equipos.gestionar`); si la calibración está vencida se avisa, se deja seguir y el encabezado lo anota al cerrar. Los umbrales van en `audiometria_umbrales` (`UmbralesHistoria`) y solo cambian con la historia abierta. Al cerrar, `CerrarExamen` guarda los cálculos en `examenes.calculos`, quién firma como está ese día en `examenes.firma`, una fila de `sugerencias_clinicas` por regla y, si la profesional lo decide, cambia la base (`CambiarAudiometriaBase`). Es audiometría de confirmación (CUAP) si la última historia cerrada después de la base quedó con CUAT.
- **Diagnóstico y recomendaciones** (HC-F3-04): `diagnosticos` (posición 1 = principal; búsqueda en `BuscadorCie`, que ordena código, palabra completa y fragmento) y `examen_recomendaciones`, sobre el catálogo interno `recomendaciones` por tipo de examen (no son obligatorias). Los datos laborales de la orden se corrigen desde una historia abierta con `ActualizarDatosLaborales` (cargo, descripción, área, turno, rango salarial y fuente de exposición; no la empresa ni el tipo de evaluación).
- **Voz** (HC-F4-01 y HC-F4-02): la versión vigente es `plantillas/voz/v4.json`. Las 10 preguntas del VHI-10 van en la plantilla (`preguntas`), con su dominio, y las respuestas en `vhi10_respuestas` (`Vhi10Historia`). Solo sugiere la interpretación del VHI-10, nunca el resultado de la evaluación. Las remisiones salen del catálogo interno `remisiones` por tipo de examen y se guardan en `examen_remisiones` con su motivo, obligatorio para cerrar; **el motivo nunca sale en el certificado de la empresa**.
- **Formulario dinámico:** el resto de respuestas clínicas va en `examenes.respuestas` como **`jsonb`** (`$table->jsonb(...)`), validado contra su `plantillas_examen`. `plantillas_examen.definicion` también es `jsonb`. Si se filtra por claves del JSON, usar un índice GIN.
- **Convenciones de migraciones:**
  - Fechas y horas con `timestampTz()` / `timestampsTz()`; la zona de la app es `America/Bogota`.
  - Unicidad real en la base, no solo en validación: `pacientes (tipo_documento, numero_documento)`, una audiometría base vigente por paciente (índice único parcial `WHERE vigente`), un VHI-10 por ítem y examen.
  - Estados y opciones cerradas como `string` + cast a enum de PHP; agregar `CHECK` en la migración cuando el valor sea crítico (por ejemplo `examenes.estado`).
  - Claves foráneas siempre con `constrained()`. Nada de `cascadeOnDelete` sobre datos clínicos: las HC no se borran.
  - `audiometria_umbrales` incluye la columna `via` desde el inicio, aunque el piloto solo use la vía aérea.
- **Búsquedas:** nombres y documentos con `ILIKE`. La extensión `unaccent` permite buscar sin tildes; habilitarla en una migración (`CREATE EXTENSION IF NOT EXISTS unaccent`).
- **Consecutivo de órdenes:** usar una secuencia de Postgres o `lockForUpdate` dentro de una transacción, nunca `max()+1` sin bloqueo.

## 5. Flujo de estados del examen

`Asignado` → `En proceso` → `Cerrado`. Desde `Asignado` también puede pasar a `No se presentó`, `Cancelado` o `Aplazado`; `Aplazado` y `No se presentó` vuelven a `Asignado` con una cita nueva (la falta queda en la cita, `incumplida`), o pasan a `Cancelado` si ya no se harán. `En proceso` puede pasar a `Cancelado`. `Cerrado` es final.

## 6. Comandos

Puesta en marcha completa en `README.md`.

```bash
docker compose up -d --wait              # PostgreSQL 17 local (crea fonocore y fonocore_test)
composer run dev                         # servidor, cola, logs y Vite juntos
php artisan migrate                      # esquema
composer test                            # limpia config cacheada y corre toda la suite (Pest) contra PostgreSQL
php artisan test --filter=EntornoTest    # una prueba o clase
./vendor/bin/pint                        # formato (el CI corre pint --test)
```

```bash
php artisan db:seed                      # roles/permisos y catálogos base (idempotente; en local/testing también datos de ejemplo)
php artisan fonocore:crear-super-admin   # primer usuario de cada entorno (pide los datos en consola)
php artisan catalogos:convertir cie11 archivo-oficial --fuente="..." --version-fuente="..." [--url=...] [--licencia=...]   # cie10 | arl | afp | tipos-documento | paises | sexos | grupos-etnicos | eps | cie11 | cuoc | divipola → CSV + manifiesto
php artisan catalogos:importar cie11 ruta.csv --fuente="..." --version-fuente="..." [--desactivar-ausentes] [--simular]
```

```bash
./vendor/bin/phpstan analyse --memory-limit=1G   # Larastan nivel 6 (phpstan.neon); el CI lo exige sin errores
php artisan documentos:generar [--ahora] # PDF que falten de las historias cerradas
php artisan plantillas:publicar          # publica las versiones nuevas de plantillas/ (también lo hace db:seed)
php artisan fonocore:spike-pdf           # PDF de prueba del audiograma (datos sintéticos) en storage/app/private/spikes
```

- Las pruebas usan **siempre** `fonocore_test` (forzado en `phpunit.xml`). `tests/TestCase.php::createApplication()` aborta si la base no es PostgreSQL o no termina en `_test`. No quitar esa guarda.
- `tests/Feature/EntornoTest.php` fija PostgreSQL 16+, `America/Bogota`, idioma `es` y columnas `timestamptz`. Si falla, se corrige la configuración, no la prueba.
- `config/database.php` solo define la conexión `pgsql`; no agregar otros motores.

## 6.1 Notas del starter kit

- La base es el starter kit oficial de Livewire (Laravel 12, **Livewire 4**, Volt, Flux gratuito), migrado a **Laravel 13** con Pest 5 y PHPUnit 13 el 10 de diciembre de 2026 (Laravel 12 deja de recibir parches de seguridad en febrero de 2027).
- `composer.json` ignora dos avisos de seguridad (`config.policy.advisories.ignore-id`) porque Packagist publicó mal sus rangos y bloqueaba todo Laravel 13; la razón y el rango real están junto a cada ID. No agregar más excepciones sin verificar el aviso en GitHub, y quitarlas cuando Packagist corrija los datos. `composer audit` debe quedar limpio.
- `tests/Feature/IdiomaEspanolTest.php` compara `lang/es/*.php` con los mensajes del framework: si una actualización de Laravel agrega o cambia textos, falla hasta traducirlos. `config/livewire.php` fija `component_layout` en `components.layouts.app`, porque el valor por defecto de Livewire 4 (`layouts::app`) no existe en el kit.
- Las pantallas de acceso usan el diseño de FonoCore (HC-F5-03, `components/layouts/auth.blade.php`); las de ajustes están en español pero conservan el estilo del kit. El logo es `<x-app-logo-icon>` (mismo trazo en `public/favicon.svg` y `.ico`). **La aplicación abre en modo claro**; el oscuro lo elige cada persona (`partials/tema.blade.php`): no poner `class="dark"` en los diseños y dar a cada pantalla sus clases `dark:`. Los textos de pantalla van escritos en español directamente en las vistas; los mensajes del framework (validación, autenticación, correos, páginas de error, spatie) se traducen en `lang/es/*.php` y `lang/es.json`.

## 7. Reglas de código para el agente

- Ejecuta **solo el prompt actual**. No adelantes módulos de fases posteriores ni agregues alcance fuera del piloto (sin RIPS, facturación, estadísticas, extramural/telesalud ni audiometría ósea/logoaudiometría, aunque `audiometria_umbrales` deje lista la columna `via`).
- No modifiques migraciones ya ejecutadas ni esquemas base sin que se indique explícitamente: crea una migración nueva.
- Validación: en Livewire usa **Form Objects** (`Livewire\Form`) o las reglas generadas desde la plantilla; usa **Form Requests** solo en controladores tradicionales (descargas, exportaciones).
- Autorización con Policies + middleware de permiso por área en los grupos de rutas (`/`, `/admin`, `/portal`; ver `App\Enums\Area`).
- Usa **transacciones de BD** al crear órdenes con sus exámenes y citas, al cerrar exámenes y al cambiar la audiometría base.
- Código limpio, con nombres en español para el dominio clínico.
- Definición de terminado: pruebas Pest en verde, Larastan sin errores y Pint aplicado. Si toca algo clínico, debe estar cubierto con casos de `tests/Fixtures/`.
