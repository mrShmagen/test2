(() => {
    const stock = window.stockSummary;
    if (!stock || typeof stock !== 'object') return;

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
            const label = document.createElement('div');
            label.className = 'pv-stock-label';
            label.classList.toggle('is-available', count > 0);
            label.textContent = count > 0
                ? `В наличии в ${count} ${count === 1 ? 'магазине' : 'магазинах'}`
                : 'Нет в наличии';
            body.appendChild(label);
        }
    }
})();
