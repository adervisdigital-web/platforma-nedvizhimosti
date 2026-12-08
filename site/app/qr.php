<?php
// QR-код (ISO/IEC 18004) без сторонних библиотек: байтовый режим, уровень коррекции M, версии 1–15 (до 412 байт) — для ссылки
// otpauth:// при включении кода входа (app/totp.php). Порядок построения — как в эталонном генераторе Nayuki: служебные узоры →
// данные с Reed–Solomon и чередованием блоков → маска с наименьшим штрафом → биты формата и версии.
// Версия => [всего кодовых слов, слов коррекции на блок, блоков] для уровня M.
const PN_QR_M = [1 => [26, 10, 1], [44, 16, 1], [70, 26, 1], [100, 18, 2], [134, 24, 2], [172, 16, 4], [196, 18, 4], [242, 22, 4], [292, 22, 5], [346, 26, 5],
    [404, 30, 5], [466, 22, 8], [532, 22, 9], [581, 24, 9], [655, 24, 10]];
const PN_QR_ALIGN = [1 => [], [6, 18], [6, 22], [6, 26], [6, 30], [6, 34], [6, 22, 38], [6, 24, 42], [6, 26, 46], [6, 28, 50],
    [6, 30, 54], [6, 32, 58], [6, 34, 62], [6, 26, 46, 66], [6, 26, 48, 70]];

function pn_qr_gf_mul(int $x, int $y): int {
    $z = 0;
    for ($i = 7; $i >= 0; $i--) { $z = ($z << 1) ^ (($z >> 7) * 0x11D); $z ^= (($y >> $i) & 1) * $x; }
    return $z & 0xFF;
}
function pn_qr_rs(array $data, int $deg): array {
    $div = array_fill(0, $deg - 1, 0); $div[] = 1; $root = 1;
    for ($i = 0; $i < $deg; $i++) {
        for ($j = 0; $j < $deg; $j++) { $div[$j] = pn_qr_gf_mul($div[$j], $root); if ($j + 1 < $deg) $div[$j] ^= $div[$j + 1]; }
        $root = pn_qr_gf_mul($root, 2);
    }
    $res = array_fill(0, $deg, 0);
    foreach ($data as $b) {
        $f = $b ^ array_shift($res); $res[] = 0;
        for ($i = 0; $i < $deg; $i++) $res[$i] ^= pn_qr_gf_mul($div[$i], $f);
    }
    return $res;
}

