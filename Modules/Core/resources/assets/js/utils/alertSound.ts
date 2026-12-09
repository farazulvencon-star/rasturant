export interface AlertToneStep {
  frequency: number
  duration: number
  gap?: number
}

export interface PlayAlertOptions {
  volume?: number | null
  force?: boolean
}

type AudioWindow = Window &
  typeof globalThis & {
    webkitAudioContext?: typeof AudioContext
  }

export const ALERT_SOUND_PATTERNS: Record<string, AlertToneStep[]> = {
  notification_alert: [
    { frequency: 988, duration: 0.28, gap: 0.05 },
    { frequency: 1318.5, duration: 0.45, gap: 0.16 },
    { frequency: 988, duration: 0.28, gap: 0.05 },
    { frequency: 1318.5, duration: 0.45, gap: 0.16 },
    { frequency: 988, duration: 0.28, gap: 0.05 },
    { frequency: 1318.5, duration: 0.45, gap: 0.16 },
    { frequency: 988, duration: 0.28, gap: 0.05 },
    { frequency: 1568, duration: 0.62, gap: 0 },
  ],
  chime: [
    { frequency: 988, duration: 0.24, gap: 0.05 },
    { frequency: 1318.5, duration: 0.26, gap: 0.05 },
    { frequency: 1568, duration: 0.48, gap: 0.2 },
    { frequency: 988, duration: 0.24, gap: 0.05 },
    { frequency: 1318.5, duration: 0.26, gap: 0.05 },
    { frequency: 1568, duration: 0.48, gap: 0.2 },
    { frequency: 988, duration: 0.24, gap: 0.05 },
    { frequency: 1318.5, duration: 0.26, gap: 0.05 },
    { frequency: 1568, duration: 0.56, gap: 0 },
  ],
  bell: [
    { frequency: 1046.5, duration: 0.62, gap: 0.22 },
    { frequency: 1046.5, duration: 0.62, gap: 0.22 },
    { frequency: 1046.5, duration: 0.62, gap: 0.22 },
    { frequency: 1318.5, duration: 0.78, gap: 0 },
  ],
  double_beep: [
    { frequency: 880, duration: 0.24, gap: 0.08 },
    { frequency: 1175, duration: 0.34, gap: 0.22 },
    { frequency: 880, duration: 0.24, gap: 0.08 },
    { frequency: 1175, duration: 0.34, gap: 0.22 },
    { frequency: 880, duration: 0.24, gap: 0.08 },
    { frequency: 1175, duration: 0.42, gap: 0 },
  ],
  soft_alert: [
    { frequency: 587.3, duration: 0.22, gap: 0.05 },
    { frequency: 784, duration: 0.24, gap: 0.05 },
    { frequency: 987.8, duration: 0.38, gap: 0.18 },
    { frequency: 587.3, duration: 0.22, gap: 0.05 },
    { frequency: 784, duration: 0.24, gap: 0.05 },
    { frequency: 987.8, duration: 0.44, gap: 0 },
  ],
}

const OVERLAP_COOLDOWN_MS = 1800

let sharedContext: AudioContext | null = null
let sharedCompressor: DynamicsCompressorNode | null = null
let listenersAttached = false
let lastPlayedAt = 0

function getAudioGraph(): { context: AudioContext; destination: AudioNode } | null {
  if (typeof window === 'undefined') {
    return null
  }

  const AudioContextConstructor =
    window.AudioContext || (window as AudioWindow).webkitAudioContext

  if (!AudioContextConstructor) {
    return null
  }

  if (!sharedContext || sharedContext.state === 'closed') {
    sharedContext = new AudioContextConstructor()
    sharedCompressor = null
  }

  if (!sharedCompressor) {
    if (typeof sharedContext.createDynamicsCompressor === 'function') {
      const compressor = sharedContext.createDynamicsCompressor()
      compressor.threshold.setValueAtTime(-3, sharedContext.currentTime)
      compressor.knee.setValueAtTime(12, sharedContext.currentTime)
      compressor.ratio.setValueAtTime(12, sharedContext.currentTime)
      compressor.attack.setValueAtTime(0.003, sharedContext.currentTime)
      compressor.release.setValueAtTime(0.25, sharedContext.currentTime)
      compressor.connect(sharedContext.destination)
      sharedCompressor = compressor
    }
  }

  return {
    context: sharedContext,
    destination: sharedCompressor ?? sharedContext.destination,
  }
}

