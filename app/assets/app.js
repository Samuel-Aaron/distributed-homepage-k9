/**
 * app/assets/app.js — Validasi sisi klien untuk Form Check-in (T-03).
 *
 * Aturan validasi diselaraskan dengan validasi sisi server di app/lib/kunjungan.php:
 * - Nama  : wajib diisi, 2–100 karakter setelah trim.
 * - Pesan : wajib diisi, 3–255 karakter setelah trim.
 * Catatan: karakter khusus (<, >, ', ") tidak diblokir agar payload uji XSS/SQLi
 * tetap dapat dikirim untuk membuktikan perlindungan escaping & prepared statement.
 */
(function () {
    'use strict';

    const form = document.getElementById('checkin-form');
    if (!form) {
        return;
    }

    const namaInput = document.getElementById('checkin-nama');
    const pesanInput = document.getElementById('checkin-pesan');
    const namaErr = document.getElementById('err-nama');
    const pesanErr = document.getElementById('err-pesan');
    const namaCounter = document.getElementById('nama-counter');
    const pesanCounter = document.getElementById('pesan-counter');
    const submitBtn = document.getElementById('checkin-submit');

    function updateCounter(input, counterEl, maxLen) {
        if (!input || !counterEl) {
            return;
        }
        const len = Array.from(input.value).length;
        counterEl.textContent = len + '/' + maxLen;
        counterEl.classList.toggle('is-near-limit', len >= Math.floor(maxLen * 0.85) && len <= maxLen);
        counterEl.classList.toggle('is-over-limit', len > maxLen);
    }

    function setFieldError(input, errorEl, message) {
        const group = input ? input.closest('.form-group') : null;
        if (errorEl) {
            errorEl.textContent = message;
        }
        if (group) {
            group.classList.toggle('has-error', message !== '');
        }
        if (input) {
            if (message !== '') {
                input.setAttribute('aria-invalid', 'true');
            } else {
                input.removeAttribute('aria-invalid');
            }
        }
    }

    function validateNama() {
        const trimmed = namaInput.value.trim();
        const len = Array.from(trimmed).length;
        let msg = '';
        if (len === 0) {
            msg = 'Nama pengunjung wajib diisi.';
        } else if (len < 2) {
            msg = 'Nama pengunjung minimal 2 karakter.';
        } else if (len > 100) {
            msg = 'Nama pengunjung maksimal 100 karakter.';
        }
        setFieldError(namaInput, namaErr, msg);
        return msg === '';
    }

    function validatePesan() {
        const trimmed = pesanInput.value.trim();
        const len = Array.from(trimmed).length;
        let msg = '';
        if (len === 0) {
            msg = 'Pesan check-in wajib diisi.';
        } else if (len < 3) {
            msg = 'Pesan check-in minimal 3 karakter.';
        } else if (len > 255) {
            msg = 'Pesan check-in maksimal 255 karakter.';
        }
        setFieldError(pesanInput, pesanErr, msg);
        return msg === '';
    }

    let namaTouched = namaErr && namaErr.textContent.trim() !== '';
    let pesanTouched = pesanErr && pesanErr.textContent.trim() !== '';

    namaInput.addEventListener('input', function () {
        updateCounter(namaInput, namaCounter, 100);
        if (namaTouched) {
            validateNama();
        }
    });

    namaInput.addEventListener('blur', function () {
        namaTouched = true;
        validateNama();
    });

    pesanInput.addEventListener('input', function () {
        updateCounter(pesanInput, pesanCounter, 255);
        if (pesanTouched) {
            validatePesan();
        }
    });

    pesanInput.addEventListener('blur', function () {
        pesanTouched = true;
        validatePesan();
    });

    form.addEventListener('submit', function (event) {
        namaTouched = true;
        pesanTouched = true;

        const namaOk = validateNama();
        const pesanOk = validatePesan();

        if (!namaOk || !pesanOk) {
            event.preventDefault();
            if (!namaOk) {
                namaInput.focus();
            } else {
                pesanInput.focus();
            }
            return;
        }

        if (submitBtn) {
            submitBtn.disabled = true;
            submitBtn.textContent = 'Mengirim...';
        }
    });

    updateCounter(namaInput, namaCounter, 100);
    updateCounter(pesanInput, pesanCounter, 255);

    // Mode Embed Iframe: sinkronisasi tema dark/light & tinggi otomatis (same-origin)
    if (window.self !== window.top) {
        try {
            const parentTheme = window.parent.document.documentElement.getAttribute('data-theme');
            if (parentTheme === 'dark' || parentTheme === 'light') {
                document.documentElement.setAttribute('data-theme', parentTheme);
            }
        } catch (err) {
            // Abaikan jika berbeda origin
        }

        window.addEventListener('message', function (event) {
            if (event.origin !== window.location.origin || !event.data) {
                return;
            }
            if (event.data.type === 'k9-theme' && (event.data.theme === 'dark' || event.data.theme === 'light')) {
                document.documentElement.setAttribute('data-theme', event.data.theme);
            }
        });

        function postEmbedHeight() {
            const height = Math.ceil(document.documentElement.scrollHeight);
            window.parent.postMessage({ type: 'k9-embed-height', height: height }, window.location.origin);
        }

        window.addEventListener('load', postEmbedHeight);
        window.addEventListener('resize', postEmbedHeight);
        if (typeof ResizeObserver !== 'undefined') {
            const observer = new ResizeObserver(postEmbedHeight);
            observer.observe(document.body);
        }
        postEmbedHeight();
    }
})();
