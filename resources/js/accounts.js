for (const form of document.querySelectorAll('form[data-account-form]')) {
    let submitterInput;
    let status;
    const disabled = [];

    form.addEventListener('submit', (event) => {
        if (status) {
            event.preventDefault();
            return;
        }

        const button = event.submitter;
        if (button?.name) {
            submitterInput = document.createElement('input');
            submitterInput.type = 'hidden';
            submitterInput.name = button.name;
            submitterInput.value = button.value;
            form.append(submitterInput);
        }

        for (const submit of form.querySelectorAll('button[type="submit"]:enabled')) {
            submit.disabled = true;
            disabled.push(submit);
        }

        status = document.createElement('span');
        status.setAttribute('role', 'status');
        status.textContent = document.body.dataset.accountLoading;
        form.append(status);
    });

    window.addEventListener('pageshow', () => {
        submitterInput?.remove();
        status?.remove();
        status = undefined;
        for (const button of disabled.splice(0)) button.disabled = false;
    });
}

for (const form of document.querySelectorAll('[data-permissions]')) {
    const boxes = [...form.querySelectorAll('input[type="checkbox"]')];
    const keyed = new Map(boxes.map((box) => [box.value, box]));
    const summary = form.querySelector('[data-grant-summary]');

    const render = () => {
        summary.replaceChildren(...boxes.filter((box) => box.checked).map((box) => {
            const item = document.createElement('li');
            item.textContent = box.closest('label').textContent.trim();
            return item;
        }));
    };

    const grant = (box) => {
        box.checked = true;
        const dependency = keyed.get(box.dataset.dependency);
        if (dependency) dependency.checked = true;
    };

    form.addEventListener('change', (event) => {
        const box = event.target;
        if (!boxes.includes(box)) return;
        if (box.checked) grant(box);
        else for (const other of boxes) {
            if (other.dataset.dependency === box.value) other.checked = false;
        }
        render();
    });

    for (const button of form.querySelectorAll('[data-select]')) {
        button.addEventListener('click', () => {
            if (button.dataset.select === 'clear') {
                for (const box of boxes) box.checked = false;
            } else if (button.dataset.select === 'all') {
                for (const box of boxes.filter((input) => !input.closest('[data-protected]'))) grant(box);
            } else {
                for (const box of button.closest('fieldset').querySelectorAll('input[type="checkbox"]')) grant(box);
            }
            render();
        });
    }

    render();
}
