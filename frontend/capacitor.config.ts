import type { CapacitorConfig } from '@capacitor/cli'

// Membungkus build Vite (folder dist) menjadi aplikasi Android dan iOS. Lihat MOBILE.md untuk langkahnya.
const config: CapacitorConfig = {
  appId: 'id.ecohabbit.app',
  appName: 'EcoHabbit',
  webDir: 'dist',
  backgroundColor: '#e6e6e4',
  server: { androidScheme: 'https' },
}

export default config
