<script setup>
import { onMounted } from 'vue'
import { useRouter } from 'vue-router'
import { auth } from './auth.js'
import { api } from './api/client.js'

const router = useRouter()

// After a page refresh we only have the token, so load the user's name once.
onMounted(async () => {
  if (auth.token && !auth.user) {
    try {
      auth.user = (await api.me()).user
    } catch {
      auth.clear()
    }
  }
})

async function logout() {
  try {
    await api.logout()
  } finally {
    auth.clear()
    router.push({ name: 'login' })
  }
}
</script>

<template>
  <header v-if="auth.isLoggedIn" class="topbar">
    <RouterLink to="/" class="brand">JobTrack</RouterLink>
    <nav>
      <RouterLink to="/">Dashboard</RouterLink>
      <RouterLink to="/applications">Applications</RouterLink>
    </nav>
    <div class="user">
      <span v-if="auth.user">{{ auth.user.name }}</span>
      <button type="button" class="btn btn-ghost" @click="logout">Log out</button>
    </div>
  </header>
  <main class="container">
    <RouterView />
  </main>
</template>
