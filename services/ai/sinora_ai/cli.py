"""CLI `sinora-ai` (R7): doctor, run, worker.

    sinora-ai doctor [--json]
    sinora-ai run --audio rekaman.wav --meta meta.json --out hasil.json
                  [--stages normalize,diarize] [--config configs/candidates/x.yaml] [--work-dir DIR]
    sinora-ai stage extract --input <work>/jobs/<id>/stage_segment.json --out extract.json
                    [--config configs/candidates/x.yaml]
    sinora-ai worker [--burst]

`run` memakai orchestrator yang sama dengan worker, tanpa API, antrean, maupun callback, dan
membaca berkas audio lokal langsung. Checkpoint ditulis di `--work-dir` (default
`<out>.work/`), sehingga menjalankan ulang perintah yang sama melanjutkan dari checkpoint.
`--stages` berhenti setelah tahap terakhir yang diminta dan menulis keluaran tahap itu ke `--out`.
`stage` menjalankan ulang satu tahap dari checkpoint tahap-tahap sebelumnya (misalnya untuk
membandingkan kandidat LLM pada transkrip yang sama), lalu menghapus checkpoint sesudahnya.
"""

from __future__ import annotations

import argparse
import asyncio
import ctypes
import hashlib
import importlib.metadata
import importlib.util
import json
import os
import platform
import shutil
import sys
import tempfile
import time
from collections.abc import Awaitable, Sequence
from dataclasses import dataclass
from pathlib import Path
from typing import TYPE_CHECKING, Any, cast

from sinora_ai import __version__, gpu
from sinora_ai.config import Settings
from sinora_ai.contract import missing_contract_files
from sinora_ai.schemas import STAGES, AiJobRequest

if TYPE_CHECKING:
    from sinora_ai.pipeline.config import PipelineConfig

# ---------- doctor ----------


@dataclass
class Check:
    name: str
    ok: bool
    detail: str
    required: bool = True


def _settings_for_doctor() -> Settings:
    # Rahasia tidak diperlukan untuk memeriksa lingkungan.
    defaults = {"AI_API_KEY": "-", "AI_JWT_SECRET": "-", "AI_CALLBACK_SECRET": "-", "APP_URL": "-"}
    for key, value in defaults.items():
        os.environ.setdefault(key, value)
    return Settings()


def run_checks(settings: Settings) -> list[Check]:
    checks: list[Check] = []
    real = settings.mode == "real"
    pipeline = settings.jobs_backend == "pipeline"
    checks.append(Check("python", True, platform.python_version()))
    checks.append(
        Check(
            "sinora-ai",
            True,
            f"{__version__} (mode {settings.mode}, backend {settings.jobs_backend})",
        )
    )

    data = settings.data_dir
    try:
        data.mkdir(parents=True, exist_ok=True)
        with tempfile.NamedTemporaryFile(dir=data):
            pass
        checks.append(Check("data_dir", True, str(data)))
    except OSError as exc:
        checks.append(Check("data_dir", False, f"{data}: {exc}"))

    missing = missing_contract_files(settings.contracts_dir)
    checks.append(
        Check(
            "contracts",
            not missing,
            str(settings.contracts_dir) + (f" (hilang: {', '.join(missing)})" if missing else ""),
        )
    )

    cfg: PipelineConfig | None = None
    try:
        from sinora_ai.pipeline.config import load_pipeline_config

        cfg = load_pipeline_config(settings.config_dir, settings.pipeline_config)
        checks.append(
            Check(
                "pipeline_config",
                True,
                f"asr {cfg.asr.engine}/{cfg.asr.model}, llm {cfg.llm.model}",
            )
        )
    except Exception as exc:
        checks.append(Check("pipeline_config", False, str(exc), required=pipeline))

    try:
        from sinora_ai.engines.factory import parse_real_engines

        real_engines = parse_real_engines(settings.real_engines)
        detail = ", ".join(sorted(real_engines)) or "semua stub"
        checks.append(Check("engines", True, f"nyata: {detail}", required=False))
        if cfg is not None:
            checks.append(_external_llm_check(settings, cfg))
        if "llm" in real_engines and (cfg is None or cfg.llm.provider == "ollama"):
            checks.append(_ollama_check(settings, pipeline, cfg.llm.model if cfg else None))
            checker = cfg.compose.consistency_model if cfg and cfg.compose.consistency else None
            if cfg and checker and checker != cfg.llm.model:
                check = _ollama_check(settings, pipeline, checker)
                checks.append(Check("ollama_pemeriksa", check.ok, check.detail, check.required))
        if cfg is not None:
            checks.extend(_model_checks(settings, cfg, real_engines))
    except ValueError as exc:
        checks.append(Check("engines", False, str(exc), required=pipeline))

    for name, binary in (("ffmpeg", settings.ffmpeg_bin), ("ffprobe", settings.ffprobe_bin)):
        found = shutil.which(binary)
        checks.append(Check(name, found is not None, found or "tidak ditemukan", required=real))

    if pipeline or settings.redis_url:
        try:
            from sinora_ai.worker.queue import connect, require_redis_url

            connect(require_redis_url(settings)).ping()
            checks.append(Check("redis", True, str(settings.redis_url)))
        except Exception as exc:
            checks.append(Check("redis", False, str(exc), required=pipeline))

    try:
        torch_version = importlib.metadata.version("torch")
    except importlib.metadata.PackageNotFoundError:
        torch_version = None
    if torch_version is None:
        checks.append(
            Check("torch", False, "tidak terpasang (uv sync --extra gpu)", required=False)
        )
    else:
        checks.append(Check("torch", True, torch_version, required=False))
        info = gpu.vram()
        if info is None:
            checks.append(Check("cuda", False, "CUDA tidak tersedia", required=pipeline))
        else:
            detail = f"{info.device}, VRAM bebas {info.free_mib} MiB dari {info.total_mib} MiB"
            checks.append(Check("cuda", True, detail, required=pipeline))
        try:
            ctypes.CDLL("libcublas.so.12")
            checks.append(
                Check(
                    "cublas12", True, "libcublas.so.12 dapat dimuat (ctranslate2)", required=False
                )
            )
        except OSError:
            detail = "libcublas.so.12 tidak ditemukan; atur LD_LIBRARY_PATH (scripts/env.sh)"
            checks.append(Check("cublas12", False, detail, required=False))
    return checks


