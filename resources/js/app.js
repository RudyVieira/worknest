import Alpine from 'alpinejs';

window.Alpine = Alpine;

Alpine.start();

// <button data-confirm="…"> : asks before submitting (inline onclick is blocked by the CSP)
document.addEventListener('click', (event) => {
    const button = event.target.closest('[data-confirm]');

    if (button && !window.confirm(button.dataset.confirm)) {
        event.preventDefault();
    }
});
