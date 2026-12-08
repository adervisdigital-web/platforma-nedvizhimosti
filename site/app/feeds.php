<?php
// Загрузка квартир из выгрузок: XML-фиды Яндекс.Недвижимости (застройщики-партнёры, «База.ПРО» Н-маркет), Авито и Циана,
// таблицы CSV и Excel (прайсы, шахматки, Google Таблицы) — по ссылке или файлом из админки. Разбор форматов — feed_formats.php.
// Раз в сутки (cron: php site/app/cli.php feeds:run) или кнопкой в админке «Выгрузки»:
//   скачать фид → разобрать (потоково) → добавить/обновить квартиры, ЖК, застройщиков → пропавшие из фида снять с сайта
//   → показать только квартиры проверенных застройщиков → скачать к себе картинки (WebP) для квартир на сайте.
// Загрузка обновляет только «фидовые» поля (цена, площади, этаж, отделка, срок сдачи, адрес). Описание, спецпредложение,
// скидка, вид из окна, фото и публикация, которые менеджер поменял сам, остаются как есть.

const PN_FEED_MIN_INTERVAL = 20 * 3600;          // автозапуск одного фида — не чаще
const PN_FEED_RETRY_INTERVAL = 3 * 3600;         // после неудачной загрузки — снова через 3 часа
const PN_FEED_STALE_AFTER = 3 * 86400;           // не загружается 3 дня — квартиры выгрузки снимаются с сайта (pn_feed_stale_step)
const PN_FEED_BATCH = 500;                       // загрузка пишет квартиры порциями: каждая — короткая транзакция
const PN_FEED_BATCH_PAUSE = 30000;               // мкс между порциями — ждущие запросы сайта (заявки, вход) успевают записать своё
const PN_FEED_MAX_BYTES = 1024 * 1024 * 1024;     // фид до 1 ГБ
const PN_FEED_IMG_MAX_BYTES = 20 * 1024 * 1024;
const PN_FEED_IMG_TRIES = 3;
const PN_FEED_PLAN_TAGS = ['plan', 'floorplan'];
const PN_FEED_SKIP_PHOTO_TAGS = ['complexscheme'];

// Куда можно ходить по ссылкам из фидов (ссылки на картинки пишет чужой фид): только http(s), без логина в адресе,
// имя → только публичные IPv4. Частные, служебные, 100.64/10, 169.254 (метаданные облака), localhost — нет. IP закрепляется
// за запросом (CURLOPT_RESOLVE), поэтому DNS не подменит адрес между проверкой и скачиванием. В тестах — $GLOBALS['PN_RESOLVE'].
function pn_ip_public(string $ip): bool {
    if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) return false;
    $l = ip2long($ip);
    foreach ([['0.0.0.0', 8], ['100.64.0.0', 10], ['127.0.0.0', 8], ['169.254.0.0', 16], ['192.0.0.0', 24], ['198.18.0.0', 15], ['224.0.0.0', 3]] as [$net, $bits])
        if ((($l ^ ip2long($net)) & (-1 << (32 - $bits)) & 0xFFFFFFFF) === 0) return false;
    return true;
}
function pn_fetch_target(string $url): array {
    $bad = fn(string $m) => new InvalidArgumentException($m);
    if (!preg_match('~^(https?)://([^/?#]*)~i', $url, $m) || preg_match('~[\s\\\\]~', $url)) throw $bad('Адрес должен начинаться с http:// или https://');
    if (str_contains($m[2], '@')) throw $bad('Адрес с логином и паролем не принимается');
    $host = strtolower((string) parse_url($url, PHP_URL_HOST));
    if (str_ends_with($host, '.')) throw $bad('Адрес с точкой на конце не принимается');   // curl не применил бы к нему закреплённый IP
    if ($host === '' || str_contains($host, '[') || str_contains($host, ':')) throw $bad('Нужен адрес сайта (IPv6 и пустой адрес не принимаются)');
    if (preg_match('~(^|\.)(0x[0-9a-f]*|\d+)$~i', $host) && !filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) throw $bad('Непонятный адрес: ' . $host);
    $port = (int) (parse_url($url, PHP_URL_PORT) ?: (strtolower($m[1]) === 'https' ? 443 : 80));
    $ips = isset($GLOBALS['PN_RESOLVE']) ? ($GLOBALS['PN_RESOLVE'])($host) : (filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (gethostbynamel($host) ?: []));
    if (!$ips) throw new RuntimeException('Сайт не найден: ' . $host);
    foreach ($ips as $ip) if (!pn_ip_public($ip) && !in_array($ip, $GLOBALS['PN_FETCH_ALLOW'] ?? [], true)) throw $bad('Внутренний адрес не скачиваем: ' . $host);
    return ['host' => $host, 'port' => $port, 'ip' => $ips[0]];
}
// Запись ответа с подсчётом распакованных байтов: сжатый ответ («бомба» gzip) обрывается на пределе, а не забивает диск.
function pn_fetch_writer($fh, int $max, int &$n): Closure {
    return function ($ch, string $data) use ($fh, $max, &$n): int {
        $len = strlen($data);
        if ($n + $len > $max) return 0;                                   // 0 ≠ длине куска — curl прерывает загрузку (CURLE_WRITE_ERROR)
        $n += $len;
        return fwrite($fh, $data) === $len ? $len : 0;
    };
}
// Скачивание по http(s) в файл. В тестах подменяется $GLOBALS['PN_FETCH'] = fn($url, $dest).
// Перенаправления — вручную (до 5): каждый новый адрес проходит ту же проверку pn_fetch_target.
function pn_feed_fetch(string $url, string $dest, int $max = PN_FEED_MAX_BYTES, int $connect = 20, int $timeout = 900, string $ua = 'PlatformaFeedLoader/1.0'): void {
    if (isset($GLOBALS['PN_FETCH'])) { ($GLOBALS['PN_FETCH'])($url, $dest); return; }
    $t0 = microtime(true);
    for ($hop = 0; ; $hop++) {
        if ($hop > 5) throw new RuntimeException('Слишком много перенаправлений');
        $t = pn_fetch_target($url);
        $fh = fopen($dest, 'wb'); $n = 0;
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_WRITEFUNCTION => pn_fetch_writer($fh, $max, $n), CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_RESOLVE => ["{$t['host']}:{$t['port']}:{$t['ip']}"], CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4, CURLOPT_CONNECTTIMEOUT => $connect,
            CURLOPT_TIMEOUT => max(1, (int) ceil($timeout - (microtime(true) - $t0))), CURLOPT_ENCODING => '', CURLOPT_USERAGENT => $ua,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_NOPROGRESS => false, CURLOPT_XFERINFOFUNCTION => fn($c, $total, $done) => $done > $max ? 1 : 0]);
        $ok = curl_exec($ch); $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE); $err = curl_error($ch); $errno = curl_errno($ch);
        $loc = (string) curl_getinfo($ch, CURLINFO_REDIRECT_URL);
        curl_close($ch); fclose($fh);
        if (!$ok) throw new RuntimeException($errno === 23 || $errno === 42 ? 'Файл больше ' . round($max / 1048576) . ' МБ — не скачан' : 'Не удалось скачать: ' . ($err ?: 'нет ответа'));
        if ($code >= 300 && $code < 400 && $loc !== '') { $url = $loc; continue; }
        if ($code >= 400) throw new RuntimeException("Сервер ответил HTTP $code");
        return;
    }
}

