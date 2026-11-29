(function () {
    'use strict';

    if (window.PivlandStockWidgetLoaded) return;
    window.PivlandStockWidgetLoaded = true;

    var css = '.stock-badge{display:flex;flex-direction:column;align-items:flex-start;margin-top:10px;padding:5px 9px;border-radius:6px;background:rgba(16,185,129,.08);border:1px solid rgba(16,185,129,.3);color:#10b981;font-size:.7rem;line-height:1.25;cursor:pointer;width:fit-content;max-width:100%;position:relative;z-index:2}.stock-badge:hover{background:rgba(16,185,129,.16);border-color:#10b981}.stock-badge .sb-label{color:var(--text-secondary,#aaa);font-size:.68rem}.stock-badge .sb-label i{margin-right:4px}.stock-badge strong{font-size:.76rem;color:#10b981}.stock-badge.stock-empty{background:rgba(239,68,68,.08);border-color:rgba(239,68,68,.3);cursor:default}.stock-badge.stock-empty strong{color:#ef4444}.stock-modal-box{max-width:560px}.stock-shop-row{display:flex;justify-content:space-between;align-items:center;padding:12px 0;border-bottom:1px solid var(--border-color,#2a3344);gap:12px}.stock-shop-row:last-child{border-bottom:none}.stock-shop-name{font-weight:600;color:var(--gold-light,#fbbf24)}.stock-shop-addr{font-size:.78rem;color:var(--text-muted,#888);margin-top:2px}.stock-shop-price{text-align:right;white-space:nowrap}.stock-shop-price .p-val{font-weight:700;color:var(--gold-light,#fbbf24);font-size:1rem}.stock-shop-price .p-status{font-size:.72rem}.stock-in{color:#10b981}.stock-out{color:#ef4444}.price-from{font-size:.72em;color:var(--text-muted,#888);font-weight:400;margin-right:2px}';
    var style = document.createElement('style');
    style.textContent = css;
    document.head.appendChild(style);

    if (!document.getElementById('stock-modal')) {
        var modal = document.createElement('div');
        modal.id = 'stock-modal';
        modal.className = 'modal-overlay';
        modal.innerHTML = '<div class="modal-box stock-modal-box"><button class="modal-close" type="button" aria-label="Закрыть"><i class="fa-solid fa-xmark"></i></button><h3 style="margin-bottom:6px"><i class="fa-solid fa-store" style="color:var(--gold-primary,#f59e0b)"></i> Наличие в магазинах</h3><p id="stock-modal-subtitle" style="color:var(--text-secondary,#aaa);font-size:.85rem;margin-bottom:18px"></p><div id="stock-modal-body"><p style="text-align:center">Загрузка...</p></div></div>';
        document.body.appendChild(modal);
        modal.querySelector('.modal-close').addEventListener('click', function () { modal.classList.remove('active'); });
    }

    function esc(value) {
        return String(value == null ? '' : value).replace(/[&<>"']/g, function (c) {
            return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];
        });
    }

    function findPriceEl(card) {
        var candidates = card.querySelectorAll('.product-price,.card-price,.price,.price-value,.favorite-card-price,.related-card-price');
        if (candidates.length) return candidates[0];
        var found = null;
        card.querySelectorAll('*').forEach(function (el) {
            if (found || el.children.length) return;
            var t = (el.textContent || '').trim();
            if (t.indexOf('₽') !== -1 && /[0-9]/.test(t)) found = el;
        });
        return found;
    }

    function getProductId(card) {
        var id = card.dataset.productId || card.dataset.id;
        if (id) return id;
        var link = card.querySelector('a[href*="product.php?id="]');
        if (link) {
            var match = (link.getAttribute('href') || '').match(/[?&]id=(\d+)/);
            if (match) return match[1];
        }
        var button = card.querySelector('[onclick*="addToCart"]');
        if (button) {
            var btnMatch = (button.getAttribute('onclick') || '').match(/addToCart\(\s*(\d+)/);
            if (btnMatch) return btnMatch[1];
        }
        return null;
    }

    function openStockModal(productId) {
        var modal = document.getElementById('stock-modal');
        var body = document.getElementById('stock-modal-body');
        if (!modal || !body) return;
        body.innerHTML = '<p style="text-align:center;color:var(--text-secondary)">Загрузка...</p>';
        modal.classList.add('active');

        fetch('index.php?action=product_stock&product_id=' + encodeURIComponent(productId))
            .then(function (response) { return response.json(); })
            .then(function (result) {
                if (!result || !result.success || !Array.isArray(result.data) || !result.data.length) {
                    body.innerHTML = '<p style="text-align:center;color:var(--text-secondary)">Нет данных о наличии</p>';
                    return;
                }
                var html = '';
                result.data.forEach(function (shop) {
                    var quantity = Number(shop.quantity) || 0;
                    var price = Number(shop.price) || 0;
                    html += '<div class="stock-shop-row"><div><div class="stock-shop-name">' + esc(shop.name || 'Магазин') + '</div><div class="stock-shop-addr">' + esc(shop.address || '') + '</div></div><div class="stock-shop-price">';
                    if (quantity > 0) {
                        if (window.pricesEnabled && price > 0) html += '<div class="p-val">' + price.toFixed(0) + ' ₽</div>';
                        html += '<div class="p-status stock-in">в наличии</div>';
                    } else {
                        html += '<div class="p-val" style="color:#ef4444">—</div><div class="p-status stock-out">нет в наличии</div>';
                    }
                    html += '</div></div>';
                });
                body.innerHTML = html;
            })
            .catch(function () {
                body.innerHTML = '<p style="text-align:center;color:#ef4444">Ошибка загрузки</p>';
            });
    }

    function enhanceCards() {
        var selectors = ['.product-card','.beer-card','.product-item','.card.product','[data-product-card]','.favorite-card','.related-card','.product-page-info[data-product-id]'];
        var cards = [];
        selectors.forEach(function (selector) {
            document.querySelectorAll(selector).forEach(function (card) {
                if (cards.indexOf(card) === -1) cards.push(card);
            });
        });

        cards.forEach(function (card) {
            if (card.dataset.stockEnhanced === '1' || card.closest('#cart-drawer,.cart-drawer,.cart-item,#stock-modal')) return;
            var productId = getProductId(card);
            if (!productId) return;

            var summary = (window.stockSummary || {})[productId] || {};
            var count = parseInt(summary.cnt || 0, 10);
            var priceEl = findPriceEl(card);
            var badge = document.createElement('div');
            badge.className = 'stock-badge';

            if (count > 0) {
                var word = (count % 10 === 1 && count % 100 !== 11) ? 'магазине' : 'магазинах';
                badge.innerHTML = '<span class="sb-label"><i class="fa-solid fa-store"></i> Наличие:</span><strong>в ' + count + ' ' + word + '</strong>';
                badge.addEventListener('click', function (event) {
                    event.preventDefault();
                    event.stopPropagation();
                    openStockModal(productId);
                });
                if (window.pricesEnabled && priceEl && !priceEl.querySelector('.price-from')) {
                    priceEl.insertAdjacentHTML('afterbegin', '<span class="price-from">от </span>');
                }
            } else {
                badge.classList.add('stock-empty');
                badge.innerHTML = '<span class="sb-label"><i class="fa-solid fa-store"></i> Наличие:</span><strong>Нет в наличии</strong>';
            }

            var footer = card.querySelector('.product-footer');
            var body = card.querySelector('.favorite-card-body,.related-card-body');
            var priceRow = card.querySelector('.product-page-price-row');
            if (footer && footer.parentNode) footer.parentNode.insertBefore(badge, footer.nextSibling);
            else if (body) body.appendChild(badge);
            else if (priceRow && priceRow.parentNode) priceRow.parentNode.insertBefore(badge, priceRow.nextSibling);
            else card.appendChild(badge);

            card.dataset.stockEnhanced = '1';
        });
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', enhanceCards);
    else enhanceCards();

    var observer = new MutationObserver(function () {
        if (observer._pending) return;
        observer._pending = true;
        requestAnimationFrame(function () {
            observer._pending = false;
            enhanceCards();
        });
    });
    observer.observe(document.body, {childList:true, subtree:true});
})();