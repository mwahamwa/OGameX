/**
 * Laravel Echo initialization for real-time chat via Laravel Reverb.
 *
 * This file sets up the WebSocket connection using Laravel Echo with the
 * Reverb (Pusher-compatible) broadcaster. It must be loaded before chat.js.
 *
 * The variables reverbAppKey, reverbHost, reverbPort, and reverbScheme
 * are expected to be set in the main Blade layout before this script loads.
 */
(function () {
    // Only initialize if Reverb config variables are available
    if (typeof reverbAppKey === 'undefined' || !reverbAppKey) {
        return;
    }

    var EchoConstructor = typeof Echo === 'function'
        ? Echo
        : (typeof Echo !== 'undefined' && Echo && typeof Echo.default === 'function' ? Echo.default : null);

    if (!EchoConstructor) {
        return;
    }

    var resolvedHost = (typeof reverbHost !== 'undefined' && reverbHost) ? reverbHost : window.location.hostname;
    var resolvedPort = (typeof reverbPort !== 'undefined' && reverbPort) ? Number(reverbPort) : (window.location.protocol === 'https:' ? 443 : 8090);
    var resolvedScheme = (typeof reverbScheme !== 'undefined' && reverbScheme) ? reverbScheme : (window.location.protocol === 'https:' ? 'https' : 'http');

    window.Echo = new EchoConstructor({
        broadcaster: 'reverb',
        key: reverbAppKey,
        wsHost: resolvedHost,
        wsPort: resolvedPort,
        wssPort: resolvedPort,
        forceTLS: resolvedScheme === 'https',
        enabledTransports: ['ws', 'wss'],
    });

    var pusherConn = window.Echo.connector && window.Echo.connector.pusher && window.Echo.connector.pusher.connection;
    if (pusherConn && typeof pusherConn.bind === 'function') {
        pusherConn.bind('connected', function () {
            if (window.ogame && window.ogame.chat) {
                window.ogame.chat.connected = true;
                window.ogame.chat.connecting = false;
                if (typeof window.ogame.chat.onConnectionStateChange === 'function') {
                    window.ogame.chat.onConnectionStateChange(true);
                }
            }
        });
        var handleDisconnect = function () {
            if (window.ogame && window.ogame.chat) {
                window.ogame.chat.connected = false;
                window.ogame.chat.connecting = false;
                if (typeof window.ogame.chat.onConnectionStateChange === 'function') {
                    window.ogame.chat.onConnectionStateChange(false);
                }
                if (typeof window.ogame.chat.retryConnection === 'function') {
                    window.ogame.chat.retryConnection();
                }
            }
        };
        pusherConn.bind('disconnected', handleDisconnect);
        pusherConn.bind('unavailable', handleDisconnect);
        pusherConn.bind('failed', handleDisconnect);
    }

    if (typeof window.ogame !== 'undefined' && window.ogame.chat && typeof window.ogame.chat.initConnection === 'function') {
        window.ogame.chat.initConnection();
    }
})();
