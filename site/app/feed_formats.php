<?php
// Форматы выгрузок квартир, кроме фида Яндекс.Недвижимости (он — pn_feed_map в feeds.php):
//   • фид Авито (автозагрузка, «Квартиры → Продам»: <Ads formatVersion="3"><Ad>…) — по документации avito.ru/autoload/documentation/templates/67066;
//     у новостроек вместо адреса и ЖК — NewDevelopmentId из справочника Авито New_developments.xml (берём оттуда ЖК, адрес, застройщика, город);
//   • фид Циана (feed_version 2: <Feed><Object>…, категории flatSale и newBuildingFlatSale) — по www.cian.ru/xml_import/doc/; регистр тегов не важен;
//   • таблица CSV или Excel .xlsx (прайс, шахматка застройщика, Google Таблица): строка заголовков ищется сама, названия колонок — по словарю.
// Каждый разбор отдаёт квартиру в том же виде, что pn_feed_map, или ['_skip' => причина].
// «Только Екатеринбург» — pn_feed_city(): город из фида, иначе по адресу и координатам.

const PN_EKB_CENTER = [56.8389, 60.6057];
const PN_EKB_RADIUS_KM = 30;
// Города и посёлки вокруг Екатеринбурга (и крупные города страны) — по ним адрес без слова «Екатеринбург» считается чужим.
const PN_FEED_NOT_EKB = ['берёзовский', 'березовский', 'верхняя пышма', 'в. пышма', 'арамиль', 'среднеуральск', 'первоуральск', 'ревда', 'сысерть',
    'полевской', 'заречный', 'асбест', 'новоуральск', 'дегтярск', 'богданович', 'каменск-уральский', 'нижний тагил', 'большой исток', 'патруши',
    'бобровский', 'косулино', 'белоярский', 'верхнее дуброво', 'двуреченск', 'монетный', 'старопышминск', 'новое село', 'мичуринский',
    'москва', 'санкт-петербург', 'тюмень', 'челябинск', 'пермь', 'курган', 'уфа', 'казань', 'новосибирск', 'омск', 'сочи', 'краснодар'];
const PN_AVITO_DEV_URL = 'https://autoload.avito.ru/format/New_developments.xml';
const PN_AVITO_DEV_TTL = 7 * 86400;
const PN_AVITO_REGION = 'Свердловская область';
const PN_FEED_TABLE_MAX_ROWS = 60000;
const PN_XLSX_PART_MAX = 80 * 1024 * 1024;     // одна часть .xlsx после распаковки — не больше (защита от «zip-бомбы»)

function pn_feed_low(string $s): string { return str_replace('ё', 'е', mb_strtolower(trim($s))); }

// true — Екатеринбург, false — точно другой город, null — не понять (тогда квартиру берём: адрес без города обычно у фидов застройщиков Екб).
function pn_feed_city(array $o): ?bool {
    $city = pn_feed_low((string) ($o['city'] ?? ''));
    if ($city !== '') return str_contains($city, 'екатеринбург');
    $a = pn_feed_low((string) ($o['address'] ?? ''));
    if (str_contains($a, 'екатеринбург')) return true;
    if ($a !== '') {
        // город — отдельной частью адреса («г. Берёзовский», «пос. Патруши», «Верхняя Пышма»), а не улицей («ул. Первоуральская», «Берёзовский тракт»)
        foreach (preg_split('/[,;]/u', $a) as $part) {
            $p = trim(preg_replace('/^(?:г|гор|город|пос|п|пгт|рп|с|д|село|деревня|поселок|г\.о|го)(?:\.\s*|\s+)/u', '', trim($part)));
            if ($p !== '' && in_array($p, array_map(fn($w) => str_replace('ё', 'е', $w), PN_FEED_NOT_EKB), true)) return false;
        }
        if (preg_match('/(?:^|[\s,(])(?:г\.|город|гор\.)\s*([а-я-]{3,})/u', $a, $m) && $m[1] !== 'екатеринбург') return false;
        if (preg_match('/(?:^|[\s,])обл(?:\.|асть)/u', $a)) return false;           // «Свердловская обл., …» без Екатеринбурга — область
    }
    if (isset($o['lat'], $o['lng']) && $o['lat'] && $o['lng']) {
        $dy = ($o['lat'] - PN_EKB_CENTER[0]) * 111.2; $dx = ($o['lng'] - PN_EKB_CENTER[1]) * 111.2 * cos(deg2rad(PN_EKB_CENTER[0]));
        if (sqrt($dx * $dx + $dy * $dy) > PN_EKB_RADIUS_KM) return false;
    }
    return null;
}

// Общая проверка квартиры из любого формата (у фида Яндекса — своя в pn_feed_map). null — всё в порядке, иначе причина пропуска.
function pn_feed_sane(array $o): ?string {
    if ($o['ext'] === '') return 'нет номера (ID)';
    if (!$o['area'] || $o['area'] <= 0) return 'нет площади';
    if (!$o['price'] || $o['price'] <= 0) return 'нет цены';
    if ($o['rooms'] === null) return 'не указано число комнат';
    if ($o['floor'] === null) return 'не указан этаж';
    if ($o['floor'] < -3 || $o['floor'] > 150) return 'этаж не похож на этаж (в Excel «5/17» могло стать датой)';
    if ($o['area'] < 10 || $o['area'] > 500) return 'площадь вне 10–500 м²';
    $m2 = $o['price'] / $o['area'];
    if ($m2 < 20000 || $m2 > 2000000) return 'цена за м² вне 20 тыс.–2 млн ₽';
    return null;
}

