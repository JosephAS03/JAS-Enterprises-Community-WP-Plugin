(function () {
    function updateRule(row) {
        var event = row.querySelector('[data-rule-event]').value;
        row.querySelectorAll('[data-rule-for]').forEach(function (label) {
            label.hidden = !label.dataset.ruleFor.split(' ').includes(event);
            label.querySelector('input').disabled = label.hidden;
        });
        row.querySelectorAll('[data-rule-include]').forEach(function (label) {
            label.hidden = event === 'weekly_post_days';
        });
        row.querySelectorAll('[data-rule-exclude]').forEach(function (label) {
            label.hidden = event !== 'weekly_post_days';
        });
    }

    function updateEmpty(builder) {
        builder.querySelector('.jas-sp-rule-empty').hidden = !!builder.querySelector('.jas-sp-config-row-points');
    }

    function addPointRule(builder) {
        var template = builder.querySelector('.jas-sp-point-rule-template');
        var list = builder.querySelector('.jas-sp-point-rule-list');
        if (!template || !list) {
            return;
        }

        var nextIndex = parseInt(builder.getAttribute('data-next-index') || '0', 10);
        var html = template.innerHTML.replace(/__index__/g, String(nextIndex));
        var wrapper = document.createElement('div');
        wrapper.innerHTML = html.trim();
        if (!wrapper.firstElementChild) {
            return;
        }

        var row = wrapper.firstElementChild;
        list.appendChild(row);
        builder.setAttribute('data-next-index', String(nextIndex + 1));
        updateRule(row);
        updateEmpty(builder);
        row.querySelector('input[type="text"]').focus();
    }

    document.querySelectorAll('.jas-sp-config-row-points').forEach(updateRule);

    document.addEventListener('change', function (event) {
        if (event.target.matches('[data-rule-event]')) {
            updateRule(event.target.closest('.jas-sp-config-row-points'));
        }
    });

    document.addEventListener('click', function (event) {
        var button = event.target.closest('.jas-sp-add-point-rule, .jas-sp-remove-point-rule');
        if (!button) {
            return;
        }

        var builder = button.closest('.jas-sp-point-rules-builder');
        if (!builder) {
            return;
        }
        if (button.classList.contains('jas-sp-add-point-rule')) {
            addPointRule(builder);
        } else {
            button.closest('.jas-sp-config-row-points').remove();
            updateEmpty(builder);
            builder.querySelector('.jas-sp-add-point-rule').focus();
        }
    });
})();
