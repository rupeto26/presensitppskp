import { attendanceMap } from './map';
import { checkTurn, medianYaw, startTurn, yawRatio } from './liveness';
import { cameraFeedback, fillAttendanceResult } from './attendance-ui';
import { assessLocation, distanceSummary, formatDistance, gpsAccuracyLimit } from './attendance-steps.js';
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

async function openCamera(video, signal, checkLocation) {
    signal.throwIfAborted();
    let stream;
    try {
        stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'user' }, audio: false });
    } catch (error) {
        throw new Error(cameraError(error), { cause: error });
    }
    try {
        checkLocation();
        signal.throwIfAborted();
    } catch (error) {
        stream.getTracks().forEach(track => track.stop());
        throw error;
    }
    video.hidden = false;
    video.srcObject = stream;
    let cancelPlay;
    try {
        const aborted = new Promise((_, reject) => {
            cancelPlay = () => reject(signal.reason);
            signal.addEventListener('abort', cancelPlay, { once: true });
        });
        await Promise.race([video.play(), aborted]);
    } catch (error) {
        signal.throwIfAborted();
        throw new Error('Pratinjau kamera gagal dimulai. Coba lagi.', { cause: error });
    } finally {
        signal.removeEventListener('abort', cancelPlay);
    }
    checkLocation();
    signal.throwIfAborted();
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

function describeLocation(record) {
    const { mode, office, wfh_location: wfhLocation, distance_m: distance } = record;
    if (wfhLocation) return mode ? `${mode} · ${wfhLocation}` : `Di lokasi WFH: ${wfhLocation}`;
    return [
        mode,
        distance == null ? null : `dengan jarak ${formatDistance(distance)}`,
        office ? `dari ${office}` : null,
    ].filter(Boolean).join(' ');
}

const ipLabel = officeIp => `IP: ${officeIp ? 'Kantor' : 'Luar'}`;

