"""Worker RQ backend pipeline (R3, R5.9): `python -m sinora_ai.worker.run` atau `sinora-ai worker`.

- **Satu worker**: kunci Redis `sinora:worker:lock` (SET NX dengan TTL yang diperbarui). Worker
  kedua menolak start. Kunci milik proses mati di host yang sama diambil alih.
- **Pemulihan saat start**: job berstatus `running` pasti yatim (hanya ada satu worker), jadi
  ditandai `failed` (INTERNAL) dan callback `job.failed` dikirim; web bisa retry dan job lanjut
  dari checkpoint.
- **Proses job mati** (misalnya OOM killer): `work_horse_killed_handler` menandai job gagal.
- Worker RQ bawaan memakai fork per job, sehingga crash di job tidak mematikan worker induk.
"""

from __future__ import annotations

import argparse
import asyncio
import logging
import os
import socket
import sys
import threading
from collections.abc import Sequence
from typing import Any

from sinora_ai.callback import CallbackSender
from sinora_ai.config import Settings, get_settings
from sinora_ai.contract import missing_contract_files
from sinora_ai.jobs.store import JobState, JobStore
from sinora_ai.llm.policy import ExternalLlmNotAllowed, check_llm_provider, external_warning
from sinora_ai.pipeline.config import ConfigError, load_pipeline_config
from sinora_ai.worker.queue import connect, require_redis_url
from sinora_ai.worker.tasks import mark_failed, status_payload

log = logging.getLogger("sinora_ai.worker")
LOCK_KEY = "sinora:worker:lock"
ORPHAN_MESSAGE = "Worker berhenti di tengah pekerjaan; jalankan retry untuk melanjutkan."


class WorkerLock:
    def __init__(self, redis: Any, ttl: int) -> None:
        self._redis = redis
        self._ttl = ttl
        self.value = f"{socket.gethostname()}:{os.getpid()}"
        self._stop = threading.Event()
        self._thread: threading.Thread | None = None

    def acquire(self) -> bool:
        if self._redis.set(LOCK_KEY, self.value, nx=True, ex=self._ttl):
            return True
        holder = self._redis.get(LOCK_KEY)
        holder = holder.decode() if isinstance(holder, bytes) else holder
        host, _, pid = (holder or "").rpartition(":")
        if host == socket.gethostname() and pid.isdigit() and not _alive(int(pid)):
            log.warning("mengambil alih kunci worker milik proses mati %s", holder)
            self._redis.set(LOCK_KEY, self.value, ex=self._ttl)
            return True
        return False

    def start_heartbeat(self) -> None:
        def beat() -> None:
            while not self._stop.wait(self._ttl / 3):
                if self._redis.get(LOCK_KEY) in (self.value, self.value.encode()):
                    self._redis.expire(LOCK_KEY, self._ttl)

        self._thread = threading.Thread(target=beat, name="sinora-worker-lock", daemon=True)
        self._thread.start()

    def release(self) -> None:
        self._stop.set()
        if self._redis.get(LOCK_KEY) in (self.value, self.value.encode()):
            self._redis.delete(LOCK_KEY)


def _alive(pid: int) -> bool:
    try:
        os.kill(pid, 0)
    except ProcessLookupError:
        return False
    except PermissionError:
        return True
    return True


def _send_failed(settings: Settings, states: list[JobState]) -> None:
    async def send() -> None:
        sender = CallbackSender(
            settings.callback_secret, settings.callback_retries, settings.callback_backoff_seconds
        )
        try:
            for state in states:
                await sender.send(state.callback_url, status_payload(state, "job.failed"))
        finally:
            await sender.aclose()

    if states:
        asyncio.run(send())


def recover_orphans(settings: Settings) -> list[str]:
    """Tandai job `running` sebagai gagal (dipanggil saat worker start, dengan kunci dipegang)."""
    store = JobStore(settings.data_dir)
    failed: list[JobState] = []
    for state in store.all():
        if state.status == "running":
            marked = mark_failed(store, state.job_id, "INTERNAL", ORPHAN_MESSAGE)
            if marked is not None:
                failed.append(marked)
    _send_failed(settings, failed)
    if failed:
        log.warning("job yatim ditandai gagal: %s", ", ".join(s.job_id for s in failed))
    return [s.job_id for s in failed]


def horse_killed_handler(settings: Settings) -> Any:
    def handler(job: Any, retpid: int, ret_val: int, rusage: Any) -> None:
        job_id = str(job.args[0]) if getattr(job, "args", None) else ""
        store = JobStore(settings.data_dir)
        if not store.exists(job_id):
            return
        message = f"Proses pekerjaan berhenti mendadak (kode {ret_val}); jalankan retry."
        state = mark_failed(store, job_id, "INTERNAL", message, only_if_active=True)
        if state is not None:
            _send_failed(settings, [state])

    return handler


def main(argv: Sequence[str] | None = None) -> int:
    parser = argparse.ArgumentParser(description="Worker pipeline SINORA (satu proses).")
    parser.add_argument("--burst", action="store_true", help="berhenti saat antrean kosong")
    args = parser.parse_args(argv)
    logging.basicConfig(level=logging.INFO, format="%(asctime)s %(levelname)s %(name)s %(message)s")
    settings = get_settings()
    missing = missing_contract_files(settings.contracts_dir)
    if missing:
        print(f"Berkas kontrak tidak ditemukan: {', '.join(missing)}", file=sys.stderr)
        return 2
    try:  # tolak start bila konfigurasi di disk tidak cocok dengan kode (deploy tanpa restart)
        config = load_pipeline_config(settings.config_dir, settings.pipeline_config)
        check_llm_provider(settings, config)  # LLM eksternal hanya bila diizinkan (ADR-006)
    except (ConfigError, ExternalLlmNotAllowed) as exc:
        print(str(exc), file=sys.stderr)
        return 4
    if warning := external_warning(config):
        log.warning(warning)
    redis = connect(require_redis_url(settings))
    lock = WorkerLock(redis, settings.worker_lock_ttl_seconds)
    if not lock.acquire():
        print(
            "Worker lain sedang berjalan (kunci sinora:worker:lock). Hanya satu worker.",
            file=sys.stderr,
        )
        return 3
    try:
        lock.start_heartbeat()
        recover_orphans(settings)
        from rq import Queue, Worker

        queue = Queue(settings.queue_name, connection=redis)
        worker = Worker(
            [queue], connection=redis, work_horse_killed_handler=horse_killed_handler(settings)
        )
        worker.work(burst=args.burst, with_scheduler=False)
    finally:
        lock.release()
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
