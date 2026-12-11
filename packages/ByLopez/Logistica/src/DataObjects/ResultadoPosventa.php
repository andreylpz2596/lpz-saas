<?php

namespace ByLopez\Logistica\DataObjects;

use ByLopez\Logistica\Models\Posventa;

final class ResultadoPosventa
{
    public function __construct(public readonly Posventa $posventa, public readonly bool $yaExistia) {}
}
