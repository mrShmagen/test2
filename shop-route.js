/* Store navigation shared by both Yandex Maps views. */
(function () {
    'use strict';
    function platform() {
        const ua = navigator.userAgent || '';
        if (/Android/i.test(ua)) return /Chrome\/\d+/i.test(ua) ? 'android-chrome' : 'mobile';
        if (/iPhone|iPad|iPod/i.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1)) return 'mobile';
        return 'desktop';
    }

    function urls(lat, lng) {
        if (typeof lat !== 'number' || typeof lng !== 'number' ||
            !Number.isFinite(lat) || !Number.isFinite(lng) ||
            Math.abs(lat) > 90 || Math.abs(lng) > 180) return null;
        const path = 'build_route_on_map?lat_to=' + lat + '&lon_to=' + lng;
        const maps = 'https://yandex.ru/maps/?rtext=~' + lat + ',' + lng + '&rtt=auto';
        return {
            maps,
            navi: 'yandexnavi://' + path,
            intent: 'intent://' + path + '#Intent;scheme=yandexnavi;package=ru.yandex.yandexnavi;S.browser_fallback_url=' + encodeURIComponent(maps) + ';end'
        };
    }

    function markup(lat, lng) {
        const route = urls(lat, lng);
        if (!route) return '';
        const href = route.maps.replace(/&/g, '&amp;');
        return '<a class="pv-shop-route" href="' + href + '" target="_blank" rel="noopener noreferrer" data-pv-route-lat="' + lat + '" data-pv-route-lng="' + lng + '"><i class="fa-solid fa-route" aria-hidden="true"></i> Построить маршрут</a>' +
            (platform() === 'desktop' ? '' : '<a class="pv-shop-route-fallback" href="' + href + '" target="_blank" rel="noopener noreferrer">Открыть в Яндекс Картах</a>');
    }

    let cancelPending = null;

    function tryScheme(route) {
        let timer;
        function cleanup() {
            clearTimeout(timer);
            document.removeEventListener('visibilitychange', onVisibility);
            window.removeEventListener('pagehide', cleanup);
            cancelPending = null;
        }
        function onVisibility() {
            if (document.hidden) cleanup();
        }
        cancelPending = cleanup;
        document.addEventListener('visibilitychange', onVisibility);
        window.addEventListener('pagehide', cleanup);
        timer = setTimeout(function () {
            const stillVisible = !document.hidden;
            cleanup();
            if (stillVisible) window.location.href = route.maps;
        }, 2200);
        try {
            window.location.href = route.navi;
        } catch (error) {
            cleanup();
            window.location.href = route.maps;
        }
    }

    document.addEventListener('click', function (event) {
        const link = event.target.closest && event.target.closest('a[data-pv-route-lat][data-pv-route-lng]');
        if (!link || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        const device = platform();
        if (device === 'desktop') return;
        const route = urls(Number(link.dataset.pvRouteLat), Number(link.dataset.pvRouteLng));
        if (!route) return;
        event.preventDefault();
        event.stopPropagation();
        if (cancelPending) cancelPending();
        if (device === 'android-chrome') {
            // Chrome handles the HTTPS fallback itself if Navigator is not installed.
            window.location.href = route.intent;
        } else {
            // Safari and other mobile browsers: launch on the user gesture.
            tryScheme(route);
        }
    }, true);

    window.PvShopRoute = { markup };
})();
