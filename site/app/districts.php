<?php
// Описания районов для страниц «Квартиры в районе …» (05.12, план улучшений №14): таблица districts, раздел админки «Районы».
// На сайте — только опубликованные; разметка — как у статей (app/articles.php), подзаголовки внутри страницы района — h3.
function pn_district_html(string $name): string {
    $st = pn_db()->prepare('select body from districts where name = ? and published = 1'); $st->execute([$name]);
    $body = (string) $st->fetchColumn(); $st->closeCursor();
    return trim($body) === '' ? '' : str_replace(['<h2>', '</h2>'], ['<h3>', '</h3>'], pn_article_html($body));
}
