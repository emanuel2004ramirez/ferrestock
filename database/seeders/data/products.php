<?php

/**
 * 100 productos ilustrativos. Los precios en lempiras son datos iniciales de referencia,
 * no precios comerciales verificados.
 *
 * Cada fila:
 *  0 SKU permanente (su número forma parte del código de barras interno)
 *  1 marca
 *  2 unidad base
 *  3 nombre
 *  4 descripción técnica
 *  5 costo por unidad base
 *  6 precio de venta por unidad base
 *  7 presentaciones: "nombre" de la unidad base seguido de [nombre, factor] adicionales
 *  8 existencias [TDA-001, BOD-001, BOD-002]; null = no se maneja ahí, 0 = agotado
 *  9 stock mínimo en el mismo orden
 * 10 proveedores (números de PRV-0NN); el primero es el principal
 *
 * @return list<array{string, string, string, string, string, string, string, list<mixed>, array{?string, ?string, ?string}, array{?string, ?string, ?string}, list<int>}>
 */
return [
    // Materiales de construcción (7)
    ['CON-001', 'ARGOS', 'SAC', 'Cemento gris de uso general 42.5 kg', 'Cemento hidráulico para concreto, morteros y repellos.', '198', '235', ['Saco 42.5 kg'], ['15', null, '480'], ['20', null, '120'], [1, 2]],
    ['CON-002', 'GEN', 'UND', 'Varilla corrugada de acero 3/8" x 30 pies', 'Acero de refuerzo grado 40 para estructuras de concreto.', '112', '138', ['Varilla', ['Atado de 10 varillas', '10']], [null, null, '650'], [null, null, '150'], [2]],
    ['CON-003', 'GEN', 'UND', 'Bloque de concreto de 6 pulgadas', 'Bloque hueco de 15 x 20 x 40 cm para paredes.', '17.50', '23', ['Bloque', ['Tarima de 100 bloques', '100']], [null, null, '2400'], [null, null, '500'], [2, 1]],
    ['CON-004', 'GEN', 'M3', 'Arena de río lavada', 'Agregado fino para mezcla de concreto y repello.', '420', '600', ['Metro cúbico'], [null, null, '18.5'], [null, null, '8'], [1]],
    ['CON-005', 'GEN', 'M3', 'Grava triturada de 3/4 pulgada', 'Agregado grueso para concreto estructural.', '520', '750', ['Metro cúbico'], [null, null, '6.25'], [null, null, '8'], [1]],
    ['CON-006', 'GEN', 'LB', 'Alambre de amarre recocido calibre 16', 'Alambre negro para amarrar acero de refuerzo.', '17', '26', ['Libra', ['Rollo de 25 lb', '25']], ['40', null, '275.5'], ['50', null, '100'], [2]],
    ['CON-007', 'GEN', 'UND', 'Ladrillo rafón de barro', 'Ladrillo de barro cocido para mampostería.', '4.25', '6.50', ['Ladrillo', ['Millar de ladrillos', '1000']], [null, null, '0'], [null, null, '1000'], [1]],

    // Herramientas manuales (7)
    ['HMA-001', 'TRUPER', 'UND', 'Martillo de uña curva 16 oz', 'Cabeza forjada de acero con mango de fibra de vidrio.', '95', '145', ['Unidad', ['Caja de 6', '6']], ['18', '36', null], ['6', '12', null], [4, 5]],
    ['HMA-002', 'STANLEY', 'UND', 'Alicate universal de 8 pulgadas', 'Alicate de electricista con mangos aislantes.', '130', '195', ['Unidad'], ['12', '24', null], ['5', '10', null], [4]],
    ['HMA-003', 'STANLEY', 'UND', 'Juego de destornilladores 6 piezas', 'Puntas planas y Phillips con vástago de cromo vanadio.', '145', '225', ['Juego'], ['4', '10', null], ['5', '8', null], [4, 5]],
    ['HMA-004', 'PRETUL', 'UND', 'Llave ajustable de 10 pulgadas', 'Llave inglesa de acero con escala métrica.', '98', '155', ['Unidad'], ['9', null, null], ['4', null, null], [5]],
    ['HMA-005', 'STANLEY', 'UND', 'Cinta métrica de 5 metros', 'Cinta de acero con freno y carcasa antigolpes.', '72', '115', ['Unidad', ['Caja de 12', '12']], ['36', '60', null], ['12', '24', null], [4]],
    ['HMA-006', 'TRUPER', 'UND', 'Nivel de burbuja de aluminio 24 pulgadas', 'Tres burbujas para medición horizontal, vertical y a 45 grados.', '115', '179', ['Unidad'], ['0', '14', null], ['3', '6', null], [5]],
    ['HMA-007', 'TRUPER', 'UND', 'Cuchara de albañil de 7 pulgadas', 'Cuchara de acero forjado con mango de madera.', '55', '89', ['Unidad', ['Caja de 12', '12']], ['22', '48', '30'], ['8', '12', '12'], [5, 4]],

    // Herramientas eléctricas (7)
    ['HEL-001', 'BOSCH', 'UND', 'Taladro percutor de 1/2 pulgada 750 W', 'Velocidad variable y giro reversible con empuñadura lateral.', '1450', '1995', ['Unidad'], ['5', '8', null], ['2', '4', null], [4]],
    ['HEL-002', 'DEWALT', 'UND', 'Esmeriladora angular de 4 1/2 pulgadas', 'Motor de 900 W para corte y desbaste de metal.', '1250', '1750', ['Unidad'], ['3', '6', null], ['3', '4', null], [4]],
    ['HEL-003', 'MAKITA', 'UND', 'Sierra circular de 7 1/4 pulgadas', 'Corte de madera con ajuste de profundidad e inclinación.', '2450', '3290', ['Unidad'], ['2', '3', null], ['1', '2', null], [4]],
    ['HEL-004', 'MAKITA', 'UND', 'Sierra caladora de 450 W', 'Cortes rectos y curvos en madera y metal delgado.', '1320', '1850', ['Unidad'], [null, '5', null], [null, '2', null], [4]],
    ['HEL-005', 'BD', 'UND', 'Lijadora orbital de 1/4 de hoja', 'Lijado de acabado con bolsa recolectora de polvo.', '780', '1150', ['Unidad'], ['4', null, null], ['2', null, null], [5]],
    ['HEL-006', 'DEWALT', 'UND', 'Atornillador inalámbrico de 12 V', 'Incluye batería de litio y cargador.', '1850', '2550', ['Unidad'], ['1', '2', null], ['2', '3', null], [4]],
    ['HEL-007', 'INGCO', 'UND', 'Rotomartillo SDS Plus de 800 W', 'Perforación en concreto con tres modos de trabajo.', '1700', '2390', ['Unidad'], ['0', '0', null], ['1', '3', null], [5]],

    // Electricidad e iluminación (7)
    ['ELE-001', 'GEN', 'M', 'Cable eléctrico THHN calibre 12', 'Conductor de cobre con aislamiento para 600 V.', '9.80', '14.50', ['Metro', ['Rollo de 100 m', '100']], ['247.5', '900', null], ['100', '300', null], [6]],
    ['ELE-002', 'GEN', 'M', 'Cable eléctrico THHN calibre 14', 'Conductor de cobre para circuitos de iluminación.', '6.50', '10', ['Metro', ['Rollo de 100 m', '100']], ['85.5', '600', null], ['100', '200', null], [6]],
    ['ELE-003', 'SCHNEIDER', 'UND', 'Interruptor sencillo con placa', 'Interruptor de empotrar de 15 A, color blanco.', '42', '68', ['Unidad', ['Caja de 10', '10']], ['60', '120', null], ['20', '40', null], [6, 7]],
    ['ELE-004', 'SCHNEIDER', 'UND', 'Tomacorriente doble polarizado', 'Tomacorriente de 15 A con conexión a tierra y placa.', '48', '78', ['Unidad', ['Caja de 10', '10']], ['45', '110', null], ['20', '40', null], [6]],
    ['ELE-005', 'PHILIPS', 'UND', 'Bombillo LED 9 W luz blanca', 'Base E27, equivalente a 60 W, 6500 K.', '28', '45', ['Unidad', ['Caja de 12', '12']], ['96', '240', null], ['36', '60', null], [7]],
    ['ELE-006', 'PHILIPS', 'UND', 'Tubo LED T8 de 18 W', 'Tubo de 120 cm para luminaria fluorescente adaptada.', '78', '125', ['Unidad', ['Caja de 10', '10']], ['8', '40', null], ['10', '20', null], [7]],
    ['ELE-007', 'SCHNEIDER', 'UND', 'Disyuntor termomagnético de 1 polo 20 A', 'Protección de circuitos residenciales.', '135', '210', ['Unidad'], ['14', '25', null], ['6', '10', null], [6]],

    // Fontanería (7)
    ['FON-001', 'DURMAN', 'UND', 'Tubo PVC de presión 1/2" x 6 m', 'Tubo SDR 13.5 para agua potable.', '62', '89', ['Tubo de 6 m', ['Atado de 10 tubos', '10']], ['20', null, '140'], ['15', null, '50'], [9, 8]],
    ['FON-002', 'PAVCO', 'UND', 'Tubo PVC sanitario de 4" x 6 m', 'Tubo para aguas residuales y drenaje.', '315', '425', ['Tubo de 6 m'], [null, null, '45'], [null, null, '20'], [9]],
    ['FON-003', 'DURMAN', 'UND', 'Codo PVC de presión 1/2" x 90°', 'Conexión cementada para tubería de agua potable.', '3.20', '6', ['Unidad', ['Bolsa de 25', '25']], ['180', '400', null], ['50', '100', null], [9]],
    ['FON-004', 'PAVCO', 'UND', 'Tee PVC de presión 1/2"', 'Derivación cementada para agua potable.', '4.50', '8', ['Unidad', ['Bolsa de 25', '25']], ['140', '300', null], ['50', '100', null], [9]],
    ['FON-005', 'GEN', 'UND', 'Llave de paso de bronce 1/2"', 'Válvula de paso roscada.', '95', '150', ['Unidad'], ['11', '20', null], ['6', '10', null], [8]],
    ['FON-006', 'GEN', 'UND', 'Grifo cromado para lavamanos', 'Llave individual de un cuarto de vuelta.', '165', '260', ['Unidad'], ['3', '8', null], ['4', '6', null], [8]],
    ['FON-007', 'GEN', 'UND', 'Cinta selladora de teflón 1/2" x 10 m', 'Sello para uniones roscadas.', '6', '12', ['Rollo', ['Paquete de 10 rollos', '10']], ['150', '200', null], ['40', '60', null], [8, 9]],

    // Pinturas y acabados (7)
    ['PIN-001', 'SHERWIN', 'GAL', 'Pintura látex interior blanca', 'Pintura vinílica lavable a base de agua.', '285', '395', ['Galón', ['Cuarto de galón', '0.25'], ['Cubeta de 5 galones', '5']], ['32', '85', null], ['12', '25', null], [10]],
    ['PIN-002', 'LANCO', 'GAL', 'Pintura acrílica para exteriores blanca', 'Acabado mate resistente a la intemperie.', '340', '470', ['Galón', ['Cubeta de 5 galones', '5']], ['18', '60', null], ['10', '20', null], [10]],
    ['PIN-003', 'SHERWIN', 'GAL', 'Esmalte anticorrosivo negro', 'Protección de superficies metálicas en interior y exterior.', '410', '565', ['Galón', ['Cuarto de galón', '0.25']], ['7.25', '22', null], ['8', '10', null], [10]],
    ['PIN-004', 'LANCO', 'GAL', 'Sellador acrílico para paredes', 'Base de preparación antes de pintar.', '210', '305', ['Galón', ['Cubeta de 5 galones', '5']], ['14', '30', null], ['6', '10', null], [10]],
    ['PIN-005', 'TRUPER', 'UND', 'Brocha de cerda natural de 3 pulgadas', 'Brocha para esmaltes y barnices.', '24', '40', ['Unidad', ['Docena', '12']], ['48', '96', null], ['15', '30', null], [10, 4]],
    ['PIN-006', 'TRUPER', 'UND', 'Rodillo de felpa de 9 pulgadas con mango', 'Rodillo para superficies lisas y semirrugosas.', '58', '95', ['Unidad'], ['26', '40', null], ['10', '15', null], [10]],
    ['PIN-007', 'GEN', 'GAL', 'Thinner corriente', 'Solvente para diluir esmaltes y limpiar herramientas.', '150', '215', ['Galón', ['Cuarto de galón', '0.25']], ['2.5', '18', null], ['5', '10', null], [10]],

    // Tornillería y fijaciones (7)
    ['TOR-001', 'GEN', 'UND', 'Tornillo para tablayeso 6 x 1"', 'Punta fina y cabeza de trompeta, acabado negro.', '0.18', '0.40', ['Unidad', ['Bolsa de 50', '50'], ['Caja de 100', '100']], ['2500', '8000', null], ['1000', '2000', null], [12]],
    ['TOR-002', 'GEN', 'UND', 'Tornillo punta broca para lámina 1/4" x 1"', 'Con arandela de neopreno para fijar cubiertas.', '0.95', '1.75', ['Unidad', ['Bolsa de 50', '50'], ['Caja de 100', '100']], ['600', '1800', '2500'], ['500', '500', '800'], [12, 3]],
    ['TOR-003', 'GEN', 'LB', 'Clavo común de 3 pulgadas', 'Clavo de acero pulido para carpintería de obra.', '16', '24', ['Libra', ['Bolsa de 5 lb', '5'], ['Caja de 50 lb', '50']], ['75.5', '320', '180'], ['40', '100', '100'], [12, 2]],
    ['TOR-004', 'GEN', 'LB', 'Clavo para lámina galvanizado 2 1/2"', 'Con cabeza sellante para techos sobre madera.', '24', '36', ['Libra', ['Bolsa de 5 lb', '5']], ['18', null, '95'], ['25', null, '50'], [12]],
    ['TOR-005', 'GEN', 'UND', 'Perno hexagonal 3/8" x 3" con tuerca', 'Perno de acero galvanizado.', '3.40', '6.50', ['Unidad', ['Caja de 100', '100']], ['320', '900', null], ['100', '200', null], [12]],
    ['TOR-006', 'GEN', 'UND', 'Taquete plástico de 1/4"', 'Anclaje para tornillos en concreto y mampostería.', '0.25', '0.60', ['Unidad', ['Bolsa de 100', '100']], ['900', '3000', null], ['400', '800', null], [12]],
    ['TOR-007', 'GEN', 'UND', 'Arandela plana galvanizada 3/8"', 'Arandela de acero para pernos.', '0.30', '0.75', ['Unidad', ['Bolsa de 100', '100']], ['0', '450', null], ['200', '300', null], [12]],

    // Jardinería (7)
    ['JAR-001', 'TRUPER', 'UND', 'Pala redonda con mango de madera', 'Pala de acero templado para excavación.', '165', '250', ['Unidad'], ['12', '20', '18'], ['5', '8', '8'], [13, 4]],
    ['JAR-002', 'TRUPER', 'UND', 'Machete de 22 pulgadas', 'Hoja de acero al carbono con cacha plástica.', '88', '135', ['Unidad', ['Docena', '12']], ['30', '72', null], ['12', '24', null], [13]],
    ['JAR-003', 'GEN', 'M', 'Manguera de jardín reforzada 1/2"', 'Manguera de PVC con refuerzo textil.', '13', '22', ['Metro', ['Rollo de 25 m', '25']], ['62.5', '250', null], ['50', '100', null], [13, 8]],
    ['JAR-004', 'TRUPER', 'UND', 'Carretilla de mano de 5 pies cúbicos', 'Batea metálica y llanta neumática.', '890', '1250', ['Unidad'], ['2', null, '8'], ['3', null, '4'], [13]],
    ['JAR-005', 'TRUPER', 'UND', 'Rastrillo metálico de 14 dientes', 'Para nivelar tierra y recoger residuos.', '105', '165', ['Unidad'], ['8', '10', null], ['3', '5', null], [13]],
    ['JAR-006', 'TRUPER', 'UND', 'Tijera de podar de 8 pulgadas', 'Hojas de acero con seguro de cierre.', '92', '148', ['Unidad'], ['15', null, null], ['5', null, null], [13]],
    ['JAR-007', 'BD', 'UND', 'Orilladora eléctrica de jardín 300 W', 'Cortadora de borde con hilo de nailon.', '980', '1390', ['Unidad'], [null, '1', null], [null, '2', null], [13, 5]],

    // Seguridad industrial (7)
    ['SEG-001', 'TRUPER', 'PAR', 'Guantes de cuero para trabajo', 'Guantes reforzados para manejo de materiales.', '62', '99', ['Par', ['Paquete de 12 pares', '12']], ['40', '96', '48'], ['12', '24', '24'], [11]],
    ['SEG-002', '3M', 'UND', 'Casco de seguridad amarillo', 'Casco con suspensión ajustable.', '135', '210', ['Unidad'], ['10', '18', '12'], ['5', '8', '8'], [11]],
    ['SEG-003', '3M', 'UND', 'Lentes de seguridad transparentes', 'Protección contra impactos con filtro UV.', '48', '80', ['Unidad', ['Caja de 20', '20']], ['35', '80', null], ['10', '20', null], [11]],
    ['SEG-004', '3M', 'UND', 'Mascarilla para polvo N95', 'Respirador desechable para partículas.', '22', '38', ['Unidad', ['Caja de 20', '20']], ['60', '140', null], ['40', '60', null], [11]],
    ['SEG-005', '3M', 'PAR', 'Tapones auditivos desechables', 'Protección auditiva de espuma.', '5', '10', ['Par', ['Caja de 200 pares', '200']], ['90', '400', null], ['50', '100', null], [11]],
    ['SEG-006', 'GEN', 'PAR', 'Botas de hule para obra', 'Botas impermeables de caña alta.', '155', '235', ['Par'], ['4', '9', null], ['5', '6', null], [11]],
    ['SEG-007', 'GEN', 'UND', 'Chaleco reflectivo', 'Chaleco de alta visibilidad con bandas reflectivas.', '45', '75', ['Unidad'], ['0', '25', null], ['8', '10', null], [11]],

    // Accesorios y consumibles (7)
    ['ACC-001', 'DEWALT', 'UND', 'Disco de corte para metal 4 1/2"', 'Disco abrasivo delgado para esmeriladora.', '14', '25', ['Unidad', ['Caja de 25', '25']], ['120', '350', null], ['50', '100', null], [4, 15]],
    ['ACC-002', 'BOSCH', 'UND', 'Disco diamantado de 4 1/2"', 'Corte de concreto, ladrillo y cerámica.', '118', '189', ['Unidad'], ['16', '30', null], ['8', '12', null], [4]],
    ['ACC-003', 'BOSCH', 'UND', 'Juego de brocas para concreto 5 piezas', 'Brocas con punta de carburo de tungsteno.', '105', '170', ['Juego'], ['10', '15', null], ['4', '6', null], [4]],
    ['ACC-004', 'STANLEY', 'UND', 'Hoja de sierra para metal 12"', 'Hoja bimetálica de 24 dientes por pulgada.', '16', '28', ['Unidad', ['Paquete de 10', '10']], ['55', '150', null], ['20', '40', null], [5]],
    ['ACC-005', '3M', 'UND', 'Pliego de lija de agua grano 120', 'Lija para madera y metal.', '7', '13', ['Pliego', ['Paquete de 50', '50']], ['200', '500', null], ['100', '150', null], [5, 10]],
    ['ACC-006', '3M', 'UND', 'Cinta de enmascarar 1" x 50 m', 'Cinta para pintura de fácil retiro.', '27', '45', ['Rollo', ['Caja de 36 rollos', '36']], ['42', '144', null], ['20', '36', null], [10, 14]],
    ['ACC-007', 'PRETUL', 'UND', 'Extensión eléctrica de 5 metros', 'Cable de uso doméstico con tres salidas.', '95', '150', ['Unidad'], ['6', '12', null], ['8', '8', null], [6, 5]],

    // Adhesivos y selladores (6)
    ['ADH-001', 'SIKA', 'UND', 'Silicona transparente multiuso 280 ml', 'Sellador de silicona acética para vidrio y aluminio.', '68', '110', ['Cartucho', ['Caja de 12', '12']], ['30', '72', null], ['12', '24', null], [14]],
    ['ADH-002', 'SIKA', 'UND', 'Sellador de poliuretano gris 300 ml', 'Sello elástico para juntas de construcción.', '145', '225', ['Cartucho'], ['9', '24', null], ['10', '12', null], [14]],
    ['ADH-003', 'SIKA', 'SAC', 'Mortero adhesivo para cerámica 20 kg', 'Pegamento en polvo para pisos y azulejos.', '118', '165', ['Saco 20 kg'], ['8', null, '130'], ['10', null, '40'], [14, 1]],
    ['ADH-004', 'DURMAN', 'UND', 'Cemento solvente para PVC 1/4 de galón', 'Pegamento para tubería y conexiones PVC.', '155', '240', ['Lata'], ['13', '30', null], ['6', '10', null], [9, 14]],
    ['ADH-005', 'GEN', 'UND', 'Pegamento de contacto 1/4 de galón', 'Adhesivo para cuero, hule, madera y formica.', '98', '155', ['Lata'], ['0', '16', null], ['5', '8', null], [14]],
    ['ADH-006', 'LANCO', 'GAL', 'Impermeabilizante elastomérico blanco', 'Recubrimiento para losas y techos.', '365', '515', ['Galón', ['Cubeta de 5 galones', '5']], ['6', '28', null], ['8', '10', null], [14, 10]],

    // Techos y cubiertas (6)
    ['TEC-001', 'GEN', 'UND', 'Lámina de zinc acanalada calibre 28 de 12 pies', 'Lámina galvanizada para cubierta.', '245', '325', ['Lámina'], [null, null, '210'], [null, null, '60'], [3]],
    ['TEC-002', 'GEN', 'UND', 'Lámina de zinc acanalada calibre 28 de 8 pies', 'Lámina galvanizada para cubierta.', '165', '220', ['Lámina'], [null, null, '55'], [null, null, '60'], [3]],
    ['TEC-003', 'GEN', 'UND', 'Caballete galvanizado de 8 pies', 'Remate para la cumbrera del techo.', '105', '155', ['Unidad'], [null, null, '40'], [null, null, '20'], [3]],
    ['TEC-004', 'GEN', 'UND', 'Canaleta metálica de 2" x 4" x 20 pies', 'Perfil para estructura de techo.', '360', '470', ['Unidad'], [null, null, '75'], [null, null, '30'], [3, 2]],
    ['TEC-005', 'GEN', 'UND', 'Lámina de fibrocemento ondulada de 8 pies', 'Cubierta resistente al calor y la humedad.', '290', '390', ['Lámina'], [null, null, '0'], [null, null, '15'], [3]],
    ['TEC-006', 'GEN', 'UND', 'Lámina plástica traslúcida de 8 pies', 'Lámina para entrada de luz natural.', '195', '285', ['Lámina'], [null, null, '18'], [null, null, '10'], [3]],

    // Soldadura (6)
    ['SOL-001', 'GEN', 'LB', 'Electrodo E6013 de 1/8"', 'Electrodo para acero dulce, todas las posiciones.', '32', '48', ['Libra', ['Caja de 10 lb', '10']], ['28', '110', null], ['20', '40', null], [15]],
    ['SOL-002', 'GEN', 'LB', 'Electrodo E6011 de 1/8"', 'Electrodo de penetración profunda.', '34', '52', ['Libra', ['Caja de 10 lb', '10']], ['9.5', '60', null], ['15', '20', null], [15]],
    ['SOL-003', 'TOTAL', 'UND', 'Máquina de soldar inversora 160 A', 'Soldadora portátil para electrodo revestido.', '2650', '3650', ['Unidad'], ['2', '4', null], ['1', '2', null], [15, 5]],
    ['SOL-004', 'INGCO', 'UND', 'Careta para soldar fotosensible', 'Careta con oscurecimiento automático.', '520', '780', ['Unidad'], ['5', '6', null], ['2', '3', null], [15]],
    ['SOL-005', 'TRUPER', 'UND', 'Portaelectrodo de 300 A', 'Pinza aislada para soldadura por arco.', '95', '155', ['Unidad'], ['8', '12', null], ['3', '4', null], [15]],
    ['SOL-006', 'TRUPER', 'PAR', 'Guantes de carnaza para soldador', 'Guantes largos resistentes al calor.', '105', '168', ['Par'], ['3', '14', null], ['4', '6', null], [15, 11]],

    // Cerrajería (6)
    ['CER-001', 'PRETUL', 'UND', 'Candado de latón de 40 mm', 'Candado de seguridad con tres llaves.', '68', '110', ['Unidad', ['Caja de 12', '12']], ['24', '48', null], ['10', '12', null], [15, 5]],
    ['CER-002', 'GEN', 'UND', 'Cerradura de pomo para dormitorio', 'Cerradura tubular acabado acero inoxidable.', '175', '270', ['Unidad'], ['7', '15', null], ['5', '6', null], [15]],
    ['CER-003', 'GEN', 'UND', 'Cerradura de sobreponer para puerta principal', 'Cerradura de doble paso con juego de llaves.', '385', '560', ['Unidad'], ['2', '6', null], ['3', '4', null], [15]],
    ['CER-004', 'GEN', 'UND', 'Bisagra de acero de 3 pulgadas', 'Bisagra para puertas de madera.', '14', '25', ['Unidad', ['Caja de 24', '24']], ['96', '240', null], ['40', '48', null], [15, 12]],
    ['CER-005', 'GEN', 'UND', 'Pasador de hierro de 4 pulgadas', 'Cerrojo para puertas y portones.', '18', '32', ['Unidad'], ['35', '60', null], ['12', '20', null], [15]],
    ['CER-006', 'GEN', 'M', 'Cadena galvanizada de 3/16"', 'Cadena de eslabón para usos generales.', '28', '45', ['Metro'], ['12.75', '80', null], ['15', '25', null], [15, 12]],

    // Carpintería (6)
    ['CAR-001', 'STANLEY', 'UND', 'Serrucho de 20 pulgadas', 'Serrucho de dientes templados para madera.', '135', '215', ['Unidad'], ['10', '16', null], ['4', '6', null], [5]],
    ['CAR-002', 'STANLEY', 'UND', 'Formón de 3/4 de pulgada', 'Formón de acero al cromo con mango resistente.', '88', '140', ['Unidad'], ['8', '10', null], ['3', '4', null], [5]],
    ['CAR-003', 'STANLEY', 'UND', 'Cepillo de carpintero número 4', 'Cepillo metálico para alisar madera.', '540', '790', ['Unidad'], [null, '3', null], [null, '2', null], [5]],
    ['CAR-004', 'TRUPER', 'UND', 'Prensa de sujeción tipo C de 4 pulgadas', 'Prensa de hierro para carpintería y soldadura.', '72', '118', ['Unidad'], ['14', '20', null], ['5', '8', null], [5, 15]],
    ['CAR-005', 'GEN', 'UND', 'Plywood de pino de 4 x 8 pies x 1/2"', 'Tablero contrachapado de uso general.', '495', '660', ['Lámina'], [null, null, '42'], [null, null, '15'], [1]],
    ['CAR-006', 'GEN', 'UND', 'Regla de madera de pino 2" x 4" x 12 pies', 'Madera cepillada para estructuras livianas.', '130', '185', ['Unidad'], [null, null, '12'], [null, null, '30'], [1, 2]],
];
