<?php try { $fs = Repo::settingsAll(); } catch (Throwable $e) { $fs = []; } $op = pn_operator($fs);   // телефон, домен, реквизиты — из настроек ?>
<footer><div class="w">
  <div class="fbig">Ставим точку<i class="o"></i></div>
  <div class="fgr">
    <div><a class="logo" href="#" style="padding:0"><svg width="38" height="36" fill="#F4F2EE"><use href="#mark"/></svg><span><b style="color:#F4F2EE">ПЛАТФОРМА</b><small style="color:#8A867F">НЕДВИЖИМОСТИ</small></span></a>
      <p style="margin:18px 0 6px;color:#F4F2EE;font-size:20px;font-weight:600"><a href="tel:<?= pn_e($op['phone_tel']) ?>" style="display:inline"><?= pn_e($op['phone']) ?></a></p><?php $adr = trim((string) ($fs['address'] ?? '')); ?><span>Екатеринбург<?= $adr !== '' ? ', ' . pn_e($adr) : '' ?></span><?php if ($op['domain'] !== ''): ?><span style="display:block;margin-top:4px"><?= pn_e($op['domain']) ?></span><?php endif ?>
      <button type="button" class="fapp" data-pn-install hidden><svg viewBox="0 0 76 72" aria-hidden="true"><use href="#mark"/></svg>Установить приложение</button></div>
    <div><h4>Купить</h4><a href="kvartiry/">Все квартиры</a><a href="kvartiry/novostroyki/">Новостройки</a><a href="kvartiry/vtorichka/">Вторичка</a><a href="kvartiry/studii/">Студии</a><a href="ipoteka/">Ипотека</a></div>
    <div><h4>Делаем сами</h4><a href="remont/">Ремонт</a><a href="doma/">Дома</a><a href="<?= pn_cab_href() ?>">Личный кабинет</a></div>
    <div><h4>Компания</h4><a href="rieltoram/">Риелторам</a><a href="zastroyshchikam/">Застройщикам</a><?php if (pn_articles_published() > 0): ?><a href="stati/">Статьи</a><?php endif; ?><a href="#how">Как мы проверяем</a><a href="#rev">Отзывы</a><a href="./#lead" data-lead="quiz" data-title="Связаться с нами" data-want="Связаться: вопрос с сайта">Связаться</a><?= pn_msgr_link('tg') ?><?= pn_msgr_link('max') ?></div>
  </div>
  <div class="fbot"><span><?= pn_e($op['name']) ?> · ИНН <?= pn_e($op['inn']) ?> · ОГРНИП <?= pn_e($op['ogrnip']) ?></span><a class="fpriv" href="privacy/">Политика обработки персональных данных</a><a class="fpriv" href="soglasie/">Согласие на обработку персональных данных</a><?php if (pn_config()['demo'] || !empty($fs['demo_data'])): ?><span>Пример сайта. Квартиры, цены и названия ЖК — демо-данные, отзывы — демо. Проекты домов — настоящие.</span><?php endif ?></div>
</div></footer>

