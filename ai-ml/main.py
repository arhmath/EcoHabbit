import io
import threading
from collections import defaultdict
from contextlib import asynccontextmanager
from pathlib import Path
from typing import Optional

from fastapi import FastAPI, File, HTTPException, Query, UploadFile
from fastapi.middleware.cors import CORSMiddleware
from PIL import Image, UnidentifiedImageError
from pydantic import BaseModel
from ultralytics import YOLO

BASE_DIR = Path(__file__).resolve().parent
MODEL_PATH = BASE_DIR / "model_final_yolo26s_base640" / "best.pt"
IMGSZ = 640
DEFAULT_CONF = 0.25
DEFAULT_IOU = 0.7
MAX_FILE_MB = 10
MAX_FILE_BYTES = MAX_FILE_MB * 1024 * 1024
READ_CHUNK_BYTES = 64 * 1024
ALLOWED_TYPES = ("image/jpeg", "image/png", "image/webp")

ml: dict = {}
predict_lock = threading.Lock()


@asynccontextmanager
async def lifespan(app: FastAPI):
    if not MODEL_PATH.is_file():
        raise RuntimeError(f"Model YOLO tidak ditemukan di {MODEL_PATH}")
    model = YOLO(str(MODEL_PATH))
    model.predict(Image.new("RGB", (IMGSZ, IMGSZ)), imgsz=IMGSZ, verbose=False)
    ml["model"] = model
    yield
    ml.clear()


app = FastAPI(title="Waste Detection API", version="1.0.0", lifespan=lifespan)

app.add_middleware(
    CORSMiddleware,
    allow_origins=["*"],
    allow_methods=["*"],
    allow_headers=["*"],
)


class Box(BaseModel):
    x1: float
    y1: float
    x2: float
    y2: float


class Detection(BaseModel):
    label: str
    class_id: int
    confidence: float
    bbox: Box


class PredictResponse(BaseModel):
    width: int
    height: int
    count: int
    detections: list[Detection]


class ClassSummary(BaseModel):
    label: str
    class_id: int
    jumlah: int
    confidence: float


class SummaryResponse(BaseModel):
    total: int
    results: list[ClassSummary]


def get_model() -> YOLO:
    model = ml.get("model")
    if model is None:
        raise HTTPException(503, "Model belum siap.")
    return model


def load_image(file: UploadFile) -> Image.Image:
    if file.content_type and file.content_type not in ALLOWED_TYPES:
        raise HTTPException(415, "File harus jpg/png/webp")

    buf = bytearray()
    while True:
        chunk = file.file.read(READ_CHUNK_BYTES)
        if not chunk:
            break
        buf.extend(chunk)
        if len(buf) > MAX_FILE_BYTES:
            raise HTTPException(413, f"Maksimal {MAX_FILE_MB}MB")

    if not buf:
        raise HTTPException(400, "File gambar kosong")

    try:
        img = Image.open(io.BytesIO(buf))
        if img.format not in ("JPEG", "PNG", "WEBP"):
            raise HTTPException(415, "File harus jpg/png/webp")
        return img.convert("RGB")
    except HTTPException:
        raise
    except (UnidentifiedImageError, OSError):
        raise HTTPException(400, "Gambar tidak valid")


def run_detection(img: Image.Image, conf: float, iou: float) -> list[Detection]:
    model = get_model()
    # Ultralytics predictor state is mutated per call, so serialize concurrent threadpool inference.
    with predict_lock:
        result = model.predict(img, imgsz=IMGSZ, conf=conf, iou=iou, verbose=False)[0]

    detections = []
    for b in result.boxes:
        x1, y1, x2, y2 = b.xyxy[0].tolist()
        cid = int(b.cls[0])
        detections.append(
            Detection(
                label=model.names[cid],
                class_id=cid,
                confidence=round(float(b.conf[0]), 4),
                bbox=Box(x1=x1, y1=y1, x2=x2, y2=y2),
            )
        )
    return detections


@app.get("/health")
def health():
    return {"status": "ok", "model_loaded": "model" in ml}


@app.get("/classes")
def classes():
    return {"classes": get_model().names}


@app.post("/predict", response_model=PredictResponse)
def predict(
    file: UploadFile = File(...),
    conf: float = Query(DEFAULT_CONF, ge=0.0, le=1.0),
    iou: float = Query(DEFAULT_IOU, ge=0.0, le=1.0),
):
    img = load_image(file)
    detections = run_detection(img, conf, iou)
    return PredictResponse(
        width=img.width,
        height=img.height,
        count=len(detections),
        detections=detections,
    )


@app.post("/detect", response_model=PredictResponse)
def detect_compat(
    file: Optional[UploadFile] = File(default=None),
    image: Optional[UploadFile] = File(default=None),
    conf: float = Query(DEFAULT_CONF, ge=0.0, le=1.0),
    iou: float = Query(DEFAULT_IOU, ge=0.0, le=1.0),
):
    upload = file or image
    if upload is None:
        raise HTTPException(422, "Field 'file' atau 'image' wajib dikirim.")
    img = load_image(upload)
    detections = run_detection(img, conf, iou)
    return PredictResponse(
        width=img.width,
        height=img.height,
        count=len(detections),
        detections=detections,
    )


@app.post("/predict/summary", response_model=SummaryResponse)
def predict_summary(
    file: UploadFile = File(...),
    conf: float = Query(DEFAULT_CONF, ge=0.0, le=1.0),
    iou: float = Query(DEFAULT_IOU, ge=0.0, le=1.0),
):
    img = load_image(file)
    detections = run_detection(img, conf, iou)

    groups = defaultdict(list)
    for d in detections:
        groups[d.class_id].append(d)

    results = [
        ClassSummary(
            label=g[0].label,
            class_id=cid,
            jumlah=len(g),
            confidence=round(sum(x.confidence for x in g) / len(g), 4),
        )
        for cid, g in sorted(groups.items())
    ]
    return SummaryResponse(total=len(detections), results=results)