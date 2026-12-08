<?php /** «Приложение на телефон»: установка и push на этом устройстве (кнопки показывает kabinet.js; предложить нечего — карточки нет). */ ?>
  <section class="kb-card kb-app" data-kb-app hidden aria-labelledby="kb-ha">
    <h2 id="kb-ha"><svg viewBox="0 0 24 24" aria-hidden="true"><use href="#t-app"/></svg><span class="kb-app-web">Приложение на телефон</span><span class="kb-app-in">Уведомления на телефон</span></h2>
    <p><span class="kb-app-web">Кабинет открывается с экрана телефона одним нажатием, а уведомления о записях, документах и платежах приходят сразу.</span><span class="kb-app-in">Записи, документы, акты и платежи — сразу на экран телефона, даже когда приложение закрыто.</span></p>
    <div class="kb-row">
      <button class="kb-btn" type="button" data-kb-install hidden>Установить приложение</button>
      <button class="kb-btn kb-btn-ghost" type="button" data-kb-push hidden>Включить уведомления</button>
    </div>
    <p class="kb-ios" data-kb-ios hidden>На iPhone приложение ставится через Safari — покажем, где нажать. Уведомления включаются в установленном приложении.
      <button class="kb-btn kb-btn-ghost" type="button" data-pn-install>Как установить</button></p>
    <p class="kb-small kb-muted" data-kb-push-msg role="status" hidden></p>
  </section>
