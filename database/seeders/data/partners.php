<?php

/**
 * Proveedores y clientes ficticios. Los correos usan el dominio reservado example.test
 * y no se registran identificaciones fiscales para no coincidir con empresas o personas reales.
 *
 * @return array{providers: array<string, string>, customers: list<array{string, string, string}>}
 */
return [
    // código => nombre comercial
    'providers' => [
        'PRV-001' => 'Materiales La Cantera',
        'PRV-002' => 'Aceros y Bloques del Sur',
        'PRV-003' => 'Techos y Perfiles del Pacífico',
        'PRV-004' => 'Herramientas Profesionales Catrachas',
        'PRV-005' => 'Importadora El Buen Maestro',
        'PRV-006' => 'Suministros Eléctricos La Fase',
        'PRV-007' => 'Iluminación y Energía Guancasco',
        'PRV-008' => 'Fontanería y Riego del Valle',
        'PRV-009' => 'Tuberías y Conexiones Cerro Azul',
        'PRV-010' => 'Pinturas La Guacamaya',
        'PRV-011' => 'Protección Industrial El Escudo',
        'PRV-012' => 'Tornillos y Fijaciones del Golfo',
        'PRV-013' => 'Agroferretera Los Llanos',
        'PRV-014' => 'Adhesivos y Selladores El Puente',
        'PRV-015' => 'Soldadura y Cerrajería El Yunque',
    ],

    // [código, nombre, tipo]. El cliente de mostrador se crea en la inicialización operativa.
    'customers' => [
        ['CLI-002', 'Ana Gabriela Flores', 'person'],
        ['CLI-003', 'Marlon Josué Aguilar', 'person'],
        ['CLI-004', 'Karen Patricia Zelaya', 'person'],
        ['CLI-005', 'Óscar Armando Cruz', 'person'],
        ['CLI-006', 'Sandra Lizeth Ordóñez', 'person'],
        ['CLI-007', 'Héctor Manuel Pineda', 'person'],
        ['CLI-008', 'Dilcia Yamileth Osorio', 'person'],
        ['CLI-009', 'Wilmer Alexis Betancourth', 'person'],
        ['CLI-010', 'Norma Elizabeth Carranza', 'person'],
        ['CLI-011', 'Maestro de obra Ramón Espinal', 'person'],
        ['CLI-012', 'Maestro de obra Selvin Martínez', 'person'],
        ['CLI-013', 'Maestro de obra Elmer Baquedano', 'person'],
        ['CLI-014', 'Maestro de obra Tomás Izaguirre', 'person'],
        ['CLI-015', 'Maestro de obra Gerson Maradiaga', 'person'],
        ['CLI-016', 'Contratista Ing. Lourdes Sevilla', 'person'],
        ['CLI-017', 'Contratista Ing. Allan Rodas', 'person'],
        ['CLI-018', 'Contratista Cristhian Alvarado', 'person'],
        ['CLI-019', 'Contratista Melvin Ponce', 'person'],
        ['CLI-020', 'Constructora Horizonte del Sur', 'business'],
        ['CLI-021', 'Edificaciones Punta Ratón', 'business'],
        ['CLI-022', 'Constructora Loma Verde', 'business'],
        ['CLI-023', 'Obras Civiles El Cimiento', 'business'],
        ['CLI-024', 'Taller Industrial La Fragua', 'business'],
        ['CLI-025', 'Carpintería El Cedro Real', 'business'],
        ['CLI-026', 'Electro Taller La Chispa', 'business'],
        ['CLI-027', 'Pulpería y Variedades La Bendición', 'business'],
        ['CLI-028', 'Restaurante El Mirador del Golfo', 'business'],
        ['CLI-029', 'Cooperativa Agrícola Nueva Siembra', 'business'],
        ['CLI-030', 'Condominios Vista Hermosa', 'business'],
    ],
];
