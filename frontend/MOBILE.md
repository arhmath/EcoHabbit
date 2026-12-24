# EcoHabbit sebagai aplikasi (Android dan iOS)

Frontend ini dibungkus dengan [Capacitor](https://capacitorjs.com): kode React yang sama dijalankan di dalam aplikasi native,
jadi satu basis kode untuk web, Android, dan iOS.

## Langkah pertama kali
```bash
npm install
npm i @capacitor/android @capacitor/ios   # sesuai platform yang dituju
npx cap add android                        # butuh Android Studio
npx cap add ios                            # butuh macOS + Xcode
```

## Setiap kali ada perubahan
```bash
npm run cap:android    # build, sinkron ke native, buka Android Studio
npm run cap:ios        # sama, untuk Xcode
```

## Yang sudah disiapkan di kode
- `viewport-fit=cover` dan padding `env(safe-area-inset-*)` di header, menu bawah, dan konten (notch dan gesture bar).
- Menu bawah 5 slot dengan lembar "Lainnya", area sentuh minimal 44 px, tanpa efek hover yang menempel di layar sentuh.
- Kursor kustom dan efek magnet hanya aktif di perangkat dengan mouse (`hover: hover` dan `pointer: fine`), mati otomatis di aplikasi.
- Scan dan foto misi memakai kamera langsung (`getUserMedia`, lihat `src/features/camera/`), tanpa unggah dari galeri. Izin kamera perlu dideklarasikan di sisi native (lihat bagian di bawah).

## Yang perlu dikerjakan sebelum rilis
- Isi `VITE_API_URL` di `.env` dengan alamat backend HTTPS (aplikasi tidak bisa memakai `localhost`).
- Izinkan origin `https://localhost` (Android) dan `capacitor://localhost` (iOS) di CORS backend.
- Izin kamera: Android, tambahkan `<uses-permission android:name="android.permission.CAMERA" />` di `AndroidManifest.xml`. iOS, tambahkan `NSCameraUsageDescription` (misalnya "EcoHabbit memakai kamera untuk scan sampah dan foto misi") di `Info.plist`. Uji kamera langsung di perangkat asli Android dan iOS sebelum rilis.
- Bila kamera di WebView kurang mulus di perangkat tertentu, `@capacitor/camera` bisa dipertimbangkan sebagai cadangan, tetapi itu membuka galeri/kamera bawaan dan tidak lagi realtime.
- Ikon aplikasi dan splash screen: `npm i -D @capacitor/assets` lalu `npx capacitor-assets generate`.
