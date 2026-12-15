<?php

namespace App\Domain\Audiometria;

use InvalidArgumentException;

/** Los parámetros clínicos de config/clinico.php están mal escritos. */
final class ParametrosInvalidos extends InvalidArgumentException {}