// Ключ картинки: у Н-маркет — pid (в ссылке меняется hash), у остальных — сама ссылка.
function pn_feed_media_key(string $url): string {
    return preg_match('~/photo/pid/([0-9A-Za-z-]+)~', $url, $m) ? 'nm:' . $m[1] : 'u:' . sha1($url);
}

function pn_feed_float(string $s): ?float {
    $s = str_replace([' ', "\u{00A0}", ','], ['', '', '.'], trim($s));
    return $s !== '' && is_numeric($s) ? (float) $s : null;
}
function pn_feed_yes(string $s): ?bool {
    $s = mb_strtolower(trim($s));
    if (in_array($s, ['1', 'true', 'да', '+', 'yes'], true)) return true;
    if (in_array($s, ['0', 'false', 'нет', '-', 'no'], true)) return false;
    return null;
}
// «ЖК «Новый квартал»» → «Новый квартал».
function pn_feed_complex_name(string $s): string {
    $s = trim(preg_replace('/^\s*(жк|жилой комплекс)\s+/iu', '', trim($s)));
    return trim(str_replace(['«', '»', '"', '“', '”', '„'], '', $s));
}
function pn_feed_norm(string $s): string { return mb_strtolower(preg_replace('/\s+/u', ' ', pn_feed_complex_name($s))); }

