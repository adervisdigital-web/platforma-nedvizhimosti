<?php
require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/feeds_test.php';          // feed_fake_fetch, feed_test_setup, feed_apt (файл идёт раньше по алфавиту)
// Выгрузки, кроме фида Яндекса: Авито, Циан, таблицы CSV и Excel; файл вместо ссылки; только Екатеринбург; «Проверить без загрузки»; шаблон.

function vf_file(string $body, string $ext = 'xml'): string {
    $dir = __DIR__ . '/_tmp/vf'; if (!is_dir($dir)) mkdir($dir, 0777, true);
    $f = "$dir/" . bin2hex(random_bytes(4)) . ".$ext"; file_put_contents($f, $body); return $f;
}
// Мини-zip (deflate) для .xlsx в тестах; $usize — подменить размер в каталоге (проверка «бомбы»).
function vf_zip(array $files, array $usize = []): string {
    $data = ''; $cd = ''; $n = 0;
    foreach ($files as $name => $content) {
        $z = gzdeflate($content); $crc = crc32($content); $off = strlen($data); $u = $usize[$name] ?? strlen($content);
        $data .= pack('VvvvvvVVVvv', 0x04034b50, 20, 0, 8, 0, 0, $crc, strlen($z), $u, strlen($name), 0) . $name . $z;
        $cd .= pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0, 8, 0, 0, $crc, strlen($z), $u, strlen($name), 0, 0, 0, 0, 0, $off) . $name;
        $n++;
    }
    return $data . $cd . pack('VvvvvVVv', 0x06054b50, 0, 0, $n, $n, strlen($cd), strlen($data), 0);
}
function vf_catalog(): void {
    $GLOBALS['PN_AVITO_CATALOG'] = ['1001' => ['Северный квартал', 'Екатеринбург, ул. Примерная, 10', 'ООО «СЗ Пример»', 'Екатеринбург', '500'],
        '600' => ['Пышма Парк', 'Верхняя Пышма, ул. Мира, 1', 'ООО Пышма', 'Верхняя Пышма', '600']];
}
function vf_done(): void { unset($GLOBALS['PN_AVITO_CATALOG'], $GLOBALS['PN_PRIVATE_DIR']); }

const VF_AVITO = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<Ads formatVersion="3" target="Avito.ru">
  <Ad><Id>av-1</Id><Category>Квартиры</Category><OperationType>Продам</OperationType><Price>7450000</Price><MarketType>Новостройка</MarketType>
    <NewDevelopmentId>1001</NewDevelopmentId><Rooms>2</Rooms><Square>58.4</Square><KitchenSpace>11.2</KitchenSpace><Floor>7</Floor><Floors>17</Floors>
    <Status>Квартира</Status><Decoration>Предчистовая</Decoration><BathroomMulti><Option>Раздельный</Option></BathroomMulti>
    <BalconyOrLoggiaMulti><Option>Лоджия</Option></BalconyOrLoggiaMulti><Description><![CDATA[<p>Светлая квартира</p><p>Окна во двор</p>]]></Description>
    <Images><Image url="https://img.test/a1.jpg"/><Image url="https://img.test/a2.jpg"/></Images></Ad>
  <Ad><Id>av-2</Id><Category>Квартиры</Category><OperationType>Продам</OperationType><Price>4200000</Price><MarketType>Вторичка</MarketType>
    <Address>Свердловская область, Екатеринбург, ул. Ленина, 5</Address><Rooms>Студия</Rooms><Square>25,1</Square><Floor>3</Floor><Floors>9</Floors>
    <Renovation>Евро</Renovation><BathroomMulti><Option>Совмещённый</Option></BathroomMulti></Ad>
  <Ad><Id>av-3</Id><Category>Квартиры</Category><OperationType>Продам</OperationType><Price>6000000</Price><MarketType>Новостройка</MarketType>
    <NewDevelopmentId>9999</NewDevelopmentId><Rooms>2</Rooms><Square>55</Square><Floor>4</Floor><Floors>10</Floors></Ad>
  <Ad><Id>av-4</Id><Category>Квартиры</Category><OperationType>Продам</OperationType><Price>9000000</Price><MarketType>Новостройка</MarketType>
    <NewDevelopmentId>1001</NewDevelopmentId><Rooms>Своб. планировка</Rooms><Square>80</Square><Floor>9</Floor><Floors>17</Floors></Ad>
  <Ad><Id>av-5</Id><Category>Квартиры</Category><OperationType>Продам</OperationType><Price>5000000</Price><MarketType>Новостройка</MarketType>
    <NewDevelopmentId>1001</NewDevelopmentId><Rooms>1</Rooms><Square>35</Square><Floor>2</Floor><Floors>17</Floors><Status>Апартаменты</Status></Ad>
  <Ad><Id>av-6</Id><Category>Квартиры</Category><OperationType>Продам</OperationType><Price>5500000</Price><MarketType>Вторичка</MarketType>
    <Address>Свердловская область, Берёзовский, ул. Ленина, 1</Address><Rooms>2</Rooms><Square>50</Square><Floor>2</Floor><Floors>5</Floors></Ad>
  <Ad><Id>av-7</Id><Category>Дома, дачи, коттеджи</Category><OperationType>Продам</OperationType><Price>9000000</Price></Ad>
