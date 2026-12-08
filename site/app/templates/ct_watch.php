<?php /* «Следить за новыми» — поиск с оповещениями (app/searches.php, логика — catalog.js). Только рабочий сайт: в витрине нет кабинета. */
if (!empty(pn_config()['demo'])) return; ?>
<button type="button" class="ct-watch" data-ct-watch data-ct-keys="<?= pn_e(implode(',', PN_SEARCH_KEYS)) ?>" aria-pressed="false" title="Сообщим о новых квартирах и снижении цены"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 16.5V11a6 6 0 0 1 12 0v5.5l1.5 2h-15z"/><circle cx="12" cy="21.2" r="1.7"/></svg><span data-ct-watch-t>Следить за новыми</span></button>