// Отделка: черновая, предчистовая (white box), без отделки — «без»; чистовая, под ключ, евроремонт, дизайнерская — «с отделкой».
function pn_feed_finish(string $label): array {
    $l = mb_strtolower(trim($label));
    if ($l === '') return ['without', null];
    foreach (['без отделки', 'без ремонта', 'черн', 'подготовк', 'предчистов', 'под чистов', 'white', 'требует'] as $w) if (str_contains($l, $w)) return ['without', $label];
    if (in_array($l, ['нет', 'no', '-', '0'], true)) return ['without', 'Без отделки'];
    return ['with', $label];
}
// Название ЖК на сайте: «ЖК Северный», но «Квартал Солнечный», «Дом на Тургенева», «Мкр. Академический» — без «ЖК».
function pn_feed_complex_title(string $name): string {
    return preg_match('/^(жд|жилой дом|дом|дома|квартал|мкр\.?|микрорайон|резиденция|клубный дом|комплекс|кп|коттеджный|поселок|посёлок|парк-квартал|апарт-комплекс)(?=[\s«"]|$)/iu', trim($name))
        ? trim($name) : 'ЖК ' . trim($name);
}
function pn_feed_status(string $state, int $year, int $q): array {
    if (in_array(mb_strtolower($state), ['hand-over', 'built', 'сдан', 'дом сдан'], true)) return ['Дом сдан', 0];
    if ($year < 2000) return ['Срок сдачи уточняйте', 0];
    $roman = [1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV'];
    if ($q >= 1 && $q <= 4) return ['Сдача — ' . $roman[$q] . ' кв. ' . $year, $year * 100 + $q * 3];
    return ['Сдача — ' . $year, $year * 100 + 12];
}

// Одно <offer> → поля квартиры, или null, если это не квартира на продажу или не хватает обязательных полей.
function pn_feed_map(SimpleXMLElement $o): ?array {
    $s = fn(?SimpleXMLElement $e) => $e === null ? '' : trim((string) $e);
    $ext = trim((string) $o['internal-id']);
    $type = mb_strtolower($s($o->type)); $cat = mb_strtolower($s($o->category));
    if ($ext === '' || !in_array($type, ['продажа', 'sale'], true) || !in_array($cat, ['квартира', 'flat', 'apartment'], true)) return null;
    $area = pn_feed_float($s($o->area->value)); $price = pn_feed_float($s($o->price->value));
    if ($area !== null && $price !== null && preg_match('/м|m/u', $s($o->price->unit))) $price *= $area;     // цена за м²
    $studio = pn_feed_yes($s($o->studio)) === true;
    $rooms = $studio ? 0 : ($s($o->rooms) !== '' ? (int) $s($o->rooms) : null);
    $floor = $s($o->floor) !== '' ? (int) $s($o->floor) : null;
    // этажность дома не указана — 0 «неизвестно» (раньше = этаж: на сайте «7/7 эт.», фильтр «Не последний» прятал квартиру)
    $floors = $s($o->{'floors-total'}) !== '' ? (int) $s($o->{'floors-total'}) : 0;
    if (!$area || $area <= 0 || !$price || $price <= 0 || $rooms === null || $floor === null) return null;
    // здравый смысл: участки и коммерция с категорией «квартира», цена «за м²» вместо полной — не показываем
    if ($area < 10 || $area > 500 || $price / $area < 20000 || $price / $area > 2000000) return null;
    [$finish, $flabel] = pn_feed_finish(pn_plain($s($o->renovation)));        // строки фида — без тегов и кавычек (pn_plain): их показывает и JS главной
    [$status, $due] = pn_feed_status($s($o->{'building-state'}), (int) $s($o->{'built-year'}), (int) $s($o->{'ready-quarter'}));
    $new = pn_feed_yes($s($o->{'new-flat'}));
    $complex = pn_plain(pn_feed_complex_name($s($o->{'building-name'})));
    $loc = $o->location;
    $district = pn_plain($s($loc->{'sub-locality-name'}) ?: $s($loc->{'non-admin-sub-locality'})) ?: null;
    $desc = $s($o->description);
    $dev = null;
    if (in_array(mb_strtolower($s($o->{'sales-agent'}->category)), ['developer', 'застройщик'], true)) $dev = $s($o->{'sales-agent'}->organization) ?: null;
    if (!$dev && preg_match('/Застройщик:\s*([^,.;\n]+)/u', $desc, $m)) $dev = trim($m[1]) ?: null;
    $dev = $dev === null ? null : (pn_plain($dev) ?: null);
    $bath = mb_strtolower($s($o->{'bathroom-unit'}));
    $bathroom = $bath === '' ? null : ((int) $bath >= 2 || str_contains($bath, 'два') ? 'два санузла' : (str_contains($bath, 'раздел') ? 'раздельный' : (str_contains($bath, 'совмещ') ? 'совмещённый' : null)));
    $bal = mb_strtolower($s($o->balcony));
    $balcony = $bal === '' ? null : (str_contains($bal, 'лодж') ? 'лоджия' : (str_contains($bal, 'террас') ? 'терраса'
        : (str_contains($bal, 'балкон') ? (preg_match('/2|два/u', $bal) ? 'два балкона' : 'балкон') : ($bal === 'нет' ? 'нет' : null))));
    $media = [];
    foreach ($o->image as $im) {
        $url = trim((string) $im);
        if (!preg_match('~^https?://~i', $url) || count($media) >= 24) continue;
        $media[] = [mb_strtolower(trim((string) $im['tag'])) ?: 'photo', pn_feed_media_key($url), $url];
    }
    $num = fn(string $v) => ($f = pn_feed_float($v)) !== null && $f > 0 ? $f : null;
    $nmc = $s($o->{'nmarket-complex-id'});
    return [
        'ext' => $ext, 'market' => $new === false || ($new === null && $complex === '') ? 'secondary' : 'new',
        'rooms' => $rooms, 'area' => $area, 'living_area' => $num($s($o->{'living-space'}->value)), 'kitchen_area' => $num($s($o->{'kitchen-space'}->value)),
        'ceiling' => $num($s($o->{'ceiling-height'})), 'floor' => $floor, 'floors' => $floors > 0 ? max($floors, $floor) : 0, 'price' => (int) round($price),
        'finish' => $finish, 'finish_label' => $flabel, 'house_status' => $status, 'due' => $due, 'bathroom' => $bathroom, 'balcony' => $balcony,
        'address' => pn_plain($s($loc->address)) ?: null, 'district' => $district, 'city' => pn_plain($s($loc->{'locality-name'})) ?: null,
        'lat' => pn_feed_float($s($loc->latitude)), 'lng' => pn_feed_float($s($loc->longitude)),
        'description' => $desc === '' ? null : mb_substr($desc, 0, 5000),
        'complex' => $complex === '' ? null : $complex, 'complex_ext' => $complex === '' ? null : ($nmc !== '' ? 'nm:' . $nmc : 'name:' . pn_feed_norm($complex)),
        'developer' => $dev, 'media' => $media,
    ];
}

// Потоковый разбор: по одному <offer> — фид на десятки тысяч квартир не держится в памяти целиком. null — пропущенное предложение.
function pn_feed_iter(string $file): Generator {
    $prev = libxml_use_internal_errors(true); libxml_clear_errors();
    $r = new XMLReader();
    if (!@$r->open($file, null, LIBXML_NONET | LIBXML_COMPACT)) throw new RuntimeException('Файл фида не открывается');   // без PARSEHUGE: обычные пределы libxml
    $root = false;
    try {
        $ok = @$r->read();
        while ($ok) {
            if ($r->nodeType === XMLReader::DOC_TYPE) throw new RuntimeException('Фид с DOCTYPE не принимается (в фидах Яндекс.Недвижимости его нет)');   // сущности — «миллиард смешков»
            if ($r->nodeType === XMLReader::ELEMENT) {
                if (!$root) { $root = true; if ($r->localName !== 'realty-feed') throw new RuntimeException('Это не фид Яндекс.Недвижимости (нет <realty-feed>)'); }
                if ($r->localName === 'offer') {
                    $xml = preg_replace('/\sxmlns="[^"]*"/', '', $r->readOuterXml(), 1);
                    $sx = @simplexml_load_string($xml, SimpleXMLElement::class, LIBXML_NONET);
                    yield $sx === false ? null : pn_feed_map($sx);
                    $ok = @$r->next(); continue;
                }
            }
            $ok = @$r->read();
        }
        if (!$root) throw new RuntimeException('Файл не похож на XML-фид: ' . trim((libxml_get_errors()[0] ?? null)?->message ?? 'пусто'));
        foreach (libxml_get_errors() as $e) if ($e->level === LIBXML_ERR_FATAL) throw new RuntimeException('Фид оборван или повреждён: ' . trim($e->message) . " (строка {$e->line})");
    } finally {
        $r->close(); libxml_clear_errors(); libxml_use_internal_errors($prev);
    }
}
// Весь файл любого формата (Яндекс, Авито, Циан, CSV, Excel) → квартиры и счётчики пропусков.
function pn_feed_offers(string $file, bool $onlyEkb = false): array {
    $m = pn_feed_meta(); $o = [];
    foreach (pn_feed_all($file, $m, $onlyEkb) as $x) $o[] = $x;
    return ['offers' => $o, 'skipped' => $m->skipped, 'reasons' => $m->reasons, 'format' => $m->format, 'other_city' => $m->other_city, 'meta' => $m];
}
// Откуда брать выгрузку: ссылка (Google Таблица — её CSV) важнее загруженного файла. Возвращает путь к файлу.
function pn_feed_source(array $feed, string $tmp): string {
    $url = trim((string) ($feed['url'] ?? ''));
    if ($url !== '') { pn_feed_fetch(pn_feed_source_url($url), $tmp); return $tmp; }
    $p = pn_feed_file_path($feed['file'] ?? null);
    if ($p === null) throw new RuntimeException('Нет ни ссылки, ни файла — укажите ссылку или загрузите файл заново');
    return $p;
}

// Загрузка одного фида. Возвращает ['total', 'added', 'updated', 'gone', 'skipped', 'hide_skipped', 'error'].
function pn_feed_import(int $feedId): array {
    $db = pn_db();
    $st = $db->prepare('select * from feeds where id = ?'); $st->execute([$feedId]); $feed = $st->fetch(); $st->closeCursor();   // closeCursor: не держать «снимок» базы, пока ждём внешний сервис (иначе запись после — «database is locked», tests/snapshot_test.php)
    if (!$feed) throw new InvalidArgumentException("Нет выгрузки $feedId");
    $S = ['total' => 0, 'added' => 0, 'updated' => 0, 'gone' => 0, 'skipped' => 0, 'hide_skipped' => false, 'error' => null,
        'format' => null, 'other_city' => 0, 'reasons' => []];
    $now = gmdate('Y-m-d H:i:s', pn_now()); $token = $now . '#' . bin2hex(random_bytes(4));
    $tmp = tempnam(sys_get_temp_dir(), 'pnfeed');
    $jl = tempnam(sys_get_temp_dir(), 'pnfjl'); $jh = null;
    $meta = pn_feed_meta();
    @set_time_limit(0);
    try {
        $src = pn_feed_source($feed, $tmp);
        // Шаг 1 — разбор без записи в базу: фид Н-маркета (250 МБ, 15 тыс. квартир) разбирается 10–20 с. Если писать по ходу разбора,
        // база всё это время занята, и заявка с сайта, которая ждёт её 5 с (busy_timeout), не запишется. Квартиры — во временный файл.
        $jh = fopen($jl, 'w+b');
        try {
            foreach (pn_feed_all($src, $meta, (bool) ($feed['only_ekb'] ?? 1)) as $o) {
                fwrite($jh, json_encode($o, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR) . "\n");
                $S['total']++;
                if (isset($GLOBALS['PN_FEED_PARSE_HOOK'])) ($GLOBALS['PN_FEED_PARSE_HOOK'])($S['total']);   // тесты: база свободна во время разбора
            }
        } finally {
            $S['skipped'] = $meta->skipped; $S['other_city'] = $meta->other_city; $S['reasons'] = $meta->reasons; $S['format'] = $meta->format ?: null;
        }
        if ($S['total'] === 0) throw new RuntimeException($S['other_city'] > 0
            ? "Все квартиры в выгрузке — не из Екатеринбурга ({$S['other_city']}): " . implode(', ', array_slice(array_keys($meta->cities), 0, 3))
            : 'В выгрузке нет ни одной квартиры на продажу' . ($S['skipped'] ? ' (пропущено ' . $S['skipped'] . ': ' . pn_feed_reasons_text($S['reasons']) . ')' : '') . ' — проверьте ссылку или файл');
        $q = $db->prepare("select count(*) from apartments where feed_id = ? and feed_state = 'active'"); $q->execute([$feedId]); $before = (int) $q->fetchColumn(); $q->closeCursor();
        // Шаг 2 — запись порциями (PN_FEED_BATCH): каждая — короткая транзакция, между ними база свободна для других запросов.
        // Сбой посередине: записанные порции остаются (цены свежие), пропавшие из фида не снимаются — до этого шага дело не дошло.
        $ctx = pn_feed_ctx($db, $feed);
        rewind($jh); $n = 0;
        $db->beginTransaction();
        while (($line = fgets($jh)) !== false) {
            pn_feed_upsert($db, $ctx, $feedId, json_decode($line, true, 64, JSON_THROW_ON_ERROR), $token) ? $S['added']++ : $S['updated']++;
            if (++$n % PN_FEED_BATCH === 0) { $db->commit(); usleep(PN_FEED_BATCH_PAUSE); $db->beginTransaction(); }
        }
        foreach ($ctx['cmedia'] as $cid => $m)
            $db->prepare('update complexes set feed_media = ? where id = ?')->execute([pn_json_enc(array_slice($m, 0, 12)), $cid]);
        if ($before > 0 && $S['total'] < $before * 0.5) $S['hide_skipped'] = true;      // резкое падение — скорее сбой фида, чем распродажа
        else {
            $g = $db->prepare("update apartments set feed_state = 'gone', published = 0 where feed_id = ? and feed_state = 'active' and feed_seen_at <> ?");
            $g->execute([$feedId, $token]); $S['gone'] = $g->rowCount();
        }
        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        $S['error'] = $e->getMessage();
    } finally {
        if ($jh) fclose($jh);
        @unlink($tmp); @unlink($jl);
    }
    [$staleNote, $staleEvent, $staleN] = pn_feed_stale_step($feed, $S['error'], pn_now());   // до пересчёта видимости: он учитывает stale_at
    pn_feed_visibility();
    if ($staleEvent !== null) pn_feed_stale_tell($feed, $staleEvent, $S['error'], $staleN);
    $S['stale'] = $staleEvent;
    $fname = PN_FEED_FORMAT_NAMES[$S['format'] ?? ''] ?? null;
    $msg = ($S['error'] !== null ? 'Ошибка: ' . $S['error']
        : "квартир в фиде {$S['total']}" . ($fname ? " ($fname)" : '') . ": добавлено {$S['added']}, обновлено {$S['updated']}, снято {$S['gone']}"
            . ($S['skipped'] ? ", пропущено {$S['skipped']} (" . pn_feed_reasons_text($S['reasons']) . ')' : '')
            . ($S['other_city'] ? ", не из Екатеринбурга — {$S['other_city']} (не загружаем)" : '')
            . ($S['hide_skipped'] ? '. Квартир стало вдвое меньше — пропавшие не сняты с сайта, проверьте фид' : '')) . $staleNote;
    $db->prepare('update feeds set last_run_at = ?, last_status = ?, last_stats = ?, format = coalesce(?, format)' . ($S['error'] === null ? ', last_ok_at = ?' : '') . ' where id = ?')
        ->execute($S['error'] === null ? [$now, $msg, pn_json_enc($S), $S['format'], $now, $feedId] : [$now, $msg, pn_json_enc($S), $S['format'], $feedId]);
    return $S;
}

// «Проверить без загрузки»: что сайт поймёт из выгрузки — формат, сколько квартир, почему пропущены, чужие города,
// узнанные колонки таблицы, застройщики (проверен ли), сколько окажется на сайте, примеры. В базу ничего не пишет.
function pn_feed_check(int $feedId): array {
    $db = pn_db();
    $st = $db->prepare('select * from feeds where id = ?'); $st->execute([$feedId]); $feed = pn_row($st);
    if (!$feed) throw new InvalidArgumentException("Нет выгрузки $feedId");
    $R = ['feed' => $feed, 'error' => null, 'format' => null, 'bytes' => 0, 'total' => 0, 'new' => 0, 'visible' => 0, 'photos' => 0, 'plans' => 0,
        'no_complex' => 0, 'market' => ['new' => 0, 'secondary' => 0], 'rooms' => [], 'complexes' => [], 'devs' => [], 'sample' => [], 'meta' => null];
    $tmp = tempnam(sys_get_temp_dir(), 'pnfchk'); $meta = pn_feed_meta();
    @set_time_limit(0);
    try {
        $src = pn_feed_source($feed, $tmp);
        $R['bytes'] = (int) filesize($src);
        $devs = []; $devById = [];
        foreach ($db->query('select id, name, verified from developers')->fetchAll() as $d) {
            $devs[mb_strtolower(trim((string) pn_plain($d['name'])))] = $d; $devById[(int) $d['id']] = $d;
        }
        $cxExt = []; $cxName = [];
        foreach ($db->query('select id, name, external_id, developer_id from complexes')->fetchAll() as $c) {
            if ($c['external_id']) $cxExt[$c['external_id']] = $c['developer_id']; $cxName[pn_feed_norm($c['name'])] = $c['developer_id'];
        }
        $have = [];
        $q = $db->prepare("select external_id from apartments where feed_id = ? and source = 'feed'"); $q->execute([$feedId]);
        foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $x) $have[$x] = true;
        $feedDev = !empty($feed['developer_id']) ? ($devById[(int) $feed['developer_id']] ?? null) : null;
        foreach (pn_feed_all($src, $meta, (bool) ($feed['only_ekb'] ?? 1)) as $o) {
            $R['total']++;
            if (count($R['sample']) < 8) $R['sample'][] = $o;
            $R['market'][$o['market']] = ($R['market'][$o['market']] ?? 0) + 1;
            $rk = $o['rooms'] === 0 ? 'студии' : ($o['rooms'] >= 4 ? '4+' : (string) $o['rooms']); $R['rooms'][$rk] = ($R['rooms'][$rk] ?? 0) + 1;
            if ($o['complex'] === null) $R['no_complex']++; else $R['complexes'][$o['complex']] = ($R['complexes'][$o['complex']] ?? 0) + 1;
            $ph = array_filter($o['media'], fn($m) => !in_array($m[0], PN_FEED_PLAN_TAGS, true));
            if ($ph) $R['photos']++; if (count($ph) < count($o['media'])) $R['plans']++;
            // застройщик — как при загрузке: выгрузки одного застройщика → он; у знакомого ЖК — его застройщик; иначе — из объявления
            $dev = $feedDev; $cxDev = null;
            if ($o['complex'] !== null) $cxDev = $cxExt[$o['complex_ext']] ?? $cxName[pn_feed_norm($o['complex'])] ?? null;
            if (!$dev && $cxDev) $dev = $devById[(int) $cxDev] ?? null;
            $dname = $dev['name'] ?? ($o['developer'] ?? null);
            if (!$dev && $dname !== null) $dev = $devs[mb_strtolower(trim((string) pn_plain($dname)))] ?? null;
            $key = $dname ?? 'не указан';
            $R['devs'][$key] ??= ['n' => 0, 'state' => $dev ? ((int) $dev['verified'] ? 'verified' : 'known') : ($dname === null ? 'none' : 'new')];
            $R['devs'][$key]['n']++;
            if (!(int) $feed['only_verified'] || ($dev && (int) $dev['verified'])) $R['visible']++;
            if (!isset($have["$feedId:{$o['ext']}"])) $R['new']++;
        }
    } catch (Throwable $e) {
        $R['error'] = $e->getMessage();
    } finally { @unlink($tmp); }
    $R['meta'] = $meta; $R['format'] = $meta->format ?: null;
    uasort($R['devs'], fn($a, $b) => $b['n'] <=> $a['n']); arsort($R['complexes']); ksort($R['rooms']);
    return $R;
}

