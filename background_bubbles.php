<?php if (is_file(__DIR__."/seasonal_newyear.php") && (include __DIR__."/seasonal_newyear.php") === true) return; ?>
<ul class="bg-bubbles" aria-hidden="true"></ul>
<script>
(function initBubbles() {
    const container = document.currentScript.previousElementSibling;
    if (!container) return;

    // На мобильных делаем меньше пузырьков, чтобы не грузить процессор
    const isMobile = window.innerWidth < 768;
    const count = isMobile ? 24 : 60;

    for (let i = 0; i < count; i++) {
        const li = document.createElement('li');

        const size = Math.random() * 18 + 4;   // случайный размер 4–22px
        const left = Math.random() * 100;      // случайная позиция по горизонтали
        const duration = Math.random() * 15 + 10; // скорость 10–25с
        const delay = Math.random() * 15;      // случайная задержка

        li.style.width = `${size}px`;
        li.style.height = `${size}px`;
        li.style.left = `${left}%`;
        li.style.animationDuration = `${duration}s`;
        li.style.animationDelay = `-${delay}s`; // отрицательная задержка раскидывает их сразу

        container.appendChild(li);
    }
})();
</script>
