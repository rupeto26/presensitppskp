import { attendanceMap } from './map';
import { checkTurn, medianYaw, startTurn, yawRatio } from './liveness';
import { cameraFeedback, fillAttendanceResult } from './attendance-ui';
import { busyButton } from './ui';

const bestSample = samples => samples.reduce((a, b) => b.accuracy < a.accuracy ? b : a);
const freshSamples = samples => samples.filter(sample => Date.now() - sample.ts < 30_000);

function cameraError(error) {
    switch (error.name) {
        case 'NotAllowedError':
        case 'SecurityError': return 'Izin kamera ditolak. Izinkan kamera di setelan situs, lalu coba lagi.';
        case 'NotFoundError':
        case 'OverconstrainedError': return 'Kamera tidak tersedia di perangkat ini.';
        case 'NotReadableError': return 'Kamera tidak dapat dibuka. Tutup aplikasi lain yang memakai kamera.';
        default: return 'Kamera gagal dimulai. Coba lagi.';
    }
}

async function openCamera(video, signal) {
    let stream;
    try {
        stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'user' }, audio: false });
    } catch (error) {
        throw new Error(cameraError(error), { cause: error });
    }
    if (signal.aborted) {
        stream.getTracks().forEach(track => track.stop());
        signal.throwIfAborted();
    }
    video.srcObject = stream;
    try {
        await video.play();
    } catch (error) {
        signal.throwIfAborted();
        throw new Error('Pratinjau kamera gagal dimulai. Coba lagi.', { cause: error });
    }
}

function watchLocation(signal, collect) {
    signal.throwIfAborted();
    return new Promise((resolve, reject) => {
        let watch;
        let pollTimer;
        let stopped = false;
        let deadline;
        const options = { enableHighAccuracy: true, maximumAge: 0, timeout: 10000 };
        const stop = () => {
            stopped = true;
            clearTimeout(timer);
            clearTimeout(pollTimer);
            if (watch !== undefined) navigator.geolocation.clearWatch(watch);
            signal.removeEventListener('abort', cancel);
        };
        const cancel = () => {
            stop();
            reject(signal.reason);
        };
        signal.addEventListener('abort', cancel, { once: true });
        let timer = setTimeout(() => {
            stop();
            reject(new Error('Lokasi tidak tersedia. Nyalakan lokasi dan coba di area terbuka.'));
        }, 15000);
        const finish = () => {
            stop();
            resolve();
        };
        const receive = position => {
            if (stopped) return;
            const now = performance.now();
            if (deadline !== undefined && now >= deadline) {
                finish();
                return;
            }
            if (deadline === undefined) {
                deadline = now + 12000;
                clearTimeout(timer);
                timer = setTimeout(finish, 12000);
            }
            const { latitude: lat, longitude: lng, accuracy } = position.coords;
            if (collect({ lat, lng, accuracy, ts: position.timestamp }) >= 3) finish();
        };
        const onError = error => {
            if (stopped || error.code !== 1) return;
            stop();
            reject(new Error('Izin lokasi ditolak. Izinkan lokasi di setelan situs, lalu coba lagi.', { cause: error }));
        };
        const schedulePoll = () => {
            if (stopped) return;
            pollTimer = setTimeout(() => {
                navigator.geolocation.getCurrentPosition(position => {
                    receive(position);
                    schedulePoll();
                }, error => {
                    onError(error);
                    schedulePoll();
                }, options);
            }, 1500);
        };
        watch = navigator.geolocation.watchPosition(receive, onError, { ...options, timeout: 15000 });
        schedulePoll();
    });
}

function jpeg(canvas) {
    for (let quality = 0.9; quality >= 0.15; quality -= 0.1) {
        const image = canvas.toDataURL('image/jpeg', quality);
        const data = image.slice(image.indexOf(',') + 1);
        const size = data.length * 3 / 4 - (data.endsWith('==') ? 2 : Number(data.endsWith('=')));
        if (image.startsWith('data:image/jpeg,') || !data) break;
        if (image.startsWith('data:image/jpeg;base64,') && size <= 500 * 1024) return image;
    }
    throw new Error('Foto presensi terlalu besar. Ulangi verifikasi.');
}

