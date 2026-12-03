import { createRouter, createWebHistory } from 'vue-router'
import { auth } from './auth.js'
import LoginView from './views/LoginView.vue'
import DashboardView from './views/DashboardView.vue'
import ApplicationsView from './views/ApplicationsView.vue'
import ApplicationFormView from './views/ApplicationFormView.vue'

const router = createRouter({
  history: createWebHistory(),
  routes: [
    { path: '/login', name: 'login', component: LoginView, meta: { guest: true } },
    { path: '/', name: 'dashboard', component: DashboardView },
    { path: '/applications', name: 'applications', component: ApplicationsView },
    { path: '/applications/new', name: 'application-new', component: ApplicationFormView },
    { path: '/applications/:id', name: 'application-edit', component: ApplicationFormView, props: true },
    { path: '/:pathMatch(.*)*', redirect: '/' },
  ],
})

// Pages need a login, except the login page itself (which logged-in users skip).
router.beforeEach((to) => {
  if (!to.meta.guest && !auth.isLoggedIn) return { name: 'login', query: { redirect: to.fullPath } }
  if (to.meta.guest && auth.isLoggedIn) return { name: 'dashboard' }
  return true
})

export default router
