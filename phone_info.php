    <dialog id="phone-info-modal" class="pv-phone-dialog" aria-labelledby="pv-phone-title">
        <div class="pv-phone-dialog-body">
            <button class="modal-close" type="button" data-phone-close aria-label="Закрыть"><i class="fa-solid fa-xmark"></i></button>

            <div style="font-size: 3rem; color: var(--gold-light); margin-bottom: 16px;">
                <i class="fa-solid fa-phone-volume"></i>
            </div>

            <h3 id="pv-phone-title" style="font-size: 1.4rem; margin-bottom: 10px; color: #fff;">Телефон офиса</h3>
            <p id="pv-phone-number" style="font-size: 1.2rem; font-weight: 800; color: var(--gold-light); margin-bottom: 20px;">
                +7 (918) 064-28-17
            </p>

            <div id="pv-phone-office" style="background: rgba(245, 158, 11, 0.08); border: 1px solid rgba(245, 158, 11, 0.2); padding: 18px; border-radius: var(--radius-md); text-align: left; margin-bottom: 24px;">
                <p style="margin-bottom: 12px; color: var(--text-primary); display: flex; align-items: center; gap: 10px;">
                    <i class="fa-regular fa-clock" style="color: var(--gold-primary); font-size: 1.2rem;"></i>
                    <span><strong>Режим работы:</strong> Пн-Пт с 11:00 до 18:00</span>
                </p>
                <div style="border-top: 1px solid rgba(255,255,255,0.1); margin: 12px 0;"></div>
                <p style="font-size: 0.9rem; color: var(--text-secondary); margin: 0; line-height: 1.5; display: flex; align-items: flex-start; gap: 10px;">
                    <i class="fa-solid fa-circle-exclamation" style="color: var(--gold-primary); font-size: 1.1rem; margin-top: 2px;"></i>
                    <span>Обратите внимание: этот номер <strong>не предназначен для оформления предзаказов</strong>. Он работает для <strong>жалоб, предложений</strong> и общих вопросов по работе сети.</span>
                </p>
            </div>

            <div id="pv-phone-shop" hidden>
                <p id="pv-phone-address"></p>
                <p id="pv-phone-hours"></p>
            </div>
            <div style="display: flex; flex-wrap: wrap; gap: 12px;">
                <a href="tel:+79180642817" id="pv-phone-call" class="btn btn-lg" style="flex: 1; background: linear-gradient(135deg, #10b981, #059669); color: #fff; font-weight: 700; box-shadow: 0 4px 14px rgba(16, 185, 129, 0.35);">
                    <i class="fa-solid fa-phone"></i> Позвонить
                </a>
                <button class="btn btn-secondary btn-lg" style="flex: 1;" type="button" data-phone-close>
                    Закрыть
                </button>
            </div>
        </div>
    </dialog>
<script>
(function () {
    const dialog = document.getElementById('phone-info-modal');
    const title = document.getElementById('pv-phone-title');
    const number = document.getElementById('pv-phone-number');
    const officeInfo = document.getElementById('pv-phone-office');
    const shopInfo = document.getElementById('pv-phone-shop');
    const address = document.getElementById('pv-phone-address');
    const hours = document.getElementById('pv-phone-hours');
    const call = document.getElementById('pv-phone-call');

    document.addEventListener('click', function (event) {
        const link = event.target.closest('a[href^="tel:"]');
        if (!link || dialog.contains(link) || typeof dialog.showModal !== 'function') return;

        event.preventDefault();
        const href = link.getAttribute('href');
        const isOffice = href.replace(/[^0-9]/g, '') === '79180642817';
        title.textContent = isOffice ? 'Телефон офиса' : link.dataset.phoneShop || 'Телефон магазина';
        number.textContent = isOffice ? '+7 (918) 064-28-17' : link.dataset.phoneNumber || href.slice(4);
        officeInfo.hidden = !isOffice;
        address.textContent = link.dataset.phoneAddress || '';
        hours.textContent = link.dataset.phoneHours ? 'Режим работы: ' + link.dataset.phoneHours : '';
        shopInfo.hidden = isOffice || !(address.textContent || hours.textContent);
        call.setAttribute('href', href);
        if (!dialog.open) dialog.showModal();
    }, true);

    dialog.addEventListener('click', function (event) {
        if (event.target === dialog || event.target.closest('[data-phone-close]')) dialog.close();
    });
})();
</script>
