<?php

namespace App\Domain\Audiometria;

use InvalidArgumentException;

/** Un umbral está fuera de rango, no va en el paso configurado o es de una frecuencia que no se mide. */
final class UmbralesInvalidos extends InvalidArgumentException {}