export function initAttendance(root) {
    const find = selector => root.querySelector(selector);
    const retry = find('[data-retry]');
    const error = find('[data-error]');
    const errorPanel = find('[data-camera-error]');
    const locationPanel = find('[data-location]');
    const result = find('[data-result]');
    const conflict = find('[data-conflict]');
    const confirmButton = conflict.querySelector('[value="confirm"]');
    const cancelButton = conflict.querySelector('[value="cancel"]');
    const video = find('video');
    const cameraStatus = find('[data-camera-status]');
    const stage = find('[data-camera-stage]');
    const feedback = cameraFeedback(stage, find('[data-step-chip]'));
    const waiting = find('[data-location-wait]');
    const blocked = find('[data-location-block]');
    const blockedMessage = find('[data-block-message]');
    const blockedRetry = find('[data-block-retry]');
    const gpsProgress = find('[data-gps-progress]');
    const gpsDots = Array.from(gpsProgress.children);
    const offices = JSON.parse(find('[data-offices]').textContent);
    const wfhLocations = JSON.parse(find('[data-wfh-locations]').textContent);
    const generalAccuracyLimit = Number(root.dataset.maxGpsAccuracy);
    const officeAccuracyLimit = Number(root.dataset.maxGpsAccuracyOffice);

    let run;
    // An aborted getUserMedia request can still resolve with an active stream.
    let cameraTask;
    let updateMap;
    let payload;
    let confirmTarget;
    let reloadOnRetry = false;

    function closeCamera() {
        video.srcObject?.getTracks().forEach(track => track.stop());
        video.srcObject = null;
    }

    function stopFace(current) {
        current?.faceRun?.abort();
        if (current) {
            current.faceRun = null;
            current.capture = null;
        }
        closeCamera();
        feedback.hide();
    }

    function stop() {
        run?.controller.abort();
        clearTimeout(run?.expiry);
        stopFace(run);
    }

    function instruct(message) {
        if (cameraStatus.textContent !== message) cameraStatus.textContent = message;
    }

    function showError(message) {
        stop();
        instruct('');
        waiting.hidden = blocked.hidden = true;
        gpsProgress.hidden = true;
        stage.hidden = errorPanel.hidden = false;
        error.textContent = message;
        error.focus();
    }

    function showLocation(accuracy, { office, distance, wfhLocation, mode, network, networkWarning }) {
        const summary = distanceSummary(office, distance, wfhLocation, mode);
        find('[data-distance-box]').toggleAttribute('data-outside', summary.outside);
        find('[data-distance-label]').textContent = summary.label;
        find('[data-accuracy]').textContent = accuracy == null ? 'Tidak tersedia' : Math.round(accuracy) + ' m';
        const networkLabel = find('[data-network]');
        networkLabel.textContent = network;
        networkLabel.classList.toggle('status-warning', Boolean(networkWarning));
    }

    function showWaiting() {
        blocked.hidden = true;
        stage.hidden = false;
        waiting.hidden = false;
        instruct('');
    }

    function reconcile(current) {
        if (current.controller.signal.aborted || current.submitting) return;
        clearTimeout(current.expiry);
        current.samples = freshSamples(current.samples);
        const best = current.samples.length ? bestSample(current.samples) : null;
        const assessment = best ? assessLocation(best, offices, wfhLocations) : null;
        if (best && best !== current.displayedSample) {
            current.displayedSample = best;
            showLocation(best.accuracy, assessment);
            locationPanel.hidden = false;
            const mapNode = find('[data-map]');
            const mapStatus = find('[data-map-status]');
            try {
                const { office, wfhLocation } = assessment;
                if (updateMap) updateMap(best, office, wfhLocation);
                else updateMap = attendanceMap(mapNode, best, office, mapStatus, wfhLocations, wfhLocation);
            } catch (failure) {
                console.error(failure);
                mapStatus.textContent = 'Peta gagal ditampilkan. Jarak dan akurasi tetap tersedia.';
            }
        }

        if (best && (current.collecting || assessment.state === 'continue')) {
            current.expiry = setTimeout(() => reconcile(current), Math.max(0, best.ts + 30_000 - Date.now()));
        }
        const maxAccuracy = gpsAccuracyLimit(assessment, generalAccuracyLimit, officeAccuracyLimit);
        if (assessment && assessment.state !== 'continue') {
            stopFace(current);
            waiting.hidden = true;
            stage.hidden = false;
            if (blockedMessage.textContent !== assessment.message) blockedMessage.textContent = assessment.message;
            blocked.dataset.state = assessment.state;
            blockedRetry.textContent = assessment.state === 'network' ? 'Periksa lagi' : 'Periksa lokasi lagi';
            blocked.hidden = false;
            instruct('');
            return;
        }
        if (!best || best.accuracy > maxAccuracy) {
            stopFace(current);
            if (!best) {
                current.displayedSample = null;
                locationPanel.hidden = true;
            }
            showWaiting();
            if (!current.collecting) {
                if (best) showError(`Akurasi ${Math.round(best.accuracy)} m melebihi batas ${maxAccuracy} m. Coba di area terbuka.`);
                else void collectLocation(current);
            }
            return;
        }

        const retryHadFocus = document.activeElement === blockedRetry;
        blocked.hidden = waiting.hidden = true;
        if (current.modelError) {
            showError(current.modelError);
            return;
        }
        if (current.capture) {
            if (current.collecting) {
                instruct('Wajah terverifikasi. Menunggu lokasi.');
                return;
            }
            const timezone = Intl.DateTimeFormat().resolvedOptions().timeZone;
            if (!timezone) {
                showError('Zona waktu perangkat tidak tersedia. Periksa setelan tanggal dan waktu.');
                return;
            }
            current.submitting = true;
            clearTimeout(current.expiry);
            payload = { ...current.capture, samples: current.samples, client_timezone: timezone,
                latitude: best.lat, longitude: best.lng, accuracy: best.accuracy };
            void submit();
        } else if (!current.faceRun) {
            stage.hidden = false;
            if (current.face && !cameraTask) startFace(current);
            else instruct(current.face ? 'Menyiapkan kamera' : 'Memuat model wajah');
        }
        if (retryHadFocus) {
            cameraStatus.tabIndex = -1;
            cameraStatus.focus();
        }
    }

    async function collectLocation(current) {
        const { signal } = current.controller;
        current.collecting = true;
        gpsProgress.hidden = false;
        gpsDots.forEach(dot => dot.removeAttribute('data-filled'));
        const receivedTimes = new Map();
        try {
            if (!window.isSecureContext) throw new Error('Lokasi memerlukan HTTPS. Buka alamat Presensi yang aman.');
            if (!navigator.geolocation) throw new Error('Lokasi tidak tersedia di perangkat atau browser ini.');
            await watchLocation(signal, sample => {
                const receivedAt = Date.now();
                if (receivedAt - sample.ts >= 30_000) return 0;
                const previousReceipt = receivedTimes.get(sample.ts);
                receivedTimes.set(sample.ts, receivedAt);
                current.samples = freshSamples(current.samples);
                if (previousReceipt === receivedAt) return current.samples.length;
                if (previousReceipt !== undefined || current.samples.some(item => item.ts === sample.ts)) sample.ts = receivedAt;
                if (!current.samples.some(item => item.ts === sample.ts)) {
                    current.samples.push(sample);
                    current.samples.sort((a, b) => a.ts - b.ts);
                }
                gpsDots.forEach((dot, index) => dot.toggleAttribute('data-filled', index < current.samples.length));
                reconcile(current);
                return current.samples.length;
            });
            signal.throwIfAborted();
            if (!freshSamples(current.samples).length) throw new Error('Lokasi tidak tersedia. Nyalakan lokasi dan coba di area terbuka.');
            current.collecting = false;
            gpsProgress.hidden = true;
            reconcile(current);
        } catch (failure) {
            if (!signal.aborted) showError(failure.message);
        }
    }

    function startFace(current) {
        const controller = new AbortController();
        const { signal } = controller;
        current.faceRun = controller;
        instruct('Meminta izin kamera');
        cameraTask = (async () => {
            if (!navigator.mediaDevices?.getUserMedia) throw new Error('Kamera tidak tersedia di perangkat atau browser ini.');
            await openCamera(video, signal, () => reconcile(current));
            signal.throwIfAborted();
            feedback.step({ modelReady: true });
            const capture = await verifyTurn(video, current.face, signal, instruct, feedback.frame);
            reconcile(current);
            signal.throwIfAborted();
            current.capture = capture;
            video.poster = current.capture.snapshot;
            closeCamera();
        })().catch(failure => {
            if (signal.aborted) return;
            console.error(failure.cause ?? failure);
            showError(failure.message || 'Verifikasi gagal. Coba lagi.');
        }).finally(() => {
            cameraTask = undefined;
            if (current.faceRun === controller) current.faceRun = null;
            if (run) reconcile(run);
        });
    }

    function verify() {
        stop();
        payload = null;
        reloadOnRetry = false;
        const current = { controller: new AbortController(), samples: [] };
        run = current;
        errorPanel.hidden = true;
        error.textContent = '';
        locationPanel.hidden = true;
        showWaiting();
        void collectLocation(current);
        void import('./face').then(async face => {
            await face.loadFace();
            current.face = face;
        }).catch(failure => {
            console.error(failure);
            current.modelError = 'Model wajah gagal dimuat. Periksa koneksi lalu coba lagi.';
        }).then(() => reconcile(current));
    }
    async function submit(confirm = false) {
        if (!payload || run.controller.signal.aborted) return;
        if (payload.samples.some(sample => Date.now() - sample.ts >= 30_000)) {
            payload = null;
            if (conflict.open) conflict.close('confirm');
            showError('Sampel lokasi sudah kedaluwarsa. Ulangi verifikasi.');
            return;
        }
        const { signal } = run.controller;
        feedback.step({ modelReady: true, phase: 'verified' });
        cameraStatus.textContent = 'Menyimpan presensi…';
        try {
            const response = await fetch(root.dataset.endpoint, {
                method: 'POST',
                signal,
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
            signal.throwIfAborted();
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
            const mode = field('mode');
            showLocation(field('accuracy_m'), {
                office, distance, wfhLocation, mode,
                network: field('wifi_outage') ? 'Wi-Fi kantor sedang gangguan' : field('ip_is_office') ? 'Wi-Fi kantor' : 'Bukan Wi-Fi kantor',
                networkWarning: field('wifi_outage'),
            });
            fillAttendanceResult(result, { side, at: field('at'), mode, officeName: office?.name, wfhName: wfhLocation?.name });
            payload = null;
            feedback.step({ modelReady: true, saved: true });
            cameraStatus.textContent = '';
            await feedback.finish();
            signal.throwIfAborted();
            result.hidden = false;
            result.focus();
        } catch (failure) {
            if (signal.aborted) return;
            if (conflict.open) conflict.close('confirm');
            console.error(failure.cause ?? failure);
            showError(failure.message);
        }
    }

    retry.addEventListener('click', () => {
        if (errorPanel.hidden) return;
        if (reloadOnRetry) location.reload();
        else verify();
    });
    blockedRetry.addEventListener('click', () => {
        if (blocked.hidden || run.controller.signal.aborted) return;
        if (blocked.dataset.state === 'network') {
            blockedRetry.disabled = true;
            stop();
            location.reload();
        } else {
            verify();
        }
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
    });
    const hiddenLimit = 120_000;
    let hiddenSince;
    let hiddenTimer;
    function pauseCamera() {
        if (!run?.faceRun || run.controller.signal.aborted) return;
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
