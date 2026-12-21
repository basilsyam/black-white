// Synchronous, same-origin pre-paint script. Only a non-sensitive preference is stored.
try {
    document.documentElement.dataset.theme = localStorage.getItem('bw.theme.v1') === 'dark' ? 'dark' : 'light';
} catch { document.documentElement.dataset.theme = 'light'; }
