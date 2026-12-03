function parseIdrInput(value, maxDigits) {
    if (!/^(?:\d+|\d{1,3}(?:\.\d{3})+)(?:,\d{0,2})?$/.test(value)) return '';
    const decimal = value.replace(/\./g, '').replace(/,$/, '').replace(',', '.');
    return decimal.split('.')[0].length <= maxDigits ? decimal : '';
}

function formatIdrInput(event, maxDigits) {
    const input = event.currentTarget;
    const value = input.value;
    const pasted = event.inputType === 'insertFromPaste' || event.inputType === 'insertFromDrop';
    const localized = pasted ? value.trim().replace(/^Rp\s*/i, '') : value;
    if (pasted && !parseIdrInput(localized, maxDigits)) return;
    const digits = localized.replace(/\./g, '');
    if (!/^\d*(?:,\d{0,2})?$/.test(digits)) return;
    const [whole, fraction] = digits.split(',');
    if (whole.length > maxDigits) return;
    const grouped = whole.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    const formatted = fraction === undefined ? grouped : (grouped || '0') + ',' + fraction;
    if (formatted === value) return;

    let remaining = value.slice(0, input.selectionStart).replace(/\./g, '').length;
    if (!whole && fraction !== undefined) remaining++;
    input.value = formatted;
    if (pasted) return;
    let caret = 0;
    while (remaining > 0 && caret < formatted.length) {
        if (formatted[caret++] !== '.') remaining--;
    }
    if (event.inputType === 'deleteContentForward' && formatted[caret] === '.') caret++;
    input.setSelectionRange(caret, caret);
}
