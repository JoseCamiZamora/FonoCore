<?php

use App\Enums\Area;
use App\Enums\Permiso;
use App\Http\Controllers\ArchivoPacienteController;
use App\Http\Controllers\CertificadoPortalController;
use App\Http\Controllers\CertificadosZipController;
use App\Http\Controllers\DescargaImportacionController;
use App\Http\Controllers\DocumentoExamenController;
use App\Http\Controllers\ExportarAuditoriaController;
use App\Http\Controllers\ExportarExamenesCerradosController;
use App\Http\Controllers\FirmaConsentimientoController;
use App\Http\Controllers\FirmaProfesionalController;
use App\Livewire\Admin\Auditoria;
use App\Livewire\Admin\Catalogos\GestionCatalogos;
use App\Livewire\Admin\Equipos\GestionEquipos;
use App\Livewire\Admin\Equivalencias\GestionEquivalenciasCie;
use App\Livewire\Admin\Profesionales\GestionProfesionales;
use App\Livewire\Admin\Usuarios\FormularioUsuario;
use App\Livewire\Admin\Usuarios\ListadoUsuarios;
use App\Livewire\Agenda\Agenda;
use App\Livewire\Agenda\AgendarCita;
use App\Livewire\Agenda\BuscadorOrdenes;
use App\Livewire\Agenda\MiDisponibilidad;
use App\Livewire\Agenda\Pendientes;
use App\Livewire\Examen\FormularioExamen;
use App\Livewire\Examen\VerHistoria;
use App\Livewire\Inicio;
use App\Livewire\Portal\Certificados;
use App\Livewire\Registro\Consentimientos\ConsentimientoOrden;
use App\Livewire\Registro\Consentimientos\ConsentimientoPaciente;
use App\Livewire\Registro\Empresas\FormularioEmpresa;
use App\Livewire\Registro\Empresas\ListadoEmpresas;
use App\Livewire\Registro\Ordenes\FormularioOrden;
use App\Livewire\Registro\Pacientes\FormularioPaciente;
use App\Livewire\Registro\Pacientes\ImportarPacientes;
use App\Livewire\Registro\Pacientes\ListadoPacientes;
use App\Livewire\Reportes\ExamenesCerrados;
use Illuminate\Support\Facades\Route;
use Livewire\Volt\Volt;

/*
| Grupos por área (plan §3.3). Cada grupo exige sesión y uno de los permisos del área
| (App\Enums\Area::permisos()); nunca se pregunta por el nombre del rol.
| Las rutas de contenido clínico deben llamarse "hc.*" y exigir el permiso hc.ver
| (lo verifica tests/Feature/Rutas/ProteccionDeRutasTest.php).
*/

/*
| Empresas (HC-F1-02): las mismas pantallas en el área interna y en /admin.
| Cada área decide quién entra; el permiso empresas.gestionar y EmpresaPolicy deciden qué hace.
*/
$rutasEmpresas = function () {
    Route::middleware('permission:'.Permiso::GestionarEmpresas->value)
        ->prefix('empresas')
        ->name('empresas.')
        ->group(function () {
            Route::livewire('/', ListadoEmpresas::class)->name('index');
            Route::livewire('/crear', FormularioEmpresa::class)->name('crear');
            Route::livewire('/{empresa}/editar', FormularioEmpresa::class)->name('editar');
        });
};