export async function unlockAlertAudio(): Promise<void> {
  const graph = getAudioGraph()

  if (graph && graph.context.state === 'suspended') {
    await graph.context.resume().catch(() => undefined)
  }
}

export function attachAlertAudioUnlockListeners(): void {
  if (typeof window === 'undefined' || listenersAttached) {
    return
  }

  listenersAttached = true

  const unlock = () => {
    void unlockAlertAudio()
  }

  window.addEventListener('pointerdown', unlock, { passive: true })
  window.addEventListener('keydown', unlock, { passive: true })
  window.addEventListener('touchstart', unlock, { passive: true })
}

export function patternDurationSeconds(patternName: string): number {
  const pattern = ALERT_SOUND_PATTERNS[patternName] ?? ALERT_SOUND_PATTERNS.notification_alert ?? []

  return pattern.reduce((sum, step) => sum + step.duration + (step.gap ?? 0.04), 0)
}

export function playAlertPattern(
  patternName: string | null | undefined,
  options: PlayAlertOptions = {},
): boolean {
  attachAlertAudioUnlockListeners()

  const now = Date.now()
  if (!options.force && now - lastPlayedAt < OVERLAP_COOLDOWN_MS) {
    return false
  }

  const graph = getAudioGraph()
  if (!graph) {
    return false
  }

  const pattern =
    ALERT_SOUND_PATTERNS[patternName || ''] ??
    ALERT_SOUND_PATTERNS.notification_alert ??
    []

  if (pattern.length === 0) {
    return false
  }

  const normalizedVolume = Math.min(1, Math.max(0, Number(options.volume ?? 100) / 100))
  if (normalizedVolume <= 0) {
    return false
  }

  lastPlayedAt = now

  const { context, destination } = graph

  void unlockAlertAudio()
    .then(() => {
      let cursor = context.currentTime + 0.02

      pattern.forEach((step) => {
        const start = cursor
        const end = start + step.duration
        const primaryPeak = Math.max(0.001, normalizedVolume * 0.85)
        const harmonicPeak = Math.max(0.001, normalizedVolume * 0.3)

        const primaryOsc = context.createOscillator()
        const primaryGain = context.createGain()
        primaryOsc.type = 'triangle'
        primaryOsc.frequency.setValueAtTime(step.frequency, start)

        primaryGain.gain.setValueAtTime(0.0001, start)
        primaryGain.gain.exponentialRampToValueAtTime(primaryPeak, start + 0.015)
        primaryGain.gain.exponentialRampToValueAtTime(Math.max(0.0001, primaryPeak * 0.45), start + step.duration * 0.65)
        primaryGain.gain.exponentialRampToValueAtTime(0.0001, end)

        primaryOsc.connect(primaryGain)
        primaryGain.connect(destination)
        primaryOsc.start(start)
        primaryOsc.stop(end + 0.02)

        // Add an octave overtone so the alert stays sharp and audible in noisy kitchens.
        const harmonicOsc = context.createOscillator()
        const harmonicGain = context.createGain()
        harmonicOsc.type = 'sine'
        harmonicOsc.frequency.setValueAtTime(step.frequency * 2, start)

        harmonicGain.gain.setValueAtTime(0.0001, start)
        harmonicGain.gain.exponentialRampToValueAtTime(harmonicPeak, start + 0.015)
        harmonicGain.gain.exponentialRampToValueAtTime(0.0001, end)

        harmonicOsc.connect(harmonicGain)
        harmonicGain.connect(destination)
        harmonicOsc.start(start)
        harmonicOsc.stop(end + 0.02)

        cursor = end + (step.gap ?? 0.04)
      })
    })
    .catch(() => undefined)

  return true
}

export function resetAlertSoundCooldownForTest(): void {
  lastPlayedAt = 0
}
