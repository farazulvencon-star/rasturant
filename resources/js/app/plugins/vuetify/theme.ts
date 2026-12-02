import type { ThemeDefinition } from 'vuetify'
import type { AppSettings, ThemeMode } from '@/modules/core/contracts/AppState.ts'

const SYSTEM_THEME_MEDIA_QUERY = '(prefers-color-scheme: dark)'

export const staticPrimaryColor = '#276E5C'
export const staticPrimaryDarkenColor = '#1E5749'
export const staticSecondaryColor = '#C79E5E'
export const staticDarkSurfaceColor = '#18201E'
export const staticDarkOnSurfaceColor = '#EEF2F0'
export const themes: Record<string, ThemeDefinition> = {
  light: {
    dark: false,
    colors: {
      primary: staticPrimaryColor,
      'on-primary': '#ffffff',
      'primary-darken-1': staticPrimaryDarkenColor,
      'primary-light': '#3A947D',
      secondary: staticSecondaryColor,
      'on-secondary': '#161E1C',
      'secondary-darken-1': '#9A7438',
      'secondary-light': '#D9B982',
      success: '#276E5C',
      'on-success': '#ffffff',
      'success-darken-1': '#1E5749',
      'success-light': '#3A947D',
      info: '#2B5B5E',
      'on-info': '#ffffff',
      'info-darken-1': '#204749',
      'info-light': '#488185',
      warning: '#8F6824',
      'on-warning': '#ffffff',
      'warning-darken-1': '#73531B',
      'warning-light': '#C79E5E',
      error: '#B83A3A',
      'on-error': '#ffffff',
      'error-darken-1': '#962B2B',
      'error-light': '#D45757',
      background: '#F3F4F6',
      'on-background': '#111827',
      surface: '#FFFFFF',
      'on-surface': '#111827',
      'grey-50': '#F9FAFB',
      'grey-100': '#F3F4F6',
      'grey-200': '#E5E7EB',
      'grey-300': '#D1D5DB',
      'grey-400': '#9CA3AF',
      'grey-500': '#6B7280',
      'grey-600': '#4B5563',
      'grey-700': '#374151',
      'grey-800': '#1F2937',
      'grey-900': '#111827',
      'grey-light': '#F3F4F6',
      'perfect-scrollbar-thumb': '#9CA3AF',
      'skin-bordered-background': '#FFFFFF',
      'skin-bordered-surface': '#FFFFFF',
      'sidebar-surface': '#16211E',
      'on-sidebar-surface': '#F3F4F6',
      'expansion-panel-text-custom-bg': '#F9FAFB',
    },

    variables: {
      'code-color': '#1E5749',
      'overlay-scrim-background': '#111827',
      'tooltip-background': '#111827',
      'overlay-scrim-opacity': 0.55,
      'hover-opacity': 0.06,
      'focus-opacity': 0.12,
      'selected-opacity': 0.1,
      'activated-opacity': 0.16,
      'pressed-opacity': 0.14,
      'dragged-opacity': 0.1,
      'disabled-opacity': 0.72,
      'border-color': '#111827',
      'border-opacity': 0.22,
      'table-header-color': '#F9FAFB',
      'high-emphasis-opacity': 1,
      'medium-emphasis-opacity': 1,
      'switch-opacity': 0.4,
      'switch-disabled-track-opacity': 0.4,
      'switch-disabled-thumb-opacity': 0.6,
      'switch-checked-disabled-opacity': 0.4,
      'track-bg': '#D1D5DB',
      'chat-bg': '#F3F4F6',
      // Shadows
      'shadow-key-umbra-color': '#111827',
      'shadow-xs-opacity': 0.05,
      'shadow-sm-opacity': 0.05,
      'shadow-md-opacity': 0.06,
      'shadow-lg-opacity': 0.06,
      'shadow-xl-opacity': 0.06,
      'table-head-bg': '#F3F4F6',
      'on-table-head-bg': '#111827',
    },
  },
  dark: {
    dark: true,
    colors: {
      primary: '#3A947D',
      'on-primary': '#ffffff',
      'primary-darken-1': '#276E5C',
      'primary-light': '#52B097',
      secondary: '#C79E5E',
      'on-secondary': '#161E1C',
      'secondary-darken-1': '#9A7438',
      'secondary-light': '#D9B982',
      success: '#4DB396',
      'on-success': '#111615',
      'success-darken-1': '#3A947D',
      'success-light': '#6CC5AC',
      info: '#6EB5C4',
      'on-info': '#111615',
      'info-darken-1': '#4F97A6',
      'info-light': '#8EC9D5',
      warning: '#C79E5E',
      'on-warning': '#161E1C',
      'warning-darken-1': '#9A7438',
      'warning-light': '#D9B982',
      error: '#E57373',
      'on-error': '#111615',
      'error-darken-1': '#C95656',
      'error-light': '#EF9A9A',
      background: '#111615',
      'on-background': staticDarkOnSurfaceColor,
      surface: staticDarkSurfaceColor,
      'on-surface': staticDarkOnSurfaceColor,
      'grey-50': '#1B2421',
      'grey-100': '#222D29',
      'grey-200': '#2A3733',
      'grey-300': '#3A4A45',
      'grey-400': '#566963',
      'grey-500': '#768A83',
      'grey-600': '#9AB0A8',
      'grey-700': '#B7C7C1',
      'grey-800': '#D4DFDB',
      'grey-900': '#EEF2F0',
      'grey-light': '#1F2926',
      'perfect-scrollbar-thumb': '#3A4A45',
      'skin-bordered-background': staticDarkSurfaceColor,
      'skin-bordered-surface': staticDarkSurfaceColor,
      'sidebar-surface': '#131918',
      'on-sidebar-surface': staticDarkOnSurfaceColor,
    },
    variables: {
      'code-color': '#52B097',
      'overlay-scrim-background': '#111615',
      'tooltip-background': '#EEF2F0',
      'overlay-scrim-opacity': 0.6,
      'hover-opacity': 0.06,
      'focus-opacity': 0.1,
      'selected-opacity': 0.08,
      'activated-opacity': 0.16,
      'pressed-opacity': 0.14,
      'dragged-opacity': 0.1,
      'disabled-opacity': 0.4,
      'border-color': '#EEF2F0',
      'border-opacity': 0.24,
      'table-header-color': '#18201E',
      'high-emphasis-opacity': 1,
      'medium-emphasis-opacity': 1,
      'switch-opacity': 0.4,
      'switch-disabled-track-opacity': 0.4,
      'switch-disabled-thumb-opacity': 0.8,
      'switch-checked-disabled-opacity': 0.3,
      'track-bg': '#2A3733',
      'chat-bg': '#18201E',

      // Shadows
      'shadow-key-umbra-color': '#0C1110',
      'shadow-xs-opacity': 0.18,
      'shadow-sm-opacity': 0.2,
      'shadow-md-opacity': 0.22,
      'shadow-lg-opacity': 0.24,
      'shadow-xl-opacity': 0.26,

      'table-head-bg': '#222D29',
      'on-table-head-bg': '#EEF2F0',
    },
  },
}

