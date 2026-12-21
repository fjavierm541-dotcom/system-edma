document.addEventListener('DOMContentLoaded', () => {
    const element = document.querySelector('[data-edma-hero-carousel]');

    if (!element || element.querySelectorAll('.carousel-item').length < 2) {
        return;
    }

    const prefersReducedMotion = window.matchMedia(
        '(prefers-reduced-motion: reduce)',
    ).matches;
    const carousel = window.bootstrap.Carousel.getOrCreateInstance(element, {
        interval: prefersReducedMotion ? false : 6000,
        pause: 'hover',
        ride: false,
        touch: true,
        wrap: true,
    });
    const toggle = element.querySelector('[data-edma-carousel-toggle]');

    if (!toggle) {
        return;
    }

    const icon = toggle.querySelector('i');
    const label = toggle.querySelector('span');
    let isPaused = prefersReducedMotion;

    const renderState = () => {
        toggle.setAttribute('aria-pressed', String(isPaused));
        toggle.setAttribute(
            'aria-label',
            isPaused
                ? 'Reanudar reproducción automática'
                : 'Pausar reproducción automática',
        );
        icon.className = isPaused ? 'bi bi-play-fill' : 'bi bi-pause-fill';
        label.textContent = isPaused ? 'Reanudar' : 'Pausar';
    };

    toggle.addEventListener('click', () => {
        isPaused = !isPaused;

        if (isPaused) {
            carousel.pause();
        } else {
            carousel.cycle();
        }

        renderState();
    });

    if (!isPaused) {
        carousel.cycle();
    }

    renderState();
});
