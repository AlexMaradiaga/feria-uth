import axios from 'axios';

function decode(value) {
    return Uint8Array.from(atob(value), character => character.charCodeAt(0));
}

async function decrypt(envelope, encodedKey) {
    const key = await crypto.subtle.importKey('raw', decode(encodedKey), 'AES-GCM', false, ['decrypt']);
    const payload = await crypto.subtle.decrypt(
        { name: 'AES-GCM', iv: decode(envelope.iv) },
        key,
        decode(envelope.ciphertext),
    );
    return new TextDecoder().decode(payload);
}

export async function installPrivateResponses() {
    axios.interceptors.response.use(async response => {
        if (response.headers['x-feria-encrypted'] === '1') {
            const envelope = typeof response.data === 'string' ? JSON.parse(response.data) : response.data;
            response.data = await decrypt(envelope, response.headers['x-feria-response-key']);
        }
        return response;
    });

    const root = document.getElementById('app');
    const initialPage = root?.dataset.encryptedPage;
    if (!initialPage) return undefined;

    const envelope = JSON.parse(initialPage);
    delete root.dataset.encryptedPage;
    const response = await axios.post('/_feria/initial-page-key', { ticket: envelope.ticket });
    return JSON.parse(await decrypt(envelope, response.headers['x-feria-response-key']));
}
