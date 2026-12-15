<?php

namespace App\Livewire\Portal;

use App\Models\Catalogos\TipoExamen;
use App\Models\DocumentoExamen;
use App\Models\User;
use App\Support\Documentos\FiltroCertificados;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * «Descargar varios» del portal de empresa (HC-F5-04; maqueta aprobada el 15 de diciembre de 2026): los certificados de
 * un periodo en un ZIP. Dice cuántos hay, nunca de quién son, y pide la contraseña otra vez antes de entregarlos.
 */
class DescargarVarios extends Component
{
    /** Clave de la sesión con el permiso de un solo uso que lee CertificadosZipController. */
    public const PERMISO = 'portal.descargar-varios';

    private const INTENTOS_POR_MINUTO = 5;

    public string $desde = '';

    public string $hasta = '';

    public string $examen = '';

    public bool $nuevos = true;

    public string $contrasena = '';

    #[Locked]
    public bool $confirmando = false;

    /** Cuántos se pidieron en la última descarga; null si no se ha hecho o si cambiaron los filtros. */
    #[Locked]
    public ?int $entregados = null;

    public function mount(): void
    {
        $this->authorize('descargarVarios', DocumentoExamen::class);
        $this->desde = today()->startOfMonth()->format('Y-m-d');
        $this->hasta = today()->format('Y-m-d');
    }

    public function updated(string $campo): void
    {
        if ($campo !== 'contrasena') {
            $this->volver();
            $this->filtro();
        }
    }

    /** Pide la contraseña. */
    public function pedir(): void
    {
        $this->filtro();
        $this->confirmando = $this->sePuedeDescargar();
    }

    public function volver(): void
    {
        $this->reset('confirmando', 'contrasena', 'entregados');
        $this->resetErrorBag();
        unset($this->conteo);
    }

    public function descargar(): void
    {
        $this->authorize('descargarVarios', DocumentoExamen::class);
        $filtro = $this->filtro();

        if (! $this->confirmando || ! $this->sePuedeDescargar()) {
            $this->volver();

            return;
        }

        $this->comprobarContrasena();

        session()->put(self::PERMISO, [
            'usuario_id' => $this->usuario()->id,
            'filtro' => $filtro->datos(),
            'vence' => now()->addMinutes(2)->timestamp,
        ]);

        $total = $this->conteo['total'] ?? 0;
        $this->volver();
        $this->entregados = $total;
        $this->js('window.location.assign('.json_encode(route('portal.certificados-zip')).')');
    }

    /** @return array{total: int, corregidos: int}|null null si las fechas no sirven */
    #[Computed]
    public function conteo(): ?array
    {
        try {
            $consulta = $this->filtro()->consulta((int) $this->usuario()->empresa_id);
        } catch (ValidationException) {
            return null;
        }

        return ['total' => $consulta->count(), 'corregidos' => (clone $consulta)->where('documentos_examen.version', '>', 1)->count()];
    }

    public function maximo(): int
    {
        return (int) config('portal.certificados_por_descarga');
    }

    private function sePuedeDescargar(): bool
    {
        $total = $this->conteo['total'] ?? 0;

        return $total > 0 && $total <= $this->maximo();
    }

    private function filtro(): FiltroCertificados
    {
        return FiltroCertificados::validar($this->only('desde', 'hasta', 'examen', 'nuevos'));
    }

    /** @throws ValidationException */
    private function comprobarContrasena(): void
    {
        $clave = 'portal-contrasena:'.$this->usuario()->id;

        if (RateLimiter::tooManyAttempts($clave, self::INTENTOS_POR_MINUTO)) {
            throw ValidationException::withMessages(['contrasena' => 'Hizo muchos intentos. Espere '.RateLimiter::availableIn($clave).' segundos.']);
        }

        if (! Hash::check($this->contrasena, $this->usuario()->password)) {
            RateLimiter::hit($clave);
            $this->contrasena = '';

            throw ValidationException::withMessages(['contrasena' => 'La contraseña no es correcta.']);
        }

        RateLimiter::clear($clave);
    }

    private function usuario(): User
    {
        $usuario = auth()->user();
        abort_unless($usuario instanceof User, 403);

        return $usuario;
    }

    public function render(): View
    {
        return view('livewire.portal.descargar-varios', [
            'tiposExamen' => TipoExamen::orderBy('orden')->orderBy('nombre')->get(),
        ]);
    }
}
