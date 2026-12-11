import { reactive } from "vue";

// Reads names aloud with the browser's own speech synthesis (Web Speech API). Works offline in
// Chrome, Edge and Safari when a Chinese voice is installed; settings are kept per browser.

const STORAGE_KEY = "book.election.speech";

export interface SpeechSettings {
    enabled: boolean;
    rate: number;
    voiceURI: string | null;
}

export const speechSupported = typeof window !== "undefined" && "speechSynthesis" in window;

export const speech = reactive({
    settings: load(),
    voices: [] as SpeechSynthesisVoice[],
});

function load(): SpeechSettings {
    const fallback: SpeechSettings = { enabled: true, rate: 1.1, voiceURI: null };
    try {
        return { ...fallback, ...JSON.parse(localStorage.getItem(STORAGE_KEY) ?? "{}") };
    } catch {
        return fallback;
    }
}

export function saveSpeechSettings(): void {
    localStorage.setItem(STORAGE_KEY, JSON.stringify(speech.settings));
}

function refreshVoices(): void {
    if (!speechSupported) return;
    // Chinese voices first; the list is long on some systems.
    speech.voices = window.speechSynthesis.getVoices()
        .filter((v) => v.lang.toLowerCase().startsWith("zh") || v.lang.toLowerCase().startsWith("cmn"));
}

if (speechSupported) {
    refreshVoices();
    window.speechSynthesis.addEventListener?.("voiceschanged", refreshVoices);
}

function pickVoice(): SpeechSynthesisVoice | null {
    const { voiceURI } = speech.settings;
    return speech.voices.find((v) => v.voiceURI === voiceURI)
        ?? speech.voices.find((v) => /zh[-_]CN/i.test(v.lang))
        ?? speech.voices[0]
        ?? null;
}

/** Say `text`, cutting off whatever is still being read, so fast counting never queues up. */
export function say(text: string, force = false): void {
    if (!speechSupported || (!speech.settings.enabled && !force) || !text) return;

    const synth = window.speechSynthesis;
    synth.cancel();

    const utterance = new SpeechSynthesisUtterance(text);
    const voice = pickVoice();
    if (voice) utterance.voice = voice;
    utterance.lang = voice?.lang ?? "zh-CN";
    utterance.rate = speech.settings.rate;
    synth.speak(utterance);
}
