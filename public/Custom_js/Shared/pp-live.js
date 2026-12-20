/**
 * Production floor live — Laravel Echo + Reverb (bukan poll).
 * window.PpLive.subscribe(warehouseId, onChange) → true jika listener terpasang. Status koneksi dikirim lewat onReady.
 */
(function (window) {
    "use strict";

    var cfg = window.PEGASUS_REVERB || null;
    var channelCache = {};

    function ensureEcho() {
        if (window.__pegasusEchoInstance) {
            window.Echo = window.__pegasusEchoInstance;
            return true;
        }
        if (!cfg || !cfg.key) return false;
        if (typeof window.Pusher === "undefined") return false;
        var EchoLib = window.LaravelEcho;
        if (typeof EchoLib !== "function") return false;
        try {
            window.__pegasusEchoInstance = new EchoLib({
                broadcaster: "reverb",
                key: cfg.key,
                wsHost: cfg.host || window.location.hostname,
                wsPort: Number(cfg.port) || 8080,
                wssPort: Number(cfg.port) || 8080,
                forceTLS: (cfg.scheme || "http") === "https",
                enabledTransports: ["ws", "wss"],
                disableStats: true,
            });
            window.Echo = window.__pegasusEchoInstance;
            return true;
        } catch (e) {
            console.warn("PpLive: Echo init failed", e);
            return false;
        }
    }

    function subscribe(warehouseId, onChange, onReady) {
        var wh = Number(warehouseId) || 0;
        if (!wh || typeof onChange !== "function") return false;
        if (!ensureEcho()) return false;

        var name = "pp.warehouse." + wh;
        var entry = channelCache[name];
        if (entry) {
            entry.callbacks.push(onChange);
            if (onReady) {
                entry.statusListeners.push(onReady);
                onReady(entry.ready);
            }
            return true;
        }

        var ch = window.Echo.channel(name);
        entry = { callbacks: [onChange], statusListeners: onReady ? [onReady] : [], ready: false };
        channelCache[name] = entry;

        function setReady(ready) {
            if (entry.ready === ready) return;
            entry.ready = ready;
            entry.statusListeners.forEach(function (notify) { notify(ready); });
        }

        // A channel is available only after the server acknowledges the subscription.
        var connection = window.Echo.connector.pusher.connection;
        connection.bind("state_change", function (state) {
            if (state.current !== "connected") setReady(false);
        });
        ch.subscribed(function () { setReady(true); });
        ch.error(function () { setReady(false); });

        ch.listen(".floor.changed", function (payload) {
            var list = entry.callbacks.slice();
            for (var i = 0; i < list.length; i++) {
                try {
                    list[i](payload || {});
                } catch (err) {
                    console.error("PpLive callback error", err);
                }
            }
        });

        return true;
    }

    window.PpLive = {
        subscribe: subscribe,
        ready: ensureEcho,
    };
})(window);