async function verifyTurn(video, face, signal, instruct, frame) {
    const canvas = document.createElement('canvas');
    canvas.width = 640;
    canvas.height = Math.max(1, Math.round(640 * video.videoHeight / video.videoWidth));
    const context = canvas.getContext('2d', { willReadFrequently: true });
    const started = performance.now();
    const ratios = [];
    let calibrationStarted;
    let challenge;
    let lastVideoTime = -1;
    let frames = 0;
    let loggedFrames = 0;
    let nextFrameLog = started;
    let lastFrameAt = started;
    const detectionError = cause => new Error('Deteksi wajah gagal. Ulangi verifikasi.', { cause });

    instruct('Hadapkan wajah ke kamera.');
    try {
        while (true) {
            signal.throwIfAborted();
            if (video.currentTime === lastVideoTime) {
                await new Promise(resolve => requestAnimationFrame(resolve));
                continue;
            }

            lastVideoTime = video.currentTime;
            context.drawImage(video, 0, 0, canvas.width, canvas.height);
            const faces = await face.detectFaces(canvas, false).catch(cause => { throw detectionError(cause); });
            signal.throwIfAborted();
            const now = performance.now();
            lastFrameAt = now;
            frames++;
            const ratio = faces.length === 1 ? yawRatio(faces[0].landmarks.positions) : NaN;
            if (Number.isFinite(ratio) && now >= nextFrameLog && loggedFrames < 40) {
                console.debug('[liveness] Frame', { frame: frames, r: ratio });
                loggedFrames++;
                nextFrameLog = now + 250;
            }

            if (challenge) {
                challenge = checkTurn(challenge, ratio);
                if (challenge.phase === 'verified') {
                    frame(ratio, challenge);
                    instruct('Gerakan kepala terverifikasi.');
                    const descriptor = await face.describeFace(canvas, faces[0]).catch(cause => { throw detectionError(cause); });
                    signal.throwIfAborted();
                    return { snapshot: jpeg(canvas), face_descriptor: Array.from(descriptor) };
                }
            } else if (Number.isFinite(ratio)) {
                calibrationStarted ??= now;
                ratios.push(ratio);
                if (ratios.length >= 3 && now - calibrationStarted >= 1000) {
                    const baseline = medianYaw(ratios);
                    const direction = crypto.getRandomValues(new Uint8Array(1))[0] < 128 ? 'left' : 'right';
                    challenge = startTurn(baseline, direction);
                    console.debug('[liveness] Kalibrasi', { baseline, frames: ratios.length });
                    if (challenge.phase === 'recalibrate') {
                        throw new Error('Hadapkan wajah lurus ke kamera, lalu ulangi verifikasi.');
                    }
                    console.debug('[liveness] Tantangan', { direction });
                }
            } else {
                calibrationStarted = undefined;
                ratios.length = 0;
            }

            frame(ratio, challenge);
            if (faces.length > 1) instruct('Sisakan satu orang di depan kamera.');
            else if (faces.length === 0) instruct('Wajah belum terlihat');
            else if (!Number.isFinite(ratio)) instruct('Posisikan wajah di tengah kamera.');
            else if (challenge?.phase === 'turn') {
                const direction = challenge.direction === 'left' ? 'kiri' : 'kanan';
                const instruction = `Tolehkan kepala ke ${direction}`;
                instruct(challenge.wrongDirection ? `Arah salah. ${instruction}.` : instruction);
            } else if (challenge?.phase === 'return') instruct('Hadapkan kembali ke depan');
            else instruct('Hadapkan wajah ke kamera.');
        }
    } finally {
        const seconds = (lastFrameAt - started) / 1000;
        console.debug('[liveness] Ringkasan', {
            baseline: challenge?.baseline ?? null,
            direction: challenge?.direction ?? null,
            fps: seconds > 0 ? Math.round(frames / seconds * 10) / 10 : 0,
        });
    }
}

function nearestLocation(sample, locations, withinRadius = false) {
    const rad = degrees => degrees * Math.PI / 180;
    let nearest = null;
    let distance = Infinity;
    for (const location of locations) {
        const lat = Number(location.latitude);
        const lng = Number(location.longitude);
        const a = Math.sin(rad(lat - sample.lat) / 2) ** 2
            + Math.cos(rad(lat)) * Math.cos(rad(sample.lat)) * Math.sin(rad(lng - sample.lng) / 2) ** 2;
        const meters = Math.round(12742000 * Math.asin(Math.sqrt(Math.min(1, a))));
        if ((!withinRadius || meters <= location.radius_m) && meters < distance) {
            nearest = location;
            distance = meters;
        }
    }
    return { location: nearest, distance };
}

function describeLocation(record) {
    const { mode, office, distance_m: distance } = record;
    return [
        mode,
        distance == null ? null : `dengan jarak ${distance} m`,
        office ? `dari ${office}` : null,
    ].filter(Boolean).join(' ');
}

