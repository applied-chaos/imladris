<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="icon" href="/favicon.svg" type="image/svg+xml">
<script>
    (function () {
        var asked = new URLSearchParams(location.search).get('theme');
        var theme = asked || localStorage.getItem('imladris-theme');
        if (theme === 'dark' || theme === 'light') document.documentElement.dataset.theme = theme;
    })();
</script>
