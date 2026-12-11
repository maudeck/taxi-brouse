(function () {
    var form = document.querySelector('[data-seat-booking]');
    if (!form) {
        return;
    }

    var formatter = new Intl.NumberFormat('fr-FR');
    var lines = form.querySelector('[data-ticket-lines]');
    var totalOutput = form.querySelector('[data-ticket-total]');
    var status = form.querySelector('[data-ticket-status]');

    function updateTicket() {
        var total = 0;
        var selectedCount = 0;
        var ticketItems = [];

        form.querySelectorAll('[data-departure-card]').forEach(function (card) {
            var selected = Array.from(card.querySelectorAll('.seat-input:checked'));
            if (selected.length === 0) {
                return;
            }

            var price = Number.parseInt(card.dataset.price || '0', 10);
            total += price * selected.length;
            selectedCount += selected.length;

            var item = document.createElement('li');
            item.className = 'ticket-item';

            var route = document.createElement('strong');
            route.textContent = card.dataset.route || '';
            item.appendChild(route);

            var date = document.createElement('span');
            date.textContent = card.dataset.date || '';
            item.appendChild(date);

            var seatNumbers = selected.map(function (seat) {
                return seat.value;
            }).sort(function (first, second) {
                return Number(first) - Number(second);
            });
            var seatSummary = document.createElement('span');
            seatSummary.textContent = 'Place(s) : ' + seatNumbers.join(', ');
            item.appendChild(seatSummary);

            var priceSummary = document.createElement('span');
            priceSummary.textContent = selected.length + ' × ' + formatter.format(price) + ' Ar';
            item.appendChild(priceSummary);

            ticketItems.push(item);
        });

        lines.replaceChildren();
        if (ticketItems.length === 0) {
            var empty = document.createElement('li');
            empty.className = 'ticket-empty';
            empty.textContent = 'Aucune place sélectionnée';
            lines.appendChild(empty);
            status.textContent = 'Choisissez vos places pour calculer le total.';
        } else {
            ticketItems.forEach(function (item) {
                lines.appendChild(item);
            });
            status.textContent = selectedCount + ' place(s) sélectionnée(s).';
        }

        totalOutput.textContent = formatter.format(total) + ' Ar';
    }

    form.addEventListener('change', function (event) {
        if (event.target && event.target.matches('.seat-input')) {
            updateTicket();
        }
    });

    updateTicket();
}());
