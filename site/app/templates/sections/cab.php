<?php $demo = pn_config()['demo'];   // витрина: живой демо-кабинет kabinet.html в экранах; рабочий сайт: снимки настоящего кабинета и только то, что он умеет ?>
<section class="sec cab" id="cab"><div class="w cgrid">
  <div>
    <div class="br">[ <b>●</b> Личный кабинет ]</div>
    <?php if ($demo): ?>
    <h2 class="t">Ваш дом — в&nbsp;прямом <span class="nw">эфире<i class="o"></i></span></h2>
    <p class="lead2">Камера на объекте подключается сразу после начала работ. Смотрите стройку или ремонт с телефона, подписывайте акты этапов и следите за платежами — в одном месте.</p>
    <ul class="cfeat">
      <li><b>Камера 24/7</b><span>Трансляция с объекта — в любой момент, из любого города.</span></li>
      <li><b>Этапы и акты</b><span>Каждый этап закрывается промежуточным актом.</span></li>
      <li><b>Смета и договор</b><span>Все документы по объекту — под рукой.</span></li>
      <li><b>Платежи</b><span>График рассрочки или ипотеки и напоминания.</span></li>
    </ul>
    <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:26px"><a class="btn red" href="<?= pn_cab_href() ?>">Открыть демо-кабинет</a><a class="btn ghost" href="#lead" data-lead="quiz" data-title="Доступ в личный кабинет" data-want="Кабинет: как получить доступ" data-ref="#cab">Как получить доступ</a></div>
    <?php else: ?>
    <h2 class="t">Вся сделка — в&nbsp;вашем <span class="nw">телефоне<i class="o"></i></span></h2>
    <p class="lead2">Избранные квартиры, записи на просмотр, этапы работ, акты, документы и платежи — в одном месте. Вход по номеру телефона, без паролей.</p>
    <ul class="cfeat">
      <li><b>Избранное и записи</b><span>Один список на телефоне и компьютере, время просмотра подтверждает менеджер.</span></li>
      <li><b>Этапы и акты</b><span>Каждый этап закрывается актом — подтверждаете прямо в кабинете.</span></li>
      <li><b>Документы и платежи</b><span>Договор, сметы и акты под рукой, график платежей с напоминаниями.</span></li>
      <li><b>Уведомления</b><span>В Telegram и на телефон: просмотр, новые документы, платежи.</span></li>
    </ul>
    <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:26px"><a class="btn red" href="<?= pn_cab_href() ?>">Войти в кабинет</a><a class="btn ghost" href="kvartiry/">Выбрать квартиру</a><button class="btn ghost" type="button" data-pn-install hidden>Установить приложение</button></div>
    <?php endif ?>
  </div>
  <a class="dvx" id="devs" href="<?= pn_cab_href() ?>" aria-label="<?= $demo ? 'Открыть демо-кабинет: ноутбук и телефон' : 'Войти в личный кабинет' ?>">
    <span class="stage">
      <?php if ($demo): ?>
      <span class="mbp"><span class="lid"><span class="cam-dot"></span><span class="vp"><iframe src="kabinet.html#home" title="Личный кабинет на ноутбуке" loading="lazy" tabindex="-1" scrolling="no"></iframe></span></span><span class="base"><i></i></span></span>
      <span class="iph"><span class="vp"><iframe src="kabinet.html#home" title="Личный кабинет на телефоне" loading="lazy" tabindex="-1" scrolling="no"></iframe></span><span class="isl"></span></span>
      <?php else: ?>
      <span class="mbp"><span class="lid"><span class="cam-dot"></span><span class="vp"><img <?= pn_img_attrs('kabinet-pc', '(min-width: 900px) 45vw, 90vw') ?> width="1440" height="900" alt="Личный кабинет на ноутбуке: сделка, этапы, платежи" loading="lazy"></span></span><span class="base"><i></i></span></span>
      <span class="iph"><span class="vp"><img <?= pn_img_attrs('kabinet-tel', '(min-width: 900px) 14vw, 45vw') ?> width="390" height="844" alt="Личный кабинет на телефоне" loading="lazy"></span><span class="isl"></span></span>
      <?php endif ?>
      <span class="shadow"></span>
    </span>
    <span class="devcap"><i></i><?= $demo ? 'Это настоящий демо-кабинет — нажмите, чтобы открыть' : 'Так выглядит кабинет — нажмите, чтобы войти' ?></span>
  </a>
</div></section>
