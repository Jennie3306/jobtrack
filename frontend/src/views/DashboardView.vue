<script setup>
import { onMounted, ref } from 'vue'
import { api } from '../api/client.js'
import { STATUSES } from '../statuses.js'
import StatusBadge from '../components/StatusBadge.vue'

const stats = ref(null)
const error = ref('')

onMounted(async () => {
  try {
    stats.value = (await api.stats()).data
  } catch (e) {
    error.value = e.message
  }
})

function daysLeft(date) {
  const today = new Date()
  today.setHours(0, 0, 0, 0)
  const diff = Math.round((new Date(`${date}T00:00:00`) - today) / 86400000)
  return diff === 0 ? 'today' : diff === 1 ? 'tomorrow' : `in ${diff} days`
}
</script>

<template>
  <div class="page-head">
    <h1>Dashboard</h1>
    <RouterLink to="/applications/new" class="btn btn-primary">+ New application</RouterLink>
  </div>

  <p v-if="error" class="error">{{ error }}</p>
  <p v-else-if="!stats" class="muted">Loading…</p>

  <template v-else>
    <div class="stat-grid">
      <div class="stat card">
        <span class="stat-value">{{ stats.total }}</span>
        <span class="muted">Total</span>
      </div>
      <RouterLink
        v-for="s in STATUSES"
        :key="s.value"
        :to="{ name: 'applications', query: { status: s.value } }"
        class="stat card"
      >
        <span class="stat-value">{{ stats.by_status[s.value] }}</span>
        <span class="muted">{{ s.label }}</span>
      </RouterLink>
    </div>

    <section class="card">
      <h2>Upcoming deadlines</h2>
      <p v-if="stats.upcoming_deadlines.length === 0" class="muted">No upcoming deadlines.</p>
      <ul v-else class="deadline-list">
        <li v-for="item in stats.upcoming_deadlines" :key="item.id">
          <RouterLink :to="{ name: 'application-edit', params: { id: item.id } }">
            <strong>{{ item.company }}</strong> · {{ item.position }}
          </RouterLink>
          <StatusBadge :status="item.status" />
          <span class="muted">{{ item.deadline }} ({{ daysLeft(item.deadline) }})</span>
        </li>
      </ul>
    </section>
  </template>
</template>