// Interno: registrador y profesional.
Route::middleware(['auth', Area::Interna->middleware()])->group(function () use ($rutasEmpresas) {
    Route::livewire('/', Inicio::class)->name('inicio');
    $rutasEmpresas();

    // Pacientes (HC-F1-04): los ve quien tiene pacientes.ver; registrar y editar exige pacientes.gestionar.
    // La ficha muestra también las órdenes del paciente (HC-F1-05).
    Route::middleware('permission:'.Permiso::VerPacientes->value)
        ->prefix('pacientes')
        ->name('pacientes.')
        ->group(function () {
            Route::livewire('/', ListadoPacientes::class)->name('index');

            Route::middleware('permission:'.Permiso::GestionarPacientes->value)->group(function () {
                Route::livewire('/registrar', FormularioPaciente::class)->name('registrar');

                // Importación por Excel (HC-F1-07): ImportacionPacientesPolicy.
                Route::livewire('/importar', ImportarPacientes::class)->name('importar');
                Route::get('/importar/plantilla', [DescargaImportacionController::class, 'plantilla'])->name('importar.plantilla');
                Route::get('/importaciones/{importacion}/rechazos', [DescargaImportacionController::class, 'rechazos'])
                    ->whereNumber('importacion')
                    ->name('importaciones.rechazos');
                Route::livewire('/{paciente}', FormularioPaciente::class)->whereNumber('paciente')->name('editar');
            });

            // Órdenes (HC-F1-05): se crean desde la ficha del paciente con ordenes.gestionar (OrdenPolicy).
            Route::livewire('/{paciente}/ordenes/crear', FormularioOrden::class)
                ->whereNumber('paciente')
                ->middleware('permission:'.Permiso::GestionarOrdenes->value)
                ->name('ordenes.crear');

            // Consentimiento de la orden (HC-F1-06): lo ve quien ve la orden; registrar la firma, pacientes.gestionar
            // (ConsentimientoPolicy). Si la orden no es de ese paciente, 404 (lo verifica el componente: scopeBindings
            // buscaría la relación "ordens" con el plural en inglés).
            Route::livewire('/{paciente}/ordenes/{orden}/consentimiento', ConsentimientoOrden::class)
                ->whereNumber(['paciente', 'orden'])
                ->name('ordenes.consentimiento');

            // Firma única del paciente (decisión del 16 de diciembre de 2026): mismos permisos que la de una orden.
            Route::livewire('/{paciente}/firma', ConsentimientoPaciente::class)
                ->whereNumber('paciente')
                ->name('firma');

            // Citas de la orden (HC-F2-01): poner una o cambiarla de hora exige agenda.gestionar (CitaPolicy).
            Route::middleware('permission:'.Permiso::GestionarAgenda->value)->group(function () {
                Route::livewire('/{paciente}/ordenes/{orden}/cita', AgendarCita::class)
                    ->whereNumber(['paciente', 'orden'])
                    ->name('ordenes.agendar');
                Route::livewire('/{paciente}/ordenes/{orden}/citas/{cita}', AgendarCita::class)
                    ->whereNumber(['paciente', 'orden', 'cita'])
                    ->name('ordenes.reprogramar');
            });
        });

    // Agenda, pendientes y buscador de órdenes (HC-F2-02), sin contenido clínico.
    Route::middleware('permission:'.Permiso::VerAgenda->value)
        ->prefix('agenda')
        ->name('agenda.')
        ->group(function () {
            Route::livewire('/', Agenda::class)->name('index');
            Route::livewire('/pendientes', Pendientes::class)->name('pendientes');
            Route::livewire('/ordenes', BuscadorOrdenes::class)->name('ordenes');
        });

    // Exámenes cerrados y su Excel (HC-F5-02), sin contenido clínico.
    Route::middleware('permission:'.Permiso::VerAgenda->value)
        ->prefix('reportes/examenes-cerrados')
        ->name('reportes.examenes-cerrados')
        ->group(function () {
            Route::livewire('/', ExamenesCerrados::class);
            Route::get('/excel', ExportarExamenesCerradosController::class)->name('.excel');
        });

    // Disponibilidad (HC-F2-01): cada profesional publica sus horas (DisponibilidadPolicy).
    Route::livewire('/agenda/disponibilidad', MiDisponibilidad::class)
        ->middleware('permission:'.Permiso::GestionarDisponibilidad->value)
        ->name('agenda.disponibilidad');
});

// Historia clínica (HC-F3-01): contenido reservado, solo con los permisos clínicos (ExamenPolicy). Se abre desde la
// agenda (Acción IniciarExamen).
Route::middleware('auth')->prefix('hc')->name('hc.')->group(function () {
    Route::livewire('/{examen}', VerHistoria::class)
        ->whereNumber('examen')
        ->middleware('permission:'.Permiso::VerHistoriaClinica->value)
        ->name('ver');
    Route::livewire('/{examen}/diligenciar', FormularioExamen::class)
        ->whereNumber('examen')
        ->middleware('permission:'.Permiso::DiligenciarHistoriaClinica->value)
        ->name('diligenciar');

    // Historia en PDF y certificado (HC-F5-01): DocumentoExamenPolicy.
    Route::get('/documentos/{documento}', DocumentoExamenController::class)
        ->whereNumber('documento')
        ->middleware('permission:'.Permiso::VerHistoriaClinica->value)
        ->name('documento');
});

