document.addEventListener('DOMContentLoaded', () => {
    
    // --- Smooth Scroll Animations (Intersection Observer) ---
    const observer = new IntersectionObserver((entries) => {
        entries.forEach(entry => {
            if (entry.isIntersecting) {
                entry.target.classList.add('visible');
            }
        });
    }, {
        threshold: 0.1 // Trigger when 10% visible
    });

    const hiddenElements = document.querySelectorAll('.fade-in-up, .fade-in-left');
    hiddenElements.forEach((el) => {
        observer.observe(el);
    });

    // --- Catalog Interaction Logic ---
    const catalogCards = document.querySelectorAll('.catalog-card');

    catalogCards.forEach(card => {
        const plusBtn = card.querySelector('.btn-add-plus');
        
        if (plusBtn) {
            plusBtn.addEventListener('click', (e) => {
                e.stopPropagation();
                catalogCards.forEach(c => {
                    if (c !== card) c.classList.remove('active');
                });
                card.classList.toggle('active');
            });
        }
    });

    document.addEventListener('click', (e) => {
        if (!e.target.closest('.catalog-card')) {
            catalogCards.forEach(card => card.classList.remove('active'));
        }
    });

    // --- Login Page Toggle Form Logic ---
    const btnTabLogin = document.getElementById('btn-tab-login');
    const btnTabSignin = document.getElementById('btn-tab-signin');
    const formLogin = document.getElementById('form-login');
    const formSignin = document.getElementById('form-signin');

    if (btnTabLogin && btnTabSignin) {
        btnTabLogin.addEventListener('click', () => {
            btnTabLogin.classList.add('active');
            btnTabSignin.classList.remove('active');
            formLogin.style.display = 'block';
            formSignin.style.display = 'none';
        });

        btnTabSignin.addEventListener('click', () => {
            btnTabSignin.classList.add('active');
            btnTabLogin.classList.remove('active');
            formSignin.style.display = 'block';
            formLogin.style.display = 'none';
        });
    }
    
    // --- Live Search & Filter Logic (Catalog Page) ---
    const searchInput = document.getElementById('search-input');
    const filterBtns = document.querySelectorAll('.filter-btn');
    const productItems = document.querySelectorAll('.product-item');
    const noResults = document.getElementById('no-results');
    
    let currentFilter = 'all';
    let searchQuery = '';

    function filterProducts() {
        let visibleCount = 0;
        
        productItems.forEach(item => {
            const category = item.getAttribute('data-category');
            const name = item.getAttribute('data-name');
            
            const matchesCategory = (currentFilter === 'all' || category === currentFilter);
            const matchesSearch = name.includes(searchQuery);
            
            if (matchesCategory && matchesSearch) {
                item.style.display = ''; // Fallback to CSS default flex
                visibleCount++;
            } else {
                item.style.display = 'none';
            }
        });
        
        if (noResults) {
            if (visibleCount === 0) {
                noResults.style.display = 'block';
            } else {
                noResults.style.display = 'none';
            }
        }
    }

    if (searchInput) {
        // Trigger live search on every keystroke (without hitting Enter)
        searchInput.addEventListener('input', (e) => {
            searchQuery = e.target.value.toLowerCase().trim();
            filterProducts();
        });
    }

    if (filterBtns.length > 0) {
        filterBtns.forEach(btn => {
            btn.addEventListener('click', (e) => {
                // Update active class
                filterBtns.forEach(b => b.classList.remove('active'));
                e.target.classList.add('active');
                
                currentFilter = e.target.getAttribute('data-filter');
                filterProducts();
            });
        });
    }

    // --- Add to Cart AJAX & Spinner ---
    const cartForms = document.querySelectorAll('.cart-form');
    const cartOverlay = document.getElementById('cart-overlay');
    
    cartForms.forEach(form => {
        form.addEventListener('submit', function(e) {
            e.preventDefault();
            
            const formData = new FormData(this);
            
            // Show the overlay spinner immediately
            if (cartOverlay) {
                cartOverlay.style.display = 'flex';
            }
            
            // Send the AJAX request
            fetch('cart_action.php', {
                method: 'POST',
                body: formData
            })
            .then(response => {
                if(!response.ok) throw new Error('Network response was not ok');
                // Check if response is json (if not logged in, it might redirect to HTML login page)
                const contentType = response.headers.get("content-type");
                if (contentType && contentType.indexOf("application/json") !== -1) {
                    return response.json();
                } else {
                    throw new Error('Not JSON (probably redirected to login)');
                }
            })
            .then(data => {
                if (data.status === 'success') {
                    // Wait ~2 seconds, then redirect to cart
                    setTimeout(() => {
                        window.location.href = 'cart.php';
                    }, 1500);
                } else {
                    if (cartOverlay) cartOverlay.style.display = 'none';
                    showDoyanToast(data.message || 'Terjadi kesalahan saat menambahkan ke keranjang.', 'error');
                }
            })
            .catch(error => {
                console.error('Error:', error);
                // If error (like redirect to login.php), just redirect directly
                window.location.href = 'cart.php'; // The backend will force redirect to login anyway if not auth
            });
        });
    });
});

// Universal Toast Helper for Customer Frontend
function showDoyanToast(message, type = 'info', duration = 3500) {
    let container = document.querySelector('.doyan-toast-container');
    if (!container) {
        container = document.createElement('div');
        container.className = 'doyan-toast-container';
        document.body.appendChild(container);
    }

    const toast = document.createElement('div');
    toast.className = `doyan-toast toast-${type}`;

    let iconSvg = '';
    if (type === 'success') {
        iconSvg = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"></polyline></svg>';
    } else if (type === 'error') {
        iconSvg = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="8" x2="12" y2="12"></line><line x1="12" y1="16" x2="12.01" y2="16"></line></svg>';
    } else {
        iconSvg = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="16" x2="12" y2="12"></line><line x1="12" y1="8" x2="12.01" y2="8"></line></svg>';
    }

    toast.innerHTML = `
        <div class="doyan-toast-icon">${iconSvg}</div>
        <div class="doyan-toast-message">${message}</div>
    `;

    container.appendChild(toast);

    // Trigger enter animation
    requestAnimationFrame(() => {
        toast.classList.add('show');
    });

    // Auto dismiss
    setTimeout(() => {
        toast.classList.remove('show');
        toast.classList.add('hide');
        setTimeout(() => toast.remove(), 400);
    }, duration);
}
