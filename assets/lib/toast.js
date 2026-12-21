/**
 * Shows a small message in the corner. Can be called from any controller.
 * @param {string} message
 * @param {'success'|'error'|'info'} type
 */
export function toast(message, type = 'info') {
    const region = document.getElementById('toasts');
    if (!region) return;

    const element = document.createElement('div');
    element.className = `toast toast-${type}`;
    element.dataset.controller = 'toast';

    const text = document.createElement('p');
    text.textContent = message; // textContent: the message can never inject HTML
    const close = document.createElement('button');
    close.type = 'button';
    close.textContent = '×';
    close.setAttribute('aria-label', 'Fermer le message');
    close.dataset.action = 'toast#close';

    element.append(text, close);
    region.append(element);
    // Never more than four messages on the screen
    while (region.children.length > 4) region.firstElementChild.remove();
}
