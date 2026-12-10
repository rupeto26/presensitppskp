export const NAV_FROM_KEY = 'nav-from';
export const PROGRESS_DELAY_MS = 200;

export function navDirection(fromIndex, toIndex) {
    if (fromIndex === null || toIndex === null || fromIndex === toIndex) return 'fade';
    return fromIndex < toIndex ? 'slide-down' : 'slide-up';
}

export function shouldShowProgress(event, target) {
    return event.button === 0 && !event.defaultPrevented
        && !event.ctrlKey && !event.metaKey && !event.shiftKey && !event.altKey
        && Boolean(target.href) && target.origin === target.pageOrigin
        && !target.download && !target.targetBlank && !target.isDownloadSubmit;
}
