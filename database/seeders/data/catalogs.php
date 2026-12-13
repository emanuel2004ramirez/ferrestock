<?php

/**
 * Catálogos base de FerreStock. El código es la identidad permanente de cada registro.
 *
 * @return array{
 *     units: list<array{string, string, bool}>,
 *     categories: array<string, string>,
 *     brands: array<string, string>,
 *     locations: list<array{code: string, name: string, kind: string, address: string}>
 * }
 */
return [
    // [código y símbolo, nombre, admite fracciones]
    'units' => [
        ['UND', 'Unidad', false],
        ['PAR', 'Par', false],
        ['DOC', 'Docena', false],
        ['CAJ', 'Caja', false],
        ['PAQ', 'Paquete', false],
        ['BOL', 'Bolsa', false],
        ['SAC', 'Saco', false],
        ['ROL', 'Rollo', false],
        ['M', 'Metro', true],
        ['CM', 'Centímetro', true],
        ['PIE', 'Pie', true],
        ['M2', 'Metro cuadrado', true],
        ['M3', 'Metro cúbico', true],
        ['LB', 'Libra', true],
        ['KG', 'Kilogramo', true],
        ['G', 'Gramo', true],
        ['L', 'Litro', true],
        ['ML', 'Mililitro', true],
        ['GAL', 'Galón', true],
    ],

    'categories' => [
        'CON' => 'Materiales de construcción',
        'HMA' => 'Herramientas manuales',
        'HEL' => 'Herramientas eléctricas',
        'ELE' => 'Electricidad e iluminación',
        'FON' => 'Fontanería',
        'PIN' => 'Pinturas y acabados',
        'TOR' => 'Tornillería y fijaciones',
        'JAR' => 'Jardinería',
        'SEG' => 'Seguridad industrial',
        'ACC' => 'Accesorios y consumibles',
        'ADH' => 'Adhesivos y selladores',
        'TEC' => 'Techos y cubiertas',
        'SOL' => 'Soldadura',
        'CER' => 'Cerrajería',
        'CAR' => 'Carpintería',
    ],

    'brands' => [
        'BOSCH' => 'Bosch',
        'MAKITA' => 'Makita',
        'DEWALT' => 'DeWalt',
        'STANLEY' => 'Stanley',
        'TRUPER' => 'Truper',
        'PRETUL' => 'Pretul',
        'INGCO' => 'Ingco',
        'TOTAL' => 'Total',
        'BD' => 'Black+Decker',
        'SIKA' => 'Sika',
        'LANCO' => 'Lanco',
        'SHERWIN' => 'Sherwin-Williams',
        '3M' => '3M',
        'PHILIPS' => 'Philips',
        'SCHNEIDER' => 'Schneider Electric',
        'ARGOS' => 'Cementos Argos',
        'DURMAN' => 'Durman',
        'PAVCO' => 'Pavco Wavin',
        'GEN' => 'Genérico',
    ],

    'locations' => [
        ['code' => 'TDA-001', 'name' => 'Tienda Principal', 'kind' => 'store', 'address' => 'Barrio El Centro, Choluteca'],
        ['code' => 'BOD-001', 'name' => 'Bodega Central', 'kind' => 'warehouse', 'address' => 'Salida a San Marcos de Colón, Choluteca'],
        ['code' => 'BOD-002', 'name' => 'Bodega de Materiales de Construcción', 'kind' => 'warehouse', 'address' => 'Carretera Panamericana, Choluteca'],
    ],
];
