<?php
require_once __DIR__ . '/../app/bootstrap.php';
// 05.12, план улучшений №11: кнопка «Чат» в верхней панели приложения рядом с колокольчиком — у клиента на экранах вкладок, с числом новых
// ответов менеджера. Раньше чат открывался только из карточки «Ваш менеджер» на главной кабинета.
function pn_abc_client(): int {
    pn_test_db(); ClientAuth::reset(); $_COOKIE = []; $GLOBALS['PN_COOKIES'] = []; $GLOBALS['PN_NOW'] = time();
    $id = (int) ClientAuth::findOrCreate('+79123456789')['id'];
    ClientAuth::issueSession($id); $_COOKIE[ClientAuth::MARK] = '1';
    return $id;
}
pn_t('приложение: у клиента в панели — «Чат» со ссылкой на чат и числом новых ответов; у гостя — нет', function () {
    $id = pn_abc_client();
    $h = pn_route('GET', '/kabinet/')[2];
    pn_ok(preg_match('~<a class="pa-bell pa-chat" href="/kabinet/chat/"[^>]*aria-label="Чат с менеджером"~u', $h) === 1, 'кнопка без числа');
    chat_manager_send($id, 'Добрый день!', 'Артём', pn_now());
    $h = pn_route('GET', '/kvartiry/')[2];
    pn_ok(preg_match('~<a class="pa-bell pa-chat" href="kabinet/chat/"[^>]*aria-label="Чат с менеджером: новых 1"><svg[^>]*><use href="#pa-msg"/></svg><b>1</b>~u', $h) === 1, 'на сайте — относительная ссылка и число');
    $_COOKIE = []; ClientAuth::reset();
    pn_ok(!str_contains(pn_route('GET', '/kabinet/')[2], 'pa-chat'), 'гость — нет');
});
