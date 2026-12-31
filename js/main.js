// Spring Dispatch Verify - Main JS
document.addEventListener('DOMContentLoaded', function () {
    // Mobile nav
    const toggle = document.getElementById('mobileToggle');
    const nav = document.getElementById('navLinks');
    if (toggle && nav) {
        toggle.addEventListener('click', () => nav.classList.toggle('open'));
    }

    // FAQ accordion
    document.querySelectorAll('.faq-item .faq-q').forEach(btn => {
        btn.addEventListener('click', function () {
            const item = this.closest('.faq-item');
            document.querySelectorAll('.faq-item').forEach(i => {
                if (i !== item) i.classList.remove('open');
            });
            item.classList.toggle('open');
        });
    });

    // Multi-step form handler for registration with per-step validation
    const steps = document.querySelectorAll('.step');
    // The driver sign-up now saves each step on the server (one step per page), so the
    // in-browser step switching below is only for forms that still use it.
    if (steps.length && !document.querySelector('[data-server-steps]')) {
        let current = 0;
        const progress = document.querySelectorAll('.progress-step');
        const nextBtns = document.querySelectorAll('.btn-next');
        const prevBtns = document.querySelectorAll('.btn-prev');

        // Initialize from server-side current_step if present
        const serverStep = document.querySelector('input[name="current_step"]');
        if (serverStep) {
            current = parseInt(serverStep.value) - 1;
            if (current < 0) current = 0;
            if (current >= steps.length) current = steps.length - 1;
        }

        function showStep(idx) {
            steps.forEach((s, i) => s.classList.toggle('active', i === idx));
            progress.forEach((p, i) => {
                p.classList.remove('active', 'done');
                if (i < idx) p.classList.add('done');
                if (i === idx) p.classList.add('active');
            });
            window.scrollTo({ top: 0, behavior: 'smooth' });
        }

        function clearFieldErrors(stepEl) {
            stepEl.querySelectorAll('.field-error').forEach(el => el.textContent = '');
            stepEl.querySelectorAll('.form-group').forEach(el => el.classList.remove('has-error'));
        }

        function showFieldError(fieldName, message) {
            const errorEl = document.querySelector(`.field-error[data-field="${fieldName}"]`);
            if (errorEl) {
                errorEl.textContent = message;
                const group = errorEl.closest('.form-group');
                if (group) group.classList.add('has-error');
            }
        }

        function validateStep1() {
            const stepEl = steps[0];
            clearFieldErrors(stepEl);
            let valid = true;
            const fields = {
                full_name: (v) => { if (!v.trim()) return 'Full name is required.'; if (v.trim().length < 2) return 'Full name must be at least 2 characters.'; return ''; },
                email: (v) => { if (!v.trim()) return 'Email address is required.'; if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v)) return 'Please enter a valid email address (e.g. you@example.com).'; return ''; },
                phone: (v) => { if (!v.trim()) return 'Phone number is required.'; if (!/^(\+?234|0)[789][01]\d{8}$/.test(v.replace(/\s/g, ''))) return 'Please enter a valid Nigerian phone number (e.g. 08012345678).'; return ''; },
                whatsapp: (v) => { if (!v.trim()) return 'WhatsApp number is required.'; if (!/^(\+?234|0)[789][01]\d{8}$/.test(v.replace(/\s/g, ''))) return 'Please enter a valid WhatsApp number (e.g. 08012345678).'; return ''; },
                password: (v) => { if (!v) return 'Password is required.'; if (v.length < 6) return 'Password must be at least 6 characters.'; return ''; },
                dob: (v) => { if (!v) return 'Date of birth is required.'; return ''; },
                gender: (v) => { if (!v) return 'Please select your gender.'; return ''; },
                driver_type: (v) => { if (!v) return 'Please select a driver type.'; return ''; },
                emergency_contact: (v) => { if (!v.trim()) return 'Emergency contact is required. Please provide name and phone number.'; if (v.trim().length < 7) return 'Emergency contact seems too short. Please include name and phone number.'; return ''; }
            };

            for (const [field, validator] of Object.entries(fields)) {
                const input = stepEl.querySelector(`[name="${field}"]`);
                if (input) {
                    const error = validator(input.value);
                    if (error) {
                        showFieldError(field, error);
                        valid = false;
                    }
                }
            }
            return valid;
        }

        function validateStep2() {
            const stepEl = steps[1];
            clearFieldErrors(stepEl);
            let valid = true;
            const fields = {
                state_id: (v) => { if (!v || v === '0') return 'Please select your state.'; return ''; },
                lga_id: (v) => { if (!v || v === '0') return 'Please select your LGA.'; return ''; },
                employment_preference: (v) => { if (!v) return 'Please select your employment preference.'; return ''; },
                nin: (v) => { if (!v.trim()) return 'NIN (National Identification Number) is required.'; if (!/^\d{11}$/.test(v.trim())) return 'NIN must be exactly 11 digits. Please enter a valid NIN.'; return ''; }
            };

            for (const [field, validator] of Object.entries(fields)) {
                const input = stepEl.querySelector(`[name="${field}"]`);
                if (input) {
                    const error = validator(input.value);
                    if (error) {
                        showFieldError(field, error);
                        valid = false;
                    }
                }
            }
            return valid;
        }

        function validateStep3() {
            const stepEl = steps[2];
            clearFieldErrors(stepEl);
            let valid = true;
            const fileFields = ['passport_photo', 'drivers_licence', 'utility_bill', 'selfie'];
            const labels = {
                passport_photo: 'Passport photo is required. Please upload a clear photo of yourself.',
                drivers_licence: 'Driver\'s licence is required. Please upload a clear image or PDF.',
                utility_bill: 'Utility bill is required. Please upload a recent bill (not older than 3 months).',
                selfie: 'Selfie with licence is required. Please hold your licence next to your face and take a photo.'
            };

            fileFields.forEach(field => {
                const input = stepEl.querySelector(`[name="${field}"]`);
                if (input) {
                    if (!input.files || input.files.length === 0) {
                        showFieldError(field, labels[field]);
                        valid = false;
                    } else if (input.files[0].size > 5 * 1024 * 1024) {
                        showFieldError(field, 'File must be under 5MB.');
                        valid = false;
                    }
                }
            });
            return valid;
        }

        function validateStep4() {
            const stepEl = steps[3];
            clearFieldErrors(stepEl);
            let valid = true;
            for (let i = 1; i <= 10; i++) {
                const input = stepEl.querySelector(`[name="q${i}"]`);
                if (input && !input.checked) {
                    showFieldError(`q${i}`, `Please answer question ${i}.`);
                    valid = false;
                }
            }
            return valid;
        }

        const validators = [validateStep1, validateStep2, validateStep3, validateStep4];

        nextBtns.forEach(btn => {
            btn.addEventListener('click', function (e) {
                e.preventDefault();
                const stepIdx = current;
                if (stepIdx < validators.length && validators[stepIdx]()) {
                    if (current < steps.length - 1) {
                        current++;
                        showStep(current);
                    }
                } else {
                    // Scroll to first error
                    const firstError = document.querySelector('.field-error:not(:empty)');
                    if (firstError) {
                        firstError.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    }
                }
            });
        });

        prevBtns.forEach(btn => {
            btn.addEventListener('click', function (e) {
                e.preventDefault();
                if (current > 0) {
                    current--;
                    showStep(current);
                }
            });
        });

        // Real-time validation on input blur
        steps.forEach((stepEl, idx) => {
            stepEl.querySelectorAll('input, select').forEach(inp => {
                inp.addEventListener('blur', function () {
                    if (idx === 0) validateStep1();
                    else if (idx === 1) validateStep2();
                    else if (idx === 2) validateStep3();
                    else if (idx === 3) validateStep4();
                });
                inp.addEventListener('input', function () {
                    const errorEl = document.querySelector(`.field-error[data-field="${inp.name}"]`);
                    if (errorEl && errorEl.textContent) {
                        if (idx === 0) validateStep1();
                        else if (idx === 1) validateStep2();
                    }
                });
            });
        });

        showStep(current);
    }

    // Assessment option selection UI
    document.querySelectorAll('.question-card').forEach(card => {
        const opts = card.querySelectorAll('.option');
        opts.forEach(opt => {
            opt.addEventListener('click', function () {
                const radio = this.querySelector('input[type=radio]');
                if (radio) radio.checked = true;
                opts.forEach(o => o.classList.remove('selected'));
                this.classList.add('selected');
            });
        });
    });

    // File name display
    document.querySelectorAll('input[type=file]').forEach(inp => {
        inp.addEventListener('change', function () {
            const label = this.closest('.form-group')?.querySelector('.file-name');
            if (label && this.files[0]) label.textContent = this.files[0].name;
        });
    });

    // Shrink phone photos before upload and show a preview
    document.querySelectorAll('input[type=file][accept*="image"]').forEach(inp => {
        inp.addEventListener('change', () => shrinkPhotoInput(inp));
    });

    // Cascading location dropdowns (Country > State > LGA)
    initLocationCascades();

    // Show loading overlay on registration form submit
    const regForm = document.getElementById('registrationForm');
    const loadingOverlay = document.getElementById('loadingOverlay');
    if (regForm && loadingOverlay) {
        regForm.addEventListener('submit', function (e) {
            // Only show overlay for final submission (not step navigation)
            if (e.submitter && (e.submitter.name === 'submit_application' || e.submitter.name === 'save_step')) {
                // Only show overlay if HTML5 validation passes; otherwise the
                // browser cancels submission and the spinner would stay forever.
                if (regForm.checkValidity()) {
                    loadingOverlay.classList.add('active');
                }
            }
        });
    }
});

