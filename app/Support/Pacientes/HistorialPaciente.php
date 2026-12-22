<?php

namespace App\Support\Pacientes;

use App\Enums\EstadoCita;
use App\Enums\EstadoExamen;
use App\Enums\TipoDocumentoExamen;
use App\Models\Cita;
use App\Models\Consentimiento;
use App\Models\DocumentoExamen;
use App\Models\Examen;
use App\Models\NotaAclaratoria;
use App\Models\Orden;
use App\Models\Paciente;
use App\Models\User;
use App\Support\Documentos\ContenidoCertificado;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/**
 * Lo que ha pasado con un paciente, lo más reciente primero (perfil del paciente, decisión del 21 dic 2026): su
 * registro, sus firmas, sus órdenes, sus citas, las historias cerradas y las notas aclaratorias.
 *
 * Reserva de la HC (CLAUDE.md, regla 4): el resultado, el enlace a la historia, sus PDF y las notas aclaratorias solo
 * salen para quien puede ver el contenido clínico (ExamenPolicy::verClinico). Los demás ven que la historia se cerró.
 */
final class HistorialPaciente
{
    /** @var EloquentCollection<int, Orden>|null */
    private ?EloquentCollection $ordenes = null;

    public function __construct(private readonly Paciente $paciente, private readonly User $usuario) {}

    /** @return EloquentCollection<int, Orden> Las órdenes del paciente con todo lo que muestra el perfil. */
    public function ordenes(): EloquentCollection
    {
        return $this->ordenes ??= $this->paciente->ordenes()
            ->with([
                'tipoEvaluacion', 'empresaConvenio', 'consentimientos',
                'citas.profesional.usuario', 'citas.examenes.tipoExamen',
                'examenes.tipoExamen', 'examenes.plantilla', 'examenes.profesional.usuario', 'examenes.cita',
                'examenes.notas.usuario', 'examenes.documentos',
            ])
            ->orderByDesc('id')
            ->get();
    }

    /** @return Collection<int, Examen> */
    public function examenes(): Collection
    {
        return $this->ordenes()->flatMap(fn (Orden $orden) => $orden->examenes->each(fn (Examen $examen) => $examen->setRelation('orden', $orden)))->values();
    }

    /** @return Collection<int, EventoHistorial> */
    public function eventos(): Collection
    {
        $eventos = collect([new EventoHistorial($this->paciente->created_at?->toImmutable() ?? now()->toImmutable(), 'Registro del paciente')]);

        foreach ($this->firmasDelPaciente() as $firma) {
            $eventos->push($firma);
        }

        foreach ($this->ordenes() as $orden) {
            $eventos->push($this->ordenCreada($orden));

            foreach ($orden->consentimientos->whereNull('origen_id')->groupBy(fn (Consentimiento $c) => $c->firmado_en->toIso8601String()) as $firmas) {
                $primera = $firmas->first();
                $eventos->push(new EventoHistorial(
                    $primera->firmado_en,
                    "Firma del {$primera->firmante->etiqueta()} en la orden {$orden->numero}",
                    $primera->firmante_nombre,
                ));
            }

            foreach ($orden->citas as $cita) {
                if ($evento = $this->cita($cita)) {
                    $eventos->push($evento);
                }
            }

            foreach ($orden->examenes as $examen) {
                if ($examen->estado === EstadoExamen::Cerrado && $examen->cerrado_en !== null) {
                    $eventos->push($this->historiaCerrada($examen, $orden));
                }

                if ($this->veClinico($examen)) {
                    foreach ($examen->notas as $nota) {
                        $eventos->push($this->nota($nota, $examen));
                    }
                }
            }
        }

        // A la misma hora, lo que pasó después (se agregó después) va primero: la orden antes que el registro.
        return $eventos->values()
            ->sortBy(fn (EventoHistorial $evento, int $posicion) => [-$evento->fecha->getTimestamp(), -$posicion])
            ->values();
    }

    /** @return Collection<int, Examen> Exámenes que esperan cita: Asignado sin cita, Aplazado o No se presentó. */
    public function porAgendar(): Collection
    {
        return $this->examenes()->filter(fn (Examen $examen) => $examen->sePuedeAgendar())->values();
    }

    /** @return Collection<int, Cita> Citas que todavía no pasan y con algún examen por hacer, la más cercana primero. */
    public function proximasCitas(): Collection
    {
        return $this->ordenes()->flatMap->citas
            ->filter(fn (Cita $cita) => $cita->estado === EstadoCita::Programada
                && $cita->fin->isFuture()
                && $cita->examenes->contains('estado', EstadoExamen::Asignado))
            ->sortBy(fn (Cita $cita) => $cita->inicio->getTimestamp())
            ->values();
    }

