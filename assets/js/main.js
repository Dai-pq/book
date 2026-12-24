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
            notifDrop.classList.toggle('open');
        });
        document.addEventListener('click', function (e) {
            if (!notifDrop.contains(e.target) && e.target !== notifBtn) {
                notifDrop.classList.remove('open');
            }
        });
    }

    // 3. Auto-hide success/info flash alerts after 5 seconds
    document.querySelectorAll('.flash-alert.flash-success, .flash-alert.flash-info').forEach(function (el) {
        setTimeout(function () {
            el.style.transition = 'opacity 0.4s ease';
            el.style.opacity = '0';
            setTimeout(function () { el.remove(); }, 400);
        }, 5000);
    });
});
