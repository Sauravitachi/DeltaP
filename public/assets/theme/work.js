(() => {
    // Add and edit forms: <button data-form="id" data-values='{"title": "..."}'>
    const openForm = (id, values = {}) => {
        const modal = document.getElementById(id);
        const form = modal.querySelector('form');
        const editing = Boolean(values._id);

        form.reset();
        for (const field of form.elements) {
            const name = field.name?.replace('[]', '');
            if (!name || ['_token', '_form', '_method'].includes(name)) continue;
            const value = values[name];
            if (field.type === 'checkbox') field.checked = [].concat(value ?? []).map(String).includes(field.value);
            else if (field.tagName !== 'SELECT' || value != null) field.value = value ?? '';
        }
        form.action = editing ? form.dataset.update.replace('__id__', encodeURIComponent(values._id)) : form.dataset.store;
        form.elements._method.value = editing ? 'PUT' : 'POST';
        modal.querySelector('.modal-title').textContent = editing ? form.dataset.title.replace('New', 'Edit') : form.dataset.title;
        bootstrap.Modal.getOrCreateInstance(modal).show();
    };

    document.addEventListener('click', (event) => {
        const opener = event.target.closest('[data-form]');
        if (opener) {
            // Errors belong to the form as it was sent, not to the next one opened
            document.querySelector(`#${opener.dataset.form} .alert`)?.remove();
            openForm(opener.dataset.form, JSON.parse(opener.dataset.values || '{}'));
        }

        const all = event.target.closest('[data-check-all]');
        if (all) {
            const boxes = [...all.closest('form').elements].filter((el) => el.name === all.dataset.checkAll);
            const on = boxes.some((box) => !box.checked);
            boxes.forEach((box) => { box.checked = on; });
        }
    });

    // tabler.min.js is deferred, so Bootstrap is ready only after the page has loaded
    window.addEventListener('load', () => {
        const failed = document.querySelector('form[data-reopen]');
        if (failed) openForm(failed.closest('.modal').id, JSON.parse(failed.dataset.reopen));
    });

    // Search boxes that filter what is on the page
    const find = (input) => {
        const key = input.dataset.find.slice(1, -1);
        const text = input.value.trim().toLowerCase();
        document.querySelectorAll(input.dataset.find).forEach((el) => { el.hidden = !el.getAttribute(key).includes(text); });
    };
    document.addEventListener('input', (event) => event.target.matches('[data-find]') && find(event.target));

    // Keep a page live: <div data-refresh="30">
    const live = document.querySelector('[data-refresh]');
    if (live) {
        setInterval(async () => {
            if (document.hidden || live.contains(document.activeElement)) return;
            try {
                const response = await fetch(location.href, { headers: { Accept: 'text/html' } });
                if (!response.ok || response.redirected) return;
                const page = new DOMParser().parseFromString(await response.text(), 'text/html');
                const fresh = page.querySelector('[data-refresh]');
                const typed = live.querySelector('[data-find]')?.value;
                if (!fresh || live.contains(document.activeElement)) return;
                live.innerHTML = fresh.innerHTML;
                const input = live.querySelector('[data-find]');
                if (input && typed) { input.value = typed; find(input); }
            } catch { /* offline: try again next time */ }
        }, live.dataset.refresh * 1000);
    }

    // Board: drag a deal to another stage
    const board = document.querySelector('[data-board]');
    if (!board) return;
    let card = null;
    const clear = () => board.querySelectorAll('.is-over').forEach((el) => el.classList.remove('is-over'));

    board.addEventListener('dragstart', (event) => {
        card = event.target.closest('.work-deal');
        event.dataTransfer.effectAllowed = 'move';
        event.dataTransfer.setData('text/plain', card.dataset.id);
        card.classList.add('is-moving');
    });
    board.addEventListener('dragend', () => { card?.classList.remove('is-moving'); card = null; clear(); });
    board.addEventListener('dragover', (event) => {
        const column = event.target.closest('[data-stage]');
        if (!card || !column) return;
        event.preventDefault();
        if (!column.classList.contains('is-over')) { clear(); column.classList.add('is-over'); }
    });
    board.addEventListener('drop', async (event) => {
        const column = event.target.closest('[data-stage]');
        if (!card || !column) return;
        event.preventDefault();
        const moved = card;
        if (moved.parentElement === column) return;
        column.querySelector('header').after(moved);
        try {
            const response = await fetch(board.dataset.move.replace('__id__', moved.dataset.id), {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.getElementById('csrf').content },
                body: JSON.stringify({ stage: column.dataset.stage }),
            });
            if (!response.ok) throw new Error(response.status);
        } catch {
            toast?.open({ type: 'error', message: 'The deal could not be moved. Please try again.' });
            await new Promise((resolve) => setTimeout(resolve, 1500));
        }
        location.reload(); // totals and percentages
    });
})();