// Квартира в общем виде: недостающие поля — null.
function pn_feed_offer(array $f): array {
    $o = $f + ['ext' => '', 'market' => 'new', 'rooms' => null, 'area' => null, 'living_area' => null, 'kitchen_area' => null, 'ceiling' => null,
        'floor' => null, 'floors' => 0, 'price' => null, 'finish' => 'without', 'finish_label' => null, 'house_status' => 'Срок сдачи уточняйте', 'due' => 0,
        'bathroom' => null, 'balcony' => null, 'address' => null, 'district' => null, 'lat' => null, 'lng' => null, 'description' => null,
        'complex' => null, 'complex_ext' => null, 'developer' => null, 'media' => [], 'city' => null];
    $o['ext'] = mb_substr(trim((string) $o['ext']), 0, 120);
    foreach (['area', 'living_area', 'kitchen_area', 'ceiling'] as $k) if ($o[$k] !== null) $o[$k] = round((float) $o[$k], 2) ?: null;
    if ($o['ceiling'] !== null && $o['ceiling'] > 100) $o['ceiling'] = round($o['ceiling'] / 100, 2);     // «270» — сантиметры
    if ($o['floors'] > 200) $o['floors'] = 0;
    if ($o['floors'] && $o['floor'] !== null) $o['floors'] = max((int) $o['floors'], (int) $o['floor']);
    if ($o['price'] !== null) $o['price'] = (int) round($o['price']);
    foreach (['address', 'district', 'complex', 'developer', 'city'] as $k) if ($o[$k] !== null) $o[$k] = pn_plain((string) $o[$k]) ?: null;
    if ($o['complex'] !== null) { $o['complex'] = pn_plain(pn_feed_complex_name($o['complex'])) ?: null; }
    if ($o['complex'] !== null && !$o['complex_ext']) $o['complex_ext'] = 'name:' . pn_feed_norm($o['complex']);
    if ($o['complex'] === null) $o['complex_ext'] = null;
    if ($o['description'] !== null) {
        $d = trim(html_entity_decode(strip_tags(preg_replace('~<\s*(br|/p|/li)\b[^>]*>~i', "\n", (string) $o['description'])), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $o['description'] = $d === '' ? null : mb_substr($d, 0, 5000);
    }
    if (!$o['developer'] && $o['description'] && preg_match('/Застройщик:\s*([^,.;\n]+)/u', $o['description'], $m)) $o['developer'] = pn_plain(trim($m[1])) ?: null;
    $media = [];
    foreach ($o['media'] as [$tag, $url]) {
        $url = trim((string) $url);
        if (!preg_match('~^https?://~i', $url) || count($media) >= 24) continue;
        $media[] = [$tag, pn_feed_media_key($url), $url];
    }
    $o['media'] = $media;
    return $o;
}
function pn_feed_finish_map(string $label): array { return pn_feed_finish(pn_plain($label)); }
function pn_feed_status_y(?bool $done, int $year, int $q): array { return pn_feed_status($done ? 'hand-over' : '', $year, $q); }

// ---------- Авито ----------

// Справочник новостроек Авито по Свердловской области: id корпуса или ЖК → [ЖК, адрес, застройщик, город, id ЖК].
// Скачивается не чаще раза в неделю (11 МБ, потоковый разбор), хранится в data/private. Не скачался — прежний файл; его нет — пусто.
function pn_avito_catalog(): array {
    if (isset($GLOBALS['PN_AVITO_CATALOG'])) return $GLOBALS['PN_AVITO_CATALOG'];
    static $mem = null;
    if ($mem !== null) return $mem;
    $path = pn_private_dir() . '/avito_new_developments.json';
    $old = is_file($path) ? (json_decode((string) file_get_contents($path), true) ?: []) : [];
    if ($old && ($old['t'] ?? 0) > time() - PN_AVITO_DEV_TTL) return $mem = $old['items'] ?? [];
    $tmp = tempnam(sys_get_temp_dir(), 'pnavc');
    try {
        pn_feed_fetch(PN_AVITO_DEV_URL, $tmp, 200 * 1024 * 1024, 20, 300);
        $items = pn_avito_catalog_parse($tmp);
        if ($items) {
            if (!is_dir(dirname($path))) @mkdir(dirname($path), 0700, true);
            file_put_contents($path . '.tmp', json_encode(['t' => time(), 'items' => $items], JSON_UNESCAPED_UNICODE)); @rename($path . '.tmp', $path);
            return $mem = $items;
        }
    } catch (Throwable $e) {
        $GLOBALS['PN_AVITO_CATALOG_ERR'] = $e->getMessage();
    } finally { @unlink($tmp); }
    return $mem = $old['items'] ?? [];
}
function pn_avito_catalog_parse(string $file, string $region = PN_AVITO_REGION): array {
    $r = new XMLReader(); $items = [];
    if (!@$r->open($file, null, LIBXML_NONET | LIBXML_COMPACT)) return [];
    $inRegion = false; $city = ''; $obj = null;
    while (@$r->read()) {
        if ($r->nodeType === XMLReader::DOC_TYPE) break;
        if ($r->nodeType === XMLReader::END_ELEMENT && $r->localName === 'Region') { if ($inRegion) break; continue; }
        if ($r->nodeType !== XMLReader::ELEMENT) continue;
        $n = $r->localName;
        if ($n === 'Region') { $inRegion = $r->getAttribute('name') === $region; continue; }
        if (!$inRegion) continue;
        if ($n === 'City') $city = (string) $r->getAttribute('name');
        elseif ($n === 'Object') {
            $obj = ['id' => (string) $r->getAttribute('id'), 'name' => (string) $r->getAttribute('name'), 'address' => (string) $r->getAttribute('address'),
                'developer' => (string) $r->getAttribute('developer')];
            if ($obj['id'] !== '') $items[$obj['id']] = [$obj['name'], $obj['address'], $obj['developer'], $city, $obj['id']];
        } elseif ($n === 'Housing' && $obj) {
            $id = (string) $r->getAttribute('id');
            if ($id !== '') $items[$id] = [$obj['name'], (string) $r->getAttribute('address') ?: $obj['address'], $obj['developer'], $city, $obj['id']];
        }
    }
    $r->close();
    return $items;
}

function pn_feed_map_avito(SimpleXMLElement $a): array {
    $s = fn(string $k) => trim((string) ($a->{$k} ?? ''));
    $opts = function (string $k) use ($a): array { $o = []; foreach ($a->{$k}->Option ?? [] as $x) $o[] = mb_strtolower(trim((string) $x)); return $o; };
    $id = $s('Id');
    if ($s('Category') !== '' && mb_strtolower($s('Category')) !== 'квартиры') return ['_skip' => 'не квартира'];
    if ($s('OperationType') !== '' && mb_strtolower($s('OperationType')) !== 'продам') return ['_skip' => 'не продажа'];
    if (mb_strtolower($s('Status')) === 'апартаменты') return ['_skip' => 'апартаменты'];
    if (pn_feed_yes($s('ObjectBooked')) === true) return ['_skip' => 'забронирована'];
    $roomsT = mb_strtolower($s('Rooms'));
    if (str_starts_with($roomsT, 'своб')) return ['_skip' => 'свободная планировка'];
    $rooms = $roomsT === '' ? null : (str_starts_with($roomsT, 'студ') ? 0 : (preg_match('/\d+/', $roomsT, $m) ? (int) $m[0] : null));
    $new = mb_strtolower($s('MarketType')) !== 'вторичка';
    $f = ['ext' => $id, 'market' => $new ? 'new' : 'secondary', 'rooms' => $rooms, 'area' => pn_feed_float($s('Square')),
        'living_area' => pn_feed_float($s('LivingSpace')) ?: null, 'kitchen_area' => pn_feed_float($s('KitchenSpace')) ?: null,
        'ceiling' => pn_feed_float($s('CeilingHeight')) ?: null, 'floor' => $s('Floor') !== '' ? (int) $s('Floor') : null, 'floors' => (int) $s('Floors'),
        'price' => pn_feed_float($s('Price')), 'address' => $s('Address') ?: null, 'lat' => pn_feed_float($s('Latitude')), 'lng' => pn_feed_float($s('Longitude')),
        'description' => $s('Description') ?: null];
    $dev = $s('NewDevelopmentId');
    if ($new && $dev !== '') {
        $c = pn_avito_catalog()[$dev] ?? null;
        if ($c) {
            $f['complex'] = $c[0]; $f['complex_ext'] = 'av:' . $c[4]; $f['developer'] = $c[2] ?: null; $f['city'] = $c[3] ?: null;
            if (!$f['address']) $f['address'] = $c[1] ?: null;
        } elseif (pn_avito_catalog()) $f['city'] = 'другой регион';      // в справочнике — вся Свердловская область; нет там — не наш регион
    }
    [$f['finish'], $f['finish_label']] = pn_feed_finish_map($new ? $s('Decoration') : $s('Renovation'));
    if ($new && $f['finish_label'] === null) [$f['finish'], $f['finish_label']] = pn_feed_finish_map($s('Renovation'));
    [$f['house_status'], $f['due']] = $new ? pn_feed_status_y(null, 0, 0) : ['Дом сдан', 0];
    $bath = $opts('BathroomMulti');
    $f['bathroom'] = count($bath) === 1 ? (str_contains($bath[0], 'раздел') ? 'раздельный' : (str_contains($bath[0], 'совмещ') ? 'совмещённый' : null)) : null;
    $bal = $opts('BalconyOrLoggiaMulti');
    $hasB = (bool) array_filter($bal, fn($x) => str_contains($x, 'балкон')); $hasL = (bool) array_filter($bal, fn($x) => str_contains($x, 'лодж'));
    $f['balcony'] = $hasB && $hasL ? 'балкон и лоджия' : ($hasL ? 'лоджия' : ($hasB ? 'балкон' : null));
    $f['media'] = [];
    foreach ($a->Images->Image ?? [] as $im) if ((string) $im['url'] !== '') $f['media'][] = ['own', (string) $im['url']];
    $o = pn_feed_offer($f);
    return ($r = pn_feed_sane($o)) ? ['_skip' => $r] : $o;
}

// ---------- Циан ----------

function pn_cian_lower_tags(string $xml): string {
    return preg_replace_callback('~<(/?)([A-Za-z_][\w.-]*)~', fn($m) => '<' . $m[1] . strtolower($m[2]), $xml);
}
function pn_feed_map_cian(SimpleXMLElement $x): array {
    $s = function (string $path) use ($x): string { $n = $x; foreach (explode('/', $path) as $p) { if (!isset($n->{$p})) return ''; $n = $n->{$p}; } return trim((string) $n); };
    $cat = strtolower($s('category'));
    if (!in_array($cat, ['flatsale', 'newbuildingflatsale'], true)) return ['_skip' => 'не продажа квартиры'];
    if (pn_feed_yes($s('isapartments')) === true) return ['_skip' => 'апартаменты'];
    if (strtolower($s('booking/status')) === 'booked') return ['_skip' => 'забронирована'];
    $cur = strtolower($s('bargainterms/currency'));
    if ($cur !== '' && $cur !== 'rur' && $cur !== 'rub') return ['_skip' => 'цена не в рублях'];
    $rc = (int) $s('flatroomscount');
    if ($rc === 7) return ['_skip' => 'свободная планировка'];
    $rooms = $s('flatroomscount') === '' ? null : ($rc === 9 ? 0 : $rc);
    $new = $cat === 'newbuildingflatsale';
    $q = ['first' => 1, 'second' => 2, 'third' => 3, 'fourth' => 4][strtolower($s('building/deadline/quarter'))] ?? 0;
    $jkId = $s('jkschema/id'); $jk = $s('jkschema/name');
    $f = ['ext' => $s('externalid'), 'market' => $new ? 'new' : 'secondary', 'rooms' => $rooms, 'area' => pn_feed_float($s('totalarea')),
        'living_area' => pn_feed_float($s('livingarea')) ?: null, 'kitchen_area' => pn_feed_float($s('kitchenarea')) ?: null,
        'ceiling' => pn_feed_float($s('building/ceilingheight')) ?: null, 'floor' => $s('floornumber') !== '' ? (int) $s('floornumber') : null,
        'floors' => (int) $s('building/floorscount'), 'price' => pn_feed_float($s('bargainterms/price')), 'address' => $s('address') ?: null,
        'lat' => pn_feed_float($s('coordinates/lat')), 'lng' => pn_feed_float($s('coordinates/lng')), 'description' => $s('description') ?: null,
        'complex' => $jk ?: null, 'complex_ext' => $jk !== '' && ctype_digit($jkId) ? 'cian:' . $jkId : null];
    if ($new) {
        $dec = ['fine' => 'Чистовая', 'rough' => 'Черновая', 'without' => 'Без отделки', 'prefine' => 'Предчистовая', 'finewithfurniture' => 'Чистовая с мебелью', 'turnkey' => 'Под ключ'];
        [$f['finish'], $f['finish_label']] = pn_feed_finish_map($dec[strtolower($s('decoration'))] ?? '');
        [$f['house_status'], $f['due']] = pn_feed_status_y(pn_feed_yes($s('building/deadline/iscomplete')), (int) $s('building/deadline/year'), $q);
    } else {
        $rep = ['cosmetic' => 'Косметический ремонт', 'design' => 'Дизайнерский ремонт', 'euro' => 'Евроремонт', 'no' => 'Без ремонта'];
        [$f['finish'], $f['finish_label']] = pn_feed_finish_map($rep[strtolower($s('repairtype'))] ?? '');
        [$f['house_status'], $f['due']] = ['Дом сдан', 0];
    }
    $sep = (int) $s('separatewcscount'); $com = (int) $s('combinedwcscount');
    $f['bathroom'] = $sep + $com >= 2 ? 'два санузла' : ($sep === 1 ? 'раздельный' : ($com === 1 ? 'совмещённый' : null));
    $bc = (int) $s('balconiescount'); $lc = (int) $s('loggiascount');
    $f['balcony'] = $bc && $lc ? 'балкон и лоджия' : ($lc ? 'лоджия' : ($bc >= 2 ? 'два балкона' : ($bc ? 'балкон' : null)));
    $f['media'] = [];
    foreach ($x->layoutphoto ?? [] as $lp) if (trim((string) $lp->fullurl) !== '') $f['media'][] = ['plan', (string) $lp->fullurl];
    foreach ($x->photos->photoschema ?? [] as $ph) if (trim((string) $ph->fullurl) !== '') $f['media'][] = ['own', (string) $ph->fullurl];
    $o = pn_feed_offer($f);
    return ($r = pn_feed_sane($o)) ? ['_skip' => $r] : $o;
}

// ---------- Таблицы: CSV и Excel ----------

// Колонки таблицы: ключ → шаблон названия (после pn_feed_head: строчные, ё→е, только буквы и цифры через пробел).
// Порядок важен: «цена за м²» проверяется раньше «цены», «площадь кухни» — раньше «площади».
const PN_FEED_COLS = [
    'price_m2' => '/^(цена|стоимость)( \S+)*? (за )?(1 )?(м2|м|кв м|квм|кв метр|метр|кв)( |$)|^(price ?m2|цена м2|стоимость м2)$/u',
    'price_sale' => '/^(цена|стоимость)\b.*\b(со скидкой|по акции|итог\w*|финальн\w*)\b|^итоговая (цена|стоимость)/u',
    'kitchen' => '/^(кухня|площадь кухни|s кухни|пл кухни|кухня м2|kitchenspace|kitchen area)$/u',
    'living' => '/^(жилая|жилая площадь|площадь жилая|s жилая|пл жилая|livingspace|living area)$/u',
    'price' => '/^(цена|стоимость|стоимость квартиры|цена квартиры|price)( (руб|рублей|р|тыс|тыс руб|млн|млн руб|в руб|руб коп|rub))*$/u',
    'ext' => '/^(id|ид|код|артикул|uid|guid|external ?id|внешний (id|код)|код объекта|id объекта|номер объявления)$/u',
    'flatnum' => '/^((номер )?(квартиры|кв|помещения|квартира)( номер| n)?|кв n|n кв|номер|условный номер|apartmentnumber)$/u',
    'complex' => '/^(жк|жилой комплекс|комплекс|объект|проект|название жк|название объекта|жк название|название)$/u',
    'house' => '/^(дом|корпус|литер|литера|очередь|строение|номер дома|дом корпус|корпус дом|здание)$/u',
    'section' => '/^(секция|подъезд|блок)$/u',
    'rooms' => '/^(комнат|комнаты|комнатность|количество комнат|кол во комнат|число комнат|тип|тип квартиры|rooms)$/u',
    'area' => '/^(площадь|общая площадь|площадь общая|s|s общ|sобщ|s общая|площадь м2|площадь кв м|площадь квартиры|общ площадь|пл общ|площадь общ|square|total area)$/u',
    'floors' => '/^(этажность|этажей|этажей в доме|всего этажей|этажность дома|кол во этажей|floors)$/u',
    'floor' => '/^(этаж|floor)$/u',
    'finish' => '/^(отделка|ремонт|тип отделки|вид отделки|decoration|renovation)$/u',
    'due' => '/^(срок сдачи|сдача|срок ввода|ввод|дата сдачи|ввод в эксплуатацию|срок сдачи дома|готовность|сдача дома|срок|плановый срок)$/u',
    'address' => '/^(адрес|адрес дома|адрес объекта|address)$/u',
    'city' => '/^(город|населенный пункт|нас пункт|city)$/u',
    'district' => '/^(район|district)$/u',
    'developer' => '/^(застройщик|девелопер|компания застройщик|developer)$/u',
    'status' => '/^(статус|наличие|состояние продажи|статус квартиры|status)$/u',
    'plan' => '/^(планировка|план|ссылка на планировку|планировки|изображение планировки|plan)$/u',
    'photos' => '/^(фото|фотографии|изображения|картинки|ссылки на фото|фото ссылки|imageurls|images|photos|photo)$/u',
    'description' => '/^(описание|комментарий|description)$/u',
    'lat' => '/^(широта|lat|latitude)$/u',
    'lng' => '/^(долгота|lng|lon|longitude)$/u',
    'ceiling' => '/^(потолки|высота потолков|высота потолка|ceilingheight)$/u',
    'market' => '/^(рынок|тип рынка|тип жилья|markettype)$/u',
    'bathroom' => '/^(санузел|санузлы)$/u',
    'balcony' => '/^(балкон|балкон лоджия|лоджия|балкон или лоджия)$/u',
    'avito_dev' => '/^(newdevelopmentid)$/u',
];
function pn_feed_head(string $h): string {
    return trim(preg_replace('/\s+/u', ' ', preg_replace('/[^\p{L}\p{N}]+/u', ' ', str_replace(['ё', '²'], ['е', '2'], mb_strtolower($h)))));
}
// Заголовок → [колонка → ключ]; множитель цены (тыс., млн) — в $mul.
function pn_feed_head_map(array $row, ?array &$mul = null): array {
    $map = []; $mul = [];
    foreach ($row as $i => $h) {
        $n = pn_feed_head((string) $h);
        if ($n === '') continue;
        foreach (PN_FEED_COLS as $k => $re) {
            if (in_array($k, $map, true) && $k !== 'photos') continue;
            if (preg_match($re, $n)) {
                $map[$i] = $k;
                if (in_array($k, ['price', 'price_sale', 'price_m2'], true)) $mul[$i] = preg_match('/\bмлн\b/u', $n) ? 1e6 : (preg_match('/\bтыс\b/u', $n) ? 1e3 : 1);
                break;
            }
        }
    }
    return $map;
}
function pn_feed_num(string $v, float $mul = 1): ?float {
    $v = mb_strtolower(trim($v));
    if ($v === '') return null;
    if (preg_match('/млн/u', $v)) $mul = 1e6; elseif (preg_match('/тыс/u', $v)) $mul = 1e3;
    $v = preg_replace('/[^\d,.\-]/u', '', str_replace(["\u{00A0}", ' '], '', $v));
    if (preg_match('/^\d{1,3}(\.\d{3})+(,\d+)?$/', $v)) $v = str_replace(['.', ','], ['', '.'], $v);      // 7.450.000,00
    elseif (preg_match('/^\d{1,3}(,\d{3})+(\.\d+)?$/', $v)) $v = str_replace(',', '', $v);              // 7,450,000.00
    else $v = str_replace(',', '.', $v);
    return is_numeric($v) ? (float) $v * $mul : null;
}
function pn_feed_rooms_text(string $v): array {      // [комнат|null, причина пропуска|null]
    $l = pn_feed_low($v);
    if ($l === '') return [null, null];
    if (str_starts_with($l, 'своб')) return [null, 'свободная планировка'];
    if (str_starts_with($l, 'ст') || $l === 'с' || $l === '0') return [0, null];
    return preg_match('/\d+/', $l, $m) ? [min((int) $m[0], 10), null] : [null, null];
}
// «IV кв. 2027», «4 кв 27», «2 квартал 2027», «30.06.2027», «2027-06-30», «2027», число Excel (дата), «Сдан» → [статус, due].
function pn_feed_due_text(string $v): array {
    $l = pn_feed_low($v);
    if ($l === '') return pn_feed_status('', 0, 0);
    if (preg_match('/(^|\s)(дом )?(сдан|сдана|сдано|введен|готов)/u', $l) && !preg_match('/не\s+(сдан|введен|готов)/u', $l)) return ['Дом сдан', 0];
    $roman = ['i' => 1, 'ii' => 2, 'iii' => 3, 'iv' => 4];
    if (preg_match('/\b(iv|iii|ii|i|[1-4])\s*-?\s*(?:й\s*)?(кв|квартал)\.?\s*(20)?(\d{2})\b/u', $l, $m))
        return pn_feed_status('', 2000 + (int) $m[4], $roman[$m[1]] ?? (int) $m[1]);
    if (preg_match('/^\d{5}(\.\d+)?$/', $l) && (float) $l > 30000 && (float) $l < 80000) {
        $t = (new DateTimeImmutable('1899-12-30'))->modify('+' . (int) $l . ' days');
        return pn_feed_status('', (int) $t->format('Y'), intdiv((int) $t->format('n') - 1, 3) + 1);
    }
    if (preg_match('/\b(\d{1,2})\.(\d{1,2})\.(20\d{2})\b/', $l, $m)) return pn_feed_status('', (int) $m[3], intdiv((int) $m[2] - 1, 3) + 1);
    if (preg_match('/\b(20\d{2})-(\d{2})-\d{2}\b/', $l, $m)) return pn_feed_status('', (int) $m[1], intdiv((int) $m[2] - 1, 3) + 1);
    if (preg_match('/\b(20\d{2})\b/', $l, $m)) return pn_feed_status('', (int) $m[1], 0);
    return pn_feed_status('', 0, 0);
}
function pn_feed_urls(string $v): array {
    preg_match_all('~https?://[^\s,;|<>"\']+~i', $v, $m);
    return $m[0];
}

// Одна строка таблицы → квартира. $sheet — имя листа (для ID, если в таблице нет колонки «дом»).
function pn_feed_map_row(array $row, array $map, array $mul, string $sheet = ''): array {
    $c = []; $photos = []; $plans = [];
    foreach ($map as $i => $k) {
        $v = trim((string) ($row[$i] ?? ''));
        if ($k === 'photos') { $photos = array_merge($photos, pn_feed_urls($v)); continue; }
        if ($k === 'plan') { $plans = array_merge($plans, pn_feed_urls($v)); continue; }
        if (!isset($c[$k]) || $c[$k] === '') { $c[$k] = $v; if (isset($mul[$i])) $c[$k . '#mul'] = $mul[$i]; }
    }
    $g = fn(string $k) => (string) ($c[$k] ?? '');
    // пустые и служебные строки («Дом 1», «Секция 2», итоги) — без площади и цены: молча пропускаем
    if ($g('area') === '' && $g('price') === '' && $g('price_sale') === '' && $g('price_m2') === '') return ['_skip' => '_empty'];
    $st = pn_feed_low($g('status'));
    if ($st !== '' && preg_match('/брон|продан|резерв|снят|нет в продаже|не в продаже|оформл|сделк|занят|закрыт/u', $st)) return ['_skip' => 'забронирована или продана'];
    $ext = $g('ext');
    if ($ext === '' && $g('flatnum') !== '') $ext = implode('|', array_filter([$g('complex'), $g('house') !== '' ? $g('house') : $sheet, $g('section'), $g('flatnum')], 'strlen'));
    if ($ext === '') return ['_skip' => 'нет номера квартиры или ID'];
    $area = pn_feed_num($g('area'));
    $floorT = $g('floor'); $floor = null; $floors = (int) pn_feed_num($g('floors'));
    if (preg_match('/^(-?\d+)\s*(?:\/|из)\s*(\d+)/u', $floorT, $m)) { $floor = (int) $m[1]; $floors = $floors ?: (int) $m[2]; }
    elseif (preg_match('/-?\d+/', $floorT, $m)) $floor = (int) $m[0];
    $price = pn_feed_num($g('price_sale'), (float) ($c['price_sale#mul'] ?? 1)) ?: pn_feed_num($g('price'), (float) ($c['price#mul'] ?? 1));
    if (!$price && $area && ($pm = pn_feed_num($g('price_m2'), (float) ($c['price_m2#mul'] ?? 1)))) $price = $pm * $area;
    [$rooms, $why] = pn_feed_rooms_text($g('rooms'));
    if ($why) return ['_skip' => $why];
    $mk = pn_feed_low($g('market'));
    $f = ['ext' => $ext, 'rooms' => $rooms, 'area' => $area, 'living_area' => pn_feed_num($g('living')) ?: null, 'kitchen_area' => pn_feed_num($g('kitchen')) ?: null,
        'ceiling' => pn_feed_num($g('ceiling')) ?: null, 'floor' => $floor, 'floors' => $floors, 'price' => $price, 'address' => $g('address') ?: null,
        'city' => $g('city') ?: null, 'district' => $g('district') ?: null, 'developer' => $g('developer') ?: null, 'description' => $g('description') ?: null,
        'lat' => pn_feed_float($g('lat')), 'lng' => pn_feed_float($g('lng')), 'complex' => $g('complex') ?: null];
    if ($g('avito_dev') !== '' && ($ac = pn_avito_catalog()[$g('avito_dev')] ?? null)) {
        $f['complex'] = $f['complex'] ?: $ac[0]; $f['complex_ext'] = 'av:' . $ac[4]; $f['developer'] = $f['developer'] ?: ($ac[2] ?: null);
        $f['city'] = $f['city'] ?: ($ac[3] ?: null); $f['address'] = $f['address'] ?: ($ac[1] ?: null);
    }
    $f['market'] = str_contains($mk, 'втор') ? 'secondary' : ($mk !== '' || $f['complex'] ? 'new' : 'secondary');
    [$f['finish'], $f['finish_label']] = pn_feed_finish_map($g('finish'));
    [$f['house_status'], $f['due']] = $f['market'] === 'secondary' ? ['Дом сдан', 0] : pn_feed_due_text($g('due'));
    $b = pn_feed_low($g('bathroom'));
    $f['bathroom'] = $b === '' ? null : (preg_match('/2|два|двa/u', $b) ? 'два санузла' : (str_contains($b, 'раздел') ? 'раздельный' : (str_contains($b, 'совмещ') ? 'совмещённый' : null)));
    $bl = pn_feed_low($g('balcony'));
    $f['balcony'] = $bl === '' ? null : (str_contains($bl, 'лодж') && str_contains($bl, 'балкон') ? 'балкон и лоджия' : (str_contains($bl, 'лодж') ? 'лоджия'
        : (str_contains($bl, 'террас') ? 'терраса' : (str_contains($bl, 'балкон') || in_array($bl, ['да', 'есть', '1', '+'], true) ? 'балкон' : (in_array($bl, ['нет', '-', '0'], true) ? 'нет' : null)))));
    $f['media'] = array_merge(array_map(fn($u) => ['plan', $u], $plans), array_map(fn($u) => ['own', $u], $photos));
    $o = pn_feed_offer($f);
    return ($r = pn_feed_sane($o)) ? ['_skip' => $r] : $o;
}

// Строки таблицы: [имя листа, номер строки, [ячейки]]. CSV — кодировка UTF-8 или Windows-1251, разделитель «;», «,» или табуляция.
function pn_feed_csv_rows(string $file): Generator {
    $raw = (string) file_get_contents($file);
    if (str_starts_with($raw, "\xEF\xBB\xBF")) $raw = substr($raw, 3);
    elseif (!mb_check_encoding($raw, 'UTF-8')) $raw = (string) @iconv('CP1251', 'UTF-8//IGNORE', $raw);
    // разделитель — по первым строкам (в первой бывает только название прайса)
    $head = implode("\n", array_slice(explode("\n", substr($raw, 0, 20000)), 0, 30));
    $cnt = [';' => substr_count($head, ';'), ',' => substr_count($head, ','), "\t" => substr_count($head, "\t")];
    $sep = (string) array_search(max($cnt), $cnt, true);
    $h = fopen('php://temp', 'w+'); fwrite($h, $raw); rewind($h); unset($raw);
    $i = 0;
    while (($row = fgetcsv($h, 0, $sep, '"', '')) !== false) { if ($i++ > PN_FEED_TABLE_MAX_ROWS) break; yield ['', $i, $row]; }
    fclose($h);
}

// .xlsx — это zip с XML внутри. Своё чтение (на хостинге модуля zip может не быть): центральный каталог → нужные части → gzinflate с пределом.
function pn_zip_entries(string $file): array {
    $h = fopen($file, 'rb'); $size = filesize($file);
    $tail = min($size, 65557); fseek($h, $size - $tail); $buf = fread($h, $tail);
    $p = strrpos($buf, "PK\x05\x06");
    if ($p === false) { fclose($h); throw new RuntimeException('Файл Excel повреждён (не zip)'); }
    $e = unpack('vdisk/vcd_disk/vn_disk/vn/Vcd_size/Vcd_off', substr($buf, $p + 4, 16));
    fseek($h, $e['cd_off']); $cd = fread($h, $e['cd_size']); fclose($h);
    $out = []; $o = 0;
    for ($k = 0; $k < $e['n'] && $o + 46 <= strlen($cd); $k++) {
        if (substr($cd, $o, 4) !== "PK\x01\x02") break;
        $r = unpack('vver/vneed/vflags/vmethod/vtime/vdate/Vcrc/Vcsize/Vusize/vnlen/velen/vclen/vdisk/vint/Vext/Voff', substr($cd, $o + 4, 42));
        $name = substr($cd, $o + 46, $r['nlen']);
        $out[$name] = ['method' => $r['method'], 'csize' => $r['csize'], 'usize' => $r['usize'], 'off' => $r['off']];
        $o += 46 + $r['nlen'] + $r['elen'] + $r['clen'];
    }
    return $out;
}
function pn_zip_read(string $file, array $e): string {
    if ($e['usize'] > PN_XLSX_PART_MAX) throw new RuntimeException('Лист Excel слишком большой');
    $h = fopen($file, 'rb'); fseek($h, $e['off']);
    $lh = fread($h, 30);
    if (strlen($lh) < 30 || substr($lh, 0, 4) !== "PK\x03\x04") { fclose($h); throw new RuntimeException('Файл Excel повреждён'); }
    $l = unpack('vnlen/velen', substr($lh, 26, 4));
    fseek($h, $e['off'] + 30 + $l['nlen'] + $l['elen']);
    $data = $e['csize'] > 0 ? fread($h, $e['csize']) : ''; fclose($h);
    if ($e['method'] === 0) return $data;
    if ($e['method'] !== 8) throw new RuntimeException('Файл Excel сжат неизвестным способом');
    $out = @gzinflate($data, PN_XLSX_PART_MAX);
    if ($out === false) throw new RuntimeException('Файл Excel повреждён или слишком большой');
    return $out;
}
function pn_xml_reader(string $xml): XMLReader {
    if (preg_match('/<!DOCTYPE/i', substr($xml, 0, 2048))) throw new RuntimeException('Файл с DOCTYPE не принимается');
    $r = new XMLReader(); $r->XML($xml, null, LIBXML_NONET | LIBXML_COMPACT); return $r;
}
function pn_feed_xlsx_rows(string $file): Generator {
    $z = pn_zip_entries($file);
    // общие строки: <si> — простой текст <t> или куски <r><t>; фонетика <rPh> — не текст ячейки
    $ss = [];
    if (isset($z['xl/sharedStrings.xml'])) {
        $xml = pn_zip_read($file, $z['xl/sharedStrings.xml']);
        if (preg_match('/<!DOCTYPE/i', substr($xml, 0, 2048))) throw new RuntimeException('Файл с DOCTYPE не принимается');
        preg_match_all('~<(?:\w+:)?si\b[^>]*?(?:/>|>(.*?)</(?:\w+:)?si>)~s', $xml, $mm); unset($xml);
        foreach ($mm[1] as $si) {
            $si = preg_replace('~<(?:\w+:)?rPh\b.*?</(?:\w+:)?rPh>~s', '', (string) $si);
            preg_match_all('~<(?:\w+:)?t\b[^>]*?(?:/>|>(.*?)</(?:\w+:)?t>)~s', $si, $tt);
            $ss[] = html_entity_decode(implode('', $tt[1]), ENT_QUOTES | ENT_XML1, 'UTF-8');
        }
        unset($mm);
    }
    // листы в порядке книги: workbook.xml (имена) + связи (файлы)
    $sheets = [];
    if (isset($z['xl/workbook.xml'], $z['xl/_rels/workbook.xml.rels'])) {
        $rels = [];
        $r = pn_xml_reader(pn_zip_read($file, $z['xl/_rels/workbook.xml.rels']));
        while (@$r->read()) if ($r->nodeType === XMLReader::ELEMENT && $r->localName === 'Relationship') $rels[$r->getAttribute('Id')] = $r->getAttribute('Target');
        $r->close();
        $r = pn_xml_reader(pn_zip_read($file, $z['xl/workbook.xml']));
        while (@$r->read()) if ($r->nodeType === XMLReader::ELEMENT && $r->localName === 'sheet') {
            $rid = $r->getAttributeNs('id', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships') ?? $r->getAttribute('r:id');
            $t = $rid !== null ? ($rels[$rid] ?? null) : null;
            if ($t) $sheets[] = [(string) $r->getAttribute('name'), 'xl/' . ltrim(preg_replace('~^/?xl/~', '', $t), '/')];
        }
        $r->close();
    }
    if (!$sheets) foreach (array_keys($z) as $n) if (preg_match('~^xl/worksheets/sheet\d+\.xml$~', $n)) $sheets[] = [basename($n, '.xml'), $n];
    $total = 0;
    foreach ($sheets as [$sname, $path]) {
        if (!isset($z[$path])) continue;
        $r = pn_xml_reader(pn_zip_read($file, $z[$path]));
        $row = null; $rn = 0; $col = 0; $type = ''; $val = null;
        while (@$r->read()) {
            if ($r->nodeType === XMLReader::ELEMENT) {
                if ($r->localName === 'row') { $row = []; $rn = (int) $r->getAttribute('r') ?: $rn + 1; $col = 0; if ($r->isEmptyElement) { yield [$sname, $rn, []]; $row = null; } }
                elseif ($r->localName === 'c' && $row !== null) {
                    $ref = (string) $r->getAttribute('r'); $type = (string) $r->getAttribute('t');
                    if ($ref !== '' && preg_match('/^([A-Z]+)/', $ref, $m)) { $col = 0; foreach (str_split($m[1]) as $ch) $col = $col * 26 + (ord($ch) - 64); $col--; }
                    $val = null;
                    if ($r->isEmptyElement) { $col++; }
                } elseif ($r->localName === 'v' && $row !== null) $val = $r->readString();
                elseif ($r->localName === 'is' && $row !== null) $val = $r->readString();
            } elseif ($r->nodeType === XMLReader::END_ELEMENT) {
                if ($r->localName === 'c' && $row !== null) {
                    if ($val !== null) $row[$col] = $type === 's' ? (string) ($ss[(int) $val] ?? '') : ($type === 'b' ? ($val === '1' ? 'да' : 'нет') : (string) $val);
                    $col++;
                } elseif ($r->localName === 'row' && $row !== null) {
                    if ($row) { $max = max(array_keys($row)); $full = array_fill(0, $max + 1, ''); foreach ($row as $k => $v) $full[$k] = $v; $row = $full; }
                    yield [$sname, $rn, $row]; $row = null;
                    if (++$total > PN_FEED_TABLE_MAX_ROWS) { $r->close(); return; }
                }
            }
        }
        $r->close();
    }
}

// Таблица → квартиры. На каждом листе строка заголовков ищется в первых 20 строках (минимум 3 узнанные колонки, среди них площадь или цена).
function pn_feed_table_iter(Generator $rows, ?stdClass $meta = null): Generator {
    $sheet = null; $map = null; $mul = []; $seen = 0;
    foreach ($rows as [$sname, $rn, $row]) {
        if ($sname !== $sheet) { $sheet = $sname; $map = null; $seen = 0; }
        if ($map === null) {
            if (++$seen > 20) continue;
            $m = pn_feed_head_map($row, $mx);
            if (count(array_unique($m)) >= 3 && (in_array('area', $m, true) || in_array('price', $m, true))) {
                $map = $m; $mul = $mx;
                if ($meta) {
                    $meta->sheets[] = $sname;
                    foreach ($row as $i => $h) if (trim((string) $h) !== '') { if (isset($m[$i])) $meta->cols[$m[$i]] = trim((string) $h); else $meta->unknown[] = trim((string) $h); }
                }
            }
            continue;
        }
        $o = pn_feed_map_row($row, $map, $mul, (string) $sname);
        if (($o['_skip'] ?? '') === '_empty') continue;
        yield $o;
    }
    if ($meta && !$meta->sheets) throw new RuntimeException('В таблице не нашлась строка заголовков: нужны колонки хотя бы «Площадь», «Цена», «Этаж» или «Комнаты» — скачайте шаблон в админке');
}

// Какой это файл: yandex, avito, cian, xlsx, csv. Старый .xls и непонятный XML — ошибка.
function pn_feed_detect(string $file): string {
    $h = fopen($file, 'rb'); $head = (string) fread($h, 4096); fclose($h);
    if (str_starts_with($head, "PK\x03\x04")) return 'xlsx';
    if (str_starts_with($head, "\xD0\xCF\x11\xE0")) throw new RuntimeException('Старый формат Excel (.xls) — сохраните таблицу как .xlsx или CSV');
    $t = ltrim(str_starts_with($head, "\xEF\xBB\xBF") ? substr($head, 3) : $head);
    if (!str_starts_with($t, '<')) return 'csv';
    if (preg_match('/<!DOCTYPE/i', $t)) throw new RuntimeException('Фид с DOCTYPE не принимается (в фидах Яндекса, Авито и Циана его нет)');
    if (!preg_match('/<(?!\?|!)([A-Za-z_][\w.-]*)/', preg_replace('/<!--.*?-->/s', '', $t), $m)) throw new RuntimeException('Файл не похож на XML-фид');
    $root = strtolower($m[1]);
    if ($root === 'realty-feed') return 'yandex';
    if ($root === 'ads') return 'avito';
    if ($root === 'feed') return 'cian';
    if (in_array($root, ['html', 'body', '!doctype'], true)) throw new RuntimeException('По ссылке открывается страница сайта, а не фид — нужна прямая ссылка на XML-файл');
    throw new RuntimeException("Неизвестный формат фида (<{$m[1]}>): подходят фиды Яндекс.Недвижимости, Авито, Циана и таблицы CSV/Excel");
}
const PN_FEED_FORMAT_NAMES = ['yandex' => 'Яндекс.Недвижимость', 'avito' => 'Авито', 'cian' => 'Циан', 'xlsx' => 'таблица Excel', 'csv' => 'таблица CSV'];

// Потоковый разбор XML-фида по элементу-объявлению: $item — имя элемента (без учёта регистра), $map — разбор одного объявления.
function pn_feed_xml_iter(string $file, string $root, string $item, callable $map, bool $lower = false): Generator {
    $prev = libxml_use_internal_errors(true); libxml_clear_errors();
    $r = new XMLReader();
    if (!@$r->open($file, null, LIBXML_NONET | LIBXML_COMPACT)) throw new RuntimeException('Файл фида не открывается');
    $seenRoot = false;
    try {
        $ok = @$r->read();
        while ($ok) {
            if ($r->nodeType === XMLReader::DOC_TYPE) throw new RuntimeException('Фид с DOCTYPE не принимается');
            if ($r->nodeType === XMLReader::ELEMENT) {
                if (!$seenRoot) { $seenRoot = true; if (strtolower($r->localName) !== $root) throw new RuntimeException("Это не фид: нет <$root>"); }
                elseif (strtolower($r->localName) === $item) {
                    $xml = preg_replace('/\sxmlns(:\w+)?="[^"]*"/', '', $r->readOuterXml());
                    if ($lower) $xml = pn_cian_lower_tags($xml);
                    $sx = @simplexml_load_string($xml, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);
                    yield $sx === false ? ['_skip' => 'объявление не читается'] : $map($sx);
                    $ok = @$r->next(); continue;
                }
            }
            $ok = @$r->read();
        }
        if (!$seenRoot) throw new RuntimeException('Файл не похож на XML-фид');
        foreach (libxml_get_errors() as $e) if ($e->level === LIBXML_ERR_FATAL) throw new RuntimeException('Фид оборван или повреждён: ' . trim($e->message) . " (строка {$e->line})");
    } finally {
        $r->close(); libxml_clear_errors(); libxml_use_internal_errors($prev);
    }
}

// Любой источник → квартиры по одной. Пропуски, повторы и чужие города не отдаются, а считаются в $meta
// (format, skipped, reasons [причина → сколько], other_city, cities [город или адрес → сколько], у таблиц — sheets, cols, unknown).
function pn_feed_meta(): stdClass {
    return (object) ['format' => '', 'skipped' => 0, 'reasons' => [], 'other_city' => 0, 'cities' => [], 'sheets' => [], 'cols' => [], 'unknown' => []];
}
function pn_feed_all(string $file, ?stdClass $meta = null, bool $onlyEkb = false): Generator {
    $meta ??= pn_feed_meta();
    $meta->format = pn_feed_detect($file);
    $it = match ($meta->format) {
        'yandex' => pn_feed_iter($file),
        'avito' => pn_feed_xml_iter($file, 'ads', 'ad', 'pn_feed_map_avito'),
        'cian' => pn_feed_xml_iter($file, 'feed', 'object', 'pn_feed_map_cian', true),
        'xlsx' => pn_feed_table_iter(pn_feed_xlsx_rows($file), $meta),
        default => pn_feed_table_iter(pn_feed_csv_rows($file), $meta),
    };
    $seen = [];
    foreach ($it as $o) {
        $why = $o === null ? 'не квартира на продажу или нет цены, площади, этажа' : ($o['_skip'] ?? null);
        if ($why === null && isset($seen[$o['ext']])) $why = 'повтор ID';
        if ($why !== null) { $meta->skipped++; $meta->reasons[$why] = ($meta->reasons[$why] ?? 0) + 1; continue; }
        if ($onlyEkb && pn_feed_city($o) === false) {
            $meta->other_city++;
            $k = (string) ($o['city'] ?? '') ?: (mb_strimwidth((string) ($o['address'] ?? ''), 0, 70, '…') ?: 'без адреса');
            if (count($meta->cities) < 40 || isset($meta->cities[$k])) $meta->cities[$k] = ($meta->cities[$k] ?? 0) + 1;
            continue;
        }
        $seen[$o['ext']] = true;
        yield $o;
    }
}
// «нет цены — 3, повтор ID — 2» — частые причины пропуска для статуса и проверки.
function pn_feed_reasons_text(array $reasons, int $top = 3): string {
    arsort($reasons);
    $out = []; foreach (array_slice($reasons, 0, $top, true) as $k => $n) $out[] = "$k — $n";
    return implode(', ', $out) . (count($reasons) > $top ? ' и др.' : '');
}

// Ссылка на Google Таблицу «для просмотра» → выгрузка листа в CSV (таблица должна быть открыта по ссылке).
function pn_feed_source_url(string $url): string {
    if (!str_starts_with($url, 'https://docs.google.com/spreadsheets/') || preg_match('/[?&](output|format)=(csv|xlsx)/', $url)) return $url;
    $gid = preg_match('/[#&?]gid=(\d+)/', $url, $g) ? '&gid=' . $g[1] : '';
    if (preg_match('~^https://docs\.google\.com/spreadsheets/d/e/([\w-]+)/pub~', $url, $m)) return "https://docs.google.com/spreadsheets/d/e/{$m[1]}/pub?output=csv$gid";   // «Опубликовать в интернете»
    if (preg_match('~^https://docs\.google\.com/spreadsheets/d/([\w-]{20,})~', $url, $m)) return "https://docs.google.com/spreadsheets/d/{$m[1]}/export?format=csv$gid";
    return $url;
}

// Файл выгрузки, загруженный в админке: только .xml, .csv, .xlsx, .txt, до 100 МБ; хранится вне сайта под случайным именем.
const PN_FEED_UPLOAD_EXT = ['xml', 'csv', 'xlsx', 'txt'];
function pn_feed_store_upload(string $tmp, string $orig): string {
    $ext = strtolower(pathinfo($orig, PATHINFO_EXTENSION));
    if ($ext === 'xls') throw new InvalidArgumentException('старый формат Excel (.xls) — сохраните как .xlsx или CSV');
    if (!in_array($ext, PN_FEED_UPLOAD_EXT, true)) throw new InvalidArgumentException('подходят файлы .xml, .csv и .xlsx');
    if (!is_file($tmp) || filesize($tmp) === 0) throw new InvalidArgumentException('файл пустой');
    if (filesize($tmp) > 100 * 1024 * 1024) throw new InvalidArgumentException('файл больше 100 МБ');
    $dir = pn_private_dir() . '/feeds';
    if (!is_dir($dir)) @mkdir($dir, 0700, true);
    $name = 'feeds/' . bin2hex(random_bytes(10)) . '.' . $ext;
    if (!@copy($tmp, pn_private_dir() . '/' . $name)) throw new InvalidArgumentException('не удалось сохранить файл');
    return $name;
}
// «840 КБ», «12,4 МБ» — размер файла для людей.
function pn_file_size(int $b): string {
    return $b < 1048576 ? max(1, (int) round($b / 1024)) . ' КБ' : number_format($b / 1048576, 1, ',', ' ') . ' МБ';
}
function pn_feed_file_path(?string $name): ?string {
    if (!$name || !preg_match('~^feeds/[a-f0-9]{20}\.(xml|csv|xlsx|txt)$~', $name)) return null;
    $p = pn_private_dir() . '/' . $name;
    return is_file($p) ? $p : null;
}

// Шаблон таблицы для застройщиков и риелторов: CSV, «;», UTF-8 с BOM — Excel открывает по-русски.
function pn_feed_template_csv(): string {
    $rows = [
        ['ID', 'ЖК', 'Дом', 'Номер квартиры', 'Комнат', 'Площадь', 'Кухня', 'Этаж', 'Этажей', 'Цена', 'Отделка', 'Срок сдачи', 'Адрес', 'Район', 'Застройщик', 'Статус', 'Планировка', 'Фото', 'Описание'],
        ['A-101', 'Северный квартал', '1', '101', '2', '58,4', '11,2', '7', '17', '7450000', 'Чистовая', 'II кв. 2027', 'Екатеринбург, ул. Примерная, 10', 'Академический', 'ООО «СЗ Пример»', 'Свободна', 'https://…/plan-101.jpg', 'https://…/house-1.jpg | https://…/house-2.jpg', 'Окна во двор'],
        ['A-102', 'Северный квартал', '1', '102', 'студия', '25,1', '', '3', '17', '4200000', 'Без отделки', 'Сдан', 'Екатеринбург, ул. Примерная, 10', 'Академический', 'ООО «СЗ Пример»', 'Свободна', '', '', ''],
    ];
    $h = fopen('php://temp', 'w+');
    foreach ($rows as $r) fputcsv($h, $r, ';', '"', '');
    rewind($h); $csv = stream_get_contents($h); fclose($h);
    return "\xEF\xBB\xBF" . str_replace("\n", "\r\n", $csv);
}