    /** @return array<string, int> Cifras del resumen; las notas aclaratorias solo para quien ve lo clínico. */
    public function resumen(): array
    {
        $examenes = $this->examenes();
        $resumen = [
            'órdenes' => $this->ordenes()->count(),
            'historias cerradas' => $examenes->where('estado', EstadoExamen::Cerrado)->count(),
            'citas incumplidas' => $this->ordenes()->flatMap->citas->where('estado', EstadoCita::Incumplida)->count(),
        ];

        if ($this->usuario->can('verClinico', new Examen)) {
            $resumen['notas aclaratorias'] = $examenes->sum(fn (Examen $examen) => $examen->notas->count());
        }

        return $resumen;
    }

    /** Resultado que vale hoy (el del certificado), solo para quien ve lo clínico. */
    public function resultado(Examen $examen): ?string
    {
        if ($examen->estado !== EstadoExamen::Cerrado || ! $this->veClinico($examen) || ! ContenidoCertificado::disponible($examen)) {
            return null;
        }

        return ContenidoCertificado::vigente($examen)['resultado']->etiqueta();
    }

    /** La versión vigente de un PDF del examen, solo para quien ve lo clínico. */
    public function documento(Examen $examen, TipoDocumentoExamen $tipo): ?DocumentoExamen
    {
        if (! $this->veClinico($examen)) {
            return null;
        }

        return $examen->documentos->where('tipo', $tipo)->sortByDesc('version')->first();
    }

    public function veClinico(Examen $examen): bool
    {
        return $this->usuario->can('verClinico', $examen);
    }

    /** @return Collection<int, EventoHistorial> La firma única del paciente: una por cada vez que firmó. */
    private function firmasDelPaciente(): Collection
    {
        return $this->paciente->consentimientos()->with('textoLegal')->orderBy('firmado_en')->get()
            ->groupBy(fn (Consentimiento $c) => $c->firmado_en->toIso8601String())
            ->map(fn ($firmas) => new EventoHistorial(
                $firmas->first()->firmado_en,
                'Firma del consentimiento',
                $firmas->map(fn (Consentimiento $c) => "{$c->tipo->etiqueta()} v{$c->textoLegal->version}")->join(' · '),
                [['texto' => 'Ver firma', 'url' => route('pacientes.firma', $this->paciente), 'nueva_pestana' => false]],
            ))
            ->values();
    }

    private function ordenCreada(Orden $orden): EventoHistorial
    {
        return new EventoHistorial(
            $orden->created_at?->toImmutable() ?? $orden->fecha,
            "Orden {$orden->numero} creada",
            collect([
                $orden->tipoEvaluacion->nombre,
                $orden->examenes->map(fn (Examen $e) => $e->tipoExamen->nombre)->join(', ', ' y '),
                $orden->empresaConvenio->razon_social ?? 'Independiente',
                $orden->cargo,
            ])->filter()->join(' · '),
        );
    }

    private function cita(Cita $cita): ?EventoHistorial
    {
        $examenes = $cita->examenes->map(fn (Examen $e) => $e->tipoExamen->nombre)->join(', ', ' y ');
        $con = "{$examenes} con {$cita->profesional->usuario->name}";

        return match (true) {
            $cita->estado === EstadoCita::Incumplida => new EventoHistorial($cita->inicio, 'No se presentó a la cita', $con),
            $cita->estado === EstadoCita::Cancelada => new EventoHistorial($cita->inicio, 'Cita cancelada', $con),
            ! $cita->inicio->isFuture() => new EventoHistorial($cita->inicio, 'Cita', $con),
            default => null,
        };
    }

    private function historiaCerrada(Examen $examen, Orden $orden): EventoHistorial
    {
        $detalle = collect(["Orden {$orden->numero}", $examen->profesional?->usuario->name]);
        $enlaces = [];

        if ($this->veClinico($examen)) {
            $detalle->push(($resultado = $this->resultado($examen)) ? "Resultado: {$resultado}" : null);
            $enlaces[] = ['texto' => 'Ver historia', 'url' => route('hc.ver', $examen), 'nueva_pestana' => false];

            foreach (TipoDocumentoExamen::cases() as $tipo) {
                if ($documento = $this->documento($examen, $tipo)) {
                    $enlaces[] = ['texto' => $tipo === TipoDocumentoExamen::Historia ? 'PDF de la historia' : 'Certificado', 'url' => route('hc.documento', $documento), 'nueva_pestana' => true];
                }
            }
        }

        return new EventoHistorial(
            $examen->cerrado_en ?? now()->toImmutable(),
            "Historia cerrada · {$examen->tipoExamen->nombre}",
            $detalle->filter()->join(' · '),
            $enlaces,
        );
    }

    private function nota(NotaAclaratoria $nota, Examen $examen): EventoHistorial
    {
        return new EventoHistorial(
            $nota->created_at,
            "Nota aclaratoria en {$examen->tipoExamen->nombre}",
            "{$nota->usuario->name} · Motivo: {$nota->motivo}",
            [['texto' => 'Ver historia', 'url' => route('hc.ver', $examen), 'nueva_pestana' => false]],
        );
    }
}