// Cache for location data to avoid repeated AJAX calls
const locationCache = {
    states: {},
    lgas: {}
};

function initLocationCascades() {
    document.querySelectorAll('[data-location-group]').forEach(group => {
        const prefix = group.dataset.locationGroup;
        const countrySel = group.querySelector('[data-location="country"]');
        const stateSel = group.querySelector('[data-location="state"]');
        const lgaSel = group.querySelector('[data-location="lga"]');
        const textInput = group.querySelector('[data-location-text]');

        if (!stateSel) return;

        // Populate states on load (default Nigeria)
        if (countrySel && countrySel.value) {
            loadStates(countrySel.value, stateSel, stateSel.dataset.selected);
        } else {
            loadStates('Nigeria', stateSel, stateSel.dataset.selected);
        }

        if (countrySel) {
            countrySel.addEventListener('change', () => {
                loadStates(countrySel.value, stateSel, null);
                clearOptions(lgaSel);
            });
        }

        stateSel.addEventListener('change', () => {
            const sid = stateSel.value;
            if (sid) loadLgas(sid, lgaSel, lgaSel?.dataset.selected);
        });

        // Sync text fields with selected names for legacy search and display
        [stateSel, lgaSel].forEach(sel => {
            if (!sel) return;
            sel.addEventListener('change', () => {
                const name = sel.options[sel.selectedIndex]?.text || '';
                const textField = group.querySelector('[data-location-text="' + sel.dataset.location + '"]');
                if (textField) textField.value = name;
            });
        });
    });
}

