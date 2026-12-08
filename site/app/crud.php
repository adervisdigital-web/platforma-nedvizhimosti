<?php
// Разделы админки на общем механизме: список с поиском, форма, сохранение, удаление, публикация, копия.
function pn_entities(): array {
    static $cache = null;
    if ($cache !== null && empty($GLOBALS['PN_ENT_RESET'])) return $cache;
    $GLOBALS['PN_ENT_RESET'] = false;
    $complexes = fn() => array_column(pn_db()->query('select id, name from complexes order by name')->fetchAll(), 'name', 'id');
    $developers = fn() => array_column(pn_db()->query('select id, name from developers order by name')->fetchAll(), 'name', 'id');
    return $cache = [
        'apartments' => ['title' => 'Квартиры', 'one' => 'квартира', 'table' => 'apartments', 'publish' => true, 'copy' => true,
            'search' => ['a.address', 'c.name', 'a.district'],
            'list_sql' => 'select a.*, c.name as complex from apartments a left join complexes c on c.id = a.complex_id',
            'cols' => ['photo' => '', 'id' => '№', 'complex' => 'ЖК / адрес', 'rooms' => 'Комн.', 'area' => 'м²', 'price' => 'Цена', 'published' => 'На сайте'],
            'fields' => [
                'market' => ['sec' => 'Где', 'label' => 'Рынок', 'type' => 'select', 'req' => true, 'opts' => ['new' => 'Новостройка', 'secondary' => 'Вторичка']],
                'complex_id' => ['label' => 'ЖК', 'type' => 'select', 'opts' => $complexes()],
                'address' => ['label' => 'Адрес (для вторички)', 'type' => 'text'],
                'district' => ['label' => 'Район (если не как у ЖК)', 'type' => 'text'],
                'rooms' => ['sec' => 'Квартира', 'label' => 'Комнат (0 — студия)', 'type' => 'int', 'req' => true, 'min' => 0, 'max' => 9],
                'area' => ['label' => 'Площадь, м²', 'type' => 'number', 'req' => 'Укажите площадь', 'min' => 5, 'max' => 1000],
                'living_area' => ['label' => 'Жилая, м²', 'type' => 'number', 'min' => 1, 'max' => 1000],
                'kitchen_area' => ['label' => 'Кухня, м²', 'type' => 'number', 'min' => 1, 'max' => 200, 'hint' => 'Пусто — у студии кухня в комнате'],
                'floor' => ['label' => 'Этаж', 'type' => 'int', 'req' => true, 'min' => -2, 'max' => 120],
                'floors' => ['label' => 'Этажей в доме (0 — неизвестно)', 'type' => 'int', 'req' => true, 'min' => 0, 'max' => 120],
                'ceiling' => ['label' => 'Потолки, м', 'type' => 'number', 'min' => 2, 'max' => 6],
                'bathroom' => ['label' => 'Санузел', 'type' => 'select', 'opts' => ['совмещённый' => 'Совмещённый', 'раздельный' => 'Раздельный', 'два санузла' => 'Два санузла']],
                'balcony' => ['label' => 'Балкон', 'type' => 'select', 'opts' => ['нет' => 'Нет', 'балкон' => 'Балкон', 'лоджия' => 'Лоджия', 'два балкона' => 'Два балкона', 'терраса' => 'Терраса']],
                'view' => ['label' => 'Окна выходят', 'type' => 'text', 'hint' => 'Например: «во двор», «на парк», «на две стороны»'],
                'price' => ['sec' => 'Цена и отделка', 'label' => 'Цена, ₽', 'type' => 'number', 'req' => 'Укажите цену', 'min' => 1],
                'discount_pct' => ['label' => 'Скидка, %', 'type' => 'int', 'min' => 0, 'max' => 90],
                'finish' => ['label' => 'Отделка', 'type' => 'select', 'req' => true, 'opts' => ['with' => 'С отделкой', 'without' => 'Без отделки']],
                'finish_label' => ['label' => 'Подпись отделки (необязательно)', 'type' => 'text'],
                'house_status' => ['sec' => 'Дом', 'label' => 'Статус дома', 'type' => 'text', 'req' => true, 'hint' => 'Например: «Дом сдан» или «Сдача — II кв. 2027»'],
                'due' => ['label' => 'Срок сдачи ГГГГММ (0 — сдан)', 'type' => 'int', 'min' => 0, 'max' => 209912],
                'special' => ['label' => 'Спецпредложение', 'type' => 'bool'],
                'description' => ['sec' => 'Описание и фото', 'label' => 'Описание', 'type' => 'textarea', 'wide' => true],
                'photos' => ['label' => 'Фото (первое — обложка)', 'type' => 'photos', 'wide' => true],
                'plans' => ['sec' => 'Планировка', 'label' => 'Картинка планировки от застройщика или из объявления', 'type' => 'photos', 'wide' => true],
                'published' => ['label' => 'Опубликовать на сайте', 'type' => 'bool'],
            ]],
        'complexes' => ['title' => 'ЖК', 'one' => 'ЖК', 'table' => 'complexes', 'search' => ['c.name', 'c.district'],
            'list_sql' => 'select c.*, d.name as developer from complexes c left join developers d on d.id = c.developer_id',
            'cols' => ['photo' => '', 'name' => 'Название', 'district' => 'Район', 'developer' => 'Застройщик'],
            'used_by' => ['apartments', 'complex_id', 'В этом ЖК есть квартиры — сначала перенесите или удалите их'],
            'fields' => [
                'name' => ['sec' => 'ЖК', 'label' => 'Название', 'type' => 'text', 'req' => true],
                'district' => ['label' => 'Район', 'type' => 'text', 'req' => true],
                'developer_id' => ['label' => 'Застройщик', 'type' => 'select', 'opts' => $developers()],
                'address' => ['label' => 'Адрес', 'type' => 'text'],
                'lat' => ['sec' => 'Точка на карте', 'hint' => 'Правый клик на Яндекс.Картах → «Что здесь?» → первое число', 'label' => 'Широта', 'type' => 'number'], 'lng' => ['label' => 'Долгота', 'type' => 'number'],
                'description' => ['sec' => 'Страница ЖК', 'label' => 'Описание (абзацы через пустую строку)', 'type' => 'textarea', 'wide' => true],
                'checks' => ['label' => 'Что проверили (по строке)', 'type' => 'lines', 'wide' => true],
                'photos' => ['label' => 'Фото', 'type' => 'photos', 'wide' => true],
            ]],
        'progress' => ['title' => 'Ход стройки', 'one' => 'отчёт о стройке', 'table' => 'complex_progress', 'publish' => true, 'search' => ['c.name', 'p.note'],
            'list_sql' => 'select p.*, c.name as complex from complex_progress p left join complexes c on c.id = p.complex_id', 'order' => 'p.period desc, p.id desc',
            'cols' => ['photo' => '', 'complex' => 'ЖК', 'period' => 'Месяц', 'published' => 'На сайте'],
            'intro' => 'Отчёт за месяц: что сделано на стройке и свежие фото. Опубликованные отчёты видны на странице ЖК (раздел «Ход строительства»), '
                . 'а клиенты, у которых квартира этого ЖК в избранном, получают уведомление о новых фото.',
            'fields' => [
                'complex_id' => ['sec' => 'Отчёт', 'label' => 'ЖК', 'type' => 'select', 'req' => 'Выберите ЖК', 'opts' => $complexes()],
                'period' => ['label' => 'Месяц', 'type' => 'select', 'req' => 'Выберите месяц', 'opts' => pn_progress_periods(pn_now())],
                'note' => ['label' => 'Что сделано (пара предложений)', 'type' => 'textarea', 'wide' => true, 'hint' => 'Например: «Возвели каркас до 12 этажа, начали фасад»'],
                'photos' => ['sec' => 'Фото', 'label' => 'Фото стройки (первое — обложка)', 'type' => 'photos', 'wide' => true, 'req' => 'Добавьте хотя бы одно фото'],
                'published' => ['label' => 'Опубликовать на странице ЖК', 'type' => 'bool'],
            ]],
        'articles' => ['title' => 'Статьи', 'one' => 'статья', 'table' => 'articles', 'publish' => true, 'search' => ['a.title', 'a.body'],
            'list_sql' => 'select a.* from articles a', 'order' => 'sort, id', 'cols' => ['title' => 'Заголовок', 'published' => 'На сайте'],
            'intro' => 'Статьи для поиска — раздел /stati/ (в подвале сайта появляется ссылка, когда опубликована хотя бы одна). Черновики подготовлены — '
                . 'проверьте факты и отметьте «Опубликовать». Разметка текста: «## » — подзаголовок, «- » или «1. » — пункт списка, **жирный**, '
                . '[текст ссылки](/kvartiry/) — ссылка на страницу сайта, [текст](https://…) — на другой сайт. Абзацы — через пустую строку.',
            'fields' => [
                'title' => ['sec' => 'Статья', 'label' => 'Заголовок', 'type' => 'text', 'req' => true],
                'slug' => ['label' => 'Адрес (латиницей)', 'type' => 'text', 'hint' => 'Пусто — из заголовка. После публикации лучше не менять: ссылки из поиска перестанут работать'],
                'lead' => ['label' => 'Вступление (1–2 предложения, оно же описание для поиска)', 'type' => 'textarea', 'wide' => true],
                'body' => ['sec' => 'Текст', 'label' => 'Текст статьи', 'type' => 'textarea', 'wide' => true, 'req' => true],
                'cover' => ['sec' => 'Показ', 'label' => 'Обложка: имя фото (например, keys)', 'type' => 'text'],
                'sort' => ['label' => 'Порядок', 'type' => 'int'],
                'published' => ['label' => 'Опубликовать на сайте', 'type' => 'bool'],
            ]],
        'districts' => ['title' => 'Районы', 'one' => 'описание района', 'table' => 'districts', 'publish' => true, 'search' => ['r.name', 'r.body'],
            'list_sql' => 'select r.* from districts r', 'order' => 'name', 'cols' => ['name' => 'Район', 'published' => 'На сайте'],
            'intro' => 'Описание показывается на странице «Квартиры в районе …» под списком квартир (блок «О районе»), когда отмечено «Опубликовать». '
                . 'Черновики подготовлены по открытым сведениям — проверьте факты (улицы, транспорт, годы застройки) и отметьте «Опубликовать». '
                . 'Название района — ровно как в карточках квартир. Разметка: «## » — подзаголовок, «- » — пункт списка, абзацы через пустую строку. '
                . 'Цены и количество квартир не пишите — страница считает их сама.',
            'fields' => [
                'name' => ['sec' => 'Район', 'label' => 'Название (как в карточках квартир)', 'type' => 'text', 'req' => true],
                'body' => ['label' => 'Описание', 'type' => 'textarea', 'wide' => true, 'req' => true],
                'published' => ['label' => 'Опубликовать на сайте', 'type' => 'bool'],
            ]],
        'developers' => ['title' => 'Застройщики', 'one' => 'застройщик', 'table' => 'developers', 'search' => ['d.name'],
            'list_sql' => 'select d.* from developers d', 'cols' => ['name' => 'Название', 'site' => 'Сайт', 'verified' => 'Проверен'],
            'fields' => [
                'name' => ['label' => 'Название', 'type' => 'text', 'req' => true], 'site' => ['label' => 'Сайт', 'type' => 'text'],
                'verified' => ['label' => 'Проверен', 'type' => 'bool'],
            ]],
        'feeds' => ['title' => 'Выгрузки', 'one' => 'выгрузка', 'table' => 'feeds', 'search' => ['f.name', 'f.url'],
            'actions' => ['check' => ['Проверить без загрузки', ''], 'run' => 'Загрузить сейчас'],
            'list_sql' => "select f.*, (select count(*) from apartments a where a.feed_id = f.id and a.feed_state = 'active') as n_active,
                (select count(*) from apartments a where a.feed_id = f.id and a.feed_state = 'active' and a.published = 1) as n_pub from feeds f",
            'cols' => ['name' => 'Название', 'format' => 'Формат', 'n_active' => 'В фиде', 'n_pub' => 'На сайте', 'last_status' => 'Последняя загрузка'],
            'intro' => 'Квартиры от застройщиков-партнёров и агентств: XML-фиды Яндекс.Недвижимости (в том числе «База.ПРО» Н-маркет), Авито и Циана, '
                . 'а также таблицы CSV и Excel — прайс, шахматка или Google Таблица. Можно дать ссылку (сайт будет забирать выгрузку раз в сутки) или загрузить файл. '
                . 'Новые квартиры добавляются, цены обновляются, проданные снимаются. Описание, спецпредложение, скидку и фото, которые вы поменяли сами, загрузка не трогает.',
            'intro_link' => ['/admin/feeds/shablon', 'Скачать шаблон таблицы (CSV, открывается в Excel)'],
            'fields' => [
                'name' => ['sec' => 'Выгрузка', 'label' => 'Название', 'type' => 'text', 'req' => true, 'hint' => 'Например: «Брусника» или «Н-маркет, Екатеринбург»'],
                'url' => ['label' => 'Ссылка на фид или таблицу', 'type' => 'url', 'wide' => true,
                    'hint' => 'XML Яндекс.Недвижимости, Авито или Циана; CSV или Excel по прямой ссылке; Google Таблица — с доступом «Все, у кого есть ссылка». Если есть ссылка, файл ниже не используется'],
                'file' => ['label' => 'Или файл', 'type' => 'file', 'wide' => true, 'accept' => '.xml,.csv,.xlsx,.txt', 'store' => 'pn_feed_store_upload', 'path' => 'pn_feed_file_path',
                    'hint' => 'XML, CSV или Excel (.xlsx) до 100 МБ. Старый .xls сохраните как .xlsx. Новый файл заменяет прежний',
                    'link' => ['/admin/feeds/shablon', 'Шаблон таблицы']],
                'developer_id' => ['label' => 'Застройщик (если это выгрузка одного застройщика)', 'type' => 'select', 'opts' => $developers(),
                    'hint' => 'Пусто — застройщик берётся из выгрузки (колонка «Застройщик», справочник Авито, описание квартир)'],
                'only_ekb' => ['sec' => 'Показ на сайте', 'label' => 'Только квартиры в Екатеринбурге', 'type' => 'bool',
                    'hint' => 'Квартиры из области и других городов не загружаются — их число видно в статусе загрузки'],
                'only_verified' => ['label' => 'Показывать только квартиры проверенных застройщиков', 'type' => 'bool',
                    'hint' => 'Отметка «Проверен» — в разделе «Застройщики». Остальные квартиры загружаются, но скрыты'],
                'enabled' => ['label' => 'Загружать каждый день', 'type' => 'bool', 'hint' => 'Если выключить, квартиры этой выгрузки снимаются с сайта'],
            ]],
        'houses' => ['title' => 'Дома', 'one' => 'проект дома', 'table' => 'houses', 'publish' => true, 'search' => ['h.line', 'h.motto'],
            'list_sql' => 'select h.* from houses h', 'order' => 'sort, id',
            'cols' => ['photo' => '', 'line' => 'Линейка', 'number' => 'Номер', 'area' => 'м²', 'published' => 'На сайте'],
            'fields' => [
                'line' => ['sec' => 'Проект', 'label' => 'Линейка', 'type' => 'text', 'req' => true, 'hint' => 'Северный Урал / Южный Урал / Средний Урал'],
                'number' => ['label' => 'Номер (обычно = площадь)', 'type' => 'int', 'req' => true, 'min' => 1],
                'area' => ['label' => 'Площадь, м²', 'type' => 'number', 'min' => 10],
                'motto' => ['label' => 'Девиз', 'type' => 'text'], 'color' => ['label' => 'Цвет линейки (#HEX)', 'type' => 'text'],
                'floors' => ['sec' => 'Характеристики и цена', 'label' => 'Этажей', 'type' => 'int', 'min' => 1, 'max' => 4], 'rooms' => ['label' => 'Комнаты', 'type' => 'text'],
                'ceiling' => ['label' => 'Потолки', 'type' => 'text'], 'price_from' => ['label' => 'Цена от, ₽', 'type' => 'number', 'min' => 1],
                'sort' => ['label' => 'Порядок показа', 'type' => 'int'],
                'features' => ['sec' => 'Тексты', 'label' => 'Особенности (по строке)', 'type' => 'lines', 'wide' => true],
                'idea' => ['label' => 'Идея', 'type' => 'textarea', 'wide' => true],
                'text' => ['label' => 'Текст (абзацы через пустую строку)', 'type' => 'paras', 'wide' => true],
                'photos' => ['sec' => 'Фото и планировки', 'label' => 'Фото', 'type' => 'photos', 'wide' => true],
                'plans' => ['label' => 'Планировки: «подпись | фото» по строке', 'type' => 'pairs', 'wide' => true,
                    'hint' => 'Фото планировки сначала загрузите в «Фото», затем перенесите его имя сюда и удалите из фото'],
                'published' => ['label' => 'Опубликовать на сайте', 'type' => 'bool'],
            ]],
        'reviews' => ['title' => 'Отзывы', 'one' => 'отзыв', 'table' => 'reviews', 'publish' => true, 'search' => ['r.name', 'r.text'],
            'list_sql' => 'select r.* from reviews r', 'order' => 'sort, id',
            'cols' => ['name' => 'Имя', 'about' => 'О чём', 'is_demo' => 'Демо', 'published' => 'На сайте'],
            'fields' => [
                'name' => ['sec' => 'Автор', 'label' => 'Имя', 'type' => 'text', 'req' => true], 'about' => ['label' => 'Подпись (что купили)', 'type' => 'text'],
                'tag' => ['label' => 'Метка на фото', 'type' => 'select', 'opts' => ['Новостройка' => 'Новостройка', 'Вторичка' => 'Вторичка', 'Ремонт' => 'Ремонт', 'Дом' => 'Дом']],
                'topic' => ['label' => 'Тема', 'type' => 'select', 'opts' => ['apartment' => 'Квартира', 'house' => 'Дом', 'renovation' => 'Ремонт']],
                'rating' => ['label' => 'Оценка', 'type' => 'int', 'min' => 1, 'max' => 5], 'sort' => ['label' => 'Порядок', 'type' => 'int'],
                'text' => ['sec' => 'Отзыв', 'label' => 'Текст отзыва', 'type' => 'textarea', 'req' => true, 'wide' => true],
                'photo' => ['label' => 'Фото (имя)', 'type' => 'text'],
                'is_demo' => ['sec' => 'Показ', 'label' => 'Демо-отзыв (на боевом сайте скрыт)', 'type' => 'bool'], 'allow_publish' => ['label' => 'Клиент разрешил публикацию (без галочки на сайт не выйдет)', 'type' => 'bool'], 'published' => ['label' => 'Показывать', 'type' => 'bool'],
            ]],
    ];
}

