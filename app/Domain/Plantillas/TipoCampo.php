<?php

namespace App\Domain\Plantillas;

/**
 * Tipos de campo que sabe pintar el formulario genérico (plan §3.4). "filas" es el primer widget (filas
 * dinámicas); los de umbrales, diagnóstico y catálogo se agregan en HC-F3-03 y el VHI-10 en F4.
 */
enum TipoCampo: string
{
    case Opcion = 'opcion';
    case Casillas = 'casillas';
    case Texto = 'texto';
    case TextoLargo = 'texto_largo';
    case Numero = 'numero';
    case Fecha = 'fecha';
    case Filas = 'filas';

    public function tieneOpciones(): bool
    {
        return $this === self::Opcion || $this === self::Casillas;
    }
}