</Ads>
XML;

pn_t('Авито: новостройка из справочника, вторичка, свободная планировка, апартаменты, чужой регион и чужой город', function () {
    vf_catalog();
    try {
        $f = vf_file(VF_AVITO);
        pn_eq(pn_feed_detect($f), 'avito');
        $r = pn_feed_offers($f, true);
        pn_eq(array_column($r['offers'], 'ext'), ['av-1', 'av-2']);
        pn_eq($r['other_city'], 2, 'новостройка не из Свердловской области и Берёзовский');
        pn_eq($r['skipped'], 3); pn_eq($r['reasons']['свободная планировка'], 1); pn_eq($r['reasons']['апартаменты'], 1); pn_eq($r['reasons']['не квартира'], 1);
        [$a, $b] = $r['offers'];
        pn_eq([$a['complex'], $a['complex_ext'], $a['developer'], $a['city'], $a['address']], ['Северный квартал', 'av:500', 'ООО «СЗ Пример»', 'Екатеринбург', 'Екатеринбург, ул. Примерная, 10']);
        pn_eq([$a['rooms'], $a['area'], $a['kitchen_area'], $a['floor'], $a['floors'], $a['price'], $a['market']], [2, 58.4, 11.2, 7, 17, 7450000, 'new']);
        pn_eq([$a['finish'], $a['finish_label'], $a['house_status'], $a['bathroom'], $a['balcony']], ['without', 'Предчистовая', 'Срок сдачи уточняйте', 'раздельный', 'лоджия']);
        pn_eq($a['description'], "Светлая квартира\nОкна во двор", 'HTML из описания убран');
        pn_eq(array_column($a['media'], 0), ['own', 'own'], 'фото объявления — у квартиры');
        pn_eq([$b['rooms'], $b['area'], $b['market'], $b['house_status'], $b['finish'], $b['complex']], [0, 25.1, 'secondary', 'Дом сдан', 'with', null]);
        $all = pn_feed_offers($f, false);
        pn_eq(count($all['offers']), 4, 'без фильтра города — и Берёзовский, и чужой регион'); pn_eq($all['other_city'], 0);
    } finally { vf_done(); }
});

