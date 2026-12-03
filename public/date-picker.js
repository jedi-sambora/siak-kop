function kendoDateField(prefix, name, label) {
    return `
        <div class="iso-date-field">
            <label for="${prefix}-${name}">${label}</label>
            <span class="k-datepicker k-input k-input-md k-rounded-md k-input-solid iso-date-control kendo-date-picker">
                <input class="k-input-inner" type="text" id="${prefix}-${name}" name="${name}" placeholder="YYYY-MM-DD"
                    title="Format YYYY-MM-DD" pattern="[0-9]{4}-[0-9]{2}-[0-9]{2}" maxlength="10" required>
                <input type="date" class="iso-date-native" tabindex="-1" aria-hidden="true">
                <button type="button" class="k-input-button k-button k-button-md k-button-solid k-button-solid-base k-icon-button"
                    aria-label="Buka kalender ${label}" hidden><span class="k-icon k-i-calendar" aria-hidden="true"></span></button>
            </span>
        </div>`;
}

function bindKendoDateFields(root) {
    root.querySelectorAll('.kendo-date-picker').forEach(control => {
        const input = control.querySelector('[type="text"]');
        const calendar = control.querySelector('[type="date"]');
        const button = control.querySelector('button');
        if (typeof calendar.showPicker !== 'function') return;
        button.hidden = false;
        button.addEventListener('click', () => {
            calendar.value = input.value;
            calendar.showPicker();
        });
        calendar.addEventListener('change', () => {
            if (calendar.value) input.value = calendar.value;
        });
    });
}
