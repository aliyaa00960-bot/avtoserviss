const search = document.querySelector('#search');
const filter = document.querySelector('#filter');
let filterTimer;

function applyFilters() {
    const query  = (search?.value || '').trim().toLocaleLowerCase('ru');
    const status = filter?.value || '';

    document.querySelectorAll('.admin-card').forEach(card => {
        const matchesText   = (card.dataset.search || '')
                                 .toLocaleLowerCase('ru')
                                 .includes(query);
        const matchesStatus = !status || card.dataset.status === status;

        card.hidden = !(matchesText && matchesStatus);
    });
}

search?.addEventListener('input', () => {
    clearTimeout(filterTimer);
    filterTimer = setTimeout(applyFilters, 160);
});

filter?.addEventListener('change', applyFilters);

document.querySelectorAll('input[type="date"]').forEach(input => {
    const today      = new Date();
    const localToday = new Date(
        today.getTime() - today.getTimezoneOffset() * 60000
    ).toISOString().slice(0, 10);

    input.min = localToday;
});

document.querySelectorAll('form').forEach(form => {
    form.addEventListener('submit', event => {
        if (!form.checkValidity()) {
            event.preventDefault();
            form.reportValidity();
            return;
        }

        const button = form.querySelector('button[type="submit"],button:not([type])');

        if (button) {
            button.disabled         = true;
            button.dataset.oldText  = button.textContent;
            button.textContent      = 'Отправка…';
        }
    });
});


const revealItems = document.querySelectorAll('.services article, .request, .form-wrap');

if ('IntersectionObserver' in window) {
    const observer = new IntersectionObserver(entries => {
        entries.forEach(entry => {
            if (entry.isIntersecting) {
                entry.target.classList.add('visible');
                observer.unobserve(entry.target);
            }
        });
    }, { threshold: 0.08 });

    revealItems.forEach(item => {
        item.classList.add('reveal');
        observer.observe(item);
    });
} else {
    revealItems.forEach(item => item.classList.add('visible'));
}