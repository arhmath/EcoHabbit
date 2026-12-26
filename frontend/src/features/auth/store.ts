import { create } from 'zustand'
import * as authApi from '../../api/auth'
import { setUnauthorizedHandler } from '../../api/client'
import { ApiError } from '../../api/errors'
import { clearResourceCache } from '../../hooks/useResource'
import { clearToken, getToken, setToken } from '../../lib/tokenStorage'
import type { AuthPayload, User } from '../../types/api'

type Status = 'booting' | 'authenticated' | 'guest'

interface AuthState {
  user: User | null
  status: Status
  /** Pesan satu kali untuk halaman login, mis. sesi berakhir. */
  notice: string | null
  setSession: (payload: AuthPayload) => void
  bootstrap: () => Promise<void>
  logout: () => Promise<void>
  expire: () => void
  clearNotice: () => void
}

export const useAuthStore = create<AuthState>((set, get) => ({
  user: null,
  status: 'booting',
  notice: null,

  setSession: ({ token, user }) => {
    setToken(token)
    set({ user, status: 'authenticated', notice: null })
  },

  bootstrap: async () => {
    if (!getToken()) {
      set({ user: null, status: 'guest' })
      return
    }
    try {
      const user = await authApi.fetchMe()
      set({ user, status: 'authenticated' })
    } catch (e) {
      if (e instanceof ApiError && (e.status === 401 || e.status === 403)) {
        clearToken()
      }
      if (get().status === 'booting') set({ user: null, status: 'guest', notice: null })
    }
  },

  logout: async () => {
    try {
      await authApi.logout()
    } catch {
      /* token tetap dihapus di klien walau server gagal dihubungi */
    }
    clearToken()
    clearResourceCache()
    set({ user: null, status: 'guest', notice: null })
  },

  expire: () => {
    const wasIn = get().status === 'authenticated'
    clearToken()
    clearResourceCache()
    set({ user: null, status: 'guest', notice: wasIn ? 'Sesi Anda berakhir. Silakan masuk kembali.' : null })
  },

  clearNotice: () => set({ notice: null }),
}))

setUnauthorizedHandler(() => useAuthStore.getState().expire())
