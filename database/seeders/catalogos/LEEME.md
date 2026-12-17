# Catálogos oficiales

Archivos generados con `php artisan catalogos:convertir` a partir de lo que publica cada fuente.
`php artisan db:seed` los carga en cada entorno (`CatalogosOficialesSeeder`), después de verificar
el SHA-256 de cada CSV contra `manifiesto.json`. **No edite los CSV a mano:** se regeneran desde la fuente.

| Catálogo | Fuente | Para qué |
| --- | --- | --- |
| `cie11.csv` | OMS, CIE-11 MMS en español (capítulos 01 a 25) | Diagnóstico principal (Res. 1442 de 2024) |
| `cie10.csv` | MinSalud, tabla de referencia CIE10 de SISPRO | Diagnóstico dual mientras dure la transición a la CIE-11 |
| `cuoc.csv`, `cuoc-denominaciones.csv` | DANE, CUOC (Decreto 654 de 2021) | Ocupación del trabajador |
| `arl.csv`, `afp.csv` | MinSalud, tablas de referencia ARL y AFP de SISPRO (sin NIT; nombre = razón social) | Afiliación del trabajador |
| `eps.csv` | MinSalud, listado "EPS vigentes del régimen contributivo y subsidiado" (PDF) | Afiliación del trabajador; una fila por entidad con NIT y régimen |
| `tipos-documento.csv` | MinSalud, tabla de referencia TipoIdPISIS de SISPRO | Tipo de documento del paciente |
| `sexos.csv` | MinSalud, tabla de referencia Sexo de SISPRO (columna Nombre: Hombre, Mujer, Indeterminado o Intersexual) | Sexo biológico |
| `grupos-etnicos.csv` | MinSalud, tabla de referencia GrupoEtnico de SISPRO | Grupo étnico (opcional) |
| `departamentos.csv`, `municipios.csv` | DANE, DIVIPOLA "Códigos municipios" en datos.gov.co (CSV) | Ciudad del paciente |

Las EPS **"No recuerda"** y **"Magisterio"**, y **"Régimen de excepción"** en ARL y AFP, no están en los listados del
Ministerio: son opciones del sistema (`es_del_sistema`) que crea `CatalogosBaseSeeder`. La importación oficial no las
cuenta, no las sobrescribe y no las desactiva.

Qué tipos de documento son colombianos (no se pregunta la nacionalidad) y cuáles no se ofrecen para pacientes (NIT)
se configura en `config/registro.php`, no en el CSV.

SISPRO conserva entidades históricas como habilitadas (por ejemplo ISS, Cajanal o BBVA Horizonte en AFP).
Cuáles se ofrecen al registrar se decide inactivándolas desde `/admin`; nunca se borran.

La versión, la URL de descarga y el SHA-256 del archivo original de cada uno están en `manifiesto.json`.

## Atribución y licencia de la CIE-11

Clasificación Internacional de Enfermedades, 11.ª revisión (CIE-11), © Organización Mundial de la Salud,
publicada bajo licencia CC BY-ND 3.0 IGO (https://icd.who.int/en/docs/ICD11-license.pdf).
FonoCore incorpora el código, el título y la URI de cada entidad tal como los publica la OMS; solo
omite los guiones con que la tabulación marca la profundidad jerárquica. Las tablas de correspondencia
CIE-10 ↔ CIE-11 de la OMS no se usan: requieren un acuerdo aparte con la OMS.

## Actualizar un catálogo

1. Descargue el archivo nuevo de la fuente oficial (URL en `manifiesto.json`).
2. Conviértalo, por ejemplo:

   ```bash
   php artisan catalogos:convertir cie11 SimpleTabulation-ICD-11-MMS-es.zip \
     --fuente="OMS - CIE-11 ..." --version-fuente="2027-01" --url="..." --licencia="..."
   ```

   Fuentes: `cie10`, `arl`, `afp`, `tipos-documento`, `paises`, `sexos`, `grupos-etnicos` (Excel de SISPRO),
   `eps` (PDF del Ministerio de Salud), `cie11` (zip de la OMS), `cuoc` (Excel de estructura del DANE),
   `divipola` (CSV del DANE en datos.gov.co, produce departamentos y municipios).
   El Excel de SISPRO se obtiene con el botón "Exportar a Excel" de la tabla de referencia, que pide un correo. El PDF de EPS se lee con `smalot/pdfparser` (dependencia de desarrollo).
3. Revise el diff, haga commit de los CSV y del manifiesto, y corra `php artisan db:seed` en cada entorno.
   Los códigos que ya no vengan quedan inactivos; nunca se borran.
