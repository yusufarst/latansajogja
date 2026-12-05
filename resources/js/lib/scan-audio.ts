// docs/04-UI-UX.md §9.2 (IS-09): scan tones from the Web Audio API, no audio files. Success is one short high tone,
// error two low tones, warning one mid tone. "Bunyi saat scan" switches them off; sound never replaces visible feedback.

export type Tone = 'success' | 'warning' | 'error';

/** One beep: its frequency in Hz, when it starts (seconds after the first) and how long it lasts (seconds). */
export type ToneStep = { frequency: number; start: number; duration: number };

export const TONE_STEPS: Record<Tone, ToneStep[]> = {
    success: [{ frequency: 1320, start: 0, duration: 0.08 }],
    warning: [{ frequency: 660, start: 0, duration: 0.14 }],
    error: [
        { frequency: 220, start: 0, duration: 0.12 },
        { frequency: 220, start: 0.18, duration: 0.12 },
    ],
};

type AudioWindow = Window & { webkitAudioContext?: typeof AudioContext };

let context: AudioContext | null = null;

function audioContext(): AudioContext | null {
    if (typeof window === 'undefined') {
        return null;
    }
    if (context === null) {
        const Context = window.AudioContext ?? (window as AudioWindow).webkitAudioContext;
        if (!Context) {
            return null;
        }
        context = new Context();
    }

    return context;
}

/** Plays the tone when sound is on; silent and harmless where audio is missing or not yet allowed. */
export function playTone(tone: Tone, enabled: boolean): void {
    if (!enabled) {
        return;
    }
    try {
        const audio = audioContext();
        if (!audio) {
            return;
        }
        if (audio.state === 'suspended') {
            void audio.resume();
        }
        const now = audio.currentTime;
        for (const step of TONE_STEPS[tone]) {
            const oscillator = audio.createOscillator();
            const gain = audio.createGain();
            const begin = now + step.start;
            const end = begin + step.duration;
            oscillator.type = 'sine';
            oscillator.frequency.value = step.frequency;
            // A short fade in and out avoids clicks.
            gain.gain.setValueAtTime(0.0001, begin);
            gain.gain.exponentialRampToValueAtTime(0.2, begin + 0.01);
            gain.gain.exponentialRampToValueAtTime(0.0001, end);
            oscillator.connect(gain).connect(audio.destination);
            oscillator.start(begin);
            oscillator.stop(end + 0.02);
        }
    } catch {
        // Feedback by sound is optional; the visible message always exists.
    }
}
