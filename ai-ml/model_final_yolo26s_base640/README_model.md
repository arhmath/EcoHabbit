# Model Deteksi Sampah (6 kelas)

- Arsitektur: yolo26s.pt (run `yolo26s_base640`)
- Ultralytics: 8.4.220  |  Seed: 0
- Ukuran input saat training: 640

## Kelas
- 0: kertas
- 1: plastik
- 2: kaca
- 3: kardus
- 4: organik
- 5: lainnya

## Hasil evaluasi
- Val : mAP50-95 = 0.6277, mAP50 = 0.8070
- Test: mAP50-95 = 0.6527, mAP50 = 0.8379, precision = 0.8549, recall = 0.7646
- Rincian per kelas: per_class.csv. Pasangan kesalahan terbanyak: pasangan_kesalahan.csv

## Cara pakai
```python
from ultralytics import YOLO
model = YOLO("best.pt")
results = model.predict("gambar.jpg", imgsz=640, conf=0.25)
for box in results[0].boxes:
    print(results[0].names[int(box.cls)], float(box.conf), box.xyxy.tolist())
```

## Catatan integrasi
- Pakai `imgsz=640` dan versi `ultralytics` yang sama dengan di atas supaya hasilnya konsisten.
- `conf=0.25` adalah titik awal. Naikkan untuk mengurangi salah deteksi, turunkan untuk mengurangi objek terlewat.
- Urutan kelas (0-5) harus sama dengan daftar di atas.
