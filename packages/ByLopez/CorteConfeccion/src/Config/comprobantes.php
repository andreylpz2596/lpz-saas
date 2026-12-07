<?php

/*
| Lectura asistida de comprobantes (docs/LECTURA_COMPROBANTES_PAGOS.md).
| `lector`: tesseract (local, por defecto: el archivo no sale del servidor) | anthropic (servicio externo, exige activarlo y
| una credencial) | ninguno. Si el lector elegido no esta disponible, el registro manual sigue funcionando.
*/
return [
    'lector' => env('CC_COMPROBANTES_LECTOR', 'tesseract'),

    // Tesseract local.
    'tesseract' => env('CC_TESSERACT_BIN'),
    'tessdata' => env('CC_TESSDATA', storage_path('app/tessdata')),
    // Carpeta de poppler (pdftotext y pdftoppm) para leer PDF; si esta en el PATH no hace falta.
    'poppler' => env('CC_POPPLER_DIR'),
    'max_paginas' => (int) env('CC_COMPROBANTES_MAX_PAGINAS', 10),
    // Tiempo maximo por archivo (segundos) y por proceso externo.
    // v3: 45 s, por debajo del corte de PHP-FPM (90 s en pruebas); las pasadas extra se saltan si se agota.
    'tiempo_max' => (int) env('CC_COMPROBANTES_TIEMPO_MAX', 45),
    // v3: lecturas OCR simultaneas por servidor y espera maxima por un turno (segundos).
    'concurrencia' => (int) env('CC_COMPROBANTES_CONCURRENCIA', 1),
    'espera_ocupado' => (int) env('CC_COMPROBANTES_ESPERA_OCUPADO', 15),
    // Hilos por proceso de Tesseract (OMP_THREAD_LIMIT). 1 = mas rapido en un VPS de pocos nucleos (medido 2026-12-06).
    'hilos' => (int) env('CC_COMPROBANTES_HILOS', 1),
    // v3: girar la imagen 90 grados cuando falte la plataforma (busca el nombre legal de la entidad emisora).
    'girar' => (bool) env('CC_COMPROBANTES_GIRAR', true),

    // Servicio externo (opcional).
    'activo' => (bool) env('CC_COMPROBANTES_ACTIVO', false),
    'api_key' => env('ANTHROPIC_API_KEY'),
    'modelo' => env('CC_COMPROBANTES_MODELO', 'claude-sonnet-5-5'),
    'url' => env('CC_COMPROBANTES_URL', 'https://api.anthropic.com'),

    'timeout' => (int) env('CC_COMPROBANTES_TIMEOUT', 60),
    'max_mb' => (int) env('CC_COMPROBANTES_MAX_MB', 10),
    'max_archivos' => (int) env('CC_COMPROBANTES_MAX_ARCHIVOS', 20),
];
