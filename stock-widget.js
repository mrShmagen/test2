(() => {
    const stock = window.stockSummary;
    if (!stock || typeof stock !== 'object') return;

    const dialog = document.createElement('dialog');
    dialog.className = 'pv-stock-dialog';
    dialog.setAttribute('aria-labelledby', 'pv-stock-dialog-title');
    dialog.innerHTML = `
        <div class="pv-stock-dialog-body">
            <div class="pv-stock-dialog-header">
                <h2 id="pv-stock-dialog-title">Наличие по магазинам</h2>
                <form method="dialog"><button type="submit" aria-label="Закрыть" autofocus>×</button></form>
            </div>
            <p class="pv-stock-product-name"></p>
            <div class="pv-stock-results" aria-live="polite"></div>
        </div>
    `;
    document.body.appendChild(dialog);

    const results = dialog.querySelector('.pv-stock-results');
    const productName = dialog.querySelector('.pv-stock-product-name');
    dialog.addEventListener('click', event => {
        if (event.target === dialog) dialog.close();
    });

    function renderShops(shops) {
        if (!shops.length) {
            results.textContent = 'Список магазинов пуст.';
            return;
        }

        const list = document.createElement('ul');
        for (const shop of shops) {
            const item = document.createElement('li');
            const name = document.createElement('strong');
            const address = document.createElement('span');
            const status = document.createElement('span');
            const available = Number(shop.quantity) > 0;
            const price = Number(shop.price);
            name.textContent = shop.name;
            address.textContent = shop.address || '';
            status.classList.toggle('is-available', available);
            status.textContent = available ? 'В наличии' : 'Нет в наличии';
            if (available && price > 0) {
                status.textContent += ' · ' + price.toLocaleString('ru-RU') + ' ₽';
            }
            item.append(name, address, status);
            list.appendChild(item);
        }
        results.replaceChildren(list);
    }

    let requestId = 0;
    async function openStock(productId, name) {
        productName.textContent = name;
        results.textContent = 'Загрузка наличия…';
        if (!dialog.open) dialog.showModal();

        const currentRequest = ++requestId;
        try {
            const response = await fetch('index.php?api=product_stock&product_id=' + encodeURIComponent(productId));
            const result = await response.json();
            if (!response.ok || !result.success || !Array.isArray(result.data)) {
                throw new Error('Stock unavailable');
            }
            if (dialog.open && currentRequest === requestId) renderShops(result.data);
        } catch {
            if (dialog.open && currentRequest === requestId) {
                results.textContent = 'Не удалось загрузить наличие. Закройте окно и попробуйте ещё раз.';
            }
        }
    }

    const cardBodies = {
        '.product-card': '.product-content',
        '.product-page-info': null,
        '.related-card': '.related-card-body',
        '.favorite-card': '.favorite-card-body'
    };

    for (const [selector, bodySelector] of Object.entries(cardBodies)) {
        for (const card of document.querySelectorAll(selector + '[data-product-id]')) {
            const body = bodySelector ? card.querySelector(bodySelector) : card;
            if (!body || body.querySelector('.pv-stock-label')) continue;

            const count = Number(stock[card.dataset.productId]?.cnt) || 0;
            const label = document.createElement('button');
            label.type = 'button';
            label.setAttribute('aria-haspopup', 'dialog');
            label.className = 'pv-stock-label';
            label.classList.toggle('is-available', count > 0);
            label.textContent = count > 0
                ? `В наличии в ${count} ${count === 1 ? 'магазине' : 'магазинах'}`
                : 'Нет в наличии';
            const title = body.querySelector('.product-title, .product-page-title, .related-card-title, .favorite-card-title');
            label.addEventListener('click', event => {
                event.preventDefault();
                event.stopPropagation();
                openStock(card.dataset.productId, title?.textContent.trim() || '');
            });
            body.appendChild(label);
        }
    }
})();
