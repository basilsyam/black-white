// Synchronous, same-origin pre-paint script. Only a non-sensitive preference is stored.
try {
    const theme = localStorage.getItem('bw.theme.v1') === 'dark' ? 'dark' : 'light';
    document.documentElement.dataset.theme = theme;
    const meta = document.querySelector('meta[data-bw-theme-color]');
    if (meta) meta.setAttribute('content', theme === 'dark' ? '#000000' : '#FFFFFF');
} catch { document.documentElement.dataset.theme = 'light'; }
