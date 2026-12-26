# Waste Detection API

REST API untuk mendeteksi jenis sampah dari gambar menggunakan model YOLO (`best.pt`). Dibangun dengan FastAPI dan Ultralytics.

Model mendeteksi 6 kelas:

| class_id | label    | keterangan                                      |
|----------|----------|-------------------------------------------------|
| 0        | kertas   | kertas                                          |
| 1        | plastik  | plastik                                         |
| 2        | kaca     | kaca                                            |
| 3        | kardus   | kardus                                          |
| 4        | organik  | sampah organik                                  |
| 5        | lainnya  | logam, elektronik, tekstil, dan material lain   |

---

## Struktur Folder

```
.
├── main.py
├── requirements.txt
├── README.md
└── model_final_yolo26s_base640/
    └── best.pt
```

Path model diatur lewat konstanta `MODEL_PATH` di `main.py`. Pastikan file `best.pt` ada di path tersebut sebelum server dijalankan.

---

## Instalasi

Butuh Python 3.10 ke atas.

```bash
python -m venv venv
venv\Scripts\activate
pip install -r requirements.txt
```

Di Linux/macOS, aktifkan venv dengan `source venv/bin/activate`.


## Menjalankan Server

```bash
uvicorn main:app --host 0.0.0.0 --port 8000
```

Untuk development (auto reload):

```bash
uvicorn main:app --reload
```

Setelah berjalan:
- API: `http://localhost:8000`
- Dokumentasi interaktif (Swagger): `http://localhost:8000/docs`
- Dokumentasi alternatif (ReDoc): `http://localhost:8000/redoc`

Model dimuat sekali saat server start dan dipanaskan dengan satu prediksi kosong, jadi request pertama tidak lambat. Kalau menjalankan lebih dari satu worker (`--workers N`), tiap worker memuat satu salinan model ke memori.

---

## Konfigurasi

Semua konfigurasi ada di bagian atas `main.py`.

| Konstanta       | Default                                   | Keterangan                                   |
|-----------------|-------------------------------------------|----------------------------------------------|
| `MODEL_PATH`    | `model_final_yolo26s_base640/best.pt`     | Lokasi file bobot model                      |
| `IMGSZ`         | `640`                                     | Ukuran input inferensi (sama dengan training)|
| `DEFAULT_CONF`  | `0.25`                                    | Ambang confidence default                    |
| `DEFAULT_IOU`   | `0.7`                                     | Ambang IoU untuk NMS default                 |
| `MAX_FILE_MB`   | `10`                                      | Ukuran maksimum file upload                  |
| `ALLOWED_TYPES` | `image/jpeg`, `image/png`, `image/webp`   | Tipe file yang diterima                      |

---

## Endpoint

### `GET /health`

Cek apakah server hidup dan model sudah dimuat.

Response `200`:

```json
{
  "status": "ok",
  "model_loaded": true
}
```

### `GET /classes`

Daftar kelas yang dikenali model.

Response `200`:

```json
{
  "classes": {
    "0": "kertas",
    "1": "plastik",
    "2": "kaca",
    "3": "kardus",
    "4": "organik",
    "5": "lainnya"
  }
}
```

### `POST /predict`

Mendeteksi objek pada satu gambar dan mengembalikan setiap bounding box.

Request: `multipart/form-data`

| Field  | Lokasi | Tipe  | Wajib | Keterangan                                   |
|--------|--------|-------|-------|----------------------------------------------|
| `file` | body   | file  | ya    | Gambar jpg/png/webp, maksimal 10 MB          |
| `conf` | query  | float | tidak | Ambang confidence, 0.0 sampai 1.0 (default 0.25) |
| `iou`  | query  | float | tidak | Ambang IoU NMS, 0.0 sampai 1.0 (default 0.7) |

Contoh:

```bash
curl -X POST "http://localhost:8000/predict?conf=0.4" \
  -F "file=@sampah.jpg"
```

Response `200`:

```json
{
  "width": 1280,
  "height": 720,
  "count": 2,
  "detections": [
    {
      "label": "plastik",
      "class_id": 1,
      "confidence": 0.8731,
      "bbox": { "x1": 102.4, "y1": 215.9, "x2": 388.1, "y2": 640.2 }
    },
    {
      "label": "kardus",
      "class_id": 3,
      "confidence": 0.6124,
      "bbox": { "x1": 540.0, "y1": 80.5, "x2": 902.7, "y2": 410.3 }
    }
  ]
}
```

Keterangan field:
- `width`, `height`: ukuran gambar asli yang diupload (piksel).
- `count`: jumlah objek yang terdeteksi.
- `bbox`: koordinat kotak dalam **piksel pada gambar asli** (bukan ternormalisasi). `(x1, y1)` adalah sudut kiri atas dan `(x2, y2)` sudut kanan bawah.
- `confidence`: skor keyakinan model, 0 sampai 1.

Kalau tidak ada objek yang terdeteksi, `count` bernilai `0` dan `detections` berupa array kosong.

### `POST /predict/summary`

Sama seperti `/predict`, tetapi hasilnya diringkas per kelas. Cocok untuk menampilkan hitungan sampah tanpa perlu menggambar bounding box.

Request: sama dengan `/predict`.

```bash
curl -X POST "http://localhost:8000/predict/summary" \
  -F "file=@sampah.jpg"
```

Response `200`:

```json
{
  "total": 3,
  "results": [
    { "label": "plastik", "class_id": 1, "jumlah": 2, "confidence": 0.8012 },
    { "label": "kardus",  "class_id": 3, "jumlah": 1, "confidence": 0.6124 }
  ]
}
```

Keterangan field:
- `total`: jumlah seluruh objek terdeteksi.
- `jumlah`: jumlah objek pada kelas tersebut.
- `confidence`: **rata-rata** confidence dari semua objek pada kelas tersebut.
- Hanya kelas yang terdeteksi yang muncul di `results`, diurutkan menurut `class_id`.