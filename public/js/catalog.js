(() => {
    const form = document.querySelector('#catalog-filters');
    const search = document.querySelector('#catalog-search');

    if (!(form instanceof HTMLFormElement) || !(search instanceof HTMLInputElement)) {
        return;
    }

    let debounceTimer;
    search.addEventListener('input', () => {
        window.clearTimeout(debounceTimer);
        debounceTimer = window.setTimeout(() => form.requestSubmit(), 350);
    });

    form.querySelectorAll('select').forEach((select) => {
        select.addEventListener('change', () => {
            window.clearTimeout(debounceTimer);
            form.requestSubmit();
        });
    });
})();
