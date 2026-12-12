import { turnProgress } from './liveness';
import { reducedMotion } from './ui';
import { cameraStep, resultSummary } from './attendance-steps.js';

export function fillAttendanceResult(result, record) {
    const summary = resultSummary(record);
    for (const [field, text] of Object.entries(summary)) {
        result.querySelector(`[data-result-${field}]`).textContent = text;
    }
}

export function cameraFeedback(stage, chip) {
    const video = stage.querySelector('video');
    const preview = stage.querySelector('.camera-preview');
    const guide = stage.querySelector('.face-guide');
    const arrow = stage.querySelector('[data-turn-arrow]');
    const meter = stage.querySelector('[data-turn-meter]');
    const progress = stage.querySelector('[data-turn-progress]');
    const fill = progress.firstElementChild;
    const done = stage.querySelector('[data-turn-done]');

    function sizePreview() {
        if (!video.videoWidth || !video.videoHeight || video.hidden) return;
        preview.style.setProperty('--video-ratio', video.videoWidth / video.videoHeight);
    }

    video.addEventListener('loadedmetadata', sizePreview);
    video.addEventListener('resize', sizePreview);

    function step(state) {
        const current = cameraStep(state);
        const label = current == null ? '' : `${current} dari 3`;
        if (chip.textContent !== label) chip.textContent = label;
        chip.hidden = current == null;
    }

    function frame(ratio, challenge) {
        if (!stage.hidden) step({ modelReady: true, phase: challenge?.phase });
        guide.hidden = false;
        guide.toggleAttribute('data-detected', Number.isFinite(ratio));
        const turning = challenge?.phase === 'turn';
        const passed = ['return', 'verified'].includes(challenge?.phase);
        arrow.hidden = !turning;
        if (turning && arrow.dataset.direction !== challenge.direction) arrow.dataset.direction = challenge.direction;
        meter.hidden = !turning && !passed;
        done.hidden = !passed;
        const value = passed ? 1 : turnProgress(ratio, challenge?.baseline);
        fill.style.transform = `scaleX(${value})`;
        const percent = String(Math.round(value * 100));
        if (progress.getAttribute('aria-valuenow') !== percent) progress.setAttribute('aria-valuenow', percent);
    }

    function hide() {
        stage.hidden = true;
        video.hidden = true;
        video.removeAttribute('poster');
        preview.style.removeProperty('--video-ratio');
        stage.removeAttribute('data-finishing');
        frame(NaN);
        step({ modelReady: false });
        guide.hidden = true;
    }

    async function finish() {
        if (!reducedMotion.matches && !stage.hidden) {
            stage.setAttribute('data-finishing', '');
            const animations = stage.getAnimations?.() ?? [];
            await Promise.allSettled(animations.map(animation => animation.finished));
        }
        hide();
    }

    return { frame, hide, finish, step };
}
