(function () {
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

        list.appendChild(wrapper.firstElementChild);
        builder.setAttribute('data-next-index', String(nextIndex + 1));
    }

    document.addEventListener('click', function (event) {
        var button = event.target.closest('.jas-sp-add-point-rule');
        if (!button) {
            return;
        }

        event.preventDefault();
        var builder = button.closest('.jas-sp-point-rules-builder');
        if (builder) {
            addPointRule(builder);
        }
    });
})();
