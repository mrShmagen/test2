(() => {
    const stock = window.stockSummary;
    const lowStockNote = 'Фактическое наличие уточняйте в магазине.';
    const shopCountText = count => `в ${count} ${count % 10 === 1 && count % 100 !== 11 ? 'магазине' : 'магазинах'}`;
    function makeLowStockNote() {
        const note = document.createElement('span');
        note.className = 'stock-low-note';
        note.textContent = lowStockNote;
        return note;
    }
    if (!stock || typeof stock !== 'object') return;

    const dialog = document.createElement('dialog');
    dialog.className = 'pv-stock-dialog';
    dialog.setAttribute('aria-labelledby', 'pv-stock-dialog-title');
    dialog.innerHTML = `
        <div class="pv-stock-dialog-body">
            <div class="pv-stock-dialog-header">
                <h2 id="pv-stock-dialog-title"><i class="fa-solid fa-store" aria-hidden="true" style="color:var(--gold-primary)"></i> Наличие в магазинах</h2>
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

    let pageScrollY = null;
    function lockPageScroll(scrollY) {
        if (pageScrollY !== null) return;
        pageScrollY = scrollY;
        document.body.style.setProperty('--pv-stock-page-offset', -pageScrollY + 'px');
        document.documentElement.classList.add('pv-stock-scroll-locked');
    }

    dialog.addEventListener('close', () => {
        if (dialog.open || pageScrollY === null) return;
        document.documentElement.classList.remove('pv-stock-scroll-locked');
        document.body.style.removeProperty('--pv-stock-page-offset');
        window.scrollTo({ top: pageScrollY, behavior: 'instant' });
        pageScrollY = null;
    });

    function fitShopText() {
        if (!dialog.open) return;
        for (const line of results.querySelectorAll('.stock-shop-name, .stock-shop-addr')) {
            line.style.fontSize = '';
            line.classList.remove('stock-shop-wrap');
            if (line.scrollWidth <= line.clientWidth) continue;

            const original = parseFloat(getComputedStyle(line).fontSize);
            const minimum = Math.min(10, original);
            for (let size = Math.max(minimum, original - 0.5); ; size = Math.max(minimum, size - 0.5)) {
                line.style.fontSize = size + 'px';
                if (line.scrollWidth <= line.clientWidth || size === minimum) break;
            }
            if (line.scrollWidth > line.clientWidth) line.classList.add('stock-shop-wrap');
        }
    }

    window.addEventListener('resize', fitShopText);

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
            const low = available && Number(shop.is_low_stock) === 1;
            const price = Number(shop.price);
            name.textContent = shop.name;
            address.textContent = shop.address || '';
            status.textContent = low ? 'Заканчивается' : (available ? 'В наличии' : 'Нет в наличии');
            item.className = 'stock-shop-row';
            name.className = 'stock-shop-name';
            address.className = 'stock-shop-addr';
            const location = document.createElement('div');
            location.className = 'stock-shop-location';
            location.append(name, address);
            const info = document.createElement('div');
            info.className = 'stock-shop-price';
            if (available && price > 0) {
                const amount = document.createElement('div');
                amount.className = 'p-val';
                amount.textContent = price.toLocaleString('ru-RU') + ' ₽';
                info.appendChild(amount);
            }
            status.className = low ? 'p-status stock-low' : (available ? 'p-status stock-in' : 'p-status stock-out');
            info.appendChild(status);
            item.append(location, info);
            if (low) {
                item.classList.add('stock-shop-low-row');
                item.appendChild(makeLowStockNote());
            }
            list.appendChild(item);
        }
        results.replaceChildren(list);
        fitShopText();
        document.fonts?.ready.then(fitShopText);
    }

    let requestId = 0;
    async function openStock(productId, name) {
        productName.textContent = name;
        results.textContent = 'Загрузка наличия…';
        if (!dialog.open) {
            const scrollY = window.scrollY;
            dialog.showModal();
            lockPageScroll(scrollY);
        }
        dialog.scrollTop = 0;

        const currentRequest = ++requestId;
        try {
            const response = await fetch('index.php?api=product_stock&product_id=' + encodeURIComponent(productId), {cache: 'no-store'});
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

            const summary = stock[card.dataset.productId];
            const count = Number(summary?.cnt) || 0;
            const lowCount = Math.max(0, Math.min(count, Number(summary?.low_cnt) || 0));
            const inCount = count - lowCount;
            const label = document.createElement('button');
            label.type = 'button';
            label.setAttribute('aria-haspopup', 'dialog');
            label.className = 'pv-stock-label stock-badge';
            label.classList.toggle('stock-empty', count <= 0);
            label.innerHTML = '<span class="sb-label"><i class="fa-solid fa-store" aria-hidden="true"></i> Наличие:</span><strong></strong>';
            label.classList.toggle('stock-low-only', lowCount > 0 && inCount === 0);
            label.classList.toggle('is-available', inCount > 0);
            const mainStatus = label.querySelector('strong');
            mainStatus.textContent = inCount > 0 ? shopCountText(inCount)
                : lowCount > 0 ? 'Заканчивается ' + shopCountText(lowCount) : 'Нет в наличии';
            if (lowCount > 0) {
                if (inCount > 0) {
                    const lowStatus = document.createElement('strong');
                    lowStatus.className = 'stock-low';
                    lowStatus.textContent = 'Заканчивается ' + shopCountText(lowCount);
                    label.appendChild(lowStatus);
                }
                label.appendChild(makeLowStockNote());
            }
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
