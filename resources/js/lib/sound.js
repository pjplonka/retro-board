/**
 * A short chime played with the Web Audio API (no sound files needed).
 *
 * Browsers only let a page make sound after the person has interacted with it,
 * so the audio context is created/resumed on the first pointer or key press.
 */
let context = null;

function audioContext() {
    if (!context) {
        const AudioContext = window.AudioContext ?? window.webkitAudioContext;
        if (!AudioContext) {
            return null;
        }
        context = new AudioContext();
    }
    if (context.state === 'suspended') {
        context.resume();
    }
    return context;
}

if (typeof window !== 'undefined') {
    const unlock = () => {
        audioContext();
        window.removeEventListener('pointerdown', unlock);
        window.removeEventListener('keydown', unlock);
    };
    window.addEventListener('pointerdown', unlock);
    window.addEventListener('keydown', unlock);
}

/** Three rising tones, about a second long. */
export function playChime() {
    const audio = audioContext();
    if (!audio) {
        return;
    }

    [660, 880, 1320].forEach((frequency, index) => {
        const start = audio.currentTime + index * 0.22;
        const oscillator = audio.createOscillator();
        const gain = audio.createGain();
        oscillator.type = 'sine';
        oscillator.frequency.value = frequency;
        gain.gain.setValueAtTime(0.0001, start);
        gain.gain.exponentialRampToValueAtTime(0.35, start + 0.02);
        gain.gain.exponentialRampToValueAtTime(0.0001, start + 0.45);
        oscillator.connect(gain).connect(audio.destination);
        oscillator.start(start);
        oscillator.stop(start + 0.5);
    });
}

const MUTED_KEY = 'retro:timer-muted';

export function isMuted() {
    try {
        return localStorage.getItem(MUTED_KEY) === '1';
    } catch {
        return false;
    }
}

export function setMuted(muted) {
    try {
        localStorage.setItem(MUTED_KEY, muted ? '1' : '0');
    } catch {
        // Storage unavailable; the choice lasts only for this page view.
    }
}
