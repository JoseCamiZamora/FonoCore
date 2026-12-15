<?php

namespace App\Support\Documentos;

/** Datos de la IPS para el encabezado de los PDF (config/ips.php). */
final readonly class DatosIps
{
    private const OBLIGATORIOS = [
        'razon_social' => 'razón social',
        'nit' => 'NIT',
        'codigo_habilitacion' => 'código de habilitación',
        'direccion' => 'dirección',
        'telefono' => 'teléfono',
    ];

    /** @param  list<string>  $faltan */
    private function __construct(
        public string $razonSocial,
        public string $nit,
        public string $codigoHabilitacion,
        public string $contacto,
        public ?string $logo,
        public array $faltan,
    ) {}

    public static function leer(): self
    {
        $dato = fn (string $clave) => trim((string) config("ips.{$clave}"));
        $obligatorio = fn (string $clave) => $dato($clave) !== '' ? $dato($clave) : '['.self::OBLIGATORIOS[$clave].']';

        return new self(
            razonSocial: $obligatorio('razon_social'),
            nit: $obligatorio('nit'),
            codigoHabilitacion: $obligatorio('codigo_habilitacion'),
            contacto: implode(' · ', array_filter([$obligatorio('direccion'), $obligatorio('telefono'), $dato('correo')])),
            logo: self::logo($dato('logo')),
            faltan: array_values(array_filter(self::OBLIGATORIOS, fn (string $clave) => $dato($clave) === '', ARRAY_FILTER_USE_KEY)),
        );
    }

    private static function logo(string $ruta): ?string
    {
        return $ruta !== '' && is_file($ruta) ? ImagenPdf::incrustar((string) file_get_contents($ruta)) : null;
    }
}
