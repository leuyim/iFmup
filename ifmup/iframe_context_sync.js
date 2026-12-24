(function () {
    'use strict';

    function syncContextFromParent() {
        try {
            if (window.self !== window.top) {
                const urlParams = new URLSearchParams(window.location.search);
                const contextFromUrl = urlParams.get('context');

                try {
                    const parentContext = window.parent.sessionStorage.getItem('ibrowser_target_context');
                    if (parentContext) {
                        sessionStorage.setItem('ibrowser_target_context', parentContext);
                        return;
                    }
                } catch (e) {}

                if (contextFromUrl) {
                    sessionStorage.setItem('ibrowser_target_context', contextFromUrl);
                    return;
                }

                if (sessionStorage.getItem('ibrowser_target_context')) {
                    return;
                }
                sessionStorage.removeItem('ibrowser_target_context');
            }
        } catch (e) {}
    }

    syncContextFromParent();
})();