function pn_crud_row(string $table, int $id): ?array {
    $st = pn_db()->prepare("select * from $table where id = ?"); $st->execute([$id]); return $st->fetch() ?: null;
}
// Строка из базы → значения для формы (JSON-поля разворачиваются в текст).
function pn_crud_formvals(array $fields, array $row): array {
    $v = [];
    foreach ($fields as $n => $f) {
        $x = $row[$n] ?? null;
        $dec = is_string($x) && in_array($f['type'], ['lines', 'paras', 'pairs', 'photos'], true) ? (json_decode($x, true) ?? []) : $x;
        $v[$n] = match ($f['type']) {
            'lines' => implode("\n", (array) $dec), 'paras' => implode("\n\n", (array) $dec),
            'pairs' => implode("\n", array_map(fn($p) => implode(' | ', (array) $p), (array) $dec)), 'photos' => (array) $dec,
            'number' => $x === null ? '' : (abs((float) $x) >= 10000 ? number_format((float) $x, 0, ',', ' ') : str_replace('.', ',', (string) pn_num($x))), default => $x ?? '',
        };
    }
    return $v;
}
function pn_crud_dbvals(array $fields, array $data): array {
    $o = [];
    foreach ($data as $n => $v) $o[$n] = in_array($fields[$n]['type'] ?? '', ['lines', 'paras', 'pairs', 'photos'], true) ? pn_json_enc($v) : $v;
    return $o;
}

