export function yawRatio(positions) {
    const left = positions[0].x;
    const width = positions[16].x - left;
    return width > 0 ? (positions[30].x - left) / width : NaN;
}

export function medianYaw(ratios) {
    const sorted = [...ratios].sort((a, b) => a - b);
    const middle = Math.floor(sorted.length / 2);
    return sorted.length % 2 ? sorted[middle] : (sorted[middle - 1] + sorted[middle]) / 2;
}

export function turnProgress(ratio, baseline) {
    if (!Number.isFinite(ratio) || !Number.isFinite(baseline)) return 0;
    return Math.min(1, Math.abs(ratio - baseline) / 0.12);
}

export function startTurn(baseline, direction) {
    return {
        phase: baseline >= 0.35 && baseline <= 0.65 ? 'turn' : 'recalibrate',
        baseline,
        direction,
        consecutive: 0,
        wrongDirection: false,
    };
}

export function checkTurn(state, ratio) {
    const { phase, baseline, direction, consecutive } = state;
    if (phase !== 'turn' && phase !== 'return') return state;
    if (!Number.isFinite(ratio)) return { ...state, consecutive: 0, wrongDirection: false };

    // Turning left moves the nose right in the raw frame and left in the mirrored preview.
    const higher = ratio >= baseline + 0.12;
    const lower = ratio <= baseline - 0.12;
    if (phase === 'turn' && (direction === 'left' ? lower : higher)) {
        return { ...state, consecutive: 0, wrongDirection: true };
    }
    const inRange = phase === 'turn'
        ? (direction === 'left' ? higher : lower)
        : ratio >= baseline - 0.05 && ratio <= baseline + 0.05;
    const count = inRange ? consecutive + 1 : 0;
    if (count < 3) return { ...state, consecutive: count, wrongDirection: false };

    return { ...state, phase: phase === 'turn' ? 'return' : 'verified', consecutive: 0, wrongDirection: false };
}
