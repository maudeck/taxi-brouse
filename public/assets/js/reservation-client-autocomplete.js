(function () {
    var picker = document.querySelector('[data-client-autocomplete]');
    if (!picker) {
        return;
    }

    var form = picker.closest('form');
    var input = picker.querySelector('#client-search');
    var datalist = picker.querySelector('#client-options');
    var select = picker.querySelector('#client_id');
    var selectionStatus = picker.querySelector('[data-client-selection]');
    var initialLabel = picker.querySelector('[data-selected-client-label]');

    if (!form || !input || !datalist || !select || !selectionStatus || !initialLabel) {
        return;
    }

    function syncSelection() {
        var option = Array.from(datalist.options).find(function (candidate) {
            return candidate.value === input.value;
        });

        if (option) {
            select.value = option.dataset.clientId || '';
            input.setCustomValidity('');
            selectionStatus.textContent = 'Client sélectionné : ' + (option.dataset.clientLabel || option.value);
        } else {
            select.value = '';
            input.setCustomValidity(
                input.value === '' ? '' : 'Choisissez un client parmi les suggestions.'
            );
            selectionStatus.textContent = input.value === ''
                ? ''
                : 'Sélectionnez un client dans les suggestions.';
        }
    }

    input.value = initialLabel.value;
    select.required = false;
    input.required = true;
    picker.classList.add('is-enhanced');
    input.addEventListener('input', syncSelection);
    input.addEventListener('change', syncSelection);
    form.addEventListener('submit', syncSelection);
    syncSelection();
}());
