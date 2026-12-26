# EcoHabbit Web

Vite + React + TypeScript + Tailwind v4 + GSAP (ScrollTrigger) + Lenis.

    npm install
    npm run dev

Palet warna ada di `src/index.css` (`@theme`). Animasi memakai `useMotion` di `src/lib/motion.ts` dan menghormati prefers-reduced-motion.

## Kamera (scan dan misi)

Semua fitur foto memakai kamera langsung (`getUserMedia`) lewat `src/features/camera/`, tanpa unggah dari galeri.

- `/scan` (bagian menu Misi; kartu scan ada di paling atas halaman Misi dan dashboard): halaman kamera layar penuh dengan deteksi otomatis tiap ~1 detik (`detectWaste`), tombol rana mengirim frame ke `createWasteLog`.
- `/challenges`: misi berfoto membuka `CameraCapture` (ambil, pratinjau, kirim).
- Kamera hanya jalan di **HTTPS atau localhost**. Untuk uji di HP lewat IP LAN, jalankan Vite dengan HTTPS atau pakai tunnel.
- Endpoint deteksi `POST /api/v1/waste-logs/detect` ([USULAN]) menerima multipart `frame` dan mengembalikan `[{ category, confidence, box: [x, y, w, h] }]` (koordinat 0..1). Di mode mock hasilnya simulasi, bukan model sungguhan.