def _external_llm_check(settings: Settings, cfg: PipelineConfig) -> Check:
    """`llm_lokal` (ADR-006): OK bila LLM lokal; peringatan bila LLM eksternal diizinkan.
    Penyedia eksternal tanpa izin selalu GAGAL, apa pun modenya."""
    from sinora_ai.llm.policy import ExternalLlmNotAllowed, check_llm_provider, external_warning

    try:
        check_llm_provider(settings, cfg)
    except ExternalLlmNotAllowed as exc:
        return Check("llm_lokal", False, str(exc), required=True)
    warning = external_warning(cfg)
    if warning:
        return Check("llm_lokal", False, warning, required=False)
    return Check("llm_lokal", True, f"{cfg.llm.provider}/{cfg.llm.model}; transkrip tetap lokal")


def _ollama_check(settings: Settings, required: bool, model: str | None = None) -> Check:
    """Ollama hidup dan (bila `model` diberikan) tag model konfigurasi sudah diunduh."""
    import httpx

    try:
        response = httpx.get(f"{settings.ollama_url.rstrip('/')}/api/tags", timeout=5.0)
        response.raise_for_status()
        models = [m.get("name", "?") for m in response.json().get("models", [])]
    except Exception as exc:
        return Check("ollama", False, f"{settings.ollama_url}: {exc}", required=required)
    listed = f"{settings.ollama_url} ({', '.join(models) or 'tanpa model'})"
    if model is None:
        return Check("ollama", True, listed, required=required)
    wanted = model if ":" in model else f"{model}:latest"
    if wanted in models:
        return Check("ollama", True, f"{listed}; model {model} ada", required=required)
    return Check("ollama", False, f"{listed}; model {model} belum diunduh (ollama pull {model})")


# Berkas yang diunduh faster-whisper (utils.download_model); repo lainnya tidak dibutuhkan.
WHISPER_FILES = [
    "config.json", "preprocessor_config.json", "model.bin", "tokenizer.json", "vocabulary.*",
]  # fmt: skip


