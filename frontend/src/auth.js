import { reactive } from 'vue'

// Shared login state. The token is kept in localStorage so a refresh keeps you signed in.
const TOKEN_KEY = 'jobtrack_token'

export const auth = reactive({
  token: localStorage.getItem(TOKEN_KEY),
  user: null,

  get isLoggedIn() {
    return Boolean(this.token)
  },

  setSession(token, user) {
    this.token = token
    this.user = user
    localStorage.setItem(TOKEN_KEY, token)
  },

  clear() {
    this.token = null
    this.user = null
    localStorage.removeItem(TOKEN_KEY)
  },
})