const ipLabel = officeIp => `IP: ${officeIp ? 'Kantor' : 'Luar'}`;

export function initAttendance(root) {
    const find = selector => root.querySelector(selector);
    const retry = find('[data-retry]');
    const error = find('[data-error]');
    const locationPanel = find('[data-location]');
    const result = find('[data-result]');
    const conflict = find('[data-conflict]');
    const confirmButton = conflict.querySelector('[value="confirm"]');
    const cancelButton = conflict.querySelector('[value="cancel"]');
    const video = find('video');
    const cameraStatus = find('[data-camera-status]');
    const stage = find('[data-camera-stage]');
    const feedback = cameraFeedback(stage, find('[data-step-chip]'));
    const gpsStatus = find('[data-gps]');
    const gpsProgress = find('[data-gps-progress]');
    const gpsDots = Array.from(gpsProgress.children);
    const offices = JSON.parse(find('[data-offices]').textContent);
    const wfhLocations = JSON.parse(find('[data-wfh-locations]').textContent);
    const maxAccuracy = Number(root.dataset.maxGpsAccuracy);
    let run;
    let gpsRun;
    let samples = [];
    let displayedSample;
    let updateMap;
    let payload;
    let confirmTarget;
    let reloadOnRetry = false;

    function stop() {
        run?.abort();
        video.srcObject?.getTracks().forEach(track => track.stop());
        video.srcObject = null;
    }

    function instruct(message) {
        if (cameraStatus.textContent !== message) cameraStatus.textContent = message;
    }

    function showError(message) {
        instruct('');
        feedback.hide();
        error.textContent = message;
        error.hidden = false;
        error.focus();
        retry.hidden = false;
    }

    function showLocationSummary(accuracy, office, distance) {
        find('[data-summary-accuracy]').textContent = accuracy == null ? '-' : `${Math.round(accuracy)} m`;
        find('[data-summary-office]').textContent = office ?? '-';
        find('[data-summary-distance]').textContent = distance == null ? '-' : `${distance} m`;
    }

    function showDistance(office, distance, wfhLocation) {
        const inOffice = office && distance != null && distance <= office.radius_m;
        const distanceBox = find('[data-distance-box]');
        if (!inOffice && !wfhLocation) distanceBox.dataset.state = 'outside';
        else delete distanceBox.dataset.state;
        let label = 'Di luar radius lokasi WFH. Tidak ada kantor aktif.';
        if (inOffice) label = `${distance} m dari ${office.name}`;
        else if (wfhLocation) label = `Di lokasi WFH: ${wfhLocation.name}`;
        else if (office && distance != null) label = `${distance} m dari ${office.name}, di luar radius`;
        find('[data-distance-label]').textContent = label;
    }

    function hideGpsProgress() {
        gpsStatus.textContent = '';
        gpsProgress.hidden = true;
    }

    function currentLocation() {
        samples = freshSamples(samples);
        if (!samples.length) return null;
        const best = bestSample(samples);
        return best.accuracy <= maxAccuracy ? { samples, best } : null;
    }

    function showGpsProgress() {
        const message = 'Mengambil lokasi';
        if (gpsStatus.textContent !== message) gpsStatus.textContent = message;
        gpsProgress.hidden = false;
        gpsDots.forEach((dot, index) => dot.toggleAttribute('data-filled', index < samples.length));
        if (!samples.length) return;
        const best = bestSample(samples);
        if (best === displayedSample) return;

        displayedSample = best;
        const { location: office, distance } = nearestLocation(best, offices);
        const { location: wfhLocation } = nearestLocation(best, wfhLocations, true);
        showLocationSummary(best.accuracy, office?.name, office ? distance : null);
        showDistance(office, distance, wfhLocation);
        locationPanel.hidden = false;
        const mapNode = find('[data-map]');
        const mapStatus = find('[data-map-status]');
        try {
            if (updateMap) updateMap(best, office, wfhLocation);
            else updateMap = attendanceMap(mapNode, best, office, mapStatus, wfhLocations, wfhLocation);
        } catch (error) {
            console.error(error);
            mapStatus.textContent = 'Peta gagal ditampilkan. Jarak dan akurasi tetap tersedia.';
        }
    }

    function collectLocation() {
        if (gpsRun) return gpsRun.promise;
        const ready = currentLocation();
        if (ready) return Promise.resolve();

        samples = [];
        displayedSample = undefined;
        locationPanel.hidden = true;
        showLocationSummary(null, null, null);
        showGpsProgress();

        const controller = new AbortController();
        const promise = (async () => {
            if (!window.isSecureContext) throw new Error('Lokasi memerlukan HTTPS. Buka alamat Presensi yang aman.');
            if (!navigator.geolocation) throw new Error('Lokasi tidak tersedia di perangkat atau browser ini.');
            const receivedTimes = new Map();
            await watchLocation(controller.signal, sample => {
                const receivedAt = Date.now();
                const previousReceipt = receivedTimes.get(sample.ts);
                receivedTimes.set(sample.ts, receivedAt);
                samples = freshSamples(samples);
                if (previousReceipt === receivedAt) return samples.length;
                if (previousReceipt !== undefined || samples.some(item => item.ts === sample.ts)) sample.ts = receivedAt;
                if (!samples.some(item => item.ts === sample.ts)) {
                    samples.push(sample);
                    samples.sort((a, b) => a.ts - b.ts);
                }
                showGpsProgress();
                return samples.length;
            });

            const location = currentLocation();
            if (!location) {
                if (!samples.length) throw new Error('Lokasi tidak tersedia. Nyalakan lokasi dan coba di area terbuka.');
                throw new Error(`Akurasi ${Math.round(bestSample(samples).accuracy)} m melebihi batas ${maxAccuracy} m. Coba di area terbuka.`);
            }
        })().finally(() => {
            hideGpsProgress();
            gpsRun = undefined;
        });
        gpsRun = { controller, promise };
        return promise;
    }

    async function captureFace(signal) {
        if (!window.isSecureContext) throw new Error('Kamera memerlukan HTTPS. Buka alamat Presensi yang aman.');
        if (!navigator.mediaDevices?.getUserMedia) throw new Error('Kamera tidak tersedia di perangkat atau browser ini.');
        let face;
        try {
            face = await import('./face');
            await face.loadFace();
        } catch (error) {
            throw new Error('Model wajah gagal dimuat. Periksa koneksi lalu coba lagi.', { cause: error });
        }
        signal.throwIfAborted();
        instruct('Meminta izin kamera...');
        await openCamera(video, signal);
        feedback.step({ modelReady: true });
        const capture = await verifyTurn(video, face, signal, instruct, feedback.frame);
        video.poster = capture.snapshot;
        video.srcObject?.getTracks().forEach(track => track.stop());
        video.srcObject = null;
        return capture;
    }

    async function verify() {
        stop();
        payload = null;
        reloadOnRetry = false;
        run = new AbortController();
        const { signal } = run;
        retry.hidden = true;
        error.hidden = true;
        stage.hidden = false;
        video.hidden = false;
        feedback.step({ modelReady: false });
        instruct('Memuat model wajah...');
        try {
            const locationAttempt = collectLocation();
            const [capture] = await Promise.all([
                captureFace(signal).then(capture => {
                    signal.throwIfAborted();
                    if (gpsRun) instruct('Wajah terverifikasi. Menunggu lokasi.');
                    return capture;
                }),
                locationAttempt,
            ]);
            signal.throwIfAborted();
            if (!currentLocation()) {
                instruct('Wajah terverifikasi. Menunggu lokasi.');
                await collectLocation();
            }
            signal.throwIfAborted();
            const location = currentLocation();
            if (!location) throw new Error('Sampel lokasi sudah kedaluwarsa. Ulangi verifikasi.');
            const timezone = Intl.DateTimeFormat().resolvedOptions().timeZone;
            if (!timezone) throw new Error('Zona waktu perangkat tidak tersedia. Periksa setelan tanggal dan waktu.');
            const { samples, best } = location;
            payload = { ...capture, samples, client_timezone: timezone, latitude: best.lat, longitude: best.lng, accuracy: best.accuracy };
            await submit();
        } catch (failure) {
            if (signal.aborted) return;
            stop();
            console.error(failure.cause ?? failure);
            showError(failure.message || 'Verifikasi gagal. Coba lagi.');
        }
    }

    async function submit(confirm = false) {
        if (!payload) return;
        feedback.step({ modelReady: true, phase: 'verified' });
        cameraStatus.textContent = 'Menyimpan presensi…';
        try {
            const response = await fetch(root.dataset.endpoint, {
                method: 'POST',
                headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
                body: JSON.stringify({ ...payload, confirm_overwrite: confirm, confirm_target: confirm ? confirmTarget : undefined }),
            }).catch(cause => {
                throw new Error('Presensi gagal dikirim ke server. Periksa koneksi dan coba lagi.', { cause });
            });
            const data = await response.json().catch(error => {
                if (response.ok || response.status === 409) {
                    reloadOnRetry = true;
                    throw new Error('Respons server tidak dapat dibaca. Muat ulang halaman untuk memeriksa status presensi.', { cause: error });
                }
                console.error(error);
                return {};
            });
            if (response.status === 409) {
                const { existing, pending, side } = data;
                confirmTarget = `${pending.at.slice(0, 10)}:${side}`;
                const label = side === 'in' ? 'masuk' : 'keluar';
                find('[data-conflict-message]').textContent = `Anda telah melakukan presensi ${label} pukul ${existing.at.slice(11)}.`;
                find('[data-existing-location]').textContent = describeLocation(existing) + '.';
                find('[data-pending]').textContent = `Anda akan melakukan presensi ${pending.mode} pada ${pending.at.slice(11)}.`;
                find('[data-pending-location]').textContent = describeLocation({ ...pending, mode: null });
                find('[data-pending-ip]').textContent = ipLabel(pending.ip_is_office);
                instruct('');
                conflict.returnValue = 'cancel';
                if (!conflict.open) conflict.showModal();
                return;
            }
            if (conflict.open) conflict.close('confirm');
            if (!response.ok) {
                const messages = {
                    401: 'Sesi Anda berakhir. Masuk kembali untuk mengambil presensi.',
                    403: 'Akses presensi ditolak. Periksa status akun atau hubungi admin.',
                    419: 'Sesi halaman berakhir. Muat ulang halaman untuk mencoba lagi.',
                };
                reloadOnRetry = [401, 419].includes(response.status);
                throw new Error(response.status === 422
                    ? Object.values(data.errors ?? {}).flat().join(' ') || data.message || 'Data presensi tidak valid. Ulangi verifikasi.'
                    : messages[response.status] ?? 'Server gagal menyimpan presensi. Coba lagi.');
            }
            const record = data.attendance;
            const side = data.side;
            const field = name => record[`${side}_${name}`];
            const office = field('office');
            const distance = field('distance_m');
            const wfhLocation = field('wfh_location');
            showLocationSummary(field('accuracy_m'), office?.name, distance);
            showDistance(office, distance, wfhLocation);
            find('[data-summary-network]').textContent = field('ip_is_office') ? 'Kantor' : 'Luar kantor';
            fillAttendanceResult(result, { side, at: field('at'), mode: field('mode'), officeName: office?.name });
            payload = null;
            feedback.step({ modelReady: true, saved: true });
            cameraStatus.textContent = '';
            await feedback.finish();
            result.hidden = false;
            result.focus();
        } catch (failure) {
            if (conflict.open) conflict.close('confirm');
            console.error(failure.cause ?? failure);
            showError(failure.message);
        }
    }

    retry.addEventListener('click', () => {
        if (reloadOnRetry) location.reload();
        else verify();
    });
    conflict.addEventListener('submit', async event => {
        if (event.submitter !== confirmButton) return;
        event.preventDefault();
        if (confirmButton.disabled) return;
        const restore = busyButton(confirmButton);
        cancelButton.disabled = true;
        try {
            await submit(true);
        } finally {
            restore();
            cancelButton.disabled = false;
            if (conflict.open) confirmButton.focus();
        }
    });
    conflict.addEventListener('cancel', event => {
        if (confirmButton.disabled) event.preventDefault();
    });
    conflict.addEventListener('close', () => {
        if (conflict.returnValue === 'confirm') return;
        payload = null;
        feedback.hide();
        cameraStatus.textContent = 'Presensi ulang dibatalkan.';
        cameraStatus.tabIndex = -1;
        cameraStatus.focus();
    });
    window.addEventListener('pagehide', () => {
        stop();
        feedback.hide();
        gpsRun?.controller.abort();
    });
    const hiddenLimit = 120_000;
    let hiddenSince;
    let hiddenTimer;
    function pauseCamera() {
        if (!video.srcObject || run?.signal.aborted) return;
        stop();
        showError('Kamera dimatikan setelah tab tidak terlihat selama dua menit.');
    }

    function onVisibilityChange() {
        clearTimeout(hiddenTimer);
        if (document.hidden) {
            hiddenSince = Date.now();
            hiddenTimer = setTimeout(pauseCamera, hiddenLimit);
        } else {
            if (hiddenSince !== undefined && Date.now() - hiddenSince >= hiddenLimit) pauseCamera();
            hiddenSince = undefined;
        }
    }

    document.addEventListener('visibilitychange', onVisibilityChange);
    verify();
    if (document.hidden) onVisibilityChange();
}
