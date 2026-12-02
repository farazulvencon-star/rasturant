<script lang="ts" setup>
const props = defineProps<{ role?: Record<string, unknown> | null }>()

function getColor() {
  switch (props.role?.name) {
    case 'super_admin': {
      return '#e53935'
    }
    case 'admin': {
      return '#1e88e5'
    }
    case 'manager': {
      return '#00acc1'
    }
    case 'waiter': {
      return '#43a047'
    }
    case 'cashier': {
      return '#fb8c00'
    }
    case 'kitchen': {
      return '#8e24aa'
    }
    case 'admin_branch': {
      return '#05c46b'
    }
    case 'customer': {
      return '#6c5ce7'
    }
    case 'hr_manager': {
      return '#00897b'
    }
    case 'hr_officer': {
      return '#26a69a'
    }
    case 'staff': {
      return '#341f97'
    }
    case 'driver': {
      return '#1976d2'
    }
    case 'dispatcher': {
      return '#546e7a'
    }
    case 'external_courier_operator': {
      return '#5c6bc0'
    }
    case 'inventory': {
      return '#7cb342'
    }
    case 'payroll': {
      return '#8d6e63'
    }
    case 'procurement': {
      return '#f4511e'
    }
    case 'accountant': {
      return '#3949ab'
    }
    case 'accounting_manager': {
      return '#00695c'
    }
    case 'accounting_auditor': {
      return '#6d4c41'
    }
    default: {
      return '#757575'
    }
  }
}
</script>

<template>
  <VChip
    v-if="role"
    :color="getColor()"
    size="small"
    style="font-size: var(--app-font-size-xs, 12px); font-weight: 600"
    text-color="white"
  >
    {{ role?.display_name }}
  </VChip>
</template>
