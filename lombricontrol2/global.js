
(function () {
    
    if (localStorage.getItem('modo') === 'oscuro') {
        document.documentElement.classList.add('preload-dark');
        document.addEventListener('DOMContentLoaded', function () {
            document.body.classList.add('dark-mode');
        });
    }

    
    const tam = localStorage.getItem('tamanoTexto');
    if (tam) document.documentElement.style.fontSize = tam;

    // 3. Aplicar al cargar el DOM (por si acaso)
    document.addEventListener('DOMContentLoaded', function () {
        if (localStorage.getItem('modo') === 'oscuro') {
            document.body.classList.add('dark-mode');
        }
    });
})();