// Справочники на время загрузки: ЖК по внешнему ключу и по названию, застройщики по названию, слаги ЖК.
function pn_feed_ctx(PDO $db, array $feed): array {
    $c = ['feed' => $feed, 'cx_ext' => [], 'cx_name' => [], 'dev' => [], 'cmedia' => [], 'cxdev' => [], 'slugs' => []];
    foreach ($db->query('select id, name, slug, external_id, developer_id from complexes')->fetchAll() as $r) {
        if ($r['external_id']) $c['cx_ext'][$r['external_id']] = (int) $r['id'];
        $c['cx_name'][pn_feed_norm($r['name'])] = (int) $r['id'];
        $c['cxdev'][(int) $r['id']] = $r['developer_id'] === null ? null : (int) $r['developer_id'];
        $c['slugs'][$r['slug']] = true;
    }
    foreach ($db->query('select id, name from developers')->fetchAll() as $r) $c['dev'][mb_strtolower(trim((string) pn_plain($r['name'])))] = (int) $r['id'];   // как имя из фида
    return $c;
}
function pn_feed_developer(PDO $db, array &$c, ?string $name): ?int {
    if (!empty($c['feed']['developer_id'])) return (int) $c['feed']['developer_id'];
    if ($name === null) return null;
    $k = mb_strtolower(trim((string) pn_plain($name)));
    if (!isset($c['dev'][$k])) {
        $db->prepare('insert into developers(name, verified) values (?, 0)')->execute([trim($name)]);
        $c['dev'][$k] = (int) $db->lastInsertId();
    }
    return $c['dev'][$k];
}
function pn_feed_complex(PDO $db, array &$c, array $o, ?int $devId): ?int {
    if ($o['complex'] === null) return null;
    $id = $c['cx_ext'][$o['complex_ext']] ?? $c['cx_name'][pn_feed_norm($o['complex'])] ?? null;
    if ($id === null) {
        $name = pn_feed_complex_title($o['complex']); $base = pn_slug($name); $slug = $base; $k = 2;
        while (isset($c['slugs'][$slug])) $slug = $base . '-' . $k++;
        $db->prepare('insert into complexes(slug, name, district, developer_id, address, lat, lng, external_id) values (?,?,?,?,?,?,?,?)')
            ->execute([$slug, $name, $o['district'], $devId, $o['address'], $o['lat'], $o['lng'], $o['complex_ext']]);
        $id = (int) $db->lastInsertId();
        $c['slugs'][$slug] = true; $c['cx_name'][pn_feed_norm($name)] = $id; $c['cxdev'][$id] = $devId;
    } else {
        $db->prepare('update complexes set external_id = coalesce(external_id, ?), developer_id = coalesce(developer_id, ?) where id = ?')->execute([$o['complex_ext'], $devId, $id]);
        if (($c['cxdev'][$id] ?? null) === null) $c['cxdev'][$id] = $devId;
        // фид одного застройщика забирает ЖК, только если у ЖК нет проверенного застройщика (чужой фид не «переписывает» проверенный ЖК)
        if (!empty($c['feed']['developer_id'])) $db->prepare('update complexes set developer_id = ? where id = ?
            and (developer_id is null or developer_id not in (select id from developers where verified = 1))')->execute([$devId, $id]);
    }
    $c['cx_ext'][$o['complex_ext']] = $id;
    return $id;
}
// Добавляет или обновляет квартиру. true — новая.
function pn_feed_upsert(PDO $db, array &$c, int $feedId, array $o, string $token): bool {
    $devId = pn_feed_developer($db, $c, $o['developer']);
    $cid = pn_feed_complex($db, $c, $o, $devId);
    $own = []; $cm = [];
    foreach ($o['media'] as $m) {
        // планировки и фото объявления (Авито, Циан, таблицы — тег own) — у квартиры; общие фото фида Яндекса — у ЖК
        if (in_array($m[0], PN_FEED_PLAN_TAGS, true) || $m[0] === 'own' || $cid === null) $own[] = $m; else $cm[] = $m;
    }
    if ($cid !== null && $cm) {
        $have = array_column($c['cmedia'][$cid] ?? [], 1);
        foreach ($cm as $m) if (!in_array($m[1], $have, true) && !in_array($m[0], PN_FEED_SKIP_PHOTO_TAGS, true)) { $c['cmedia'][$cid][] = $m; $have[] = $m[1]; }
        if (isset($c['cmedia'][$cid])) usort($c['cmedia'][$cid], fn($a, $b) => ($b[0] === 'housemain') <=> ($a[0] === 'housemain'));
    }
    $f = ['market' => $o['market'], 'rooms' => $o['rooms'], 'area' => $o['area'], 'living_area' => $o['living_area'], 'kitchen_area' => $o['kitchen_area'],
        'ceiling' => $o['ceiling'], 'floor' => $o['floor'], 'floors' => $o['floors'], 'complex_id' => $cid, 'address' => $o['address'], 'district' => $o['district'],
        'price' => $o['price'], 'finish' => $o['finish'], 'finish_label' => $o['finish_label'], 'house_status' => $o['house_status'], 'due' => $o['due'],
        'bathroom' => $o['bathroom'], 'balcony' => $o['balcony'], 'lat' => $o['lat'], 'lng' => $o['lng'],
        'feed_state' => 'active', 'feed_seen_at' => $token, 'feed_media' => pn_json_enc(array_map(fn($m) => [$m[0], $m[1], $m[2]], $own))];
    $ext = "$feedId:{$o['ext']}";
    $st = $db->prepare("select id, description from apartments where source = 'feed' and external_id = ?"); $st->execute([$ext]); $row = pn_row($st);
    if ($row) {
        if (($row['description'] ?? '') === '' && $o['description'] !== null) $f['description'] = $o['description'];
        $f['updated_at'] = gmdate('Y-m-d H:i:s'); $f['feed_id'] = $feedId;
        $db->prepare('update apartments set ' . implode(', ', array_map(fn($k) => "$k = ?", array_keys($f))) . ' where id = ?')->execute([...array_values($f), $row['id']]);
        return false;
    }
    $f += ['description' => $o['description'], 'published' => 0, 'source' => 'feed', 'external_id' => $ext, 'feed_id' => $feedId, 'slug' => 'tmp-' . bin2hex(random_bytes(6))];
    $db->prepare('insert into apartments(' . implode(',', array_keys($f)) . ') values (' . implode(',', array_fill(0, count($f), '?')) . ')')->execute(array_values($f));
    $id = (int) $db->lastInsertId();
    $where = $cid !== null ? pn_feed_complex_title($o['complex']) : ($o['address'] ?? 'kvartira');
    $db->prepare('update apartments set slug = ? where id = ?')->execute([$id . '-' . pn_slug($where), $id]);
    return true;
}

// Публикация квартир из фидов: есть в последней выгрузке, выгрузка включена и не «зависла» (pn_feed_stale_step), и (без отбора или застройщик проверен).
// Квартиры, которые менеджер сам включил или снял, не трогаем — кроме пропавших из фида.
function pn_feed_visibility(): int {
    $st = pn_db()->prepare("update apartments set published = case when feed_state = 'active'
            and exists (select 1 from feeds f where f.id = apartments.feed_id and f.enabled = 1 and f.stale_at is null)
            and ((select f.only_verified from feeds f where f.id = apartments.feed_id) = 0
                 or exists (select 1 from complexes c join developers d on d.id = c.developer_id where c.id = apartments.complex_id and d.verified = 1))
            then 1 else 0 end
        where source = 'feed' and (feed_manual = 0 or coalesce(feed_state, '') <> 'active')");
    $st->execute();
    return $st->rowCount();
}

// Выгрузка не загружается 3 дня (ссылка не открывается, пришла пустой, файла нет) — её квартиры снимаются с сайта: цены могли уйти,
// а мы показываем актуальные. В Telegram — одно сообщение (не ушло — повторим при следующей попытке, через 3 часа). Загрузилась —
// квартиры возвращаются сами, тоже с сообщением. Квартиры, которые менеджер включал сам (feed_manual — их публикацию загрузка не трогает),
// скрываются отдельно и возвращаются по отметке feed_stale_hid; остальные — через pn_feed_visibility (условие stale_at is null).
// Возвращает [добавка к статусу загрузки, событие для Telegram: 'hid' | 'retell' | 'back' | null, сколько квартир было на сайте].
function pn_feed_stale_step(array $feed, ?string $error, int $now): array {
    $db = pn_db(); $id = (int) $feed['id']; $stale = ($feed['stale_at'] ?? null) !== null;
    if ($error === null) {
        if (!$stale) return ['', null, 0];
        $db->prepare('update feeds set stale_at = null, stale_told = 0 where id = ?')->execute([$id]);
        $db->prepare("update apartments set published = 1 where feed_id = ? and feed_stale_hid = 1 and feed_state = 'active'")->execute([$id]);
        $db->prepare('update apartments set feed_stale_hid = 0 where feed_id = ? and feed_stale_hid = 1')->execute([$id]);
        return ['. Выгрузка снова загружается — квартиры вернулись на сайт', 'back', 0];
    }
    $ok = !empty($feed['last_ok_at']) ? (int) strtotime($feed['last_ok_at'] . ' UTC') : 0;
    if (!$ok) return ['', null, 0];                                   // ни разу не загружалась — её квартир на сайте нет
    $note = '. Квартиры выгрузки сняты с сайта — последняя удачная загрузка ' . date('d.m.Y H:i', $ok);
    if ($stale) return [$note, (int) ($feed['stale_told'] ?? 0) ? null : 'retell', 0];
    if ($now - $ok < PN_FEED_STALE_AFTER) return ['', null, 0];
    $q = $db->prepare("select count(*) from apartments where feed_id = ? and feed_state = 'active' and published = 1"); $q->execute([$id]); $n = (int) pn_val($q);
    $db->prepare('update feeds set stale_at = ?, stale_told = 0 where id = ?')->execute([gmdate('Y-m-d H:i:s', $now), $id]);
    $db->prepare("update apartments set published = 0, feed_stale_hid = 1 where feed_id = ? and feed_manual = 1 and feed_state = 'active' and published = 1")->execute([$id]);
    return [$note, 'hid', $n];
}

// «Обзор» админки: выгрузки, чьи квартиры сняты из-за сбоя. Пока выгрузок нет — пункта нет.
function pn_admin_feeds_check(): array {
    $db = pn_db();
    if (!(int) $db->query('select count(*) from feeds where enabled = 1')->fetchColumn()) return [];
    $bad = $db->query('select name from feeds where enabled = 1 and stale_at is not null order by id')->fetchAll(PDO::FETCH_COLUMN);
    return [['Выгрузки квартир загружаются', !$bad, 'Не загружаются 3 дня, квартиры сняты с сайта: «' . implode('», «', $bad) . '» — откройте выгрузку, там ошибка', '/admin/feeds']];
}

// Куда писать о снятии и возврате квартир: чат для сообщений о сбоях, а если он не задан — рабочий чат заявок (выгрузку чинят менеджеры).
function pn_feed_tg_chat(): string {
    $s = Repo::settingsAll();
    if (trim((string) ($s['tg_token'] ?? '')) === '') return '';
    $c = pn_alert_chat();
    return $c !== '' ? $c : tg_chat_norm(trim((string) ($s['tg_chat_id'] ?? '')));
}
function pn_feed_stale_tell(array $feed, string $event, ?string $error, int $n): bool {
    $chat = pn_feed_tg_chat();
    if ($chat === '') return false;
    $id = (int) $feed['id']; $name = '«' . $feed['name'] . '»'; $site = pn_domain_label(Repo::settingsAll());
    if ($event === 'back') {
        $q = pn_db()->prepare('select count(*) from apartments where feed_id = ? and published = 1'); $q->execute([$id]); $n = (int) pn_val($q);
        $text = "✅ Выгрузка $name снова загружается — квартиры вернулись на сайт ($n).";
    } else {
        $text = "⚠️ Выгрузка $name не загружается 3 дня — её квартиры" . ($n ? " ($n)" : '') . " сняты с сайта, чтобы не показывать старые цены.\n"
            . 'Последняя удачная загрузка — ' . date('d.m.Y H:i', (int) strtotime($feed['last_ok_at'] . ' UTC')) . ' (Екб). Ошибка: ' . mb_strimwidth((string) $error, 0, 300, '…') . "\n"
            . 'Сайт пробует снова каждые 3 часа; загрузится — квартиры вернутся сами. Админка → «Выгрузки».';
    }
    $sent = tg_send($chat, ($site !== '' ? $site . "\n" : '') . $text);
    if ($sent && $event !== 'back') pn_db()->prepare('update feeds set stale_told = 1 where id = ?')->execute([$id]);
    return $sent;
}

// Картинки из фидов для квартир на сайте: скачать (по бюджету и времени), сохранить WebP, разложить по планировкам и фото.
function pn_feed_images(int $budget = 300, float $seconds = 240): array {
    $db = pn_db(); $t0 = microtime(true); $R = ['ok' => 0, 'err' => 0, 'left' => 0, 'skipped' => 0];
    $hostErr = [];                                   // сервер картинок не отвечает 3 раза подряд — остальное с него до следующего запуска не ждём
    $need = []; $cids = [];
    foreach ($db->query("select complex_id, feed_media, feed_own_media from apartments where source = 'feed' and published = 1")->fetchAll() as $a) {
        if (!(int) $a['feed_own_media']) foreach (json_decode($a['feed_media'], true) ?: [] as $m) $need[$m[1]] = $m[2];
        if ($a['complex_id']) $cids[(int) $a['complex_id']] = true;
    }
    if ($cids) foreach ($db->query('select feed_media from complexes where id in (' . implode(',', array_keys($cids)) . ')')->fetchAll(PDO::FETCH_COLUMN) as $j)
        foreach (json_decode($j, true) ?: [] as $m) $need[$m[1]] = $m[2];
    $ins = $db->prepare('insert or ignore into feed_images(key, url) values (?, ?)');
    $db->beginTransaction();                         // одной записью: тысячи вставок по одной — минута на fsync
    try { foreach ($need as $k => $u) $ins->execute([$k, $u]); $db->commit(); } catch (Throwable $e) { $db->rollBack(); throw $e; }
    if ($need) {
        // Очередь целиком и отбор в PHP: список ключей параметрами запроса упирается в предел SQLite (на хостинге 3.26 — 999 параметров)
        $st = $db->query("select key, url from feed_images where status = 'new' or (status = 'err' and tries < " . PN_FEED_IMG_TRIES . ') order by tries, rowid');
        $pending = array_values(array_filter($st->fetchAll(), fn($p) => isset($need[$p['key']])));
        $ok = $db->prepare("update feed_images set status = 'ok', img = ?, updated_at = datetime('now') where key = ?");
        $bad = $db->prepare("update feed_images set status = 'err', tries = tries + 1, updated_at = datetime('now') where key = ?");
        $n = 0;
        foreach ($pending as $i => $p) {
            if ($n >= $budget || microtime(true) - $t0 > $seconds) { $R['left'] = count($pending) - $i; break; }
            $host = strtolower((string) parse_url($p['url'], PHP_URL_HOST));
            if (($hostErr[$host] ?? 0) >= 3) { $R['skipped']++; continue; }
            $n++; $tmp = tempnam(sys_get_temp_dir(), 'pnimg');
            try { pn_feed_fetch($p['url'], $tmp, PN_FEED_IMG_MAX_BYTES, 8, 60); $ok->execute([pn_image_store($tmp, 'feed')['id'], $p['key']]); $R['ok']++; $hostErr[$host] = 0; }
            catch (Throwable $e) { $bad->execute([$p['key']]); $R['err']++; $hostErr[$host] = ($hostErr[$host] ?? 0) + 1; }
            finally { @unlink($tmp); }
        }
    }
    pn_feed_apply_media();
    return $R;
}

// Скачанные картинки → поля photos/plans. ЖК: фото из фида, если у ЖК нет своих (или стоят прежние из фида). Квартира: планировки — свои, фото — фото ЖК.
function pn_feed_apply_media(): void {
    $db = pn_db();
    $db->beginTransaction();                         // тысячи квартир — одной записью
    try { pn_feed_apply_media_tx($db); $db->commit(); } catch (Throwable $e) { $db->rollBack(); throw $e; }
}
function pn_feed_apply_media_tx(PDO $db): void {
    $img = array_column($db->query("select key, img from feed_images where status = 'ok'")->fetchAll(), 'img', 'key');
    $cphotos = [];
    foreach ($db->query("select id, photos, feed_media from complexes where feed_media <> '[]'")->fetchAll() as $c) {
        $auto = array_values(array_filter(array_map(fn($m) => $img[$m[1]] ?? null, json_decode($c['feed_media'], true) ?: [])));
        $cur = json_decode($c['photos'], true) ?: [];
        $all = array_values(array_filter(array_map(fn($m) => $img[$m[1]] ?? null, json_decode($c['feed_media'], true) ?: [])));
        if ($auto && $cur !== $auto && (!$cur || !array_diff($cur, $all))) {
            $db->prepare('update complexes set photos = ? where id = ?')->execute([pn_json_enc($auto), $c['id']]); $cur = $auto;
        }
        $cphotos[(int) $c['id']] = $cur;
    }
    $up = $db->prepare('update apartments set photos = ?, plans = ? where id = ?');
    foreach ($db->query("select a.id, a.complex_id, a.feed_media, a.photos, a.plans, c.photos as cph from apartments a left join complexes c on c.id = a.complex_id
            where a.source = 'feed' and a.feed_own_media = 0")->fetchAll() as $a) {
        $plans = []; $own = [];
        foreach (json_decode($a['feed_media'], true) ?: [] as $m) {
            if (!isset($img[$m[1]])) continue;
            if (in_array($m[0], PN_FEED_PLAN_TAGS, true)) $plans[] = $img[$m[1]]; elseif (!in_array($m[0], PN_FEED_SKIP_PHOTO_TAGS, true)) $own[] = $img[$m[1]];
        }
        $photos = array_slice($own ?: ($cphotos[(int) $a['complex_id']] ?? (json_decode((string) $a['cph'], true) ?: [])), 0, 8);
        $pj = pn_json_enc($photos); $lj = pn_json_enc($plans);
        if ($pj !== $a['photos'] || $lj !== $a['plans']) $up->execute([$pj, $lj, $a['id']]);
    }
}

// По расписанию: включённые фиды, которые не загружались 20 часов (после неудачной загрузки — 3 часа; или все — $force), затем картинки.
function pn_feeds_run(bool $force = false): array {
    $out = ['feeds' => [], 'images' => null];
    foreach (pn_db()->query('select id, last_run_at, last_ok_at from feeds where enabled = 1 order by id')->fetchAll() as $f) {
        $failed = $f['last_run_at'] && $f['last_run_at'] !== $f['last_ok_at'];
        if (!$force && $f['last_run_at'] && strtotime($f['last_run_at'] . ' UTC') > pn_now() - ($failed ? PN_FEED_RETRY_INTERVAL : PN_FEED_MIN_INTERVAL)) continue;
        $out['feeds'][(int) $f['id']] = pn_feed_import((int) $f['id']);
    }
    $out['images'] = pn_feed_images();
    return $out;
}