// Матрица модулей [строка][столбец] → true = тёмный.
function pn_qr_matrix(string $text): array {
    $len = strlen($text); $ver = 0;
    foreach (PN_QR_M as $v => [$total, $ec, $blocks]) {
        $cap = intdiv(($total - $ec * $blocks) * 8 - 4 - ($v < 10 ? 8 : 16), 8);
        if ($len <= $cap) { $ver = $v; break; }
    }
    if (!$ver) throw new InvalidArgumentException('QR: слишком длинный текст');
    [$total, $ecLen, $nBlocks] = PN_QR_M[$ver]; $dataLen = $total - $ecLen * $nBlocks; $n = 17 + 4 * $ver;

    // данные: режим 0100, длина, байты, терминатор, выравнивание, заполнители EC/11
    $bits = '0100' . str_pad(decbin($len), $ver < 10 ? 8 : 16, '0', STR_PAD_LEFT);
    foreach (str_split($text) as $c) $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
    $bits .= str_repeat('0', min(4, $dataLen * 8 - strlen($bits)));
    $bits .= str_repeat('0', (8 - strlen($bits) % 8) % 8);
    $data = array_map('bindec', str_split($bits, 8));
    for ($p = 0; count($data) < $dataLen; $p ^= 1) $data[] = $p ? 0x11 : 0xEC;

    // блоки, коррекция, чередование
    $short = $nBlocks - $total % $nBlocks; $shortLen = intdiv($total, $nBlocks); $blocks = []; $k = 0;
    for ($i = 0; $i < $nBlocks; $i++) {
        $dl = $shortLen - $ecLen + ($i < $short ? 0 : 1);
        $d = array_slice($data, $k, $dl); $k += $dl; $ec = pn_qr_rs($d, $ecLen);
        if ($i < $short) $d[] = 0;
        $blocks[] = array_merge($d, $ec);
    }
    $words = [];
    for ($i = 0, $bl = count($blocks[0]); $i < $bl; $i++)
        foreach ($blocks as $j => $b) if ($i !== $shortLen - $ecLen || $j >= $short) $words[] = $b[$i];

    // служебные узоры
    $m = array_fill(0, $n, array_fill(0, $n, false)); $fn = $m;
    $set = function (int $x, int $y, bool $dark) use (&$m, &$fn) { $m[$y][$x] = $dark; $fn[$y][$x] = true; };
    for ($i = 0; $i < $n; $i++) { $set(6, $i, $i % 2 === 0); $set($i, 6, $i % 2 === 0); }
    foreach ([[3, 3], [$n - 4, 3], [3, $n - 4]] as [$cx, $cy])
        for ($dy = -4; $dy <= 4; $dy++) for ($dx = -4; $dx <= 4; $dx++) {
            $x = $cx + $dx; $y = $cy + $dy; if ($x < 0 || $y < 0 || $x >= $n || $y >= $n) continue;
            $d = max(abs($dx), abs($dy)); $set($x, $y, $d !== 2 && $d !== 4);
        }
    $al = PN_QR_ALIGN[$ver]; $na = count($al);
    foreach ($al as $i => $ax) foreach ($al as $j => $ay) {
        if (($i === 0 && $j === 0) || ($i === 0 && $j === $na - 1) || ($i === $na - 1 && $j === 0)) continue;
        for ($dy = -2; $dy <= 2; $dy++) for ($dx = -2; $dx <= 2; $dx++) $set($ax + $dx, $ay + $dy, max(abs($dx), abs($dy)) !== 1);
    }
    $format = function (int $mask) use ($set, $n) {
        $d = $mask; $r = $d; for ($i = 0; $i < 10; $i++) $r = ($r << 1) ^ (($r >> 9) * 0x537);   // уровень M = 00
        $b = (($d << 10) | $r) ^ 0x5412; $bit = fn($i) => (($b >> $i) & 1) === 1;
        for ($i = 0; $i <= 5; $i++) $set(8, $i, $bit($i));
        $set(8, 7, $bit(6)); $set(8, 8, $bit(7)); $set(7, 8, $bit(8));
        for ($i = 9; $i < 15; $i++) $set(14 - $i, 8, $bit($i));
        for ($i = 0; $i < 8; $i++) $set($n - 1 - $i, 8, $bit($i));
        for ($i = 8; $i < 15; $i++) $set(8, $n - 15 + $i, $bit($i));
        $set(8, $n - 8, true);
    };
    $format(0);
    if ($ver >= 7) {
        $r = $ver; for ($i = 0; $i < 12; $i++) $r = ($r << 1) ^ (($r >> 11) * 0x1F25);
        $b = ($ver << 12) | $r;
        for ($i = 0; $i < 18; $i++) { $dark = (($b >> $i) & 1) === 1; $a = $n - 11 + $i % 3; $c = intdiv($i, 3); $set($a, $c, $dark); $set($c, $a, $dark); }
    }

    // данные змейкой снизу вверх по парам столбцов (6-й — тайминг — пропускается)
    $i = 0; $total8 = count($words) * 8;
    for ($right = $n - 1; $right >= 1; $right -= 2) {
        if ($right === 6) $right = 5;
        for ($v = 0; $v < $n; $v++) for ($j = 0; $j < 2; $j++) {
            $x = $right - $j; $y = (($right + 1) & 2) === 0 ? $n - 1 - $v : $v;
            if (!$fn[$y][$x] && $i < $total8) { $m[$y][$x] = (($words[$i >> 3] >> (7 - ($i & 7))) & 1) === 1; $i++; }
        }
    }

    // маска с наименьшим штрафом (серии, блоки 2×2, баланс тёмных)
    $masks = [fn($x, $y) => ($x + $y) % 2 === 0, fn($x, $y) => $y % 2 === 0, fn($x, $y) => $x % 3 === 0, fn($x, $y) => ($x + $y) % 3 === 0,
        fn($x, $y) => (intdiv($x, 3) + intdiv($y, 2)) % 2 === 0, fn($x, $y) => $x * $y % 2 + $x * $y % 3 === 0,
        fn($x, $y) => ($x * $y % 2 + $x * $y % 3) % 2 === 0, fn($x, $y) => (($x + $y) % 2 + $x * $y % 3) % 2 === 0];
    $best = null; $bestScore = PHP_INT_MAX; $base = $m;
    foreach ($masks as $k => $f) {
        $m = $base;
        for ($y = 0; $y < $n; $y++) for ($x = 0; $x < $n; $x++) if (!$fn[$y][$x] && $f($x, $y)) $m[$y][$x] = !$m[$y][$x];
        $format($k);
        $s = 0; $dark = 0;
        for ($a = 0; $a < $n; $a++) foreach ([true, false] as $row) {
            $run = 1;
            for ($b = 1; $b < $n; $b++) {
                $cur = $row ? $m[$a][$b] : $m[$b][$a]; $prev = $row ? $m[$a][$b - 1] : $m[$b - 1][$a];
                if ($cur === $prev) { $run++; if ($run === 5) $s += 3; elseif ($run > 5) $s++; } else $run = 1;
            }
        }
        for ($y = 0; $y < $n; $y++) for ($x = 0; $x < $n; $x++) {
            if ($m[$y][$x]) $dark++;
            if ($x < $n - 1 && $y < $n - 1 && $m[$y][$x] === $m[$y][$x + 1] && $m[$y][$x] === $m[$y + 1][$x] && $m[$y][$x] === $m[$y + 1][$x + 1]) $s += 3;
        }
        $s += intdiv(abs($dark * 20 - $n * $n * 10), $n * $n) * 10;
        if ($s < $bestScore) { $bestScore = $s; $best = $m; }
    }
    return $best;
}

// SVG: тёмные модули одним путём, тихая зона 4 модуля, масштабируется по ширине.
function pn_qr_svg(string $text, string $class = 'cp-qr'): string {
    $m = pn_qr_matrix($text); $n = count($m); $q = 4; $d = '';
    foreach ($m as $y => $row) foreach ($row as $x => $on) if ($on) $d .= 'M' . ($x + $q) . ' ' . ($y + $q) . 'h1v1h-1z';
    $w = $n + 2 * $q;
    return '<svg class="' . $class . '" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $w . ' ' . $w . '" shape-rendering="crispEdges" role="img" aria-label="QR-код для приложения">'
        . '<rect width="' . $w . '" height="' . $w . '" fill="#fff"/><path fill="#000" d="' . $d . '"/></svg>';
}
