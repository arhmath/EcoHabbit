# main.py
import io
from collections import defaultdict
from contextlib import asynccontextmanager

from fastapi import FastAPI, File, HTTPException, Query, UploadFile
from fastapi.middleware.cors import CORSMiddleware
from PIL import Image, UnidentifiedImageError
from pydantic import BaseModel
from ultralytics import YOLO

MODEL_PATH = "model_final_yolo26s_base640/best.pt"
IMGSZ = 640
DEFAULT_CONF = 0.25  # dri hasil training
DEFAULT_IOU = 0.7
MAX_FILE_MB = 10
ALLOWED_TYPES = ("image/jpeg", "image/png", "image/webp")

ml = {}


@asynccontextmanager
async def lifespan(app: FastAPI):
    model = YOLO(MODEL_PATH)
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


# schemas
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
    confidence: float  # rata-rata confidence per kelas


class SummaryResponse(BaseModel):
    total: int
    results: list[ClassSummary]


# helpers
def load_image(file: UploadFile) -> Image.Image:
    if file.content_type not in ALLOWED_TYPES:
        raise HTTPException(415, "File harus jpg/png/webp")

    data = file.file.read()
    if len(data) > MAX_FILE_MB * 1024 * 1024:
        raise HTTPException(413, f"Maksimal {MAX_FILE_MB}MB")

    try:
        return Image.open(io.BytesIO(data)).convert("RGB")
    except (UnidentifiedImageError, OSError):
        raise HTTPException(400, "Gambar tidak valid")


def run_detection(img: Image.Image, conf: float, iou: float) -> list[Detection]:
    model = ml["model"]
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


# endpoints

@app.get("/health")
def health():
    return {"status": "ok", "model_loaded": "model" in ml}


@app.get("/classes")
def classes():
    return {"classes": ml["model"].names}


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