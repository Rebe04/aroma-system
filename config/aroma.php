<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Huso horario del negocio
    |--------------------------------------------------------------------------
    |
    | Las marcas de tiempo se guardan en UTC (config/app.php). Este valor solo
    | decide donde empieza y termina un "dia" para el usuario: Colombia es
    | UTC-5, asi que una venta de las 8 p.m. queda guardada con la fecha del
    | dia siguiente. Filtrar por fecha sin esta conversion mostraria el dia
    | equivocado durante 5 de cada 24 horas.
    |
    */

    'timezone' => env('APP_BUSINESS_TIMEZONE', 'America/Bogota'),
];