// Administración: super admin.
Route::middleware(['auth', Area::Administracion->middleware()])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () use ($rutasEmpresas) {
        Route::view('/', 'admin.inicio')->name('inicio');
        $rutasEmpresas();

        Route::middleware('permission:'.Permiso::GestionarUsuarios->value)
            ->prefix('usuarios')
            ->name('usuarios.')
            ->group(function () {
                Route::livewire('/', ListadoUsuarios::class)->name('index');
                Route::livewire('/crear', FormularioUsuario::class)->name('crear');
                Route::livewire('/{usuario}/editar', FormularioUsuario::class)->name('editar');
            });

        Route::livewire('/profesionales', GestionProfesionales::class)
            ->middleware('permission:'.Permiso::GestionarProfesionales->value)
            ->name('profesionales.index');

        Route::livewire('/equipos', GestionEquipos::class)
            ->middleware('permission:'.Permiso::GestionarEquipos->value)
            ->name('equipos.index');

        Route::livewire('/equivalencias-cie', GestionEquivalenciasCie::class)
            ->middleware('permission:'.Permiso::GestionarCatalogos->value)
            ->name('equivalencias-cie.index');

        Route::livewire('/catalogos', GestionCatalogos::class)
            ->middleware('permission:'.Permiso::GestionarCatalogos->value)
            ->name('catalogos.index');

        Route::middleware('permission:'.Permiso::VerAuditoria->value)
            ->prefix('auditoria')
            ->name('auditoria.')
            ->group(function () {
                Route::livewire('/', Auditoria::class)->name('index');
                Route::get('/excel', ExportarAuditoriaController::class)->name('excel');
            });
    });

// Portal de empresa (HC-F5-02): solo certificados de los exámenes que contrató (DocumentoExamen::filtrarParaEmpresa).
Route::middleware(['auth', Area::Portal->middleware()])
    ->prefix('portal')
    ->name('portal.')
    ->group(function () {
        Route::livewire('/', Certificados::class)->name('inicio');
        Route::get('/certificados/{documento}', CertificadoPortalController::class)->whereNumber('documento')->name('certificado');
        Route::get('/certificados.zip', CertificadosZipController::class)->name('certificados-zip');
    });

// Archivos en disco privado: cada uno lo autoriza su Policy (plan §3.3).
Route::middleware(['auth'])->prefix('archivos')->name('archivos.')->group(function () {
    // Firma: la ven quien administra profesionales y la propia profesional (ProfesionalPolicy::verFirma).
    Route::get('/firmas/{profesional}', FirmaProfesionalController::class)
        ->middleware('permission:'.Permiso::GestionarProfesionales->value.'|'.Permiso::DiligenciarHistoriaClinica->value)
        ->name('firma');

    // Foto y certificado de discapacidad del paciente: quien ve pacientes (PacientePolicy::verArchivos).
    Route::middleware('permission:'.Permiso::VerPacientes->value)
        ->prefix('pacientes/{paciente}')
        ->name('paciente.')
        ->controller(ArchivoPacienteController::class)
        ->group(function () {
            Route::get('/foto', 'foto')->name('foto');
            Route::get('/certificado-discapacidad', 'certificado')->name('certificado');
        });

    // Firma del consentimiento de una orden o del paciente: quien puede verlos (ConsentimientoPolicy::verFirma).
    Route::middleware('permission:'.Permiso::VerPacientes->value)->controller(FirmaConsentimientoController::class)->group(function () {
        Route::get('/ordenes/{orden}/firma-consentimiento', 'orden')->whereNumber('orden')->name('consentimiento.firma');
        Route::get('/pacientes/{paciente}/firma-consentimiento', 'paciente')->whereNumber('paciente')->name('paciente.firma');
    });
});

// Ajustes de la cuenta: cualquier usuario autenticado.
Route::middleware(['auth'])->group(function () {
    Route::redirect('settings', 'settings/profile');

    Volt::route('settings/profile', 'settings.profile')->name('settings.profile');
    Volt::route('settings/password', 'settings.password')->name('settings.password');
    Volt::route('settings/appearance', 'settings.appearance')->name('settings.appearance');
});

require __DIR__.'/auth.php';