// Служебные поля при сохранении: slug, code, updated_at.
function pn_crud_derive(string $ent, array $d, ?int $id): array {
    $db = pn_db();
    if ($ent === 'apartments') {
        $where = $d['complex_id'] ? (string) $db->query('select name from complexes where id = ' . (int) $d['complex_id'])->fetchColumn() : (string) $d['address'];
        $d['slug_base'] = pn_slug($where);
        $d['updated_at'] = date('Y-m-d H:i:s');
    }
    if ($ent === 'complexes') $d['slug'] = pn_slug((string) $d['name']);
    if ($ent === 'districts') { $d['name'] = trim((string) $d['name']); $d['updated_at'] = gmdate('Y-m-d H:i:s'); }
    if ($ent === 'articles') { $d['slug'] = pn_slug(trim((string) ($d['slug'] ?? '')) ?: (string) $d['title']); $d['updated_at'] = gmdate('Y-m-d H:i:s'); $d['sort'] = (int) ($d['sort'] ?? 0); }
    if ($ent === 'houses') { $d['slug'] = pn_slug($d['line'] . ' ' . $d['number']); if ($id === null) $d['code'] = 'h' . $d['number']; }
    return $d;
}

function pn_crud_save(string $ent, array $data, ?int $id): int {
    $E = pn_entities()[$ent]; $db = pn_db(); $t = $E['table'];
    $vals = pn_crud_dbvals($E['fields'], pn_crud_derive($ent, $data, $id));
    $slugBase = $vals['slug_base'] ?? null; unset($vals['slug_base']);
    if ($ent === 'houses' && $id === null) {           // код дома уникален: h235, h235-2…
        $code = $vals['code']; $k = 2; while ($db->query('select 1 from houses where code = ' . $db->quote($vals['code']))->fetchColumn()) $vals['code'] = $code . '-' . $k++;
    }
    if ($id === null) {
        if ($ent === 'apartments') $vals['slug'] = 'tmp-' . bin2hex(random_bytes(6));
        $cols = array_keys($vals);
        $db->prepare("insert into $t(" . implode(',', $cols) . ') values (' . implode(',', array_fill(0, count($cols), '?')) . ')')->execute(array_values($vals));
        $id = (int) $db->lastInsertId();
        audit('create', $t, $id, $data);
    } else {
        $old = pn_crud_row($t, $id);
        $set = implode(',', array_map(fn($c) => "$c = ?", array_keys($vals)));
        $db->prepare("update $t set $set where id = ?")->execute([...array_values($vals), $id]);
        $diff = []; foreach ($vals as $c => $v) if (($old[$c] ?? null) != $v) $diff[$c] = [$old[$c] ?? null, $v];
        audit('update', $t, $id, $diff);
    }
    $old = $old ?? null;
    if ($slugBase !== null && ($old['source'] ?? 'manual') !== 'feed') $db->prepare('update apartments set slug = ? where id = ?')->execute(["$id-$slugBase", $id]);
    if ($ent === 'apartments' && ($old['source'] ?? '') === 'feed') {          // менеджер правил квартиру из фида: его публикация и фото важнее загрузки
        $own = ($old['photos'] ?? '[]') !== ($vals['photos'] ?? '[]') || ($old['plans'] ?? '[]') !== ($vals['plans'] ?? '[]');
        $man = (int) ($old['published'] ?? 0) !== (int) ($vals['published'] ?? 0);
        if ($own || $man) $db->prepare('update apartments set feed_own_media = max(feed_own_media, ?), feed_manual = max(feed_manual, ?), feed_stale_hid = feed_stale_hid * (1 - ?) where id = ?')->execute([(int) $own, (int) $man, (int) $man, $id]);   // сам включил/снял — его решение важнее возврата после сбоя выгрузки
    }
    // файл выгрузки заменили или убрали — прежний удаляем
    if ($ent === 'feeds' && ($old['file'] ?? null) && ($old['file'] ?? null) !== ($vals['file'] ?? null) && ($p = pn_feed_file_path($old['file']))) @unlink($p);
    if (in_array($ent, ['developers', 'feeds'], true)) pn_feed_visibility();
    return $id;
}

