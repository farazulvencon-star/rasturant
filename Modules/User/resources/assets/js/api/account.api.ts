import { http } from '@/modules/core/api/http.ts'

function toProfileFormData(data: Record<string, unknown>): FormData {
  const formData = new FormData()

  for (const [key, value] of Object.entries(data)) {
    if (value === null || value === undefined) continue
    if (value instanceof File) formData.append(key, value)
    else if (typeof value === 'boolean') formData.append(key, value ? '1' : '0')
    else formData.append(key, `${value}`)
  }

  formData.append('_method', 'PUT')

  return formData
}

export function me() {
  return http.get('/v1/accounts/me')
}

export function updateProfile(data: Record<string, unknown>) {
  if (data.profile_photo instanceof File || data.remove_profile_photo) {
    return http.post('/v1/accounts/profile/update', toProfileFormData(data), {
      headers: { 'Content-Type': 'multipart/form-data' },
    })
  }

  return http.put('/v1/accounts/profile/update', data)
}

export function updatePassword(data: Record<string, unknown>) {
  return http.put('/v1/accounts/password/update', data)
}
