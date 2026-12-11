import { busyButton, initUi } from './ui';
import { initAdminUi } from './admin-ui';

const dialog = document.querySelector('#action-dialog');
const image = dialog.querySelector('[data-dialog-photo]');
const dialogStatus = dialog.querySelector('[data-dialog-status]');
const confirmButton = dialog.querySelector('[data-dialog-confirm]');
const cancelButton = dialog.querySelector('[value="cancel"]');
let pendingForm;
let submitter;
let approvedForm;
let trigger;

function openDialog(control, title, message, confirmLabel) {
    trigger = control;
    dialog.returnValue = 'cancel';
    dialog.querySelector('h2').textContent = title;
    dialog.querySelector('[data-dialog-message]').textContent = message;
    confirmButton.hidden = !confirmLabel;
    confirmButton.textContent = confirmLabel || '';
    cancelButton.textContent = confirmLabel ? 'Batal' : 'Tutup';
    dialog.showModal();
}

for (const button of document.querySelectorAll('[data-confirm] button[type="submit"]')) button.disabled = false;

document.addEventListener('submit', event => {
    const form = event.target;
    if (!form.dataset.confirm) return;
    if (approvedForm === form) {
        approvedForm = undefined;
        return;
    }
    event.preventDefault();
    pendingForm = form;
    submitter = event.submitter ?? form.querySelector('button[type="submit"]');
    const popover = form.closest('[popover]');
    popover?.hidePopover();
    const control = popover ? document.querySelector(`[popovertarget="${popover.id}"]`) : submitter;
    openDialog(control, form.dataset.confirmTitle, form.dataset.confirm, form.dataset.confirmLabel ?? submitter.textContent.trim());
});

