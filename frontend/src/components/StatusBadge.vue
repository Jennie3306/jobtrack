<script setup>
import { statusLabel } from '../statuses.js'

defineProps({
  status: { type: String, required: true },
})
</script>

<template>
  <span class="badge" :class="`badge-${status}`">{{ statusLabel(status) }}</span>
</template>
