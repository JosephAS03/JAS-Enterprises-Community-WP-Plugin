(function () {
    document.querySelectorAll('.jas-sp-member-role-form').forEach(function (form) {
        var inputs = Array.from(form.querySelectorAll('input[type="checkbox"]:not(:disabled)'));
        var save = form.querySelector('button[type="submit"]');
        var discard = form.querySelector('button[type="reset"]');
        var status = form.querySelector('[data-role-status]');

        function render() {
            form.querySelectorAll('.jas-sp-member-category').forEach(function (group) {
                group.querySelector('[data-role-count]').textContent = group.querySelectorAll('input:checked').length;
            });
            var dirty = inputs.some(function (input) { return input.checked !== input.defaultChecked; });
            save.disabled = !dirty;
            discard.hidden = !dirty;
            status.textContent = dirty ? status.dataset.dirty : status.dataset.clean;
        }

        form.addEventListener('change', function (event) {
            var input = event.target;
            var group = input.closest('.jas-sp-member-category[data-mode="single"]');
            if (group && input.checked) {
                group.querySelectorAll('input[type="checkbox"]:not(:disabled)').forEach(function (other) {
                    if (other !== input) {
                        other.checked = false;
                    }
                });
            }
            render();
        });
        form.addEventListener('reset', function () {
            window.requestAnimationFrame(render);
        });
        window.addEventListener('pageshow', render);
        render();
    });

    document.querySelectorAll('[data-role-builder]').forEach(function (builder) {
        var list = builder.querySelector('[data-role-list]');
        var add = builder.querySelector('[data-add-role]');

        function updateRemove() {
            var buttons = list.querySelectorAll('[data-remove-role]');
            buttons.forEach(function (button) { button.disabled = buttons.length === 1; });
        }

        add.addEventListener('click', function () {
            var index = Number(builder.dataset.nextIndex);
            var template = builder.querySelector('template');
            list.insertAdjacentHTML('beforeend', template.innerHTML.replace(/__index__/g, String(index)));
            builder.dataset.nextIndex = index + 1;
            updateRemove();
            list.lastElementChild.querySelector('input').focus();
        });
        list.addEventListener('click', function (event) {
            var remove = event.target.closest('[data-remove-role]');
            if (remove && !remove.disabled) {
                remove.closest('[data-role-row]').remove();
                updateRemove();
                add.focus();
            }
        });
        updateRemove();
    });
    document.querySelectorAll('[data-recovery-scan]').forEach(function (form) {
        var mode = form.elements.recovery_mode;
        var from = form.elements.recovery_from;
        var batch = form.elements.recovery_batch_days;
        function updateMode() {
            var allTime = mode.value === 'all-time';
            from.closest('[data-recovery-range]').hidden = allTime;
            from.disabled = allTime;
            from.required = !allTime;
            form.elements.recovery_through.required = !allTime;
            batch.closest('[data-recovery-all-time]').hidden = !allTime;
            batch.disabled = !allTime;
        }
        mode.addEventListener('change', updateMode);
        updateMode();
    });

    document.querySelectorAll('[data-recovery-awards]').forEach(function (table) {
        var master = table.querySelector('[data-recovery-select-all]');
        var rows = Array.from(table.querySelectorAll('input[name="recovery_awards[]"]:not([data-recovery-review])'));
        if (!rows.length) return;
        master.closest('[data-recovery-select-label]').hidden = false;
        master.addEventListener('change', function () {
            rows.forEach(function (input) { input.checked = master.checked; });
        });
        table.addEventListener('change', function (event) {
            if (event.target === master) return;
            master.checked = rows.every(function (input) { return input.checked; });
            master.indeterminate = !master.checked && rows.some(function (input) { return input.checked; });
        });
    });
})();