// Псевдоним главной таблицы запроса списка («from feeds f» → f) — для сортировки по умолчанию. Берётся «from» вне скобок:
// у выгрузок в списке есть подзапрос «(select count(*) from apartments a …)», и первый «from» вёл к чужой таблице (страница падала).
function pn_sql_main_alias(string $sql): string {
    $depth = 0; $n = strlen($sql);
    for ($i = 0; $i < $n; $i++) {
        $ch = $sql[$i];
        if ($ch === '(') $depth++; elseif ($ch === ')') $depth--;
        elseif ($depth === 0 && preg_match('~\G\sfrom\s+\S+(?:\s+(?:as\s+)?(\w+))?~iA', $sql, $m, 0, $i))
            return isset($m[1]) && !in_array(strtolower($m[1]), ['where', 'order', 'left', 'inner', 'join', 'group', 'limit'], true) ? $m[1] : '';
    }
    return '';
}
function pn_crud(string $ent, string $method, string $sub, array $post, array $files, array $u): array {
    $E = pn_entities()[$ent]; $t = $E['table']; $db = pn_db(); $base = "/admin/$ent";
    if ($ent === 'feeds' && $sub === 'shablon')
        return [200, ['Content-Type' => 'text/csv; charset=utf-8', 'Content-Disposition' => 'attachment; filename="shablon-kvartiry.csv"'], pn_feed_template_csv()];
    $id = ctype_digit($sub) ? (int) $sub : null;
    if ($sub !== '' && $sub !== 'new' && $id === null) throw new PnHttp(404, [], 'Нет такой записи');
    $row = $id ? pn_crud_row($t, $id) : null;
    if ($id && !$row) throw new PnHttp(404, [], 'Запись не найдена — возможно, её уже удалили');
    $do = $post['do'] ?? '';
    if ($method === 'POST' && $id && in_array($do, ['publish', 'unpublish'], true) && !empty($E['publish'])) {
        $db->prepare("update $t set published = ? where id = ?")->execute([$do === 'publish' ? 1 : 0, $id]); audit($do, $t, $id);
        if ($ent === 'apartments' && ($row['source'] ?? '') === 'feed') $db->prepare('update apartments set feed_manual = 1, feed_stale_hid = 0 where id = ?')->execute([$id]);
        return pn_redirect("$base/$id", $do === 'publish' ? 'Опубликовано на сайте' : 'Снято с сайта');
    }
    if ($method === 'POST' && $id && $ent === 'feeds' && $do === 'run') {
        $s = pn_feed_import($id); $img = pn_feed_images(150, 20); audit('run', 'feeds', $id, $s);
        $st = pn_db()->prepare('select last_status from feeds where id = ?'); $st->execute([$id]);
        $rest = $img['left'] + $img['skipped'];
        return pn_redirect("$base/$id", pn_val($st) . ($rest || $img['err'] ? ". Картинки: скачано {$img['ok']}" . ($img['err'] ? ", не скачалось {$img['err']}" : '')
            . ($rest ? ", остальные ($rest) докачаются по расписанию" : '') : ''));
    }
    if ($method === 'POST' && $id && $ent === 'feeds' && $do === 'check') {
        $r = pn_feed_check($id); audit('check', 'feeds', $id, ['total' => $r['total'], 'error' => $r['error']]);
        return pn_admin_page('Проверка: ' . $row['name'], 'admin/feed_check', ['active' => $ent, 'R' => $r, 'id' => $id]);
    }
    if ($method === 'POST' && $id && $do === 'copy' && !empty($E['copy'])) {
        $data = $row; unset($data['id'], $data['created_at']); $data['published'] = 0; $data['slug'] = 'tmp-' . bin2hex(random_bytes(6)); $data['source'] = 'manual'; $data['external_id'] = null;
        $cols = array_keys($data);
        $db->prepare("insert into $t(" . implode(',', $cols) . ') values (' . implode(',', array_fill(0, count($cols), '?')) . ')')->execute(array_values($data));
        $nid = (int) $db->lastInsertId();
        $db->prepare("update $t set slug = ? where id = ?")->execute([$nid . substr($row['slug'], strlen((string) $id)), $nid]);
        audit('copy', $t, $nid, ['from' => $id]);
        return pn_redirect("$base/$nid", 'Копия создана — она не опубликована, проверьте и опубликуйте');
    }
    if ($method === 'POST' && $id && $do === 'delete') {
        if (!empty($E['used_by'])) {
            [$tb, $col, $msg] = $E['used_by'];
            $st = $db->prepare("select count(*) from $tb where $col = ?"); $st->execute([$id]);
            if ((int) pn_val($st) > 0) return pn_redirect("$base/$id", $msg);
        }
        $db->prepare("delete from $t where id = ?")->execute([$id]); audit('delete', $t, $id, $row);
        if ($ent === 'feeds' && ($p = pn_feed_file_path($row['file'] ?? null))) @unlink($p);
        return pn_redirect($base, 'Удалено');
    }
    if ($method === 'POST' && ($do === 'save' || $do === '')) {
        $r = $ent === 'apartments' ? forms_apartment($post, $files) : forms_parse($E['fields'], $post, $files, $row ?? []);
        if ($ent === 'feeds' && ($r['data']['url'] ?? '') === '' && empty($r['data']['file']) && !isset($r['errors']['url'], $r['errors']['file']))
            $r['errors']['url'] = 'Укажите ссылку на фид или таблицу — или загрузите файл';
        if (!$r['errors']) {
            try { $nid = pn_crud_save($ent, $r['data'], $id); return pn_redirect("$base/$nid", 'Сохранено'); }
            catch (PDOException $e) { $r['errors']['_'] = str_contains($e->getMessage(), 'UNIQUE') ? 'Такая запись уже есть (совпадает название)' : 'Не удалось сохранить: ' . $e->getMessage(); }
        }
        $vals = pn_crud_formvals($E['fields'], pn_crud_dbvals($E['fields'], $r['data']) + ($row ?? []));
        return pn_admin_page(($id ? 'Изменить: ' : 'Новый: ') . $E['one'], 'admin/form', ['active' => $ent, 'E' => $E, 'ent' => $ent, 'id' => $id, 'row' => $row,
            'vals' => $vals, 'errors' => $r['errors']]);
    }
    if ($sub === 'new' || $id) {
        $vals = $row ? pn_crud_formvals($E['fields'], $row) : array_map(fn($f) => $f['type'] === 'photos' ? [] : '', $E['fields']);
        if (!$row && $ent === 'complexes') $vals['checks'] = "Разрешение на строительство\nПроектная декларация, эскроу\nПрошлые дома сданы в срок\nНет банкротных дел";
        if (!$row && isset($E['fields']['published'])) $vals['published'] = 0;
        if (!$row && $ent === 'feeds') { $vals['only_verified'] = 1; $vals['enabled'] = 1; $vals['only_ekb'] = 1; }
        if (!$row && $ent === 'progress') $vals['period'] = array_key_first(pn_progress_periods(pn_now()));   // текущий месяц
        return pn_admin_page($row ? 'Изменить: ' . $E['one'] : 'Новый: ' . $E['one'], 'admin/form', ['active' => $ent, 'E' => $E, 'ent' => $ent, 'id' => $id,
            'row' => $row, 'vals' => $vals, 'errors' => []]);
    }
    // список
    $q = trim((string) ($_GET['q'] ?? '')); $alias = pn_sql_main_alias($E['list_sql']);
    $sql = $E['list_sql']; $args = [];
    if ($q !== '') { $sql .= ' where (' . implode(' or ', array_map(fn($c) => "pn_lower($c) like ?", $E['search'])) . ')'; $args = array_fill(0, count($E['search']), '%' . mb_strtolower($q) . '%'); }
    $pg = pn_admin_pager($db, $sql, $args, $q !== '' ? ['q' => $q] : []);
    $sql .= ' order by ' . ($E['order'] ?? ($alias !== '' ? "$alias." : '') . 'id desc') . $pg['limit'];
    $st = $db->prepare($sql); $st->execute($args);
    return pn_admin_page($E['title'], 'admin/list', ['active' => $ent, 'E' => $E, 'ent' => $ent, 'rows' => $st->fetchAll(), 'q' => $q, 'pg' => $pg]);
}