function clearOptions(sel) {
    if (!sel) return;
    var existing = sel.querySelector('option[value=""]');
    var label = existing ? existing.textContent : 'Select ' + sel.dataset.placeholder;
    sel.innerHTML = '<option value="">' + label + '</option>';
}

function loadStates(country, select, selectedId) {
    if (!select) return;

    // Check cache first
    const cacheKey = country || 'Nigeria';
    if (locationCache.states[cacheKey]) {
        populateStates(select, locationCache.states[cacheKey], selectedId);
        return;
    }

    fetch('api/locations.php?action=states&country=' + encodeURIComponent(country))
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                // Cache the results
                locationCache.states[cacheKey] = data.data;
                populateStates(select, data.data, selectedId);
            } else {
                select.innerHTML = '<option value="">Select State</option>';
            }
        })
        .catch(() => {
            select.innerHTML = '<option value="">Select State</option>';
        });
}

function populateStates(select, states, selectedId) {
    select.innerHTML = '<option value="">Select State</option>';
    states.forEach(s => {
        const opt = document.createElement('option');
        opt.value = s.id;
        opt.textContent = s.name;
        if (selectedId && String(s.id) === String(selectedId)) opt.selected = true;
        select.appendChild(opt);
    });
    select.dispatchEvent(new Event('change'));
}

function loadLgas(stateId, select, selectedId) {
    if (!select) return;

    // Check cache first
    if (locationCache.lgas[stateId]) {
        populateLgas(select, locationCache.lgas[stateId], selectedId);
        return;
    }

    fetch('api/locations.php?action=lgas&parent_id=' + encodeURIComponent(stateId))
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                // Cache the results
                locationCache.lgas[stateId] = data.data;
                populateLgas(select, data.data, selectedId);
            } else {
                select.innerHTML = '<option value="">Select LGA</option>';
            }
        })
        .catch(() => {
            select.innerHTML = '<option value="">Select LGA</option>';
        });
}

