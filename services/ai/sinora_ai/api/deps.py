"""Akses objek bersama aplikasi dari request."""

from __future__ import annotations

from fastapi import Request

from sinora_ai.mock.jobs import MockJobRunner
from sinora_ai.uploads.processor import AudioProcessor
from sinora_ai.uploads.store import UploadStore


def uploads_dep(request: Request) -> UploadStore:
    store: UploadStore = request.app.state.uploads
    return store


def processor_dep(request: Request) -> AudioProcessor:
    processor: AudioProcessor = request.app.state.processor
    return processor


def jobs_dep(request: Request) -> MockJobRunner:
    runner: MockJobRunner = request.app.state.jobs
    return runner