document.addEventListener('click', event => {
    const link = event.target.closest('[data-snapshot]');
    if (!link || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
    event.preventDefault();
    dialogStatus.hidden = false;
    dialogStatus.textContent = 'Memuat foto presensi…';
    image.hidden = false;
    image.src = link.href;
    openDialog(link, link.textContent.trim(), '', null);
});

image.addEventListener('load', () => { dialogStatus.hidden = true; });
image.addEventListener('error', () => {
    if (!image.hasAttribute('src')) return;
    image.hidden = true;
    dialogStatus.textContent = 'Foto gagal dimuat. Tutup dialog dan buka kembali untuk mencoba lagi.';
});

dialog.addEventListener('close', () => {
    image.hidden = true;
    image.removeAttribute('src');
    dialogStatus.hidden = true;
    if (dialog.returnValue === 'confirm' && pendingForm) {
        approvedForm = pendingForm;
        pendingForm.requestSubmit(submitter);
    } else {
        trigger?.focus();
    }
    pendingForm = undefined;
});

const navToggle = document.querySelector('.nav-toggle');
if (navToggle) {
    const sidebar = document.querySelector('#sidebar');
    const backdrop = document.querySelector('.sidebar-backdrop');
    const main = document.querySelector('main');
    const skip = document.querySelector('.skip-link');
    const account = document.querySelector('.account-menu');
    const accountToggle = account.querySelector('summary');
    const mobile = matchMedia('(width < 768px)');
    function setSidebar(open, moveFocus = false) {
        const drawer = open && mobile.matches;
        const restoreFocus = !open && (sidebar.contains(document.activeElement) || !backdrop.hidden);
        sidebar.hidden = !open;
        sidebar.inert = !open;
        backdrop.hidden = !drawer;
        navToggle.setAttribute('aria-expanded', String(open));
        for (const element of [account, main, skip]) element.inert = drawer;
        if (drawer) account.open = false;
        if (drawer && moveFocus) sidebar.querySelector('a').focus();
        if (restoreFocus) navToggle.focus();
    }
    setSidebar(!mobile.matches);
    navToggle.hidden = false;
    mobile.addEventListener('change', () => setSidebar(!mobile.matches));
    navToggle.addEventListener('click', () => setSidebar(sidebar.hidden, true));
    backdrop.addEventListener('click', () => setSidebar(false));
    document.addEventListener('click', event => {
        if (account.open && !account.contains(event.target)) account.open = false;
    });
    document.addEventListener('keydown', event => {
        if (event.defaultPrevented || document.querySelector('dialog[open]')) return;
        if (event.key === 'Escape' && !backdrop.hidden) setSidebar(false);
        else if (event.key === 'Escape' && account.open) {
            account.open = false;
            accountToggle.focus();
        } else if (event.key === 'Tab' && !backdrop.hidden) {
            const last = sidebar.querySelector('a:last-child');
            if ((event.shiftKey && document.activeElement === navToggle) || (!event.shiftKey && document.activeElement === last)) {
                event.preventDefault();
                (event.shiftKey ? last : navToggle).focus();
            }
        }
    });
}

const period = document.querySelector('[data-date-range]');
if (period) {
    const fields = [...period.querySelectorAll('input')];
    const summary = period.querySelector('summary');
    const formatter = new Intl.DateTimeFormat('id-ID', { day: '2-digit', month: 'short', year: 'numeric', timeZone: 'UTC' });
    for (const field of fields) field.addEventListener('invalid', () => { period.open = true; });
    period.addEventListener('change', () => {
        const dates = fields.map(field => field.valueAsDate);
        if (dates.every(Boolean)) document.querySelector('#period-value').textContent = dates.map(date => formatter.format(date)).join(' - ');
    });
    period.addEventListener('keydown', event => {
        if (event.key === 'Escape' && period.open) {
            event.preventDefault();
            period.open = false;
            summary.focus();
        }
    });
}

for (const button of document.querySelectorAll('[data-fill-ip]')) {
    button.addEventListener('click', () => {
        const field = button.form.elements.cidr;
        field.value = button.dataset.fillIp;
        field.focus();
    });
}

for (const form of document.querySelectorAll('[data-face-form]')) {
    const input = form.elements.reference_photo;
    const preview = form.querySelector('.face-preview');
    const reference = form.querySelector('[data-current-reference]');
    const fieldErrors = form.querySelector('[data-face-errors]');
    const helpId = input.getAttribute('aria-describedby').split(' ')[0];
    const status = form.querySelector('[role="status"]');
    const save = form.querySelector('button[type="submit"]');
    let url;
    let running = false;

    input.addEventListener('change', () => {
        if (url) URL.revokeObjectURL(url);
        url = input.files[0] ? URL.createObjectURL(input.files[0]) : null;
        if (url) preview.src = url;
        else preview.removeAttribute('src');
        preview.hidden = !url;
        status.textContent = '';
        fieldErrors.hidden = true;
        input.removeAttribute('aria-invalid');
        input.setAttribute('aria-describedby', helpId);
    });

    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (running || !url) return;
        if (input.files[0].size > 5 * 1024 * 1024) {
            status.textContent = 'Pilih foto berukuran maksimal 5 MB.';
            return;
        }
        running = true;
        const restore = busyButton(save);
        input.disabled = true;
        status.textContent = 'Memuat model wajah…';
        let failureMessage = 'Model wajah gagal dimuat. Periksa koneksi dan coba lagi.';
        try {
            const face = await import('./face');
            await face.loadFace();
            failureMessage = 'Foto gagal dibuka. Pilih berkas JPEG, PNG, atau WebP.';
            const photo = new Image();
            photo.src = url;
            await photo.decode();
            status.textContent = 'Memeriksa wajah pada foto…';
            failureMessage = 'Deteksi wajah pada foto gagal. Coba gunakan foto lain.';
            const faces = await face.detectFaces(photo);
            if (faces.length !== 1) {
                status.textContent = faces.length ? 'Foto memuat lebih dari satu wajah. Pilih foto satu orang.' : 'Tidak ada wajah yang terbaca. Pilih foto dengan wajah menghadap kamera.';
                return;
            }
            status.textContent = 'Menyimpan wajah referensi…';
            input.disabled = false;
            const body = new FormData(form);
            input.disabled = true;
            body.set('face_descriptor', JSON.stringify(Array.from(faces[0].descriptor)));
            failureMessage = 'Foto gagal dikirim ke server. Periksa koneksi dan coba lagi.';
            const response = await fetch(form.action, { method: 'POST', headers: { Accept: 'application/json' }, body });
            failureMessage = 'Foto belum tersimpan. Coba lagi.';
            const data = await response.json();
            if (!response.ok) {
                const errors = [data.errors?.reference_photo, data.errors?.face_descriptor].flat().filter(Boolean);
                if (errors.length) {
                    fieldErrors.textContent = errors.join(' ');
                    fieldErrors.hidden = false;
                    input.setAttribute('aria-invalid', 'true');
                    input.setAttribute('aria-describedby', `${helpId} ${fieldErrors.id}`);
                    status.textContent = '';
                    return;
                }
                failureMessage = data.message || failureMessage;
                throw new Error(`HTTP ${response.status}: ${failureMessage}`);
            }
            const card = document.querySelector(`[data-row-id="${form.dataset.faceRow}"]`);
            const badge = card.querySelector('[data-face-state]');
            badge.textContent = 'Wajah terdaftar';
            badge.classList.replace('badge-missing', 'badge-positive');
            const avatar = card.querySelector('.avatar');
            const photoElement = new Image(64, 64);
            photoElement.alt = '';
            photoElement.src = card.dataset.referenceUrl + '?versi=' + Date.now();
            avatar.replaceChildren(photoElement);
            reference.src = photoElement.src;
            reference.hidden = false;
            input.value = '';
            input.dispatchEvent(new Event('change'));
            status.textContent = data.message;
        } catch (error) {
            console.error(error);
            status.textContent = failureMessage;
        } finally {
            running = false;
            restore();
            input.disabled = false;
        }
    });
}

const attendance = document.querySelector('#attendance');
if (attendance) {
    import('./attendance').then(module => module.initAttendance(attendance)).catch(failure => {
        console.error(failure);
        const status = attendance.querySelector('[data-camera-status]');
        const error = attendance.querySelector('[data-error]');
        const retry = attendance.querySelector('[data-retry]');
        status.textContent = '';
        attendance.querySelector('[data-camera-stage]').hidden = true;
        error.textContent = 'Verifikasi gagal dimuat. Muat ulang halaman untuk mencoba lagi.';
        error.hidden = false;
        retry.hidden = false;
        retry.addEventListener('click', () => location.reload(), { once: true });
        error.focus();
    });
}

if (document.querySelector('[data-office-map]')) {
    import('./map').then(module => module.officeMaps()).catch(error => {
        console.error(error);
        for (const status of document.querySelectorAll('[data-map-status]')) {
            status.textContent = status.closest('[data-wfh-form]')
                ? 'Peta gagal dimuat. Muat ulang halaman untuk mencoba lagi.'
                : 'Peta gagal dimuat. Masukkan koordinat secara manual.';
        }
    });
}

initUi();
initAdminUi();
