{{-- Buttons on standalone pages (reports, voucher, error pages): data-page-action="print|reload|back". The CSP blocks
     inline onclick handlers, so this one nonce'd script handles them (tests/Feature/Security/InlineHandlersTest.php). --}}
<script nonce="{{ Vite::cspNonce() }}">document.addEventListener('click', function (e) { var b = e.target.closest('[data-page-action]'); if (!b) return; var a = b.getAttribute('data-page-action'); if (a === 'print') window.print(); else if (a === 'reload') location.reload(); else if (a === 'back') history.back(); });</script>
