{{--
    Blocks right-click and the developer-tools / view-source shortcuts on billing pages
    and shows a centered notice instead. Super-Admin is not affected.
    Inline styles and plain JS so it also works on standalone pages (thermal print).
--}}
@unless (auth()->user()?->hasRole('Super-Admin'))
    <style>
        #inspect-guard-modal { display: none; position: fixed; inset: 0; z-index: 99999; background: rgba(17, 24, 39, 0.55); align-items: center; justify-content: center; padding: 16px; }
        #inspect-guard-modal.is-open { display: flex; }
        #inspect-guard-modal .inspect-guard-box { background: #fff; border-radius: 10px; max-width: 380px; width: 100%; padding: 24px; text-align: center; box-shadow: 0 20px 40px rgba(0, 0, 0, 0.25); font-family: inherit; }
        #inspect-guard-modal .inspect-guard-title { font-size: 18px; font-weight: 700; color: #991b1b; margin: 0 0 8px; }
        #inspect-guard-modal .inspect-guard-text { font-size: 14px; color: #374151; margin: 0 0 20px; }
        #inspect-guard-modal .inspect-guard-button { background: #1f2937; color: #fff; border: 0; border-radius: 6px; padding: 8px 20px; font-size: 14px; font-weight: 600; cursor: pointer; }
        @media print { #inspect-guard-modal { display: none !important; } }
    </style>

    <div id="inspect-guard-modal" role="dialog" aria-modal="true" aria-labelledby="inspect-guard-title">
        <div class="inspect-guard-box">
            <p id="inspect-guard-title" class="inspect-guard-title">Not Allowed</p>
            <p class="inspect-guard-text">Right-click and developer tools are not allowed on this page.</p>
            <button type="button" class="inspect-guard-button" data-inspect-guard-close>OK</button>
        </div>
    </div>

    <script>
        (function () {
            const modal = document.getElementById('inspect-guard-modal');

            function openModal() {
                modal.classList.add('is-open');
                modal.querySelector('[data-inspect-guard-close]').focus();
            }

            function closeModal() {
                modal.classList.remove('is-open');
            }

            function isBlockedShortcut(event) {
                const code = event.code;
                const ctrlOrCmd = event.ctrlKey || event.metaKey;

                if (event.key === 'F12' || code === 'F12') {
                    return true;
                }

                // Ctrl+Shift+I/J/C (Windows/Linux) and Cmd+Option+I/J/C (Mac): developer tools
                if (ctrlOrCmd && (event.shiftKey || event.altKey) && ['KeyI', 'KeyJ', 'KeyC'].includes(code)) {
                    return true;
                }

                // Ctrl+U (Windows/Linux) and Cmd+Option+U (Mac): view source
                return ctrlOrCmd && code === 'KeyU';
            }

            document.addEventListener('contextmenu', function (event) {
                event.preventDefault();
                openModal();
            });

            document.addEventListener('keydown', function (event) {
                if (event.key === 'Escape' && modal.classList.contains('is-open')) {
                    closeModal();
                    return;
                }

                if (isBlockedShortcut(event)) {
                    event.preventDefault();
                    event.stopPropagation();
                    openModal();
                }
            }, true);

            modal.addEventListener('click', function (event) {
                if (event.target === modal || event.target.hasAttribute('data-inspect-guard-close')) {
                    closeModal();
                }
            });
        })();
    </script>
@endunless