export function getSystemThemeMode(): 'light' | 'dark' {
  if (typeof window === 'undefined' || typeof window.matchMedia !== 'function') {
    return 'light'
  }

  return window.matchMedia(SYSTEM_THEME_MEDIA_QUERY).matches ? 'dark' : 'light'
}

export function resolveThemeMode(mode: ThemeMode): 'light' | 'dark' {
  return mode === 'system' ? getSystemThemeMode() : mode
}

export function watchSystemThemeMode(
  callback: (mode: 'light' | 'dark') => void,
): (() => void) | undefined {
  if (typeof window === 'undefined' || typeof window.matchMedia !== 'function') {
    return undefined
  }

  const mediaQuery = window.matchMedia(SYSTEM_THEME_MEDIA_QUERY)
  const listener = () => callback(mediaQuery.matches ? 'dark' : 'light')

  if (typeof mediaQuery.addEventListener === 'function') {
    mediaQuery.addEventListener('change', listener)

    return () => mediaQuery.removeEventListener('change', listener)
  }

  mediaQuery.addListener(listener)

  return () => mediaQuery.removeListener(listener)
}

export function applyThemeSettings(
  theme: ThemeController,
  settings: AppSettings,
  mode: ThemeMode = settings.default_theme_mode,
): void {
  applyAppearanceColors(theme.themes.value.light?.colors, {
    primary: settings.theme_primary_color,
    secondary: settings.theme_secondary_color,
    success: settings.theme_success_color,
    info: settings.theme_info_color,
    warning: settings.theme_warning_color,
    error: settings.theme_error_color,
  })

  applyAppearanceColors(theme.themes.value.dark?.colors, {
    primary: settings.theme_dark_primary_color || settings.theme_primary_color,
    secondary: settings.theme_dark_secondary_color || settings.theme_secondary_color,
    success: settings.theme_dark_success_color || settings.theme_success_color,
    info: settings.theme_dark_info_color || settings.theme_info_color,
    warning: settings.theme_dark_warning_color || settings.theme_warning_color,
    error: settings.theme_dark_error_color || settings.theme_error_color,
  })

  theme.change(resolveThemeMode(mode))
}

export default themes

function applyAppearanceColors(
  colors: Record<string, string> | undefined,
  appearanceColors: Record<
    'primary' | 'secondary' | 'success' | 'info' | 'warning' | 'error',
    string
  >,
): void {
  if (!colors) {
    return
  }

  colors.primary = appearanceColors.primary
  colors['primary-darken-1'] = appearanceColors.primary
  colors.secondary = appearanceColors.secondary
  colors['secondary-darken-1'] = appearanceColors.secondary
  colors['secondary-light'] = appearanceColors.secondary
  colors.success = appearanceColors.success
  colors['success-darken-1'] = appearanceColors.success
  colors.info = appearanceColors.info
  colors['info-darken-1'] = appearanceColors.info
  colors.warning = appearanceColors.warning
  colors['warning-darken-1'] = appearanceColors.warning
  colors.error = appearanceColors.error
  colors['error-darken-1'] = appearanceColors.error
}

type ThemeController = {
  themes: {
    value: Record<string, { colors: Record<string, string> }>
  }
  change: (name: string) => void
}
