/**
 * Track contiguous playback from an enrolled learner's native video resource.
 *
 * @module local_moodle_lrs_plugin/video
 */
export const init = (cmid, sourceUrl, source, endpoint, sesskey) => {
    const accepted = new URL(sourceUrl);
    let ranges = [];
    let ended = false;
    let busy = false;
    let credited = false;
    let duration = 0;

    const flush = async(keepalive = false) => {
        if (busy || credited || !ranges.length || duration <= 0) {
            return;
        }
        const batch = ranges.splice(0, 24);
        const last = ended && !ranges.length;
        busy = true;
        try {
            const response = await fetch(endpoint, {
                method: 'POST',
                credentials: 'same-origin',
                keepalive,
                body: new URLSearchParams({
                    cmid,
                    sesskey,
                    progress: JSON.stringify({source, duration, ranges: batch, ended: last}),
                }),
            });
            if (response.ok) {
                credited = Boolean((await response.json()).credited);
            } else if (response.status === 429 || response.status >= 500) {
                ranges = [...batch, ...ranges].slice(-64);
            }
        } catch (error) {
            ranges = [...batch, ...ranges].slice(-64);
        } finally {
            busy = false;
        }
    };

    document.querySelectorAll('video').forEach(media => {
        let sample = null;
        const matches = () => {
            if (!media.currentSrc) {
                return false;
            }
            const candidate = new URL(media.currentSrc);
            return candidate.origin === accepted.origin &&
                decodeURI(candidate.pathname) === decodeURI(accepted.pathname) &&
                candidate.searchParams.get('file') === accepted.searchParams.get('file');
        };
        const reset = () => {
            sample = null;
        };
        const mark = (final = false) => {
            if (!matches() || media.seeking || credited || (!final && media.paused) ||
                    !Number.isFinite(media.duration) || media.playbackRate < 0.25 || media.playbackRate > 2) {
                reset();
                return;
            }
            const wall = performance.now();
            const position = Math.round(media.currentTime * 1000);
            duration = Math.round(media.duration * 1000);
            if (sample) {
                const delta = position - sample.position;
                const elapsed = wall - sample.wall;
                if (delta > 0 && elapsed > 0 && elapsed <= 3000 && delta <= 5000 &&
                        delta <= (elapsed * sample.rate) + 300) {
                    const previous = ranges[ranges.length - 1];
                    if (previous && previous[1] === sample.position && position - previous[0] <= 5000) {
                        previous[1] = position;
                    } else {
                        ranges.push([sample.position, position]);
                    }
                    ranges = ranges.slice(-64);
                }
            }
            sample = {wall, position, rate: media.playbackRate};
        };

        media.addEventListener('timeupdate', () => mark(media.ended));
        media.addEventListener('playing', () => mark());
        ['seeking', 'seeked', 'waiting', 'ratechange', 'emptied'].forEach(name => media.addEventListener(name, reset));
        media.addEventListener('pause', () => {
            if (!media.ended) {
                mark(true);
                reset();
            }
        });
        media.addEventListener('ended', () => {
            mark(true);
            if (matches() && ranges.length && ranges[ranges.length - 1][1] >= duration - 1000) {
                ended = true;
            }
            reset();
            void flush();
        });
    });
    const timer = window.setInterval(() => {
        if (credited) {
            window.clearInterval(timer);
        } else {
            void flush();
        }
    }, 5000);
    window.addEventListener('pagehide', () => void flush(true));
};