def _hf_cached(
    repo_id: str, cache_dir: Path | None = None, allow_patterns: list[str] | None = None
) -> str | None:
    """Galat bila repo Hugging Face belum ada di cache lokal; None bila ada. Tanpa jaringan.

    `allow_patterns` membatasi pemeriksaan ke berkas yang memang diunduh mesin (whisper)."""
    try:
        snapshot_download = importlib.import_module("huggingface_hub").snapshot_download
    except ImportError:
        return "huggingface_hub tidak terpasang (uv sync --extra gpu)"
    try:
        snapshot_download(
            repo_id,
            local_files_only=True,
            cache_dir=str(cache_dir) if cache_dir else None,
            allow_patterns=allow_patterns,
        )
    except Exception as exc:
        return f"belum ada di cache ({type(exc).__name__})"
    return None


def _whisper_repo(model: str) -> str:
    if "/" in model or Path(model).is_dir():
        return model
    fallback = f"Systran/faster-whisper-{model}"
    try:
        known: dict[str, str] = importlib.import_module("faster_whisper.utils")._MODELS
    except ImportError:
        return fallback
    return known.get(model, fallback)


def _qwen_package_check() -> Check:
    """`qwen-asr` harus terpasang **dan** dapat diimpor. Paket 0.0.6 mem-pin transformers 4.57.6
    dan gagal diimpor di venv layanan (transformers 5.x), padahal metadatanya terpasang."""
    if importlib.util.find_spec("qwen_asr") is None:
        return Check(
            "paket_qwen_asr", False, "qwen-asr belum terpasang (lihat services/ai/docs/model.md)"
        )
    try:
        importlib.import_module("qwen_asr")
    except Exception as exc:
        reason = " ".join(f"{type(exc).__name__}: {exc}".split())[:140]
        return Check(
            "paket_qwen_asr",
            False,
            f"qwen-asr terpasang tetapi gagal diimpor ({reason}); biasanya versi transformers "
            "tidak cocok, pakai venv terpisah (services/ai/docs/model.md)",
        )
    return Check("paket_qwen_asr", True, "qwen-asr terpasang dan dapat diimpor")


def _model_checks(settings: Settings, cfg: PipelineConfig, real: frozenset[str]) -> list[Check]:
    """Model mesin nyata yang dipilih sudah ada di cache lokal (layanan berjalan offline)."""
    wanted: list[tuple[str, str, Path | None, list[str] | None]] = []
    if "asr" in real and cfg.asr.engine == "faster_whisper":
        wanted.append(
            ("model_asr", _whisper_repo(cfg.asr.model), settings.model_dir, WHISPER_FILES)
        )
    if "asr" in real and cfg.live.engine == "faster_whisper":
        wanted.append(
            ("model_asr_live", _whisper_repo(cfg.live.model), settings.model_dir, WHISPER_FILES)
        )
    # Qwen3-ASR (penantang) memakai cache Hugging Face biasa (HF_HOME), bukan SINORA_MODEL_DIR.
    if "asr" in real and cfg.asr.engine == "qwen3_asr":
        wanted.append(("model_asr", cfg.asr.model, None, None))
    if "asr" in real and cfg.live.engine == "qwen3_asr":
        wanted.append(("model_asr_live", cfg.live.model, None, None))
    if "diarization" in real:
        wanted.append(("model_diarisasi", cfg.diarization.pipeline, None, None))
    if "embedding" in real:
        wanted.append(("model_embedding", cfg.embedding.model, None, None))
    checks = []
    if "asr" in real and "qwen3_asr" in (cfg.asr.engine, cfg.live.engine):
        checks.append(_qwen_package_check())
    for name, repo, cache_dir, patterns in wanted:
        if Path(repo).is_dir():
            checks.append(Check(name, True, f"{repo} (direktori lokal)"))
            continue
        error = _hf_cached(repo, cache_dir, patterns)
        checks.append(Check(name, error is None, repo + (f": {error}" if error else "")))
    return checks


def doctor(as_json: bool) -> int:
    checks = run_checks(_settings_for_doctor())
    failed = [c for c in checks if c.required and not c.ok]
    if as_json:
        print(json.dumps([c.__dict__ for c in checks], ensure_ascii=False, indent=2))
    else:
        for c in checks:
            mark = "OK " if c.ok else ("GAGAL" if c.required else "-- ")
            print(f"[{mark}] {c.name:16} {c.detail}")
        if failed:
            names = ", ".join(c.name for c in failed)
            print(f"Belum siap: {len(failed)} pemeriksaan wajib gagal ({names}).")
        else:
            print("Siap.")
    return 1 if failed else 0


# ---------- run ----------


