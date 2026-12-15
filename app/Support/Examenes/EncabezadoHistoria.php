<?php

namespace App\Support\Examenes;

use App\Models\Examen;

/**
 * Datos del paciente y de la orden que la historia hereda (CLAUDE.md, regla 3). Mientras se diligencia se leen
 * en vivo; al cerrar, CerrarExamen los guarda como estaban, porque el paciente puede cambiar de EPS, de empresa o
 * de dirección, y una historia cerrada no cambia.
 */
final class EncabezadoHistoria
{
    /**
     * @return list<array{titulo: string, datos: list<array{etiqueta: string, valor: string}>}>
     */
    public static function de(Examen $examen): array
    {
        if ($examen->encabezado !== null) {
            return $examen->encabezado;
        }

        $orden = $examen->orden;
        $paciente = $orden->paciente;
        $edad = $paciente->edad();

        return [
            self::grupo('Trabajador', [
                'Nombre' => $paciente->nombre_completo,
                'Documento' => $paciente->tipoDocumento->codigo.' '.$paciente->numero_documento,
                'Fecha de nacimiento' => $paciente->fecha_nacimiento?->format('d/m/Y'),
                'Edad' => $edad === null ? null : "{$edad} años",
                'Sexo' => $paciente->sexo?->nombre,
                'Identidad de género' => $paciente->identidadGenero?->nombre,
                'Grupo étnico' => $paciente->grupoEtnico?->nombre,
                'Nacionalidad' => $paciente->nacionalidad?->nombre,
                'Estado civil' => $paciente->estadoCivil?->nombre,
                'Composición familiar' => $paciente->composicion_familiar,
                'Nivel educativo' => $paciente->nivelEducativo?->nombre,
                'Ocupación' => $paciente->ocupacion?->nombre,
                'Discapacidad' => $paciente->tiene_discapacidad ? 'Sí' : 'No',
                'Ciudad' => $paciente->municipio?->nombre,
                'Dirección' => $paciente->direccion,
                'Zona' => $paciente->zona?->etiqueta(),
                'Teléfono' => $paciente->telefono,
                'Correo' => $paciente->correo,
                'EPS' => $paciente->eps?->nombre,
                'ARL' => $paciente->arl?->nombre,
                'AFP' => $paciente->afp?->nombre,
            ]),
            self::grupo('Orden', [
                'No. orden' => $orden->numero,
                'Fecha de la orden' => $orden->fecha->format('d/m/Y'),
                'Tipo de evaluación' => $orden->tipoEvaluacion->nombre,
                'Énfasis' => $examen->enfasis->nombre,
                'Modalidad' => $orden->modalidad->etiqueta(),
                'Empresa convenio' => $orden->empresaConvenio->razon_social ?? 'Independiente',
                'NIT del convenio' => $orden->empresaConvenio?->nit,
                'Empresa usuaria' => $orden->empresa_usuaria_id === $orden->empresa_convenio_id ? null : $orden->empresaUsuaria?->razon_social,
                'Cargo' => $orden->cargo,
                'Descripción del cargo' => $orden->descripcion_cargo,
                'Área' => $orden->area,
                'Turno' => $orden->turno->nombre,
                'Rango salarial' => $orden->rangoSalarial->nombre,
                'Fuente de la exposición' => $orden->fuenteExposicion->nombre,
                'Acompañante' => $orden->acompanante_nombre,
                'Responsable' => $orden->responsable_nombre,
            ]),
            ...self::equipo($examen),
        ];
    }

    /**
     * Un dato del encabezado ya armado, por su grupo y su etiqueta.
     *
     * @param  list<array{titulo: string, datos: list<array{etiqueta: string, valor: string}>}>  $encabezado
     */
    public static function dato(array $encabezado, string $grupo, string $etiqueta): ?string
    {
        $datos = collect($encabezado)->firstWhere('titulo', $grupo)['datos'] ?? [];

        return collect($datos)->firstWhere('etiqueta', $etiqueta)['valor'] ?? null;
    }

    /**
     * El día del examen es el día en que se abrió la historia.
     *
     * @return list<array{titulo: string, datos: list<array{etiqueta: string, valor: string}>}>
     */
    private static function equipo(Examen $examen): array
    {
        $equipo = $examen->equipo;

        if ($equipo === null) {
            return [];
        }

        $dia = ($examen->iniciado_en ?? now()->toImmutable())->timezone(config('app.timezone'))->startOfDay();

        return [self::grupo('Equipo', [
            'Audiómetro' => $equipo->descripcion(),
            'Calibración' => "{$equipo->calibrado_en->format('d/m/Y')}, vence el {$equipo->vence_en->format('d/m/Y')}",
            'Aviso' => $equipo->calibracionVencida($dia) ? 'La calibración estaba vencida el día del examen.' : null,
        ])];
    }

    /**
     * @param  array<string, string|null>  $datos  Los vacíos no se muestran.
     * @return array{titulo: string, datos: list<array{etiqueta: string, valor: string}>}
     */
    private static function grupo(string $titulo, array $datos): array
    {
        $llenos = [];

        foreach ($datos as $etiqueta => $valor) {
            if ($valor !== null && $valor !== '') {
                $llenos[] = ['etiqueta' => $etiqueta, 'valor' => $valor];
            }
        }

        return ['titulo' => $titulo, 'datos' => $llenos];
    }
}
