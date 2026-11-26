import Echo from 'laravel-echo';
import Pusher from 'pusher-js';
import { xsrfToken } from './lib/http';

window.Pusher = Pusher;

// Connection details come from the server at runtime (see app.blade.php), so one build
// works on any domain; the Vite variables are only a fallback for local development.
const reverb = window.reverbConfig ?? {
    key: import.meta.env.VITE_REVERB_APP_KEY,
    host: import.meta.env.VITE_REVERB_HOST,
    port: import.meta.env.VITE_REVERB_PORT,
    scheme: import.meta.env.VITE_REVERB_SCHEME,
};

window.Echo = new Echo({
    broadcaster: 'reverb',
    key: reverb.key,
    wsHost: reverb.host,
    wsPort: reverb.port ?? 80,
    wssPort: reverb.port ?? 443,
    forceTLS: (reverb.scheme ?? 'https') === 'https',
    enabledTransports: ['ws', 'wss'],
    // Authorize channels with the current XSRF cookie; a CSRF meta tag would go
    // stale after joining (the session is regenerated without a full reload).
    authorizer: (channel) => ({
        authorize: (socketId, callback) => {
            fetch('/broadcasting/auth', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-XSRF-TOKEN': xsrfToken(),
                },
                body: JSON.stringify({ socket_id: socketId, channel_name: channel.name }),
            })
                .then((response) => {
                    if (!response.ok) {
                        throw new Error(`Channel authorization failed (${response.status})`);
                    }
                    return response.json();
                })
                .then((data) => callback(null, data))
                .catch((error) => callback(error, null));
        },
    }),
});
