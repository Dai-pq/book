document.documentElement.classList.add('js-enabled');

document.addEventListener('DOMContentLoaded', function () {
    // 1. Live image preview when Admin picks a cover file
    const uploadInput = document.querySelector('input[name="cover_image"]');
    if (uploadInput) {
        uploadInput.addEventListener('change', function () {
            const file = this.files[0];
            if (!file) return;
            const reader = new FileReader();
            reader.onload = function (e) {
                const preview = document.querySelector('#preview-img');
                if (preview) {
                    preview.src = e.target.result;
                    preview.style.display = 'block';
                }
            };
            reader.readAsDataURL(file);
        });
    }

    // 2. Notification bell dropdown toggle
    const notifBtn = document.getElementById('notifToggleBtn');
    const notifDrop = document.getElementById('notifDropdown');
    if (notifBtn && notifDrop) {
        notifBtn.addEventListener('click', function (e) {
            e.stopPropagation();
            const isOpen = notifDrop.classList.toggle('open');
            notifBtn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
        });
        document.addEventListener('click', function (e) {
            if (!notifDrop.contains(e.target) && e.target !== notifBtn) {
                notifDrop.classList.remove('open');
                notifBtn.setAttribute('aria-expanded', 'false');
            }
        });
    }

    // 3. Mobile navigation menu toggle
    const navToggle = document.getElementById('navToggleBtn');
    const navLinks = document.getElementById('primaryNavLinks');
    if (navToggle && navLinks) {
        navToggle.addEventListener('click', function () {
            const isOpen = navLinks.classList.toggle('open');
            navToggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
            navToggle.textContent = isOpen ? '✕' : '☰';
        });
    }

    // 4. Scroll progress bar, sticky navbar elevation, and back-to-top button
    const progressBar = document.getElementById('scrollProgressBar');
    const navbar = document.querySelector('.navbar');
    const backToTop = document.getElementById('backToTopBtn');

    function handleScroll() {
        const scrollTop = window.scrollY || document.documentElement.scrollTop;
        const docHeight = document.documentElement.scrollHeight - document.documentElement.clientHeight;
        if (progressBar && docHeight > 0) {
            progressBar.style.width = Math.min(100, (scrollTop / docHeight) * 100) + '%';
        }
        if (navbar) {
            navbar.classList.toggle('scrolled', scrollTop > 16);
        }
        if (backToTop) {
            backToTop.classList.toggle('show', scrollTop > 320);
        }
    }
    window.addEventListener('scroll', handleScroll, { passive: true });
    handleScroll();

    if (backToTop) {
        backToTop.addEventListener('click', function () {
            window.scrollTo({ top: 0, behavior: 'smooth' });
        });
    }

    // 5. Smooth scroll-reveal for cards and sections
    const revealTargets = document.querySelectorAll('.book-card, .tier-card, .review-item, .reveal');
    if ('IntersectionObserver' in window && revealTargets.length > 0) {
        const observer = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                if (entry.isIntersecting) {
                    entry.target.classList.add('is-visible');
                    observer.unobserve(entry.target);
                }
            });
        }, { threshold: 0.08, rootMargin: '0px 0px -24px 0px' });

        revealTargets.forEach(function (el, idx) {
            el.classList.add('reveal');
            el.style.transitionDelay = Math.min((idx % 4) * 70, 240) + 'ms';
            observer.observe(el);
        });
    } else {
        revealTargets.forEach(function (el) { el.classList.add('is-visible'); });
    }

    // 6. Close open dropdowns/modals with Escape key
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            if (notifDrop) notifDrop.classList.remove('open');
            const qrModal = document.getElementById('qrModal');
            if (qrModal) qrModal.style.display = 'none';
            document.querySelectorAll('.modal-backdrop.open').forEach(function (m) { m.classList.remove('open'); });
        }
    });

    // 7. Auto-hide success/info flash alerts after 5 seconds
    document.querySelectorAll('.flash-alert.flash-success, .flash-alert.flash-info').forEach(function (el) {
        setTimeout(function () {
            el.style.transition = 'opacity 0.4s ease';
            el.style.opacity = '0';
            setTimeout(function () { el.remove(); }, 400);
        }, 5000);
    });
});