function populateLgas(select, lgas, selectedId) {
    select.innerHTML = '<option value="">Select LGA</option>';
    lgas.forEach(l => {
        const opt = document.createElement('option');
        opt.value = l.id;
        opt.textContent = l.name;
        if (selectedId && String(l.id) === String(selectedId)) opt.selected = true;
        select.appendChild(opt);
    });
    select.dispatchEvent(new Event('change'));
}



/*
 * Phone photos are often 3–8 MB. Before upload, resize images to at most 1600px on the
 * longest side and save as JPEG (about 150–400 KB), so the sign-up works on slow mobile
 * data and never hits the 5 MB limit. PDFs and anything that fails are left as they are.
 */
const PHOTO_MAX_SIDE = 1600;
const PHOTO_QUALITY = 0.82;
const PHOTO_LIMIT = 5 * 1024 * 1024;

function fmtSize(b) { return b >= 1048576 ? (b / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(b / 1024)) + ' KB'; }

function photoNote(inp) {
    let note = inp.parentNode.querySelector('.photo-note');
    if (!note) {
        note = document.createElement('div');
        note.className = 'photo-note';
        note.style.cssText = 'display:flex;align-items:center;gap:10px;margin-top:8px;font-size:12px;color:var(--gray-600)';
        inp.insertAdjacentElement('afterend', note);
    }
    return note;
}

async function loadBitmap(file) {
    if (window.createImageBitmap) {
        try { return await createImageBitmap(file, { imageOrientation: 'from-image' }); } catch (e) { /* fall back */ }
    }
    return await new Promise((resolve, reject) => {
        const img = new Image();
        img.onload = () => resolve(img);
        img.onerror = reject;
        img.src = URL.createObjectURL(file);
    });
}

async function shrinkPhotoInput(inp) {
    const file = inp.files && inp.files[0];
    const note = photoNote(inp);
    note.innerHTML = '';
    if (!file || !/^image\//.test(file.type)) {
        if (file && file.size > PHOTO_LIMIT) note.innerHTML = '<span style="color:#b91c1c">This file is ' + fmtSize(file.size) + '. Please choose one under 5 MB.</span>';
        return;
    }
    note.textContent = 'Preparing photo…';
    let out = file;
    try {
        const bmp = await loadBitmap(file);
        const w = bmp.width || bmp.naturalWidth, h = bmp.height || bmp.naturalHeight;
        const scale = Math.min(1, PHOTO_MAX_SIDE / Math.max(w, h));
        if (scale < 1 || file.size > 600 * 1024 || !/jpe?g/.test(file.type)) {
            const c = document.createElement('canvas');
            c.width = Math.round(w * scale); c.height = Math.round(h * scale);
            const ctx = c.getContext('2d');
            ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, c.width, c.height);
            ctx.drawImage(bmp, 0, 0, c.width, c.height);
            const blob = await new Promise(r => c.toBlob(r, 'image/jpeg', PHOTO_QUALITY));
            if (blob && blob.size < file.size) {
                const name = (file.name.replace(/\.[^.]+$/, '') || 'photo') + '.jpg';
                out = new File([blob], name, { type: 'image/jpeg', lastModified: Date.now() });
                const dt = new DataTransfer();
                dt.items.add(out);
                inp.files = dt.files;
            }
        }
    } catch (e) {
        out = file; // could not read (e.g. HEIC on some phones): upload the original
    }
    const thumb = document.createElement('img');
    thumb.src = URL.createObjectURL(out);
    thumb.alt = '';
    thumb.style.cssText = 'width:48px;height:48px;object-fit:cover;border-radius:8px;border:1px solid var(--gray-200)';
    const text = document.createElement('span');
    if (out.size > PHOTO_LIMIT) {
        text.innerHTML = '<span style="color:#b91c1c">This photo is ' + fmtSize(out.size) + '. Please choose one under 5 MB.</span>';
    } else {
        text.innerHTML = '<i class="fa-solid fa-circle-check" style="color:var(--success)"></i> Ready (' + fmtSize(out.size) + (out !== file ? ', shrunk from ' + fmtSize(file.size) : '') + ')';
    }
    note.innerHTML = '';
    note.append(thumb, text);
}
