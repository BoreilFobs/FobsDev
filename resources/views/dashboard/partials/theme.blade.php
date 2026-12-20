{{-- Light or dark, following the device; set before the stylesheet paints so nothing flashes. --}}
<meta name="theme-color" content="#f4f5f7" media="(prefers-color-scheme: light)">
<meta name="theme-color" content="#121315" media="(prefers-color-scheme: dark)">
<meta name="color-scheme" content="light dark">
<script>
    (function () {
        var dark = window.matchMedia('(prefers-color-scheme: dark)');
        var apply = function () { document.documentElement.setAttribute('data-bs-theme', dark.matches ? 'dark' : 'light'); };
        apply();
        dark.addEventListener('change', apply);
    })();
</script>
