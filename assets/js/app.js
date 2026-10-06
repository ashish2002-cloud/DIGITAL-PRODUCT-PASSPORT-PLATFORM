/**
 * Digital Product Passport Platform — Client-Side Enhancements
 */

(function () {
    'use strict';

    // Dynamic material row builder on create_product.php / edit_product.php
    const addMaterialBtn = document.getElementById('add-material-row');
    const materialsContainer = document.getElementById('materials-rows');
    if (addMaterialBtn && materialsContainer) {
        addMaterialBtn.addEventListener('click', function () {
            const idx = materialsContainer.querySelectorAll('.material-row').length;
            const row = document.createElement('div');
            row.className = 'material-row form-grid';
            row.style.marginBottom = '0.75rem';
            row.style.padding = '0.75rem';
            row.style.background = '#f8fafc';
            row.style.borderRadius = '8px';
            row.innerHTML = `
                <div>
                    <label>Material Type</label>
                    <input type="text" name="materials[${idx}][material_type]" placeholder="e.g., Recycled Aluminum" required>
                </div>
                <div>
                    <label>Percentage (%)</label>
                    <input type="number" step="0.01" min="0.01" max="100" name="materials[${idx}][percentage]" placeholder="e.g., 45" required>
                </div>
                <div>
                    <label>Source / Supplier</label>
                    <input type="text" name="materials[${idx}][source]" placeholder="e.g., Certified Secondary Smelter" required>
                </div>
                <div style="display:flex;align-items:flex-end;justify-content:space-between;gap:0.5rem;">
                    <label style="display:flex;align-items:center;gap:0.4rem;margin:0;cursor:pointer;">
                        <input type="checkbox" name="materials[${idx}][is_recycled]" value="1" style="width:auto;"> Recycled Source
                    </label>
                    <button type="button" class="btn btn-sm btn-outline remove-material-row">Remove</button>
                </div>
            `;
            materialsContainer.appendChild(row);
        });

        materialsContainer.addEventListener('click', function (e) {
            if (e.target && e.target.classList.contains('remove-material-row')) {
                const row = e.target.closest('.material-row');
                if (row && materialsContainer.querySelectorAll('.material-row').length > 1) {
                    row.remove();
                }
            }
        });
    }

    // Copy passport URL button
    document.querySelectorAll('[data-copy-target]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const targetId = btn.getAttribute('data-copy-target');
            const el = document.getElementById(targetId);
            if (!el) return;
            const text = el.value || el.textContent || '';
            if (navigator.clipboard && text) {
                navigator.clipboard.writeText(text).then(function () {
                    const prev = btn.textContent;
                    btn.textContent = 'Copied!';
                    setTimeout(function () { btn.textContent = prev; }, 1600);
                });
            }
        });
    });

    // Demo login quick-fill buttons
    document.querySelectorAll('[data-demo-user]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const idInput = document.getElementById('login-identifier');
            const pwInput = document.getElementById('login-password');
            if (idInput && pwInput) {
                idInput.value = btn.getAttribute('data-demo-user') || '';
                pwInput.value = btn.getAttribute('data-demo-pass') || '';
            }
        });
    });

    // Camera QR Scanner on scan.php (uses native BarcodeDetector when available)
    const startScanBtn = document.getElementById('start-qr-scan');
    const stopScanBtn = document.getElementById('stop-qr-scan');
    const videoEl = document.getElementById('qr-video');
    const scanStatusEl = document.getElementById('qr-scan-status');
    let activeStream = null;
    let scanTimer = null;

    function stopCamera() {
        if (scanTimer) {
            clearInterval(scanTimer);
            scanTimer = null;
        }
        if (activeStream) {
            activeStream.getTracks().forEach(function (t) { t.stop(); });
            activeStream = null;
        }
        if (videoEl) {
            videoEl.srcObject = null;
            videoEl.style.display = 'none';
        }
        if (startScanBtn) startScanBtn.style.display = 'inline-flex';
        if (stopScanBtn) stopScanBtn.style.display = 'none';
    }

    function handleDecodedQr(rawValue) {
        if (!rawValue) return;
        stopCamera();
        const trimmed = rawValue.trim();
        // Extract Product ID if a full passport URL was scanned
        const match = trimmed.match(/(?:id=|\/passport\/)([A-Za-z0-9_-]+)/);
        const productId = match ? match[1] : trimmed;
        window.location.href = 'product_passport.php?id=' + encodeURIComponent(productId);
    }

    if (startScanBtn && videoEl && scanStatusEl) {
        startScanBtn.addEventListener('click', async function () {
            if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
                scanStatusEl.textContent = 'Camera API unavailable in this browser. Enter Product ID manually below.';
                return;
            }
            try {
                activeStream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } });
                videoEl.srcObject = activeStream;
                videoEl.style.display = 'block';
                await videoEl.play();
                startScanBtn.style.display = 'none';
                if (stopScanBtn) stopScanBtn.style.display = 'inline-flex';

                if ('BarcodeDetector' in window) {
                    const detector = new window.BarcodeDetector({ formats: ['qr_code'] });
                    scanStatusEl.textContent = 'Camera active — point at a Digital Product Passport QR code...';
                    scanTimer = setInterval(async function () {
                        if (!videoEl || videoEl.readyState < 2) return;
                        try {
                            const codes = await detector.detect(videoEl);
                            if (codes && codes.length > 0 && codes[0].rawValue) {
                                handleDecodedQr(codes[0].rawValue);
                            }
                        } catch (_) { /* ignore frame decode error */ }
                    }, 350);
                } else {
                    scanStatusEl.textContent = 'Camera preview active, but browser BarcodeDetector is unsupported here. Use manual Product ID lookup or scan with your mobile camera.';
                }
            } catch (err) {
                scanStatusEl.textContent = 'Camera access denied or unavailable (' + (err.message || 'permission error') + '). Use manual Product ID lookup below.';
            }
        });
    }

    if (stopScanBtn) {
        stopScanBtn.addEventListener('click', function () {
            stopCamera();
            if (scanStatusEl) scanStatusEl.textContent = 'Camera stopped.';
        });
    }
})();
