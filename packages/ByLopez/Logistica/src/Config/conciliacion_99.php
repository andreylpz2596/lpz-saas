<?php

/*
 * Conciliación 99 Envíos (Cargues doc 21). `sucursal`: código de la sucursal de ByLopez en 99 Envíos, usado cuando el archivo no la trae
 * (el extracto y los retiros no tienen columna de sucursal; el nombre del extracto suele traerla). `disco`: disco PRIVADO de los
 * comprobantes bancarios de los retiros (nunca `public`).
 */
return [
    'sucursal' => env('LOGISTICA_99_SUCURSAL'),
    'disco' => env('LOGISTICA_99_DISCO', 'local'),
];