// Страницы длинных списков админки (фид Н-маркета — десятки тысяч квартир; заявки копятся месяцами): по PN_ADMIN_PER строк, ?p=N.
// $keep — параметры, которые ссылки страниц сохраняют (поиск, фильтр). Возвращает total, page, pages, limit (SQL), href(page).
const PN_ADMIN_PER = 100;
function pn_admin_pager(PDO $db, string $sql, array $args, array $keep): array {
    $c = $db->prepare("select count(*) from ($sql)"); $c->execute($args); $total = (int) $c->fetchColumn(); $c->closeCursor();
    $pages = max(1, (int) ceil($total / PN_ADMIN_PER));
    $page = min($pages, max(1, (int) ($_GET['p'] ?? 1)));
    $href = fn(int $p) => ($qs = http_build_query($keep + ($p > 1 ? ['p' => $p] : []))) === '' ? '' : '?' . $qs;
    return ['total' => $total, 'page' => $page, 'pages' => $pages, 'href' => $href, 'limit' => ' limit ' . PN_ADMIN_PER . ' offset ' . (($page - 1) * PN_ADMIN_PER)];
}

// Настройки: ключ → значение JSON в таблице settings.
function pn_settings_fields(): array {
    return [
        'phone' => ['sec' => 'Контакты', 'label' => 'Телефон на сайте', 'type' => 'text', 'req' => true], 'hours_from' => ['label' => 'На связи с', 'type' => 'text'],
        'hours_to' => ['label' => 'На связи до', 'type' => 'text'], 'legal' => ['label' => 'Юрлицо (подвал)', 'type' => 'text'],
        'legal_full' => ['label' => 'Оператор ПДн: ИП полностью', 'type' => 'text', 'hint' => 'В подвале и в политике ПДн. Пусто — «ИП Сафоев Шерзод Рустамович»'],
        'inn' => ['label' => 'ИНН', 'type' => 'text'], 'ogrnip' => ['label' => 'ОГРНИП', 'type' => 'text'],
        'domain' => ['label' => 'Домен', 'type' => 'text', 'hint' => 'Без https://. Кириллицу можно вписать как есть — для адресов сайт сам переведёт её в xn--… От него — ссылки в уведомлениях, вебхук Telegram, push и приложения. После смены: tg:webhook и push:keys --new (инструкция по хостингу)'], 'address' => ['label' => 'Адрес офиса (без города)', 'type' => 'text', 'hint' => 'Например: ул. Амундсена, 136 — в подвале, меню связи и для поисковиков'],
        'telegram' => ['label' => 'Telegram: ник или ссылка', 'type' => 'text', 'hint' => 'platfoma96 или https://t.me/…; пусто — кнопка ведёт в чат на сайте'],
        'max' => ['label' => 'MAX: ссылка или название канала', 'type' => 'text', 'hint' => 'Ссылка — кнопка откроет MAX; только название — подскажем, что искать'], 'warm_contour_from' => ['sec' => 'Цены и ипотека', 'label' => 'Тёплый контур от, ₽/м²', 'type' => 'int', 'min' => 1],
        'renovation_prices' => ['label' => 'Ремонт: базовый; комфорт; премиум, ₽/м²', 'type' => 'text'],
        'mortgage_programs' => ['label' => 'Ипотека: «название | ставка, % | лимит, млн ₽» по строке', 'type' => 'pairs', 'wide' => true,
            'hint' => 'Лимит — сумма кредита по льготной ставке; сверх неё калькулятор считает по рыночной. У рыночной лимит не нужен. У семейной ставка и лимит берутся по числу детей — ниже.'],
        'family_tiers' => ['label' => 'Семейная по числу детей: «детей | ставка, % | лимит, млн ₽»', 'type' => 'pairs', 'wide' => true,
            'hint' => 'Последняя строка действует и для большего числа детей (5 → «5 и больше»).'],
        'rates_date' => ['label' => 'Ставки актуальны на (ДД.ММ.ГГГГ)', 'type' => 'text', 'hint' => 'Показывается под калькуляторами. Обновляйте раз в месяц и после решений ЦБ.'],
        'realtor_fee' => ['sec' => 'Партнёрам (страницы «Риелторам» и «Застройщикам»)', 'label' => 'Вознаграждение риелтору', 'type' => 'text',
            'hint' => 'Например: «50 % комиссии застройщика» или «2 % от цены квартиры». Пусто — на сайте пометка [ВОЗНАГРАЖДЕНИЕ]'],
        'realtor_hold' => ['label' => 'Срок закрепления клиента', 'type' => 'text', 'hint' => 'Например: «90 дней»'],
        'realtor_payout' => ['label' => 'Когда выплата риелтору', 'type' => 'text', 'hint' => 'Например: «в течение 10 дней после оплаты застройщика»'],
        'dev_terms' => ['label' => 'Оплата для застройщиков', 'type' => 'text', 'hint' => 'Например: «только за проданные квартиры»'],
        'tg_token' => ['sec' => 'Заявки в Telegram', 'label' => 'Токен бота', 'type' => 'secret', 'hint' => 'Выдаёт BotFather в Telegram при создании бота'], 'tg_chat_id' => ['label' => 'Чат менеджеров (chat_id)', 'type' => 'text', 'hint' => is_array($g = pn_setting_get('tg_seen_group')) && trim((string) pn_setting_get('tg_chat_id')) === '' ? pn_tg_seen_hint($g)
            : 'Добавьте бота в группу менеджеров (в канал — администратором с правом «Публикация сообщений»); chat_id начинается с «-»'],
        'tg_alert_chat' => ['label' => 'Чат для сообщений о сбоях (chat_id)', 'type' => 'text',
            'hint' => 'Ваш личный чат с ботом или служебная группа (не канал заявок): ошибки сервера, остановившиеся задачи, заявки, не дошедшие до Telegram. Напишите боту /chatid — он пришлёт номер. Пусто — не присылаем'],
        'tg_bot_name' => ['sec' => 'Вход в личный кабинет', 'label' => 'Имя бота (без @)', 'type' => 'text', 'hint' => 'Тот же бот, что присылает заявки: клиенты подтверждают в нём номер. Имя видно в BotFather, например platforma96_bot'],
        'login_tg_quick' => ['label' => 'Быстрый вход: сразу после «Поделиться номером», без кода', 'type' => 'bool',
            'hint' => 'Не рекомендуем. Без кода мошенник может прислать человеку ссылку на бота и войти в его кабинет. По умолчанию бот присылает код, его вводят на сайте'],
        'review_enabled' => ['label' => 'Включить номер для проверяющих магазинов приложений', 'type' => 'bool'],
        'review_phone' => ['label' => 'Номер для проверяющих', 'type' => 'text', 'hint' => 'Только на время проверки в App Store и Google Play; под ним заведите демо-данные'],
        'review_code' => ['label' => 'Постоянный код для этого номера', 'type' => 'secret', 'hint' => '6 цифр'],
        'mail_to' => ['sec' => 'Заявки на почту', 'label' => 'Почта для заявок', 'type' => 'text'], 'smtp_host' => ['label' => 'SMTP-сервер (пусто — mail())', 'type' => 'text'],
        'smtp_port' => ['label' => 'SMTP-порт', 'type' => 'int'], 'smtp_user' => ['label' => 'SMTP-логин', 'type' => 'text'],
        'smtp_pass' => ['label' => 'SMTP-пароль', 'type' => 'secret'], 'smtp_from' => ['label' => 'Отправитель писем', 'type' => 'text'],
        'crm_enabled' => ['sec' => 'CRM', 'label' => 'Отправлять заявки в CRM', 'type' => 'bool'], 'crm_url' => ['label' => 'Адрес API CRM', 'type' => 'text'],
        'crm_token' => ['label' => 'Ключ API CRM', 'type' => 'secret'],
        'app_name' => ['sec' => 'Приложения (RuStore, Google Play, App Store)', 'label' => 'Название под иконкой', 'type' => 'text', 'hint' => 'Пусто — «Платформа». Меняется со следующей сборкой приложения'],
        'android_package' => ['label' => 'Android: имя пакета', 'type' => 'text', 'hint' => 'Например ru.platforma.kabinet. После публикации в магазине поменять нельзя — согласуйте до первой сборки'],
        'android_sha256' => ['label' => 'Android: отпечатки SHA-256 ключей подписи', 'type' => 'lines', 'hint' => 'По одному в строке: ключ загрузки (bubblewrap fingerprint) и ключ подписи Google Play (Play Console → «Целостность приложения»). Без них приложение откроется с адресной строкой'],
        'ios_bundle_id' => ['label' => 'iPhone: Bundle ID', 'type' => 'text', 'hint' => 'Как в App Store Connect, например ru.platforma.kabinet. После публикации не меняется'],
        'apns_team_id' => ['label' => 'Apple: Team ID', 'type' => 'text', 'hint' => '10 знаков — developer.apple.com → Membership'],
        'apns_key_id' => ['label' => 'Apple: Key ID ключа APNs', 'type' => 'text', 'hint' => 'Certificates, IDs & Profiles → Keys: ключ с включённым Apple Push Notifications service'],
        'apns_p8' => ['label' => 'Apple: ключ APNs (.p8)', 'type' => 'secret', 'hint' => 'Содержимое файла AuthKey_….p8 целиком, вместе с BEGIN/END PRIVATE KEY'],
        'apns_sandbox' => ['label' => 'APNs: песочница', 'type' => 'bool', 'hint' => 'Только для тестовых сборок из Xcode. TestFlight и App Store — без галочки'],
        'yandex_verification' => ['sec' => 'Поисковики', 'label' => 'Яндекс Вебмастер: код подтверждения', 'type' => 'text',
            'hint' => 'webmaster.yandex.ru → Добавить сайт → «Метатег»: вставьте код из content="…" или весь метатег'],
        'google_verification' => ['label' => 'Google Search Console: код подтверждения', 'type' => 'text',
            'hint' => 'search.google.com/search-console → «Префикс URL» → «Тег HTML»: код из content="…" или весь тег'],
        'metrika_id' => ['sec' => 'Аналитика', 'label' => 'Яндекс Метрика: номер счётчика', 'type' => 'text',
            'hint' => 'Только цифры, например 98765432. Пусто — Метрика выключена. Какие цели создать в Метрике — docs/МЕТРИКА.md'],
        'privacy_approved' => ['sec' => 'Политика ПДн', 'label' => 'Тексты политики и согласия проверены юристом (снять пометку «черновик»)', 'type' => 'bool'],
        'site_noindex' => ['sec' => 'Демо', 'label' => 'Скрыть сайт от поисковиков (до запуска)', 'type' => 'bool',
            'hint' => 'Пока стоит галочка, Яндекс и Google не берут страницы в поиск: robots.txt закрыт, у страниц пометка noindex. Снимите в день запуска'],
        'demo_data' => ['label' => 'Пометка «демо-данные» на сайте', 'type' => 'bool'], 'show_demo_reviews' => ['label' => 'Показывать демо-отзывы', 'type' => 'bool'],
    ];
}
function pn_admin_settings(string $method, string $sub, array $post, array $files, array $u): array {
    $F = pn_settings_fields(); $cur = Repo::settingsAll();
    $errors = [];
    if ($method === 'POST') {
        $r = forms_parse($F, $post, [], $cur); $d = $r['data']; $errors = $r['errors'];
        $nums = array_map(fn($x) => (int) forms_number($x), preg_split('/[;,\/]/u', (string) $d['renovation_prices']));
        if (count($nums) !== 3 || min($nums) <= 0) $errors['renovation_prices'] = 'Три цены через точку с запятой: 20000; 45000; 80000'; else $d['renovation_prices'] = $nums;
        $progs = array_values(array_filter($d['mortgage_programs'], fn($p) => $p[0] !== ''));
        if (!$progs || array_filter($progs, fn($p) => (forms_number($p[1]) ?? 0) <= 0 || forms_number($p[1]) > 50))
            $errors['mortgage_programs'] = 'Укажите ставку для каждой программы: «Семейная | 6» (больше 0 и не больше 50 %)';
        $d['mortgage_programs'] = array_map(fn($p) => ['name' => $p[0], 'rate' => pn_num(forms_number($p[1]))]
            + (isset($p[2]) && forms_number($p[2]) ? ['limit' => (int) round(forms_number($p[2]) * 1000000)] : []), $progs);
        $tiers = array_values(array_filter((array) ($d['family_tiers'] ?? []), fn($p) => trim((string) $p[0]) !== ''));
        if (array_filter($tiers, fn($p) => !ctype_digit(trim((string) $p[0])) || (forms_number($p[1] ?? '') ?? 0) <= 0 || (forms_number($p[2] ?? '') ?? 0) <= 0))
            $errors['family_tiers'] = 'По строке: «детей | ставка | лимит в млн», например «1 | 10 | 6»';
        $d['family_tiers'] = array_map(fn($p) => ['kids' => (int) $p[0], 'rate' => pn_num(forms_number($p[1] ?? '')), 'limit' => (int) round((forms_number($p[2] ?? '') ?? 0) * 1000000)], $tiers);
        $rd = trim((string) ($d['rates_date'] ?? ''));
        if ($rd !== '' && !preg_match('~^(\d\d)\.(\d\d)\.(\d{4})$~', $rd, $mm)) $errors['rates_date'] = 'Дата в виде 18.11.2026';
        $d['rates_date'] = $rd === '' ? null : (isset($mm) && $mm ? "$mm[3]-$mm[2]-$mm[1]" : $rd);
        $d['phone_tel'] = '+7' . substr(preg_replace('/\D/', '', $d['phone']), -10);
        foreach (['yandex_verification', 'google_verification'] as $vk) if (array_key_exists($vk, $d)) {   // код или весь метатег — берём content (pn_verification_norm)
            $v = pn_verification_norm((string) $d[$vk]);
            if ($v === null) $errors[$vk] = PN_VERIFICATION_BAD;
            $d[$vk] = $v ?? trim((string) $d[$vk]);
        }
        if (array_key_exists('metrika_id', $d)) {
            $d['metrika_id'] = (string) preg_replace('~\s+~u', '', (string) $d['metrika_id']);
            if ($d['metrika_id'] !== '' && !preg_match('~^\d{4,12}$~', $d['metrika_id'])) $errors['metrika_id'] = 'Номер счётчика — только цифры, например 98765432';
        }
        if (isset($d['tg_chat_id'])) $d['tg_chat_id'] = tg_chat_norm((string) $d['tg_chat_id']);   // «1005550000001» → «-1005550000001»
        if (isset($d['tg_alert_chat'])) $d['tg_alert_chat'] = tg_chat_norm((string) $d['tg_alert_chat']);
        if (!$errors) {
            $ins = pn_db()->prepare('insert into settings(key, value) values (?, ?) on conflict(key) do update set value = excluded.value');
            $diff = [];
            $secret = array_keys(array_filter(pn_settings_fields(), fn($f) => ($f['type'] ?? '') === 'secret'));   // ключ .p8, код проверяющих, пароли — в журнал «***»
            foreach ($d as $k => $v) { if (($cur[$k] ?? null) != $v) $diff[$k] = in_array($k, $secret, true) || str_contains($k, 'token') || str_contains($k, 'pass') ? '***' : $v; $ins->execute([$k, pn_json_enc($v)]); }
            audit('update', 'settings', null, $diff);
            return pn_redirect('/admin/settings', 'Настройки сохранены');
        }
        $cur = $d + $cur;
    }
    $vals = [];
    foreach ($F as $k => $f) $vals[$k] = match (true) {
        $k === 'renovation_prices' => is_array($cur[$k] ?? null) ? implode('; ', $cur[$k]) : (string) ($cur[$k] ?? ''),
        $k === 'mortgage_programs' => implode("\n", array_map(fn($p) => $p['name'] . ' | ' . str_replace('.', ',', (string) $p['rate'])
            . (!empty($p['limit']) ? ' | ' . str_replace('.', ',', (string) ($p['limit'] / 1000000)) : ''), (array) ($cur[$k] ?? []))),
        $k === 'family_tiers' => implode("\n", array_map(fn($p) => $p['kids'] . ' | ' . str_replace('.', ',', (string) $p['rate']) . ' | '
            . str_replace('.', ',', (string) ($p['limit'] / 1000000)), (array) ($cur[$k] ?? []))),
        $k === 'rates_date' => pn_rates_date_ru($cur),
        $f['type'] === 'lines' => is_array($cur[$k] ?? null) ? implode("\n", $cur[$k]) : (string) ($cur[$k] ?? ''),   // массив из базы → по строке, иначе «Array» и повторное сохранение затрёт отпечатки
        $f['type'] === 'secret' => '', default => $cur[$k] ?? '',
    };
    return pn_admin_page('Настройки', 'admin/form', ['active' => 'settings', 'E' => ['fields' => $F, 'one' => 'настройки'], 'ent' => 'settings', 'id' => null,
        'row' => null, 'vals' => $vals, 'errors' => $errors, 'secret_set' => array_map(fn($f) => true, array_filter($cur, fn($v, $k) => ($F[$k]['type'] ?? '') === 'secret' && $v !== '' && $v !== null, ARRAY_FILTER_USE_BOTH))]);
}