def _run(args: argparse.Namespace) -> int:
    from sinora_ai.api.main import make_media
    from sinora_ai.engines.factory import build_engines
    from sinora_ai.jobs.store import JobStore
    from sinora_ai.pipeline.config import load_pipeline_config
    from sinora_ai.pipeline.orchestrator import PIPELINE_STAGES, run_pipeline
    from sinora_ai.pipeline.stages import RunContext, SourceAudio

    audio = Path(args.audio).resolve()
    out = Path(args.out)
    if not audio.is_file():
        print(f"Berkas audio tidak ditemukan: {audio}", file=sys.stderr)
        return 2
    stop_after: str | None = None
    if args.stages:
        wanted = [s.strip() for s in args.stages.split(",") if s.strip()]
        unknown = [s for s in wanted if s not in PIPELINE_STAGES]
        if unknown:
            print(f"Tahap tidak dikenal: {', '.join(unknown)}", file=sys.stderr)
            return 2
        stop_after = max(wanted, key=PIPELINE_STAGES.index)

    settings = _settings_for_doctor()
    meta: dict[str, Any] = json.loads(Path(args.meta).read_text(encoding="utf-8"))
    request = AiJobRequest.model_validate(
        {
            "meeting_id": meta.get("meeting_id", "cli"),
            "upload_id": "upl_cli",
            "language": "id",
            "meeting": meta["meeting"],
            "glossary": meta.get("glossary", []),
            "options": meta.get("options", {}),
            "callback_url": "http://127.0.0.1/cli",
        }
    )
    work = Path(args.work_dir) if args.work_dir else out.with_name(out.name + ".work")
    store = JobStore(work)
    job_id = "job_" + hashlib.sha256(str(audio).encode()).hexdigest()[:16]
    if not store.exists(job_id):
        store.create(request, job_id=job_id)
    config = load_pipeline_config(
        settings.config_dir, Path(args.config) if args.config else settings.pipeline_config
    )
    try:
        engines = build_engines(settings, config)
    except ValueError as exc:
        print(str(exc), file=sys.stderr)
        return 2
    ctx = RunContext(
        job_id=job_id,
        request=request,
        config=config,
        store=store,
        media=make_media(settings, None),
        contracts_dir=settings.contracts_dir,
        resolve_sources=lambda: [SourceAudio(audio)],
        stub_seconds=settings.stub_stage_seconds,
        make_playback=False,
        engines=engines,
    )
    result = asyncio.run(run_pipeline(ctx, stop_after=stop_after))
    state = store.load(job_id)
    if state.status == "failed":
        print(f"Gagal di tahap {state.stage}: {state.error}", file=sys.stderr)
        return 1
    payload = result if result is not None else ctx.outputs[stop_after or "validate"]
    out.write_text(json.dumps(payload, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")
    print(f"Selesai: {out} (checkpoint di {store.dir(job_id)})")
    return 0


# ---------- stage ----------


async def _await(awaitable: Awaitable[dict[str, Any]]) -> dict[str, Any]:
    return await awaitable


def _stage(args: argparse.Namespace) -> int:
    """Jalankan ulang satu tahap dari checkpoint tahap sebelumnya (R7, untuk benchmark C)."""
    from sinora_ai.engines.factory import build_engines
    from sinora_ai.jobs.store import JobStore
    from sinora_ai.pipeline.config import load_pipeline_config
    from sinora_ai.pipeline.orchestrator import PIPELINE_STAGES
    from sinora_ai.pipeline.stages import STAGE_FUNCS, RunContext, StageError

    stage = args.name
    if stage not in PIPELINE_STAGES or stage == "normalize":
        allowed = ", ".join(s for s in PIPELINE_STAGES if s != "normalize")
        print(f"Tahap tidak didukung: {stage} (pilihan: {allowed})", file=sys.stderr)
        return 2
    if args.input:
        job_dir = Path(args.input).resolve().parent
        work, job_id = job_dir.parent.parent, job_dir.name
    elif args.work_dir:
        work, job_id = Path(args.work_dir), args.job
    else:
        print("Isi --input <stage_x.json> atau --work-dir <DIR>", file=sys.stderr)
        return 2
    store = JobStore(work)
    if job_id is None:
        jobs = [j.job_id for j in store.all()]
        if len(jobs) != 1:
            print(f"Pilih job dengan --job (ditemukan: {', '.join(jobs) or 'tidak ada'})",
                  file=sys.stderr)  # fmt: skip
            return 2
        job_id = jobs[0]
    if not store.exists(job_id):
        print(f"Job tidak ditemukan: {job_id} di {work}", file=sys.stderr)
        return 2

    settings = _settings_for_doctor()
    config = load_pipeline_config(
        settings.config_dir, Path(args.config) if args.config else settings.pipeline_config
    )
    try:
        engines = build_engines(settings, config)
    except ValueError as exc:
        print(str(exc), file=sys.stderr)
        return 2
    from sinora_ai.uploads.media import Media

    ctx = RunContext(
        job_id=job_id,
        request=store.request(job_id),
        config=config,
        store=store,
        media=cast(Media, None),  # hanya `normalize` memakai ffmpeg, dan tahap itu tidak didukung
        contracts_dir=settings.contracts_dir,
        resolve_sources=lambda: [],
        make_playback=False,
        engines=engines,
    )
    index = PIPELINE_STAGES.index(stage)
    for previous in PIPELINE_STAGES[:index]:
        checkpoint = store.read_checkpoint(job_id, previous)
        if checkpoint is None:
            print(
                f"Checkpoint tahap {previous} belum ada; jalankan dulu "
                f"`sinora-ai run ... --stages {previous}`",
                file=sys.stderr,
            )
            return 1
        ctx.outputs[previous] = checkpoint["output"]
    started = time.monotonic()
    try:
        output: dict[str, Any] = asyncio.run(_await(STAGE_FUNCS[stage](ctx)))
    except StageError as exc:
        print(f"Gagal di tahap {stage}: {exc.code}: {exc.message}", file=sys.stderr)
        return 1
    finally:
        gpu.release()
    store.write_checkpoint(job_id, stage, output, int((time.monotonic() - started) * 1000))
    # Checkpoint tahap sesudahnya sudah basi: hapus agar `run` berikutnya menghitung ulang.
    for later in PIPELINE_STAGES[index + 1 :]:
        store.checkpoint_path(job_id, later).unlink(missing_ok=True)
    (store.dir(job_id) / "result.json").unlink(missing_ok=True)
    out = Path(args.out)
    out.write_text(json.dumps(output, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")
    print(f"Selesai: {out} (checkpoint {store.checkpoint_path(job_id, stage)})")
    return 0


def main(argv: Sequence[str] | None = None) -> int:
    parser = argparse.ArgumentParser(prog="sinora-ai", description="Alat layanan AI SINORA.")
    sub = parser.add_subparsers(dest="command", required=True)
    p_doctor = sub.add_parser("doctor", help="periksa lingkungan (CUDA, VRAM, ffmpeg, Redis, ...)")
    p_doctor.add_argument("--json", action="store_true")
    p_run = sub.add_parser("run", help="jalankan pipeline pada berkas audio lokal")
    p_run.add_argument("--audio", required=True)
    p_run.add_argument("--meta", required=True, help="JSON berisi meeting, glossary, options")
    p_run.add_argument("--out", required=True)
    p_run.add_argument(
        "--stages",
        help=f"berhenti setelah tahap ini, misalnya normalize,diarize ({', '.join(STAGES[:-1])})",
    )
    p_run.add_argument("--config", help="berkas kandidat konfigurasi")
    p_run.add_argument("--work-dir", help="direktori checkpoint (default <out>.work)")
    p_stage = sub.add_parser(
        "stage", help="jalankan ulang satu tahap dari checkpoint (misalnya extract, compose)"
    )
    p_stage.add_argument("name", help="nama tahap, misalnya extract")
    p_stage.add_argument("--input", help="checkpoint tahap sebelumnya (jobs/<id>/stage_x.json)")
    p_stage.add_argument("--work-dir", help="direktori kerja `run` (<out>.work)")
    p_stage.add_argument("--job", help="job_id bila direktori kerja berisi lebih dari satu job")
    p_stage.add_argument("--out", required=True)
    p_stage.add_argument("--config", help="berkas kandidat konfigurasi")
    p_worker = sub.add_parser(
        "worker", help="jalankan worker antrean (sama dengan python -m sinora_ai.worker.run)"
    )
    p_worker.add_argument("--burst", action="store_true")
    args = parser.parse_args(argv)
    if args.command == "doctor":
        return doctor(args.json)
    if args.command == "run":
        return _run(args)
    if args.command == "stage":
        return _stage(args)
    from sinora_ai.worker.run import main as worker_main

    return worker_main(["--burst"] if args.burst else [])


if __name__ == "__main__":
    raise SystemExit(main())
