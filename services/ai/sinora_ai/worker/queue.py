"""Antrean RQ di Redis (`REDIS_URL`, antrean `SINORA_AI_QUEUE_NAME`). redis dan rq diimpor malas
agar backend mock tidak butuh Redis."""

from __future__ import annotations

from collections.abc import Callable
from typing import Any

from sinora_ai.config import Settings

TASK_PATH = "sinora_ai.worker.tasks.process_job"


def require_redis_url(settings: Settings) -> str:
    if not settings.redis_url:
        raise RuntimeError(
            "SINORA_AI_JOBS_BACKEND=pipeline butuh REDIS_URL (misalnya redis://redis:6379/0). "
            "Sengaja tanpa nilai default."
        )
    return settings.redis_url


def connect(url: str) -> Any:
    from redis import Redis

    return Redis.from_url(url)


def make_enqueue(settings: Settings) -> Callable[[str], None]:
    from rq import Queue

    queue = Queue(settings.queue_name, connection=connect(require_redis_url(settings)))

    def enqueue(job_id: str) -> None:
        queue.enqueue(
            TASK_PATH,
            job_id,
            job_timeout=settings.job_timeout_seconds,
            result_ttl=3600,
            failure_ttl=7 * 24 * 3600,
            description=f"sinora {job_id}",
        )

    return enqueue
