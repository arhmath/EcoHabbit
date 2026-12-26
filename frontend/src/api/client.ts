import axios, { type AxiosError } from 'axios'
import { getToken } from '../lib/tokenStorage'
import { toApiError } from './errors'

const baseURL = (import.meta.env.VITE_API_URL?.trim() || '/api/v1').replace(/\/+$/, '')

export const api = axios.create({
  baseURL,
  timeout: 20_000,
  headers: { Accept: 'application/json' },
})

let onUnauthorized: () => void = () => {}
export function setUnauthorizedHandler(fn: () => void) {
  onUnauthorized = fn
}

api.interceptors.request.use((config) => {
  const token = getToken()
  if (token) config.headers.Authorization = `Bearer ${token}`
  return config
})

api.interceptors.response.use(
  (res) => res,
  (error: AxiosError) => {
    const err = toApiError(error)
    // 401 pada login/register berarti kredensial salah, bukan sesi habis.
    const isAuthCall = /\/(login|register)$/.test(error.config?.url ?? '')
    if (err.status === 401 && !isAuthCall) onUnauthorized()
    return Promise.reject(err)
  },
)
