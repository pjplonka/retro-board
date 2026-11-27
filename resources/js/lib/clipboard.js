/**
 * Copies text to the clipboard. The Clipboard API only works on HTTPS (or localhost),
 * so on a plain-HTTP deployment this falls back to the older execCommand('copy').
 */
export async function copyText(text) {
    if (navigator.clipboard && window.isSecureContext) {
        await navigator.clipboard.writeText(text);
        return;
    }

    const textarea = document.createElement('textarea');
    textarea.value = text;
    textarea.setAttribute('readonly', '');
    textarea.style.position = 'fixed';
    textarea.style.opacity = '0';
    document.body.appendChild(textarea);
    textarea.select();
    try {
        if (!document.execCommand('copy')) {
            throw new Error('Copy command was rejected.');
        }
    } finally {
        textarea.remove();
    }
}

/** Fetches a text export of the app and copies it. */
export async function copyFromUrl(url) {
    const response = await fetch(url, { credentials: 'same-origin' });
    if (!response.ok) {
        throw new Error(`Export failed with ${response.status}.`);
    }
    await copyText(await response.text());
}
