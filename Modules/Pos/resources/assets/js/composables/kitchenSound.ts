import type { ComputedRef } from 'vue'
import { onMounted } from 'vue'
import {
  attachAlertAudioUnlockListeners,
  playAlertPattern,
} from '@/modules/core/utils/alertSound.ts'

export interface KitchenSoundSettings {
  enabled?: boolean
  new_order?: string | null
  order_updated?: string | null
  volume?: number | null
}

export function useKitchenSound(settings: ComputedRef<KitchenSoundSettings | null>) {
  function playPattern(name: string | null | undefined, force = false): void {
    const config = settings.value

    if (!config?.enabled) {
      return
    }

    playAlertPattern(name || 'chime', {
      volume: config.volume ?? 100,
      force,
    })
  }

  function playNewOrder(): void {
    playPattern(settings.value?.new_order || 'chime', false)
  }

  function playOrderUpdated(): void {
    playPattern(settings.value?.order_updated || 'double_beep', false)
  }

  onMounted(() => {
    attachAlertAudioUnlockListeners()
  })

  return {
    playNewOrder,
    playOrderUpdated,
  }
}
