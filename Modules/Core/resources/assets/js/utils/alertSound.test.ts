import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import {
  patternDurationSeconds,
  playAlertPattern,
  resetAlertSoundCooldownForTest,
} from './alertSound'

describe('alertSound utility', () => {
  const createdOscillators: Array<{
    type: string
    frequency: { setValueAtTime: ReturnType<typeof vi.fn> }
    start: ReturnType<typeof vi.fn>
    stop: ReturnType<typeof vi.fn>
    connect: ReturnType<typeof vi.fn>
  }> = []
  const createdGains: Array<{
    gain: {
      setValueAtTime: ReturnType<typeof vi.fn>
      exponentialRampToValueAtTime: ReturnType<typeof vi.fn>
    }
    connect: ReturnType<typeof vi.fn>
  }> = []

  beforeEach(() => {
    createdOscillators.length = 0
    createdGains.length = 0
    resetAlertSoundCooldownForTest()

    const mockContext = {
      currentTime: 0,
      state: 'running',
      destination: {},
      resume: vi.fn().mockResolvedValue(undefined),
      createDynamicsCompressor: vi.fn(() => ({
        threshold: { setValueAtTime: vi.fn() },
        knee: { setValueAtTime: vi.fn() },
        ratio: { setValueAtTime: vi.fn() },
        attack: { setValueAtTime: vi.fn() },
        release: { setValueAtTime: vi.fn() },
        connect: vi.fn(),
      })),
      createOscillator: vi.fn(() => {
        const osc = {
          type: 'sine',
          frequency: { setValueAtTime: vi.fn() },
          start: vi.fn(),
          stop: vi.fn(),
          connect: vi.fn(),
        }
        createdOscillators.push(osc)
        return osc
      }),
      createGain: vi.fn(() => {
        const gainNode = {
          gain: {
            setValueAtTime: vi.fn(),
            exponentialRampToValueAtTime: vi.fn(),
          },
          connect: vi.fn(),
        }
        createdGains.push(gainNode)
        return gainNode
      }),
    }

    vi.stubGlobal(
      'AudioContext',
      vi.fn(() => mockContext),
    )
  })

  afterEach(() => {
    vi.unstubAllGlobals()
  })

  it('plays long multi-second patterns for both notifications and kitchen orders', () => {
    expect(patternDurationSeconds('notification_alert')).toBeGreaterThan(3.0)
    expect(patternDurationSeconds('chime')).toBeGreaterThan(3.0)
    expect(patternDurationSeconds('bell')).toBeGreaterThan(3.0)
  })

  it('schedules loud dual-oscillator tones and prevents overlapping echo bursts', async () => {
    const firstPlayed = playAlertPattern('notification_alert', { volume: 100 })
    expect(firstPlayed).toBe(true)

    await Promise.resolve()

    // 8 steps * 2 oscillators (primary triangle + octave harmonic sine) = 16 oscillators
    expect(createdOscillators.length).toBe(16)
    expect(createdOscillators[0]?.type).toBe('triangle')
    expect(createdGains[0]?.gain.exponentialRampToValueAtTime).toHaveBeenCalledWith(
      0.85,
      expect.any(Number),
    )

    // Subsequent call inside 1800ms cooldown is suppressed unless forced
    const duplicateSuppressed = playAlertPattern('chime', { volume: 100 })
    expect(duplicateSuppressed).toBe(false)

    const forcedPlayed = playAlertPattern('chime', { volume: 100, force: true })
    expect(forcedPlayed).toBe(true)
  })
})
