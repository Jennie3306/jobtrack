import { auth } from '../auth.js'

const BASE_URL = import.meta.env.VITE_API_URL ?? ''

/** Error thrown for non-2xx responses; `errors` holds field messages from a 422. */
export class ApiError extends Error {
  constructor(status, message, errors = {}) {
    super(message)
    this.status = status
    this.errors = errors
  }
}

async function request(method, path, { body, query } = {}) {
  const url = new URL(BASE_URL + path, window.location.origin)
  Object.entries(query ?? {}).forEach(([key, value]) => {
    if (value !== '' && value !== null && value !== undefined) url.searchParams.set(key, value)
  })

  const headers = { Accept: 'application/json' }
  if (body !== undefined) headers['Content-Type'] = 'application/json'
  if (auth.token) headers.Authorization = `Bearer ${auth.token}`

  const response = await fetch(url, {
    method,
    headers,
    body: body === undefined ? undefined : JSON.stringify(body),
  })

  if (response.status === 401 && auth.token) {
    // Token expired or revoked: sign out locally and send the user to the login page.
    auth.clear()
    window.location.assign('/login')
  }

  const data = response.status === 204 ? null : await response.json().catch(() => null)
  if (!response.ok) {
    throw new ApiError(response.status, data?.message ?? 'Something went wrong.', data?.errors ?? {})
  }
  return data
}

export const api = {
  register: (payload) => request('POST', '/api/auth/register', { body: payload }),
  login: (payload) => request('POST', '/api/auth/login', { body: payload }),
  me: () => request('GET', '/api/auth/me'),
  logout: () => request('POST', '/api/auth/logout'),

  listApplications: (query) => request('GET', '/api/applications', { query }),
  getApplication: (id) => request('GET', `/api/applications/${id}`),
  createApplication: (payload) => request('POST', '/api/applications', { body: payload }),
  updateApplication: (id, payload) => request('PATCH', `/api/applications/${id}`, { body: payload }),
  deleteApplication: (id) => request('DELETE', `/api/applications/${id}`),
  history: (id) => request('GET', `/api/applications/${id}/history`),
  stats: () => request('GET', '/api/applications/stats'),
}
