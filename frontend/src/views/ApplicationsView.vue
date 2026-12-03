<script setup>
import { ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { api } from '../api/client.js'
import { STATUSES } from '../statuses.js'
import StatusBadge from '../components/StatusBadge.vue'

const route = useRoute()
const router = useRouter()

// Filters live in the URL, so a filtered list can be bookmarked and survives a refresh.
const search = ref(route.query.q ?? '')
const items = ref([])
const meta = ref({ page: 1, last_page: 1, total: 0 })
const loading = ref(false)
const error = ref('')

async function load() {
  loading.value = true
  error.value = ''
  try {
    const result = await api.listApplications({
      status: route.query.status,
      q: route.query.q,
      sort: route.query.sort ?? 'newest',
      page: route.query.page ?? 1,
      per_page: 10,
    })
    items.value = result.data
    meta.value = result.meta
  } catch (e) {
    error.value = e.message
  } finally {
    loading.value = false
  }
}

function setQuery(changes) {
  const query = { ...route.query, ...changes }
  if (!('page' in changes)) delete query.page // new filter → back to page 1
  Object.keys(query).forEach((k) => (query[k] === '' || query[k] == null) && delete query[k])
  router.push({ query })
}

// Wait until the user stops typing before searching.
let timer
watch(search, (value) => {
  clearTimeout(timer)
  timer = setTimeout(() => setQuery({ q: value.trim() }), 300)
})

watch(() => route.query, load, { immediate: true })

async function remove(item) {
  if (!window.confirm(`Delete ${item.company} – ${item.position}?`)) return
  try {
    await api.deleteApplication(item.id)
    if (items.value.length === 1 && meta.value.page > 1) {
      setQuery({ page: meta.value.page - 1 })
    } else {
      load()
    }
  } catch (e) {
    error.value = e.message
  }
}
</script>

<template>
  <div class="page-head">
    <h1>Applications</h1>
    <RouterLink to="/applications/new" class="btn btn-primary">+ New application</RouterLink>
  </div>

  <div class="toolbar card">
    <label class="sr-only" for="search">Search</label>
    <input id="search" v-model="search" type="search" placeholder="Search company or position…" />

    <label class="sr-only" for="status">Status</label>
    <select id="status" :value="route.query.status ?? ''" @change="setQuery({ status: $event.target.value })">
      <option value="">All statuses</option>
      <option v-for="s in STATUSES" :key="s.value" :value="s.value">{{ s.label }}</option>
    </select>

    <label class="sr-only" for="sort">Sort</label>
    <select id="sort" :value="route.query.sort ?? 'newest'" @change="setQuery({ sort: $event.target.value })">
      <option value="newest">Newest first</option>
      <option value="oldest">Oldest first</option>
      <option value="deadline">Nearest deadline</option>
      <option value="company">Company A–Z</option>
    </select>
  </div>

  <p v-if="error" class="error">{{ error }}</p>

  <div class="card table-wrap">
    <table>
      <thead>
        <tr>
          <th>Company</th>
          <th>Position</th>
          <th>Status</th>
          <th>Applied</th>
          <th>Deadline</th>
          <th><span class="sr-only">Actions</span></th>
        </tr>
      </thead>
      <tbody>
        <tr v-if="loading && items.length === 0">
          <td colspan="6" class="muted">Loading…</td>
        </tr>
        <tr v-else-if="items.length === 0">
          <td colspan="6" class="muted">No applications found.</td>
        </tr>
        <tr v-for="item in items" :key="item.id">
          <td><strong>{{ item.company }}</strong></td>
          <td>{{ item.position }}</td>
          <td><StatusBadge :status="item.status" /></td>
          <td>{{ item.applied_on ?? '—' }}</td>
          <td>{{ item.deadline ?? '—' }}</td>
          <td class="actions">
            <RouterLink :to="{ name: 'application-edit', params: { id: item.id } }" class="btn btn-ghost">Edit</RouterLink>
            <button type="button" class="btn btn-danger" @click="remove(item)">Delete</button>
          </td>
        </tr>
      </tbody>
    </table>
  </div>

  <div v-if="meta.last_page > 1" class="pagination">
    <button type="button" class="btn btn-ghost" :disabled="meta.page <= 1" @click="setQuery({ page: meta.page - 1 })">
      ← Previous
    </button>
    <span class="muted">Page {{ meta.page }} of {{ meta.last_page }} · {{ meta.total }} total</span>
    <button type="button" class="btn btn-ghost" :disabled="meta.page >= meta.last_page" @click="setQuery({ page: meta.page + 1 })">
      Next →
    </button>
  </div>
</template>