pn_t('Авито: справочник новостроек — только Свердловская область, корпуса наследуют ЖК', function () {
    $f = vf_file('<?xml version="1.0"?><Developments>
      <Region name="Москва"><City name="Москва"><Object id="1" name="Чужой" address="Москва" developer="Д"><Housing id="2" name="к1" address="Москва, к1"/></Object></City></Region>
      <Region name="Свердловская область"><City name="Екатеринбург"><Object id="500" name="Северный квартал" address="Екатеринбург, ул. Примерная" developer="ООО СЗ Пример">
        <Housing id="1001" name="Корпус 1" address="Екатеринбург, ул. Примерная, 10"/></Object></City>
        <City name="Верхняя Пышма"><Object id="600" name="Пышма Парк" address="Верхняя Пышма" developer="Z"/></City></Region></Developments>');
    $c = pn_avito_catalog_parse($f);
    pn_eq(array_keys($c), [500, 1001, 600]);
    pn_eq($c['1001'], ['Северный квартал', 'Екатеринбург, ул. Примерная, 10', 'ООО СЗ Пример', 'Екатеринбург', '500']);
    pn_eq($c['600'][3], 'Верхняя Пышма');
    pn_ok(!isset($c['2']), 'чужой регион не попал');
});

const VF_CIAN = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<Feed><Feed_Version>2</Feed_Version>
  <Object><Category>newBuildingFlatSale</Category><ExternalId>c-1</ExternalId><Description>Квартира у парка</Description>
    <Address>Свердловская область, Екатеринбург, ул. Шейнкмана, 100</Address><Coordinates><Lat>56.83</Lat><Lng>60.60</Lng></Coordinates>
    <FlatRoomsCount>9</FlatRoomsCount><TotalArea>25.4</TotalArea><FloorNumber>5</FloorNumber>
    <Building><FloorsCount>25</FloorsCount><CeilingHeight>2.8</CeilingHeight><Deadline><Quarter>fourth</Quarter><Year>2027</Year><IsComplete>false</IsComplete></Deadline></Building>
    <JKSchema><Id>77</Id><Name>ЖК «Ривьера»</Name></JKSchema><BargainTerms><Price>4200000</Price><Currency>rur</Currency></BargainTerms>
    <Decoration>preFine</Decoration><CombinedWcsCount>1</CombinedWcsCount><LoggiasCount>1</LoggiasCount>
    <LayoutPhoto><FullUrl>https://img.test/c1-plan.png</FullUrl></LayoutPhoto>
    <Photos><PhotoSchema><FullUrl>https://img.test/c1-a.jpg</FullUrl><IsDefault>true</IsDefault></PhotoSchema><PhotoSchema><FullUrl>https://img.test/c1-b.jpg</FullUrl></PhotoSchema></Photos></Object>
  <object><category>flatSale</category><externalId>c-2</externalId><address>Екатеринбург, ул. Ленина, 10</address><flatRoomsCount>3</flatRoomsCount>
    <totalArea>74</totalArea><kitchenArea>12</kitchenArea><floorNumber>4</floorNumber><building><floorsCount>9</floorsCount></building>
    <bargainTerms><price>9800000</price></bargainTerms><repairType>euro</repairType><separateWcsCount>1</separateWcsCount><combinedWcsCount>1</combinedWcsCount></object>
  <Object><Category>flatSale</Category><ExternalId>c-3</ExternalId><Address>Екатеринбург</Address><FlatRoomsCount>7</FlatRoomsCount><TotalArea>60</TotalArea>
    <FloorNumber>2</FloorNumber><BargainTerms><Price>6000000</Price></BargainTerms></Object>
  <Object><Category>flatRent</Category><ExternalId>c-4</ExternalId><FlatRoomsCount>1</FlatRoomsCount><TotalArea>40</TotalArea><FloorNumber>2</FloorNumber>
    <BargainTerms><Price>30000</Price></BargainTerms></Object>
  <Object><Category>flatSale</Category><ExternalId>c-5</ExternalId><Address>Екатеринбург</Address><FlatRoomsCount>1</FlatRoomsCount><TotalArea>40</TotalArea>
    <FloorNumber>2</FloorNumber><BargainTerms><Price>80000</Price><Currency>usd</Currency></BargainTerms></Object>
  <Object><Category>newBuildingFlatSale</Category><ExternalId>c-6</ExternalId><Address>Тюменская область, Тюмень, ул. Республики, 1</Address>
    <FlatRoomsCount>1</FlatRoomsCount><TotalArea>40</TotalArea><FloorNumber>2</FloorNumber><BargainTerms><Price>5000000</Price></BargainTerms></Object>
</Feed>
XML;

pn_t('Циан: регистр тегов, студия, срок сдачи, планировка и фото, санузлы; аренда, валюта, свободная планировка, Тюмень', function () {
    $f = vf_file(VF_CIAN);
    pn_eq(pn_feed_detect($f), 'cian');
    $r = pn_feed_offers($f, true);
    pn_eq(array_column($r['offers'], 'ext'), ['c-1', 'c-2']);
    pn_eq($r['other_city'], 1); pn_eq($r['skipped'], 3);
    [$a, $b] = $r['offers'];
    pn_eq([$a['rooms'], $a['area'], $a['floor'], $a['floors'], $a['ceiling'], $a['price'], $a['market']], [0, 25.4, 5, 25, 2.8, 4200000, 'new']);
    pn_eq([$a['house_status'], $a['due'], $a['finish'], $a['finish_label']], ['Сдача — IV кв. 2027', 202712, 'without', 'Предчистовая']);
    pn_eq([$a['complex'], $a['complex_ext'], $a['bathroom'], $a['balcony'], $a['lat']], ['Ривьера', 'cian:77', 'совмещённый', 'лоджия', 56.83]);
    pn_eq(array_column($a['media'], 0), ['plan', 'own', 'own']);
    pn_eq([$b['rooms'], $b['market'], $b['house_status'], $b['finish_label'], $b['bathroom'], $b['kitchen_area']], [3, 'secondary', 'Дом сдан', 'Евроремонт', 'два санузла', 12.0]);
});

// Прайс застройщика: строка названия над заголовками, Windows-1251, «;», «7/17», «студия», бронь, повтор, пустые и итоговые строки, город.
function vf_csv(): string {
    $rows = [
        'Прайс-лист Квартал Солнечный на 08.12.2026;;;;;;;;;;;;;',
        'ID;ЖК;Дом;№ кв.;Комнат;Площадь, м2;Этаж;Цена, руб.;Отделка;Срок сдачи;Адрес;Статус;Планировка;Фото',
        's-1;Квартал Солнечный;1;101;2;58,4;7/17;7 450 000;Чистовая;IV кв. 2027;Екатеринбург, ул. Солнечная, 1;Свободна;https://img.test/p101.png;https://img.test/f1.jpg | https://img.test/f2.jpg',
        's-2;Квартал Солнечный;1;102;студия;25,1;3/17;4 200 000;Без отделки;Сдан;Екатеринбург, ул. Солнечная, 1;Бронь;;',
        's-3;Квартал Солнечный;1;103;1;38;5/17;5 100 000;;2 кв 2028;ул. Первоуральская, 1;Свободна;;',
        's-1;Квартал Солнечный;1;101;2;58,4;7/17;7 450 000;Чистовая;IV кв. 2027;Екатеринбург;Свободна;;',
        's-4;Берёзовский парк;2;5;2;60;4/9;5 000 000;;;Свердловская обл., г. Берёзовский, ул. Мира, 1;Свободна;;',
        ';;;;;;;;;;;;;',
        'Итого квартир: 5;;;;;;;;;;;;;',
        's-5;Квартал Солнечный;1;104;своб. планировка;50;6;6000000;;;;;;',
    ];
    return iconv('UTF-8', 'CP1251', implode("\r\n", $rows) . "\r\n");
}

pn_t('CSV: Windows-1251, заголовки не в первой строке, «7/17», студия, бронь, повтор, служебные строки, область', function () {
    $f = vf_file(vf_csv(), 'csv');
    pn_eq(pn_feed_detect($f), 'csv');
    $r = pn_feed_offers($f, true);
    pn_eq(array_column($r['offers'], 'ext'), ['s-1', 's-3']);
    pn_eq($r['skipped'], 3); pn_eq($r['reasons']['повтор ID'], 1); pn_eq($r['reasons']['забронирована или продана'], 1); pn_eq($r['reasons']['свободная планировка'], 1);
    pn_eq($r['other_city'], 1, 'Берёзовский');
    [$a, $b] = $r['offers'];
    pn_eq([$a['complex'], $a['rooms'], $a['area'], $a['floor'], $a['floors'], $a['price'], $a['finish'], $a['house_status'], $a['due']],
        ['Квартал Солнечный', 2, 58.4, 7, 17, 7450000, 'with', 'Сдача — IV кв. 2027', 202712]);
    pn_eq(array_map(fn($m) => [$m[0], $m[2]], $a['media']), [['plan', 'https://img.test/p101.png'], ['own', 'https://img.test/f1.jpg'], ['own', 'https://img.test/f2.jpg']]);
    pn_eq([$b['house_status'], $b['due'], $b['address']], ['Сдача — II кв. 2028', 202806, 'ул. Первоуральская, 1'], 'улица «Первоуральская» — не город');
    pn_eq($r['meta']->cols['price'], 'Цена, руб.'); pn_eq($r['meta']->cols['flatnum'], '№ кв.');
});

pn_t('таблица: разбор чисел, комнат, сроков и цены за м²', function () {
    pn_eq(pn_feed_num('7 450 000 ₽'), 7450000.0); pn_eq(pn_feed_num('7,45 млн'), 7450000.0); pn_eq(pn_feed_num('7.450.000,00'), 7450000.0);
    pn_eq(pn_feed_num('7,450,000.00'), 7450000.0); pn_eq(pn_feed_num('58,4'), 58.4); pn_eq(pn_feed_num('7,45', 1e6), 7450000.0); pn_eq(pn_feed_num(''), null);
    pn_eq(pn_feed_rooms_text('Студия'), [0, null]); pn_eq(pn_feed_rooms_text('2к'), [2, null]); pn_eq(pn_feed_rooms_text('Евро-3'), [3, null]);
    pn_eq(pn_feed_rooms_text('Свободная'), [null, 'свободная планировка']);
    pn_eq(pn_feed_due_text('Дом сдан'), ['Дом сдан', 0]); pn_eq(pn_feed_due_text('не сдан, 2027'), ['Сдача — 2027', 202712]);
    pn_eq(pn_feed_due_text('30.06.2027'), ['Сдача — II кв. 2027', 202706]); pn_eq(pn_feed_due_text('2028-03-31'), ['Сдача — I кв. 2028', 202803]);
    pn_eq(pn_feed_due_text('46387'), ['Сдача — IV кв. 2026', 202612], 'дата Excel числом'); pn_eq(pn_feed_due_text('3 квартал 27'), ['Сдача — III кв. 2027', 202709]);
    $map = pn_feed_head_map(['Номер квартиры', 'Комнатность', 'S общ.', 'Этаж', 'Цена за м², руб.', 'Стоимость со скидкой', 'Корпус'], $mul);
    pn_eq(array_values($map), ['flatnum', 'rooms', 'area', 'floor', 'price_m2', 'price_sale', 'house']);
    $o = pn_feed_map_row(['7', '1', '40', '3', '150 000', '', 'Корпус 2'], $map, $mul, 'Лист1');
    pn_eq([$o['ext'], $o['price']], ['Корпус 2|7', 6000000], 'ID — дом и номер; цена — из цены за м²');
    $o = pn_feed_map_row(['7', '1', '40', '46147', '150 000', '', '2'], $map, $mul);
    pn_eq($o['_skip'] ?? null, 'этаж не похож на этаж (в Excel «5/17» могло стать датой)');
});

// .xlsx как из Excel: общие строки (с кусками форматирования и фонетикой), строки в ячейке, пропущенные ячейки, два листа, порядок листов по книге.
function vf_xlsx(array $usize = []): string {
    $ns = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    $ss = ['Номер квартиры', 'Комнаты', 'Площадь', 'Этаж', 'Цена, млн', 'Срок сдачи', 'ЖК'];
    $si = implode('', array_map(fn($s) => '<si><t>' . htmlspecialchars($s, ENT_XML1) . '</t></si>', $ss))
        . '<si><r><t xml:space="preserve">ЖК </t></r><r><rPr><b/></rPr><t>«Ривьера» &amp; Ко</t></r><rPh sb="0" eb="1"><t>лишнее</t></rPh></si>';
    $c = fn(string $ref, string $v, string $t = '') => "<c r=\"$ref\"" . ($t ? " t=\"$t\"" : '') . "><v>$v</v></c>";
    $head = implode('', array_map(fn($i) => $c(chr(65 + $i) . '1', (string) $i, 's'), range(0, 6)));
    $s1 = "<worksheet xmlns=\"$ns\"><sheetData><row r=\"1\">$head</row>"
        . '<row r="2">' . $c('A2', '1') . $c('B2', '2') . $c('C2', '58.399999999999999') . $c('D2', '7') . $c('E2', '7.45') . $c('F2', '46387') . $c('G2', '7', 's') . '</row>'
        . '<row r="3">' . $c('A3', '2') . $c('C3', '40') . $c('D3', '3') . $c('E3', '5') . '</row>'
        . '<row r="4"/></sheetData></worksheet>';
    $is = fn(string $ref, string $v) => "<x:c r=\"$ref\" t=\"inlineStr\"><x:is><x:t>$v</x:t></x:is></x:c>";
    $s2 = "<x:worksheet xmlns:x=\"$ns\"><x:sheetData><x:row r=\"1\">" . $is('A1', 'Шахматка, дом 2') . '</x:row>'
        . '<x:row r="3">' . $is('A3', '№ квартиры') . $is('B3', 'Тип') . $is('C3', 'Общая площадь') . $is('D3', 'Этаж') . $is('E3', 'Стоимость') . $is('F3', 'Отделка') . '</x:row>'
        . '<x:row r="4">' . $is('A4', '5') . $is('B4', 'студия') . '<x:c r="C4"><x:v>24.5</x:v></x:c><x:c r="D4"><x:v>12</x:v></x:c><x:c r="E4"><x:v>3950000</x:v></x:c>' . $is('F4', 'White box') . '</x:row>'
        . '</x:sheetData></x:worksheet>';
    return vf_zip([
        '[Content_Types].xml' => '<Types/>',
        'xl/worksheets/sheet2.xml' => $s2,
        'xl/workbook.xml' => "<workbook xmlns=\"$ns\" xmlns:r=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships\"><sheets>"
            . '<sheet name="Дом 1" sheetId="1" r:id="rId1"/><sheet name="Дом 2" sheetId="2" r:id="rId2"/></sheets></workbook>',
        'xl/_rels/workbook.xml.rels' => '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId2" Type="ws" Target="/xl/worksheets/sheet2.xml"/><Relationship Id="rId1" Type="ws" Target="worksheets/sheet1.xml"/></Relationships>',
        'xl/sharedStrings.xml' => "<sst xmlns=\"$ns\">$si</sst>",
        'xl/worksheets/sheet1.xml' => $s1,
    ], $usize);
}

pn_t('Excel .xlsx: свой разбор без модуля zip — общие строки, строки в ячейке, два листа, цена в млн, дата Excel', function () {
    $f = vf_file(vf_xlsx(), 'xlsx');
    pn_eq(pn_feed_detect($f), 'xlsx');
    $r = pn_feed_offers($f, true);
    pn_eq(array_column($r['offers'], 'ext'), ['ЖК «Ривьера» & Ко|Дом 1|1', 'Дом 2|5']);
    pn_eq($r['reasons'], ['не указано число комнат' => 1]);
    pn_eq($r['meta']->sheets, ['Дом 1', 'Дом 2']);
    [$a, $b] = $r['offers'];
    pn_eq([$a['complex'], $a['rooms'], $a['area'], $a['floor'], $a['price'], $a['house_status'], $a['due']], ['Ривьера & Ко', 2, 58.4, 7, 7450000, 'Сдача — IV кв. 2026', 202612]);
    pn_eq([$b['rooms'], $b['area'], $b['floor'], $b['price'], $b['finish'], $b['market']], [0, 24.5, 12, 3950000, 'without', 'secondary']);
});

pn_t('Excel: «бомба» (часть больше предела), старый .xls, повреждённый zip — понятные ошибки', function () {
    $f = vf_file(vf_xlsx(['xl/sharedStrings.xml' => PN_XLSX_PART_MAX + 1]), 'xlsx');
    $err = ''; try { pn_feed_offers($f); } catch (Throwable $e) { $err = $e->getMessage(); }
    pn_ok(str_contains($err, 'слишком большой'), $err);
    $err = ''; try { pn_feed_detect(vf_file("\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1" . str_repeat("\0", 100), 'xls')); } catch (Throwable $e) { $err = $e->getMessage(); }
    pn_ok(str_contains($err, '.xls'), $err);
    $err = ''; try { pn_feed_offers(vf_file("PK\x03\x04мусор", 'xlsx')); } catch (Throwable $e) { $err = $e->getMessage(); }
    pn_ok(str_contains($err, 'повреждён'), $err);
    $err = ''; try { pn_feed_detect(vf_file('<!DOCTYPE html><html><body>Вход</body></html>')); } catch (Throwable $e) { $err = $e->getMessage(); }
    pn_ok(str_contains($err, 'DOCTYPE'), $err);
    $err = ''; try { pn_feed_detect(vf_file('<html><body>Вход в кабинет</body></html>')); } catch (Throwable $e) { $err = $e->getMessage(); }
    pn_ok(str_contains($err, 'страница сайта'), $err);
    $err = ''; try { pn_feed_offers(vf_file("просто текст\nбез таблицы", 'csv')); } catch (Throwable $e) { $err = $e->getMessage(); }
    pn_ok(str_contains($err, 'строка заголовков'), $err);
});

pn_t('только Екатеринбург: город из выгрузки, отдельная часть адреса, «обл.», координаты; улицы с названиями городов — Екатеринбург', function () {
    pn_eq(pn_feed_city(['city' => 'Екатеринбург']), true); pn_eq(pn_feed_city(['city' => 'Верхняя Пышма']), false);
    pn_eq(pn_feed_city(['address' => 'Свердловская обл, Екатеринбург, ул. Ленина, 5']), true);
    pn_eq(pn_feed_city(['address' => 'Свердловская область, Сысертский р-н, пос. Патруши']), false);
    pn_eq(pn_feed_city(['address' => 'г.Берёзовский, ул. Мира, 1']), false);
    pn_eq(pn_feed_city(['address' => 'Тюмень, ул. Республики, 1']), false);
    pn_eq(pn_feed_city(['address' => 'г. Тюмень, ул. Республики, 1']), false);
    pn_eq(pn_feed_city(['address' => 'ул. Первоуральская, 10']), null);
    pn_eq(pn_feed_city(['address' => 'Берёзовский тракт, 12']), null);
    pn_eq(pn_feed_city(['address' => 'ул. Бахчиванджи, 1, Кольцово']), null, 'Кольцово — район Екатеринбурга');
    pn_eq(pn_feed_city(['address' => '', 'lat' => 56.9, 'lng' => 60.6]), null);
    pn_eq(pn_feed_city(['address' => '', 'lat' => 57.91, 'lng' => 59.97]), false, 'Нижний Тагил по координатам');
});

pn_t('загрузка из файла: таблица → квартиры, статус с форматом и городами, «Квартал» без «ЖК», фото объявления — у квартиры', function () {
    $GLOBALS['PN_PRIVATE_DIR'] = __DIR__ . '/_tmp/private-vf';
    try {
        $fid = feed_test_setup(['url' => '', 'only_verified' => 0]);
        $tmp = vf_file(vf_csv(), 'csv');
        $name = pn_feed_store_upload($tmp, 'Прайс Солнечный.CSV');
        pn_ok((bool) preg_match('~^feeds/[a-f0-9]{20}\.csv$~', $name), $name);
        pn_db()->prepare('update feeds set file = ?, only_ekb = 1 where id = ?')->execute([$name, $fid]);
        $st = pn_feed_import($fid);
        pn_eq($st['error'], null); pn_eq([$st['total'], $st['added'], $st['skipped'], $st['other_city']], [2, 2, 3, 1]);
        $f = pn_db()->query("select * from feeds where id = $fid")->fetch();
        pn_eq($f['format'], 'csv');
        pn_ok(str_contains($f['last_status'], 'квартир в фиде 2 (таблица CSV)'), $f['last_status']);
        pn_ok(str_contains($f['last_status'], 'не из Екатеринбурга — 1'), $f['last_status']);
        pn_ok(str_contains($f['last_status'], 'повтор ID — 1'), $f['last_status']);
        $a = feed_apt('s-1');
        pn_eq([$a['complex'], $a['price'], $a['floors'], $a['published']], ['Квартал Солнечный', 7450000, 17, 1]);
        pn_eq(array_column(json_decode($a['feed_media'], true), 0), ['plan', 'own', 'own']);
        pn_ok(str_starts_with($a['slug'], $a['id'] . '-kvartal-solnechnyy'), $a['slug']);
        pn_ok(is_file($GLOBALS['PN_PRIVATE_DIR'] . '/' . $name), 'файл остался после загрузки');
        pn_db()->prepare('update feeds set file = null where id = ?')->execute([$fid]);
        $st = pn_feed_import($fid);
        pn_ok(str_contains((string) $st['error'], 'Нет ни ссылки, ни файла'), (string) $st['error']);
    } finally { vf_done(); }
});

pn_t('загрузка: все квартиры — не из Екатеринбурга — ошибка с городами, на сайте ничего не меняется', function () {
    vf_catalog();
    try {
        $only = str_replace(['<Ad><Id>av-1', '<Ad><Id>av-2'], ['<Ad><Id>x-1', '<Ad><Id>x-2'], VF_AVITO);
        $only = preg_replace('~<Ad><Id>x-[12]</Id>.*?</Ad>~s', '', $only);
        $fid = feed_test_setup(); feed_fake_fetch($only);
        $st = pn_feed_import($fid);
        pn_ok(str_contains((string) $st['error'], 'не из Екатеринбурга (2)'), (string) $st['error']);
        pn_ok(str_contains((string) $st['error'], 'другой регион'), (string) $st['error']);
    } finally { vf_done(); }
});

pn_t('«Проверить без загрузки»: формат, счётчики, колонки, застройщики; в базу ничего не пишет', function () {
    $GLOBALS['PN_PRIVATE_DIR'] = __DIR__ . '/_tmp/private-vf';
    vf_catalog();
    try {
        $fid = feed_test_setup(['url' => 'https://feed.test/avito.xml']); feed_fake_fetch(VF_AVITO);
        pn_db()->prepare('insert into developers(name, verified) values (?, 1)')->execute(['ООО «СЗ Пример»']);
        $n0 = (int) pn_db()->query('select count(*) from apartments')->fetchColumn(); $c0 = (int) pn_db()->query('select count(*) from complexes')->fetchColumn();
        $r = pn_feed_check($fid);
        pn_eq($r['error'], null); pn_eq($r['format'], 'avito'); pn_eq([$r['total'], $r['new'], $r['visible']], [2, 2, 1]);
        pn_eq($r['meta']->other_city, 2); pn_eq($r['meta']->skipped, 3);
        pn_eq($r['devs']['ООО «СЗ Пример»']['state'], 'verified'); pn_eq($r['devs']['не указан']['state'], 'none');
        pn_eq([(int) pn_db()->query('select count(*) from apartments')->fetchColumn(), (int) pn_db()->query('select count(*) from complexes')->fetchColumn()], [$n0, $c0]);
        $f = pn_db()->query("select last_run_at, format from feeds where id = $fid")->fetch();
        pn_eq([$f['last_run_at'], $f['format']], [null, null], 'проверка — не загрузка');
    } finally { vf_done(); }
});

pn_t('файл выгрузки: только .xml/.csv/.xlsx, имя случайное, путь не выходит из папки; Google Таблица → CSV', function () {
    $GLOBALS['PN_PRIVATE_DIR'] = __DIR__ . '/_tmp/private-vf';
    try {
        foreach (['price.xls' => '.xls', 'shell.php' => 'подходят', 'x.csv.php' => 'подходят'] as $n => $want) {
            $err = ''; try { pn_feed_store_upload(vf_file('a;b;c', 'csv'), $n); } catch (InvalidArgumentException $e) { $err = $e->getMessage(); }
            pn_ok(str_contains($err, $want), "$n: $err");
        }
        $err = ''; try { pn_feed_store_upload(vf_file('', 'csv'), 'a.csv'); } catch (InvalidArgumentException $e) { $err = $e->getMessage(); }
        pn_ok(str_contains($err, 'пустой'), $err);
        foreach (['../../data/site.sqlite', 'feeds/../../x.csv', 'feeds/abc.csv', '/etc/passwd', 'feeds/' . str_repeat('a', 20) . '.php'] as $bad) pn_eq(pn_feed_file_path($bad), null, $bad);
        pn_eq(pn_feed_source_url('https://docs.google.com/spreadsheets/d/1AbCdEfGhIjKlMnOpQrStUvWx/edit#gid=456'),
            'https://docs.google.com/spreadsheets/d/1AbCdEfGhIjKlMnOpQrStUvWx/export?format=csv&gid=456');
        pn_eq(pn_feed_source_url('https://docs.google.com/spreadsheets/d/1AbCdEfGhIjKlMnOpQrStUvWx/edit?usp=sharing'),
            'https://docs.google.com/spreadsheets/d/1AbCdEfGhIjKlMnOpQrStUvWx/export?format=csv');
        pn_eq(pn_feed_source_url('https://docs.google.com/spreadsheets/d/e/2PACX-1vQabc_def/pubhtml?gid=7&single=true'),
            'https://docs.google.com/spreadsheets/d/e/2PACX-1vQabc_def/pub?output=csv&gid=7');
        pn_eq(pn_feed_source_url('https://feed.test/a.xml'), 'https://feed.test/a.xml');
    } finally { vf_done(); }
});

pn_t('название ЖК: «ЖК Северный», но «Квартал Солнечный», «Дом на Тургенева», «Мкр. Академический»', function () {
    pn_eq(pn_feed_complex_title('Северный'), 'ЖК Северный');
    pn_eq(pn_feed_complex_title('Квартал Солнечный'), 'Квартал Солнечный');
    pn_eq(pn_feed_complex_title('Дом на Тургенева'), 'Дом на Тургенева');
    pn_eq(pn_feed_complex_title('Мкр. Академический'), 'Мкр. Академический');
    pn_eq(pn_feed_complex_title('Домашний'), 'ЖК Домашний', '«Дом» — только отдельным словом');
});

pn_t('админка: выгрузка файлом, без ссылки и файла — ошибка, проверка, загрузка, замена и удаление файла, шаблон', function () {
    require_once __DIR__ . '/auth_test.php';
    $GLOBALS['PN_PRIVATE_DIR'] = __DIR__ . '/_tmp/private-vf';
    try {
        feed_test_setup();
        $db = pn_db(); $db->prepare('insert into users(login,password_hash,role) values (?,?,?)')->execute(['vfboss', password_hash('Верный-пароль-1', PASSWORD_DEFAULT), 'admin']);
        $_SESSION = []; pn_eq(Auth::login('vfboss', 'Верный-пароль-1'), true);
        $base = ['do' => 'save', 'name' => 'Прайс Солнечный', 'url' => '', 'only_ekb' => '1', 'enabled' => '1', '_csrf' => csrf_token()];
        [$code, , $h] = pn_route('POST', '/admin/feeds/new', $base);
        pn_eq($code, 200); pn_ok(str_contains($h, 'Укажите ссылку на фид или таблицу'), 'нужна ссылка или файл');
        $up = fn(string $body, string $name) => ['file' => ['name' => $name, 'tmp_name' => vf_file($body, 'csv'), 'error' => UPLOAD_ERR_OK, 'size' => strlen($body)]];
        [$code, $hd] = pn_route('POST', '/admin/feeds/new', $base, $up(vf_csv(), 'price.csv'));
        pn_eq($code, 302);
        $f = $db->query("select * from feeds where name = 'Прайс Солнечный'")->fetch(); $fid = (int) $f['id'];
        pn_eq([(int) $f['only_ekb'], (int) $f['only_verified'], $f['url']], [1, 0, '']);
        $p1 = pn_feed_file_path($f['file']); pn_ok($p1 !== null, 'файл сохранён');
        [$code, , $h] = pn_route('GET', "/admin/feeds/$fid");
        pn_ok(str_contains($h, 'Загружен файл CSV') && str_contains($h, 'Проверить без загрузки'), 'файл и кнопка проверки в форме');
        [$code, , $h] = pn_route('POST', "/admin/feeds/$fid", ['do' => 'check', '_csrf' => csrf_token()]);
        pn_eq($code, 200); pn_ok(str_contains($h, 'таблица CSV') && str_contains($h, 'Квартир прочитано') && str_contains($h, 'Цена, руб.'), 'страница проверки');
        pn_eq((int) $db->query("select count(*) from apartments where feed_id = $fid")->fetchColumn(), 0, 'проверка ничего не загрузила');
        [$code] = pn_route('POST', "/admin/feeds/$fid", ['do' => 'run', '_csrf' => csrf_token()]);
        pn_eq($code, 302); pn_eq((int) $db->query("select count(*) from apartments where feed_id = $fid")->fetchColumn(), 2);
        [$code] = pn_route('POST', "/admin/feeds/$fid", ['file' => null] + $base, $up(vf_csv(), 'price2.csv'));
        pn_eq($code, 302);
        $p2 = pn_feed_file_path($db->query("select file from feeds where id = $fid")->fetchColumn());
        pn_ok($p2 !== null && $p2 !== $p1 && !is_file($p1), 'новый файл заменил прежний');
        [, , $h] = pn_route('GET', '/admin/feeds');
        pn_ok(str_contains($h, 'Формат') && str_contains($h, 'таблица CSV') && str_contains($h, 'Скачать шаблон таблицы'), 'формат и шаблон в списке');
        [$code] = pn_route('POST', "/admin/feeds/$fid", ['do' => 'delete', '_csrf' => csrf_token()]);
        pn_eq($code, 302); pn_ok(!is_file($p2), 'файл удалён вместе с выгрузкой');
        [$code, $hd, $csv] = pn_route('GET', '/admin/feeds/shablon');
        pn_eq($code, 200); pn_ok(str_starts_with($csv, "\xEF\xBB\xBF") && str_contains($hd['Content-Type'], 'text/csv'), 'CSV с BOM');
        $r = pn_feed_offers(vf_file($csv, 'csv'), true);
        pn_eq(array_column($r['offers'], 'ext'), ['A-101', 'A-102'], 'шаблон читается сам');
        pn_eq([$r['offers'][1]['rooms'], $r['offers'][1]['house_status']], [0, 'Дом сдан']);
    } finally { vf_done(); }
});
