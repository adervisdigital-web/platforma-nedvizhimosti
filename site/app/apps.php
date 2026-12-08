<?php
// Приложения в магазинах. Android (TWA, Bubblewrap): сайт подтверждает, что приложение — его, файлом /.well-known/assetlinks.json:
// имя пакета и отпечатки SHA-256 ключей подписи — из настроек «Приложения» (ключ загрузки и ключ подписи Google Play).
// Без файла TWA открывается с адресной строкой браузера, как обычная вкладка. Сборка — apps/android/, инструкция — docs/ПРИЛОЖЕНИЯ.md.
const PN_JAVA_KEYWORDS = ['abstract', 'assert', 'boolean', 'break', 'byte', 'case', 'catch', 'char', 'class', 'const', 'continue', 'default', 'do',
    'double', 'else', 'enum', 'extends', 'final', 'finally', 'float', 'for', 'goto', 'if', 'implements', 'import', 'instanceof', 'int', 'interface',
    'long', 'native', 'new', 'package', 'private', 'protected', 'public', 'return', 'short', 'static', 'strictfp', 'super', 'switch', 'synchronized',
    'this', 'throw', 'throws', 'transient', 'try', 'void', 'volatile', 'while', 'true', 'false', 'null'];

// Имя пакета по правилам Bubblewrap: не меньше двух частей через точку, каждая с буквы, только [a-zA-Z0-9_], не слово Java.
function pn_android_package_ok(string $p): bool {
    $parts = explode('.', $p);
    if (count($parts) < 2) return false;
    foreach ($parts as $x) if (!preg_match('~^[a-zA-Z][a-zA-Z0-9_]*$~', $x) || in_array($x, PN_JAVA_KEYWORDS, true)) return false;
    return true;
}
// Отпечатки из настройки (строки или текст): 32 байта hex, с двоеточиями или без → «AB:CD:…» заглавными, без повторов.
function pn_android_fingerprints($v): array {
    $out = [];
    foreach (is_array($v) ? $v : preg_split('~\R~', (string) $v) as $line) {
        $hex = strtoupper(preg_replace('~[\s:]+~', '', (string) $line));
        if (preg_match('~^[0-9A-F]{64}$~', $hex)) $out[] = implode(':', str_split($hex, 2));
    }
    return array_values(array_unique($out));
}
function pn_assetlinks(array $s): ?string {
    $pkg = trim((string) ($s['android_package'] ?? ''));
    $fps = pn_android_fingerprints($s['android_sha256'] ?? '');
    if (!pn_android_package_ok($pkg) || !$fps) return null;
    return json_encode([['relation' => ['delegate_permission/common.handle_all_urls'],
        'target' => ['namespace' => 'android_app', 'package_name' => $pkg, 'sha256_cert_fingerprints' => $fps]]], JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
}
