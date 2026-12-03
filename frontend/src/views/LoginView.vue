<script setup>
import { reactive, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { api } from '../api/client.js'
import { auth } from '../auth.js'

const router = useRouter()
const route = useRoute()

const mode = ref('login') // 'login' | 'register'
const form = reactive({ name: '', email: '', password: '' })
const errors = ref({})
const message = ref('')
const loading = ref(false)

function switchMode(next) {
  mode.value = next
  errors.value = {}
  message.value = ''
}

async function submit() {
  loading.value = true
  errors.value = {}
  message.value = ''
  try {
    const result = mode.value === 'login'
      ? await api.login({ email: form.email, password: form.password })
      : await api.register({ ...form })
    auth.setSession(result.token, result.user)
    router.push(route.query.redirect ?? '/')
  } catch (error) {
    errors.value = error.errors ?? {}
    message.value = error.message
  } finally {
    loading.value = false
  }
}
</script>

<template>
  <section class="card auth-card">
    <h1>{{ mode === 'login' ? 'Sign in to JobTrack' : 'Create your account' }}</h1>
    <p class="muted">Keep every job and internship application in one place.</p>

    <form novalidate @submit.prevent="submit">
      <div v-if="mode === 'register'" class="field">
        <label for="name">Name</label>
        <input id="name" v-model="form.name" autocomplete="name" />
        <p v-if="errors.name" class="error">{{ errors.name }}</p>
      </div>
      <div class="field">
        <label for="email">Email</label>
        <input id="email" v-model="form.email" type="email" autocomplete="email" />
        <p v-if="errors.email" class="error">{{ errors.email }}</p>
      </div>
      <div class="field">
        <label for="password">Password</label>
        <input
          id="password"
          v-model="form.password"
          type="password"
          :autocomplete="mode === 'login' ? 'current-password' : 'new-password'"
        />
        <p v-if="errors.password" class="error">{{ errors.password }}</p>
      </div>

      <p v-if="message && Object.keys(errors).length === 0" class="error">{{ message }}</p>

      <button type="submit" class="btn btn-primary btn-block" :disabled="loading">
        {{ loading ? 'Please wait…' : mode === 'login' ? 'Sign in' : 'Create account' }}
      </button>
    </form>

    <p class="switch">
      <template v-if="mode === 'login'">
        No account yet? <button type="button" class="link" @click="switchMode('register')">Register</button>
      </template>
      <template v-else>
        Already registered? <button type="button" class="link" @click="switchMode('login')">Sign in</button>
      </template>
    </p>
  </section>
</template>
