<?php

namespace App\Livewire\Admin;

use App\Models\User;
use App\Support\Auditoria\FilasAuditoria;
use App\Support\Auditoria\FiltroAuditoria;
use App\Support\Auditoria\PresentacionAuditoria;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;
use OwenIt\Auditing\Models\Audit;

/**
 * Auditoría para el Super admin (HC-F5-06; maqueta aprobada el 17 de diciembre de 2026): quién hizo qué y cuándo, con
 * las descargas de certificados en la misma lista. No muestra contenido clínico ni datos personales del paciente.
 */
#[Title('Auditoría')]
class Auditoria extends Component
{
    use WithPagination;

    public string $desde = '';

    public string $hasta = '';

    public string $usuario = '';

    public string $accion = '';

    public string $grupo = '';

    public string $orden = '';

    /** @var array<string, string> Los filtros de la última búsqueda: los que se ven y los que se exportan. */
    #[Locked]
    public array $aplicados = [];

    /** La fila abierta en el panel de detalle ("cambio-12" o "descarga-3"). */
    public string $abierta = '';

    public function mount(): void
    {
        $this->authorize('viewAny', Audit::class);
        $this->limpiar();
    }

    public function buscar(): void
    {
        $this->authorize('viewAny', Audit::class);
        $this->validate(FiltroAuditoria::reglas(), [
            'hasta.after_or_equal' => 'La fecha final debe ser igual o posterior a la inicial.',
            'orden.regex' => 'Escriba solo el número de la orden.',
        ]);
        $this->aplicados = array_filter($this->only('desde', 'hasta', 'usuario', 'accion', 'grupo', 'orden'), fn (string $v) => $v !== '');
        $this->abierta = '';
        $this->resetPage();
    }

    /** La última semana. */
    public function limpiar(): void
    {
        $this->reset('usuario', 'accion', 'grupo', 'orden');
        $this->desde = today()->subDays(7)->format('Y-m-d');
        $this->hasta = today()->format('Y-m-d');
        $this->buscar();
    }

    public function abrir(string $clave): void
    {
        $this->abierta = $clave;
    }

    /** @return LengthAwarePaginator<int, object> */
    private function pagina(): LengthAwarePaginator
    {
        return FiltroAuditoria::desde($this->aplicados)->consulta()->paginate((int) config('clinico.ordenes_por_pagina'));
    }

    public function render(): View
    {
        $pagina = $this->pagina();
        $filas = FilasAuditoria::de($pagina->items());

        return view('livewire.admin.auditoria', [
            'pagina' => $pagina,
            'filas' => $filas,
            'detalle' => collect($filas)->firstWhere('clave', $this->abierta) ?? $filas[0] ?? null,
            'usuarios' => User::orderBy('name')->get(['id', 'name']),
            'acciones' => FiltroAuditoria::ACCIONES,
            'grupos' => PresentacionAuditoria::GRUPOS,
        ]);
    }
}
