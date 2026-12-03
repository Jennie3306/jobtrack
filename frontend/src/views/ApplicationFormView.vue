<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import { api } from '../api/client.js'
import { STATUSES, statusLabel } from '../statuses.js'

// Used for both "new" (no id) and "edit" (id from the URL).
const props = defineProps({ id: { type: String, default: null } })
const router = useRouter()
const isEdit = computed(() => props.id !== null)

const FIELDS = ['company', 'position', 'status', 'location', 'job_url', 'applied_on', 'deadline', 'notes']
const form = reactive(Object.fromEntries(FIELDS.map((f) => [f, f === 'status' ? 'wishlist' : ''])))
const history = ref([])
const errors = ref({})
const message = ref('')
const saving = ref(false)
const loading = ref(false)

onMounted(async () => {
  if (!isEdit.value) return
  loading.value = true
  try {
    const [{ data }, historyResult] = await Promise.all([api.getApplication(props.id), api.history(props.id)])
    FIELDS.forEach((f) => (form[f] = data[f] ?? ''))
    history.value = historyResult.data
  } catch (e) {
    message.value = e.message
  } finally {
    loading.value = false
  }
})

async function save() {
  saving.value = true
  errors.value = {}
  message.value = ''
  try {
    const payload = { ...form }
    if (isEdit.value) {
      await api.updateApplication(props.id, payload)
    } else {
      await api.createApplication(payload)
    }
    router.push({ name: 'applications' })
  } catch (e) {
    errors.value = e.errors ?? {}
    message.value = e.message
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <div class="page-head">
    <h1>{{ isEdit ? 'Edit application' : 'New application' }}</h1>
    <RouterLink to="/applications" class="btn btn-ghost">← Back</RouterLink>
  </div>

  <p v-if="loading" class="muted">Loading…</p>

  <div v-else class="form-layout">
    <form class="card" novalidate @submit.prevent="save">
      <p v-if="message" class="error">{{ message }}</p>

      <div class="grid-2">
        <div class="field">
          <label for="company">Company *</label>
          <input id="company" v-model="form.company" maxlength="150" />
          <p v-if="errors.company" class="error">{{ errors.company }}</p>
        </div>
        <div class="field">
          <label for="position">Position *</label>
          <input id="position" v-model="form.position" maxlength="150" />
          <p v-if="errors.position" class="error">{{ errors.position }}</p>
        </div>
        <div class="field">
          <label for="status">Status</label>
          <select id="status" v-model="form.status">
            <option v-for="s in STATUSES" :key="s.value" :value="s.value">{{ s.label }}</option>
          </select>
          <p v-if="errors.status" class="error">{{ errors.status }}</p>
        </div>
        <div class="field">
          <label for="location">Location</label>
          <input id="location" v-model="form.location" maxlength="150" />
          <p v-if="errors.location" class="error">{{ errors.location }}</p>
        </div>
        <div class="field">
          <label for="applied_on">Applied on</label>
          <input id="applied_on" v-model="form.applied_on" type="date" />
          <p v-if="errors.applied_on" class="error">{{ errors.applied_on }}</p>
        </div>
        <div class="field">
          <label for="deadline">Deadline</label>
          <input id="deadline" v-model="form.deadline" type="date" />
          <p v-if="errors.deadline" class="error">{{ errors.deadline }}</p>
        </div>
      </div>

      <div class="field">
        <label for="job_url">Job posting URL</label>
        <input id="job_url" v-model="form.job_url" type="url" placeholder="https://…" />
        <p v-if="errors.job_url" class="error">{{ errors.job_url }}</p>
      </div>
      <div class="field">
        <label for="notes">Notes</label>
        <textarea id="notes" v-model="form.notes" rows="5" maxlength="5000"></textarea>
        <p v-if="errors.notes" class="error">{{ errors.notes }}</p>
      </div>

      <button type="submit" class="btn btn-primary" :disabled="saving">
        {{ saving ? 'Saving…' : isEdit ? 'Save changes' : 'Create application' }}
      </button>
    </form>

    <aside v-if="isEdit" class="card">
      <h2>Status history</h2>
      <ol class="timeline">
        <li v-for="(h, i) in history" :key="i">
          <strong>{{ h.from_status ? `${statusLabel(h.from_status)} → ${statusLabel(h.to_status)}` : `Created as ${statusLabel(h.to_status)}` }}</strong>
          <span class="muted">{{ h.changed_at }}</span>
        </li>
      </ol>
    </aside>
  </div>
</template>
